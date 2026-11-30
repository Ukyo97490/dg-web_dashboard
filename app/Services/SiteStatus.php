<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Settings;
use App\Models\Site;

/**
 * Calcule l'état affiché d'un site à partir de ses colonnes « état courant ».
 * Un seul endroit pour les règles : vue d'ensemble, liste des sites et fiche site s'en servent.
 *
 * Statut affiché :
 *  - « Hors ligne »    : déclaré hors ligne (2 échecs consécutifs) ;
 *  - « À surveiller »  : en ligne mais un point demande attention (SSL < 14 j, domaine < 30 j,
 *                        sauvegarde en retard, PHP obsolète, alerte ouverte) ;
 *  - « En ligne »      : tout va bien ;
 *  - « Non contrôlé »  : aucun contrôle encore effectué.
 */
final class SiteStatus
{
    /**
     * Surveillance du retard des sauvegardes. Désactivée tant que les sauvegardes automatiques
     * n'existent pas (étape 5), sauf pour les sites de démonstration.
     */
    public const BACKUP_MONITORING = false;

    public const SSL_WARN_DAYS = 14;
    public const DOMAIN_WARN_DAYS = 30;

    public const LABELS = [
        'ok'      => 'En ligne',
        'warn'    => 'À surveiller',
        'down'    => 'Hors ligne',
        'neutral' => 'Non contrôlé',
    ];

    /**
     * @param array $openAlerts alertes ouvertes de ce site
     * @return array données prêtes à afficher
     */
    public static function describe(array $site, array $openAlerts = []): array
    {
        $sslDays    = self::daysUntil($site['ssl_expires_at']);
        $domainDays = self::daysUntil($site['domain_expires_at']);
        $backupLate = self::backupLate($site);
        $phpOld     = self::phpObsolete($site['php_version']);

        $warnings = [];
        if ($sslDays !== null && $sslDays < self::SSL_WARN_DAYS) {
            $warnings[] = 'SSL expire dans ' . $sslDays . ' j';
        }
        if ($domainDays !== null && $domainDays < self::DOMAIN_WARN_DAYS) {
            $warnings[] = 'Domaine expire dans ' . $domainDays . ' j';
        }
        if ($backupLate) {
            $warnings[] = 'Sauvegarde en retard';
        }
        if ($phpOld) {
            $warnings[] = 'PHP obsolète';
        }

        if ($site['status'] === 'down') {
            $state = 'down';
        } elseif ($site['status'] === 'unknown' || $site['last_check_at'] === null) {
            $state = 'neutral';
        } elseif ($warnings || $openAlerts) {
            $state = 'warn';
        } else {
            $state = 'ok';
        }

        return [
            'state'        => $state,
            'label'        => self::LABELS[$state],
            'stack'        => Site::stackLabel($site),
            'response'     => $site['status'] === 'down' || $site['last_response_ms'] === null ? '—' : $site['last_response_ms'] . ' ms',
            'ssl'          => $sslDays !== null ? $sslDays . ' j' : (str_starts_with((string) $site['url'], 'http://') ? 'sans SSL' : '—'),
            'ssl_warn'     => $sslDays !== null && $sslDays < self::SSL_WARN_DAYS,
            'domain'       => $domainDays === null ? '—' : $domainDays . ' j',
            'domain_warn'  => $domainDays !== null && $domainDays < self::DOMAIN_WARN_DAYS,
            'backup'       => $site['last_backup_at'] ? ago($site['last_backup_at']) : ($site['backup_frequency'] === 'none' ? '—' : 'jamais'),
            'backup_warn'  => $backupLate,
            'php'          => $site['php_version'] ?: '—',
            'php_warn'     => $phpOld,
            'warnings'     => $warnings,
        ];
    }

    /** Nombre de jours (arrondi vers le bas) avant une date, ou null. */
    public static function daysUntil(?string $date): ?int
    {
        if ($date === null || $date === '') {
            return null;
        }
        return (int) floor((strtotime($date) - time()) / 86400);
    }

    /** Vrai si une sauvegarde est planifiée et que la dernière date de plus longtemps que prévu. */
    public static function backupLate(array $site): bool
    {
        $max = match ($site['backup_frequency']) {
            'daily'  => 26 * 3600,      // un jour + 2 h de marge
            'weekly' => 8 * 86400,      // une semaine + 1 jour de marge
            default  => null,
        };
        if ($max === null || (!self::BACKUP_MONITORING && empty($site['is_demo']))) {
            return false;
        }
        if ($site['last_backup_at'] === null) {
            // Pas encore de sauvegarde : en retard seulement si le site est suivi depuis plus longtemps que la période
            return time() - strtotime($site['created_at']) > $max;
        }
        return time() - strtotime($site['last_backup_at']) > $max;
    }

    /**
     * Vrai si la dernière sauvegarde est assez récente pour la fréquence prévue.
     * Contrairement à backupLate(), ne dépend pas de BACKUP_MONITORING : sert au compteur « Sauvegardes à jour ».
     */
    public static function backupFresh(array $site): bool
    {
        $max = ['daily' => 26 * 3600, 'weekly' => 8 * 86400][$site['backup_frequency']] ?? null;
        return $max !== null && $site['last_backup_at'] !== null && time() - strtotime($site['last_backup_at']) <= $max;
    }

    public static function phpObsolete(?string $version): bool
    {
        if ($version === null || $version === '') {
            return false;
        }
        $min = (string) Settings::get('php_min_version', '8.2');
        return version_compare($version, $min, '<');
    }
}
