<?php
declare(strict_types=1);

namespace App\Services\Backup;

use App\Core\Database;
use App\Services\SiteStatus;

/**
 * Planification des sauvegardes (appelée par le cron).
 *  - quotidienne : chaque jour à partir de 2 h ; celle du dimanche compte comme « hebdomadaire » pour la rétention ;
 *  - hebdomadaire : le dimanche à partir de 3 h.
 * Seuls les sites dont l'agent répond en HTTPS sont sauvegardés.
 */
final class BackupScheduler
{
    public const DAILY_HOUR = 2;
    public const WEEKLY_HOUR = 3;

    /** @return int nombre de lots créés */
    public static function enqueueDue(array $sites): int
    {
        $hour = (int) date('G');
        $sunday = date('w') === '0';
        $created = 0;
        foreach ($sites as $site) {
            if (!SiteStatus::backupCapable($site)) {
                continue;
            }
            if ($site['backup_frequency'] === 'daily' && $hour >= self::DAILY_HOUR) {
                if (!self::hasScheduledSince((int) $site['id'], date('Y-m-d 00:00:00'))) {
                    BackupRunner::enqueue($site, $sunday ? 'weekly' : 'daily');
                    $created++;
                }
            } elseif ($site['backup_frequency'] === 'weekly' && $sunday && $hour >= self::WEEKLY_HOUR) {
                if (!self::hasScheduledSince((int) $site['id'], date('Y-m-d 00:00:00'))) {
                    BackupRunner::enqueue($site, 'weekly');
                    $created++;
                }
            }
        }
        return $created;
    }

    /**
     * Vrai si une sauvegarde planifiée a déjà été lancée depuis cette date, quel que soit son résultat.
     * Un échec n'est pas relancé automatiquement (sinon toutes les 5 min) : il lève une alerte,
     * et la sauvegarde peut être relancée à la main depuis la fiche du site.
     */
    private static function hasScheduledSince(int $siteId, string $since): bool
    {
        return (bool) Database::value(
            "SELECT 1 FROM backups WHERE site_id = ? AND kind IN ('daily', 'weekly') AND created_at >= ? LIMIT 1",
            [$siteId, $since]
        );
    }
}
