<?php

namespace App\Support;

/**
 * A small, dependency-free QR code encoder for the printed thank-you card
 * (owner, 2026-11-29).
 *
 * Byte mode, error correction level M, versions 1–10 (up to 213 bytes) —
 * enough for any link this shop prints, and the card keeps its links short on
 * purpose so the code stays coarse enough to scan at 15 mm. Follows ISO/IEC
 * 18004 the way Project Nayuki's reference encoder lays it out; the test pins
 * the output against an independent encoder module for module.
 */
class QrCode
{
    /** Per version (1–10), level M: [ec codewords per block, [[blocks, data codewords], …]]. */
    protected const BLOCKS_M = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];

    protected const ALIGN = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
    ];

    /** Level M's two format bits. */
    protected const ECL_BITS = 0;

    protected int $version;

    protected int $size;

    /** @var array<int, array<int, bool>> [y][x] */
    protected array $modules = [];

    /** @var array<int, array<int, bool>> */
    protected array $isFunction = [];

    protected function __construct(string $data, ?int $forceMask = null, ?int $forceVersion = null)
    {
        $len = strlen($data);
        $this->version = $forceVersion ?? $this->pickVersion($len);
        $this->size = $this->version * 4 + 17;

        $codewords = $this->addEcAndInterleave($this->dataCodewords($data));

        $row = array_fill(0, $this->size, false);
        $this->modules = array_fill(0, $this->size, $row);
        $this->isFunction = array_fill(0, $this->size, $row);

        $this->drawFunctionPatterns();
        $this->drawCodewords($codewords);

        $mask = $forceMask;
        if ($mask === null) {
            $best = PHP_INT_MAX;
            for ($m = 0; $m < 8; $m++) {
                $this->applyMask($m);
                $this->drawFormatBits($m);
                $penalty = $this->penalty();
                if ($penalty < $best) {
                    $best = $penalty;
                    $mask = $m;
                }
                $this->applyMask($m); // XOR undoes it
            }
        }

        $this->applyMask($mask);
        $this->drawFormatBits($mask);
    }

    /** The module grid, [row][col], true = dark. No quiet zone. */
    public static function matrix(string $data, ?int $mask = null, ?int $version = null): array
    {
        return (new static($data, $mask, $version))->modules;
    }

    /**
     * An SVG of the code, scaled to fill its box. $quiet is the light border
     * in modules — the card's own white margin does part of that job.
     */
    public static function svg(string $data, int $quiet = 2, string $dark = '#161618'): string
    {
        $qr = new static($data);
        $n = $qr->size + 2 * $quiet;
        $path = '';
        // One rectangle per horizontal run of dark modules, not per module.
        foreach ($qr->modules as $y => $row) {
            for ($x = 0; $x < $qr->size; $x++) {
                if (! $row[$x]) {
                    continue;
                }
                $start = $x;
                while ($x + 1 < $qr->size && $row[$x + 1]) {
                    $x++;
                }
                $run = $x - $start + 1;
                $path .= 'M'.($start + $quiet).' '.($y + $quiet).'h'.$run.'v1h-'.$run.'z';
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$n.' '.$n.'" shape-rendering="crispEdges">'
            .'<rect width="'.$n.'" height="'.$n.'" fill="#fff"/>'
            .'<path fill="'.e($dark).'" d="'.$path.'"/></svg>';
    }

    protected function pickVersion(int $len): int
    {
        foreach (self::BLOCKS_M as $v => [, $groups]) {
            $capacityBits = $this->dataCapacity($v) * 8;
            $needed = 4 + ($v < 10 ? 8 : 16) + $len * 8;
            if ($needed <= $capacityBits) {
                return $v;
            }
        }

        throw new \InvalidArgumentException('Text too long for a printed QR code ('.$len.' bytes).');
    }

    protected function dataCapacity(int $v): int
    {
        return array_sum(array_map(fn ($g) => $g[0] * $g[1], self::BLOCKS_M[$v][1]));
    }

    /** @return int[] */
    protected function dataCodewords(string $data): array
    {
        $bits = [];
        $push = function (int $value, int $count) use (&$bits) {
            for ($i = $count - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };

        $push(0b0100, 4);
        $push(strlen($data), $this->version < 10 ? 8 : 16);
        foreach (str_split($data) as $ch) {
            $push(ord($ch), 8);
        }

        $capacity = $this->dataCapacity($this->version) * 8;
        $push(0, min(4, $capacity - count($bits)));
        $push(0, (8 - count($bits) % 8) % 8);

        $bytes = [];
        foreach (array_chunk($bits, 8) as $chunk) {
            $bytes[] = bindec(implode('', $chunk));
        }
        for ($pad = 0xEC; count($bytes) < $capacity / 8; $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad;
        }

        return $bytes;
    }

    /** @param int[] $data @return int[] */
    protected function addEcAndInterleave(array $data): array
    {
        [$ecLen, $groups] = self::BLOCKS_M[$this->version];
        $divisor = $this->rsDivisor($ecLen);

        $blocks = [];
        $offset = 0;
        foreach ($groups as [$count, $dataLen]) {
            for ($b = 0; $b < $count; $b++) {
                $chunk = array_slice($data, $offset, $dataLen);
                $offset += $dataLen;
                $blocks[] = [$chunk, $this->rsRemainder($chunk, $divisor)];
            }
        }

        $out = [];
        $maxData = max(array_map(fn ($b) => count($b[0]), $blocks));
        for ($i = 0; $i < $maxData; $i++) {
            foreach ($blocks as [$d]) {
                if ($i < count($d)) {
                    $out[] = $d[$i];
                }
            }
        }
        for ($i = 0; $i < $ecLen; $i++) {
            foreach ($blocks as [, $ec]) {
                $out[] = $ec[$i];
            }
        }

        return $out;
    }

    /** @return int[] */
    protected function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = $this->gfMul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = $this->gfMul($root, 0x02);
        }

        return $result;
    }

    /** @param int[] $data @param int[] $divisor @return int[] */
    protected function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= $this->gfMul($coef, $factor);
            }
        }

        return $result;
    }

    protected function gfMul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }

    protected function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    protected function drawFunctionPatterns(): void
    {
        $n = $this->size;
        for ($i = 0; $i < $n; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }

        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $dist = max(abs($dx), abs($dy));
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) {
                        $this->set($x, $y, $dist !== 2 && $dist !== 4);
                    }
                }
            }
        }

        $pos = self::ALIGN[$this->version];
        $last = count($pos) - 1;
        foreach ($pos as $i => $ax) {
            foreach ($pos as $j => $ay) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }

        $this->drawFormatBits(0); // reserves the area; redrawn with the real mask
        $this->drawVersion();
    }

    protected function drawFormatBits(int $mask): void
    {
        $data = self::ECL_BITS << 3 | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = ($data << 10 | $rem) ^ 0x5412;
        $bit = fn (int $i) => (($bits >> $i) & 1) === 1;
        $n = $this->size;

        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }

        for ($i = 0; $i < 8; $i++) {
            $this->set($n - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $n - 15 + $i, $bit($i));
        }
        $this->set(8, $n - 8, true);
    }

    protected function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }
        $rem = $this->version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
        }
        $bits = $this->version << 12 | $rem;

        for ($i = 0; $i < 18; $i++) {
            $on = (($bits >> $i) & 1) === 1;
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->set($a, $b, $on);
            $this->set($b, $a, $on);
        }
    }

    /** @param int[] $codewords */
    protected function drawCodewords(array $codewords): void
    {
        $n = $this->size;
        $total = count($codewords) * 8;
        $i = 0;
        for ($right = $n - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $n; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $n - 1 - $vert : $vert;
                    if (! $this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    protected function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => $x * $y % 2 + $x * $y % 3 === 0,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2 === 0,
                    default => (($x + $y) % 2 + $x * $y % 3) % 2 === 0,
                };
                if ($invert && ! $this->isFunction[$y][$x]) {
                    $this->modules[$y][$x] = ! $this->modules[$y][$x];
                }
            }
        }
    }

    protected function penalty(): int
    {
        $n = $this->size;
        $result = 0;

        foreach ([false, true] as $columns) {
            for ($a = 0; $a < $n; $a++) {
                $runColor = false;
                $run = 0;
                $history = array_fill(0, 7, 0);
                for ($b = 0; $b < $n; $b++) {
                    $cell = $columns ? $this->modules[$b][$a] : $this->modules[$a][$b];
                    if ($cell === $runColor) {
                        $run++;
                        if ($run === 5) {
                            $result += 3;
                        } elseif ($run > 5) {
                            $result++;
                        }
                    } else {
                        $this->addHistory($run, $history);
                        if (! $runColor) {
                            $result += $this->countPatterns($history) * 40;
                        }
                        $runColor = $cell;
                        $run = 1;
                    }
                }
                if ($runColor) {
                    $this->addHistory($run, $history);
                    $run = 0;
                }
                $run += $n;
                $this->addHistory($run, $history);
                $result += $this->countPatterns($history) * 40;
            }
        }

        $dark = 0;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                $c = $this->modules[$y][$x];
                $dark += $c ? 1 : 0;
                if ($x < $n - 1 && $y < $n - 1
                    && $c === $this->modules[$y][$x + 1]
                    && $c === $this->modules[$y + 1][$x]
                    && $c === $this->modules[$y + 1][$x + 1]) {
                    $result += 3;
                }
            }
        }

        $total = $n * $n;
        $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;

        return $result + $k * 10;
    }

    /** @param int[] $history */
    protected function addHistory(int $run, array &$history): void
    {
        if ($history[0] === 0) {
            $run += $this->size;
        }
        array_pop($history);
        array_unshift($history, $run);
    }

    /** @param int[] $h */
    protected function countPatterns(array $h): int
    {
        $n = $h[1];
        $core = $n > 0 && $h[2] === $n && $h[3] === $n * 3 && $h[4] === $n && $h[5] === $n;

        return ($core && $h[0] >= $n * 4 && $h[6] >= $n ? 1 : 0)
            + ($core && $h[6] >= $n * 4 && $h[0] >= $n ? 1 : 0);
    }
}
