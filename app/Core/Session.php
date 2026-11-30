<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Sessions durcies :
 * - cookie HttpOnly, Secure (en HTTPS), SameSite=Strict ;
 * - fichiers de session stockés dans storage/sessions (hors public, à l'abri des autres sites du mutualisé) ;
 * - mode strict (refus des identifiants inventés) ;
 * - expiration après inactivité.
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $dir = BASE_PATH . '/storage/sessions';
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
            // Nettoyage des vieux fichiers : sur certains hébergeurs il est désactivé par défaut.
            ini_set('session.gc_probability', '1');
            ini_set('session.gc_divisor', '100');
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '7200');

        session_name(is_https() ? '__Host-DGM' : 'DGM');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => is_https(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();

        // Déconnexion après inactivité
        $idle = (int) Config::get('security.session_idle', 1800);
        $now  = time();
        if (isset($_SESSION['_last']) && ($now - (int) $_SESSION['_last']) > $idle) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['_expired'] = true;
        }
        $_SESSION['_last'] = $now;
    }

    /** Nouvel identifiant de session (à chaque changement de niveau de privilège). */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
        unset($_SESSION['_csrf']);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => $p['path'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'],
            ]);
        }
        session_destroy();
    }
}
