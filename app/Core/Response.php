<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Réponses standard : JSON, pages d'erreur, en-têtes de sécurité.
 */
final class Response
{
    /** En-têtes envoyés sur toutes les pages. */
    public static function securityHeaders(): void
    {
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        // Tout vient du même domaine : aucun script, style ou police externe.
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; "
            // connect-src : le service de miniatures, pour le repli côté navigateur (voir Thumbnailer)
            . "script-src 'self'; font-src 'self'; connect-src 'self' https://api.microlink.io; form-action 'self'; "
            . "frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
        if (is_https()) {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(int $status, string $message): never
    {
        http_response_code($status);
        if (Router::wantsJson()) {
            self::json(['error' => $message], $status);
        }
        View::render('pages/error', ['status' => $status, 'message' => $message], 'auth');
        exit;
    }
}
