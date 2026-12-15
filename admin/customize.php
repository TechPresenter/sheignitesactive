<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('storefront');

$tab = in_array(get('tab'), ['sections', 'content', 'theme', 'brand'], true) ? get('tab') : 'sections';
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';

if (is_post()) {
    $action = (string) post('action');

    if ($action === 'sections') {
        $out = [];
        foreach ((array) ($_POST['keys'] ?? []) as $key) {
            if (isset(Storefront::SECTIONS[$key]) && !isset($out[$key])) {
                $out[$key] = ['key' => $key, 'enabled' => isset($_POST['enabled'][$key])];
            }
        }
        Settings::set('home_sections', json_encode(array_values($out)));
        audit('home_sections_updated', 'settings');
        flash('Home page layout saved.');
        redirect('customize.php?tab=sections');
    }
    if ($action === 'sections_reset') {
        Settings::set('home_sections', '');
        audit('home_sections_reset', 'settings');
        flash('Home page layout reset to the default order.');
        redirect('customize.php?tab=sections');
    }
    if ($action === 'content') {
        $clean = fn($v, int $max = 400): string => mb_substr(trim((string) $v), 0, $max);
        $pairs = function (string $a, string $b, int $limit) use ($clean): array {
            $rows = [];
            $as = (array) ($_POST[$a] ?? []);
            $bs = (array) ($_POST[$b] ?? []);
            foreach ($as as $i => $va) {
                $va = $clean($va, 120);
                $vb = $clean($bs[$i] ?? '', 400);
                if ($va !== '' || $vb !== '') {
                    $rows[] = [$va, $vb];
                }
            }
            return array_slice($rows, 0, $limit);
        };
        $content = [
            'ticker' => array_slice(array_values(array_filter(array_map(fn($l) => $clean($l, 120), explode("\n", (string) ($_POST['ticker'] ?? ''))), fn($l) => $l !== '')), 0, 12),
            'brand' => [
                'eyebrow' => $clean(post('brand_eyebrow'), 120), 'title' => $clean(post('brand_title'), 160), 'text' => $clean(post('brand_text'), 600),
                'stats' => array_map(fn($r) => ['value' => $r[0], 'label' => $r[1]], $pairs('stat_value', 'stat_label', 4)),
            ],
            'fabric' => [
                'title' => $clean(post('fabric_title'), 160), 'text' => $clean(post('fabric_text'), 600),
                'items' => array_map(fn($r) => ['name' => $r[0], 'desc' => $r[1]], $pairs('fabric_name', 'fabric_desc', 8)),
            ],
            'trending_searches' => array_slice(array_values(array_filter(array_map(fn($l) => $clean($l, 60), explode("\n", (string) ($_POST['trending_searches'] ?? ''))), fn($l) => $l !== '')), 0, 10),
            'activities' => array_map(fn($r) => ['title' => $r[0], 'text' => $r[1]], $pairs('activity_title', 'activity_text', 4)),
            'highlights' => array_map(fn($r) => ['title' => $r[0], 'text' => $r[1]], $pairs('highlight_title', 'highlight_text', 4)),
            'journey' => array_map(fn($r) => ['label' => 'Step ' . str_pad((string) ($r[2] + 1), 2, '0', STR_PAD_LEFT), 'title' => $r[0], 'text' => $r[1]], array_map(fn($r, $i) => [$r[0], $r[1], $i], $j = $pairs('journey_title', 'journey_text', 6), array_keys($j))),
            'why' => array_map(fn($r) => ['title' => $r[0], 'text' => $r[1]], $pairs('why_title', 'why_text', 6)),
            'reach' => [
                'title' => $clean(post('reach_title'), 160), 'text' => $clean(post('reach_text'), 400),
                'stats' => array_map(fn($r) => ['value' => $r[0], 'label' => $r[1]], $pairs('reach_value', 'reach_label', 4)),
            ],
            'process' => array_map(fn($r) => ['title' => $r[0], 'desc' => $r[1]], $pairs('process_title', 'process_desc', 7)),
            'about' => ['title' => $clean(post('about_title'), 160), 'text' => $clean(post('about_body'), 1500)],
        ];
        Settings::set('home_content', json_encode($content, JSON_UNESCAPED_UNICODE));
        audit('home_content_updated', 'settings');
        flash('Home page content saved.');
        redirect('customize.php?tab=content');
    }
    if ($action === 'content_reset') {
        Settings::set('home_content', '');
        audit('home_content_reset', 'settings');
        flash('Home page content reset to the built-in copy.');
        redirect('customize.php?tab=content');
    }
    if ($action === 'theme') {
        foreach (['theme_accent' => '#ca2329', 'theme_accent_dark' => '#a81f21'] as $k => $default) {
            $v = (string) post($k);
            Settings::set($k, preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $default);
        }
        Settings::set('announcement_text', mb_substr((string) post('announcement_text'), 0, 240));
        Settings::set('announcement_text_hi', mb_substr((string) post('announcement_text_hi'), 0, 240));
        audit('theme_updated', 'settings');
        flash('Theme saved.');
        redirect('customize.php?tab=theme');
    }
    if ($action === 'theme_reset') {
        Settings::set('theme_accent', '#ca2329');
        Settings::set('theme_accent_dark', '#a81f21');
        flash('Brand colours restored.');
        redirect('customize.php?tab=theme');
    }
    if ($action === 'brand') {
        foreach (['instagram_url', 'facebook_url', 'youtube_url', 'x_url', 'pinterest_url', 'linkedin_url', 'threads_url', 'telegram_url', 'snapchat_url'] as $k) {
            $v = (string) post($k);
            if ($v !== '' && !filter_var($v, FILTER_VALIDATE_URL)) {
                flash('Enter full links starting with https:// for the social profiles.', 'error');
                redirect('customize.php?tab=brand');
            }
        }
        save_settings(['store_tagline', 'about_text', 'instagram_url', 'facebook_url', 'youtube_url', 'x_url', 'pinterest_url', 'linkedin_url', 'threads_url', 'telegram_url', 'snapchat_url']);
        if (!empty($_FILES['logo']['name'])) {
            $f = $_FILES['logo'];
            $info = ($f['error'] ?? 1) === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
            if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $f['size'] > Security::uploadMaxBytes() || $info[0] > 10000 || $info[1] > 10000) {
                flash(($f['error'] ?? 0) !== UPLOAD_ERR_OK ? Security::uploadError((int) $f['error']) : 'The logo must be a JPG, PNG or WEBP image up to ' . Security::sizeText(Security::uploadMaxBytes()) . '.', 'error');
                redirect('customize.php?tab=brand');
            }
            $img = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
            if (!$img) {
                flash('That image could not be read. Try exporting it again as JPG or PNG.', 'error');
                redirect('customize.php?tab=brand');
            }
            $dir = rtrim((string) cfg('uploads.dir'), '/\\') . '/brand';
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            if (is_file($dir . '/logo.jpg')) {
                @copy($dir . '/logo.jpg', $dir . '/logo-previous.jpg');
            }
            // Flatten transparency onto the brand cream so PNG logos stay clean as JPG
            $w = imagesx($img);
            $h = imagesy($img);
            $canvas = imagecreatetruecolor($w, $h);
            imagefill($canvas, 0, 0, imagecolorallocate($canvas, 251, 247, 242));
            imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);
            imagejpeg($canvas, $dir . '/logo.jpg', 92);
            // Small emblem used in the header, loaders and admin sidebar: the centre square of the logo
            $side = min($w, $h);
            $mark = imagecreatetruecolor(600, 600);
            imagecopyresampled($mark, $canvas, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), 600, 600, $side, $side);
            imagejpeg($mark, $dir . '/logo-mark.jpg', 92);
            audit('logo_replaced', 'settings');
        }
        audit('brand_updated', 'settings');
        flash('Brand details saved.');
        redirect('customize.php?tab=brand');
    }
    redirect('customize.php');
}

