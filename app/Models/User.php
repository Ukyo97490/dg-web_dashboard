<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Security\Crypto;
use App\Services\Security\Password;

/**
 * Comptes utilisateurs (table users).
 */
final class User
{
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::fetch('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    public static function count(): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM users');
    }

    public static function create(string $email, string $name, string $password, string $role = 'admin'): int
    {
        return Database::insert('users', [
            'email'         => mb_strtolower(trim($email)),
            'name'          => trim($name),
            'password_hash' => Password::hash($password),
            'role'          => $role,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
    }

    public static function touchLogin(int $id, string $ip): void
    {
        Database::execute('UPDATE users SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?', [$ip, $id]);
    }

    public static function updatePasswordHash(int $id, string $password): void
    {
        Database::execute('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE id = ?', [Password::hash($password), $id]);
    }

    /** Secret TOTP en clair (déchiffré), ou null s'il n'est pas défini. */
    public static function totpSecret(array $user): ?string
    {
        return empty($user['totp_secret']) ? null : Crypto::decrypt($user['totp_secret']);
    }

    /** Enregistre un secret TOTP (chiffré), sans l'activer. */
    public static function setTotpSecret(int $id, string $secret): void
    {
        Database::execute(
            'UPDATE users SET totp_secret = ?, totp_enabled = 0, totp_last_step = NULL, updated_at = NOW() WHERE id = ?',
            [Crypto::encrypt($secret), $id]
        );
    }

    public static function enableTotp(int $id, int $step): void
    {
        Database::execute('UPDATE users SET totp_enabled = 1, totp_last_step = ?, updated_at = NOW() WHERE id = ?', [$step, $id]);
    }

    public static function setTotpLastStep(int $id, int $step): void
    {
        Database::execute('UPDATE users SET totp_last_step = ? WHERE id = ?', [$step, $id]);
    }
}
