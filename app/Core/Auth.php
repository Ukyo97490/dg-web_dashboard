<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\User;

/**
 * État de connexion de l'utilisateur.
 *
 * Connexion en deux temps :
 *  1. mot de passe correct  => $_SESSION['_2fa_pending'] = id (pas encore connecté) ;
 *  2. code TOTP correct     => Auth::login() : connecté.
 */
final class Auth
{
    private static ?array $user = null;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        $id = (int) ($_SESSION['_uid'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $user = User::find($id);
        if ($user === null || !$user['is_active']) {
            unset($_SESSION['_uid']);
            return null;
        }
        return self::$user = $user;
    }

    public static function id(): ?int
    {
        return self::user()['id'] ?? null;
    }

    /** Connexion définitive, après validation du second facteur. */
    public static function login(array $user): void
    {
        Session::regenerate();
        unset($_SESSION['_2fa_pending'], $_SESSION['_2fa_started']);
        $_SESSION['_uid'] = (int) $user['id'];
        self::$user = null;
        User::touchLogin((int) $user['id'], client_ip());
        Audit::log('auth.login', null, ['email' => $user['email']], (int) $user['id']);
    }

    public static function logout(): void
    {
        if (self::check()) {
            Audit::log('auth.logout');
        }
        self::$user = null;
        Session::destroy();
    }
}