layout_start('Customize', 'customize.php', [
    'subtitle' => 'Arrange the home page, edit its copy and set the brand colours. Changes show on the storefront straight away.',
    'actions' => '<a class="btn" href="' . e($base) . '" target="_blank">' . icon('external', 16) . ' Preview storefront</a>',
]);
echo tabs(['sections' => 'Home sections', 'content' => 'Content', 'theme' => 'Theme', 'brand' => 'Brand & social'], $tab);

if ($tab === 'sections'):
    $sections = Storefront::sections();
    $hints = [
        'hero' => 'Slides from Banners → Hero slider', 'ticker' => 'Chips from Content → Brand strip lines', 'new_arrivals' => 'Products marked "New arrival"',
        'brand_band' => 'Copy from Content → Brand story', 'categories' => 'Categories set to show on home', 'sale' => 'Banner from Banners → Sale banner',
        'coupons' => 'Coupons marked "Show on site"', 'collections' => 'Banners → Collection banners', 'series' => 'One grid per product series',
        'best_sellers' => 'Products marked "Best seller"', 'fabric' => 'Copy from Content → Fabric', 'process' => 'Copy from Content → How it works',
        'testimonials' => 'Approved 4 and 5 star reviews', 'about' => 'Copy from Content → About', 'newsletter' => 'Email sign-up form',
        'offers' => 'Built from coupons, shipping and COD settings', 'category_deals' => 'Lowest price and best discount per category', 'trending' => 'Featured products', 'activities' => 'Copy from Content → Shop by activity',
        'more' => 'Products not shown higher on the page', 'shop_all' => 'Latest products with a Shop all button',
        'journey' => 'Copy from Content → Development steps', 'why' => 'Copy from Content → Six reasons', 'reach' => 'Copy from Content → Delivering across India',
    ];
