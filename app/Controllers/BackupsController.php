<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Response;
use App\Models\Site;
use App\Services\Backup\BackupRunner;
use App\Services\Backup\Retention;
use App\Services\SiteStatus;

/**
 * Sauvegardes : liste, lancement manuel, avancement par étapes (fetch), téléchargement, suppression.
 */
final class BackupsController
{
    public function index(): void
    {
        $siteId = (int) ($_GET['site'] ?? 0);
        $backups = Database::fetchAll(
            'SELECT b.*, s.name AS site_name FROM backups b JOIN sites s ON s.id = b.site_id
             WHERE (? = 0 OR b.site_id = ?) ORDER BY b.created_at DESC, b.id DESC LIMIT 300',
            [$siteId, $siteId]
        );
        $usage = Database::fetchAll(
            "SELECT s.id, s.name, COUNT(b.id) AS n, COALESCE(SUM(b.size_bytes), 0) AS bytes, MAX(b.finished_at) AS last
             FROM sites s JOIN backups b ON b.site_id = s.id AND b.status = 'done' AND b.is_demo = 0
             GROUP BY s.id ORDER BY bytes DESC"
        );
        view('backups/index', [
            'title'   => 'Sauvegardes',
            'nav'     => 'backups',
            'backups' => $backups,
            'usage'   => $usage,
            'total'   => array_sum(array_column($usage, 'bytes')),
            'sites'   => Site::all(),
            'siteId'  => $siteId,
            'free'    => @disk_free_space(BackupRunner::root()) ?: null,
        ]);
    }

    /** Lance une sauvegarde manuelle d'un site (exécutée ensuite par la page ou par le cron). */
    public function start(int $siteId): void
    {
        $site = Site::find($siteId);
        if ($site === null) {
            Response::error(404, 'Site introuvable');
        }
        if (!SiteStatus::backupCapable($site) || $site['is_demo']) {
            flash('error', $site['is_demo']
                ? 'Les sites de démonstration ne peuvent pas être sauvegardés.'
                : "Sauvegarde impossible : l'agent doit être installé, connecté et en HTTPS.");
            redirect('/sites/' . $siteId);
        }
        $running = (int) Database::value("SELECT COUNT(*) FROM backups WHERE site_id = ? AND status IN ('pending', 'running')", [$siteId]);
        if ($running > 0) {
            flash('warn', 'Une sauvegarde de ce site est déjà en cours.');
            redirect('/sites/' . $siteId . '#sauvegardes');
        }
        BackupRunner::enqueue($site, 'manual');
        Audit::log('backup.start', $siteId);
        flash('ok', 'Sauvegarde lancée. Vous pouvez rester sur cette page pour suivre l\'avancement, ou la quitter : le cron la terminera.');
        redirect('/sites/' . $siteId . '#sauvegardes');
    }

    /**
     * Lance une sauvegarde manuelle de tous les sites sauvegardables (agent connecté en HTTPS),
     * sauf ceux qui ont déjà une sauvegarde en cours. L'avancement se suit sur la page Sauvegardes.
     */
    public function startAll(): void
    {
        $started = $skipped = $busy = 0;
        foreach (Site::all() as $site) {
            if ($site['is_demo']) {
                continue;
            }
            if (!SiteStatus::backupCapable($site)) {
                $skipped++;
                continue;
            }
            if ((int) Database::value("SELECT COUNT(*) FROM backups WHERE site_id = ? AND status IN ('pending', 'running')", [(int) $site['id']]) > 0) {
                $busy++;
                continue;
            }
            BackupRunner::enqueue($site, 'manual');
            Audit::log('backup.start', (int) $site['id']);
            $started++;
        }
        $msg = $started . ' sauvegarde' . ($started > 1 ? 's lancées' : ' lancée');
        if ($busy) {
            $msg .= ' · ' . $busy . ' déjà en cours';
        }
        if ($skipped) {
            $msg .= ' · ' . $skipped . ' site' . ($skipped > 1 ? 's ignorés' : ' ignoré') . ' (agent non connecté ou sans HTTPS)';
        }
        flash($started ? 'ok' : 'warn', $msg . ($started ? ". Restez sur cette page pour suivre l'avancement, ou quittez-la : le cron les terminera." : '.'));
        redirect('/backups');
    }

    /** Fait avancer une sauvegarde d'une étape (appel fetch répété par la page). */
    public function step(int $id): void
    {
        Response::json(BackupRunner::step($id));
    }

    public function download(int $id): void
    {
        $b = Database::fetch('SELECT b.*, s.name AS site_name FROM backups b JOIN sites s ON s.id = b.site_id WHERE b.id = ?', [$id]);
        if ($b === null || $b['status'] !== 'done') {
            Response::error(404, 'Sauvegarde introuvable');
        }
        $files = BackupRunner::files($b);
        $part = max(0, (int) ($_GET['partie'] ?? 0));
        $abs = isset($files[$part]) ? BackupRunner::absolute($files[$part]) : null;
        if ($abs === null) {
            Response::error(404, 'Fichier de sauvegarde absent du serveur');
        }
        Audit::log('backup.download', (int) $b['site_id'], ['backup' => $id, 'part' => $part]);

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', (string) $b['site_name']) ?: 'site';
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-') ?: 'site';
        @set_time_limit(0);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $slug . '_' . basename($abs) . '"');
        header('Content-Length: ' . filesize($abs));
        header('Cache-Control: no-store');
        readfile($abs);
        exit;
    }

    /** Supprime une sauvegarde (le lot entier : base + fichiers). */
    public function delete(int $id): void
    {
        $b = Database::fetch('SELECT * FROM backups WHERE id = ?', [$id]);
        if ($b === null) {
            Response::error(404, 'Sauvegarde introuvable');
        }
        if (in_array($b['status'], ['pending', 'running'], true)) {
            flash('error', 'Impossible de supprimer une sauvegarde en cours.');
        } else {
            if ($b['batch']) {
                Retention::deleteBatch((string) $b['batch']);
            } else {
                Retention::deleteFiles($b);
                Database::execute('DELETE FROM backups WHERE id = ?', [$id]);
            }
            Audit::log('backup.delete', (int) $b['site_id'], ['backup' => $id]);
            flash('ok', 'Sauvegarde supprimée.');
        }
        $back = (string) ($_POST['back'] ?? '/backups');
        redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : '/backups');
    }
}
