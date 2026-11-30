<?php
declare(strict_types=1);

namespace App\Services\Alerts;

use App\Core\Database;
use App\Services\SiteStatus;

/**
 * Moteur d'alertes : compare l'état de chaque site aux règles et ouvre / met à jour / résout les alertes.
 *
 * - Une seule alerte non résolue par site et par type.
 * - Une alerte « traitée » (acquittée) reste en place sans relance, jusqu'à ce que le problème disparaisse.
 * - Les événements (ouvertures, résolutions) sont renvoyés au Notifier qui décide des envois.
 */
final class AlertEngine
{
    /**
     * Évalue une liste de sites (relus en base après les contrôles).
     * @return array{opened: array, resolved: array}
     */
    public static function evaluate(array $sites): array
    {
        $events = ['opened' => [], 'resolved' => []];
        foreach ($sites as $site) {
            foreach (self::conditions($site) as $type => $cond) {
                $e = self::apply($site, $type, $cond);
                if ($e !== null) {
                    $events[$e[0]][] = $e[1];
                }
            }
        }
        return $events;
    }

    /**
     * Règles d'alerte pour un site.
     * @return array<string, ?array{severity:string, title:string, detail:string}> null = condition absente
     */
    private static function conditions(array $site): array
    {
        $name = $site['name'];
        $c = [];

        // Hors ligne (après 2 échecs consécutifs, voir Monitor)
        $c['down'] = $site['status'] === 'down'
            ? ['severity' => 'down', 'title' => "$name ne répond plus", 'detail' => (string) ($site['last_error'] ?? 'Aucune réponse')]
            : null;

        // Certificat SSL
        $ssl = SiteStatus::daysUntil($site['ssl_expires_at']);
        $c['ssl_expiry'] = ($ssl !== null && $ssl < SiteStatus::SSL_WARN_DAYS)
            ? ['severity' => $ssl < 0 ? 'down' : 'warn',
               'title' => $ssl < 0 ? "$name : certificat SSL expiré" : "$name : SSL expire dans $ssl jour" . ($ssl > 1 ? 's' : ''),
               'detail' => 'Expiration le ' . fr_date($site['ssl_expires_at']) . ($site['ssl_issuer'] ? ' · ' . $site['ssl_issuer'] : '')]
            : null;

        // Nom de domaine
        $dom = SiteStatus::daysUntil($site['domain_expires_at']);
        $c['domain_expiry'] = ($dom !== null && $dom < SiteStatus::DOMAIN_WARN_DAYS)
            ? ['severity' => $dom < 7 ? 'down' : 'warn',
               'title' => $dom < 0 ? "$name : nom de domaine expiré" : "$name : domaine expire dans $dom jour" . ($dom > 1 ? 's' : ''),
               'detail' => 'Expiration le ' . fr_date($site['domain_expires_at']) . ' · renouvellement à vérifier']
            : null;

        // Sauvegarde en retard (planifiée mais trop ancienne)
        $c['backup_late'] = SiteStatus::backupLate($site)
            ? ['severity' => 'warn', 'title' => "$name : sauvegarde en retard",
               'detail' => $site['last_backup_at'] ? 'Dernière ' . ago($site['last_backup_at']) : 'Aucune sauvegarde']
            : null;

        // Dernière sauvegarde échouée (se résout à la prochaine sauvegarde réussie)
        $c['backup_failed'] = ($site['last_backup_status'] ?? null) === 'failed'
            ? ['severity' => 'warn', 'title' => "$name : sauvegarde échouée", 'detail' => (string) ($site['last_backup_error'] ?? 'Erreur inconnue')]
            : null;

        // Fichiers modifiés depuis la dernière validation (contrôle d'intégrité)
        $c['integrity'] = ($site['integrity_status'] ?? null) === 'changed'
            ? ['severity' => 'warn', 'title' => "$name : " . (int) $site['integrity_changes'] . ' fichier(s) modifié(s)',
               'detail' => 'À vérifier puis valider dans la fiche du site (mise à jour légitime ou piratage ?)']
            : null;

        // PHP obsolète (version remontée par l'agent, étape 4)
        $c['php_obsolete'] = SiteStatus::phpObsolete($site['php_version'])
            ? ['severity' => 'warn', 'title' => "$name : PHP {$site['php_version']} obsolète", 'detail' => 'Mise à jour de PHP recommandée']
            : null;

        return $c;
    }

    /**
     * Applique une règle : ouvre, met à jour ou résout l'alerte correspondante.
     * @return ?array{0:string, 1:array} événement éventuel
     */
    private static function apply(array $site, string $type, ?array $cond): ?array
    {
        $now = date('Y-m-d H:i:s');
        $current = Database::fetch(
            "SELECT * FROM alerts WHERE site_id = ? AND type = ? AND state <> 'resolved' ORDER BY id DESC LIMIT 1",
            [$site['id'], $type]
        );

        if ($cond === null) {
            if ($current === null) {
                return null;
            }
            Database::execute("UPDATE alerts SET state = 'resolved', resolved_at = ? WHERE id = ?", [$now, $current['id']]);
            return ['resolved', $current + ['site_name' => $site['name'], 'resolved_at' => $now]];
        }

        if ($current !== null) {
            // Problème toujours présent : on rafraîchit le texte (ex. nombre de jours) sans nouvelle notification
            Database::execute(
                'UPDATE alerts SET severity = ?, title = ?, detail = ?, last_seen_at = ? WHERE id = ?',
                [$cond['severity'], mb_substr($cond['title'], 0, 190), mb_substr($cond['detail'], 0, 255), $now, $current['id']]
            );
            return null;
        }

        $id = Database::insert('alerts', [
            'site_id'       => (int) $site['id'],
            'type'          => $type,
            'severity'      => $cond['severity'],
            'title'         => mb_substr($cond['title'], 0, 190),
            'detail'        => mb_substr($cond['detail'], 0, 255),
            'state'         => 'open',
            'first_seen_at' => $now,
            'last_seen_at'  => $now,
        ]);
        return ['opened', Database::fetch('SELECT * FROM alerts WHERE id = ?', [$id]) + ['site_name' => $site['name']]];
    }
}
