<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Migrator;

/**
 * Mise à jour de la base après l'envoi d'une nouvelle version par FTP.
 * Un bandeau apparaît dans le dashboard quand des migrations sont en attente.
 */
final class UpdateController
{
    public function migrate(): void
    {
        $applied = (new Migrator(Database::pdo()))->run();
        Audit::log('update.migrate', null, ['applied' => $applied]);
        flash('ok', $applied
            ? 'Base mise à jour : ' . implode(', ', $applied) . '.'
            : 'La base était déjà à jour.');
        redirect('/');
    }
}
