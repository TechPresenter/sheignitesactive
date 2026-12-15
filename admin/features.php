<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('storefront');

$groups = [
    'Shopping'   => ['Checkout and browsing options for shoppers.', ['feature_guest_checkout', 'feature_wishlist', 'feature_coupons', 'cod_enabled']],
    'Engagement' => ['Ways to hear from customers and stay in touch.', ['feature_reviews', 'reviews_auto_approve', 'feature_newsletter', 'feature_whatsapp_button', 'chat_enabled']],
    'Operations' => ['Switches that affect the whole store. Change these with care.', ['international_enabled', 'maintenance_mode']],
];
// Any feature added later lands in Operations rather than disappearing from this page
$placed = array_merge(...array_map(fn($g) => $g[1], array_values($groups)));
foreach (array_keys(Storefront::FEATURES) as $key) {
    if (!in_array($key, $placed, true)) {
        $groups['Operations'][1][] = $key;
    }
}

if (is_post()) {
    $keys = array_keys(Storefront::FEATURES);
    $before = [];
    foreach ($keys as $k) {
        $before[$k] = Settings::bool($k, Storefront::FEATURES[$k][2] === '1');
    }
    save_settings(array_merge($keys, ['maintenance_message']), [], $keys);
    $changed = [];
    foreach ($keys as $k) {
        if ($before[$k] !== isset($_POST[$k])) {
            $changed[$k] = isset($_POST[$k]) ? 'on' : 'off';
        }
    }
    audit('features_updated', 'settings', '', $changed);
    flash($changed ? count($changed) . ' feature' . (count($changed) === 1 ? '' : 's') . ' updated.' : 'No changes to save.');
    redirect('features.php');
}

$notes = [];
if (Settings::bool('chat_enabled') && !Settings::get('openai_api_key')) {
    $notes['chat_enabled'] = 'Switched on, but no OpenAI API key is saved, so the chat widget stays hidden. <a href="integrations.php?tab=ai">Add a key</a>.';
}
if (Settings::bool('feature_whatsapp_button', true) && !Settings::get('store_whatsapp')) {
    $notes['feature_whatsapp_button'] = 'Add the store WhatsApp number in <a href="settings.php">Settings</a> for the button to appear.';
}
if (Settings::bool('international_enabled')) {
    $notes['international_enabled'] = 'International shipping is on. Confirm courier, export paperwork, duties and payment setup before accepting orders from abroad.';
}
if (Settings::bool('maintenance_mode')) {
    $notes['maintenance_mode'] = 'The storefront is currently closed to shoppers and hidden from search engines.';
}

layout_start('Features', 'features.php', [
    'subtitle' => 'Switch parts of the storefront on or off. Changes apply immediately.',
]);
?>
<form method="post">
  <?= csrf_field() ?>
  <div class="grid g2">
  <?php foreach ($groups as $title => [$intro, $keys]): ?>
    <div class="card"<?= $title === 'Operations' ? ' style="grid-column:1 / -1"' : '' ?>>
      <div class="card-head"><div><h3><?= e($title) ?></h3><p><?= e($intro) ?></p></div></div>
      <?php foreach ($keys as $key):
          [$label, $help, $default] = Storefront::FEATURES[$key];
          $extra = isset($notes[$key]) ? '<br><span style="color:var(--amber)">' . $notes[$key] . '</span>' : '';
          echo toggle_field($key, $label, Settings::bool($key, $default === '1'), e($help) . $extra);
      endforeach; ?>
      <?php if ($title === 'Operations'): ?>
        <div class="mt"><?= textarea_field('maintenance_message', 'Maintenance message', Settings::get('maintenance_message', 'We are refreshing the store and will be back shortly.'), ['rows' => 2, 'help' => 'Shown to shoppers while maintenance mode is on. The admin panel stays available.']) ?></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="sticky-actions"><button class="btn btn-primary">Save features</button><span class="muted" style="align-self:center">Cash on delivery fees and limits are in <a href="shipping.php">Shipping</a>.</span></div>
</form>
<?php layout_end();
