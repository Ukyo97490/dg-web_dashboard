<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Settings;
use App\Services\Security\Crypto;
use App\Models\Site;

/**
 * Données de démonstration (activables / désactivables depuis la vue d'ensemble ou les réglages).
 * Toutes les lignes créées portent is_demo = 1 : la désactivation les supprime sans toucher aux vrais sites.
 * Les sites de démo ne sont jamais contrôlés par le cron.
 */
final class Demo
{
    public static function enabled(): bool
    {
        return Settings::get('demo_enabled', '0') === '1';
    }

    public static function enable(): void
    {
        if (self::enabled()) {
            return;
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $now = time();
            $at = static fn (int $secondsAgo): string => date('Y-m-d H:i:s', $now - $secondsAgo);
            $in = static fn (int $days): string => date('Y-m-d H:i:s', $now + $days * 86400 + 3600);

            // [nom, stack, détail, client, statut, ms, SSL (j), dernière sauvegarde (s), PHP, échecs, code]
            $sites = [
                ['DG-Web',            'php',       '',       'DG-Web',            'ok',   182, 74, 2 * 3600,  '8.3.14', 0, 200],
                ['LunetteBar',        'php',       '',       'LunetteBar',        'ok',   240, 51, 3 * 3600,  '8.2.26', 0, 200],
                ['7Rise',             'laravel',   '',       '7Rise',             'ok',   310, 6,  5 * 3600,  '8.2.26', 0, 200],
                ['Massalé chez Suzy', 'php',       '',       'Massalé chez Suzy', 'ok',   205, 88, 4 * 3600,  '8.3.14', 0, 200],
                ['Cabinet Selva',     'wordpress', '',       'Cabinet Selva',     'down', null, 33, 2 * 86400, '7.4.33', 2, 503],
                ['LB Pyjama',         'php',       'Stripe', 'LB Pyjama',         'ok',   268, 62, 3600,      '8.3.14', 0, 200],
            ];

            $ids = [];
            foreach ($sites as $i => [$name, $stack, $detail, $client, $status, $ms, $ssl, $backupAgo, $php, $fails, $code]) {
                $clientId = Database::value('SELECT id FROM clients WHERE name = ?', [$client]);
                if ($clientId === null) {
                    $clientId = Database::insert('clients', ['name' => $client, 'is_demo' => 1, 'created_at' => $at(90 * 86400)]);
                }
                $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: $name;
                $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
                $ids[$name] = Database::insert('sites', [
                    'client_id'         => (int) $clientId,
                    'name'              => $name,
                    'url'               => 'https://' . $slug . '.demo.invalid',
                    'stack'             => $stack,
                    'stack_detail'      => $detail,
                    'host'              => 'O2switch',
                    'notes'             => 'Site de démonstration.',
                    'agent_url'         => 'https://' . $slug . '.demo.invalid/dgagent.php',
                    'agent_key'         => Crypto::encrypt(Site::newAgentKey()),
                    'backup_frequency'  => 'daily',
                    'backup_scope'      => $i % 2 === 0 ? 'full' : 'db',
                    'status'            => $status,
                    'fail_count'        => $fails,
                    'last_http_code'    => $code,
                    'last_response_ms'  => $ms,
                    'last_error'        => $status === 'down' ? 'Erreur 503 (Service Unavailable)' : null,
                    'last_check_at'     => $at(120),
                    'ssl_expires_at'    => $in($ssl),
                    'domain_expires_at' => $in(120 + $i * 37),
                    'php_version'       => $php,
                    'cms_version'       => $stack === 'wordpress' ? '6.4.3' : ($stack === 'laravel' ? '11.31.0' : null),
                    'last_backup_at'    => $at($backupAgo),
                    'is_demo'           => 1,
                    'created_at'        => $at(90 * 86400),
                ]);
            }

            // Historique de 30 jours (un relevé par heure), pour les graphiques de la fiche site
            foreach ($sites as [$name, , , , $status, $ms]) {
                $siteId = $ids[$name];
                $base = $ms ?? 280;
                $values = [];
                $params = [];
                for ($h = 30 * 24; $h >= 0; $h--) {
                    $ts = $now - $h * 3600;
                    // Petite panne simulée sur certains sites, et Selva en panne depuis 20 min
                    $ok = !($name === 'Cabinet Selva' && $h === 0) && !($name === '7Rise' && $h >= 200 && $h <= 201);
                    $values[] = '(?, ?, ?, ?, ?, ?)';
                    array_push($params, $siteId, 'http', $ok ? 1 : 0, $ok ? 200 : 503,
                        $ok ? max(60, (int) ($base + random_int(-40, 60) + 30 * sin($h / 7))) : null,
                        date('Y-m-d H:i:s', $ts));
                }
                foreach (array_chunk($values, 200) as $k => $chunk) {
                    Database::query(
                        'INSERT INTO checks (site_id, type, ok, http_code, response_ms, created_at) VALUES ' . implode(',', $chunk),
                        array_slice($params, $k * 200 * 6, count($chunk) * 6)
                    );
                }
            }

            // Sauvegardes des 7 derniers jours
            foreach ($sites as [$name, , , , , , , $backupAgo]) {
                for ($d = 0; $d < 7; $d++) {
                    $ts = $now - $backupAgo - $d * 86400;
                    Database::insert('backups', [
                        'site_id' => $ids[$name], 'type' => 'db', 'kind' => 'daily', 'status' => 'done',
                        'size_bytes' => random_int(2, 60) * 1048576, 'parts' => 1,
                        'started_at' => date('Y-m-d H:i:s', $ts - 40), 'finished_at' => date('Y-m-d H:i:s', $ts),
                        'created_at' => date('Y-m-d H:i:s', $ts - 40), 'is_demo' => 1,
                    ]);
                }
            }

            // Alertes (comme sur la maquette)
            $alerts = [
                ['Cabinet Selva', 'down', 'down', 'Cabinet Selva ne répond plus', 'Erreur 503', 'open', 12 * 60],
                ['7Rise', 'ssl_expiry', 'warn', '7Rise : SSL expire dans 6 jours', 'Renouvellement à vérifier', 'open', 3 * 3600],
                ['Cabinet Selva', 'backup_late', 'warn', 'Cabinet Selva : sauvegarde en retard', 'Dernière il y a 2 jours', 'open', 6 * 3600],
                ['LunetteBar', 'php_errors', 'info', 'LunetteBar : 3 erreurs PHP', 'Depuis hier · non bloquant', 'acknowledged', 20 * 3600],
            ];
            foreach ($alerts as [$name, $type, $sev, $title, $detail, $state, $ago]) {
                Database::insert('alerts', [
                    'site_id' => $ids[$name], 'type' => $type, 'severity' => $sev, 'title' => $title, 'detail' => $detail,
                    'state' => $state, 'first_seen_at' => $at($ago), 'last_seen_at' => $at(120),
                    'acknowledged_at' => $state === 'acknowledged' ? $at($ago - 600) : null, 'is_demo' => 1,
                ]);
            }

            Settings::set('demo_enabled', '1');
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function disable(): void
    {
        // Les relevés, alertes et sauvegardes des sites de démo partent avec eux (cascade)
        Database::execute('DELETE FROM sites WHERE is_demo = 1');
        Database::execute('DELETE FROM alerts WHERE is_demo = 1');
        Database::execute('DELETE FROM clients WHERE is_demo = 1 AND id NOT IN (SELECT client_id FROM (SELECT DISTINCT client_id FROM sites WHERE client_id IS NOT NULL) t)');
        Settings::set('demo_enabled', '0');
    }
}
