<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('system');

if (is_post()) {
    foreach (['custom_css', 'custom_head', 'custom_body'] as $k) {
        Settings::set($k, mb_substr(trim((string) ($_POST[$k] ?? '')), 0, 60000));
    }
    audit('custom_code_updated', 'settings', '', [
        'css' => strlen((string) ($_POST['custom_css'] ?? '')), 'head' => strlen((string) ($_POST['custom_head'] ?? '')), 'body' => strlen((string) ($_POST['custom_body'] ?? '')),
    ]);
    flash('Custom code saved. It is live on the storefront now.');
    redirect('code.php');
}

$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
$inUse = array_filter(['custom_css' => Settings::get('custom_css'), 'custom_head' => Settings::get('custom_head'), 'custom_body' => Settings::get('custom_body')]);

layout_start('Custom code', 'code.php', [
    'subtitle' => 'Add your own CSS and scripts to every storefront page, without touching the theme files.',
    'actions' => '<a class="btn" href="' . e($base) . '" target="_blank">' . icon('external', 16) . ' Open storefront</a>',
]);
?>
<div class="note warn mb"><?= icon('alert', 16) ?> <b>Only paste code you trust.</b> Scripts added here run on every storefront page, including checkout, and can read what shoppers type. A broken script can stop the store from loading — if that happens, come back here and remove it. The admin panel is never affected.</div>
<form method="post">
  <?= csrf_field() ?>
  <div class="card">
    <div class="card-head"><div><h3>Custom CSS</h3><p>Loaded after the theme, inside a <code>&lt;style&gt;</code> tag in the page head. Write plain CSS without the tag.</p></div><?= isset($inUse['custom_css']) ? badge('In use', 'green') : badge('Empty', 'grey') ?></div>
    <?= textarea_field('custom_css', 'CSS', Settings::get('custom_css', ''), ['rows' => 10, 'mono' => true, 'placeholder' => "/* Example: slightly larger product titles */\n.product-card h3 { font-size: 1.05rem; }"]) ?>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Head code</h3><p>Inserted just before <code>&lt;/head&gt;</code>. For verification tags, fonts and scripts that must load early.</p></div><?= isset($inUse['custom_head']) ? badge('In use', 'green') : badge('Empty', 'grey') ?></div>
    <?= textarea_field('custom_head', 'HTML for the head', Settings::get('custom_head', ''), ['rows' => 8, 'mono' => true, 'placeholder' => '<!-- Example: Microsoft Clarity, Hotjar or a meta tag -->', 'help' => 'Google Analytics, Tag Manager and Meta Pixel do not belong here. Add their IDs in <a href="seo.php?tab=tracking">SEO → Tracking</a> instead.']) ?>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Body code</h3><p>Inserted just before <code>&lt;/body&gt;</code>. For chat widgets and scripts that can load last.</p></div><?= isset($inUse['custom_body']) ? badge('In use', 'green') : badge('Empty', 'grey') ?></div>
    <?= textarea_field('custom_body', 'HTML for the end of the body', Settings::get('custom_body', ''), ['rows' => 8, 'mono' => true, 'placeholder' => '<script>/* your script */</script>']) ?>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary" data-confirm="Publish this code to the live storefront?">Save and publish</button><span class="muted" style="align-self:center">Every change is recorded in the <a href="audit.php">activity log</a>.</span></div>
</form>
<?php layout_end();