?>
<div class="grid g-2-1">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="sections">
    <div class="card-head"><div><h3>Home page sections</h3><p>Use the arrows to reorder. Switch a section off to hide it without losing its content.</p></div></div>
    <ul class="list sortable" style="margin:0">
      <?php foreach ($sections as $s): ?>
        <li>
          <span class="grip"><button type="button" data-move="up" aria-label="Move up"><?= icon('up', 12) ?></button><button type="button" data-move="down" aria-label="Move down"><?= icon('down', 12) ?></button></span>
          <input type="hidden" name="keys[]" value="<?= e($s['key']) ?>">
          <span style="flex:1"><b><?= e($s['label']) ?></b><br><small class="muted"><?= e($hints[$s['key']] ?? '') ?></small></span>
          <label class="switch" title="Show this section"><input type="checkbox" name="enabled[<?= e($s['key']) ?>]" value="1"<?= $s['enabled'] ? ' checked' : '' ?> aria-label="Show <?= e($s['label']) ?>"><i></i></label>
        </li>
      <?php endforeach; ?>
    </ul>
    <div class="form-actions"><button class="btn btn-primary">Save layout</button></div>
  </form>
  <div class="stack">
    <div class="card">
      <div class="card-head"><h3>Where the content comes from</h3></div>
      <ul class="list">
        <li><span>Hero, sale and collection banners</span><a class="btn btn-sm" href="banners.php">Banners</a></li>
        <li><span>Ticker, brand story, fabric, steps, about</span><a class="btn btn-sm" href="customize.php?tab=content">Content</a></li>
        <li><span>Product grids and carousels</span><a class="btn btn-sm" href="products.php">Products</a></li>
        <li><span>Coupon tickets</span><a class="btn btn-sm" href="coupons.php">Coupons</a></li>
        <li><span>Customer reviews</span><a class="btn btn-sm" href="reviews.php">Reviews</a></li>
      </ul>
    </div>
    <form method="post" class="card" data-confirm="Reset the home page to the default order with every section visible?">
      <?= csrf_field() ?><input type="hidden" name="action" value="sections_reset">
      <div class="split"><div><h3>Default layout</h3><p class="muted" style="margin:4px 0 0">Restore the original order and show all sections.</p></div><button class="btn btn-sm">Reset</button></div>
    </form>
  </div>
</div>

<?php elseif ($tab === 'content'):
    $c = Storefront::content();
    $stats = array_pad(array_values((array) ($c['brand']['stats'] ?? [])), 4, ['value' => '', 'label' => '']);
