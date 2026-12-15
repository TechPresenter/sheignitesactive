<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/stats.php';
$me = require_admin('catalog');

/* ---------- Bulk / quick actions ---------- */
if (is_post()) {
    $ids = array_map('intval', (array) ($_POST['ids'] ?? (post('id') ? [post('id')] : [])));
    $action = (string) post('bulk');
    if ($ids && $action !== '') {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $map = [
            'activate' => 'active = 1', 'deactivate' => 'active = 0', 'feature' => 'featured = 1', 'unfeature' => 'featured = 0',
            'new' => 'new_arrival = 1', 'unnew' => 'new_arrival = 0', 'best' => 'best_seller = 1', 'unbest' => 'best_seller = 0',
        ];
        if (isset($map[$action])) {
            dbq("UPDATE products SET {$map[$action]}, updated_at = NOW() WHERE id IN ($in)", $ids);
            flash(count($ids) . ' product' . (count($ids) === 1 ? '' : 's') . ' updated.');
        } elseif ($action === 'delete') {
            $deleted = 0;
            foreach ($ids as $id) {
                if ((int) db_val('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [$id]) > 0) {
                    db_update('products', ['active' => 0], 'id = ?', [$id]); // keep history, just hide
                } else {
                    dbq('DELETE FROM products WHERE id = ?', [$id]);
                    $deleted++;
                }
            }
            flash($deleted . ' deleted. Products with past orders were hidden instead so order history stays intact.');
        } elseif ($action === 'discount') {
            $pct = max(0, min(90, (float) post('pct')));
            dbq("UPDATE products SET price = ROUND(mrp * (1 - ? / 100)), updated_at = NOW() WHERE id IN ($in)", array_merge([$pct], $ids));
            flash('Selling price set to ' . $pct . '% off MRP for ' . count($ids) . ' product' . (count($ids) === 1 ? '' : 's') . '.');
        }
        audit('products_bulk_' . $action, 'product', implode(',', $ids));
    }
    redirect(url_with([]));
}

/* ---------- Filters ---------- */
$where = ['1=1'];
$params = [];
if (($q = get('q')) !== '') {
    $where[] = '(p.name LIKE ? OR p.sku LIKE ? OR p.tags LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ((int) get('category') > 0) {
    $where[] = 'p.category_id = ?';
    $params[] = (int) get('category');
}
$view = get('view');
$viewSql = [
    'active' => 'p.active = 1', 'hidden' => 'p.active = 0', 'featured' => 'p.featured = 1', 'new' => 'p.new_arrival = 1',
    'best' => 'p.best_seller = 1', 'out' => 'p.stock <= 0', 'sale' => 'p.mrp > p.price',
    'noimage' => "(NOT EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id) OR EXISTS (SELECT 1 FROM product_images i WHERE i.product_id = p.id AND i.path LIKE 'products/ph-%'))",
];
if (isset($viewSql[$view])) {
    $where[] = $viewSql[$view];
}
$sort = match (get('sort')) {
    'name' => 'p.name ASC', 'price' => 'p.price DESC', 'stock' => 'p.stock ASC', 'sold' => 'p.sold DESC', 'views' => 'p.views DESC', default => 'p.id DESC',
};
$w = implode(' AND ', $where);

if (get('export') === 'csv') {
    $rows = db_all("SELECT p.sku, p.name, c.name AS category, p.series, p.price, p.mrp, p.gst_rate, p.hsn, p.stock, p.sold, p.views, p.active, p.featured, p.new_arrival, p.best_seller, p.slug FROM products p JOIN categories c ON c.id = p.category_id WHERE $w ORDER BY $sort", $params);
    csv_export('products', ['SKU', 'Name', 'Category', 'Series', 'Price', 'MRP', 'GST %', 'HSN', 'Stock', 'Sold', 'Views', 'Active', 'Featured', 'New', 'Best seller', 'Slug'], $rows);
}

$per = 25;
$total = (int) db_val("SELECT COUNT(*) FROM products p WHERE $w", $params);
$rows = db_all("SELECT p.*, c.name AS category, (SELECT path FROM product_images WHERE product_id = p.id ORDER BY sort, id LIMIT 1) AS image,
    (SELECT COUNT(*) FROM product_variants WHERE product_id = p.id) AS variants,
    (SELECT ROUND(AVG(rating),1) FROM reviews WHERE product_id = p.id AND status = 'approved') AS rating
    FROM products p JOIN categories c ON c.id = p.category_id WHERE $w ORDER BY $sort LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
$cats = db_all('SELECT id, name FROM categories ORDER BY sort, name');
$counts = [];
foreach (['' => '1=1'] + $viewSql as $k => $sql) {
    $counts[$k] = (int) db_val("SELECT COUNT(*) FROM products p WHERE $sql");
}
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';

layout_start('Products', 'products.php', [
    'subtitle' => 'Your catalogue: pricing, images, variants and merchandising flags.',
    'actions' => '<a class="btn" href="' . e(url_with(['export' => 'csv', 'page' => null])) . '">' . icon('download', 16) . ' Export</a><a class="btn btn-primary" href="product.php">' . icon('plus', 16) . ' Add product</a>',
]);
?>
<div class="chips">
  <?php foreach (['' => 'All', 'active' => 'Live', 'hidden' => 'Hidden', 'featured' => 'Featured', 'new' => 'New arrivals', 'best' => 'Best sellers', 'sale' => 'On sale', 'out' => 'Out of stock', 'noimage' => 'Needs photos'] as $k => $label): ?>
    <a class="chip<?= $view === $k ? ' on' : '' ?>" href="<?= e(url_with(['view' => $k, 'page' => null])) ?>"><?= $label ?> <b><?= $counts[$k] ?></b></a>
  <?php endforeach; ?>
</div>
<form class="filters" method="get">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, SKU or tag">
  <select name="category" data-autosubmit><option value="">All categories</option><?php foreach ($cats as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) get('category') === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
  <select name="sort" data-autosubmit><?php foreach (['' => 'Newest first', 'name' => 'Name A–Z', 'price' => 'Price high–low', 'stock' => 'Lowest stock', 'sold' => 'Most sold', 'views' => 'Most viewed'] as $k => $label): ?><option value="<?= $k ?>"<?= get('sort') === $k ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select>
  <button class="btn btn-dark">Search</button>
</form>

<form method="post" class="card flush">
  <?= csrf_field() ?>
  <div class="bulk">
    <label class="check"><input type="checkbox" data-check-all=".row-check"> Select all</label>
    <select name="bulk">
      <option value="">Bulk action…</option>
      <optgroup label="Visibility"><option value="activate">Make live</option><option value="deactivate">Hide from store</option></optgroup>
      <optgroup label="Merchandising"><option value="feature">Mark featured</option><option value="unfeature">Remove featured</option><option value="new">Mark new arrival</option><option value="unnew">Remove new arrival</option><option value="best">Mark best seller</option><option value="unbest">Remove best seller</option></optgroup>
      <optgroup label="Pricing"><option value="discount">Set % off MRP →</option></optgroup>
      <optgroup label="Danger"><option value="delete">Delete</option></optgroup>
    </select>
    <input type="number" name="pct" min="0" max="90" step="1" placeholder="% off" style="width:90px;height:32px">
    <button class="btn btn-sm" data-confirm="Apply this action to the selected products?">Apply</button>
  </div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th style="width:36px"></th><th>Product</th><th>Category</th><th class="r">Price</th><th class="c">Stock</th><th class="c">Sold</th><th class="c">Views</th><th>Flags</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $p): $off = (float) $p['mrp'] > (float) $p['price'] ? round(100 - (float) $p['price'] / (float) $p['mrp'] * 100) : 0; ?>
      <tr>
        <td><input type="checkbox" class="row-check" name="ids[]" value="<?= (int) $p['id'] ?>"></td>
        <td><div class="cell-main"><?php if ($p['image']): ?><img class="thumb" src="<?= e(upload_url($p['image'])) ?>" alt="" loading="lazy"><?php else: ?><span class="thumb"></span><?php endif; ?>
          <div><a href="product.php?id=<?= (int) $p['id'] ?>"><b><?= e($p['name']) ?></b></a><small class="mono"><?= e($p['sku']) ?> · <?= (int) $p['variants'] ?> variants<?= $p['rating'] ? ' · ★ ' . e((string) $p['rating']) : '' ?></small></div></div></td>
        <td><?= e($p['category']) ?><small><?= e((string) $p['series']) ?></small></td>
        <td class="r"><b><?= money($p['price']) ?></b><?= $off ? '<small><s>' . money($p['mrp']) . '</s> · ' . $off . '% off</small>' : '' ?></td>
        <td class="c"><?= (int) $p['stock'] <= 0 ? badge('Sold out', 'red') : ((int) $p['stock'] <= 10 ? badge((string) $p['stock'], 'amber') : (int) $p['stock']) ?></td>
        <td class="c"><?= (int) $p['sold'] ?></td>
        <td class="c muted"><?= number_format((int) $p['views']) ?></td>
        <td><?= $p['featured'] ? badge('Featured', 'rose') : '' ?> <?= $p['new_arrival'] ? badge('New', 'blue') : '' ?> <?= $p['best_seller'] ? badge('Best', 'green') : '' ?></td>
        <td><?= $p['active'] ? badge('Live', 'green') : badge('Hidden', 'grey') ?></td>
        <td><div class="actions"><a class="btn btn-sm" href="product.php?id=<?= (int) $p['id'] ?>"><?= icon('edit', 14) ?> Edit</a><a class="btn btn-sm btn-ghost" target="_blank" href="<?= e($base) ?>product/<?= e($p['slug']) ?>" title="View on store"><?= icon('external', 14) ?></a></div></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="10" class="c muted" style="padding:44px">No products match. <a href="product.php">Add your first product</a>.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</form>
<?php layout_end();
