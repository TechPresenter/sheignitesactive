<?php
declare(strict_types=1);

/**
 * Small QR code maker (byte mode, error level M, versions 1–9) so sign-in keys never leave the server to be drawn.
 * QrCode::matrix($text) gives rows of booleans; QrCode::svg($text) gives a ready picture.
 */
final class QrCode
{
    /** version => [total codewords, error codewords per block, number of blocks] at level M */
    private const SPEC = [1 => [26, 10, 1], 2 => [44, 16, 1], 3 => [70, 26, 1], 4 => [100, 18, 2], 5 => [134, 24, 2], 6 => [172, 16, 4], 7 => [196, 18, 4], 8 => [242, 22, 4], 9 => [292, 22, 5]];
    private const ALIGN = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46]];

    private int $size;
    /** @var bool[][] */
    private array $m = [];
    /** @var bool[][] */
    private array $fn = [];

    public static function matrix(string $text): array
    {
        return (new self())->build($text);
    }

    public static function svg(string $text, int $px = 220, string $dark = '#111111', string $light = '#ffffff'): string
    {
        $m = self::matrix($text);
        $n = count($m);
        $q = 4; // quiet zone
        $d = '';
        foreach ($m as $y => $row) {
            $x = 0;
            while ($x < $n) {
                if (!$row[$x]) {
                    $x++;
                    continue;
                }
                $run = 1;
                while ($x + $run < $n && $row[$x + $run]) {
                    $run++;
                }
                $d .= 'M' . ($x + $q) . ' ' . ($y + $q) . 'h' . $run . 'v1h-' . $run . 'z';
                $x += $run;
            }
        }
        $t = $n + $q * 2;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $t . ' ' . $t . '" width="' . $px . '" height="' . $px . '" shape-rendering="crispEdges" role="img" aria-label="QR code"><rect width="' . $t . '" height="' . $t . '" fill="' . $light . '"/><path d="' . $d . '" fill="' . $dark . '"/></svg>';
    }

    private function build(string $text): array
    {
        $len = strlen($text);
        $version = 0;
        foreach (self::SPEC as $v => [$total, $ec, $blocks]) {
            if ($len + 2 <= $total - $ec * $blocks) {   // 4-bit mode + 8-bit length + data, rounded up
                $version = $v;
                break;
            }
        }
        if ($version === 0) {
            throw new InvalidArgumentException('Text is too long for a QR code here.');
        }
        [$total, $ecLen, $numBlocks] = self::SPEC[$version];
        $dataLen = $total - $ecLen * $numBlocks;

        // data bits: mode, length, bytes, terminator, pad bytes
        $bits = '0100' . str_pad(decbin($len), 8, '0', STR_PAD_LEFT);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($text[$i])), 8, '0', STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $dataLen * 8 - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $data = array_map('bindec', str_split($bits, 8));
        for ($pad = 0xEC; count($data) < $dataLen; $pad ^= 0xEC ^ 0x11) {
            $data[] = $pad;
        }

        // split into blocks, add error correction, interleave
        $numShort = $numBlocks - $total % $numBlocks;
        $shortLen = intdiv($total, $numBlocks);
        $divisor = self::rsDivisor($ecLen);
        $blocks = [];
        $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $take = $shortLen - $ecLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $take);
            $k += $take;
            $ecc = self::rsRemainder($dat, $divisor);
            if ($i < $numShort) {
                $dat[] = 0;
            }
            $blocks[] = array_merge($dat, $ecc);
        }
        $all = [];
        for ($i = 0, $blockLen = count($blocks[0]); $i < $blockLen; $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== $shortLen - $ecLen || $j >= $numShort) {
                    $all[] = $block[$i];
                }
            }
        }

        $this->size = $version * 4 + 17;
        $this->m = $this->fn = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->drawFunctionPatterns($version);
        $this->drawCodewords($all);

        // choose the mask that scores best
        $best = 0;
        $bestScore = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $this->applyMask($mask);
            $this->drawFormat($mask);
            $score = $this->penalty();
            if ($score < $bestScore) {
                $bestScore = $score;
                $best = $mask;
            }
            $this->applyMask($mask); // undo
        }
        $this->applyMask($best);
        $this->drawFormat($best);
        return $this->m;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->m[$y][$x] = $dark;
        $this->fn[$y][$x] = true;
    }

    private function drawFunctionPatterns(int $version): void
    {
        $n = $this->size;
        for ($i = 0; $i < $n; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$n - 4, 3], [3, $n - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $n && $y >= 0 && $y < $n) {
                        $dist = max(abs($dx), abs($dy));
                        $this->set($x, $y, $dist !== 2 && $dist !== 4);
                    }
                }
            }
        }
        $pos = self::ALIGN[$version];
        $count = count($pos);
        for ($i = 0; $i < $count; $i++) {
            for ($j = 0; $j < $count; $j++) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $count - 1) || ($i === $count - 1 && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($pos[$i] + $dx, $pos[$j] + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormat(0);
        if ($version >= 7) {
            $rem = $version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = $version << 12 | $rem;
            for ($i = 0; $i < 18; $i++) {
                $bit = (($bits >> $i) & 1) === 1;
                $a = $n - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $bit);
                $this->set($b, $a, $bit);
            }
        }
    }

    private function drawFormat(int $mask): void
    {
        $n = $this->size;
        $data = $mask;                       // level M = 00
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = ($data << 10 | $rem) ^ 0x5412;
        $bit = fn(int $i): bool => (($bits >> $i) & 1) === 1;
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

    private function drawCodewords(array $data): void
    {
        $n = $this->size;
        $total = count($data) * 8;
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
                    if (!$this->fn[$y][$x] && $i < $total) {
                        $this->m[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        $n = $this->size;
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($this->fn[$y][$x]) {
                    continue;
                }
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
                if ($invert) {
                    $this->m[$y][$x] = !$this->m[$y][$x];
                }
            }
        }
    }

    /** Lower is better: long runs, 2×2 blocks and an uneven dark/light balance all make a code harder to read. */
    private function penalty(): int
    {
        $n = $this->size;
        $score = 0;
        $dark = 0;
        for ($a = 0; $a < $n; $a++) {
            foreach ([true, false] as $rowWise) {
                $run = 0;
                $prev = null;
                for ($b = 0; $b < $n; $b++) {
                    $c = $rowWise ? $this->m[$a][$b] : $this->m[$b][$a];
                    if ($c === $prev) {
                        $run++;
                        if ($run === 5) {
                            $score += 3;
                        } elseif ($run > 5) {
                            $score++;
                        }
                    } else {
                        $run = 1;
                        $prev = $c;
                    }
                }
            }
            for ($b = 0; $b < $n; $b++) {
                if ($this->m[$a][$b]) {
                    $dark++;
                }
                if ($a < $n - 1 && $b < $n - 1 && $this->m[$a][$b] === $this->m[$a][$b + 1] && $this->m[$a][$b] === $this->m[$a + 1][$b] && $this->m[$a][$b] === $this->m[$a + 1][$b + 1]) {
                    $score += 3;
                }
            }
        }
        return $score + intdiv((int) abs($dark * 20 - $n * $n * 10), $n * $n) * 10;
    }

    private static function mul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::mul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::mul($root, 0x02);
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
                $result[$i] ^= self::mul($coef, $factor);
            }
        }
        return $result;
    }

    /** For tests: error-correction bytes for a data block. */
    public static function ecc(array $data, int $len): array
    {
        return self::rsRemainder($data, self::rsDivisor($len));
    }
}