?>
<style>.repeat-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr) 36px; gap: 10px; margin-bottom: 8px; align-items: start; } .repeat-row textarea { min-height: 40px; height: 40px; }</style>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="content">
  <div class="grid g2">
    <div class="card">
      <div class="card-head"><div><h3>Ticker strip</h3><p>Short lines that scroll under the hero.</p></div></div>
      <?= textarea_field('ticker', 'Lines', implode("\n", (array) $c['ticker']), ['rows' => 7, 'help' => 'One line each, up to 12. Keep them under 50 characters.']) ?>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>About the brand</h3><p>The closing block on the home page.</p></div></div>
      <?= field('about_title', 'Heading', $c['about']['title'] ?? '') ?>
      <div class="mt"><?= textarea_field('about_body', 'Text', $c['about']['text'] ?? '', ['rows' => 5]) ?></div>
    </div>
  </div>

  <div class="card mt">
    <div class="card-head"><div><h3>Brand story band</h3><p>The dark band with four headline numbers.</p></div></div>
    <div class="form-grid">
      <?= field('brand_eyebrow', 'Eyebrow', $c['brand']['eyebrow'] ?? '') ?>
      <?= field('brand_title', 'Heading', $c['brand']['title'] ?? '') ?>
      <?= textarea_field('brand_text', 'Text', $c['brand']['text'] ?? '', ['rows' => 3, 'class' => 'span-all']) ?>
    </div>
    <div class="form-grid c4 mt">
      <?php foreach (array_slice($stats, 0, 4) as $i => $st): ?>
        <div>
          <label class="field"><span>Stat <?= $i + 1 ?> · value</span><input type="text" name="stat_value[]" value="<?= e((string) ($st['value'] ?? '')) ?>" placeholder="4-way" maxlength="20"></label>
          <label class="field" style="margin-top:8px"><span>Label</span><input type="text" name="stat_label[]" value="<?= e((string) ($st['label'] ?? '')) ?>" placeholder="Stretch fabric" maxlength="40"></label>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="grid g2 mt">
    <div class="card">
      <div class="card-head"><div><h3>Fabric and technology</h3><p>What makes the fabrics special.</p></div></div>
      <?= field('fabric_title', 'Heading', $c['fabric']['title'] ?? '') ?>
      <div class="mt"><?= textarea_field('fabric_text', 'Intro', $c['fabric']['text'] ?? '', ['rows' => 2]) ?></div>
      <label class="field mt"><span>Fabrics (name and one-line description)</span></label>
      <div id="fabricRows">
        <?php foreach ((array) ($c['fabric']['items'] ?? []) as $it): ?>
          <div class="repeat-row"><input type="text" name="fabric_name[]" value="<?= e((string) ($it['name'] ?? '')) ?>" placeholder="Name" aria-label="Fabric name"><textarea name="fabric_desc[]" placeholder="Description" aria-label="Fabric description"><?= e((string) ($it['desc'] ?? '')) ?></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-sm" data-add-row="tplFabric" data-target="#fabricRows"><?= icon('plus', 14) ?> Add fabric</button>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>How it works</h3><p>The steps from choosing a size to exchange.</p></div></div>
      <label class="field"><span>Steps (title and description)</span></label>
      <div id="processRows">
        <?php foreach ((array) $c['process'] as $it): ?>
          <div class="repeat-row"><input type="text" name="process_title[]" value="<?= e((string) ($it['title'] ?? '')) ?>" placeholder="Title" aria-label="Step title"><textarea name="process_desc[]" placeholder="Description" aria-label="Step description"><?= e((string) ($it['desc'] ?? '')) ?></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-sm" data-add-row="tplProcess" data-target="#processRows"><?= icon('plus', 14) ?> Add step</button>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Search: trending terms</h3><p>Shown when a shopper clicks the search box, and as popular links in the footer.</p></div></div>
      <?= textarea_field('trending_searches', 'One term per line (up to 10)', implode("\n", (array) ($c['trending_searches'] ?? [])), ['rows' => 6]) ?>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Shop by activity</h3><p>Four tiles. Each title is also used as the search term it links to.</p></div></div>
      <div id="activityRows">
        <?php foreach ((array) ($c['activities'] ?? []) as $it): ?>
          <div class="repeat-row"><input type="text" name="activity_title[]" value="<?= e((string) ($it['title'] ?? '')) ?>" placeholder="Yoga" aria-label="Activity"><textarea name="activity_text[]" placeholder="One short line" aria-label="Line"><?= e((string) ($it['text'] ?? '')) ?></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-sm" data-add-row="tplActivity" data-target="#activityRows"><?= icon('plus', 14) ?> Add activity</button>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Highlights bar</h3><p>Four short items in the white bar under the brand band.</p></div></div>
      <div id="highlightRows">
        <?php foreach ((array) ($c['highlights'] ?? []) as $it): ?>
          <div class="repeat-row"><input type="text" name="highlight_title[]" value="<?= e((string) ($it['title'] ?? '')) ?>" placeholder="Title" aria-label="Title"><textarea name="highlight_text[]" placeholder="Text" aria-label="Text"><?= e((string) ($it['text'] ?? '')) ?></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-sm" data-add-row="tplHighlight" data-target="#highlightRows"><?= icon('plus', 14) ?> Add item</button>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Development steps</h3><p>How every piece is made. Up to six steps on the dark timeline.</p></div></div>
      <div id="journeyRows">
        <?php foreach ((array) ($c['journey'] ?? []) as $it): ?>
          <div class="repeat-row"><input type="text" name="journey_title[]" value="<?= e((string) ($it['title'] ?? '')) ?>" placeholder="Title" aria-label="Title"><textarea name="journey_text[]" placeholder="Text" aria-label="Text"><?= e((string) ($it['text'] ?? '')) ?></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-sm" data-add-row="tplJourney" data-target="#journeyRows"><?= icon('plus', 14) ?> Add step</button>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Six reasons</h3><p>The numbered 01–06 cards. Keep titles short.</p></div></div>
      <div id="whyRows">
        <?php foreach ((array) ($c['why'] ?? []) as $it): ?>
          <div class="repeat-row"><input type="text" name="why_title[]" value="<?= e((string) ($it['title'] ?? '')) ?>" placeholder="Title" aria-label="Title"><textarea name="why_text[]" placeholder="Text" aria-label="Text"><?= e((string) ($it['text'] ?? '')) ?></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-sm" data-add-row="tplWhy" data-target="#whyRows"><?= icon('plus', 14) ?> Add reason</button>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Delivering across India</h3><p>Heading and four figures. Only state numbers you can stand behind.</p></div></div>
      <?= field('reach_title', 'Heading', $c['reach']['title'] ?? '') ?>
      <div class="mt"><?= textarea_field('reach_text', 'Line under the heading', $c['reach']['text'] ?? '', ['rows' => 2]) ?></div>
      <div class="form-grid c4 mt">
        <?php for ($i = 0; $i < 4; $i++): $st = $c['reach']['stats'][$i] ?? []; ?>
          <div><label class="field"><span>Figure <?= $i + 1 ?></span><input type="text" name="reach_value[]" value="<?= e((string) ($st['value'] ?? '')) ?>" maxlength="20"></label>
            <label class="field" style="margin-top:8px"><span>Label</span><input type="text" name="reach_label[]" value="<?= e((string) ($st['label'] ?? '')) ?>" maxlength="40"></label></div>
        <?php endfor; ?>
      </div>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary">Save content</button><button class="btn" name="action" value="content_reset" formnovalidate data-confirm="Replace all home page copy with the built-in defaults?">Reset to defaults</button></div>
