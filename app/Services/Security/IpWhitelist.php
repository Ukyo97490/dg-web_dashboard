<?php
declare(strict_types=1);

namespace App\Services\Security;

use App\Core\Database;

/**
 * Liste blanche d'IP optionnelle (IPv4 / IPv6, adresses seules ou plages CIDR).
 *
 * Secours si vous vous êtes enfermé dehors : créez un fichier vide
 * config/ip-whitelist.off via FTP. La liste blanche sera ignorée tant qu'il existe.
 */
final class IpWhitelist
{
    public static function allows(string $ip): bool
    {
        if (is_file(BASE_PATH . '/config/ip-whitelist.off')) {
            return true;
        }
        try {
            $rows = Database::fetchAll(
                "SELECT name, value FROM settings WHERE name IN ('ip_whitelist_enabled', 'ip_whitelist')"
            );
        } catch (\Throwable) {
            return true; // base inaccessible : la page d'erreur prendra le relais
        }
        $s = array_column($rows, 'value', 'name');
        if (($s['ip_whitelist_enabled'] ?? '0') !== '1') {
            return true;
        }
        foreach (self::parse((string) ($s['ip_whitelist'] ?? '')) as $range) {
            if (self::matches($ip, $range)) {
                return true;
            }
        }
        return false;
    }

    /** Transforme le texte saisi (une entrée par ligne ou séparée par des virgules) en liste. */
    public static function parse(string $text): array
    {
        $items = preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_filter($items, [self::class, 'isValidEntry']));
    }

    public static function isValidEntry(string $entry): bool
    {
        [$addr, $bits] = array_pad(explode('/', $entry, 2), 2, null);
        if (filter_var($addr, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if ($bits === null) {
            return true;
        }
        $max = str_contains($addr, ':') ? 128 : 32;
        return ctype_digit($bits) && (int) $bits <= $max;
    }

    public static function matches(string $ip, string $range): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $range, 2), 2, null);
        $ipBin  = @inet_pton($ip);
        $netBin = @inet_pton($subnet);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }
        $bits = $bits === null ? strlen($ipBin) * 8 : (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
    }
}
