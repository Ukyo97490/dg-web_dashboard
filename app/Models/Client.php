<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Clients (table clients). Créés automatiquement à la saisie d'un site.
 */
final class Client
{
    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM clients ORDER BY name');
    }

    /** Renvoie l'id du client portant ce nom, en le créant si besoin. Null si le nom est vide. */
    public static function idForName(string $name): ?int
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $id = Database::value('SELECT id FROM clients WHERE name = ?', [$name]);
        if ($id !== null) {
            return (int) $id;
        }
        return Database::insert('clients', ['name' => mb_substr($name, 0, 120), 'created_at' => date('Y-m-d H:i:s')]);
    }

    /** Supprime les clients qui n'ont plus aucun site. */
    public static function purgeOrphans(): void
    {
        Database::execute('DELETE FROM clients WHERE id NOT IN (SELECT DISTINCT client_id FROM sites WHERE client_id IS NOT NULL)');
    }
}
