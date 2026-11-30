<?php
declare(strict_types=1);

namespace App\Services\Security;

/**
 * Chiffrement symétrique des données sensibles stockées en base
 * (clés secrètes des agents, mots de passe SMTP, secrets TOTP…).
 *
 * - libsodium secretbox (XSalsa20-Poly1305) si disponible ;
 * - sinon AES-256-GCM via OpenSSL.
 *
 * La clé maîtresse (32 octets) est dans config/master.key, hors du dossier public.
 * Format stocké : « s1: » ou « g1: » + base64(nonce + texte chiffré [+ tag]).
 * Le préfixe permet de relire une valeur même si l'algorithme par défaut change.
 *
 * ⚠️ Si master.key est perdu, les données chiffrées sont irrécupérables : sauvegardez-le à part.
 */
final class Crypto
{
    private static ?string $key = null;

    public static function keyPath(): string
    {
        return BASE_PATH . '/config/master.key';
    }

    /** Crée la clé maîtresse (installateur). Ne remplace jamais une clé existante. */
    public static function generateKey(): bool
    {
        if (is_file(self::keyPath())) {
            return true;
        }
        $ok = file_put_contents(self::keyPath(), base64_encode(random_bytes(32)), LOCK_EX) !== false;
        if ($ok) {
            @chmod(self::keyPath(), 0600);
        }
        return $ok;
    }

    private static function key(): string
    {
        if (self::$key === null) {
            $raw = is_file(self::keyPath()) ? base64_decode(trim((string) file_get_contents(self::keyPath())), true) : false;
            if ($raw === false || strlen($raw) !== 32) {
                throw new \RuntimeException('Clé maîtresse absente ou invalide (config/master.key).');
            }
            self::$key = $raw;
        }
        return self::$key;
    }

    public static function hasSodium(): bool
    {
        return function_exists('sodium_crypto_secretbox');
    }

    public static function encrypt(string $plain): string
    {
        $key = self::key();
        if (self::hasSodium()) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            return 's1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
        }
        $iv  = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Échec du chiffrement OpenSSL.');
        }
        return 'g1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $stored): string
    {
        $key = self::key();
        $prefix = substr($stored, 0, 3);
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false) {
            throw new \RuntimeException('Donnée chiffrée illisible.');
        }
        if ($prefix === 's1:') {
            if (!self::hasSodium()) {
                throw new \RuntimeException('Cette donnée a été chiffrée avec libsodium, absent sur ce serveur.');
            }
            $n = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            $plain = sodium_crypto_secretbox_open(substr($raw, $n), substr($raw, 0, $n), $key);
        } elseif ($prefix === 'g1:') {
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        } else {
            throw new \RuntimeException('Format de donnée chiffrée inconnu.');
        }
        if ($plain === false) {
            throw new \RuntimeException('Déchiffrement impossible (donnée altérée ou mauvaise clé).');
        }
        return $plain;
    }
}
