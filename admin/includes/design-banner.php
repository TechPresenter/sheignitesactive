<?php
/** Product design → Section banners: designer for the band above a product shelf on the home page. */
declare(strict_types=1);

$shelf = isset(Design::SHELVES[get('shelf')]) ? get('shelf') : 'new_arrivals';
$b = Design::shelfBanners()[$shelf];
$bn = fn(string $k) => 'sb[' . $k . ']';
$btxt = fn(string $k, string $label, int $max, string $ph = '', string $help = '') => '<label class="field"><span>' . e($label) . '</span><input type="text" name="' . $bn($k) . '" value="' . e((string) $b[$k]) . '" maxlength="' . $max . '"' . ($ph ? ' placeholder="' . e($ph) . '"' : '') . '>' . ($help ? '<small class="help">' . $help . '</small>' : '') . '</label>';
$bcol = fn(string $k, string $label) => '<label class="field"><span>' . e($label) . '</span><span class="row" style="flex-wrap:nowrap"><input type="color" name="' . $bn($k) . '" value="' . e($b[$k]) . '"><code>' . e($b[$k]) . '</code></span></label>';
$brange = fn(string $k, string $label, int $min, int $max, string $unit = 'px') => '<label class="field"><span>' . e($label) . ' <b class="count" data-out="' . $bn($k) . '">' . (int) $b[$k] . ' ' . $unit . '</b></span><input type="range" name="' . $bn($k) . '" min="' . $min . '" max="' . $max . '" value="' . (int) $b[$k] . '" data-unit="' . e($unit) . '" style="width:100%;height:36px"></label>';
$bsel = function (string $k, string $label, array $opts) use ($b, $bn) {
    $h = '';
    foreach ($opts as $v => $t) {
        $h .= '<option value="' . e((string) $v) . '"' . ((string) $v === (string) $b[$k] ? ' selected' : '') . '>' . e($t) . '</option>';
    }
    return '<label class="field"><span>' . e($label) . '</span><select name="' . $bn($k) . '">' . $h . '</select></label>';
};
$bchk = fn(string $k, string $label) => '<label class="check" style="margin:0 16px 8px 0"><input type="hidden" name="' . $bn($k) . '" value="0"><input type="checkbox" name="' . $bn($k) . '" value="1"' . ($b[$k] ? ' checked' : '') . '> ' . e($label) . '</label>';
// Preview picture: the uploaded image, else a real product photo from that shelf
$flag = $shelf === 'best_sellers' ? 'best_seller' : 'new_arrival';
$auto = db_val("SELECT i.path FROM product_images i JOIN products p ON p.id = i.product_id WHERE p.active = 1 ORDER BY (i.path LIKE 'products/ph-%'), p.$flag DESC, p.sold DESC, i.sort LIMIT 1");
$autoUrl = $auto ? upload_url((string) $auto) : '';
$uploadUrl = $b['image'] !== '' ? upload_url($b['image']) : '';
?>
<link rel="stylesheet" href="assets/shelf-banner.css?v=<?= filemtime(__DIR__ . '/../assets/shelf-banner.css') ?>">
<style>
.sbd-presets{display:grid;grid-template-columns:repeat(auto-fill,minmax(118px,1fr));gap:10px}
.sbd-preset{border:1px solid var(--line);border-radius:12px;padding:6px;background:#fff;cursor:pointer;text-align:left;font:inherit;transition:border-color .15s,transform .15s}
.sbd-preset:hover{border-color:var(--rose);transform:translateY(-1px)}
.sbd-preset i{display:block;height:44px;border-radius:8px;position:relative;overflow:hidden}
.sbd-preset i::after{content:"";position:absolute;left:8px;bottom:8px;width:46%;height:6px;border-radius:3px;background:var(--pt)}
.sbd-preset b{display:block;font-size:12px;font-weight:600;margin:6px 2px 1px}
.sbd-stage{border:1px dashed var(--line);border-radius:14px;padding:14px;background:repeating-conic-gradient(#f4f4f6 0 25%,#fff 0 50%) 0 0/18px 18px;overflow:hidden}
.sbd-stage .sb{margin:0 auto;transition:width .25s}
.sbd-strip{height:34px;margin:0 auto;border-radius:0 0 12px 12px;background:#f3f4f6;display:flex;gap:8px;padding:8px;box-sizing:border-box;transition:width .25s}
.sbd-strip span{flex:1;border-radius:6px;background:#e3e4e8}
</style>
<div class="row mb" style="justify-content:space-between">
  <div class="row">
    <?php foreach (Design::SHELVES as $k => $label): ?><a class="chip<?= $k === $shelf ? ' on' : '' ?>" href="design.php?tab=banner&amp;shelf=<?= $k ?>"><?= e($label) ?> banner</a><?php endforeach; ?>
  </div>
  <span class="muted" style="font-size:12.5px">The band above the “<?= e(Design::SHELVES[$shelf]) ?>” products on the home page.</span>
</div>
<form method="post" enctype="multipart/form-data" id="sbForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="shelf_banner"><input type="hidden" name="shelf" value="<?= e($shelf) ?>">
  <div class="grid g-3-2">
    <div class="stack">
      <div class="card">
        <?= toggle_field('sb[enabled]', 'Show this banner', (bool) $b['enabled'], 'When off, the section shows a plain heading instead.') ?>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Ready-made designs</h3><p>Pick a look, then change anything below. Nothing is saved until you press Save.</p></div></div>
        <div class="sbd-presets">
          <?php foreach (Design::SHELF_PRESETS as $key => [$name, $vals]): ?>
            <button type="button" class="sbd-preset" data-preset="<?= e(json_encode($vals)) ?>"><i style="background:linear-gradient(<?= (int) $vals['bg_angle'] ?>deg,<?= e($vals['bg_from']) ?>,<?= e($vals['bg_to']) ?>);--pt:<?= e($vals['title_color']) ?>"></i><b><?= e($name) ?></b></button>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Text and button</h3><p>Leave a field empty to hide it.</p></div></div>
        <div class="form-grid c3">
          <?= $btxt('eyebrow', 'Small label', 40, 'Just dropped') ?>
          <?= $bsel('eyebrow_style', 'Label style', ['pill' => 'Tinted pill', 'plain' => 'Plain capitals']) ?>
          <?= $bsel('font', 'Font', array_combine(Design::FONTS, Design::FONTS)) ?>
        </div>
        <div class="form-grid mt" style="grid-template-columns:1fr 1fr">
          <?= $btxt('title', 'Heading', 70) ?>
          <?= $btxt('subtitle', 'Line under the heading', 160) ?>
        </div>
        <div class="form-grid c3 mt">
          <?= $btxt('button_text', 'Button text', 24, 'Shop the drop', 'Empty = no button. The whole banner is still clickable.') ?>
          <?= $bsel('button_style', 'Button style', ['solid' => 'Solid', 'outline' => 'Outline', 'link' => 'Text link']) ?>
          <?= $bsel('button_shape', 'Button shape', ['pill' => 'Pill', 'rounded' => 'Rounded', 'square' => 'Square']) ?>
          <?= $btxt('link', 'Opens', 200, '/shop?new=1', 'A path on the store, such as /shop?new=1 or /shop/leggings.') ?>
          <?= $brange('title_size', 'Heading size', 18, 64) ?>
          <?= $bsel('title_weight', 'Heading weight', [500 => 'Medium', 600 => 'Semi-bold', 700 => 'Bold', 800 => 'Extra bold']) ?>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Layout</h3></div></div>
        <div class="form-grid c3">
          <?= $bsel('layout', 'Picture placement', ['image_right' => 'Picture on the right', 'image_left' => 'Picture on the left', 'full' => 'Picture fills the banner', 'text_only' => 'No picture']) ?>
          <?= $bsel('align', 'Text alignment', ['left' => 'Left', 'center' => 'Centre', 'right' => 'Right']) ?>
          <?= $bsel('valign', 'Text position', ['top' => 'Top', 'center' => 'Middle', 'bottom' => 'Bottom']) ?>
          <?= $brange('height', 'Height on desktop', 120, 460) ?>
          <?= $brange('height_mobile', 'Height on phones', 110, 360) ?>
          <?= $brange('radius', 'Corner roundness', 0, 36) ?>
        </div>
        <div class="mt"><?= $bchk('joined', 'Attach the banner to the product strip below it (square bottom corners)') ?></div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Picture</h3></div></div>
        <div class="form-grid c3">
          <?= $bsel('image_source', 'Picture used', ['product' => 'A product photo (automatic)', 'upload' => 'My uploaded picture', 'none' => 'None']) ?>
          <?= $bsel('image_fit', 'Picture fit', ['cover' => 'Fill the space (crop)', 'contain' => 'Show the whole picture']) ?>
          <?= $bsel('image_focus', 'Keep in view', ['top' => 'Top of the picture', 'center' => 'Middle', 'bottom' => 'Bottom']) ?>
          <?= $brange('image_width', 'Picture width', 25, 70, '%') ?>
          <label class="field span2"><span>Upload a picture</span><input type="file" name="sb_image" accept="image/jpeg,image/png,image/webp" id="sbFile">
            <small class="help">JPG, PNG or WEBP up to 5 MB. About 1200 × 700 px for a side picture, 2000 × 600 px when it fills the banner. A PNG with a transparent background looks best on a side.</small></label>
        </div>
        <?php if ($uploadUrl): ?><div class="row mt"><img src="<?= e($uploadUrl) ?>" alt="" style="height:64px;border-radius:8px;border:1px solid var(--line)"><label class="check"><input type="checkbox" name="sb_remove_image" value="1"> Remove the uploaded picture</label></div><?php endif; ?>
        <div class="mt"><?= $bchk('image_fade', 'Blend the picture’s edge into the background') ?><?= $bsel('hover', 'When the mouse is over the banner', ['zoom' => 'Zoom the picture slightly', 'none' => 'Nothing']) ?></div>
      </div>
      <div class="card">
        <div class="card-head"><div><h3>Colours and decoration</h3></div></div>
        <div class="form-grid c3">
          <?= $bcol('bg_from', 'Background start') ?>
          <?= $bcol('bg_to', 'Background end') ?>
          <?= $brange('bg_angle', 'Gradient direction', 0, 360, '°') ?>
          <?= $bcol('title_color', 'Heading') ?>
          <?= $bcol('text_color', 'Text') ?>
          <?= $bcol('accent', 'Accent (label, decoration)') ?>
          <?= $bcol('button_bg', 'Button') ?>
          <?= $bcol('button_color', 'Button text') ?>
          <?= $bsel('deco', 'Decoration', ['none' => 'None', 'dots' => 'Dot grid', 'rings' => 'Rings', 'glow' => 'Soft glow', 'stripes' => 'Diagonal stripes']) ?>
          <?= $brange('overlay', 'Darken or tint the picture', 0, 85, '%') ?>
          <?= $bcol('overlay_color', 'Tint colour') ?>
        </div>
        <p class="muted" style="font-size:12.5px;margin:10px 0 0">The tint sits over the whole banner. Use it with “Picture fills the banner” so text stays readable.</p>
      </div>
    </div>
    <div class="card" style="align-self:start;position:sticky;top:82px">
      <div class="card-head"><div><h3>Live preview</h3><p>Updates as you change things.</p></div>
        <div class="row"><button type="button" class="chip on" data-device="desktop">Desktop</button><button type="button" class="chip" data-device="phone">Phone</button></div></div>
      <div class="sbd-stage">
        <div class="sb" id="sbPreview"><span class="sb-deco"></span><img class="sb-img" alt=""><span class="sb-overlay"></span>
          <span class="sb-copy"><span class="sb-eyebrow"></span><span class="sb-title" style="display:block"></span><span class="sb-sub" style="display:block"></span><span class="sb-btn"></span></span></div>
        <div class="sbd-strip" id="sbStrip"><span></span><span></span><span></span><span></span></div>
      </div>
      <p class="muted" style="font-size:12.5px;margin:10px 0 0">The preview is narrower than the real page, so the heading wraps sooner here.</p>
    </div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> Save banner</button><button class="btn btn-lg" name="action" value="shelf_banner_reset" formnovalidate data-confirm="Reset this banner to its original design?">Reset to original</button><a class="btn btn-lg btn-ghost" target="_blank" href="<?= e($base) ?>">View home page</a></div>
</form>
<script>
(function () {
  var f = document.getElementById('sbForm'), p = document.getElementById('sbPreview'), strip = document.getElementById('sbStrip'), img = p.querySelector('.sb-img');
  var AUTO = <?= json_encode($autoUrl) ?>, UPLOADED = <?= json_encode($uploadUrl) ?>, picked = '', device = 'desktop', fonts = {};
  function el(k) { return f.elements['sb[' + k + ']']; }
  function v(k) { var e = el(k); if (!e) return ''; if (e.length && !e.tagName) { for (var i = e.length - 1; i >= 0; i--) { if (e[i].type !== 'checkbox' || e[i].checked) return e[i].value; } return '0'; } return e.value; }
  function set(k, val) { var e = el(k); if (!e) return; if (e.length && !e.tagName) { for (var i = 0; i < e.length; i++) { if (e[i].type === 'checkbox') e[i].checked = !!val && val !== '0'; } } else if (e.type === 'checkbox') e.checked = !!val; else e.value = val; }
  function paint() {
    var s = p.style, font = v('font'), layout = v('layout'), src = v('image_source');
    if (font !== 'Inter' && !fonts[font]) { fonts[font] = 1; var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = 'https://fonts.googleapis.com/css2?family=' + font.replace(/ /g, '+') + ':wght@500;600;700;800&display=swap'; document.head.appendChild(l); }
    var mobile = device === 'phone', width = mobile ? 340 : '100%';
    p.style.width = strip.style.width = mobile ? width + 'px' : '100%';
    s.setProperty('--sb-from', v('bg_from')); s.setProperty('--sb-to', v('bg_to')); s.setProperty('--sb-angle', v('bg_angle') + 'deg'); s.setProperty('--sb-text', v('text_color')); s.setProperty('--sb-title', v('title_color'));
    s.setProperty('--sb-accent', v('accent')); s.setProperty('--sb-btn-bg', v('button_bg')); s.setProperty('--sb-btn-color', v('button_color')); s.setProperty('--sb-radius', v('radius') + 'px');
    s.setProperty('--sb-h', (mobile ? v('height_mobile') : v('height')) + 'px'); s.setProperty('--sb-img-w', (mobile ? Math.min(v('image_width'), 46) : v('image_width')) + '%');
    s.setProperty('--sb-fit', v('image_fit')); s.setProperty('--sb-focus', v('image_focus')); s.setProperty('--sb-overlay', v('overlay') / 100); s.setProperty('--sb-overlay-color', v('overlay_color'));
    s.setProperty('--sb-title-size', Math.round(v('title_size') * (mobile ? 0.82 : 1)) + 'px'); s.setProperty('--sb-title-weight', v('title_weight')); s.setProperty('--sb-font', '"' + font + '", Inter, sans-serif');
    var url = layout === 'text_only' || src === 'none' ? '' : (src === 'upload' ? (picked || UPLOADED || AUTO) : AUTO);
    img.style.display = url ? '' : 'none'; if (url && img.getAttribute('src') !== url) img.src = url;
    p.setAttribute('data-layout', layout); p.setAttribute('data-has-img', url ? '1' : '0'); p.setAttribute('data-align', v('align')); p.setAttribute('data-valign', v('valign'));
    p.setAttribute('data-fade', v('image_fade') === '1' ? '1' : '0'); p.setAttribute('data-joined', v('joined') === '1' ? '1' : '0'); p.setAttribute('data-hover', v('hover'));
    p.querySelector('.sb-deco').setAttribute('data-deco', v('deco'));
    var eb = p.querySelector('.sb-eyebrow'), btn = p.querySelector('.sb-btn');
    eb.textContent = v('eyebrow'); eb.style.display = v('eyebrow') ? '' : 'none'; eb.setAttribute('data-style', v('eyebrow_style'));
    p.querySelector('.sb-title').textContent = v('title'); p.querySelector('.sb-sub').textContent = v('subtitle');
    btn.textContent = v('button_text') ? v('button_text') + '  →' : ''; btn.style.display = v('button_text') ? '' : 'none'; btn.setAttribute('data-style', v('button_style')); btn.setAttribute('data-shape', v('button_shape'));
    p.style.opacity = f.elements['sb[enabled]'].checked ? 1 : 0.35;
    strip.style.display = v('joined') === '1' ? '' : 'none';
    f.querySelectorAll('[data-out]').forEach(function (o) { var e = f.elements[o.getAttribute('data-out')]; if (e && e.value !== undefined) o.textContent = e.value + ' ' + (e.getAttribute('data-unit') || ''); });
    f.querySelectorAll('input[type=color]').forEach(function (c) { var code = c.parentNode.querySelector('code'); if (code) code.textContent = c.value; });
  }
  f.querySelectorAll('.sbd-preset').forEach(function (b) { b.addEventListener('click', function () { var vals = JSON.parse(b.getAttribute('data-preset')); Object.keys(vals).forEach(function (k) { set(k, vals[k]); }); paint(); }); });
  f.querySelectorAll('[data-device]').forEach(function (b) { b.addEventListener('click', function () { device = b.getAttribute('data-device'); f.querySelectorAll('[data-device]').forEach(function (x) { x.classList.toggle('on', x === b); }); paint(); }); });
  document.getElementById('sbFile').addEventListener('change', function () { if (this.files[0]) { picked = URL.createObjectURL(this.files[0]); set('image_source', 'upload'); paint(); } });
  f.addEventListener('input', paint); f.addEventListener('change', paint); paint();
})();
</script>
