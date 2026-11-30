<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Journal d'audit : qui a fait quoi, quand et depuis quelle IP.
 * Exemples d'actions : auth.login, auth.login_failed, site.create, agent.backup_db…
 */
final class Audit
{
    public static function log(string $action, ?int $siteId = null, array $details = [], ?int $userId = null): void
    {
        try {
            Database::insert('audit_log', [
                'user_id'    => $userId ?? Auth::id(),
                'site_id'    => $siteId,
                'action'     => mb_substr($action, 0, 64),
                'details'    => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                'ip'         => client_ip(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Le journal ne doit jamais bloquer l'action elle-même : on trace l'erreur et on continue.
            Logger::error('Audit impossible : ' . $e->getMessage());
        }
    }
}