</form>
<template id="tplFabric"><div class="repeat-row"><input type="text" name="fabric_name[]" placeholder="Name" aria-label="Fabric name"><textarea name="fabric_desc[]" placeholder="Description" aria-label="Fabric description"></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div></template>
<template id="tplActivity"><div class="repeat-row"><input type="text" name="activity_title[]" placeholder="Yoga" aria-label="Activity"><textarea name="activity_text[]" placeholder="One short line" aria-label="Line"></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div></template>
<template id="tplHighlight"><div class="repeat-row"><input type="text" name="highlight_title[]" placeholder="Title" aria-label="Title"><textarea name="highlight_text[]" placeholder="Text" aria-label="Text"></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div></template>
<template id="tplJourney"><div class="repeat-row"><input type="text" name="journey_title[]" placeholder="Title" aria-label="Title"><textarea name="journey_text[]" placeholder="Text" aria-label="Text"></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div></template>
<template id="tplWhy"><div class="repeat-row"><input type="text" name="why_title[]" placeholder="Title" aria-label="Title"><textarea name="why_text[]" placeholder="Text" aria-label="Text"></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div></template>
<template id="tplProcess"><div class="repeat-row"><input type="text" name="process_title[]" placeholder="Title" aria-label="Step title"><textarea name="process_desc[]" placeholder="Description" aria-label="Step description"></textarea><button type="button" class="icon-btn" data-remove-row aria-label="Remove"><?= icon('trash', 16) ?></button></div></template>

