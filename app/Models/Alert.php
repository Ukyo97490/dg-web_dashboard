<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Alertes (table alerts). Le moteur d'alertes (étape 3) les ouvre et les résout ;
 * l'interface permet de les marquer comme traitées.
 */
final class Alert
{
    public static function countOpen(): int
    {
        return (int) Database::value("SELECT COUNT(*) FROM alerts WHERE state = 'open'");
    }

    /** Alertes récentes : ouvertes d'abord, puis les plus récentes. */
    public static function recent(int $limit = 5): array
    {
        return Database::fetchAll(
            "SELECT a.*, s.name AS site_name FROM alerts a LEFT JOIN sites s ON s.id = a.site_id
             WHERE a.state <> 'resolved' OR a.resolved_at >= NOW() - INTERVAL 1 DAY
             ORDER BY (a.state = 'open') DESC, FIELD(a.severity, 'down', 'warn', 'info'), a.last_seen_at DESC
             LIMIT " . max(1, $limit)
        );
    }

    /** Alertes ouvertes indexées par site : [site_id => [alerte, …]]. */
    public static function openBySite(): array
    {
        $map = [];
        foreach (Database::fetchAll("SELECT * FROM alerts WHERE state = 'open'") as $a) {
            $map[(int) $a['site_id']][] = $a;
        }
        return $map;
    }
}
