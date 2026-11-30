<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Response;

/**
 * Page Alertes : liste par état et action « Marquer comme traitée ».
 */
final class AlertsController
{
    private const TABS = ['open' => 'Ouvertes', 'acknowledged' => 'Traitées', 'resolved' => 'Résolues'];

    public function index(): void
    {
        $tab = (string) ($_GET['etat'] ?? 'open');
        if (!isset(self::TABS[$tab])) {
            $tab = 'open';
        }
        $order = $tab === 'resolved' ? 'a.resolved_at DESC' : "FIELD(a.severity, 'down', 'warn', 'info'), a.first_seen_at DESC";
        $alerts = Database::fetchAll(
            "SELECT a.*, s.name AS site_name, u.name AS ack_name FROM alerts a
             LEFT JOIN sites s ON s.id = a.site_id LEFT JOIN users u ON u.id = a.acknowledged_by
             WHERE a.state = ? ORDER BY $order LIMIT 200",
            [$tab]
        );
        $counts = array_column(Database::fetchAll('SELECT state, COUNT(*) AS n FROM alerts GROUP BY state'), 'n', 'state');
        view('alerts/index', [
            'title'  => 'Alertes',
            'nav'    => 'alerts',
            'tab'    => $tab,
            'tabs'   => self::TABS,
            'counts' => $counts,
            'alerts' => $alerts,
        ]);
    }

    /** Marque une alerte comme traitée : plus de rappel, elle se résoudra seule quand le problème disparaîtra. */
    public function acknowledge(int $id): void
    {
        $alert = Database::fetch('SELECT * FROM alerts WHERE id = ?', [$id]);
        if ($alert === null) {
            Response::error(404, 'Alerte introuvable');
        }
        if ($alert['state'] === 'open') {
            Database::execute(
                "UPDATE alerts SET state = 'acknowledged', acknowledged_at = NOW(), acknowledged_by = ? WHERE id = ?",
                [Auth::id(), $id]
            );
            Audit::log('alert.acknowledge', $alert['site_id'] ? (int) $alert['site_id'] : null, ['alert' => $id, 'title' => $alert['title']]);
            flash('ok', 'Alerte marquée comme traitée.');
        }
        $back = (string) ($_POST['back'] ?? '/alerts');
        redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : '/alerts');
    }
}
