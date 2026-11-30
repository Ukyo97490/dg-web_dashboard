<?php
declare(strict_types=1);

namespace App\Services\Backup;

use App\Core\Database;
use App\Core\Settings;

/**
 * Rétention des sauvegardes, par site :
 *  - quotidiennes : les N dernières (7 par défaut) ;
 *  - hebdomadaires : les N dernières (4 par défaut) ;
 *  - manuelles : les N dernières (3 par défaut).
 * On compte des lots complets (base + fichiers), jamais une sauvegarde à moitié.
 * Les échecs de plus de 7 jours sont aussi nettoyés.
 */
final class Retention
{
    public static function apply(int $siteId): int
    {
        $keep = [
            'daily'  => max(1, (int) Settings::get('retention_daily', 7)),
            'weekly' => max(1, (int) Settings::get('retention_weekly', 4)),
            'manual' => max(1, (int) Settings::get('retention_manual', 3)),
        ];
        $deleted = 0;
        foreach ($keep as $kind => $n) {
            $batches = Database::fetchAll(
                "SELECT batch, MAX(created_at) AS at FROM backups
                 WHERE site_id = ? AND kind = ? AND batch IS NOT NULL
                 GROUP BY batch HAVING SUM(status <> 'done') = 0
                 ORDER BY at DESC",
                [$siteId, $kind]
            );
            foreach (array_slice($batches, $n) as $old) {
                $deleted += self::deleteBatch((string) $old['batch']);
            }
        }
        // Échecs anciens
        foreach (Database::fetchAll(
            "SELECT DISTINCT batch FROM backups WHERE site_id = ? AND status = 'failed' AND created_at < NOW() - INTERVAL 7 DAY",
            [$siteId]
        ) as $f) {
            $deleted += self::deleteBatch((string) $f['batch']);
        }
        return $deleted;
    }

    /** Supprime les fichiers et les lignes d'un lot. */
    public static function deleteBatch(string $batch): int
    {
        $rows = Database::fetchAll('SELECT * FROM backups WHERE batch = ?', [$batch]);
        foreach ($rows as $b) {
            self::deleteFiles($b);
        }
        Database::execute('DELETE FROM backups WHERE batch = ?', [$batch]);
        return count($rows);
    }

    public static function deleteFiles(array $b): void
    {
        foreach (BackupRunner::files($b) as $rel) {
            $abs = BackupRunner::absolute($rel);
            if ($abs !== null) {
                @unlink($abs);
            }
        }
    }
}
