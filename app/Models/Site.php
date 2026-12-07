<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Security\Crypto;

/**
 * Sites suivis (table sites).
 */
final class Site
{
    public const STACKS = [
        'php'       => 'PHP vanilla',
        'laravel'   => 'Laravel',
        'wordpress' => 'WordPress',
        'react'     => 'React',
        'other'     => 'Autre',
    ];

    /** Noms affichés des CMS/frameworks détectés par l'agent. */
    public const CMS_LABELS = [
        'wordpress' => 'WordPress',
        'laravel'   => 'Laravel',
        'react'     => 'React (build statique)',
        'static'    => 'Site statique',
        'php'       => 'PHP vanilla',
    ];

    public const BACKUP_FREQUENCIES = [
        'none'   => 'Aucune',
        'daily'  => 'Quotidienne',
        'weekly' => 'Hebdomadaire',
    ];

    public const BACKUP_SCOPES = [
        'db'    => 'Base seule',
        'full'  => 'Base + fichiers',
        'files' => 'Fichiers seuls (site sans base, ex. React)',
    ];

    /** Colonnes modifiables depuis le formulaire. */
    public const EDITABLE = ['client_id', 'name', 'url', 'stack', 'stack_detail', 'host', 'notes', 'agent_url', 'backup_frequency', 'backup_scope', 'has_db'];

    private const SELECT = 'SELECT s.*, c.name AS client_name FROM sites s LEFT JOIN clients c ON c.id = s.client_id';

    public static function find(int $id): ?array
    {
        return Database::fetch(self::SELECT . ' WHERE s.id = ?', [$id]);
    }

    /** Sites actifs (non archivés), ou archivés si $archived = true. */
    public static function all(bool $archived = false): array
    {
        return Database::fetchAll(
            self::SELECT . ' WHERE s.archived_at IS ' . ($archived ? 'NOT NULL' : 'NULL') . ' ORDER BY s.name'
        );
    }

    public static function countArchived(): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM sites WHERE archived_at IS NOT NULL');
    }

    /** @param ?string $agentKey clé déjà réservée (agent téléchargé avant l'ajout), sinon une nouvelle */
    public static function create(array $data, ?string $agentKey = null): int
    {
        $data = array_intersect_key($data, array_flip(self::EDITABLE));
        $data['agent_key']  = Crypto::encrypt($agentKey ?? self::newAgentKey());
        $data['created_at'] = date('Y-m-d H:i:s');
        return Database::insert('sites', $data);
    }

    public static function update(int $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::EDITABLE));
        $data['updated_at'] = date('Y-m-d H:i:s');
        Database::update('sites', $id, $data);
    }

    public static function setArchived(int $id, bool $archived): void
    {
        Database::execute(
            'UPDATE sites SET archived_at = ' . ($archived ? 'NOW()' : 'NULL') . ', updated_at = NOW() WHERE id = ?',
            [$id]
        );
    }

    /** Suppression définitive (relevés, alertes et sauvegardes en base suivent par cascade). */
    public static function delete(int $id): void
    {
        Database::execute('DELETE FROM sites WHERE id = ?', [$id]);
    }

    /** Clé secrète d'agent : 32 octets aléatoires, en hexadécimal. */
    public static function newAgentKey(): string
    {
        return bin2hex(random_bytes(32));
    }

    /** Clé de l'agent en clair (pour générer le fichier ou signer les requêtes). */
    public static function agentKey(array $site): ?string
    {
        return empty($site['agent_key']) ? null : Crypto::decrypt($site['agent_key']);
    }

    /** Remplace la clé de l'agent (l'ancien fichier agent cesse de fonctionner). */
    public static function rotateAgentKey(int $id): void
    {
        Database::execute('UPDATE sites SET agent_key = ?, updated_at = NOW() WHERE id = ?', [Crypto::encrypt(self::newAgentKey()), $id]);
    }

    /** Libellé de la stack : « Laravel », « PHP · Stripe »… */
    public static function stackLabel(array $site): string
    {
        $base = self::STACKS[$site['stack']] ?? 'Autre';
        if ($site['stack_detail'] !== '') {
            $short = $site['stack'] === 'php' ? 'PHP' : $base;
            return $short . ' · ' . $site['stack_detail'];
        }
        return $base;
    }

    /** Nom de domaine d'un site (sans www). */
    public static function domain(array $site): string
    {
        $host = (string) parse_url($site['url'], PHP_URL_HOST);
        return preg_replace('/^www\./', '', $host);
    }
}
