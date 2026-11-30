<?php
declare(strict_types=1);

namespace App\Services\Security;

/**
 * Codes à usage unique basés sur le temps (TOTP, RFC 6238).
 * Paramètres compatibles Google Authenticator : SHA-1, 6 chiffres, période de 30 secondes.
 */
final class Totp
{
    private const PERIOD = 30;
    private const DIGITS = 6;

    /** Nouveau secret aléatoire (160 bits), encodé en Base32. */
    public static function generateSecret(): string
    {
        return Base32::encode(random_bytes(20));
    }

    /** Code valable pour un pas de temps donné (pas = timestamp / 30). */
    public static function code(string $secret, int $step): string
    {
        $key  = Base32::decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true); // compteur 64 bits big-endian
        $offset = ord($hash[19]) & 0x0F;
        $bin = ((ord($hash[$offset]) & 0x7F) << 24)
             | (ord($hash[$offset + 1]) << 16)
             | (ord($hash[$offset + 2]) << 8)
             | ord($hash[$offset + 3]);
        return str_pad((string) ($bin % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public static function currentStep(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /**
     * Vérifie un code en tolérant ±1 pas (±30 s de décalage d'horloge).
     * Renvoie le pas validé, ou null. $lastStep empêche de réutiliser un code déjà accepté.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $time = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== self::DIGITS) {
            return null;
        }
        $now = self::currentStep($time);
        for ($i = -1; $i <= 1; $i++) {
            $step = $now + $i;
            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }
            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    /** URI d'activation à mettre dans le QR code (otpauth://totp/...). */
    public static function uri(string $secret, string $account, string $issuer = 'DG-Web Manager'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
            . '?secret=' . $secret
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::PERIOD;
    }
}
