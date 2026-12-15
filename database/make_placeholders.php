<?php
/** Generates soft branded SVG placeholder product images (uploads/products/ph-01.svg ...). */
declare(strict_types=1);
$out = dirname(__DIR__) . '/uploads/products';
@mkdir($out, 0775, true);
$themes = [
    ['#2f4463', '#a9cbe8', 'Dress'],    ['#efe6d8', '#e8c4c4', 'Tennis'],   ['#9fb3a0', '#efe6d8', 'Bubble'],
    ['#b8a7d9', '#efe6d8', 'Skort'],    ['#a9cbe8', '#e8c4c4', 'Pleated'],  ['#2f4463', '#5c4150', 'Jumpsuit'],
    ['#1f1f1f', '#6b4f45', 'Unitard'],  ['#a9cbe8', '#c98b8b', 'Zip'],      ['#c98b8b', '#6f7a56', 'Romper'],
    ['#5c4150', '#9fb3a0', 'Tee'],      ['#5c4150', '#2f4463', 'Tank'],     ['#5c4150', '#1f1f1f', 'Jacket'],
    ['#5c4150', '#c98b8b', 'Bra'],      ['#5c4150', '#6b4f45', 'Shorts'],   ['#5c4150', '#7a2e3f', 'Leggings'],
    ['#5c4150', '#6f7a56', 'Capri'],    ['#5c4150', '#efe6d8', 'Wide-leg'], ['#2f4463', '#e8c4c4', 'Studio'],
];
foreach ($themes as $i => [$a, $b, $label]) {
    $n = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
    $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 1000" width="800" height="1000">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="$a"/><stop offset="1" stop-color="$b"/></linearGradient>
    <radialGradient id="r" cx="50%" cy="40%" r="60%"><stop offset="0" stop-color="#ffffff" stop-opacity=".35"/><stop offset="1" stop-color="#ffffff" stop-opacity="0"/></radialGradient>
  </defs>
  <rect width="800" height="1000" fill="url(#g)"/>
  <rect width="800" height="1000" fill="url(#r)"/>
  <g fill="none" stroke="#ffffff" stroke-opacity=".55" stroke-width="3">
    <path d="M400 230c-70 0-120 50-120 120 0 60 40 90 40 150l-60 240h280l-60-240c0-60 40-90 40-150 0-70-50-120-120-120z"/>
    <path d="M330 300c20 30 120 30 140 0"/>
    <path d="M300 740c40-20 160-20 200 0"/>
  </g>
  <text x="400" y="880" text-anchor="middle" font-family="Georgia, 'Times New Roman', serif" font-size="30" letter-spacing="10" fill="#ffffff" fill-opacity=".9">SHE IGNITES</text>
  <text x="400" y="920" text-anchor="middle" font-family="Helvetica, Arial, sans-serif" font-size="16" letter-spacing="6" fill="#ffffff" fill-opacity=".75">$label · STUDIO IMAGE COMING SOON</text>
</svg>
SVG;
    file_put_contents("$out/ph-$n.svg", $svg);
}
echo "Wrote " . count($themes) . " placeholders.\n";