<?php elseif ($tab === 'theme'):
    $accent = (string) Settings::get('theme_accent', '#ca2329');
    $dark = (string) Settings::get('theme_accent_dark', '#a81f21');
?>
<style>
.theme-demo { border: 1px solid var(--line); border-radius: 14px; padding: 26px; background: #fbf7f2; }
.theme-demo h4 { font-family: var(--serif); font-size: 34px; line-height: 1.05; margin-bottom: 8px; }
.theme-demo h4 span { background: linear-gradient(90deg, var(--demo-accent), var(--demo-dark)); -webkit-background-clip: text; background-clip: text; color: transparent; }
.theme-demo .pill { display: inline-flex; align-items: center; gap: 10px; background: var(--demo-accent); color: #fff; padding: 10px 10px 10px 20px; border-radius: 99px; font-weight: 600; margin-top: 14px; }
.theme-demo .pill i { width: 28px; height: 28px; border-radius: 50%; background: #fff; color: var(--demo-dark); display: grid; place-items: center; font-style: normal; }
.theme-demo .bar-demo { background: var(--demo-dark); color: #fff; font-size: 12px; letter-spacing: .08em; padding: 8px 14px; border-radius: 8px; margin-bottom: 18px; text-align: center; }
</style>
<div class="grid g2">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="theme">
    <div class="card-head"><div><h3>Brand colours</h3><p>The accent is used for buttons, links, badges and gradient headlines.</p></div></div>
    <div class="form-grid">
      <?= field('theme_accent', 'Accent colour', $accent, ['type' => 'color', 'help' => 'Default rose gold <code>#ca2329</code>.']) ?>
      <?= field('theme_accent_dark', 'Accent, darker shade', $dark, ['type' => 'color', 'help' => 'Hover states and gradient end. Default <code>#a81f21</code>.']) ?>
    </div>
    <div class="card-head mt"><div><h3>Announcement bar</h3><p>The thin strip at the very top of every page.</p></div></div>
    <?= field('announcement_text', 'Announcement text', Settings::get('announcement_text', ''), ['attrs' => ['maxlength' => 240], 'help' => 'Leave empty to hide the bar. Separate several messages with " · ".']) ?>
    <?= field('announcement_text_hi', 'Announcement text in Hindi', Settings::get('announcement_text_hi', ''), ['attrs' => ['maxlength' => 240], 'help' => 'Shown when the shopper switches the store to Hindi. Falls back to the English line when empty.']) ?>
    <div class="form-actions"><button class="btn btn-primary">Save theme</button><button class="btn" name="action" value="theme_reset" formnovalidate>Restore brand colours</button></div>
  </form>
  <div class="card">
    <div class="card-head"><h3>Preview</h3></div>
    <div class="theme-demo" id="themeDemo" style="--demo-accent:<?= e($accent) ?>;--demo-dark:<?= e($dark) ?>">
      <div class="bar-demo" id="demoBar"><?= e((string) Settings::get('announcement_text', '')) ?></div>
      <small class="muted" style="letter-spacing:.2em">— THE COLLECTION</small>
      <h4>Move. Ignite. <span>Become.</span></h4>
      <p class="muted" style="margin:0">Buttons, links and highlights follow the accent colour.</p>
      <span class="pill">Shop new arrivals <i>→</i></span>
    </div>
  </div>
</div>
<script>
(function () {
  var demo = document.getElementById('themeDemo');
  document.getElementById('f_theme_accent').addEventListener('input', function (e) { demo.style.setProperty('--demo-accent', e.target.value); });
  document.getElementById('f_theme_accent_dark').addEventListener('input', function (e) { demo.style.setProperty('--demo-dark', e.target.value); });
  document.getElementById('f_announcement_text').addEventListener('input', function (e) { var b = document.getElementById('demoBar'); b.textContent = e.target.value; b.style.display = e.target.value ? '' : 'none'; });
})();
</script>

<?php else: ?>
<form method="post" enctype="multipart/form-data" class="grid g-2-1">
  <?= csrf_field() ?><input type="hidden" name="action" value="brand">
  <div class="card">
    <div class="card-head"><div><h3>Brand</h3><p>Shown in the header, footer, about page and emails.</p></div></div>
    <?= field('store_tagline', 'Tagline', Settings::get('store_tagline', ''), ['placeholder' => 'Move. Ignite. Become.']) ?>
    <div class="mt"><?= textarea_field('about_text', 'About the brand', Settings::get('about_text', ''), ['rows' => 5, 'help' => 'Used on the About page and in the footer.']) ?></div>
    <div class="card-head mt"><div><h3>Social profiles</h3><p>Icons appear in the footer for the links you fill in.</p></div></div>
    <div class="form-grid">
      <?= field('instagram_url', 'Instagram', Settings::get('instagram_url', ''), ['type' => 'url', 'placeholder' => 'https://instagram.com/sheignites']) ?>
      <?= field('facebook_url', 'Facebook', Settings::get('facebook_url', ''), ['type' => 'url', 'placeholder' => 'https://facebook.com/sheignites']) ?>
      <?= field('youtube_url', 'YouTube', Settings::get('youtube_url', ''), ['type' => 'url', 'placeholder' => 'https://youtube.com/@sheignites']) ?>
      <?= field('x_url', 'X (Twitter)', Settings::get('x_url', ''), ['type' => 'url', 'placeholder' => 'https://x.com/sheignites']) ?>
      <?= field('pinterest_url', 'Pinterest', Settings::get('pinterest_url', ''), ['type' => 'url', 'placeholder' => 'https://pinterest.com/sheignites']) ?>
      <?= field('linkedin_url', 'LinkedIn', Settings::get('linkedin_url', ''), ['type' => 'url', 'placeholder' => 'https://linkedin.com/company/sheignites']) ?>
      <?= field('threads_url', 'Threads', Settings::get('threads_url', ''), ['type' => 'url', 'placeholder' => 'https://threads.net/@sheignites']) ?>
      <?= field('telegram_url', 'Telegram', Settings::get('telegram_url', ''), ['type' => 'url', 'placeholder' => 'https://t.me/sheignites']) ?>
      <?= field('snapchat_url', 'Snapchat', Settings::get('snapchat_url', ''), ['type' => 'url', 'placeholder' => 'https://snapchat.com/add/sheignites']) ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary">Save brand details</button></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Logo</h3><p>Used on the storefront, in emails and in this admin.</p></div></div>
    <img src="<?= e($base) ?>uploads/brand/logo.jpg?v=<?= (int) @filemtime(rtrim((string) cfg('uploads.dir'), '/\\') . '/brand/logo.jpg') ?>" alt="Current logo" style="width:140px;height:140px;border-radius:50%;object-fit:cover;object-position:center 45%;border:1px solid var(--line);display:block;margin-bottom:14px">
    <label class="field"><span>Replace logo</span>
      <input type="file" name="logo" accept="image/jpeg,image/png,image/webp" data-preview="#logoPreview">
      <small class="help">A square image of at least 600×600 px on a plain background. It is shown in a circle. The previous logo is kept as a backup.</small>
      <div id="logoPreview"></div></label>
  </div>
</form>
<?php endif; ?>
<?php layout_end();
