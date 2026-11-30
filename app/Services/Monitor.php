<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Site;
use App\Services\Checks\HttpChecker;
use App\Services\Checks\RdapChecker;
use App\Services\Checks\SslChecker;

/**
 * Exécute les contrôles « sans agent » et met à jour l'état courant des sites.
 *
 * Règle anti-fausse alerte : un site n'est déclaré hors ligne qu'après
 * FAILS_BEFORE_DOWN échecs consécutifs. Un seul succès le remet en ligne.
 */
final class Monitor
{
    public const FAILS_BEFORE_DOWN = 2;

    /** Sites réellement contrôlés : ni archivés, ni de démonstration. */
    public static function activeSites(): array
    {
        return Database::fetchAll('SELECT * FROM sites WHERE archived_at IS NULL AND is_demo = 0 ORDER BY id');
    }

    /**
     * Contrôle HTTP de plusieurs sites en parallèle.
     * @return array{checked:int, failed:int}
     */
    public static function runHttp(array $sites): array
    {
        $urls = [];
        foreach ($sites as $s) {
            $urls[(int) $s['id']] = $s['url'];
        }
        $results = HttpChecker::run($urls);
        $byId = array_column($sites, null, 'id');
        $failed = 0;
        foreach ($results as $id => $r) {
            self::recordHttp($byId[$id], $r);
            $failed += $r['ok'] ? 0 : 1;
        }
        return ['checked' => count($results), 'failed' => $failed];
    }

    /** Enregistre un résultat HTTP : relevé historique + état courant du site. */
    public static function recordHttp(array $site, array $r): void
    {
        $now = date('Y-m-d H:i:s');

        // Mode maintenance activé depuis le dashboard : le 503 est attendu, ce n'est pas une panne
        if (!empty($site['maintenance_on']) && !$r['ok'] && (int) $r['code'] === 503) {
            Database::insert('checks', [
                'site_id' => (int) $site['id'], 'type' => 'http', 'ok' => 1, 'http_code' => 503, 'response_ms' => $r['ms'],
                'detail' => json_encode(['maintenance' => true]), 'created_at' => $now,
            ]);
            Database::execute(
                "UPDATE sites SET fail_count = 0, last_http_code = 503, last_response_ms = ?, last_error = 'Mode maintenance (503 attendu)',
                                  last_check_at = ?, status = IF(status = 'down', 'ok', status) WHERE id = ?",
                [$r['ms'], $now, $site['id']]
            );
            return;
        }
        Database::insert('checks', [
            'site_id'     => (int) $site['id'],
            'type'        => 'http',
            'ok'          => $r['ok'] ? 1 : 0,
            'http_code'   => $r['code'],
            'response_ms' => $r['ms'],
            'detail'      => $r['error'] ? json_encode(['error' => $r['error'], 'url' => $r['final_url']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'created_at'  => $now,
        ]);

        if ($r['ok']) {
            Database::execute(
                "UPDATE sites SET status = 'ok', fail_count = 0, last_http_code = ?, last_response_ms = ?, last_error = NULL, last_check_at = ? WHERE id = ?",
                [$r['code'], $r['ms'], $now, $site['id']]
            );
            return;
        }
        $fails = (int) $site['fail_count'] + 1;
        // Avant le 2e échec, on garde le statut précédent (évite les fausses alertes)
        $status = $fails >= self::FAILS_BEFORE_DOWN ? 'down' : $site['status'];
        Database::execute(
            'UPDATE sites SET status = ?, fail_count = ?, last_http_code = ?, last_response_ms = ?, last_error = ?, last_check_at = ? WHERE id = ?',
            [$status, $fails, $r['code'], $r['ms'], mb_substr((string) $r['error'], 0, 255), $now, $site['id']]
        );
    }

    /** Date d'expiration du certificat SSL. */
    public static function runSsl(array $site): array
    {
        $r = SslChecker::check($site['url']);
        $now = date('Y-m-d H:i:s');
        Database::insert('checks', [
            'site_id' => (int) $site['id'], 'type' => 'ssl', 'ok' => $r['ok'] ? 1 : 0,
            'detail'  => json_encode($r, JSON_UNESCAPED_UNICODE), 'created_at' => $now,
        ]);
        Database::execute(
            'UPDATE sites SET ssl_expires_at = COALESCE(?, ssl_expires_at), ssl_issuer = COALESCE(?, ssl_issuer), ssl_checked_at = ? WHERE id = ?',
            [$r['expires_at'], $r['issuer'], $now, $site['id']]
        );
        return $r;
    }

    /** Date d'expiration du nom de domaine (RDAP). */
    public static function runDomain(array $site): array
    {
        $r = RdapChecker::check($site['url']);
        $now = date('Y-m-d H:i:s');
        Database::insert('checks', [
            'site_id' => (int) $site['id'], 'type' => 'domain', 'ok' => $r['ok'] ? 1 : 0,
            'detail'  => json_encode($r, JSON_UNESCAPED_UNICODE), 'created_at' => $now,
        ]);
        Database::execute(
            'UPDATE sites SET domain_expires_at = COALESCE(?, domain_expires_at), domain_error = ?, domain_checked_at = ? WHERE id = ?',
            [$r['expires_at'], $r['ok'] ? null : mb_substr((string) $r['error'], 0, 190), $now, $site['id']]
        );
        return $r;
    }

    /**
     * Contrôle complet immédiat d'un site (bouton « Contrôler maintenant »).
     * @return array{http:array, ssl:array, domain:array}
     */
    public static function checkNow(int $siteId): array
    {
        $site = Site::find($siteId);
        $http = HttpChecker::run([$siteId => $site['url']])[$siteId];
        self::recordHttp($site, $http);
        $ssl = str_starts_with($site['url'], 'https://') ? self::runSsl($site) : ['ok' => false, 'error' => 'Site non HTTPS'];
        $domain = self::runDomain($site);
        return ['http' => $http, 'ssl' => $ssl, 'domain' => $domain];
    }
}
