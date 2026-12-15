<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('inventory');
$lowAt = (int) Settings::get('low_stock_threshold', 5);

/** Apply a stock change to one variant and journal it. */
function adjust_stock(int $variantId, int $newStock, string $reason, int $adminId): bool
{
    $v = db_row('SELECT id, product_id, stock FROM product_variants WHERE id = ?', [$variantId]);
    if (!$v || $newStock < 0 || (int) $v['stock'] === $newStock) {
        return false;
    }
    db_update('product_variants', ['stock' => $newStock], 'id = ?', [$variantId]);
    db_insert('stock_journal', ['product_id' => $v['product_id'], 'variant_id' => $variantId, 'delta' => $newStock - (int) $v['stock'], 'stock_after' => $newStock, 'reason' => mb_substr($reason, 0, 120) ?: 'Manual adjustment', 'admin_id' => $adminId, 'created_at' => now()]);
    dbq('UPDATE products SET stock = (SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = ?) WHERE id = ?', [$v['product_id'], $v['product_id']]);
    return true;
}

if (is_post()) {
    $action = (string) post('action');
    $n = 0;
    if ($action === 'save') {
        $reason = (string) post('reason') ?: 'Stock count';
        foreach ((array) ($_POST['stock'] ?? []) as $vid => $val) {
            if ($val !== '' && adjust_stock((int) $vid, (int) $val, $reason, (int) $me['id'])) {
                $n++;
            }
        }
        flash($n ? "$n variant" . ($n === 1 ? '' : 's') . ' updated.' : 'No stock values were changed.', $n ? 'success' : 'info');
    } elseif ($action === 'receive') {
        $add = max(0, (int) post('qty'));
        $reason = (string) post('reason') ?: 'Stock received';
        foreach (array_map('intval', (array) ($_POST['ids'] ?? [])) as $vid) {
            $cur = db_val('SELECT stock FROM product_variants WHERE id = ?', [$vid]);
            if ($cur !== null && $add > 0 && adjust_stock($vid, (int) $cur + $add, $reason, (int) $me['id'])) {
                $n++;
            }
        }
        flash($n ? "Added $add units to $n variant" . ($n === 1 ? '' : 's') . '.' : 'Select variants and enter a quantity to receive.', $n ? 'success' : 'warn');
    } elseif ($action === 'import' && (($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $_FILES['csv']['tmp_name'])
        || strtolower(pathinfo((string) $_FILES['csv']['name'], PATHINFO_EXTENSION)) !== 'csv' || (int) $_FILES['csv']['size'] > min(2097152, Security::uploadMaxBytes()))) {
        flash(($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ? Security::uploadError((int) ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE)) : 'Upload a .csv file of up to 2 MB (export the current sheet to get the right format).', 'error');
    } elseif ($action === 'import') {
        $fh = fopen($_FILES['csv']['tmp_name'], 'r');
        $header = array_map(fn($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\xEF\xBB\xBF")), fgetcsv($fh, 0, ',', '"', '') ?: []);
        $iSku = array_search('variant sku', $header, true);
        $iStock = array_search('stock', $header, true);
        if ($iSku === false || $iStock === false) {
            flash('The CSV needs the columns “Variant SKU” and “Stock”. Export the current sheet to get the right format.', 'error');
        } else {
            while (($row = fgetcsv($fh, 0, ',', '"', '')) !== false) {
                $vid = db_val('SELECT id FROM product_variants WHERE sku = ?', [trim((string) ($row[$iSku] ?? ''))]);
                if ($vid && is_numeric($row[$iStock] ?? null) && adjust_stock((int) $vid, (int) $row[$iStock], 'CSV import', (int) $me['id'])) {
                    $n++;
                }
            }
            flash("$n variant" . ($n === 1 ? '' : 's') . ' updated from the CSV.');
        }
        fclose($fh);
    }
    audit('inventory_' . $action, 'inventory', '', ['changed' => $n]);
    redirect(url_with([]));
}

$tab = get('tab', 'stock');
$where = ['1=1'];
$params = [];
if (($q = get('q')) !== '') {
    $where[] = '(p.name LIKE ? OR v.sku LIKE ? OR p.sku LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ((int) get('category') > 0) {
    $where[] = 'p.category_id = ?';
    $params[] = (int) get('category');
}
$filter = get('filter');
if ($filter === 'low') {
    $where[] = 'v.stock > 0 AND v.stock <= ' . $lowAt;
} elseif ($filter === 'out') {
    $where[] = 'v.stock = 0';
} elseif ($filter === 'ok') {
    $where[] = 'v.stock > ' . $lowAt;
}
$w = implode(' AND ', $where);
$sql = "FROM product_variants v JOIN products p ON p.id = v.product_id JOIN categories c ON c.id = p.category_id WHERE $w";

if (get('export') === 'csv') {
    $rows = db_all("SELECT p.name, c.name AS category, v.size, v.color, v.sku, v.stock, p.cost_price, p.price $sql ORDER BY p.name, v.sort", $params);
    csv_export('inventory', ['Product', 'Category', 'Size', 'Colour', 'Variant SKU', 'Stock', 'Cost price', 'Selling price'], $rows);
}

$summary = db_row('SELECT COUNT(*) AS variants, COALESCE(SUM(v.stock),0) AS units, COALESCE(SUM(v.stock * COALESCE(p.cost_price, p.price * 0.4)),0) AS cost_value, COALESCE(SUM(v.stock * p.price),0) AS retail_value,
    SUM(v.stock = 0) AS out_n, SUM(v.stock > 0 AND v.stock <= ' . $lowAt . ') AS low_n FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1');
$costKnown = (int) db_val('SELECT COUNT(*) FROM products WHERE cost_price IS NOT NULL AND active = 1');
$cats = db_all('SELECT id, name FROM categories ORDER BY sort, name');

layout_start('Inventory', 'inventory.php', [
    'subtitle' => 'Stock by size and colour. Every change is recorded in the stock journal.',
    'actions' => '<a class="btn" href="' . e(url_with(['export' => 'csv', 'page' => null])) . '">' . icon('download', 16) . ' Export stock sheet</a>',
]);
?>
<div class="kpis">
  <?= kpi('Units in stock', number_format((int) $summary['units']), (int) $summary['variants'] . ' sellable variants', 'box') ?>
  <?= kpi('Stock value at retail', money($summary['retail_value']), 'Selling price × units', 'rupee') ?>
  <?= kpi('Stock value at cost', money($summary['cost_value']), $costKnown ? 'Uses cost price where entered' : 'Estimate — add cost prices on products', 'tag') ?>
  <?= kpi('Low stock', (string) (int) $summary['low_n'], '≤ ' . $lowAt . ' units · <a href="inventory.php?filter=low">view</a>', 'alert') ?>
  <?= kpi('Sold out', (string) (int) $summary['out_n'], '<a href="inventory.php?filter=out">Variants to restock</a>', 'x') ?>
</div>
<?= tabs(['stock' => 'Stock levels', 'journal' => 'Stock journal', 'import' => 'Bulk update by CSV'], $tab) ?>

<?php if ($tab === 'stock'):
    $per = 50;
    $total = (int) db_val("SELECT COUNT(*) $sql", $params);
    $rows = db_all("SELECT v.*, p.name, p.sku AS product_sku, p.price, c.name AS category, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image,
        (SELECT COALESCE(SUM(i.qty),0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.variant_id = v.id AND o.status NOT IN ('cancelled','returned') AND o.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)) AS sold30
        $sql ORDER BY " . ($filter === 'low' || $filter === 'out' ? 'v.stock ASC, ' : '') . "p.name, v.sort LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
    ?>
  <div class="chips">
    <?php foreach (['' => 'All variants', 'low' => 'Low stock', 'out' => 'Sold out', 'ok' => 'Healthy'] as $k => $label): ?>
      <a class="chip<?= $filter === $k ? ' on' : '' ?>" href="<?= e(url_with(['filter' => $k, 'page' => null])) ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
  <form class="filters" method="get">
    <input type="hidden" name="filter" value="<?= e($filter) ?>">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Product or SKU">
    <select name="category" data-autosubmit><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) get('category') === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-dark">Search</button>
  </form>
  <form method="post" class="card flush">
    <?= csrf_field() ?>
    <div class="bulk" style="flex-wrap:wrap">
      <label class="check"><input type="checkbox" data-check-all=".row-check"> Select all</label>
      <input type="number" name="qty" min="1" placeholder="Qty" style="width:86px;height:32px">
      <button class="btn btn-sm" name="action" value="receive">+ Receive stock for selected</button>
      <span style="flex:1"></span>
      <input type="text" name="reason" placeholder="Reason (stock count, damaged, new batch…)" style="width:280px;height:32px">
      <button class="btn btn-sm btn-primary" name="action" value="save">Save edited quantities</button>
    </div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th style="width:36px"></th><th>Product</th><th>Variant</th><th>SKU</th><th class="c">Sold · 30d</th><th class="c">Cover</th><th class="c">In stock</th><th style="width:120px">Set stock to</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $daily = (int) $r['sold30'] / 30;
          $cover = $daily > 0 ? floor((int) $r['stock'] / $daily) : null; ?>
        <tr>
          <td><input type="checkbox" class="row-check" name="ids[]" value="<?= (int) $r['id'] ?>"></td>
          <td><div class="cell-main"><?php if ($r['image']): ?><img class="thumb" src="<?= e(upload_url($r['image'])) ?>" alt="" loading="lazy"><?php endif; ?><div><a href="product.php?id=<?= (int) $r['product_id'] ?>"><b><?= e($r['name']) ?></b></a><small><?= e($r['category']) ?></small></div></div></td>
          <td><?= $r['color_hex'] ? '<span class="swatch" style="background:' . e($r['color_hex']) . '"></span>' : '' ?><?= e((string) $r['color']) ?> <b><?= e((string) $r['size']) ?></b></td>
          <td class="mono"><?= e((string) $r['sku']) ?></td>
          <td class="c"><?= (int) $r['sold30'] ?></td>
          <td class="c"><?= $cover === null ? '<span class="muted">—</span>' : ($cover < 14 ? badge($cover . ' days', 'red') : ($cover < 30 ? badge($cover . ' days', 'amber') : $cover . ' days')) ?></td>
          <td class="c"><?= (int) $r['stock'] === 0 ? badge('Sold out', 'red') : ((int) $r['stock'] <= $lowAt ? badge((string) $r['stock'], 'amber') : '<b>' . (int) $r['stock'] . '</b>') ?></td>
          <td><input type="number" min="0" name="stock[<?= (int) $r['id'] ?>]" placeholder="<?= (int) $r['stock'] ?>"></td>
        </tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="c muted" style="padding:44px">No variants match this view.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?= pagination($total, $per) ?>
  </form>
  <p class="muted" style="font-size:12.5px">“Cover” is how many days the current stock lasts at the last 30 days’ rate of sale. Products without size or colour rows are managed on the product page.</p>

<?php elseif ($tab === 'journal'):
    $per = 40;
    $total = (int) db_val('SELECT COUNT(*) FROM stock_journal');
    $rows = db_all("SELECT j.*, p.name, v.size, v.color, a.name AS admin FROM stock_journal j JOIN products p ON p.id = j.product_id LEFT JOIN product_variants v ON v.id = j.variant_id LEFT JOIN admin_users a ON a.id = j.admin_id ORDER BY j.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per)); ?>
  <div class="card flush">
    <div class="table-wrap"><table class="t">
      <thead><tr><th>When</th><th>Product</th><th>Variant</th><th class="c">Change</th><th class="c">Stock after</th><th>Reason</th><th>By</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $j): ?>
        <tr><td class="nowrap"><?= dt($j['created_at'], 'd M, h:i A') ?></td><td><a href="product.php?id=<?= (int) $j['product_id'] ?>"><?= e($j['name']) ?></a></td><td><?= e(trim(($j['color'] ?? '') . ' ' . ($j['size'] ?? ''))) ?></td>
          <td class="c"><?= (int) $j['delta'] > 0 ? badge('+' . (int) $j['delta'], 'green') : badge((string) (int) $j['delta'], 'red') ?></td><td class="c"><b><?= (int) $j['stock_after'] ?></b></td><td><?= e((string) $j['reason']) ?></td><td class="muted"><?= e((string) ($j['admin'] ?: 'System')) ?></td></tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="c muted" style="padding:44px">No manual stock changes yet. Sales reduce stock automatically and are visible on each order.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?= pagination($total, $per) ?>
  </div>

<?php else: ?>
  <div class="grid g2">
    <form method="post" enctype="multipart/form-data" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="import">
      <div class="card-head"><h3>Upload a stock sheet</h3></div>
      <ol style="margin:0 0 14px;padding-left:18px;color:var(--ink-2)">
        <li>Export the stock sheet with the button at the top of this page.</li>
        <li>Change the numbers in the <b>Stock</b> column. Leave the <b>Variant SKU</b> column as it is.</li>
        <li>Save as CSV and upload it here.</li>
      </ol>
      <input type="file" name="csv" accept=".csv,text/csv" required>
      <div class="form-actions"><button class="btn btn-primary" data-confirm="Replace stock quantities with the values in this file?">Update stock from CSV</button></div>
    </form>
    <div class="card">
      <div class="card-head"><h3>How stock moves</h3></div>
      <ul class="list">
        <li><span>Order placed</span><?= badge('− reserved', 'amber') ?></li>
        <li><span>Order cancelled, or unpaid after 2 hours</span><?= badge('+ released', 'green') ?></li>
        <li><span>Return marked with “add back to stock”</span><?= badge('+ restocked', 'green') ?></li>
        <li><span>Edits here, on the product page or by CSV</span><?= badge('journal entry', 'blue') ?></li>
      </ul>
      <p class="muted" style="margin:12px 0 0">Low-stock alert level is <?= $lowAt ?> units. Change it in Settings → Orders &amp; checkout.</p>
    </div>
  </div>
<?php endif; ?>
<?php layout_end();
