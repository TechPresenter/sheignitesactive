<?php
/**
 * Draws SHE IGNITES placeholder artwork for the full-width image banners
 * (main banner, mobile main banner, offer strip, slim wide banner) into uploads/banners/.
 * These are stand-ins in the right sizes; replace them with designed creatives in Admin → Banners.
 *   php database/make_banners.php
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit('CLI only'); }

$root = dirname(__DIR__);
$out = $root . '/uploads/banners';
@mkdir($out, 0775, true);
$fonts = getenv('WINDIR') ? rtrim((string) getenv('WINDIR'), '\\/') . '/Fonts/' : '/usr/share/fonts/truetype/dejavu/';
$bold = is_file($fonts . 'segoeuib.ttf') ? $fonts . 'segoeuib.ttf' : $fonts . 'DejaVuSans-Bold.ttf';
$semi = is_file($fonts . 'seguisb.ttf') ? $fonts . 'seguisb.ttf' : $bold;
$serif = is_file($fonts . 'georgiaz.ttf') ? $fonts . 'georgiaz.ttf' : $bold;
if (!is_file($bold)) {
    exit("No TrueType font found; skipped banner artwork.\n");
}

$rgb = fn(string $hex): array => [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
$col = function ($im, string $hex, int $alpha = 0) use ($rgb) {
    [$r, $g, $b] = $rgb($hex);
    return imagecolorallocatealpha($im, $r, $g, $b, $alpha);
};

/** Diagonal two-colour gradient with a few soft glow discs. */
$canvas = function (int $w, int $h, string $from, string $to) use ($rgb, $col) {
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, true);
    [$r1, $g1, $b1] = $rgb($from);
    [$r2, $g2, $b2] = $rgb($to);
    for ($x = 0; $x < $w; $x++) {
        $t = $x / max(1, $w - 1);
        $c = imagecolorallocate($im, (int) ($r1 + ($r2 - $r1) * $t), (int) ($g1 + ($g2 - $g1) * $t), (int) ($b1 + ($b2 - $b1) * $t));
        imageline($im, $x, 0, $x, $h, $c);
    }
    foreach ([[0.08, 0.2, 0.5], [0.3, 0.95, 0.35], [0.52, 0.1, 0.25]] as [$fx, $fy, $fr]) {
        for ($k = 0; $k < 14; $k++) {
            imagefilledellipse($im, (int) ($w * $fx), (int) ($h * $fy), (int) ($h * $fr * (1 - $k / 16)), (int) ($h * $fr * (1 - $k / 16)), $col($im, '#ffffff', 124));
        }
    }
    return $im;
};

/** Photo panel on the right with a slanted left edge that blends into the background. */
$photo = function ($im, string $file, int $w, int $h, float $share, string $bgAtCut) use ($col) {
    if (!is_file($file)) {
        return;
    }
    $src = imagecreatefromjpeg($file);
    $sw = imagesx($src);
    $sh = imagesy($src);
    $pw = (int) ($w * $share);
    $scale = max($pw / $sw, $h / $sh);
    $dw = (int) ($sw * $scale);
    $dh = (int) ($sh * $scale);
    $x0 = $w - $pw;
    imagecopyresampled($im, $src, $x0 - (int) (($dw - $pw) / 2), -(int) (($dh - $h) * 0.12), 0, 0, $dw, $dh, $sw, $sh);
    // slanted cut + thin highlight line
    $slant = (int) ($h * 0.22);
    imagefilledpolygon($im, [$x0 - 4, 0, $x0 + $slant, 0, $x0, $h, $x0 - 4, $h], $col($im, $bgAtCut));
    imagesetthickness($im, 5);
    imageline($im, $x0 + $slant, 0, $x0, $h, $col($im, '#ffffff', 40));
    imagesetthickness($im, 1);
};

$text = function ($im, string $font, float $size, int $x, int $y, string $hex, string $s, int $alpha = 0) use ($col): int {
    $box = imagettftext($im, $size, 0, $x, $y, $col($im, $hex, $alpha), $font, $s);
    return $box[2];
};
$width = function (string $font, float $size, string $s): int {
    $b = imagettfbbox($size, 0, $font, $s);
    return (int) abs($b[2] - $b[0]);
};
$button = function ($im, int $x, int $y, string $label, float $size, string $bg, string $fg) use ($col, $bold, $width) {
    $pad = (int) ($size * 1.3);
    $w = $width($bold, $size, $label) + $pad * 2;
    $h = (int) ($size * 2.7);
    imagefilledrectangle($im, $x, $y, $x + $w, $y + $h, $col($im, $bg));
    imagettftext($im, $size, 0, $x + $pad, (int) ($y + $h / 2 + $size / 2), $col($im, $fg), $bold, $label);
};
$save = function ($im, string $name) use ($out) {
    imagejpeg($im, "$out/$name", 88);
    echo "wrote uploads/banners/$name\n";
};

