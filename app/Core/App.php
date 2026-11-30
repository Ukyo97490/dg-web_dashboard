<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\Security\IpWhitelist;

/**
 * Point d'entrée de l'application web (appelé par public/index.php).
 */
final class App
{
    public static function run(): void
    {
        self::boot();

        if (!Config::isInstalled()) {
            header('Location: ' . url('install.php'), true, 302);
            exit;
        }

        Response::securityHeaders();

        // Liste blanche d'IP (optionnelle, activable dans les réglages)
        if (!IpWhitelist::allows(client_ip())) {
            Response::error(403, 'Accès refusé depuis cette adresse IP.');
        }

        Session::start();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Csrf::verify();
        }

        self::requireUpToDateDatabase();

        $router = new Router();
        require BASE_PATH . '/app/routes.php';
        $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'] ?? '/');
    }

    /**
     * Après l'envoi d'une nouvelle version par FTP, de nouvelles migrations peuvent être en attente.
     * Tant qu'elles ne sont pas appliquées, l'utilisateur connecté voit une page « Mise à jour requise ».
     */
    private static function requireUpToDateDatabase(): void
    {
        if (!Auth::check()) {
            return;
        }
        $path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
        if (in_array($path, ['/update/migrate', '/logout'], true)) {
            return;
        }
        $done = Database::pdo()->query('SELECT version FROM schema_migrations')->fetchAll(\PDO::FETCH_COLUMN);
        $pending = array_keys((new Migrator(Database::pdo()))->pending($done));
        if ($pending) {
            View::render('pages/update', ['title' => 'Mise à jour requise', 'pending' => $pending], 'auth');
            exit;
        }
    }

    /** Réglages PHP communs au web, à l'installateur et au cron. */
    public static function boot(): void
    {
        Config::load();
        date_default_timezone_set((string) Config::get('timezone', 'Indian/Reunion'));
        mb_internal_encoding('UTF-8');

        $dev = Config::get('env') === 'dev';
        error_reporting(E_ALL);
        ini_set('display_errors', $dev ? '1' : '0');
        ini_set('log_errors', '1');
        ini_set('error_log', BASE_PATH . '/storage/logs/php-errors.log');

        set_exception_handler(static function (\Throwable $e) use ($dev): void {
            Logger::error(get_class($e) . ' : ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, $e->getMessage() . PHP_EOL);
                exit(1);
            }
            if (!headers_sent()) {
                http_response_code(500);
            }
            echo $dev
                ? '<pre>' . e((string) $e) . '</pre>'
                : 'Une erreur interne est survenue. Elle a été enregistrée dans le journal.';
        });
    }
}
