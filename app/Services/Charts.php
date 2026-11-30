<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Graphiques SVG dessinés côté serveur, sans librairie ni JavaScript.
 * Les couleurs viennent des classes CSS (app.css), pour respecter la charte et la CSP.
 * Chaque élément porte un <title> (info-bulle au survol) et le SVG a un libellé accessible.
 */
final class Charts
{
    private const W = 720;
    private const LEFT = 44;   // place pour les graduations
    private const RIGHT = 8;
    private const TOP = 10;
    private const BOTTOM = 22; // place pour les dates

    /**
     * Barres de disponibilité (une par tranche) : vert ≥ 99,5 %, orange ≥ 95 %, rouge en dessous, gris sans relevé.
     */
    public static function uptimeBars(array $series, int $height = 120): string
    {
        $n = max(1, count($series));
        $plotW = self::W - self::LEFT - self::RIGHT;
        $plotH = $height - self::TOP - self::BOTTOM;
        $slot = $plotW / $n;
        $gap = $slot > 8 ? 2 : 1;

        $svg = self::open($height, 'Disponibilité par ' . (self::isHourly($series) ? 'heure' : 'jour'));
        // Graduations 100 %, 50 %, 0 %
        foreach ([100, 50, 0] as $pct) {
            $y = self::TOP + $plotH * (1 - $pct / 100);
            $svg .= sprintf('<line class="ch-grid" x1="%d" y1="%.1f" x2="%d" y2="%.1f"/>', self::LEFT, $y, self::W - self::RIGHT, $y);
            $svg .= sprintf('<text class="ch-axis" x="%d" y="%.1f" text-anchor="end">%d %%</text>', self::LEFT - 6, $y + 4, $pct);
        }
        foreach ($series as $i => $b) {
            $x = self::LEFT + $i * $slot + $gap / 2;
            $w = max(1, $slot - $gap);
            if ($b['total'] === 0) {
                $svg .= sprintf('<rect class="ch-bar none" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="1.5"><title>%s : aucun relevé</title></rect>',
                    $x, self::TOP + $plotH - 3, $w, 3, e(self::when($b, $series)));
                continue;
            }
            $pct = $b['ok'] / $b['total'] * 100;
            // Hauteur minimale visible, même pour une très mauvaise disponibilité
            $h = max(3, $plotH * $pct / 100);
            $cls = $pct >= 99.5 ? 'ok' : ($pct >= 95 ? 'warn' : 'down');
            $svg .= sprintf('<rect class="ch-bar %s" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="1.5"><title>%s : %s %% (%d / %d contrôles)</title></rect>',
                $cls, $x, self::TOP + $plotH - $h, $w, $h, e(self::when($b, $series)), number_format($pct, 1, ',', ''), $b['ok'], $b['total']);
        }
        $svg .= self::xLabels($series, $slot, $height);
        return $svg . '</svg>';
    }

