<?php
declare(strict_types=1);

/**
 * Small dependency-free PDF writer: A4 pages, Helvetica regular / bold, lines, boxes and JPEG images.
 * All coordinates are points measured from the top-left corner of the page.
 */
final class Pdf
{
    public const W = 595.28;
    public const H = 841.89;

    /** Advance widths (1/1000 em) for characters 32..126. */
    private const WIDTHS = [
        'R' => [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
            1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
            333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584],
        'B' => [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
            975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
            333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584],
    ];
    private const HIGH = [0x95 => 350, 0x96 => 556, 0x97 => 1000, 0xB7 => 278, 0xA0 => 278];

    /** @var string[] */
    private array $pages = [];
    private array $images = [];
    private string $style = 'R';
    private float $size = 10.0;
    private array $ink = [0, 0, 0];
    private string $title = '';

    public function __construct(string $title = '')
    {
        $this->title = $title;
        $this->addPage();
    }

    public function addPage(): void
    {
        $this->pages[] = '';
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    private function out(string $s): void
    {
        $this->pages[count($this->pages) - 1] .= $s . "\n";
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
    }

    private static function pt(float $x, float $y): string
    {
        return self::n($x) . ' ' . self::n(self::H - $y);
    }

    private static function rgb(array $c): string
    {
        return self::n($c[0] / 255) . ' ' . self::n($c[1] / 255) . ' ' . self::n($c[2] / 255);
    }

    /** UTF-8 to the single-byte encoding the built-in fonts use; the rupee sign is drawn separately. */
    public static function enc(string $s): string
    {
        $s = str_replace(['₹', "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2026}"], ['Rs. ', "'", "'", '"', '"', '...'], $s);
        $s = (string) preg_replace('/\s+/u', ' ', $s);
        $out = function_exists('mb_convert_encoding') ? mb_convert_encoding($s, 'Windows-1252', 'UTF-8') : @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        return $out === false ? '' : (string) $out;
    }

    public function font(string $style, float $size): self
    {
        $this->style = $style === 'B' ? 'B' : 'R';
        $this->size = $size;
        return $this;
    }

    public function color(array $rgb): self
    {
        $this->ink = $rgb;
        return $this;
    }

    private function rawWidth(string $bytes, float $spacing = 0.0): float
    {
        $w = 0;
        $t = self::WIDTHS[$this->style];
        $len = strlen($bytes);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($bytes[$i]);
            $w += $c >= 32 && $c <= 126 ? $t[$c - 32] : (self::HIGH[$c] ?? 556);
        }
        return $w * $this->size / 1000 + $spacing * max(0, $len - 1);
    }

    public function width(string $s, float $spacing = 0.0): float
    {
        return $this->rawWidth(self::enc($s), $spacing);
    }

