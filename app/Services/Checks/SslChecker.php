<?php
declare(strict_types=1);

namespace App\Services\Checks;

/**
 * Lecture de la date d'expiration du certificat SSL via stream_socket_client.
 * La vérification du certificat est désactivée ici volontairement : on veut pouvoir lire
 * la date même d'un certificat expiré (la validité est contrôlée par HttpChecker).
 */
final class SslChecker
{
    /**
     * @return array{ok:bool, expires_at:?string, issuer:?string, error:?string}
     */
    public static function check(string $url): array
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return ['ok' => false, 'expires_at' => null, 'issuer' => null, 'error' => 'Site non HTTPS'];
        }
        $host = $parts['host'];
        $port = (int) ($parts['port'] ?? 443);

        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'SNI_enabled'       => true,
            'peer_name'         => $host,
        ]]);
        $errno = 0;
        $errstr = '';
        $client = @stream_socket_client("ssl://$host:$port", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
        if ($client === false) {
            return ['ok' => false, 'expires_at' => null, 'issuer' => null, 'error' => 'Connexion SSL impossible : ' . ($errstr ?: 'erreur ' . $errno)];
        }
        $params = stream_context_get_params($client);
        fclose($client);

        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        $info = $cert ? openssl_x509_parse($cert) : false;
        if (!$info || empty($info['validTo_time_t'])) {
            return ['ok' => false, 'expires_at' => null, 'issuer' => null, 'error' => 'Certificat illisible'];
        }
        $issuer = $info['issuer']['O'] ?? ($info['issuer']['CN'] ?? null);
        return [
            'ok'         => true,
            'expires_at' => date('Y-m-d H:i:s', (int) $info['validTo_time_t']),
            'issuer'     => $issuer ? mb_substr((string) $issuer, 0, 120) : null,
            'error'      => null,
        ];
    }
}