/* ---- Main banner 1966 x 835 ---- */
$im = $canvas(1966, 835, '#2a070b', '#b81e25');
$photo($im, "$root/uploads/products/halter-set-1.jpg", 1966, 835, 0.44, '#8f161c');
$text($im, $semi, 22, 150, 190, '#ffd9b0', 'N E W   S E A S O N   ·   W I N T E R   2 0 2 6');
$text($im, $bold, 104, 142, 340, '#ffffff', 'MOVE. IGNITE.');
$text($im, $serif, 118, 146, 490, '#ffcf9a', 'Become.');
$text($im, $semi, 30, 150, 560, '#ffffff', 'Squat-proof activewear   |   Sizes XS–XL   |   COD available', 18);
$button($im, 150, 618, 'SHOP NOW  ›', 26, '#ffffff', '#b81e25');
// offer seal
imagefilledellipse($im, 1790, 150, 220, 220, $col($im, '#1c1c1e'));
imageellipse($im, 1790, 150, 200, 200, $col($im, '#ffcf9a'));
$text($im, $semi, 20, 1790 - (int) ($width($semi, 20, 'UP TO') / 2), 112, '#ffffff', 'UP TO');
$text($im, $bold, 52, 1790 - (int) ($width($bold, 52, '30%') / 2), 176, '#ffcf9a', '30%');
$text($im, $semi, 20, 1790 - (int) ($width($semi, 20, 'OFF') / 2), 210, '#ffffff', 'OFF');
$save($im, 'main-banner.jpg');

/* ---- Main banner for phones 900 x 1100 ---- */
$im = $canvas(900, 1100, '#2a070b', '#b81e25');
$src = imagecreatefromjpeg("$root/uploads/products/halter-set-1.jpg");
imagecopyresampled($im, $src, 0, 400, 0, 120, 900, 700, imagesx($src), (int) (imagesx($src) * 700 / 900));
for ($y = 400; $y < 560; $y++) {   // fade the top edge of the photo into the background
    imageline($im, 0, $y, 900, $y, $col($im, '#6d1218', (int) (127 * ($y - 400) / 160)));
}
$text($im, $semi, 19, 60, 110, '#ffd9b0', 'N E W   S E A S O N   ·   W I N T E R   2 0 2 6');
$text($im, $bold, 78, 54, 220, '#ffffff', 'MOVE. IGNITE.');
$text($im, $serif, 92, 56, 335, '#ffcf9a', 'Become.');
$button($im, 60, 980, 'SHOP NOW  ›', 24, '#ffffff', '#b81e25');
$save($im, 'main-banner-mobile.jpg');

/* ---- Offer strip 1920 x 150 ---- */
$im = $canvas(1920, 150, '#b81e25', '#7a0f2e');
$cells = [
    ['EXTRA 10% OFF', 'ON YOUR FIRST ORDER', 'CODE – IGNITE10'],
    ['FREE SHIPPING', 'ON PREPAID ORDERS ABOVE ₹1,999', null],
    ['7-DAY EASY EXCHANGE', 'CASH ON DELIVERY AVAILABLE', null],
];
foreach ($cells as $i => [$big, $small, $chip]) {
    $cx = (int) (1920 / 3 * $i + 1920 / 6);
    $text($im, $bold, 34, $cx - (int) ($width($bold, 34, $big) / 2), $chip ? 54 : 68, '#ffd98a', $big);
    $text($im, $semi, 17, $cx - (int) ($width($semi, 17, $small) / 2), $chip ? 86 : 104, '#ffffff', $small);
    if ($chip) {
        $cw = $width($bold, 15, $chip) + 28;
        imagefilledrectangle($im, $cx - (int) ($cw / 2), 100, $cx + (int) ($cw / 2), 132, $col($im, '#ffd98a'));
        $text($im, $bold, 15, $cx - (int) ($cw / 2) + 14, 123, '#5b0a12', $chip);
    }
    if ($i > 0) {
        imageline($im, (int) (1920 / 3 * $i), 30, (int) (1920 / 3 * $i), 120, $col($im, '#ffffff', 70));
    }
}
$save($im, 'offer-strip.jpg');

/* ---- Slim wide banner 2000 x 415 ---- */
$im = $canvas(2000, 415, '#101a33', '#2f4463');
$photo($im, "$root/uploads/products/halter-set-3.jpg", 2000, 415, 0.36, '#263a57');
$text($im, $semi, 20, 130, 110, '#a9cbe8', 'T H E   C O - O R D   E D I T');
$text($im, $bold, 76, 124, 215, '#ffffff', 'Matching sets,');
$text($im, $serif, 76, 128, 305, '#a9cbe8', 'ready in one click.');
$button($im, 130, 330, 'SHOP CO-ORD SETS  ›', 19, '#ffffff', '#182643');
$save($im, 'wide-banner.jpg');
