<?php
declare(strict_types=1);

namespace App\Services\Agent;

use App\Models\Site;

/**
 * Client de l'agent installé sur les sites (dgagent.php).
 *
 * Protocole (identique côté agent) :
 *  - requête POST en HTTPS, corps JSON (paramètres de l'action) ;
 *  - en-têtes X-DG-Timestamp, X-DG-Nonce (32 hex), X-DG-Action, X-DG-Signature ;
 *  - signature = HMAC-SHA256( timestamp \n nonce \n action \n corps ) avec la clé du site (32 octets) ;
 *  - l'agent répond 404 sans détail si l'authentification échoue.
 */
final class AgentClient
{
    public function __construct(private array $site)
    {
    }

    public static function for(array $site): self
    {
        return new self($site);
    }

    /**
     * Appelle une action qui renvoie du JSON.
     * @return array le contenu de « data »
     * @throws AgentException
     */
    public function call(string $action, array $params = [], int $timeout = 30): array
    {
        [$code, $body, $headers] = $this->request($action, $params, $timeout);
        $json = json_decode($body, true);
        if ($code === 404) {
            throw new AgentException("Agent introuvable à cette adresse, ou clé refusée (réponse 404). Vérifiez que le fichier dgagent.php déposé est bien celui généré pour ce site.");
        }
        if (!is_array($json)) {
            throw new AgentException("Réponse illisible de l'agent (HTTP $code). Un autre fichier répond peut-être à cette adresse.");
        }
        if (empty($json['ok'])) {
            throw new AgentException("L'agent signale une erreur : " . ($json['error'] ?? 'inconnue'));
        }
        $data = (array) ($json['data'] ?? []);
        $data['_agent_version'] = $json['agent'] ?? null;
        return $data;
    }

    /**
     * Appelle une action qui renvoie un fichier (sauvegardes) et l'écrit dans $destination.
     * @return array<string, string> en-têtes de réponse (noms en minuscules)
     * @throws AgentException
     */
    public function download(string $action, array $params, string $destination, int $timeout = 600): array
    {
        // Une sauvegarde contient la base et les fichiers du site : jamais en clair sur le réseau
        if (!self::isSecure((string) $this->site['agent_url'])) {
            throw new AgentException("Sauvegarde refusée : l'agent n'est pas en HTTPS, le contenu du site circulerait en clair. Installez un certificat SSL (AutoSSL est gratuit sur cPanel).");
        }
        $fp = fopen($destination, 'wb');
        if ($fp === false) {
            throw new AgentException('Impossible d\'écrire le fichier ' . basename($destination));
        }
        try {
            [$code, , $headers] = $this->request($action, $params, $timeout, $fp);
        } finally {
            fclose($fp);
        }
        if ($code !== 200) {
            $content = (string) @file_get_contents($destination, false, null, 0, 2000);
            @unlink($destination);
            $json = json_decode($content, true);
            throw new AgentException($code === 404 ? 'Agent introuvable ou clé refusée (404).' : ("Erreur de l'agent (HTTP $code) : " . ($json['error'] ?? 'réponse inattendue')));
        }
        return $headers;
    }

    /** @return array{0:int, 1:string, 2:array<string,string>} */
    private function request(string $action, array $params, int $timeout, $sink = null): array
    {
        $url = (string) $this->site['agent_url'];
        if (!self::urlAllowed($url)) {
            throw new AgentException("L'URL de l'agent doit commencer par http:// ou https://.");
        }
        $key = Site::agentKey($this->site);
        if ($key === null || strlen($key) !== 64) {
            throw new AgentException('Aucune clé d\'agent pour ce site.');
        }

        $body = json_encode($params ?: new \stdClass(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $ts = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $signature = hash_hmac('sha256', $ts . "\n" . $nonce . "\n" . $action . "\n" . $body, hex2bin($key));

        $headers = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-DG-Timestamp: ' . $ts,
                'X-DG-Nonce: ' . $nonce,
                'X-DG-Action: ' . $action,
                'X-DG-Signature: ' . $signature,
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => false, // une redirection changerait la méthode POST : on la signale plutôt
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => 'DG-Web-Manager/' . APP_VERSION,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($sink !== null) {
            curl_setopt($ch, CURLOPT_FILE, $sink);
        } else {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        }
        $result = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        if ($errno !== 0) {
            throw new AgentException('Connexion à l\'agent impossible : ' . $error);
        }
        if ($code >= 300 && $code < 400) {
            throw new AgentException("L'URL de l'agent redirige (HTTP $code vers " . ($headers['location'] ?? '?') . ') : corrigez l\'URL de l\'agent dans la fiche du site.');
        }
        return [$code, $sink === null ? (string) $result : '', $headers];
    }

    /**
     * HTTP et HTTPS sont acceptés (les sites de test n'ont pas toujours de certificat).
     * En HTTP, la signature empêche toujours la falsification et le rejeu, mais les réponses
     * circulent en clair : les sauvegardes sont donc refusées (voir download()).
     */
    public static function urlAllowed(string $url): bool
    {
        return in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true);
    }

    /** Vrai si l'échange est chiffré (HTTPS) ou reste sur la machine locale (tests). */
    public static function isSecure(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https'
            || in_array(parse_url($url, PHP_URL_HOST), ['127.0.0.1', 'localhost'], true);
    }
}
