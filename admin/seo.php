<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('marketing');

$tab = in_array(get('tab'), ['general', 'tracking', 'catalog', 'robots'], true) ? get('tab') : 'general';
$site = rtrim((string) cfg('app.url'), '/');

if (is_post()) {
    $action = (string) post('action');

    if ($action === 'general') {
        save_settings(['seo_title', 'seo_description', 'seo_keywords']);
        if (!empty($_FILES['og_image']['name'])) {
            try {
                Settings::set('og_image', store_upload($_FILES['og_image'], 'brand'));
            } catch (RuntimeException $ex) {
                flash(e($ex->getMessage()), 'error');
                redirect('seo.php?tab=general');
            }
        } elseif (isset($_POST['remove_og_image'])) {
            Settings::set('og_image', '');
        }
        audit('seo_updated', 'settings', 'general');
        flash('Search appearance saved.');
        redirect('seo.php?tab=general');
    }
    if ($action === 'tracking') {
        $errors = [];
        $ga = strtoupper((string) post('ga4_id'));
        $gtm = strtoupper((string) post('gtm_id'));
        $px = (string) post('meta_pixel_id');
        if ($ga !== '' && !preg_match('/^G-[A-Z0-9]{4,}$/', $ga)) { $errors[] = 'The GA4 ID should look like G-XXXXXXXXXX.'; }
        if ($gtm !== '' && !preg_match('/^GTM-[A-Z0-9]{4,}$/', $gtm)) { $errors[] = 'The Tag Manager ID should look like GTM-XXXXXXX.'; }
        if ($px !== '' && !preg_match('/^\d{8,20}$/', $px)) { $errors[] = 'The Meta Pixel ID should be digits only.'; }
        $clarity = strtolower((string) post('clarity_id'));
        if ($clarity !== '' && !preg_match('/^[a-z0-9]{8,14}$/', $clarity)) { $errors[] = 'The Clarity project ID is about 10 letters and digits, for example abcd1234ef.'; }
        if ($errors) {
            flash(implode(' ', $errors), 'error');
            redirect('seo.php?tab=tracking');
        }
        Settings::set('ga4_id', $ga);
        Settings::set('gtm_id', $gtm);
        Settings::set('meta_pixel_id', $px);
        Settings::set('clarity_id', $clarity);
        // Accept either the bare code or a pasted <meta ... content="..."> tag
        foreach (['gsc_verification', 'bing_verification', 'fb_domain_verification'] as $k) {
            $v = (string) post($k);
            if (preg_match('/content="([^"]+)"/', $v, $m)) {
                $v = $m[1];
            }
            Settings::set($k, preg_replace('/[^A-Za-z0-9_\-=]/', '', $v));
        }
        audit('seo_updated', 'settings', 'tracking');
        flash('Tracking and verification saved.');
        redirect('seo.php?tab=tracking');
    }
    if ($action === 'catalog') {
        $n = 0;
        foreach (['p' => 'products', 'c' => 'categories'] as $prefix => $table) {
            foreach ((array) ($_POST['meta_title'][$prefix] ?? []) as $id => $title) {
                $desc = (string) ($_POST['meta_description'][$prefix][$id] ?? '');
                $n += db_update($table, ['meta_title' => mb_substr(trim((string) $title), 0, 190) ?: null, 'meta_description' => mb_substr(trim($desc), 0, 320) ?: null], 'id = ?', [(int) $id]);
            }
        }
        audit('seo_updated', 'settings', 'catalog', ['changed' => $n]);
        flash('Meta titles and descriptions saved' . ($n ? ' (' . $n . ' changed).' : '.'));
        redirect('seo.php?tab=catalog');
    }
    if ($action === 'robots') {
        save_settings(['robots_extra']);
        audit('seo_updated', 'settings', 'robots');
        flash('Robots rules saved.');
        redirect('seo.php?tab=robots');
    }
    redirect('seo.php');
}

layout_start('SEO', 'seo.php', [
    'subtitle' => 'How the store appears in Google and when links are shared. Tags are added on the server for every page, so crawlers see them without running JavaScript.',
    'actions' => '<a class="btn" href="' . e($site) . '/sitemap.xml" target="_blank">' . icon('external', 16) . ' Sitemap</a>',
]);
echo tabs(['general' => 'General', 'tracking' => 'Tracking & verification', 'catalog' => 'Products & categories', 'robots' => 'Robots & sitemap'], $tab);

