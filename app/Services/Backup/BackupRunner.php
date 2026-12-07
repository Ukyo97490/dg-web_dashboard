<?php
declare(strict_types=1);

namespace App\Services\Backup;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Settings;
use App\Models\Site;
use App\Services\Agent\AgentClient;
use App\Services\Agent\AgentException;

/**
 * Exécution des sauvegardes, par étapes.
 *
 * Une sauvegarde peut être trop longue pour une seule requête sur un mutualisé.
 * Chaque appel à step() ne fait qu'UN échange avec l'agent :
 *  - base : une tranche du dump (mysqldump d'un coup, ou dump PHP par lots avec curseur) ;
 *  - fichiers : une archive zip limitée en taille (backup_part_mb), avec reprise à l'offset suivant.
 * Le cron (ou la page, en fetch) rappelle step() jusqu'à la fin.
 *
 * Fichiers : storage/backups/site-{id}/AAAA-MM-JJ_HHMM_{type}_{kind}.sql.gz / -partNNN.zip
 */
final class BackupRunner
{
    public const TYPES_BY_SCOPE = ['db' => ['db'], 'files' => ['files'], 'full' => ['db', 'files']];
    /** Au-delà, une sauvegarde « en cours » sans nouvelle est considérée comme interrompue. */
    private const STALE_AFTER = 1800;
    private const MAX_ATTEMPTS = 3;

    public static function root(): string
    {
        return BASE_PATH . '/storage/backups';
    }

    /** Types de sauvegarde à produire pour un site (jamais de base pour un site sans base). */
    public static function typesFor(array $site): array
    {
        if (isset($site['has_db']) && !(int) $site['has_db']) {
            return ['files'];
        }
        return self::TYPES_BY_SCOPE[$site['backup_scope']] ?? ['db'];
    }

