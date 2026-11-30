<?php
/**
 * Tâches de fond de DG-Web Manager.
 *
 * À appeler toutes les 5 minutes par le cron cPanel. La commande exacte (avec le bon chemin)
 * est affichée dans le dashboard : Réglages > Tâche cron.
 * Dans cPanel > Tâches cron : réglage « Une fois toutes les cinq minutes ».
 *
 * Protections :
 *  - refuse de s'exécuter depuis le web (ce dossier est de toute façon hors de public/) ;
 *  - un fichier verrou empêche deux exécutions en parallèle si un passage dure plus de 5 minutes.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\App;
use App\Core\Config;
use App\Core\Logger;
use App\Services\Cron;

App::boot();

if (!Config::isInstalled()) {
    fwrite(STDERR, "DG-Web Manager n'est pas encore installé.\n");
    exit(1);
}

// Verrou : si un passage précédent tourne encore, on s'arrête sans rien faire.
$lockFile = BASE_PATH . '/storage/locks/cron.lock';
$lock = fopen($lockFile, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo "Un passage précédent est encore en cours, abandon.\n";
    exit(0);
}

// Un passage ne doit pas dépasser 4 min 30 (le suivant arrive 30 s plus tard)
set_time_limit(270);
$start = microtime(true);

try {
    $report = Cron::run();
} catch (Throwable $e) {
    $report = ['ERREUR : ' . $e->getMessage()];
    Logger::error('Cron : ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
}

$line = sprintf('[%s] %s (%.1f s)', date('Y-m-d H:i:s'), implode(' | ', $report), microtime(true) - $start);
echo $line . "\n";
@file_put_contents(BASE_PATH . '/storage/logs/cron-' . date('Y-m') . '.log', $line . "\n", FILE_APPEND | LOCK_EX);

flock($lock, LOCK_UN);
fclose($lock);
