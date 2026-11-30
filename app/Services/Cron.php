<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Migrator;
use App\Core\Settings;
use App\Services\Agent\AgentException;
use App\Services\Agent\AgentService;
use App\Services\Alerts\AlertEngine;
use App\Services\Alerts\Notifier;
use App\Services\Backup\BackupRunner;
use App\Services\Backup\BackupScheduler;
use App\Services\Thumbnailer;
use App\Services\Integrity;

/**
 * Tâches de fond, appelées toutes les 5 minutes par cron/run.php.
 *
 * À chaque passage :
 *  1. disponibilité HTTP de tous les sites actifs (en parallèle) ;
 *  2. SSL et nom de domaine des sites dont le dernier relevé date de plus de 24 h
 *     (par petits lots, à partir de 6 h du matin, pour ne pas surcharger le mutualisé ni les registres) ;
 *  3. évaluation des alertes et envoi des notifications ;
 *  4. une fois par jour : purge des vieux relevés.
 */
final class Cron
{
    /** Nombre maximal de contrôles SSL / domaine par passage. */
    private const DAILY_BATCH = 10;
    /** Heure à partir de laquelle on lance les contrôles quotidiens (sauf site jamais contrôlé). */
    private const DAILY_HOUR = 6;
    /** Nombre maximal d'agents interrogés par passage. */
    private const AGENT_BATCH = 8;

    /** @return string[] lignes de compte rendu */
    public static function run(): array
    {
        $start = time();
        $report = [];
        $done = Database::pdo()->query('SELECT version FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN);
        if ((new Migrator(Database::pdo()))->pending($done)) {
            return ['Migrations en attente : connectez-vous au dashboard pour appliquer la mise à jour. Contrôles suspendus.'];
        }

        $sites = Monitor::activeSites();

        // 1. Disponibilité
        $http = Monitor::runHttp($sites);
        $report[] = sprintf('HTTP : %d site(s) contrôlé(s), %d en échec', $http['checked'], $http['failed']);

        // 2. SSL et domaine (quotidien)
        $limit = date('Y-m-d H:i:s', time() - 86400);
        $dailyTime = (int) date('G') >= self::DAILY_HOUR;
        $ssl = $dom = 0;
        foreach ($sites as $site) {
            $sslDue = str_starts_with($site['url'], 'https://')
                && ($site['ssl_checked_at'] === null || ($dailyTime && $site['ssl_checked_at'] < $limit));
            if ($sslDue && $ssl < self::DAILY_BATCH) {
                Monitor::runSsl($site);
                $ssl++;
            }
            $domDue = $site['domain_checked_at'] === null || ($dailyTime && $site['domain_checked_at'] < $limit);
            if ($domDue && $dom < self::DAILY_BATCH) {
                Monitor::runDomain($site);
                $dom++;
            }
        }
        if ($ssl || $dom) {
            $report[] = "Contrôles quotidiens : $ssl SSL, $dom domaine(s)";
        }

        // 2 bis. Agent : action « status » toutes les heures, pour les sites dont l'agent a déjà répondu
        $report[] = self::agentStatus($sites);

        // 2 ter. Intégrité des fichiers : une fois par jour (à partir de 4 h), 4 sites par passage au maximum
        $report[] = self::integrity($sites);

        // 3. Alertes (sur l'état relu après les contrôles)
        $events = AlertEngine::evaluate(Monitor::activeSites());
        $report[] = sprintf('Alertes : %d ouverte(s), %d résolue(s)', count($events['opened']), count($events['resolved']));
        $report[] = 'Notifications : ' . Notifier::dispatch($events);

        // 3 bis. Miniatures (2 par passage au maximum, rafraîchies chaque semaine)
        if (Thumbnailer::enabled()) {
            $done = $failed = 0;
            foreach (Thumbnailer::due($sites, 2) as $site) {
                Thumbnailer::refresh($site) === null ? $done++ : $failed++;
            }
            if ($done || $failed) {
                $report[] = "Miniatures : $done capturée(s), $failed échec(s)";
            }
        }

        // 3 ter. Sauvegardes : planification, puis exécution par étapes dans le temps restant
        BackupRunner::failStale();
        $queued = BackupScheduler::enqueueDue($sites);
        $budget = 240 - (time() - $start);
        if ($budget > 20) {
            $b = BackupRunner::processQueue($budget);
            if ($queued || $b['steps']) {
                $report[] = sprintf('Sauvegardes : %d lancée(s), %d étape(s), %d terminée(s), %d échec(s)', $queued, $b['steps'], $b['done'], $b['failed']);
            }
        } elseif ($queued) {
            $report[] = "Sauvegardes : $queued lancée(s), exécution au prochain passage";
        }

        // 4. Maintenance quotidienne
        if (Settings::get('cron_daily_last') !== date('Y-m-d')) {
            $report[] = self::purge();
            Settings::set('cron_daily_last', date('Y-m-d'));
        }

        Settings::set('cron_last_run', date('Y-m-d H:i:s'));
        return $report;
    }

    /**
     * Interroge l'agent des sites dont le dernier relevé date de plus d'une heure.
     * Limité à AGENT_BATCH sites par passage pour tenir dans le temps imparti.
     */
    private static function agentStatus(array $sites): string
    {
        $limit = date('Y-m-d H:i:s', time() - 3600);
        $ok = $ko = 0;
        foreach ($sites as $site) {
            if ($ok + $ko >= self::AGENT_BATCH) {
                break;
            }
            if ($site['agent_last_ok_at'] === null || ($site['agent_checked_at'] !== null && $site['agent_checked_at'] >= $limit)) {
                continue; // agent jamais installé, ou relevé récent
            }
            try {
                AgentService::status($site);
                $ok++;
            } catch (AgentException) {
                $ko++;
            }
        }
        return "Agents : $ok relevé(s), $ko échec(s)";
    }

    /** Contrôle d'intégrité quotidien des sites dont l'agent répond. */
    private static function integrity(array $sites): string
    {
        $limit = date('Y-m-d H:i:s', time() - 86400);
        $dailyTime = (int) date('G') >= 4;
        $done = $changed = $ko = 0;
        foreach ($sites as $site) {
            if ($done + $ko >= 4) {
                break;
            }
            if ($site['agent_last_ok_at'] === null) {
                continue;
            }
            // Premier relevé dès que possible ; ensuite une fois par jour à partir de 4 h
            $due = $site['integrity_checked_at'] === null || ($dailyTime && $site['integrity_checked_at'] < $limit);
            if (!$due) {
                continue;
            }
            try {
                $run = Integrity::run($site);
                $done++;
                $changed += ($run['added'] + $run['modified'] + $run['removed']) > 0 ? 1 : 0;
            } catch (AgentException) {
                $ko++;
            }
        }
        return "Intégrité : $done contrôle(s), $changed avec changements, $ko échec(s)";
    }

    /** Purge des données anciennes, selon la rétention configurée. */
    public static function purge(): string
    {
        $days = max(7, (int) Settings::get('retention_days', 90));
        $checks = Database::execute('DELETE FROM checks WHERE created_at < NOW() - INTERVAL ? DAY', [$days]);
        $alerts = Database::execute("DELETE FROM alerts WHERE state = 'resolved' AND resolved_at < NOW() - INTERVAL 365 DAY");
        Database::execute('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        Database::execute('DELETE FROM audit_log WHERE created_at < NOW() - INTERVAL 2 YEAR');
        return "Purge : $checks relevé(s) de plus de $days jours, $alerts alerte(s) résolue(s) de plus d'un an";
    }
}
