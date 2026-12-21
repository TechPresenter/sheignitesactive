<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('storefront');

$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';

if (is_post()) {
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'toggle' && $id) {
        dbq('UPDATE pages SET active = 1 - active, updated_at = NOW() WHERE id = ?', [$id]);
        audit('page_toggled', 'page', $id);
        flash('Page visibility updated.');
        redirect('pages.php');
    }
    if ($action === 'delete' && $id) {
        $old = db_row('SELECT * FROM pages WHERE id = ?', [$id]);
        $slug = $old['slug'] ?? null;
        if ($old && Upgrade::ready()) {
            Upgrade::archive($old, (string) $me['name']);
        }
        dbq('DELETE FROM pages WHERE id = ?', [$id]);
        audit('page_deleted', 'page', $id, ['slug' => $slug]);
        flash('Page deleted.');
        redirect('pages.php');
    }
    if ($action === 'save') {
        $back = $id ? 'pages.php?edit=' . $id : 'pages.php?new=1';
        $title = mb_substr((string) post('title'), 0, 190);
        $slug = slugify((string) post('slug') ?: $title);
        if ($title === '') {
            flash('Give the page a title.', 'error');
            redirect($back);
        }
        if (db_val('SELECT id FROM pages WHERE slug = ? AND id <> ?', [$slug, $id])) {
            flash('Another page already uses the address "' . e($slug) . '".', 'error');
            redirect($back);
        }
        $data = ['slug' => mb_substr($slug, 0, 80), 'title' => $title, 'body' => (string) ($_POST['body'] ?? ''), 'show_footer' => isset($_POST['show_footer']) ? 1 : 0, 'sort' => (int) post('sort'), 'active' => isset($_POST['active']) ? 1 : 0, 'updated_at' => now()];
        $old = $id ? db_row('SELECT * FROM pages WHERE id = ?', [$id]) : null;
        $newText = $old && Upgrade::ready() && ($old['title'] !== $title || str_replace("\r\n", "\n", trim((string) $old['body'])) !== str_replace("\r\n", "\n", trim($data['body'])));
        if (Upgrade::ready()) {
            $date = DateTime::createFromFormat('!Y-m-d', (string) post('effective_from'));
            $data['effective_from'] = $date ? $date->format('Y-m-d') : ($newText || !$old ? date('Y-m-d') : $old['effective_from']);
        }
        if ($id) {
            if ($newText) {
                Upgrade::archive($old, (string) $me['name']);
                $data['version'] = (int) $old['version'] + 1;
            }
            db_update('pages', $data, 'id = ?', [$id]);
            audit('page_updated', 'page', $id, ['slug' => $data['slug']] + ($newText ? ['version' => $data['version']] : []));
            flash($newText ? 'Saved as version ' . $data['version'] . '. The earlier text is kept in the history.' : 'Page saved.');
        } else {
            $id = db_insert('pages', $data);
            audit('page_created', 'page', $id, ['slug' => $data['slug']]);
            flash('Page created.');
        }
        redirect('pages.php?edit=' . $id);
    }
    redirect('pages.php');
}

$editId = (int) get('edit');
$p = $editId ? db_row('SELECT * FROM pages WHERE id = ?', [$editId]) : null;
$isNew = !$p && get('new') === '1';
if ($isNew) {
    $p = ['id' => 0, 'slug' => '', 'title' => '', 'body' => "<p>Write the page here.</p>\n<h3>Section heading</h3>\n<p>…</p>", 'show_footer' => 1, 'sort' => (int) db_val('SELECT COALESCE(MAX(sort), 0) + 1 FROM pages'), 'active' => 1, 'updated_at' => null, 'effective_from' => date('Y-m-d'), 'version' => 1];
}
$history = $p && !$isNew && Upgrade::ready() ? db_all('SELECT * FROM page_versions WHERE page_id = ? ORDER BY id DESC LIMIT 30', [$p['id']]) : [];
$oldVersion = (int) get('version') ? (array_column($history, null, 'id')[(int) get('version')] ?? null) : null;

$tokens = [
    'store_email' => 'Support email', 'store_phone' => 'Support phone', 'store_whatsapp' => 'WhatsApp number', 'store_address' => 'Business address',
    'legal_name' => 'Legal business name', 'gstin' => 'GSTIN', 'grievance_officer' => 'Grievance officer', 'site_url' => 'Website address',
    'return_window_days' => 'Return window (days)', 'free_shipping_min' => 'Free-shipping threshold', 'processing_days' => 'Processing time', 'delivery_days' => 'Delivery estimate',
    'refund_days' => 'Refund started within', 'contact_options' => 'Contact details, in a sentence', 'contact_lines' => 'Contact details, as lines', 'free_shipping_text' => 'Shipping fee and free-shipping rule', 'return_shipping_text' => 'Return shipping rule',
];

layout_start($p ? ($isNew ? 'New page' : 'Edit page') : 'Pages & policies', 'pages.php', [
    'subtitle' => $p ? ($isNew ? 'A content page linked from the footer.' : e($p['title'])) : 'Policy and information pages linked from the storefront footer and checkout.',
    'actions' => $p
        ? '<a class="btn" href="pages.php">' . icon('x', 16) . ' Back to pages</a>' . (!$isNew ? '<a class="btn" href="' . e($base . 'pages/' . $p['slug']) . '" target="_blank">' . icon('external', 16) . ' View on site</a>' : '')
        : '<a class="btn btn-primary" href="pages.php?new=1">' . icon('plus', 16) . ' New page</a>',
]);