    /**
     * Temps de réponse : courbe de la moyenne et bande min–max, sur une échelle arrondie.
     */
    public static function responseLine(array $series, int $height = 160): string
    {
        $n = max(1, count($series));
        $plotW = self::W - self::LEFT - self::RIGHT;
        $plotH = $height - self::TOP - self::BOTTOM;
        $slot = $plotW / $n;

        $maxVal = 0;
        foreach ($series as $b) {
            $maxVal = max($maxVal, (int) ($b['max'] ?? 0));
        }
        $scale = self::niceMax($maxVal ?: 500);
        $x = static fn (int $i): float => self::LEFT + $i * $slot + $slot / 2;
        $y = static fn (int $v): float => self::TOP + $plotH * (1 - min($v, $scale) / $scale);

        $svg = self::open($height, 'Temps de réponse moyen');
        foreach ([1, 0.5, 0] as $f) {
            $val = (int) round($scale * $f);
            $yy = $y($val);
            $svg .= sprintf('<line class="ch-grid" x1="%d" y1="%.1f" x2="%d" y2="%.1f"/>', self::LEFT, $yy, self::W - self::RIGHT, $yy);
            $svg .= sprintf('<text class="ch-axis" x="%d" y="%.1f" text-anchor="end">%s</text>', self::LEFT - 6, $yy + 4, self::ms($val));
        }

        // Segments continus (une tranche sans relevé coupe la courbe)
        $segments = [];
        $current = [];
        foreach ($series as $i => $b) {
            if ($b['avg'] === null) {
                if ($current) {
                    $segments[] = $current;
                    $current = [];
                }
                continue;
            }
            $current[] = [$i, $b];
        }
        if ($current) {
            $segments[] = $current;
        }

        foreach ($segments as $seg) {
            // Bande min–max
            if (count($seg) > 1) {
                $top = $bottom = [];
                foreach ($seg as [$i, $b]) {
                    $top[] = sprintf('%.1f,%.1f', $x($i), $y((int) $b['max']));
                    $bottom[] = sprintf('%.1f,%.1f', $x($i), $y((int) $b['min']));
                }
                $svg .= '<polygon class="ch-band" points="' . implode(' ', $top) . ' ' . implode(' ', array_reverse($bottom)) . '"/>';
            }
            // Courbe de la moyenne
            $pts = array_map(static fn ($p) => sprintf('%.1f,%.1f', $x($p[0]), $y((int) $p[1]['avg'])), $seg);
            $svg .= count($pts) > 1 ? '<polyline class="ch-line" points="' . implode(' ', $pts) . '"/>' : '';
            // Points survolables (info-bulle)
            foreach ($seg as [$i, $b]) {
                $svg .= sprintf('<circle class="ch-dot" cx="%.1f" cy="%.1f" r="%s"><title>%s : %s en moyenne (min %s, max %s)</title></circle>',
                    $x($i), $y((int) $b['avg']), $n > 40 ? '2' : '3', e(self::when($b, $series)), self::ms((int) $b['avg']), self::ms((int) $b['min']), self::ms((int) $b['max']));
            }
        }
        $svg .= self::xLabels($series, $slot, $height);
        return $svg . '</svg>';
    }

    // ------------------------------------------------------------------ outils

    private static function open(int $height, string $label): string
    {
        return sprintf('<svg class="chart" viewBox="0 0 %d %d" role="img" aria-label="%s" xmlns="http://www.w3.org/2000/svg">', self::W, $height, e($label));
    }

    /** Dates sous l'axe : environ 6 étiquettes réparties. */
    private static function xLabels(array $series, float $slot, int $height): string
    {
        $n = count($series);
        $every = max(1, (int) ceil($n / 6));
        $out = '';
        foreach ($series as $i => $b) {
            if (($n - 1 - $i) % $every !== 0) {
                continue; // on aligne les étiquettes sur la tranche la plus récente
            }
            $out .= sprintf('<text class="ch-axis" x="%.1f" y="%d" text-anchor="middle">%s</text>', self::LEFT + $i * $slot + $slot / 2, $height - 6, e($b['label']));
        }
        return $out;
    }

    private static function isHourly(array $series): bool
    {
        return count($series) > 1 && ($series[1]['start'] - $series[0]['start']) < 86400;
    }

    private static function when(array $b, array $series): string
    {
        return self::isHourly($series) ? date('d/m H\h', $b['start']) . '–' . date('H\h', $b['start'] + 3600) : date('d/m/Y', $b['start']);
    }

    /** Maximum « rond » pour l'échelle : 200, 250, 500, 1000, 2000… */
    private static function niceMax(int $v): int
    {
        foreach ([100, 200, 250, 500, 750, 1000, 1500, 2000, 3000, 5000, 10000, 20000, 30000] as $step) {
            if ($v <= $step) {
                return $step;
            }
        }
        return (int) (ceil($v / 10000) * 10000);
    }

    private static function ms(int $v): string
    {
        return $v >= 1000 ? number_format($v / 1000, $v >= 10000 ? 0 : 1, ',', '') . ' s' : $v . ' ms';
    }
}