    /**
     * Crée un lot de sauvegardes en attente pour un site.
     * @return string identifiant du lot
     */
    public static function enqueue(array $site, string $kind): string
    {
        $batch = bin2hex(random_bytes(8));
        $now = date('Y-m-d H:i:s');
        foreach (self::typesFor($site) as $type) {
            Database::insert('backups', [
                'site_id' => (int) $site['id'], 'batch' => $batch, 'type' => $type, 'kind' => $kind,
                'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        return $batch;
    }

    /**
     * Fait avancer une sauvegarde d'une étape.
     * @return array{status:string, progress:string, error?:string}
     */
    public static function step(int $id): array
    {
        $b = Database::fetch('SELECT * FROM backups WHERE id = ?', [$id]);
        if ($b === null) {
            return ['status' => 'failed', 'progress' => '', 'error' => 'Sauvegarde introuvable'];
        }
        if (in_array($b['status'], ['done', 'failed'], true)) {
            return ['status' => $b['status'], 'progress' => self::label($b), 'error' => $b['error']];
        }
        $site = Site::find((int) $b['site_id']);
        if ($site === null) {
            return self::fail($b, 'Site supprimé');
        }

        // Verrou par sauvegarde : le cron et une page ouverte ne doivent pas avancer la même en même temps
        $lockFile = BASE_PATH . '/storage/locks/backup-' . $id . '.lock';
        $lock = @fopen($lockFile, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return ['status' => 'busy', 'progress' => 'Étape en cours (cron ou autre onglet)…'];
        }
        try {
            // Relecture sous verrou : l'autre processus a peut-être avancé entre-temps
            $b = Database::fetch('SELECT * FROM backups WHERE id = ?', [$id]);
            if (in_array($b['status'], ['done', 'failed'], true)) {
                return ['status' => $b['status'], 'progress' => self::label($b), 'error' => $b['error']];
            }
            Database::execute(
                "UPDATE backups SET status = 'running', started_at = COALESCE(started_at, NOW()), updated_at = NOW() WHERE id = ?",
                [$id]
            );
            @set_time_limit(600);
            return $b['type'] === 'db' ? self::stepDb($b, $site) : self::stepFiles($b, $site);
        } catch (AgentException | \RuntimeException $e) {
            return self::fail($b, $e->getMessage());
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    // ------------------------------------------------------------------ base de données

    private static function stepDb(array $b, array $site): array
    {
        $rel = $b['file_path'] ?: self::relPath($b, 'db', '.sql.gz');
        $final = self::root() . '/' . $rel;
        self::ensureDir(dirname($final));
        $cursor = $b['cursor_data'] ? json_decode((string) $b['cursor_data'], true) : null;
        $params = $cursor !== null ? ['mode' => 'php', 'cursor' => $cursor] : ['mode' => 'auto'];

        $tmp = $final . '.tmp';
        $headers = AgentClient::for($site)->download('backup_db', $params, $tmp, 600);
        self::append($tmp, $final);

        $parts = (int) $b['parts'] + 1;
        $mode = $headers['x-dg-mode'] ?? ($b['mode'] ?? 'php');
        $next = $headers['x-dg-cursor'] ?? 'done';

        if ($next !== 'done') {
            $decoded = json_decode($next, true);
            if (!is_array($decoded)) {
                throw new \RuntimeException('Curseur de reprise invalide reçu de l\'agent.');
            }
            Database::execute(
                'UPDATE backups SET file_path = ?, mode = ?, parts = ?, cursor_data = ?, updated_at = NOW() WHERE id = ?',
                [$rel, $mode, $parts, json_encode($decoded), $b['id']]
            );
            return ['status' => 'running', 'progress' => "Base : partie $parts (table " . ((int) ($decoded['t'] ?? 0) + 1) . ' / ' . ($headers['x-dg-tables'] ?? '?') . ')'];
        }

        // Vérification : un dump complet se termine toujours par cette ligne
        if (!self::dumpComplete($final)) {
            throw new \RuntimeException('Dump incomplet : la fin du fichier est absente (mysqldump interrompu ou erreur de base).');
        }
        return self::finish($b, $site, $mode, $parts, [['file' => $rel, 'size' => filesize($final), 'sha256' => hash_file('sha256', $final)]]);
    }

    /** Lit la fin d'un .sql.gz pour vérifier la présence de « -- Dump completed ». */
    private static function dumpComplete(string $file): bool
    {
        $gz = @gzopen($file, 'rb');
        if ($gz === false) {
            return false;
        }
        $tail = '';
        while (!gzeof($gz)) {
            $tail = substr($tail . (string) gzread($gz, 1048576), -4096);
        }
        gzclose($gz);
        return str_contains($tail, '-- Dump completed');
    }

    // ------------------------------------------------------------------ fichiers

    private static function stepFiles(array $b, array $site): array
    {
        $offset = $b['cursor_data'] !== null ? (int) json_decode((string) $b['cursor_data'], true) : 0;
        $parts = (int) $b['parts'] + 1;
        $rel = self::relPath($b, 'files', sprintf('-part%03d.zip', $parts));
        $file = self::root() . '/' . $rel;
        self::ensureDir(dirname($file));

        $maxMb = max(10, min(500, (int) Settings::get('backup_part_mb', 50)));
        $headers = AgentClient::for($site)->download('backup_files', ['offset' => $offset, 'max_mb' => $maxMb], $file, 600);
        if ((string) @file_get_contents($file, false, null, 0, 2) !== 'PK') {
            @unlink($file);
            throw new \RuntimeException('L\'archive reçue n\'est pas un fichier zip valide.');
        }

        $info = $b['parts_info'] ? (array) json_decode((string) $b['parts_info'], true) : [];
        $info[] = ['file' => $rel, 'size' => filesize($file), 'sha256' => hash_file('sha256', $file)];
        $next = $headers['x-dg-next-offset'] ?? 'done';
        $total = (int) ($headers['x-dg-total-files'] ?? 0);

        if ($next !== 'done') {
            Database::execute(
                "UPDATE backups SET mode = 'zip', parts = ?, cursor_data = ?, parts_info = ?, file_path = ?, updated_at = NOW() WHERE id = ?",
                [$parts, json_encode((int) $next), json_encode($info), $info[0]['file'], $b['id']]
            );
            return ['status' => 'running', 'progress' => "Fichiers : " . (int) $next . " / $total (partie $parts)"];
        }
        return self::finish($b, $site, 'zip', $parts, $info);
    }

    // ------------------------------------------------------------------ fin, échec

    private static function finish(array $b, array $site, string $mode, int $parts, array $info): array
    {
        $size = array_sum(array_column($info, 'size'));
        Database::execute(
            "UPDATE backups SET status = 'done', mode = ?, parts = ?, parts_info = ?, file_path = ?, size_bytes = ?, sha256 = ?,
                                cursor_data = NULL, error = NULL, finished_at = NOW(), updated_at = NOW() WHERE id = ?",
            [$mode, $parts, json_encode($info), $info[0]['file'], $size, $info[0]['sha256'], $b['id']]
        );

        // Lot complet (base + fichiers terminés) : on met à jour le site et on applique la rétention
        $pending = (int) Database::value("SELECT COUNT(*) FROM backups WHERE batch = ? AND status <> 'done'", [$b['batch']]);
        if ($pending === 0) {
            Database::execute(
                "UPDATE sites SET last_backup_at = NOW(), last_backup_status = 'ok', last_backup_error = NULL WHERE id = ?",
                [$site['id']]
            );
            Retention::apply((int) $site['id']);
        }
        return ['status' => 'done', 'progress' => ($b['type'] === 'db' ? 'Base' : 'Fichiers') . ' : terminé (' . format_bytes($size) . ')'];
    }

    private static function fail(array $b, string $message): array
    {
        $attempts = (int) $b['attempts'] + 1;
        // On supprime les fichiers partiels : une sauvegarde à moitié faite ne doit pas servir à une restauration
        foreach (self::files($b) as $f) {
            @unlink(self::root() . '/' . $f);
        }
        if ($b['file_path']) {
            @unlink(self::root() . '/' . $b['file_path'] . '.tmp');
        }
        Database::execute(
            "UPDATE backups SET status = 'failed', error = ?, attempts = ?, finished_at = NOW(), updated_at = NOW() WHERE id = ?",
            [mb_substr($message, 0, 255), $attempts, $b['id']]
        );
        // Le reste du lot est abandonné aussi
        Database::execute(
            "UPDATE backups SET status = 'failed', error = 'Lot abandonné (une autre partie a échoué)', finished_at = NOW()
             WHERE batch = ? AND status IN ('pending', 'running') AND id <> ?",
            [$b['batch'], $b['id']]
        );
        Database::execute(
            "UPDATE sites SET last_backup_status = 'failed', last_backup_error = ? WHERE id = ?",
            [mb_substr($message, 0, 255), $b['site_id']]
        );
        Logger::error('Sauvegarde #' . $b['id'] . ' échouée : ' . $message);
        return ['status' => 'failed', 'progress' => '', 'error' => $message];
    }

    // ------------------------------------------------------------------ file d'attente (cron)

    /**
     * Fait avancer les sauvegardes en attente pendant $budget secondes au plus.
     * @return array{steps:int, done:int, failed:int}
     */
    public static function processQueue(int $budget): array
    {
        $start = time();
        $stats = ['steps' => 0, 'done' => 0, 'failed' => 0];
        $busy = [];
        while (time() - $start < $budget) {
            $b = Database::fetch(
                "SELECT id FROM backups WHERE status IN ('pending', 'running')"
                . ($busy ? ' AND id NOT IN (' . implode(',', array_map('intval', $busy)) . ')' : '')
                . ' ORDER BY created_at, id LIMIT 1'
            );
            if ($b === null) {
                break;
            }
            $r = self::step((int) $b['id']);
            if ($r['status'] === 'busy') {
                $busy[] = (int) $b['id']; // une page s'en occupe : on passe à la suivante
                continue;
            }
            $stats['steps']++;
            if ($r['status'] === 'done') {
                $stats['done']++;
            } elseif ($r['status'] === 'failed') {
                $stats['failed']++;
            }
        }
        return $stats;
    }

    /** Sauvegardes « en cours » abandonnées (page fermée pendant l'exécution…) : échec après 3 tentatives. */
    public static function failStale(): void
    {
        foreach (Database::fetchAll(
            "SELECT * FROM backups WHERE status = 'running' AND updated_at < ?",
            [date('Y-m-d H:i:s', time() - self::STALE_AFTER)]
        ) as $b) {
            if ((int) $b['attempts'] + 1 >= self::MAX_ATTEMPTS) {
                self::fail($b, 'Sauvegarde interrompue à plusieurs reprises.');
            } else {
                Database::execute("UPDATE backups SET status = 'pending', attempts = attempts + 1 WHERE id = ?", [$b['id']]);
            }
        }
    }

    // ------------------------------------------------------------------ outils

    /** Fichiers produits par une sauvegarde (chemins relatifs à storage/backups). */
    public static function files(array $b): array
    {
        $info = $b['parts_info'] ? (array) json_decode((string) $b['parts_info'], true) : [];
        $files = array_column($info, 'file');
        if (!$files && $b['file_path']) {
            $files[] = $b['file_path'];
        }
        return $files;
    }

    /** Chemin absolu sûr d'un fichier de sauvegarde (refuse toute sortie du dossier). */
    public static function absolute(string $rel): ?string
    {
        $root = realpath(self::root());
        $path = realpath(self::root() . '/' . $rel);
        return ($root && $path && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path)) ? $path : null;
    }

    /**
     * Chemin relatif d'un fichier de sauvegarde. Le dossier porte l'id ET le nom du site
     * (ex. site-13-client-react) pour rester lisible une fois copié sur un disque externe.
     */
    private static function relPath(array $b, string $type, string $suffix): string
    {
        return self::siteDir((int) $b['site_id']) . '/' . date('Y-m-d_Hi', strtotime($b['created_at'])) . '_' . $type . '_' . $b['kind'] . '_' . $b['id'] . $suffix;
    }

    /** Nom du dossier d'un site dans storage/backups : « site-{id}-{nom-du-site} ». */
    public static function siteDir(int $siteId): string
    {
        $name = (string) Database::value('SELECT name FROM sites WHERE id = ?', [$siteId]);
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: $name;
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        return 'site-' . $siteId . ($slug !== '' ? '-' . substr($slug, 0, 40) : '');
    }

    private static function label(array $b): string
    {
        return $b['status'] === 'done' ? 'Terminé (' . format_bytes((int) $b['size_bytes']) . ')' : (string) $b['error'];
    }

    private static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Impossible de créer le dossier de sauvegarde (droits d\'écriture sur storage/backups).');
        }
    }

    /** Ajoute le contenu de $from à la fin de $to (membres gzip concaténés = fichier valide), puis supprime $from. */
    private static function append(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = fopen($to, 'ab');
        if ($in === false || $out === false) {
            throw new \RuntimeException('Écriture de la sauvegarde impossible.');
        }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        @unlink($from);
    }
}
