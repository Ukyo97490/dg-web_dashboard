<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Protection CSRF : un jeton aléatoire par session, vérifié sur toutes les requêtes POST.
 * Le jeton est envoyé soit dans le champ caché _csrf, soit dans l'en-tête X-CSRF-Token (fetch).
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function isValid(): bool
    {
        $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return is_string($sent)
            && !empty($_SESSION['_csrf'])
            && hash_equals($_SESSION['_csrf'], $sent);
    }

    /** Arrête la requête si le jeton est absent ou faux. */
    public static function verify(): void
    {
        if (!self::isValid()) {
            Response::error(419, 'Le formulaire a expiré. Rechargez la page et recommencez.');
        }
    }
}
