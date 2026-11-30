<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\Security\Crypto;

/**
 * Réglages modifiables depuis l'interface (table settings).
 * Les valeurs sensibles (mot de passe SMTP, jeton Telegram…) sont stockées chiffrées.
 */
final class Settings
{
    private static ?array $cache = null;

    private static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            foreach (Database::fetchAll('SELECT name, value, is_secret FROM settings') as $row) {
                self::$cache[$row['name']] = $row;
            }
        }
        return self::$cache;
    }

    public static function get(string $name, mixed $default = null): mixed
    {
        $row = self::all()[$name] ?? null;
        if ($row === null || $row['value'] === null) {
            return $default;
        }
        return $row['is_secret'] ? Crypto::decrypt($row['value']) : $row['value'];
    }

    public static function set(string $name, ?string $value, bool $secret = false): void
    {
        $stored = ($secret && $value !== null && $value !== '') ? Crypto::encrypt($value) : $value;
        Database::execute(
            'INSERT INTO settings (name, value, is_secret, updated_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE value = VALUES(value), is_secret = VALUES(is_secret), updated_at = NOW()',
            [$name, $stored, $secret ? 1 : 0]
        );
        self::$cache = null;
    }
}