    /** Draw one line of text with its baseline at $y. $align: L, R (x is the right edge) or C (x is the centre). Returns the width. */
    public function text(float $x, float $y, string $s, string $align = 'L', float $spacing = 0.0): float
    {
        $bytes = self::enc($s);
        $w = $this->rawWidth($bytes, $spacing);
        if ($bytes === '') {
            return 0.0;
        }
        if ($align === 'R') {
            $x -= $w;
        } elseif ($align === 'C') {
            $x -= $w / 2;
        }
        $esc = strtr($bytes, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
        $this->out('BT /F' . ($this->style === 'B' ? '2' : '1') . ' ' . self::n($this->size) . ' Tf ' . self::rgb($this->ink) . ' rg ' . self::n($spacing) . ' Tc ' . self::pt($x, $y) . ' Td (' . $esc . ') Tj ET');
        return $w;
    }

    /** Break text into lines no wider than $max. */
    public function wrap(string $s, float $max): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($s)) ?: [] as $word) {
            if ($word === '') {
                continue;
            }
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($this->width($try) <= $max) {
                $line = $try;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
                $line = '';
            }
            while ($this->width($word) > $max && mb_strlen($word) > 1) {
                $cut = mb_strlen($word) - 1;
                while ($cut > 1 && $this->width(mb_substr($word, 0, $cut)) > $max) {
                    $cut--;
                }
                $lines[] = mb_substr($word, 0, $cut);
                $word = mb_substr($word, $cut);
            }
            $line = $word;
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        return $lines;
    }

    private function paint(?array $fill, ?array $stroke, float $lw): void
    {
        $this->out(($fill ? self::rgb($fill) . ' rg ' : '') . ($stroke ? self::rgb($stroke) . ' RG ' . self::n($lw) . ' w ' : '') . ($fill && $stroke ? 'B' : ($fill ? 'f' : 'S')));
    }

    public function rect(float $x, float $y, float $w, float $h, ?array $fill, ?array $stroke = null, float $lw = 0.6): void
    {
        $this->out(self::n($x) . ' ' . self::n(self::H - $y - $h) . ' ' . self::n($w) . ' ' . self::n($h) . ' re');
        $this->paint($fill, $stroke, $lw);
    }

    private function roundPath(float $x, float $y, float $w, float $h, float $r): string
    {
        $r = min($r, $w / 2, $h / 2);
        $k = $r * 0.5523;
        $p = fn(float $a, float $b) => self::pt($a, $b);
        return $p($x + $r, $y) . ' m ' . $p($x + $w - $r, $y) . ' l '
            . $p($x + $w - $r + $k, $y) . ' ' . $p($x + $w, $y + $r - $k) . ' ' . $p($x + $w, $y + $r) . ' c '
            . $p($x + $w, $y + $h - $r) . ' l '
            . $p($x + $w, $y + $h - $r + $k) . ' ' . $p($x + $w - $r + $k, $y + $h) . ' ' . $p($x + $w - $r, $y + $h) . ' c '
            . $p($x + $r, $y + $h) . ' l '
            . $p($x + $r - $k, $y + $h) . ' ' . $p($x, $y + $h - $r + $k) . ' ' . $p($x, $y + $h - $r) . ' c '
            . $p($x, $y + $r) . ' l '
            . $p($x, $y + $r - $k) . ' ' . $p($x + $r - $k, $y) . ' ' . $p($x + $r, $y) . ' c h';
    }

    public function roundRect(float $x, float $y, float $w, float $h, float $r, ?array $fill, ?array $stroke = null, float $lw = 0.6): void
    {
        $this->out($this->roundPath($x, $y, $w, $h, $r));
        $this->paint($fill, $stroke, $lw);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $c, float $lw = 0.6): void
    {
        $this->out(self::rgb($c) . ' RG ' . self::n($lw) . ' w ' . self::pt($x1, $y1) . ' m ' . self::pt($x2, $y2) . ' l S');
    }

    /** Place a JPEG. $circle clips it to a circle (for round logos). */
    public function image(string $jpeg, float $x, float $y, float $w, float $h, bool $circle = false): bool
    {
        $info = @getimagesizefromstring($jpeg);
        if (!$info || ($info[2] ?? 0) !== IMAGETYPE_JPEG) {
            return false;
        }
        $key = 'Im' . (count($this->images) + 1);
        $this->images[$key] = ['data' => $jpeg, 'w' => (int) $info[0], 'h' => (int) $info[1], 'cs' => ($info['channels'] ?? 3) === 1 ? 'DeviceGray' : (($info['channels'] ?? 3) === 4 ? 'DeviceCMYK' : 'DeviceRGB')];
        $clip = $circle ? $this->roundPath($x, $y, $w, $h, min($w, $h) / 2) . ' W n ' : '';
        $this->out('q ' . $clip . self::n($w) . ' 0 0 ' . self::n($h) . ' ' . self::n($x) . ' ' . self::n(self::H - $y - $h) . ' cm /' . $key . ' Do Q');
        return true;
    }

    /** Width of the drawn rupee sign at the current font size. */
    public function rupeeWidth(): float
    {
        return $this->size * 0.56;
    }

    /** Draw the rupee sign (the built-in fonts do not have it) with its baseline at $y. */
    public function rupee(float $x, float $y): float
    {
        $s = $this->size;
        $h = $s * 0.716;
        $w = $s * 0.46;
        $lw = $s * ($this->style === 'B' ? 0.105 : 0.075);
        $p = fn(float $a, float $b) => self::pt($x + $a * $w, $y - $b * $h);
        $top = 1 - ($lw / $h) / 2;
        $this->out('q ' . self::rgb($this->ink) . ' RG ' . self::n($lw) . ' w 0 J 1 j '
            . $p(0, $top) . ' m ' . $p(1, $top) . ' l S '
            . $p(0, 0.70) . ' m ' . $p(1, 0.70) . ' l S '
            . $p(0.22, $top) . ' m ' . $p(0.92, $top) . ' ' . $p(0.92, 0.42) . ' ' . $p(0.22, 0.42) . ' c ' . $p(0, 0.42) . ' l S '
            . $p(0.10, 0.42) . ' m ' . $p(0.74, 0) . ' l S Q');
        return $this->rupeeWidth();
    }

    /** Draw an amount such as "1,299" or "-500" with the rupee sign in front. */
    public function money(float $x, float $y, string $amount, string $align = 'R'): float
    {
        $neg = str_starts_with($amount, '-');
        $num = ltrim($amount, '-');
        $minus = $neg ? $this->width('-') + $this->size * 0.06 : 0.0;
        $total = $minus + $this->rupeeWidth() + $this->width($num);
        $start = $align === 'R' ? $x - $total : ($align === 'C' ? $x - $total / 2 : $x);
        if ($neg) {
            $this->text($start, $y, '-');
        }
        $this->rupee($start + $minus, $y);
        $this->text($start + $minus + $this->rupeeWidth(), $y, $num);
        return $total;
    }

    public function output(): string
    {
        $objs = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $n = 4;
        $xobj = '';
        foreach ($this->images as $key => $im) {
            $n++;
            $objs[$n] = '<< /Type /XObject /Subtype /Image /Width ' . $im['w'] . ' /Height ' . $im['h'] . ' /ColorSpace /' . $im['cs'] . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($im['data']) . " >>\nstream\n" . $im['data'] . "\nendstream";
            $xobj .= '/' . $key . ' ' . $n . ' 0 R ';
        }
        $kids = [];
        foreach ($this->pages as $content) {
            $z = function_exists('gzcompress') ? gzcompress($content, 6) : false;
            $n++;
            $objs[$n] = $z !== false
                ? '<< /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n" . $z . "\nendstream"
                : '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
            $contentId = $n;
            $n++;
            $objs[$n] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::W . ' ' . self::H . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>' . ($xobj !== '' ? ' /XObject << ' . $xobj . '>>' : '') . ' >> /Contents ' . $contentId . ' 0 R >>';
            $kids[] = $n . ' 0 R';
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $n++;
        $infoId = $n;
        $objs[$n] = '<< /Title (' . strtr(self::enc($this->title), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ') /Producer (SHE IGNITES store) /CreationDate (D:' . date('YmdHis') . ') >>';
        ksort($objs);
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[$i] = strlen($out);
            $out .= $i . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . ($n + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $n; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        return $out . "trailer\n<< /Size " . ($n + 1) . ' /Root 1 0 R /Info ' . $infoId . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
