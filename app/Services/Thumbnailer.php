<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Settings;

/**
 * Miniatures des sites.
 *
 * Un mutualisé ne peut pas lancer de navigateur : la capture est demandée au service
 * Microlink (offre gratuite, ~50 captures par jour et par IP), puis l'image est réduite
 * à 640×400 (GD) et stockée dans storage/thumbs/{id}.jpg, hors du dossier public.
 * Elle est servie par le dashboard lui-même : le navigateur ne contacte jamais le service.
 *
 * Seule l'URL publique du site est transmise au service. Désactivable dans les Réglages.
 * Le quota étant partagé avec les autres comptes du serveur, un échec n'est jamais bloquant :
 * nouvel essai 6 h plus tard, et en attendant une vignette avec les initiales s'affiche.
 */
final class Thumbnailer
{
    private const API = 'https://api.microlink.io/';
    private const WIDTH = 640;
    private const HEIGHT = 400;
    /** Rafraîchissement normal d'une miniature. */
    public const MAX_AGE = 7 * 86400;
    /** Délai avant un nouvel essai après un échec. */
    public const RETRY_AFTER = 3600;
    private const MAX_DOWNLOAD = 8 * 1048576;

    public static function enabled(): bool
    {
        return Settings::get('thumbnails_enabled', '1') === '1';
    }

    public static function path(int $siteId): string
    {
        return BASE_PATH . '/storage/thumbs/' . $siteId . '.jpg';
    }

    public static function exists(array $site): bool
    {
        return $site['thumb_at'] !== null && is_file(self::path((int) $site['id']));
    }

    /**
     * Vrai si une capture peut être demandée maintenant pour ce site, depuis la page :
     * fonction activée, site réel, miniature absente, pas de tentative dans la dernière heure.
     */
    public static function canAutoCapture(array $site): bool
    {
        return self::enabled()
            && empty($site['is_demo'])
            && !self::exists($site)
            && ($site['thumb_attempt_at'] === null || time() - strtotime((string) $site['thumb_attempt_at']) > self::RETRY_AFTER);
    }

    /** Sites dont la miniature est absente ou trop ancienne (et pas d'échec récent). */
    public static function due(array $sites, int $limit): array
    {
        $now = time();
        $due = array_filter($sites, static fn ($s) =>
            ($s['thumb_at'] === null || $now - strtotime($s['thumb_at']) > self::MAX_AGE)
            && ($s['thumb_attempt_at'] === null || $now - strtotime($s['thumb_attempt_at']) > self::RETRY_AFTER));
        return array_slice(array_values($due), 0, $limit);
    }

    /**
     * Capture et enregistre la miniature d'un site.
     *
     * $shotUrl : adresse d'une capture déjà obtenue par le navigateur auprès du service
     * (solution de repli quand le quota de l'IP du serveur, partagée sur un mutualisé, est épuisé).
     *
     * @return ?string null si tout va bien, sinon le message d'erreur
     */
    public static function refresh(array $site, ?string $shotUrl = null): ?string
    {
        $id = (int) $site['id'];
        Database::execute('UPDATE sites SET thumb_attempt_at = NOW() WHERE id = ?', [$id]);
        try {
            $image = $shotUrl !== null ? self::download($shotUrl) : self::capture((string) $site['url']);
            self::store($id, $image);
            Database::execute('UPDATE sites SET thumb_at = NOW(), thumb_error = NULL WHERE id = ?', [$id]);
            return null;
        } catch (\RuntimeException $e) {
            Database::execute('UPDATE sites SET thumb_error = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 190), $id]);
            return $e->getMessage();
        }
    }

    /** Télécharge une capture, uniquement depuis les serveurs du service (jamais une adresse quelconque). */
    private static function download(string $shot): string
    {
        $host = (string) parse_url($shot, PHP_URL_HOST);
        if (!str_starts_with($shot, 'https://') || !preg_match('/(^|\.)microlink\.io$/', $host)) {
            throw new \RuntimeException('Adresse de capture inattendue.');
        }
        [$code, $image] = self::get($shot, 60);
        if ($code !== 200 || $image === '') {
            throw new \RuntimeException('Téléchargement de la capture impossible (HTTP ' . $code . ').');
        }
        return $image;
    }

    /** Paramètres de capture, partagés avec le repli côté navigateur. */
    public static function apiUrl(string $url): string
    {
        return self::API . '?' . http_build_query([
            'url'                        => $url,
            'screenshot'                 => 'true',
            'meta'                       => 'false',
            'viewport.width'             => 1280,
            'viewport.height'            => 800,
            'viewport.deviceScaleFactor' => 1,
            'screenshot.type'            => 'jpeg',
        ]);
    }

    /** Demande la capture au service (depuis le serveur) et renvoie les octets de l'image. */
    private static function capture(string $url): string
    {
        [$code, $body] = self::get(self::apiUrl($url), 60);
        $json = json_decode($body, true);
        if ($code === 429) {
            throw new \RuntimeException('Quota gratuit du service de captures atteint pour le serveur.');
        }
        if (!is_array($json) || ($json['status'] ?? '') !== 'success') {
            throw new \RuntimeException('Capture impossible : ' . ($json['message'] ?? ('service indisponible (HTTP ' . $code . ')')));
        }
        return self::download((string) ($json['data']['screenshot']['url'] ?? ''));
    }

    /** Vérifie que c'est bien une image, la réduit si GD est disponible et l'enregistre. */
    private static function store(int $id, string $image): void
    {
        $info = @getimagesizefromstring($image);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new \RuntimeException('Le fichier reçu n\'est pas une image valide.');
        }
        $dir = dirname(self::path($id));
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $src = @imagecreatefromstring($image);
            if ($src !== false) {
                // Recadrage sur le haut de la page au format 16/10, puis réduction
                $w = imagesx($src);
                $h = min(imagesy($src), (int) round($w * self::HEIGHT / self::WIDTH));
                $dst = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, $w, $h);
                $ok = imagejpeg($dst, self::path($id) . '.tmp', 82);
                if ($ok && rename(self::path($id) . '.tmp', self::path($id))) {
                    return;
                }
            }
        }
        // Sans GD : on garde l'image telle quelle (plus lourde, mais affichable)
        if (file_put_contents(self::path($id), $image, LOCK_EX) === false) {
            throw new \RuntimeException('Impossible d\'écrire la miniature dans storage/thumbs.');
        }
    }

    public static function delete(int $siteId): void
    {
        @unlink(self::path($siteId));
    }

    /** @return array{0:int, 1:string} */
    private static function get(string $url, int $timeout): array
    {
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS=> CURLPROTO_HTTPS,
            CURLOPT_USERAGENT      => 'DG-Web-Manager/' . APP_VERSION,
            CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > self::MAX_DOWNLOAD) {
                    return 0; // trop gros : on interrompt
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return [$code, $body];
    }
}
