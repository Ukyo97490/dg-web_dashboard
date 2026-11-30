<?php
declare(strict_types=1);

namespace App\Services\Security;

/**
 * Générateur de QR code minimaliste, écrit à la main (aucune dépendance).
 *
 * Périmètre volontairement limité à ce dont on a besoin pour la 2FA :
 * - mode « octets » (UTF-8), niveau de correction M (~15 %) ;
 * - versions 1 à 10 (jusqu'à 213 octets, une URI otpauth en fait ~150) ;
 * - sortie SVG (noir sur blanc, avec la marge de 4 modules imposée par la norme).
 *
 * Algorithme d'après la norme ISO/IEC 18004 (structure inspirée de l'implémentation de référence de Nayuki).
 */
final class QrCode
{
    // Index = version (1 à 10), niveau M
    private const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];
    private const NUM_BLOCKS    = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];
    private const FORMAT_BITS_M = 0; // bits de format du niveau M

    private int $size;
    /** @var bool[][] modules [y][x] : true = noir */
    private array $modules = [];
    /** @var bool[][] modules réservés aux motifs fixes */
    private array $isFunction = [];

    private function __construct(private int $version)
    {
        $this->size = $version * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->modules    = array_fill(0, $this->size, $row);
        $this->isFunction = array_fill(0, $this->size, $row);
    }

    /** Renvoie le QR code sous forme de balise SVG. */
    public static function svg(string $text, int $pixelSize = 220): string
    {
        $qr = self::encode($text);
        $n = $qr->size + 8; // marge de 4 modules de chaque côté
        $path = '';
        for ($y = 0; $y < $qr->size; $y++) {
            for ($x = 0; $x < $qr->size; $x++) {
                if ($qr->modules[$y][$x]) {
                    $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
                }
            }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" width="' . $pixelSize
            . '" height="' . $pixelSize . '" shape-rendering="crispEdges" role="img" aria-label="QR code d\'activation">'
            . '<rect width="100%" height="100%" fill="#FFFFFF"/><path d="' . $path . '" fill="#000000"/></svg>';
    }

    /** Matrice brute (tests). @return bool[][] */
    public static function matrix(string $text): array
    {
        return self::encode($text)->modules;
    }

    private static function encode(string $text): self
    {
        $len = strlen($text);
        // Choix de la plus petite version qui peut contenir les données
        for ($ver = 1; $ver <= 10; $ver++) {
            $capacityBits = self::numDataCodewords($ver) * 8;
            $countBits = $ver < 10 ? 8 : 16;
            if (4 + $countBits + $len * 8 <= $capacityBits) {
                break;
            }
        }
        if ($ver > 10) {
            throw new \InvalidArgumentException('Texte trop long pour le QR code.');
        }

        // Flux de bits : mode octets (0100), longueur, données
        $bits = [];
        self::appendBits($bits, 0b0100, 4);
        self::appendBits($bits, $len, $ver < 10 ? 8 : 16);
        for ($i = 0; $i < $len; $i++) {
            self::appendBits($bits, ord($text[$i]), 8);
        }
        $capacityBits = self::numDataCodewords($ver) * 8;
        self::appendBits($bits, 0, min(4, $capacityBits - count($bits)));      // terminateur
        self::appendBits($bits, 0, (8 - count($bits) % 8) % 8);                 // alignement sur l'octet
        for ($pad = 0xEC; count($bits) < $capacityBits; $pad ^= 0xEC ^ 0x11) {  // octets de remplissage
            self::appendBits($bits, $pad, 8);
        }
        $data = [];
        foreach (array_chunk($bits, 8) as $byte) {
            $data[] = (int) bindec(implode('', $byte));
        }

        $qr = new self($ver);
        $qr->drawFunctionPatterns();
        $qr->drawCodewords($qr->addEccAndInterleave($data));

        // On choisit le masque qui donne le moins de motifs gênants pour les lecteurs
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($m = 0; $m < 8; $m++) {
            $qr->applyMask($m);
            $qr->drawFormatBits($m);
            $p = $qr->penalty();
            if ($p < $bestPenalty) {
                $bestPenalty = $p;
                $bestMask = $m;
            }
            $qr->applyMask($m); // le masque est un XOR : le réappliquer l'annule
        }
        $qr->applyMask($bestMask);
        $qr->drawFormatBits($bestMask);
        return $qr;
    }

    private static function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; $i--) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    // ---------------------------------------------------------------- capacités

    private static function numRawDataModules(int $ver): int
    {
        $result = (16 * $ver + 128) * $ver + 64;
        if ($ver >= 2) {
            $numAlign = intdiv($ver, 7) + 2;
            $result -= (25 * $numAlign - 10) * $numAlign - 55;
            if ($ver >= 7) {
                $result -= 36;
            }
        }
        return $result;
    }

    private static function numDataCodewords(int $ver): int
    {
        return intdiv(self::numRawDataModules($ver), 8) - self::ECC_PER_BLOCK[$ver] * self::NUM_BLOCKS[$ver];
    }

    // ---------------------------------------------------------------- motifs fixes

    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        // Motifs de synchronisation (lignes pointillées)
        for ($i = 0; $i < $this->size; $i++) {
            $this->setFunction(6, $i, $i % 2 === 0);
            $this->setFunction($i, 6, $i % 2 === 0);
        }
        // Les trois grands carrés de repérage
        $this->drawFinder(3, 3);
        $this->drawFinder($this->size - 4, 3);
        $this->drawFinder(3, $this->size - 4);

        // Motifs d'alignement
        $pos = $this->alignmentPositions();
        $n = count($pos);
        for ($i = 0; $i < $n; $i++) {
            for ($j = 0; $j < $n; $j++) {
                // sauf aux trois coins occupés par les carrés de repérage
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $n - 1) || ($i === $n - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->setFunction($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }

        // Réservation des zones de format (valeurs définitives posées après le choix du masque)
        $this->drawFormatBits(0);
        $this->drawVersion();
    }

    private function drawFinder(int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                    $dist = max(abs($dx), abs($dy));
                    $this->setFunction($x, $y, $dist !== 2 && $dist !== 4);
                }
            }
        }
    }

    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $numAlign = intdiv($this->version, 7) + 2;
        $step = (int) (ceil(($this->version * 4 + 4) / ($numAlign * 2 - 2)) * 2);
        $result = [];
        for ($i = 0, $pos = $this->size - 7; $i < $numAlign - 1; $i++, $pos -= $step) {
            array_unshift($result, $pos);
        }
        array_unshift($result, 6);
        return $result;
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (self::FORMAT_BITS_M << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) !== 0;

        // Première copie (autour du carré en haut à gauche)
        for ($i = 0; $i <= 5; $i++) {
            $this->setFunction(8, $i, $bit($i));
        }
        $this->setFunction(8, 7, $bit(6));
        $this->setFunction(8, 8, $bit(7));
        $this->setFunction(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->setFunction(14 - $i, 8, $bit($i));
        }
        // Seconde copie (répartie entre les deux autres carrés)
        for ($i = 0; $i < 8; $i++) {
            $this->setFunction($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->setFunction(8, $this->size - 15 + $i, $bit($i));
        }
        $this->setFunction(8, $this->size - 8, true); // module toujours noir
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }
        $rem = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = ($this->version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) !== 0;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFunction($a, $b, $dark);
            $this->setFunction($b, $a, $dark);
        }
    }

    // ---------------------------------------------------------------- correction d'erreur

    private function addEccAndInterleave(array $data): array
    {
        $numBlocks = self::NUM_BLOCKS[$this->version];
        $eccLen = self::ECC_PER_BLOCK[$this->version];
        $rawCodewords = intdiv(self::numRawDataModules($this->version), 8);
        $numShort = $numBlocks - $rawCodewords % $numBlocks;
        $shortLen = intdiv($rawCodewords, $numBlocks);

        $divisor = self::rsDivisor($eccLen);
        $blocks = [];
        for ($i = 0, $k = 0; $i < $numBlocks; $i++) {
            $dataLen = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $dataLen);
            $k += $dataLen;
            $ecc = self::rsRemainder($dat, $divisor);
            if ($i < $numShort) {
                $dat[] = 0; // case vide pour aligner les blocs courts (ignorée à l'entrelacement)
            }
            $blocks[] = array_merge($dat, $ecc);
        }

        $result = [];
        $blockLen = count($blocks[0]);
        for ($i = 0; $i < $blockLen; $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                    $result[] = $block[$i];
                }
            }
        }
        return $result;
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMul($root, 0x02);
        }
        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= self::gfMul($coef, $factor);
            }
        }
        return $result;
    }

    /** Multiplication dans le corps de Galois GF(2^8), polynôme 0x11D. */
    private static function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z & 0xFF;
    }

    // ---------------------------------------------------------------- placement des données

    private function drawCodewords(array $data): void
    {
        $total = count($data) * 8;
        $i = 0;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5; // on saute la colonne de synchronisation
            }
            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vert : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) !== 0;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    7 => (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /**
     * Score de pénalité simplifié (règles 1, 2 et 4 de la norme).
     * Il sert seulement à choisir un « joli » masque : tout masque donne un QR code valide.
     */
    private function penalty(): int
    {
        $s = $this->size;
        $p = 0;
        // Règle 1 : suites de 5 modules ou plus de même couleur (lignes et colonnes)
        for ($a = 0; $a < $s; $a++) {
            foreach ([true, false] as $horizontal) {
                $run = 1;
                for ($b = 1; $b < $s; $b++) {
                    $cur  = $horizontal ? $this->modules[$a][$b] : $this->modules[$b][$a];
                    $prev = $horizontal ? $this->modules[$a][$b - 1] : $this->modules[$b - 1][$a];
                    if ($cur === $prev) {
                        $run++;
                    } else {
                        $p += $run >= 5 ? $run - 2 : 0;
                        $run = 1;
                    }
                }
                $p += $run >= 5 ? $run - 2 : 0;
            }
        }
        // Règle 2 : carrés 2x2 de même couleur
        $dark = 0;
        for ($y = 0; $y < $s; $y++) {
            for ($x = 0; $x < $s; $x++) {
                $c = $this->modules[$y][$x];
                $dark += $c ? 1 : 0;
                if ($x < $s - 1 && $y < $s - 1
                    && $c === $this->modules[$y][$x + 1]
                    && $c === $this->modules[$y + 1][$x]
                    && $c === $this->modules[$y + 1][$x + 1]) {
                    $p += 3;
                }
            }
        }
        // Règle 4 : équilibre noir/blanc proche de 50 %
        $total = $s * $s;
        $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;
        return $p + max(0, $k) * 10;
    }
}