if ($p): ?>
<div class="grid g-2-1">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
    <div class="form-grid">
      <?= field('title', 'Title', $p['title'], ['required' => true]) ?>
      <?= field('slug', 'Address', $p['slug'], ['prefix' => '/pages/', 'attrs' => ['class' => 'mono', 'data-slug-from' => '#f_title'], 'help' => 'Lowercase letters, numbers and dashes. Changing it breaks existing links.']) ?>
    </div>
    <div class="mt"><?= textarea_field('body', 'Content (HTML)', $p['body'], ['rows' => 24, 'mono' => true, 'help' => 'Use <code>&lt;h3&gt;</code> for section headings, <code>&lt;p&gt;</code> for paragraphs and <code>&lt;ul&gt;&lt;li&gt;</code> for lists.']) ?></div>
    <div class="form-grid mt">
      <?= field('sort', 'Order in the footer', $p['sort'], ['type' => 'number']) ?>
      <?= field('effective_from', 'Effective from', $p['effective_from'] ?? '', ['type' => 'date', 'help' => 'Shown on the page. Set the new date whenever you change a policy. Now version ' . (int) ($p['version'] ?? 1) . '.']) ?>
    </div>
    <div class="grid g2 mt">
      <div><?= toggle_field('active', 'Published', (bool) $p['active'], 'Unpublished pages return "not found".') ?></div>
      <div><?= toggle_field('show_footer', 'Link in the footer', (bool) $p['show_footer'], 'Lists this page under Policies.') ?></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary"><?= $isNew ? 'Create page' : 'Save page' ?></button><?php if (!$isNew): ?><span class="muted">Last updated <?= e(dt($p['updated_at'])) ?></span><?php endif; ?></div>
  </form>
  <div class="stack">
    <?php if ($history): ?>
      <div class="card">
        <div class="card-head"><div><h3>Earlier versions</h3><p>What this page said before, and who replaced it.</p></div></div>
        <ul class="list">
          <?php foreach ($history as $h): ?>
            <li><span><b>Version <?= (int) $h['version'] ?></b><?= $h['effective_from'] ? ' · from ' . dt($h['effective_from'], 'd M Y') : '' ?><br><small class="muted">Replaced <?= dt($h['replaced_at']) ?> by <?= e((string) $h['replaced_by']) ?></small></span><a class="btn btn-sm" href="pages.php?edit=<?= (int) $p['id'] ?>&amp;version=<?= (int) $h['id'] ?>#old">View</a></li>
          <?php endforeach; ?>
        </ul>
        <?php if ($oldVersion): ?><div class="mt" id="old"><?= textarea_field('old_text', 'Text of version ' . (int) $oldVersion['version'], $oldVersion['body'], ['rows' => 14, 'mono' => true, 'help' => 'To go back to it, copy this into Content and save.']) ?></div><?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="note warn"><b>Working draft.</b> The policies were prepared from the client's draft and still need review by an Indian e-commerce lawyer and a GST accountant before the store goes live.</div>
    <div class="card">
      <div class="card-head"><div><h3>Tokens</h3><p>Filled in from Settings when the page is shown, so contact details update everywhere at once.</p></div></div>
      <ul class="list">
        <?php foreach ($tokens as $tk => $label): ?>
          <li><span><?= e($label) ?></span><button type="button" class="chip mono" data-copy="{{<?= $tk ?>}}">{{<?= $tk ?>}}</button></li>
        <?php endforeach; ?>
      </ul>
      <small class="help">Click to copy. Empty contact details show as "(to be updated)" until they are added in <a href="settings.php">Settings</a>.</small>
    </div>
  </div>
</div>

<?php else:
    $rows = db_all('SELECT * FROM pages ORDER BY sort, title');
    $pendingContact = !Settings::get('store_email') || !Settings::get('store_phone');
?>
<div class="note warn mb"><b>Working draft.</b> These policies are pending legal and tax review. <?= $pendingContact ? 'Support email and phone are not set yet, so they show as "(to be updated)" on the site. <a href="settings.php">Add them in Settings</a>.' : '' ?></div>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Page</th><th>Address</th><th class="c">Order</th><th>Footer</th><th>Status</th><th>Effective from</th><th>Updated</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="pages.php?edit=<?= (int) $r['id'] ?>"><b><?= e($r['title']) ?></b></a><small><?= number_format(str_word_count(strip_tags((string) $r['body']))) ?> words</small></td>
        <td class="mono">/pages/<?= e($r['slug']) ?></td>
        <td class="c"><?= (int) $r['sort'] ?></td>
        <td><?= $r['show_footer'] ? badge('Linked', 'blue') : badge('Not linked', 'grey') ?></td>
        <td><?= $r['active'] ? badge('Published', 'green') : badge('Hidden', 'grey') ?></td>
        <td class="nowrap"><?= !empty($r['effective_from']) ? dt($r['effective_from'], 'd M Y') : '—' ?><small>Version <?= (int) ($r['version'] ?? 1) ?></small></td>
        <td class="nowrap muted"><?= e(ago($r['updated_at'])) ?></td>
        <td><div class="actions">
          <a class="btn btn-sm" href="pages.php?edit=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a>
          <a class="btn btn-sm" href="<?= e($base . 'pages/' . $r['slug']) ?>" target="_blank" aria-label="View on site"><?= icon('external', 14) ?></a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm"><?= $r['active'] ? 'Hide' : 'Publish' ?></button></form>
          <form method="post" data-confirm="Delete the page &quot;<?= e($r['title']) ?>&quot;? Links to it will stop working."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash', 14) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="8" class="c muted" style="padding:40px">No pages yet. Create your privacy, returns and shipping policies here.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
<?php layout_end();
