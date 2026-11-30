<?php
/**
 * Point d'entrée unique du dashboard. Toutes les URL arrivent ici (voir .htaccess).
 * Le code de l'application est dans le dossier parent, hors de portée du web.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

App\Core\App::run();
