<?php
declare(strict_types=1);

namespace App\Services\Checks;

/**
 * Date d'expiration d'un nom de domaine via RDAP (le successeur moderne de WHOIS).
 *
 * Le serveur RDAP de chaque extension est trouvé grâce au fichier d'amorçage officiel de l'IANA
 * (mis en cache 7 jours dans storage/tmp). Pour .re et .fr, ce sont les serveurs de l'AFNIC
 * (rdap.nic.re, rdap.nic.fr), qui publient bien la date d'expiration.
 */
final class RdapChecker
{
    private const BOOTSTRAP_URL = 'https://data.iana.org/rdap/dns.json';
    private const CACHE_TTL = 7 * 86400;

    /** Suffixes à deux niveaux courants (le domaine enregistré a alors trois niveaux). */
    private const SECOND_LEVEL = ['co.uk', 'org.uk', 'me.uk', 'com.au', 'net.au', 'co.nz', 'com.br', 'co.jp', 'com.mx', 'co.za', 'com.tr', 'com.cn', 'asso.fr', 'gouv.fr', 'com.re'];

    /**
     * @return array{ok:bool, expires_at:?string, domain:string, error:?string}
     */
    public static function check(string $url): array
    {
        $domain = self::registrableDomain((string) parse_url($url, PHP_URL_HOST));
        if ($domain === '') {
            return ['ok' => false, 'expires_at' => null, 'domain' => '', 'error' => 'Domaine invalide'];
        }
        $tld = substr($domain, strrpos($domain, '.') + 1);
        $base = self::serverFor($tld);
        if ($base === null) {
            return ['ok' => false, 'expires_at' => null, 'domain' => $domain, 'error' => 'Pas de serveur RDAP pour .' . $tld];
        }

        [$code, $body] = self::get(rtrim($base, '/') . '/domain/' . rawurlencode($domain));
        if ($code === 404) {
            return ['ok' => false, 'expires_at' => null, 'domain' => $domain, 'error' => 'Domaine inconnu du registre'];
        }
        $json = json_decode($body, true);
        if ($code !== 200 || !is_array($json)) {
            return ['ok' => false, 'expires_at' => null, 'domain' => $domain, 'error' => 'Registre RDAP indisponible (code ' . $code . ')'];
        }
        foreach ($json['events'] ?? [] as $event) {
            if (($event['eventAction'] ?? '') === 'expiration' && !empty($event['eventDate'])) {
                $ts = strtotime((string) $event['eventDate']);
                if ($ts !== false) {
                    return ['ok' => true, 'expires_at' => date('Y-m-d H:i:s', $ts), 'domain' => $domain, 'error' => null];
                }
            }
        }
        return ['ok' => false, 'expires_at' => null, 'domain' => $domain, 'error' => "Le registre ne publie pas la date d'expiration"];
    }

    /** « www.boutique.exemple.re » => « exemple.re ». */
    public static function registrableDomain(string $host): string
    {
        $host = strtolower(trim($host, '.'));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            return '';
        }
        if (function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host;
        }
        $labels = explode('.', $host);
        $n = count($labels);
        if ($n < 2) {
            return '';
        }
        $lastTwo = $labels[$n - 2] . '.' . $labels[$n - 1];
        if ($n >= 3 && in_array($lastTwo, self::SECOND_LEVEL, true)) {
            return $labels[$n - 3] . '.' . $lastTwo;
        }
        return $lastTwo;
    }

    /** URL du serveur RDAP d'une extension, d'après le fichier IANA (en cache). */
    private static function serverFor(string $tld): ?string
    {
        $cache = BASE_PATH . '/storage/tmp/rdap-dns.json';
        $data = null;
        if (is_file($cache) && time() - filemtime($cache) < self::CACHE_TTL) {
            $data = json_decode((string) file_get_contents($cache), true);
        }
        if (!is_array($data)) {
            [$code, $body] = self::get(self::BOOTSTRAP_URL);
            $data = $code === 200 ? json_decode($body, true) : null;
            if (is_array($data)) {
                @file_put_contents($cache, $body, LOCK_EX);
            } elseif (is_file($cache)) {
                $data = json_decode((string) file_get_contents($cache), true); // cache périmé mieux que rien
            }
        }
        foreach ($data['services'] ?? [] as [$tlds, $urls]) {
            if (in_array($tld, $tlds, true)) {
                // On préfère une URL en https
                foreach ($urls as $u) {
                    if (str_starts_with($u, 'https://')) {
                        return $u;
                    }
                }
                return $urls[0] ?? null;
            }
        }
        return null;
    }

    /** @return array{0:int, 1:string} */
    private static function get(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => ['Accept: application/rdap+json, application/json'],
            CURLOPT_USERAGENT      => 'DG-Web-Manager/' . APP_VERSION,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return [$code, $body];
    }
}
