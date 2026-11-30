<?php
/**
 * Petites fonctions utilitaires disponibles partout (vues comprises).
 */
declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\View;

/** Échappe une valeur pour l'affichage HTML. À utiliser pour TOUTE donnée affichée. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Construit une URL interne à partir d'un chemin (« /sites » => « /sites »). */
function url(string $path = '/'): string
{
    $base = rtrim((string) Config::get('base_path', ''), '/');
    return $base . '/' . ltrim($path, '/');
}

/** URL d'un fichier statique avec un paramètre anti-cache basé sur sa date de modification. */
function asset(string $path): string
{
    $file = BASE_PATH . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : APP_VERSION;
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

/** Champ caché contenant le jeton CSRF, à placer dans chaque formulaire POST. */
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/** Redirige vers une URL interne et arrête le script. */
function redirect(string $path): never
{
    header('Location: ' . url($path), true, 303);
    exit;
}

/** Enregistre un message à afficher sur la page suivante (type : ok, warn, error). */
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** Récupère et vide les messages flash. */
function flashes(): array
{
    $list = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $list;
}

/** Affiche une vue (raccourci). */
function view(string $template, array $data = [], ?string $layout = 'app'): void
{
    View::render($template, $data, $layout);
}

/** Adresse IP du visiteur (on ne fait pas confiance à X-Forwarded-For, falsifiable). */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** Vrai si la requête courante est en HTTPS. */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

/** Valeur précédemment saisie dans un formulaire (après une erreur de validation). */
function old(string $key, string $default = ''): string
{
    return (string) ($_SESSION['_old'][$key] ?? $default);
}

/** Ancienneté lisible : « il y a 12 min », « il y a 3 h », « il y a 2 j ». */
function ago(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }
    $diff = time() - strtotime($datetime);
    if ($diff < 60) {
        return "à l'instant";
    }
    if ($diff < 3600) {
        return 'il y a ' . intdiv($diff, 60) . ' min';
    }
    if ($diff < 86400) {
        return 'il y a ' . intdiv($diff, 3600) . ' h';
    }
    return 'il y a ' . intdiv($diff, 86400) . ' j';
}

/** Date et heure au format français : « 29/11/2026 14:05 ». */
function fr_datetime(?string $datetime): string
{
    return $datetime ? date('d/m/Y H:i', strtotime($datetime)) : '—';
}

/** Date courte au format français : « 29/11/2026 ». */
function fr_date(?string $datetime): string
{
    return $datetime ? date('d/m/Y', strtotime($datetime)) : '—';
}

/** Taille lisible : « 1,2 Go », « 350 Mo », « 12 Ko ». */
function format_bytes(int|float|null $bytes): string
{
    if ($bytes === null) {
        return '—';
    }
    foreach (['Go' => 1073741824, 'Mo' => 1048576, 'Ko' => 1024] as $unit => $size) {
        if ($bytes >= $size) {
            return number_format($bytes / $size, $bytes >= 10 * $size ? 0 : 1, ',', ' ') . ' ' . $unit;
        }
    }
    return (int) $bytes . ' o';
}

/** Date française courte en majuscules pour l'en-tête : « DIMANCHE 29 NOV. ». */
function date_eyebrow(?int $ts = null): string
{
    $ts ??= time();
    $jours = ['DIMANCHE', 'LUNDI', 'MARDI', 'MERCREDI', 'JEUDI', 'VENDREDI', 'SAMEDI'];
    $mois  = ['JANV.', 'FÉVR.', 'MARS', 'AVR.', 'MAI', 'JUIN', 'JUIL.', 'AOÛT', 'SEPT.', 'OCT.', 'NOV.', 'DÉC.'];
    return $jours[(int) date('w', $ts)] . ' ' . date('j', $ts) . ' ' . $mois[(int) date('n', $ts) - 1];
}