if ($tab === 'general'):
    $title = (string) Settings::get('seo_title', '');
    $desc = (string) Settings::get('seo_description', '');
    $og = (string) Settings::get('og_image', '');
?>
<style>
.serp { border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; background: #fff; font-family: Arial, sans-serif; }
.serp .u { color: #202124; font-size: 13px; } .serp .t { color: #1a0dab; font-size: 19px; line-height: 1.3; margin: 4px 0 3px; word-break: break-word; } .serp .d { color: #4d5156; font-size: 13.5px; line-height: 1.5; }
.count { float: right; font-weight: 500; color: var(--muted); }
</style>
<div class="grid g-3-2">
  <form method="post" enctype="multipart/form-data" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="general">
    <div class="card-head"><div><h3>Home page and defaults</h3><p>Used for the home page and as the fallback for pages without their own title or description.</p></div></div>
    <label class="field"><span>Title <span class="count"><b id="cTitle">0</b> / 60</span></span>
      <input type="text" name="seo_title" id="f_seo_title" value="<?= e($title) ?>" maxlength="120" data-count="#cTitle">
      <small class="help">Lead with the brand and the main things you sell. Google shows about 60 characters.</small></label>
    <label class="field mt"><span>Description <span class="count"><b id="cDesc">0</b> / 160</span></span>
      <textarea name="seo_description" id="f_seo_description" rows="3" maxlength="320" data-count="#cDesc"><?= e($desc) ?></textarea>
      <small class="help">One or two sentences that make someone want to click. About 160 characters are shown.</small></label>
    <div class="mt"><?= field('seo_keywords', 'Keywords', Settings::get('seo_keywords', ''), ['help' => 'Comma-separated. Google ignores these; some other search engines still read them.']) ?></div>
    <label class="field mt"><span>Sharing image</span>
      <input type="file" name="og_image" accept="image/jpeg,image/png,image/webp" data-preview="#ogPreview">
      <small class="help">Shown when the home page is shared on WhatsApp, Instagram or Facebook. 1200×630 px works best. Product pages use the product photo.</small>
      <div id="ogPreview"></div></label>
    <?php if ($og): ?>
      <div class="row mt"><img src="<?= e(upload_url($og)) ?>" alt="" style="width:160px;border-radius:10px;border:1px solid var(--line)"><label class="check"><input type="checkbox" name="remove_og_image" value="1"> Remove and use the logo instead</label></div>
    <?php endif; ?>
    <div class="form-actions"><button class="btn btn-primary">Save</button></div>
  </form>
  <div class="stack">
    <div class="card">
      <div class="card-head"><h3>Google result preview</h3></div>
      <div class="serp">
        <div class="u"><?= e(preg_replace('#^https?://#', '', $site)) ?></div>
        <div class="t" id="serpTitle"></div>
        <div class="d" id="serpDesc"></div>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><h3>Added to every page automatically</h3></div>
      <ul class="list">
        <li><span>Page title and meta description</span><?= badge('On', 'green') ?></li>
        <li><span>Canonical URL and robots directive</span><?= badge('On', 'green') ?></li>
        <li><span>Open Graph and Twitter sharing tags</span><?= badge('On', 'green') ?></li>
        <li><span>Product structured data with price, stock and rating</span><?= badge('On', 'green') ?></li>
        <li><span>Organization, site search and breadcrumb structured data</span><?= badge('On', 'green') ?></li>
        <li><span>Cart, checkout and account pages kept out of search</span><?= badge('On', 'green') ?></li>
      </ul>
    </div>
  </div>
</div>
<script>
(function () {
  var t = document.getElementById('f_seo_title'), d = document.getElementById('f_seo_description');
  function cut(s, n) { return s.length > n ? s.slice(0, n - 1).trim() + '…' : s; }
  function draw() {
    document.getElementById('serpTitle').textContent = cut(t.value || 'Your page title', 60);
    document.getElementById('serpDesc').textContent = cut(d.value || 'Your description appears here.', 160);
  }
  t.addEventListener('input', draw); d.addEventListener('input', draw); draw();
})();
</script>

<?php elseif ($tab === 'tracking'): ?>
<form method="post" class="card" style="max-width:860px">
  <?= csrf_field() ?><input type="hidden" name="action" value="tracking">
  <div class="card-head"><div><h3>Analytics and ad pixels</h3><p>Paste the ID only. The store adds the correct script to every page.</p></div></div>
  <div class="form-grid">
    <?= field('ga4_id', 'Google Analytics 4 measurement ID', Settings::get('ga4_id', ''), ['placeholder' => 'G-XXXXXXXXXX', 'attrs' => ['class' => 'mono']]) ?>
    <?= field('gtm_id', 'Google Tag Manager container ID', Settings::get('gtm_id', ''), ['placeholder' => 'GTM-XXXXXXX', 'attrs' => ['class' => 'mono'], 'help' => 'When Tag Manager is filled in, the store loads only Tag Manager and Google Analytics runs inside it (no double counting).']) ?>
    <?= field('clarity_id', 'Microsoft Clarity project ID', Settings::get('clarity_id', ''), ['placeholder' => 'abcd1234ef', 'attrs' => ['class' => 'mono'], 'help' => 'Clarity → Settings → Overview → Project ID. Gives heatmaps and session recordings.']) ?>
    <?= field('meta_pixel_id', 'Meta (Facebook / Instagram) Pixel ID', Settings::get('meta_pixel_id', ''), ['placeholder' => '123456789012345', 'attrs' => ['class' => 'mono']]) ?>
  </div>
  <div class="card-head mt"><div><h3>Site verification</h3><p>Prove ownership to Google Search Console and Meta. Paste the code or the whole meta tag.</p></div></div>
  <div class="form-grid">
    <?= field('gsc_verification', 'Google Search Console code', Settings::get('gsc_verification', ''), ['attrs' => ['class' => 'mono'], 'help' => 'Search Console → Add property → HTML tag.']) ?>
    <?= field('bing_verification', 'Bing Webmaster Tools code', Settings::get('bing_verification', ''), ['attrs' => ['class' => 'mono'], 'help' => 'Bing Webmaster → Add site → HTML meta tag (msvalidate.01).']) ?>
    <?= field('fb_domain_verification', 'Meta domain verification code', Settings::get('fb_domain_verification', ''), ['attrs' => ['class' => 'mono'], 'help' => 'Meta Business settings → Brand safety → Domains.']) ?>
  </div>
  <div class="form-actions"><button class="btn btn-primary">Save</button><span class="muted">Other scripts can be added in <a href="code.php">Custom code</a>.</span></div>
</form>

<?php elseif ($tab === 'catalog'):
    $products = db_all('SELECT id, name, slug, short_desc, meta_title, meta_description, active FROM products ORDER BY active DESC, name');
    $categories = db_all('SELECT id, name, slug, description, meta_title, meta_description FROM categories ORDER BY sort, name');
    $missing = count(array_filter($products, fn($p) => !$p['meta_title'] || !$p['meta_description'])) + count(array_filter($categories, fn($c) => !$c['meta_title'] || !$c['meta_description']));
?>
<style>.seo-missing td:first-child { box-shadow: inset 3px 0 0 var(--amber); } .t td textarea { min-height: 54px; height: 54px; font-size: 13px; }</style>
<div class="note mb"><?= $missing ? '<b>' . $missing . '</b> item' . ($missing === 1 ? ' is' : 's are') . ' using the automatic title and description (marked with an amber edge).' : 'Every product and category has its own title and description.' ?> When a field is empty, the product name or short description is used, so nothing is ever blank.</div>
<form method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="catalog">
  <div class="card flush mb">
    <div class="card-head" style="padding-bottom:14px"><h3>Categories</h3></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th style="width:22%">Category</th><th style="width:32%">Meta title</th><th>Meta description</th></tr></thead>
      <tbody>
      <?php foreach ($categories as $c): ?>
        <tr class="<?= !$c['meta_title'] || !$c['meta_description'] ? 'seo-missing' : '' ?>">
          <td><b><?= e($c['name']) ?></b><small class="mono">/shop/<?= e($c['slug']) ?></small></td>
          <td><input type="text" name="meta_title[c][<?= (int) $c['id'] ?>]" value="<?= e((string) $c['meta_title']) ?>" maxlength="190" placeholder="<?= e($c['name'] . ' for Women') ?>" aria-label="Meta title for <?= e($c['name']) ?>"></td>
          <td><textarea name="meta_description[c][<?= (int) $c['id'] ?>]" maxlength="320" placeholder="<?= e((string) $c['description']) ?>" aria-label="Meta description for <?= e($c['name']) ?>"><?= e((string) $c['meta_description']) ?></textarea></td>
        </tr>
      <?php endforeach; if (!$categories): ?><tr><td colspan="3" class="c muted" style="padding:30px">No categories yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card flush">
    <div class="card-head" style="padding-bottom:14px"><h3>Products</h3></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th style="width:22%">Product</th><th style="width:32%">Meta title</th><th>Meta description</th></tr></thead>
      <tbody>
      <?php foreach ($products as $p): ?>
        <tr class="<?= !$p['meta_title'] || !$p['meta_description'] ? 'seo-missing' : '' ?>">
          <td><b><?= e($p['name']) ?></b><small class="mono">/product/<?= e($p['slug']) ?></small><?= $p['active'] ? '' : badge('Hidden', 'grey') ?></td>
          <td><input type="text" name="meta_title[p][<?= (int) $p['id'] ?>]" value="<?= e((string) $p['meta_title']) ?>" maxlength="190" placeholder="<?= e($p['name']) ?>" aria-label="Meta title for <?= e($p['name']) ?>"></td>
          <td><textarea name="meta_description[p][<?= (int) $p['id'] ?>]" maxlength="320" placeholder="<?= e((string) $p['short_desc']) ?>" aria-label="Meta description for <?= e($p['name']) ?>"><?= e((string) $p['meta_description']) ?></textarea></td>
        </tr>
      <?php endforeach; if (!$products): ?><tr><td colspan="3" class="c muted" style="padding:30px">No products yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary">Save all</button><span class="muted" style="align-self:center">" | SHE IGNITES" is added to every title automatically.</span></div>
</form>

<?php else:
    $urls = 4 + (int) db_val('SELECT COUNT(*) FROM categories WHERE active = 1') + (int) db_val('SELECT COUNT(*) FROM products WHERE active = 1') + (int) db_val('SELECT COUNT(*) FROM pages WHERE active = 1');
?>
<div class="grid g2">
  <div class="card">
    <div class="card-head"><div><h3>Sitemap</h3><p>Generated live from your catalogue, so new products are picked up automatically.</p></div></div>
    <dl class="dl">
      <dt>Sitemap URL</dt><dd><a href="<?= e($site) ?>/sitemap.xml" target="_blank" class="mono"><?= e($site) ?>/sitemap.xml</a> <button type="button" class="link-btn" data-copy="<?= e($site) ?>/sitemap.xml"><?= icon('copy', 14) ?></button></dd>
      <dt>URLs listed</dt><dd><?= number_format($urls) ?> (home, shop, categories, products, policies)</dd>
      <dt>Robots file</dt><dd><a href="<?= e($site) ?>/robots.txt" target="_blank" class="mono"><?= e($site) ?>/robots.txt</a></dd>
      <dt>Indexing</dt><dd><?= Settings::bool('maintenance_mode') ? badge('Blocked — maintenance mode is on', 'red') : badge('Open to search engines', 'green') ?></dd>
    </dl>
    <p class="note mt">After launch, submit the sitemap URL in Google Search Console → Sitemaps.</p>
  </div>
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="robots">
    <div class="card-head"><div><h3>Extra robots.txt rules</h3><p>Admin, API, cart, checkout and account paths are already disallowed.</p></div></div>
    <?= textarea_field('robots_extra', 'Additional lines', Settings::get('robots_extra', ''), ['rows' => 8, 'mono' => true, 'placeholder' => "Disallow: /some-path\nUser-agent: GPTBot\nDisallow: /", 'help' => 'Added to the end of the default rules. Leave empty if unsure.']) ?>
    <div class="form-actions"><button class="btn btn-primary">Save</button></div>
  </form>
</div>
<?php endif; ?>
<?php layout_end();
