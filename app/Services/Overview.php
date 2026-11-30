<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Settings;
use App\Models\Alert;
use App\Models\Site;

/**
 * Données de la vue d'ensemble : compteurs, tableau des sites, alertes récentes, tâches planifiées.
 * Utilisé par la page et par la mise à jour automatique (fetch toutes les 60 s).
 */
final class Overview
{
    public static function data(): array
    {
        $sites = Site::all();
        $alertsBySite = Alert::openBySite();

        $rows = [];
        $online = 0;
        $withBackup = 0;
        $backupOk = 0;
        foreach ($sites as $site) {
            $d = SiteStatus::describe($site, $alertsBySite[(int) $site['id']] ?? []);
            $rows[] = ['site' => $site, 'd' => $d];
            // Comme sur la maquette : « En ligne » compte les sites au badge « En ligne »
            if ($d['state'] === 'ok') {
                $online++;
            }
            if ($site['backup_frequency'] !== 'none' && SiteStatus::backupCapable($site)) {
                $withBackup++;
                if (SiteStatus::backupFresh($site)) {
                    $backupOk++;
                }
            }
        }

        // Tri : hors ligne d'abord, puis à surveiller, puis le reste par nom
        $order = ['down' => 0, 'warn' => 1, 'neutral' => 2, 'ok' => 3];
        usort($rows, static fn ($a, $b) => [$order[$a['d']['state']], $a['site']['name']] <=> [$order[$b['d']['state']], $b['site']['name']]);

        return [
            'kpis' => [
                'sites'       => count($sites),
                'online'      => $online,
                'alerts'      => Alert::countOpen(),
                'backup_ok'   => $backupOk,
                'backup_total'=> $withBackup,
            ],
            'rows'   => $rows,
            'alerts' => Alert::recent(5),
            'tasks'  => self::tasks($sites),
            'demo'   => Settings::get('demo_enabled', '0') === '1',
        ];
    }

    /** Prochaines tâches planifiées (affichage indicatif, l'exécution réelle est faite par le cron). */
    private static function tasks(array $sites): array
    {
        $tasks = [];
        $daily = count(array_filter($sites, static fn ($s) => $s['backup_frequency'] === 'daily'));
        $weekly = count(array_filter($sites, static fn ($s) => $s['backup_frequency'] === 'weekly'));
        if ($daily > 0) {
            $tasks[] = ['label' => 'Sauvegarde nocturne (' . $daily . ' site' . ($daily > 1 ? 's' : '') . ')', 'when' => '02:00'];
        }
        if ($weekly > 0) {
            $tasks[] = ['label' => 'Sauvegarde hebdomadaire (' . $weekly . ')', 'when' => 'dim. 03:00'];
        }
        $tasks[] = ['label' => 'Contrôle d\'intégrité', 'when' => '04:00'];
        $tasks[] = ['label' => 'Contrôle SSL et domaines', 'when' => '06:00'];
        $tasks[] = ['label' => 'Rapports mensuels clients', 'when' => date('01/m', strtotime('first day of next month'))];
        return $tasks;
    }

    /** Libellé « il y a X min » du dernier passage du cron (ou du dernier contrôle connu). */
    public static function lastCheck(): array
    {
        $last = Settings::get('cron_last_run');
        if ($last === null) {
            $last = Database::value('SELECT MAX(last_check_at) FROM sites WHERE is_demo = 0');
        }
        if ($last === null) {
            return ['label' => "aucun pour l'instant", 'state' => 'neutral'];
        }
        // Plus de 15 minutes sans passage : le cron ne tourne probablement plus
        $stale = time() - strtotime((string) $last) > 900;
        return ['label' => ago((string) $last), 'state' => $stale ? 'warn' : 'ok'];
    }
}
