<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Services\Agent\AgentClient;
use App\Services\Agent\AgentException;

/**
 * Contrôle d'intégrité des fichiers d'un site.
 *
 * L'agent renvoie l'empreinte SHA-256 de chaque fichier PHP, JS et .htaccess.
 * On compare avec le relevé précédent (storage/integrity/site-{id}.json.gz) :
 * fichiers ajoutés, modifiés, supprimés. Le nouveau relevé devient la référence.
 *
 * Tant que des changements n'ont pas été validés par l'administrateur, le site est
 * « changed » et une alerte reste ouverte. Une mise à jour légitime (WordPress, déploiement)
 * se valide d'un clic ; une modification inattendue peut signaler un piratage.
 */
final class Integrity
{
    /** Nombre maximal de fichiers listés par catégorie dans le détail (les compteurs restent exacts). */
    private const MAX_LISTED = 300;

    public static function snapshotPath(int $siteId): string
    {
        return BASE_PATH . '/storage/integrity/site-' . $siteId . '.json.gz';
    }

    /**
     * Lance un contrôle et enregistre le résultat.
     * @return array la ligne integrity_runs créée
     * @throws AgentException
     */
    public static function run(array $site): array
    {
        $id = (int) $site['id'];
        try {
            $data = AgentClient::for($site)->call('integrity', [], 90);
        } catch (AgentException $e) {
            Database::execute(
                "UPDATE sites SET integrity_checked_at = NOW(), integrity_status = IF(integrity_status = 'changed', 'changed', 'error') WHERE id = ?",
                [$id]
            );
            Database::insert('integrity_runs', ['site_id' => $id, 'error' => mb_substr($e->getMessage(), 0, 255), 'created_at' => date('Y-m-d H:i:s')]);
            throw $e;
        }

        $current = self::filter((array) ($data['files'] ?? []), $site);
        $truncated = !empty($data['truncated']);
        $previous = self::loadSnapshot($id);

        $added = $modified = $removed = [];
        if ($previous !== null) {
            foreach ($current as $file => $hash) {
                if (!isset($previous[$file])) {
                    $added[] = $file;
                } elseif ($previous[$file] !== $hash) {
                    $modified[] = $file;
                }
            }
            // Un relevé incomplet ne permet pas de conclure qu'un fichier a disparu
            if (!$truncated) {
                $removed = array_keys(array_diff_key($previous, $current));
            }
        }

        // Nouvelle référence. Si le relevé est incomplet, on conserve les empreintes non relues.
        self::saveSnapshot($id, $truncated && $previous !== null ? array_merge($previous, $current) : $current);

        $changes = count($added) + count($modified) + count($removed);
        $runId = Database::insert('integrity_runs', [
            'site_id'     => $id,
            'files_count' => count($current),
            'added'       => count($added),
            'modified'    => count($modified),
            'removed'     => count($removed),
            'truncated'   => $truncated ? 1 : 0,
            'is_baseline' => $previous === null ? 1 : 0,
            'details'     => $changes ? json_encode([
                'added'    => array_slice($added, 0, self::MAX_LISTED),
                'modified' => array_slice($modified, 0, self::MAX_LISTED),
                'removed'  => array_slice($removed, 0, self::MAX_LISTED),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        // Les changements non validés s'additionnent jusqu'à validation
        if ($changes > 0) {
            Database::execute(
                "UPDATE sites SET integrity_checked_at = NOW(), integrity_status = 'changed', integrity_changes = integrity_changes + ? WHERE id = ?",
                [$changes, $id]
            );
        } else {
            Database::execute(
                "UPDATE sites SET integrity_checked_at = NOW(), integrity_status = IF(integrity_status = 'changed', 'changed', 'ok') WHERE id = ?",
                [$id]
            );
        }
        return Database::fetch('SELECT * FROM integrity_runs WHERE id = ?', [$runId]);
    }

    /** L'administrateur valide les changements constatés : le site repasse « ok ». */
    public static function accept(int $siteId): void
    {
        Database::execute(
            'UPDATE integrity_runs SET accepted_at = NOW(), accepted_by = ? WHERE site_id = ? AND accepted_at IS NULL AND (added + modified + removed) > 0',
            [Auth::id(), $siteId]
        );
        Database::execute("UPDATE sites SET integrity_status = 'ok', integrity_changes = 0 WHERE id = ?", [$siteId]);
    }

    /** Relevés non validés contenant des changements (les plus récents d'abord). */
    public static function pendingRuns(int $siteId): array
    {
        return Database::fetchAll(
            'SELECT * FROM integrity_runs WHERE site_id = ? AND accepted_at IS NULL AND (added + modified + removed) > 0
             ORDER BY created_at DESC LIMIT 20',
            [$siteId]
        );
    }

    public static function lastRun(int $siteId): ?array
    {
        return Database::fetch('SELECT * FROM integrity_runs WHERE site_id = ? ORDER BY id DESC LIMIT 1', [$siteId]);
    }

    /** Retire les fichiers propres au dashboard (l'agent lui-même change quand on le régénère). */
    private static function filter(array $files, array $site): array
    {
        $agent = basename((string) parse_url((string) $site['agent_url'], PHP_URL_PATH)) ?: 'dgagent.php';
        $out = [];
        foreach ($files as $file => $hash) {
            $file = (string) $file;
            if (basename($file) === $agent || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/', $hash)) {
                continue;
            }
            $out[$file] = $hash;
        }
        ksort($out, SORT_STRING);
        return $out;
    }

    private static function loadSnapshot(int $siteId): ?array
    {
        $file = self::snapshotPath($siteId);
        if (!is_file($file)) {
            return null;
        }
        $json = @gzdecode((string) file_get_contents($file));
        $data = $json !== false ? json_decode($json, true) : null;
        return is_array($data) ? $data : null;
    }

    private static function saveSnapshot(int $siteId, array $files): void
    {
        $file = self::snapshotPath($siteId);
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0700, true);
        }
        file_put_contents($file . '.tmp', gzencode(json_encode($files, JSON_UNESCAPED_SLASHES), 6), LOCK_EX);
        rename($file . '.tmp', $file);
    }

    public static function deleteSnapshot(int $siteId): void
    {
        @unlink(self::snapshotPath($siteId));
    }
}
