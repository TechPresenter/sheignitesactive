<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('storefront');

$tab = get('tab', 'card');
$tabsList = ['card' => 'Product grid & card', 'cart' => 'Add to cart button', 'type' => 'Fonts & colours', 'sizeguide' => 'Size guide', 'showcase' => 'Phone slider', 'banner' => 'Section banners'];
if (!isset($tabsList[$tab])) {
    $tab = 'card';
}

/* ------------------------------------------------------------------ Save */
if (is_post()) {
    $action = (string) post('action');
    if ($action === 'card') {
        // Every tab posts the full set (hidden fields carry the other tabs' values), so nothing is lost.
        $in = (array) ($_POST['card'] ?? []);
        $in['show'] = array_map(fn($v) => (bool) $v, array_merge(array_fill_keys(array_keys(Design::cardDefaults()['show']), 0), (array) ($in['show'] ?? [])));
        $cart = (array) ($in['cart'] ?? []);
        $cart['full_width'] = !empty($cart['full_width']);
        $in['cart'] = $cart;
        Settings::set('card_design', json_encode(Design::cleanCard($in), JSON_UNESCAPED_UNICODE));
        audit('card_design_updated', 'settings');
        flash('Design saved. Reload the storefront to see it.');
    } elseif ($action === 'viewers') {
        $in = (array) ($_POST['lv'] ?? []);
        $in['enabled'] = !empty($in['enabled']);
        Settings::set('live_viewers', json_encode(Design::cleanViewers($in)));
        audit('live_viewers_updated', 'settings');
        flash('Live viewers badge saved.');
    } elseif ($action === 'card_reset') {
        Settings::set('card_design', '');
        audit('card_design_reset', 'settings');
        flash('Product card design reset to the defaults.');
    } elseif ($action === 'sizeguide') {
        $rows = [];
        foreach ((array) ($_POST['sg_size'] ?? []) as $i => $size) {
            $rows[] = ['size' => $size, 'bust' => $_POST['sg_bust'][$i] ?? '', 'waist' => $_POST['sg_waist'][$i] ?? '', 'hip' => $_POST['sg_hip'][$i] ?? ''];
        }
        $how = [];
        foreach ((array) ($_POST['how_title'] ?? []) as $i => $title) {
            $how[] = ['title' => $title, 'text' => $_POST['how_text'][$i] ?? ''];
        }
        Settings::set('size_guide', json_encode([
            'unit' => post('sg_unit') === 'cm' ? 'cm' : 'in', 'rows' => $rows, 'how_to' => $how,
            'tips' => array_values(array_filter(array_map('trim', explode("\n", (string) ($_POST['sg_tips'] ?? ''))))), 'note' => (string) post('sg_note'),
        ], JSON_UNESCAPED_UNICODE));
        audit('size_guide_updated', 'settings');
        flash('Size guide saved. It is used on the size guide page, the product page and by the chat assistant.');
    } elseif ($action === 'shelf_banner' || $action === 'shelf_banner_reset') {
        $shelf = isset(Design::SHELVES[post('shelf')]) ? (string) post('shelf') : 'new_arrivals';
        $all = Design::shelfBanners();
        if ($action === 'shelf_banner_reset') {
            $all[$shelf] = Design::shelfBannerDefaults($shelf);
            flash('Banner reset to its original design.');
        } else {
            $in = (array) ($_POST['sb'] ?? []);
            $in['enabled'] = !empty($in['enabled']);
            $in['image'] = $all[$shelf]['image'];
            try {
                if (($_FILES['sb_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $in['image'] = store_upload($_FILES['sb_image'], 'banners');
                    $in['image_source'] = 'upload';
                } elseif (post('sb_remove_image')) {
                    $in['image'] = '';
                }
            } catch (Throwable $e) {
                flash('Picture: ' . e($e->getMessage()), 'error');
            }
            if (($in['image_source'] ?? '') === 'upload' && $in['image'] === '') {
                $in['image_source'] = 'product';      // nothing uploaded yet: fall back to the automatic photo
            }
            $all[$shelf] = Design::cleanShelfBanner($in, $shelf);
            flash(Design::SHELVES[$shelf] . ' banner saved.');
        }
        Settings::set('shelf_banners', json_encode($all, JSON_UNESCAPED_UNICODE));
        audit('shelf_banner_updated', 'settings', $shelf);
        redirect('design.php?tab=banner&shelf=' . $shelf);
    } elseif ($action === 'showcase') {
        Settings::set('showcase_design', json_encode(Design::cleanShowcase((array) ($_POST['sc'] ?? [])), JSON_UNESCAPED_UNICODE));
        Settings::set('home_sections', json_encode(array_map(fn($s) => ['key' => $s['key'], 'enabled' => $s['key'] === 'showcase' ? (bool) post('showcase_on') : $s['enabled']], Storefront::sections())));
        audit('showcase_design_updated', 'settings');
        flash('Phone slider saved.');
    } elseif ($action === 'showcase_reset') {
        Settings::set('showcase_design', '');
        flash('Phone slider reset to the defaults.');
    } elseif ($action === 'sizeguide_reset') {
        Settings::set('size_guide', '');
        flash('Size guide reset to the standard chart.');
    }
    redirect('design.php?tab=' . (str_starts_with($action, 'sizeguide') ? 'sizeguide' : (isset($tabsList[post('tab')]) ? post('tab') : 'card')));
}

$c = Design::card();
$sg = Design::sizeGuide();
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
$samples = db_all('SELECT p.name, p.price, p.mrp, p.sku, c.name AS category, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image FROM products p JOIN categories c ON c.id = p.category_id WHERE p.active = 1 ORDER BY (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) NOT LIKE "%.svg" DESC, p.sold DESC LIMIT 2');

/** A field name inside card[...] */
$n = fn(string $k) => 'card[' . $k . ']';
$nc = fn(string $k) => 'card[cart][' . $k . ']';
$sel = function (string $name, string $label, array $opts, mixed $val, string $help = '') {
    $h = '';
    foreach ($opts as $k => $t) {
        $h .= '<option value="' . e((string) $k) . '"' . ((string) $k === (string) $val ? ' selected' : '') . '>' . e((string) $t) . '</option>';
    }
    return '<label class="field"><span>' . e($label) . '</span><select name="' . e($name) . '">' . $h . '</select>' . ($help ? '<small class="help">' . $help . '</small>' : '') . '</label>';
};
$range = fn(string $name, string $label, int $val, int $min, int $max, string $unit = 'px') => '<label class="field"><span>' . e($label) . ' <b class="count" data-out="' . e($name) . '">' . $val . ' ' . $unit . '</b></span><input type="range" name="' . e($name) . '" min="' . $min . '" max="' . $max . '" value="' . $val . '" data-unit="' . e($unit) . '" style="width:100%;height:36px"></label>';
$color = fn(string $name, string $label, string $val) => '<label class="field"><span>' . e($label) . '</span><span class="row" style="flex-wrap:nowrap"><input type="color" name="' . e($name) . '" value="' . e($val) . '"><code data-out="' . e($name) . '">' . e($val) . '</code></span></label>';
$chk = fn(string $name, string $label, bool $on) => '<label class="check" style="margin:0 16px 8px 0"><input type="hidden" name="' . e($name) . '" value="0"><input type="checkbox" name="' . e($name) . '" value="1"' . ($on ? ' checked' : '') . '> ' . e($label) . '</label>';

layout_start('Product design', 'design.php', [
    'subtitle' => 'Design the product grid, the product card and the add-to-cart button, and edit the size guide.',
    'actions' => '<a class="btn" target="_blank" href="' . e($base) . 'shop">' . icon('external', 16) . ' Open shop page</a>',
]);
echo tabs($tabsList, $tab);

if ($tab === 'sizeguide'): ?>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="sizeguide">
  <div class="grid g-3-2">
    <div class="stack">
      <div class="card flush">
        <div class="card-head"><div><h3>Size chart</h3><p>Body measurements for each size. Use ranges such as 30–32.</p></div>
          <div class="row"><select name="sg_unit" style="width:auto;height:32px"><option value="in"<?= $sg['unit'] === 'in' ? ' selected' : '' ?>>Values are in inches</option><option value="cm"<?= $sg['unit'] === 'cm' ? ' selected' : '' ?>>Values are in centimetres</option></select>
            <button type="button" class="btn btn-sm" data-add-row="tplSize" data-target="#sgBody"><?= icon('plus', 14) ?> Add size</button></div></div>
        <div class="table-wrap"><table class="t">
          <thead><tr><th>Size</th><th>Bust</th><th>Waist</th><th>Hip</th><th></th></tr></thead>
          <tbody id="sgBody">
            <?php foreach ($sg['rows'] as $r): ?>
              <tr><td><input type="text" name="sg_size[]" value="<?= e($r['size']) ?>" style="width:80px" maxlength="10"></td><td><input type="text" name="sg_bust[]" value="<?= e($r['bust']) ?>" style="width:120px"></td><td><input type="text" name="sg_waist[]" value="<?= e($r['waist']) ?>" style="width:120px"></td><td><input type="text" name="sg_hip[]" value="<?= e($r['hip']) ?>" style="width:120px"></td><td class="r"><button type="button" class="btn btn-sm btn-ghost" data-remove-row><?= icon('trash', 14) ?></button></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
        <template id="tplSize"><tr><td><input type="text" name="sg_size[]" style="width:80px" maxlength="10" placeholder="XXL"></td><td><input type="text" name="sg_bust[]" style="width:120px"></td><td><input type="text" name="sg_waist[]" style="width:120px"></td><td><input type="text" name="sg_hip[]" style="width:120px"></td><td class="r"><button type="button" class="btn btn-sm btn-ghost" data-remove-row><?= icon('trash', 14) ?></button></td></tr></template>
        <p class="muted" style="padding:10px 20px 16px;margin:0;font-size:12.5px">Shoppers can switch between inches and centimetres on the store; the conversion is done automatically from the unit chosen above.</p>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>How to measure</h3><p>Shown as steps beside the chart.</p></div><button type="button" class="btn btn-sm" data-add-row="tplHow" data-target="#howRows"><?= icon('plus', 14) ?> Add step</button></div>
        <div id="howRows">
          <?php foreach ($sg['how_to'] as $h): ?>
            <div class="repeat-row row" style="flex-wrap:nowrap;align-items:flex-start;margin-bottom:10px"><input type="text" name="how_title[]" value="<?= e($h['title']) ?>" placeholder="Bust" style="width:140px"><textarea name="how_text[]" rows="2" placeholder="How to take this measurement"><?= e($h['text']) ?></textarea><button type="button" class="btn btn-sm btn-ghost" data-remove-row><?= icon('trash', 14) ?></button></div>
          <?php endforeach; ?>
        </div>
        <template id="tplHow"><div class="repeat-row row" style="flex-wrap:nowrap;align-items:flex-start;margin-bottom:10px"><input type="text" name="how_title[]" placeholder="Inseam" style="width:140px"><textarea name="how_text[]" rows="2" placeholder="How to take this measurement"></textarea><button type="button" class="btn btn-sm btn-ghost" data-remove-row><?= icon('trash', 14) ?></button></div></template>
      </div>
    </div>
    <div class="stack" style="align-self:start">
      <div class="card">
        <div class="card-head"><h3>Fit tips</h3></div>
        <?= textarea_field('sg_tips', 'One tip per line', implode("\n", $sg['tips']), ['rows' => 6]) ?>
        <div class="mt"><?= field('sg_note', 'Note under the chart', $sg['note']) ?></div>
      </div>
      <div class="card">
        <div class="card-head"><h3>Where this appears</h3></div>
        <ul class="list">
          <li><span><?= icon('file', 15) ?> Size guide page</span><a target="_blank" href="<?= e($base) ?>size-guide">Open</a></li>
          <li><span><?= icon('tag', 15) ?> “Size guide” link on every product page</span></li>
          <li><span><?= icon('spark', 15) ?> Chat assistant answers about sizing</span></li>
        </ul>
      </div>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> Save size guide</button><button class="btn btn-lg" name="action" value="sizeguide_reset" formnovalidate data-confirm="Replace the size guide with the standard XS–XL chart?">Reset to standard chart</button></div>
</form>

<?php elseif ($tab === 'banner'):
    require __DIR__ . '/includes/design-banner.php'; ?>
<?php elseif ($tab === 'showcase'):
    $sc = Design::showcase();
    $on = in_array('showcase', Storefront::enabledSectionKeys(), true);
    $sn = fn(string $k) => 'sc[' . $k . ']';
    $st = fn(string $k, string $label, int $max) => '<label class="field"><span>' . e($label) . '</span><input type="text" name="' . $sn($k) . '" value="' . e((string) $sc[$k]) . '" maxlength="' . $max . '"></label>';
    $scol = fn(string $k, string $label) => '<label class="field"><span>' . e($label) . '</span><span class="row" style="flex-wrap:nowrap"><input type="color" name="' . $sn($k) . '" value="' . e($sc[$k]) . '"><code>' . e($sc[$k]) . '</code></span></label>';
    $sopt = function (string $k, string $label, array $opts) use ($sc, $sn) {
        $h = '';
        foreach ($opts as $v => $t) {
            $h .= '<option value="' . e((string) $v) . '"' . ((string) $v === (string) $sc[$k] ? ' selected' : '') . '>' . e($t) . '</option>';
        }
        return '<label class="field"><span>' . e($label) . '</span><select name="' . $sn($k) . '">' . $h . '</select></label>';
    };
    $schk = fn(string $k, string $label) => '<label class="check" style="margin:0 16px 8px 0"><input type="hidden" name="' . $sn($k) . '" value="0"><input type="checkbox" name="' . $sn($k) . '" value="1"' . ($sc[$k] ? ' checked' : '') . '> ' . e($label) . '</label>';
    $bannerCount = (int) db_val('SELECT COUNT(*) FROM banners WHERE position = "home_showcase" AND active = 1'); ?>
<style>
.ps-stage{border:1px solid var(--line);border-radius:14px;padding:16px 12px 20px;background:var(--ps-bg);color:var(--ps-text);overflow:hidden}
.ps-tags{display:flex;justify-content:space-between;font-size:12px;letter-spacing:-.02em;margin-bottom:8px}
.ps-row{display:flex;align-items:center;justify-content:center;gap:10px}
.ps-tile{width:70px;opacity:.8;text-align:center}.ps-tile img{width:100%;height:120px;object-fit:contain}.ps-tile small{display:flex;justify-content:space-between;font-size:7.5px;letter-spacing:.04em}
.ps-phone{width:150px;border:7px solid var(--ps-frame);border-radius:26px;background:#fff;color:#111;padding:6px 8px 8px;box-shadow:0 14px 30px -14px rgba(0,0,0,.5);position:relative}
.ps-phone::before{content:"";display:block;width:44px;height:11px;border-radius:99px;background:var(--ps-frame);margin:0 auto 5px}
.ps-phone h5{margin:0 0 4px;font-size:12.5px;text-align:center;letter-spacing:-.02em}.ps-phone img{width:100%;height:190px;object-fit:contain}
.ps-phone small{display:flex;justify-content:space-between;font-size:8.5px}
.ps-dots{display:flex;gap:4px;justify-content:center;margin-top:10px}.ps-dots i{width:5px;height:5px;border-radius:50%;background:var(--ps-accent);opacity:.3}.ps-dots i:first-child{opacity:1}
</style>
<form method="post" id="psForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="showcase"><input type="hidden" name="tab" value="showcase">
  <div class="grid g-3-2">
    <div class="stack">
      <div class="card"><?= toggle_field('showcase_on', 'Show the phone slider on the home page', $on, 'A premium slider where each product slides into a phone frame. It sits after New arrivals; change the position in Customize → Home sections.') ?></div>
      <div class="card">
        <div class="card-head"><div><h3>Products and text</h3></div></div>
        <div class="form-grid c3">
          <?= $sopt('source', 'Products shown', ['new_arrivals' => 'New arrivals', 'best_sellers' => 'Best sellers', 'featured' => 'Featured products', 'latest' => 'Latest products added']) ?>
          <?= $sopt('limit', 'How many', [6 => '6', 8 => '8', 10 => '10', 12 => '12']) ?>
          <?= $st('phone_title', 'Title inside the phone', 30) ?>
          <?= $st('tag_left', 'Top-left tag', 30) ?>
          <?= $st('tag_right', 'Top-right tag', 30) ?>
          <span></span>
          <?= $st('label_left', 'Label under photo (left)', 20) ?>
          <?= $st('label_right', 'Label under photo (right)', 20) ?>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Colours and motion</h3></div></div>
        <div class="form-grid c3">
          <?= $scol('bg', 'Background') ?>
          <?= $scol('text_color', 'Text colour') ?>
          <?= $scol('frame_color', 'Phone frame') ?>
          <?= $scol('accent', 'Accent (dots, hover)') ?>
          <?= $sopt('interval', 'Slide every', [2500 => '2.5 seconds', 3500 => '3.5 seconds', 5000 => '5 seconds', 7000 => '7 seconds']) ?>
        </div>
        <div class="mt"><?= $schk('autoplay', 'Slide automatically (pauses on hover and touch)') ?></div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Banner with the slider</h3><p><?= $bannerCount ? $bannerCount . ' banner image' . ($bannerCount > 1 ? 's are' : ' is') . ' live in this position.' : 'No banner image uploaded for this position yet.' ?></p></div><a class="btn btn-sm" href="banners.php?new=1&amp;position=home_showcase"><?= icon('image', 14) ?> Upload banner</a></div>
        <div class="form-grid c3"><?= $sopt('banner_place', 'Banner position', ['above' => 'Above the slider', 'below' => 'Below the slider', 'none' => 'No banner']) ?></div>
        <p class="muted" style="font-size:12.5px;margin:10px 0 0">Use a wide image, 2000 × 835 px, with a 900 × 1100 px version for phones. Manage it in Banners → Phone slider banner.</p>
      </div>
    </div>
    <div class="card" style="align-self:start;position:sticky;top:82px">
      <div class="card-head"><div><h3>Live preview</h3><p>A small sketch of the section.</p></div></div>
      <div class="ps-stage" id="psStage">
        <div class="ps-tags"><span data-t="tag_left"></span><span data-t="tag_right"></span></div>
        <div class="ps-row">
          <?php $pv = $samples[1] ?? $samples[0] ?? null; $pc = $samples[0] ?? null; ?>
          <div class="ps-tile"><?php if ($pv && $pv['image']): ?><img src="<?= e(upload_url($pv['image'])) ?>" alt=""><?php endif; ?><small><span data-t="label_left"></span><span data-t="label_right"></span></small></div>
          <div class="ps-phone"><h5 data-t="phone_title"></h5><?php if ($pc && $pc['image']): ?><img src="<?= e(upload_url($pc['image'])) ?>" alt=""><?php endif; ?></div>
          <div class="ps-tile"><?php if ($pv && $pv['image']): ?><img src="<?= e(upload_url($pv['image'])) ?>" alt=""><?php endif; ?><small><span data-t="label_left"></span><span data-t="label_right"></span></small></div>
        </div>
        <div class="ps-dots"><i></i><i></i><i></i><i></i></div>
      </div>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> Save phone slider</button><button class="btn btn-lg" name="action" value="showcase_reset" formnovalidate data-confirm="Reset the phone slider to the defaults?">Reset to defaults</button></div>
</form>
<script>
(function () {
  var f = document.getElementById('psForm'), st = document.getElementById('psStage');
  function v(k) { var el = f.elements['sc[' + k + ']']; if (!el) return ''; if (el.length && !el.tagName) { for (var i = el.length - 1; i >= 0; i--) { if (el[i].type !== 'checkbox' || el[i].checked) return el[i].value; } return '0'; } return el.value; }
  function paint() {
    st.style.setProperty('--ps-bg', v('bg')); st.style.setProperty('--ps-text', v('text_color')); st.style.setProperty('--ps-frame', v('frame_color')); st.style.setProperty('--ps-accent', v('accent'));
    st.querySelectorAll('[data-t]').forEach(function (n) { n.textContent = v(n.getAttribute('data-t')); });
    f.querySelectorAll('input[type=color]').forEach(function (c) { var code = c.parentNode.querySelector('code'); if (code) code.textContent = c.value; });
  }
  f.addEventListener('input', paint); f.addEventListener('change', paint); paint();
})();
</script>

<?php else: ?>
<style>
.pv-stage{background:#f3f4f6;border:1px solid var(--line);border-radius:14px;padding:18px}
.pv-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:var(--card-gap,16px)}
.pv-card{position:relative;font-family:var(--card-font,Inter),system-ui,sans-serif;text-align:var(--card-align,left);background:transparent;border-radius:var(--card-radius,12px);transition:box-shadow .2s,transform .2s}
.pv-card[data-style=bordered]{background:#fff;border:1px solid #e5e5e5;padding:10px}
.pv-card[data-style=shadow]{background:#fff;padding:10px;box-shadow:0 2px 14px -4px rgba(0,0,0,.16)}
.pv-card[data-style=shadow]:hover{box-shadow:0 14px 34px -14px rgba(0,0,0,.32);transform:translateY(-2px)}
.pv-img{position:relative;overflow:hidden;border-radius:var(--card-radius,12px);background:#e9e9ec;aspect-ratio:var(--card-ratio,4/5)}
.pv-img img{width:100%;height:100%;object-fit:cover;object-position:top;transition:transform .5s}
.pv-card[data-hover=zoom]:hover .pv-img img,.pv-card[data-hover=swap]:hover .pv-img img{transform:scale(1.06)}
.pv-badge{position:absolute;left:8px;top:8px;font-size:10.5px;font-weight:700;padding:3px 7px;border-radius:5px;background:var(--badge-bg);color:var(--badge-color)}
.pv-heart{position:absolute;right:8px;top:8px;width:30px;height:30px;border-radius:50%;background:#fff;display:grid;place-items:center;color:#1c1c1e;box-shadow:0 1px 4px rgba(0,0,0,.15)}
.pv-body{padding-top:10px}
.pv-card[data-style=overlay] .pv-body{position:absolute;left:0;right:0;bottom:0;padding:34px 12px 12px;background:linear-gradient(transparent,rgba(0,0,0,.78));border-radius:0 0 var(--card-radius) var(--card-radius)}
.pv-card[data-style=overlay] .pv-name,.pv-card[data-style=overlay] .pv-price,.pv-card[data-style=overlay] .pv-cat{color:#fff!important}
.pv-card[data-style=minimal] .pv-name{font-size:calc(var(--name-size) - 1px)}
.pv-cat{font-size:11px;color:#7b7f89;text-transform:uppercase;letter-spacing:.06em;margin-bottom:3px}
.pv-name{font-size:var(--name-size,14px);font-weight:var(--name-weight,500);color:var(--name-color,#1c1c1e);line-height:1.35;display:-webkit-box;-webkit-line-clamp:var(--name-lines,2);-webkit-box-orient:vertical;overflow:hidden}
.pv-rate{font-size:11.5px;color:#e0a63c;margin-top:3px}.pv-rate span{color:#7b7f89}
.pv-priceline{margin-top:5px;display:flex;gap:6px;align-items:baseline;flex-wrap:wrap;justify-content:var(--card-justify,flex-start)}
.pv-price{font-size:var(--price-size,15px);font-weight:700;color:var(--price-color,#1c1c1e)}
.pv-mrp{font-size:12px;color:var(--mrp-color);text-decoration:line-through}.pv-off{font-size:12px;font-weight:600;color:var(--discount-color)}
.pv-dots{display:flex;gap:4px;margin-top:6px;justify-content:var(--card-justify,flex-start)}.pv-dots i{width:11px;height:11px;border-radius:50%;border:1px solid rgba(0,0,0,.15)}
.pv-sku{font-size:10.5px;color:#9a9da6;margin-top:3px;letter-spacing:.05em}
.pv-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;font-weight:600;border:1.5px solid transparent;cursor:pointer;font-family:inherit;white-space:nowrap}
.pv-btn[data-size=sm]{height:32px;font-size:12px;padding:0 12px}.pv-btn[data-size=md]{height:38px;font-size:13px;padding:0 16px}.pv-btn[data-size=lg]{height:44px;font-size:14px;padding:0 20px}
.pv-btn[data-shape=pill]{border-radius:999px}.pv-btn[data-shape=rounded]{border-radius:10px}.pv-btn[data-shape=square]{border-radius:2px}
.pv-btn[data-fill=solid]{background:var(--cart-bg);color:var(--cart-color)}
.pv-btn[data-fill=outline]{background:transparent;border-color:var(--cart-bg);color:var(--cart-bg)}
.pv-btn[data-fill=soft]{background:color-mix(in srgb,var(--cart-bg) 13%,#fff);color:var(--cart-bg)}
.pv-cart-under{margin-top:10px}.pv-cart-under .pv-btn.full{width:100%}
.pv-cart-bar{position:absolute;left:8px;right:8px;bottom:8px;transform:translateY(130%);transition:transform .25s}.pv-card:hover .pv-cart-bar{transform:none}.pv-cart-bar .pv-btn{width:100%}
.pv-cart-icon{position:absolute;right:8px;bottom:8px}.pv-cart-icon .pv-btn{width:40px;height:40px;padding:0;border-radius:50%}
.pv-note{font-size:12px;color:var(--muted);margin:10px 0 0}
</style>
<form method="post" id="designForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="card"><input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="grid g-3-2">
    <div class="stack">
      <div class="card" <?= $tab === 'card' ? '' : 'hidden' ?>>
        <div class="card-head"><div><h3>Grid layout</h3><p>How many products sit in a row on the shop, search and wishlist pages.</p></div></div>
        <div class="form-grid c4">
          <?= $sel($n('columns_desktop'), 'Desktop columns', [3 => '3 across', 4 => '4 across', 5 => '5 across'], $c['columns_desktop']) ?>
          <?= $sel($n('columns_tablet'), 'Tablet columns', [2 => '2 across', 3 => '3 across'], $c['columns_tablet']) ?>
          <?= $sel($n('columns_mobile'), 'Phone columns', [1 => '1 across', 2 => '2 across'], $c['columns_mobile']) ?>
          <?= $range($n('gap'), 'Space between cards', $c['gap'], 4, 40) ?>
        </div>
      </div>
      <div class="card" <?= $tab === 'card' ? '' : 'hidden' ?>>
        <div class="card-head"><div><h3>Card style</h3><p>The look of each product tile.</p></div></div>
        <div class="form-grid c3">
          <?= $sel($n('style'), 'Style', Design::CARD_STYLES, $c['style']) ?>
          <?= $sel($n('ratio'), 'Image shape', ['4/5' => 'Portrait 4:5', '3/4' => 'Tall 3:4', '1/1' => 'Square'], $c['ratio']) ?>
          <?= $sel($n('hover'), 'On hover', ['zoom' => 'Zoom the image', 'swap' => 'Show the second photo', 'none' => 'Nothing'], $c['hover']) ?>
          <?= $sel($n('align'), 'Text alignment', ['left' => 'Left', 'center' => 'Centre'], $c['align']) ?>
          <?= $range($n('radius'), 'Corner roundness', $c['radius'], 0, 28) ?>
          <?= $sel($n('name_lines'), 'Product name lines', [1 => '1 line', 2 => '2 lines', 3 => '3 lines'], $c['name_lines']) ?>
        </div>
        <p style="margin:16px 0 8px;font-size:12.5px;font-weight:600;color:var(--ink-2)">Show on the card</p>
        <?= $chk('card[show][discount_badge]', 'Discount badge', $c['show']['discount_badge']) ?>
        <?= $chk('card[show][wishlist]', 'Wishlist heart', $c['show']['wishlist']) ?>
        <?= $chk('card[show][category]', 'Category', $c['show']['category']) ?>
        <?= $chk('card[show][rating]', 'Star rating', $c['show']['rating']) ?>
        <?= $chk('card[show][colors]', 'Colour dots', $c['show']['colors']) ?>
        <?= $chk('card[show][sku]', 'SKU code', $c['show']['sku']) ?>
      </div>

      <div class="card" <?= $tab === 'cart' ? '' : 'hidden' ?>>
        <div class="card-head"><div><h3>Add to cart button</h3><p>Where the button sits and how it looks.</p></div></div>
        <div class="form-grid c3">
          <?= $sel($nc('style'), 'Placement', Design::CART_STYLES, $c['cart']['style']) ?>
          <label class="field"><span>Button text</span><input type="text" name="<?= $nc('label') ?>" value="<?= e($c['cart']['label']) ?>" maxlength="24" list="cartLabels"></label>
          <datalist id="cartLabels"><option value="Add to bag"><option value="Add to cart"><option value="Buy now"><option value="Quick add"><option value="Shop now"></datalist>
          <?= $sel($nc('size'), 'Size', ['sm' => 'Small', 'md' => 'Medium', 'lg' => 'Large'], $c['cart']['size']) ?>
          <?= $sel($nc('shape'), 'Shape', ['pill' => 'Pill', 'rounded' => 'Rounded', 'square' => 'Square'], $c['cart']['shape']) ?>
          <?= $sel($nc('fill'), 'Fill', ['solid' => 'Solid', 'outline' => 'Outline', 'soft' => 'Soft tint'], $c['cart']['fill']) ?>
          <div style="padding-top:26px"><?= $chk('card[cart][full_width]', 'Full-width button', $c['cart']['full_width']) ?></div>
          <?= $color($nc('bg'), 'Button colour', $c['cart']['bg']) ?>
          <?= $color($nc('color'), 'Text colour (solid fill)', $c['cart']['color']) ?>
        </div>
        <p class="pv-note">When a product needs a size, the button opens the quick size picker. On phones the hover bar is always visible.</p>
      </div>

      <div class="card" <?= $tab === 'type' ? '' : 'hidden' ?>>
        <div class="card-head"><div><h3>Font</h3><p>Used for product names and prices on the cards.</p></div></div>
        <div class="form-grid c3">
          <?= $sel($n('font'), 'Font family', array_combine(Design::FONTS, Design::FONTS), $c['font']) ?>
          <?= $range($n('name_size'), 'Name size', $c['name_size'], 11, 20) ?>
          <?= $sel($n('name_weight'), 'Name weight', [400 => 'Regular', 500 => 'Medium', 600 => 'Semi-bold', 700 => 'Bold'], $c['name_weight']) ?>
          <?= $range($n('price_size'), 'Price size', $c['price_size'], 12, 22) ?>
        </div>
      </div>
      <div class="card" <?= $tab === 'type' ? '' : 'hidden' ?>>
        <div class="card-head"><div><h3>Colours</h3><p>In dark mode the name and price switch to light text automatically.</p></div></div>
        <div class="form-grid c3">
          <?= $color($n('name_color'), 'Product name', $c['name_color']) ?>
          <?= $color($n('price_color'), 'Price', $c['price_color']) ?>
          <?= $color($n('mrp_color'), 'Struck MRP', $c['mrp_color']) ?>
          <?= $color($n('discount_color'), '% off text', $c['discount_color']) ?>
          <?= $color($n('badge_bg'), 'Badge background', $c['badge_bg']) ?>
          <?= $color($n('badge_color'), 'Badge text', $c['badge_color']) ?>
        </div>
      </div>
    </div>

    <div class="card" style="align-self:start;position:sticky;top:82px">
      <div class="card-head"><div><h3>Live preview</h3><p>Hover a card to see the hover behaviour.</p></div></div>
      <div class="pv-stage" id="pvStage"><div class="pv-grid">
        <?php foreach ($samples as $i => $p): $off = (float) $p['mrp'] > (float) $p['price'] ? round(100 - (float) $p['price'] / (float) $p['mrp'] * 100) : 0; ?>
          <div class="pv-card">
            <div class="pv-img"><?php if ($p['image']): ?><img src="<?= e(upload_url($p['image'])) ?>" alt=""><?php endif; ?>
              <span class="pv-badge" data-part="discount_badge">-<?= $off ?: 20 ?>%</span><span class="pv-heart" data-part="wishlist"><?= icon('star', 15) ?></span>
              <div class="pv-cart-bar" data-cart="hover_bar"><button type="button" class="pv-btn"><?= icon('bag', 15) ?><span class="pv-label"></span></button></div>
              <div class="pv-cart-icon" data-cart="icon"><button type="button" class="pv-btn"><?= icon('bag', 17) ?></button></div>
            </div>
            <div class="pv-body">
              <div class="pv-cat" data-part="category"><?= e($p['category']) ?></div>
              <div class="pv-name"><?= e($p['name']) ?></div>
              <div class="pv-rate" data-part="rating">★★★★★ <span>(12)</span></div>
              <div class="pv-priceline"><span class="pv-price"><?= money($p['price']) ?></span><?php if ($off): ?><span class="pv-mrp"><?= money($p['mrp']) ?></span><span class="pv-off"><?= $off ?>% off</span><?php endif; ?></div>
              <div class="pv-dots" data-part="colors"><i style="background:#2f4463"></i><i style="background:#c98b8b"></i><i style="background:#1f1f1f"></i></div>
              <div class="pv-sku" data-part="sku"><?= e($p['sku']) ?></div>
              <div class="pv-cart-under" data-cart="button"><button type="button" class="pv-btn"><?= icon('bag', 15) ?><span class="pv-label"></span></button></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div></div>
      <p class="pv-note">The preview shows two cards. Column counts apply on the storefront: <b id="pvCols"></b>.</p>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> Save design</button><button class="btn btn-lg" name="action" value="card_reset" formnovalidate data-confirm="Reset the product card, grid and button design to the defaults?">Reset to defaults</button></div>
</form>
<?php if ($tab === 'card'): $lv = Design::viewers(); ?>
<form method="post" class="card" style="margin-top:18px">
  <?= csrf_field() ?><input type="hidden" name="action" value="viewers">
  <div class="card-head"><h3>Live viewers on the product page</h3></div>
  <div>
    <p class="muted" style="margin:0 0 14px">Shows a blinking badge such as “3 people are viewing this right now” under the price. The number is the real count of visitors who have that product open at the moment — it is never made up, so on a quiet day it will be low.</p>
    <?= toggle_field('lv[enabled]', 'Show the live viewers badge', $lv['enabled']) ?>
    <div class="form-grid" style="margin-top:14px">
      <?= field('lv[min]', 'Show only when at least this many people are viewing', $lv['min'], ['type' => 'number', 'attrs' => ['min' => 1, 'max' => 50], 'help' => '1 shows it always (the visitor counts as one). Use 2 or more to show it only when others are viewing too.']) ?>
      <?= select_field('lv[style]', 'Style', ['pill' => 'Tinted pill', 'plain' => 'Plain text'], $lv['style']) ?>
      <?= field('lv[color]', 'Colour', $lv['color'], ['type' => 'color']) ?>
    </div>
  </div>
  <div style="margin-top:16px"><button class="btn btn-primary"><?= icon('check', 16) ?> Save badge</button></div>
</form>
<?php endif; ?>
<script>
(function () {
  var f = document.getElementById('designForm'), stage = document.getElementById('pvStage');
  function val(name) { var el = f.elements[name]; if (!el) return ''; if (el.length && !el.tagName) { for (var i = el.length - 1; i >= 0; i--) { if (el[i].type !== 'checkbox' || el[i].checked) return el[i].value; } return el[0].value; } return el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value; }
  var fonts = {};
  function paint() {
    var s = stage.style, font = val('card[font]');
    if (font !== 'Inter' && !fonts[font]) { fonts[font] = 1; var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = 'https://fonts.googleapis.com/css2?family=' + font.replace(/ /g, '+') + ':wght@400;500;600;700&display=swap'; document.head.appendChild(l); }
    s.setProperty('--card-gap', val('card[gap]') + 'px'); s.setProperty('--card-radius', val('card[radius]') + 'px'); s.setProperty('--card-ratio', val('card[ratio]'));
    s.setProperty('--card-align', val('card[align]')); s.setProperty('--card-justify', val('card[align]') === 'center' ? 'center' : 'flex-start'); s.setProperty('--card-font', '"' + font + '"');
    s.setProperty('--name-size', val('card[name_size]') + 'px'); s.setProperty('--name-weight', val('card[name_weight]')); s.setProperty('--name-lines', val('card[name_lines]')); s.setProperty('--name-color', val('card[name_color]'));
    s.setProperty('--price-size', val('card[price_size]') + 'px'); s.setProperty('--price-color', val('card[price_color]')); s.setProperty('--mrp-color', val('card[mrp_color]')); s.setProperty('--discount-color', val('card[discount_color]'));
    s.setProperty('--badge-bg', val('card[badge_bg]')); s.setProperty('--badge-color', val('card[badge_color]')); s.setProperty('--cart-bg', val('card[cart][bg]')); s.setProperty('--cart-color', val('card[cart][color]'));
    var cartStyle = val('card[cart][style]'), full = val('card[cart][full_width]') === '1';
    stage.querySelectorAll('.pv-card').forEach(function (c) { c.setAttribute('data-style', val('card[style]')); c.setAttribute('data-hover', val('card[hover]')); });
    stage.querySelectorAll('[data-part]').forEach(function (p) { p.style.display = val('card[show][' + p.getAttribute('data-part') + ']') === '1' ? '' : 'none'; });
    stage.querySelectorAll('[data-cart]').forEach(function (p) { p.style.display = p.getAttribute('data-cart') === cartStyle ? '' : 'none'; });
    stage.querySelectorAll('.pv-btn').forEach(function (b) { b.setAttribute('data-size', val('card[cart][size]')); b.setAttribute('data-shape', val('card[cart][shape]')); b.setAttribute('data-fill', val('card[cart][fill]')); b.classList.toggle('full', full); });
    stage.querySelectorAll('.pv-label').forEach(function (l) { l.textContent = val('card[cart][label]') || 'Add to bag'; });
    document.getElementById('pvCols').textContent = val('card[columns_desktop]') + ' on desktop, ' + val('card[columns_tablet]') + ' on tablet, ' + val('card[columns_mobile]') + ' on phones';
    f.querySelectorAll('[data-out]').forEach(function (o) { var el = f.elements[o.getAttribute('data-out')]; if (el && el.value !== undefined) o.textContent = el.value + (el.getAttribute('data-unit') ? ' ' + el.getAttribute('data-unit') : ''); });
  }
  f.addEventListener('input', paint); f.addEventListener('change', paint); paint();
})();
</script>
<?php endif;
layout_end();
