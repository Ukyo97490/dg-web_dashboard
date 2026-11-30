<?php
declare(strict_types=1);

namespace App\Services\Alerts;

use App\Core\Config;
use App\Core\Settings;

/**
 * Envoi d'e-mails en SMTP, écrit à la main (sans librairie).
 *
 * - Chiffrement : « ssl » (TLS implicite, port 465), « tls » (STARTTLS, port 587) ou « none ».
 * - Authentification AUTH LOGIN (supportée par cPanel/Exim).
 * - Message multipart texte + HTML, encodé en UTF-8 / base64.
 */
final class SmtpMailer
{
    /** @var resource|null */
    private $socket = null;
    private array $log = [];

    public function __construct(
        private string $host,
        private int $port,
        private string $encryption,
        private string $user,
        private string $password,
        private string $from,
        private string $fromName,
        private bool $verifyPeer = true,
    ) {
    }

    /** Mailer configuré à partir des réglages du dashboard. */
    public static function fromSettings(): self
    {
        return new self(
            (string) Settings::get('smtp_host', ''),
            (int) Settings::get('smtp_port', 465),
            (string) Settings::get('smtp_encryption', 'ssl'),
            (string) Settings::get('smtp_user', ''),
            (string) Settings::get('smtp_password', ''),
            (string) Settings::get('mail_from', ''),
            (string) Settings::get('mail_from_name', 'DG-Web Manager'),
            Settings::get('smtp_verify_peer', '1') === '1',
        );
    }

    /** Dialogue SMTP de la dernière tentative (mots de passe masqués), pour le diagnostic. */
    public function log(): array
    {
        return $this->log;
    }

    /**
     * Envoie un message. Lève une RuntimeException avec la réponse du serveur en cas d'échec.
     */
    public function send(string $to, string $subject, string $text, string $html): void
    {
        if ($this->host === '' || $this->from === '') {
            throw new \RuntimeException('Serveur SMTP ou adresse d\'expédition non configurés.');
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Adresse destinataire invalide : ' . $to);
        }
        $this->log = [];
        try {
            $this->connect();
            $this->expect(220);
            $this->ehlo();
            if ($this->encryption === 'tls') {
                $this->command('STARTTLS', 220);
                if (!stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new \RuntimeException('Échec de la négociation STARTTLS.');
                }
                $this->ehlo();
            }
            if ($this->user !== '') {
                $this->command('AUTH LOGIN', 334);
                $this->command(base64_encode($this->user), 334, 'identifiant');
                $this->command(base64_encode($this->password), 235, '********');
            }
            $this->command('MAIL FROM:<' . $this->from . '>', 250);
            $this->command('RCPT TO:<' . $to . '>', [250, 251]);
            $this->command('DATA', 354);
            $this->write($this->buildMessage($to, $subject, $text, $html) . "\r\n.");
            $this->expect(250);
            $this->command('QUIT', 221);
        } finally {
            if (is_resource($this->socket)) {
                fclose($this->socket);
            }
            $this->socket = null;
        }
    }

    private function connect(): void
    {
        $context = stream_context_create(['ssl' => [
            'verify_peer'      => $this->verifyPeer,
            'verify_peer_name' => $this->verifyPeer,
            'peer_name'        => $this->host,
            'SNI_enabled'      => true,
        ]]);
        $scheme = $this->encryption === 'ssl' ? 'ssl' : 'tcp';
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client("$scheme://{$this->host}:{$this->port}", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            $hint = $this->verifyPeer ? ' (si le certificat du serveur mail ne correspond pas, décochez « Vérifier le certificat »)' : '';
            throw new \RuntimeException("Connexion à {$this->host}:{$this->port} impossible : " . ($errstr ?: "erreur $errno") . $hint);
        }
        stream_set_timeout($socket, 20);
        $this->socket = $socket;
    }

    private function ehlo(): void
    {
        $host = (string) parse_url((string) Config::get('app_url', 'http://localhost'), PHP_URL_HOST) ?: 'localhost';
        $this->command('EHLO ' . $host, 250);
    }

    /** @param int|int[] $expected */
    private function command(string $line, int|array $expected, ?string $logAs = null): string
    {
        $this->write($line, $logAs);
        return $this->expect($expected);
    }

    private function write(string $data, ?string $logAs = null): void
    {
        $this->log[] = '> ' . ($logAs ?? (strlen($data) > 200 ? substr($data, 0, 60) . '…' : $data));
        if (fwrite($this->socket, $data . "\r\n") === false) {
            throw new \RuntimeException('Écriture impossible vers le serveur SMTP.');
        }
    }

    /** Lit une réponse (éventuellement multi-lignes) et vérifie son code. @param int|int[] $expected */
    private function expect(int|array $expected): string
    {
        $response = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $last = $this->log ? substr((string) end($this->log), 2) : 'connexion';
        $this->log[] = '< ' . trim($response);
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, (array) $expected, true)) {
            if (trim($response) === '') {
                $hint = $last === '********' ? ' (mot de passe probablement incorrect)' : '';
                throw new \RuntimeException('Le serveur SMTP n\'a pas répondu après « ' . $last . ' »' . $hint . '.');
            }
            if ($code === 535) {
                throw new \RuntimeException('Authentification refusée : identifiant ou mot de passe incorrect (' . trim($response) . ').');
            }
            throw new \RuntimeException('Réponse SMTP inattendue : ' . trim($response));
        }
        return $response;
    }

    private function buildMessage(string $to, string $subject, string $text, string $html): string
    {
        $boundary = 'dgm-' . bin2hex(random_bytes(12));
        $domain = substr(strrchr($this->from, '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encodeHeader($this->fromName) . ' <' . $this->from . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            'X-Mailer: DG-Web Manager ' . APP_VERSION,
            'Auto-Submitted: auto-generated',
        ];
        $body = '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . rtrim(chunk_split(base64_encode($text), 76, "\r\n")) . "\r\n"
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . rtrim(chunk_split(base64_encode($html), 76, "\r\n")) . "\r\n"
            . '--' . $boundary . '--';
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        // Protection « dot-stuffing » : une ligne commençant par un point est doublée
        return preg_replace('/^\./m', '..', $message);
    }

    /** Encode un en-tête non ASCII (RFC 2047). */
    private static function encodeHeader(string $value): string
    {
        $value = str_replace(["\r", "\n"], '', $value);
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }
}
