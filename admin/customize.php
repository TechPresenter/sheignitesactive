<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('storefront');

$tab = in_array(get('tab'), ['design', 'brand'], true) ? get('tab') : 'design';
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';

if (is_post()) {
    $action = (string) post('action');

    if ($action === 'style') {
        $style = (string) post('style');
        if (isset(Storefront::STYLES[$style])) {
            Settings::set('storefront_style', $style);
            audit('storefront_style_updated', 'settings', $style);
            flash('The storefront now uses the ' . Storefront::STYLES[$style][0] . ' design.');
        }
        redirect('customize.php?tab=design');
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
    'subtitle' => 'Choose the overall design and keep the logo and social profiles up to date. Changes show on the storefront straight away.',
    'actions' => '<a class="btn" href="' . e($base) . '" target="_blank">' . icon('external', 16) . ' Preview storefront</a> <a class="btn btn-primary" href="builder.php">' . icon('brush', 16) . ' Open the Designer</a>',
]);
echo tabs(['design' => 'Design', 'brand' => 'Brand & social'], $tab);

if ($tab === 'design'):
    $style = Storefront::style();
    $looks = [
        'studio' => '<rect width="240" height="150" fill="#f3f4f6"/><rect width="240" height="8" fill="#111"/><rect y="8" width="240" height="20" fill="#fff"/><rect x="24" y="14" width="34" height="8" rx="2" fill="#ca2329"/><rect x="84" y="13" width="72" height="10" rx="1" fill="#fff" stroke="#ca2329" stroke-width="1.5"/><rect x="138" y="13" width="18" height="10" fill="#ca2329"/><circle cx="194" cy="18" r="3" fill="#bbb"/><circle cx="206" cy="18" r="3" fill="#bbb"/><rect x="20" y="29" width="200" height="11" fill="#fff"/><rect x="26" y="33" width="20" height="3" fill="#333"/><rect x="24" y="38" width="24" height="2" fill="#ca2329"/><rect x="54" y="33" width="20" height="3" fill="#bbb"/><rect x="82" y="33" width="20" height="3" fill="#bbb"/><rect x="110" y="33" width="20" height="3" fill="#bbb"/><rect x="20" y="40" width="200" height="58" fill="#151515"/><rect x="130" y="40" width="90" height="58" fill="#c9c6c5"/><rect x="30" y="56" width="70" height="9" fill="#fff"/><rect x="30" y="74" width="34" height="9" fill="#ca2329"/><rect x="20" y="98" width="200" height="52" fill="#fff"/><rect x="28" y="106" width="42" height="44" fill="#ddd"/><rect x="75" y="106" width="42" height="44" fill="#ddd"/><rect x="122" y="106" width="42" height="44" fill="#ddd"/><rect x="169" y="106" width="42" height="44" fill="#ddd"/>',
        'market' => '<rect width="240" height="150" fill="#fff"/><rect width="240" height="8" fill="#ca2329"/><rect x="12" y="14" width="46" height="8" rx="4" fill="#ca2329"/><rect x="70" y="16" width="90" height="4" rx="2" fill="#ccc"/><circle cx="210" cy="18" r="4" fill="#bbb"/><circle cx="224" cy="18" r="4" fill="#bbb"/><rect x="0" y="28" width="240" height="44" fill="#f2dfd6"/><rect x="12" y="80" width="68" height="28" rx="5" fill="#eee"/><rect x="86" y="80" width="68" height="28" rx="5" fill="#eee"/><rect x="160" y="80" width="68" height="28" rx="5" fill="#eee"/><rect x="12" y="116" width="40" height="34" rx="5" fill="#ddd"/><rect x="56" y="116" width="40" height="34" rx="5" fill="#ddd"/><rect x="100" y="116" width="40" height="34" rx="5" fill="#ddd"/><rect x="144" y="116" width="40" height="34" rx="5" fill="#ddd"/><rect x="188" y="116" width="40" height="34" rx="5" fill="#ddd"/>',
    ];
?>
<style>
  .dz-links { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
  .looks { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; max-width: 860px; }
  .looks > .card { margin: 0; }
  .look > svg { display: block; width: 100%; height: auto; border-radius: 8px; border: 1px solid var(--line, #e5e7eb); }
  .look h3 { margin: 14px 0 4px; } .look p { margin: 0 0 14px; min-height: 60px; }
</style>
<div class="looks">
  <?php foreach (Storefront::STYLES as $key => [$name, $about]): ?>
    <form method="post" class="card look">
      <?= csrf_field() ?><input type="hidden" name="action" value="style"><input type="hidden" name="style" value="<?= e($key) ?>">
      <svg viewBox="0 0 240 150" aria-hidden="true"><?= $looks[$key] ?></svg>
      <h3><?= e($name) ?></h3>
      <p class="muted"><?= e($about) ?></p>
      <?php if ($key === $style): ?><span class="btn" aria-current="true"><?= icon('check', 16) ?> In use</span><?php else: ?><button class="btn btn-primary">Use this design</button><?php endif; ?>
    </form>
  <?php endforeach; ?>
</div>
<p class="muted mt">Products, colours and text stay the same in both. Each design remembers its own section order.</p>
<h3 class="mt">Edit sections, colours and text</h3>
<p class="muted">Every page is edited in the Designer with a live preview.</p>
<div class="dz-links">
  <?php foreach (['home' => 'Home page', 'header' => 'Header', 'menu' => 'Menu', 'footer' => 'Footer', 'product' => 'Product page', 'offers' => 'Offer bars and coupons', 'popups' => 'Popups', 'emails' => 'Emails', 'site' => 'Colours and fonts'] as $doc => $label): ?><a class="btn" href="builder.php?page=<?= e($doc) ?>"><?= e($label) ?></a><?php endforeach; ?>
</div>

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
