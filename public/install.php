<?php
/**
 * Installateur web. Il se verrouille à la fin de l'installation (config/install.lock)
 * et refuse ensuite de se relancer. Vous pouvez aussi supprimer ce fichier après l'installation.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require BASE_PATH . '/install/Installer.php';

(new Installer())->run();
