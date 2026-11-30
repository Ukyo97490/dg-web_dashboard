<?php
declare(strict_types=1);

namespace App\Services\Security;

/**
 * Hachage des mots de passe : Argon2id si PHP le propose, sinon bcrypt.
 */
final class Password
{
    public const MIN_LENGTH = 12;

    public static function algo(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, self::algo());
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /** Vrai si le hash doit être refait (algorithme plus récent disponible). */
    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, self::algo());
    }

    /** Renvoie un message d'erreur, ou null si le mot de passe est acceptable. */
    public static function validate(string $password): ?string
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            return 'Le mot de passe doit contenir au moins ' . self::MIN_LENGTH . ' caractères.';
        }
        if (mb_strlen($password) > 200) {
            return 'Le mot de passe est trop long.';
        }
        return null;
    }
}
