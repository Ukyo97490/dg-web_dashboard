<?php
/**
 * Amorçage commun : constantes, chargement automatique des classes, fonctions utilitaires.
 * Inclus par public/index.php, public/install.php et cron/run.php.
 */
declare(strict_types=1);

// Dossier racine du projet (le parent de public/)
define('BASE_PATH', dirname(__DIR__));
define('APP_VERSION', '0.1.0');

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('DG-Web Manager nécessite PHP 8.2 ou supérieur (version actuelle : ' . PHP_VERSION . ').');
}

/**
 * Chargement automatique : App\Core\Router => app/Core/Router.php
 */
spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH . '/app/helpers.php';
