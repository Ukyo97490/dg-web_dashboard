<?php
declare(strict_types=1);

namespace App\Services\Agent;

use App\Core\Database;
use App\Core\Settings;
use App\Models\Site;

/**
 * Opérations de haut niveau sur l'agent : génération du fichier, actions status et errors,
 * mise à jour des infos serveur du site.
 */
final class AgentService
{
    /** Contenu de dgagent.php prêt à déposer, configuré avec la clé du site. */
    public static function generate(array $site, string $adminIp): string
    {
        return self::build((string) Site::agentKey($site), (int) $site['id'], $adminIp);
    }

    /**
     * Construit le fichier agent à partir d'une clé (utilisé aussi avant la création du site,
     * avec la clé réservée par le formulaire « Ajouter un site »).
     */
    public static function build(string $key, int $siteId, string $adminIp): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $key)) {
            throw new AgentException('Clé d\'agent invalide.');
        }
        $template = (string) file_get_contents(BASE_PATH . '/agent/dgagent.template.php');
        // Seules des valeurs strictement validées sont injectées dans le code PHP généré.
        $ips = array_filter(array_map('trim', explode(',', $adminIp)), static fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false);
        return strtr($template, [
            '{{DGAGENT_KEY}}'      => $key,
            '{{DGAGENT_SITE_ID}}'  => $siteId > 0 ? (string) $siteId : 'nouveau',
            '{{DGAGENT_ADMIN_IP}}' => implode(',', $ips),
        ]);
    }

    // ------------------------------------------------------------------ clé réservée (formulaire d'ajout)

    /**
     * Réserve une clé pour un site pas encore créé. Elle est gardée en session (2 h max)
     * et reprise par SitesController::store() si le formulaire renvoie le même jeton.
     */
    public static function reserveKey(): string
    {
        $now = time();
        $pending = array_filter($_SESSION['pending_agent'] ?? [], static fn ($p) => $now - $p['at'] < 7200);
        $pending = array_slice($pending, -4, null, true); // pas plus de 5 formulaires ouverts à la fois
        $token = bin2hex(random_bytes(16));
        $pending[$token] = ['key' => Site::newAgentKey(), 'at' => $now];
        $_SESSION['pending_agent'] = $pending;
        return $token;
    }

    /** Clé réservée pour ce jeton, ou null (jeton inconnu ou expiré). */
    public static function reservedKey(string $token): ?string
    {
        $p = $_SESSION['pending_agent'][$token] ?? null;
        return ($p !== null && time() - $p['at'] < 7200) ? $p['key'] : null;
    }

    public static function releaseKey(string $token): void
    {
        unset($_SESSION['pending_agent'][$token]);
    }

    /** IP(s) à autoriser pendant la maintenance : réglage admin_ip, sinon l'IP actuelle. */
    public static function adminIp(): string
    {
        $ip = trim((string) Settings::get('admin_ip', ''));
        return $ip !== '' ? $ip : client_ip();
    }

    /**
     * Action « status » : met à jour version PHP, CMS, infos serveur. Renvoie les données reçues.
     * @throws AgentException
     */
    public static function status(array $site): array
    {
        try {
            $data = AgentClient::for($site)->call('status', [], 20);
        } catch (AgentException $e) {
            self::recordFailure($site, $e->getMessage());
            throw $e;
        }
        $now = date('Y-m-d H:i:s');
        $cms = $data['cms']['version'] ?? null;
        Database::execute(
            'UPDATE sites SET php_version = ?, cms_version = ?, agent_version = ?, agent_last_ok_at = ?, agent_checked_at = ?,
                              agent_error = NULL, server_info = ? WHERE id = ?',
            [
                mb_substr((string) ($data['php_version'] ?? ''), 0, 20) ?: null,
                $cms !== null ? mb_substr((string) $cms, 0, 40) : null,
                mb_substr((string) ($data['_agent_version'] ?? ''), 0, 20) ?: null,
                $now, $now,
                json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $site['id'],
            ]
        );
        Database::insert('checks', [
            'site_id' => (int) $site['id'], 'type' => 'agent_status', 'ok' => 1,
            'detail' => json_encode(['php' => $data['php_version'] ?? null, 'disk_free' => $data['disk_free_bytes'] ?? null,
                                     'db_size' => $data['db']['size_bytes'] ?? null], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
        ]);
        return $data;
    }

    /**
     * Action « errors » : dernières lignes des logs PHP du site.
     * @throws AgentException
     */
    public static function errors(array $site, int $lines = 100): array
    {
        return AgentClient::for($site)->call('errors', ['lines' => $lines]);
    }

    /**
     * Active la page de maintenance (503 + Retry-After) sur le site, sauf pour l'IP de l'administrateur.
     * @throws AgentException
     */
    public static function maintenanceOn(array $site, string $message = ''): array
    {
        $params = ['ip' => client_ip(), 'retry_after' => 3600];
        if (trim($message) !== '') {
            $params['message'] = mb_substr(trim($message), 0, 500);
        }
        $data = AgentClient::for($site)->call('maintenance_on', $params);
        Database::execute('UPDATE sites SET maintenance_on = 1, maintenance_since = NOW() WHERE id = ?', [$site['id']]);
        return $data;
    }

    /** @throws AgentException */
    public static function maintenanceOff(array $site): array
    {
        $data = AgentClient::for($site)->call('maintenance_off');
        Database::execute('UPDATE sites SET maintenance_on = 0, maintenance_since = NULL WHERE id = ?', [$site['id']]);
        return $data;
    }

    /**
     * Vide les caches connus du site (Laravel, WordPress, cache/ générique, OPcache).
     * @throws AgentException
     */
    public static function cacheClear(array $site): array
    {
        return AgentClient::for($site)->call('cache_clear');
    }

    private static function recordFailure(array $site, string $message): void
    {
        $now = date('Y-m-d H:i:s');
        Database::execute(
            'UPDATE sites SET agent_checked_at = ?, agent_error = ? WHERE id = ?',
            [$now, mb_substr($message, 0, 255), $site['id']]
        );
        // On ne garde un relevé d'échec que si l'agent a déjà fonctionné (sinon il n'est simplement pas encore installé)
        if ($site['agent_last_ok_at'] !== null) {
            Database::insert('checks', [
                'site_id' => (int) $site['id'], 'type' => 'agent_status', 'ok' => 0,
                'detail' => json_encode(['error' => $message], JSON_UNESCAPED_UNICODE), 'created_at' => $now,
            ]);
        }
    }

    /** Infos serveur décodées de la dernière action status, ou null. */
    public static function serverInfo(array $site): ?array
    {
        $info = $site['server_info'] ? json_decode((string) $site['server_info'], true) : null;
        return is_array($info) ? $info : null;
    }
}
