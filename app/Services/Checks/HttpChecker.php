<?php
declare(strict_types=1);

namespace App\Services\Checks;

/**
 * Contrôle de disponibilité HTTP, en parallèle avec curl_multi.
 *
 * Un site est « OK » si :
 *  - la réponse finale (après redirections) a un code < 400 ;
 *  - le début de la page ne ressemble pas à une page d'erreur (erreur PHP fatale,
 *    base de données inaccessible, listing de dossier…).
 *
 * Le temps de réponse retenu est le temps total de la requête finale.
 */
final class HttpChecker
{
    /** Signatures de pages d'erreur cherchées dans les premiers octets de la page. */
    private const ERROR_PATTERNS = [
        '/<b>(Fatal|Parse) error<\/b>:/i'                       => 'Erreur PHP fatale affichée',
        '/Fatal error: Uncaught/i'                               => 'Erreur PHP fatale affichée',
        '/Error establishing a database connection/i'            => 'WordPress : base de données inaccessible',
        '/SQLSTATE\[HY000\] \[\d+\]/'                            => 'Erreur de connexion à la base',
        '/<title>\s*Index of \//i'                               => 'Listing de dossier affiché (index manquant)',
        '/Il y a eu une erreur critique sur ce site/i'           => 'WordPress : erreur critique',
        '/There has been a critical error on this website/i'     => 'WordPress : erreur critique',
        '/<title>\s*(Server Error|500 Internal Server Error)/i'  => 'Erreur serveur (page 500)',
    ];

    /** Taille maximale lue pour analyser la page (au-delà, on coupe le téléchargement). */
    private const MAX_BODY = 262144;

    /**
     * @param array<int, string> $urls [site_id => url]
     * @return array<int, array{ok:bool, code:?int, ms:?int, error:?string, final_url:?string}>
     */
    public static function run(array $urls, int $concurrency = 8): array
    {
        if (!$urls) {
            return [];
        }
        $results = [];
        $queue = $urls;
        $multi = curl_multi_init();
        $active = [];   // (int) handle => [site_id, body]
        $bodies = [];

        $add = static function () use (&$queue, &$active, &$bodies, $multi): void {
            $id = array_key_first($queue);
            $url = $queue[$id];
            unset($queue[$id]);
            $bodies[$id] = '';
            $ch = curl_init($url);
            curl_setopt_array($ch, self::options());
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($ch, string $chunk) use (&$bodies, $id): int {
                if (strlen($bodies[$id]) < self::MAX_BODY) {
                    $bodies[$id] .= $chunk;
                    return strlen($chunk);
                }
                return 0; // assez lu : on interrompt le téléchargement (erreur 23, ignorée plus bas)
            });
            curl_multi_add_handle($multi, $ch);
            $active[(int) $ch] = $id;
        };

        while ($queue && count($active) < $concurrency) {
            $add();
        }
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 1.0);
            while ($info = curl_multi_info_read($multi)) {
                $ch = $info['handle'];
                $id = $active[(int) $ch];
                $results[$id] = self::interpret($ch, $info['result'], $bodies[$id]);
                unset($active[(int) $ch], $bodies[$id]);
                curl_multi_remove_handle($multi, $ch);
                if ($queue) {
                    $add();
                }
            }
        } while ($running > 0 || $active);
        curl_multi_close($multi);
        return $results;
    }

    private static function options(): array
    {
        return [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING       => '', // accepte gzip/br
            CURLOPT_USERAGENT      => 'DG-Web-Manager/' . APP_VERSION . ' (surveillance)',
            CURLOPT_HTTPHEADER     => ['Accept: text/html,*/*;q=0.8', 'Cache-Control: no-cache'],
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS=> CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];
    }

    private static function interpret(\CurlHandle $ch, int $errno, string $body): array
    {
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ms = (int) round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
        $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);

        // 23 = écriture interrompue volontairement (page longue) : ce n'est pas une erreur
        if ($errno !== 0 && $errno !== CURLE_WRITE_ERROR) {
            return ['ok' => false, 'code' => $code ?: null, 'ms' => null, 'error' => self::curlError($errno, $ch), 'final_url' => $final];
        }
        if ($code >= 400 || $code === 0) {
            return ['ok' => false, 'code' => $code, 'ms' => $ms, 'error' => 'Erreur ' . $code . self::reason($code), 'final_url' => $final];
        }
        foreach (self::ERROR_PATTERNS as $regex => $label) {
            if (preg_match($regex, $body)) {
                return ['ok' => false, 'code' => $code, 'ms' => $ms, 'error' => $label, 'final_url' => $final];
            }
        }
        return ['ok' => true, 'code' => $code, 'ms' => $ms, 'error' => null, 'final_url' => $final];
    }

    private static function curlError(int $errno, \CurlHandle $ch): string
    {
        return match ($errno) {
            CURLE_OPERATION_TIMEDOUT    => 'Délai dépassé (pas de réponse en 25 s)',
            CURLE_COULDNT_RESOLVE_HOST  => 'Nom de domaine introuvable (DNS)',
            CURLE_COULDNT_CONNECT       => 'Connexion refusée',
            60, 51, 58, 35, 77, 83      => 'Certificat SSL invalide : ' . curl_error($ch),
            CURLE_TOO_MANY_REDIRECTS    => 'Trop de redirections',
            default                     => 'Erreur réseau : ' . curl_error($ch),
        };
    }

    private static function reason(int $code): string
    {
        $map = [400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 429 => 'Too Many Requests',
                500 => 'Internal Server Error', 502 => 'Bad Gateway', 503 => 'Service Unavailable', 504 => 'Gateway Timeout', 508 => 'Resource Limit Reached'];
        return isset($map[$code]) ? ' (' . $map[$code] . ')' : '';
    }
}
