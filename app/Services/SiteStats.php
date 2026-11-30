<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Statistiques de disponibilité et de temps de réponse d'un site, à partir des relevés HTTP.
 * Sert aux graphiques de la fiche site (et plus tard aux rapports clients).
 */
final class SiteStats
{
    /** Périodes proposées : clé => [libellé, durée en secondes, regroupement]. */
    public const PERIODS = [
        '24h' => ['24 heures', 86400, 'hour'],
        '7j'  => ['7 jours', 7 * 86400, 'day'],
        '30j' => ['30 jours', 30 * 86400, 'day'],
    ];

    /**
     * Relevés regroupés par heure ou par jour, sans trou (les tranches vides ont total = 0).
     * @return array<int, array{start:int, label:string, total:int, ok:int, avg:?int, min:?int, max:?int}>
     */
    public static function series(int $siteId, string $period): array
    {
        [, $duration, $unit] = self::PERIODS[$period] ?? self::PERIODS['30j'];
        $step = $unit === 'hour' ? 3600 : 86400;
        // Première tranche alignée sur le début d'heure / de jour
        $end = $unit === 'hour' ? strtotime(date('Y-m-d H:00:00')) : strtotime('today');
        $start = $end - $duration + $step;

        $format = $unit === 'hour' ? '%Y-%m-%d %H:00:00' : '%Y-%m-%d 00:00:00';
        $rows = Database::fetchAll(
            "SELECT DATE_FORMAT(created_at, '$format') AS bucket, COUNT(*) AS total, SUM(ok) AS ok,
                    ROUND(AVG(CASE WHEN ok = 1 THEN response_ms END)) AS avg_ms,
                    MIN(CASE WHEN ok = 1 THEN response_ms END) AS min_ms,
                    MAX(CASE WHEN ok = 1 THEN response_ms END) AS max_ms
             FROM checks WHERE site_id = ? AND type = 'http' AND created_at >= ?
             GROUP BY bucket",
            [$siteId, date('Y-m-d H:i:s', $start)]
        );
        $byBucket = array_column($rows, null, 'bucket');

        $series = [];
        for ($t = $start; $t <= $end; $t += $step) {
            $key = date($unit === 'hour' ? 'Y-m-d H:00:00' : 'Y-m-d 00:00:00', $t);
            $r = $byBucket[$key] ?? null;
            $series[] = [
                'start' => $t,
                'label' => $unit === 'hour' ? date('H\h', $t) : date('d/m', $t),
                'total' => (int) ($r['total'] ?? 0),
                'ok'    => (int) ($r['ok'] ?? 0),
                'avg'   => isset($r['avg_ms']) ? (int) $r['avg_ms'] : null,
                'min'   => isset($r['min_ms']) ? (int) $r['min_ms'] : null,
                'max'   => isset($r['max_ms']) ? (int) $r['max_ms'] : null,
            ];
        }
        return $series;
    }

    /** Résumé d'une série : disponibilité globale, temps moyen, nombre de relevés. */
    public static function summary(array $series): array
    {
        $total = array_sum(array_column($series, 'total'));
        $ok = array_sum(array_column($series, 'ok'));
        $weighted = 0;
        $count = 0;
        foreach ($series as $b) {
            if ($b['avg'] !== null) {
                $weighted += $b['avg'] * $b['ok'];
                $count += $b['ok'];
            }
        }
        return [
            'checks' => $total,
            'uptime' => $total > 0 ? $ok / $total * 100 : null,
            'avg'    => $count > 0 ? (int) round($weighted / $count) : null,
        ];
    }

    /**
     * Incidents de la période : suites d'au moins 2 échecs consécutifs (même règle que l'alerte « hors ligne »).
     * @return array<int, array{start:string, end:?string, duration:int, error:string, ongoing:bool}>
     */
    public static function incidents(int $siteId, string $period, int $limit = 10): array
    {
        [, $duration] = self::PERIODS[$period] ?? self::PERIODS['30j'];
        $rows = Database::fetchAll(
            "SELECT ok, http_code, detail, created_at FROM checks
             WHERE site_id = ? AND type = 'http' AND created_at >= ? ORDER BY created_at",
            [$siteId, date('Y-m-d H:i:s', time() - $duration)]
        );
        $incidents = [];
        $run = [];
        $close = static function (?string $endAt) use (&$run, &$incidents): void {
            if (count($run) >= Monitor::FAILS_BEFORE_DOWN) {
                $first = $run[0];
                $detail = $first['detail'] ? json_decode((string) $first['detail'], true) : null;
                $error = $detail['error'] ?? ($first['http_code'] ? 'Erreur ' . $first['http_code'] : 'Aucune réponse');
                $end = $endAt ?? date('Y-m-d H:i:s');
                $incidents[] = [
                    'start'    => $first['created_at'],
                    'end'      => $endAt,
                    'duration' => max(0, strtotime($end) - strtotime($first['created_at'])),
                    'error'    => (string) $error,
                    'ongoing'  => $endAt === null,
                ];
            }
            $run = [];
        };
        foreach ($rows as $r) {
            if ((int) $r['ok'] === 0) {
                $run[] = $r;
            } elseif ($run) {
                $close($r['created_at']); // fin de l'incident au premier contrôle réussi
            }
        }
        if ($run) {
            $close(null); // toujours en cours
        }
        return array_slice(array_reverse($incidents), 0, $limit);
    }

    /** Durée lisible : « 12 min », « 2 h 05 », « 3 j 4 h ». */
    public static function duration(int $seconds): string
    {
        if ($seconds < 3600) {
            return max(1, intdiv($seconds, 60)) . ' min';
        }
        if ($seconds < 86400) {
            return intdiv($seconds, 3600) . ' h ' . str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT);
        }
        return intdiv($seconds, 86400) . ' j ' . intdiv($seconds % 86400, 3600) . ' h';
    }
}
