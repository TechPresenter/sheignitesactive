<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('catalog');

$id = (int) get('id');
$p = $id ? db_row('SELECT * FROM products WHERE id = ?', [$id]) : null;
if ($id && !$p) {
    flash('Product not found.', 'error');
    redirect('products.php');
}
$cats = db_all('SELECT id, name FROM categories ORDER BY sort, name');
if (!$cats) {
    flash('Create a category first.', 'warn');
    redirect('categories.php');
}

/* ---------- Duplicate ---------- */
if (is_post() && post('action') === 'duplicate' && $p) {
    $copy = $p;
    unset($copy['id']);
    $copy['name'] .= ' (copy)';
    $copy['slug'] = slugify($p['slug'] . '-copy-' . substr(random_token(2), 0, 4));
    $copy['sku'] .= '-C';
    $copy['active'] = 0;
    $copy['views'] = $copy['sold'] = 0;
    $copy['created_at'] = now();
    $copy['updated_at'] = null;
    $newId = db_insert('products', $copy);
    foreach (db_all('SELECT * FROM product_images WHERE product_id = ?', [$p['id']]) as $im) {
        db_insert('product_images', ['product_id' => $newId, 'path' => $im['path'], 'alt' => $im['alt'], 'sort' => $im['sort']]);
    }
    foreach (db_all('SELECT * FROM product_variants WHERE product_id = ?', [$p['id']]) as $v) {
        unset($v['id']);
        $v['product_id'] = $newId;
        $v['sku'] = $v['sku'] ? $v['sku'] . '-C' : null;
        db_insert('product_variants', $v);
    }
    audit('product_duplicated', 'product', $newId, ['from' => $p['id']]);
    flash('Product duplicated as a hidden draft. Review and make it live when ready.');
    redirect('product.php?id=' . $newId);
}

/* ---------- Save ---------- */
if (is_post() && post('action') === 'save') {
    $name = (string) post('name');
    $slug = slugify((string) post('slug') ?: $name);
    $price = round((float) post('price'), 2);
    $mrp = round((float) post('mrp'), 2) ?: $price;
    $errors = [];
    if ($name === '') { $errors[] = 'Name is required.'; }
    if ($price <= 0) { $errors[] = 'Selling price must be greater than zero.'; }
    if ($mrp < $price) { $errors[] = 'MRP cannot be lower than the selling price.'; }
    if (db_val('SELECT id FROM products WHERE slug = ? AND id <> ?', [$slug, $id])) { $slug .= '-' . substr(random_token(2), 0, 4); }
    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect($id ? 'product.php?id=' . $id : 'product.php');
    }
    $data = [
        'category_id' => (int) post('category_id'), 'name' => $name, 'slug' => $slug, 'sku' => (string) post('sku') ?: 'SI-' . strtoupper(substr(random_token(3), 0, 5)),
        'series' => (string) post('series') ?: null, 'short_desc' => (string) post('short_desc') ?: null, 'description' => (string) ($_POST['description'] ?? '') ?: null,
        'fabric' => (string) post('fabric') ?: null, 'care' => (string) post('care') ?: null, 'fit_notes' => (string) post('fit_notes') ?: null,
        'price' => $price, 'mrp' => $mrp, 'cost_price' => post('cost_price') !== '' ? round((float) post('cost_price'), 2) : null,
        'gst_rate' => (float) post('gst_rate'), 'hsn' => (string) post('hsn') ?: null, 'weight_grams' => max(1, (int) post('weight_grams')),
        'low_stock_at' => max(0, (int) post('low_stock_at')), 'tags' => (string) post('tags') ?: null,
        'meta_title' => (string) post('meta_title') ?: null, 'meta_description' => (string) post('meta_description') ?: null,
        'active' => isset($_POST['active']) ? 1 : 0, 'featured' => isset($_POST['featured']) ? 1 : 0,
        'new_arrival' => isset($_POST['new_arrival']) ? 1 : 0, 'best_seller' => isset($_POST['best_seller']) ? 1 : 0,
        'updated_at' => now(),
    ];
    if ($p) {
        db_update('products', $data, 'id = ?', [$id]);
    } else {
        $id = db_insert('products', $data + ['stock' => 0, 'created_at' => now()]);
    }

    // Images: reorder / alt / delete, then new uploads
    foreach ((array) ($_POST['img'] ?? []) as $imgId => $row) {
        if (!empty($row['delete'])) {
            $path = db_val('SELECT path FROM product_images WHERE id = ? AND product_id = ?', [(int) $imgId, $id]);
            dbq('DELETE FROM product_images WHERE id = ? AND product_id = ?', [(int) $imgId, $id]);
            if ($path && !str_starts_with($path, 'products/ph-') && !db_val('SELECT COUNT(*) FROM product_images WHERE path = ?', [$path])) {
                @unlink(rtrim(cfg('uploads.dir'), '/\\') . '/' . $path);
            }
        } else {
            db_update('product_images', ['sort' => (int) ($row['sort'] ?? 0), 'alt' => mb_substr(trim((string) ($row['alt'] ?? '')), 0, 190) ?: null], 'id = ? AND product_id = ?', [(int) $imgId, $id]);
        }
    }
    if (!empty($_FILES['images']['name'][0])) {
        $next = (int) db_val('SELECT COALESCE(MAX(sort), -1) + 1 FROM product_images WHERE product_id = ?', [$id]);
        foreach ($_FILES['images']['name'] as $i => $fname) {
            if ($_FILES['images']['error'][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                $path = store_upload(['name' => $fname, 'tmp_name' => $_FILES['images']['tmp_name'][$i], 'error' => $_FILES['images']['error'][$i], 'size' => $_FILES['images']['size'][$i]], 'products');
                db_insert('product_images', ['product_id' => $id, 'path' => $path, 'alt' => $name, 'sort' => $next++]);
            } catch (Throwable $e) {
                flash(e($fname) . ': ' . e($e->getMessage()), 'error');
            }
        }
    }

    // Variants
    $keep = [];
    $sort = 0;
    foreach ((array) ($_POST['v'] ?? []) as $key => $row) {
        $size = strtoupper(trim((string) ($row['size'] ?? '')));
        $color = trim((string) ($row['color'] ?? ''));
        if ($size === '' && $color === '') {
            continue;
        }
        $vd = [
            'size' => $size ?: null, 'color' => $color ?: null, 'color_hex' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($row['color_hex'] ?? '')) ? $row['color_hex'] : null,
            'sku' => trim((string) ($row['sku'] ?? '')) ?: null, 'price_delta' => round((float) ($row['price_delta'] ?? 0), 2),
            'stock' => max(0, (int) ($row['stock'] ?? 0)), 'sort' => $sort++,
        ];
        if (ctype_digit((string) $key)) {
            $old = db_row('SELECT stock FROM product_variants WHERE id = ? AND product_id = ?', [(int) $key, $id]);
            if ($old) {
                db_update('product_variants', $vd, 'id = ?', [(int) $key]);
                if ((int) $old['stock'] !== $vd['stock']) {
                    db_insert('stock_journal', ['product_id' => $id, 'variant_id' => (int) $key, 'delta' => $vd['stock'] - (int) $old['stock'], 'stock_after' => $vd['stock'], 'reason' => 'Edited on product page', 'admin_id' => $me['id'], 'created_at' => now()]);
                }
                $keep[] = (int) $key;
                continue;
            }
        }
        $vid = db_insert('product_variants', $vd + ['product_id' => $id]);
        if ($vd['stock'] > 0) {
            db_insert('stock_journal', ['product_id' => $id, 'variant_id' => $vid, 'delta' => $vd['stock'], 'stock_after' => $vd['stock'], 'reason' => 'Opening stock', 'admin_id' => $me['id'], 'created_at' => now()]);
        }
        $keep[] = $vid;
    }
    if ($keep) {
        dbq('DELETE FROM product_variants WHERE product_id = ? AND id NOT IN (' . implode(',', $keep) . ')', [$id]);
        dbq('UPDATE products SET stock = (SELECT COALESCE(SUM(stock),0) FROM product_variants WHERE product_id = ?) WHERE id = ?', [$id, $id]);
    } else {
        dbq('DELETE FROM product_variants WHERE product_id = ?', [$id]);
        db_update('products', ['stock' => max(0, (int) post('stock'))], 'id = ?', [$id]);
    }
    audit($p ? 'product_updated' : 'product_created', 'product', $id, ['name' => $name]);
    flash($p ? 'Product saved.' : 'Product created.');
    redirect('product.php?id=' . $id);
}

/* ---------- View ---------- */
$images = $p ? db_all('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort, id', [$p['id']]) : [];
$variants = $p ? db_all('SELECT * FROM product_variants WHERE product_id = ? ORDER BY sort, id', [$p['id']]) : [];
$seriesList = array_column(db_all('SELECT DISTINCT series FROM products WHERE series IS NOT NULL AND series <> "" ORDER BY series'), 'series');
$v = fn(string $k, mixed $d = '') => $p[$k] ?? $d;
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
$margin = $p && $p['cost_price'] ? round(((float) $p['price'] / (1 + (float) $p['gst_rate'] / 100) - (float) $p['cost_price']) / max(1, (float) $p['price'] / (1 + (float) $p['gst_rate'] / 100)) * 100) : null;

$variantRow = function (string $key, array $r): string {
    $n = 'v[' . e($key) . ']';
    return '<tr><td><input type="text" name="' . $n . '[size]" value="' . e((string) ($r['size'] ?? '')) . '" placeholder="M" style="width:70px"></td>'
        . '<td><input type="text" name="' . $n . '[color]" value="' . e((string) ($r['color'] ?? '')) . '" placeholder="Navy" style="width:110px"></td>'
        . '<td><input type="color" name="' . $n . '[color_hex]" value="' . e((string) ($r['color_hex'] ?? '#ca2329')) . '" style="height:32px;width:46px"></td>'
        . '<td><input type="text" name="' . $n . '[sku]" value="' . e((string) ($r['sku'] ?? '')) . '" class="mono" style="width:150px"></td>'
        . '<td><input type="number" step="0.01" name="' . $n . '[price_delta]" value="' . e((string) ($r['price_delta'] ?? '0')) . '" style="width:84px"></td>'
        . '<td><input type="number" min="0" name="' . $n . '[stock]" value="' . e((string) ($r['stock'] ?? '0')) . '" style="width:72px"></td>'
        . '<td class="r"><button type="button" class="btn btn-sm btn-ghost" data-remove-row title="Remove">' . icon('trash', 14) . '</button></td></tr>';
};

layout_start($p ? 'Edit product' : 'Add product', 'products.php', [
    'subtitle' => $p ? e($p['name']) . ' · ' . ($p['active'] ? badge('Live', 'green') : badge('Hidden', 'grey')) . ' · ' . (int) $p['sold'] . ' sold · ' . number_format((int) $p['views']) . ' views' : 'Create a new product with images, sizes and colours.',
    'actions' => '<a class="btn" href="products.php">‹ All products</a>' . ($p ? '<a class="btn" target="_blank" href="' . e($base) . 'product/' . e($p['slug']) . '">' . icon('external', 16) . ' View on store</a><form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="duplicate"><button class="btn" data-confirm="Create a hidden copy of this product?">' . icon('copy', 16) . ' Duplicate</button></form>' : ''),
]);
?>
<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="grid g-2-1">
    <div class="stack">
      <div class="card">
        <div class="card-head"><h3>Basics</h3></div>
        <div class="form-grid">
          <?= field('name', 'Product name', $v('name'), ['required' => true, 'class' => 'span2', 'attrs' => ['maxlength' => '190']]) ?>
          <?= field('slug', 'URL slug', $v('slug'), ['prefix' => '/product/', 'attrs' => ['data-slug-from' => '#f_name'], 'help' => 'Leave blank to generate from the name.']) ?>
          <?= field('sku', 'SKU', $v('sku'), ['help' => 'Leave blank to auto-generate.']) ?>
          <?= textarea_field('short_desc', 'Short description', $v('short_desc'), ['rows' => 2, 'class' => 'span2', 'help' => 'One or two lines shown under the title and in search results.']) ?>
          <?= textarea_field('description', 'Full description (HTML allowed)', $v('description'), ['rows' => 8, 'class' => 'span2', 'mono' => true, 'help' => 'Use &lt;p&gt;, &lt;ul&gt;&lt;li&gt; and &lt;strong&gt; for formatting.']) ?>
          <?= field('fabric', 'Fabric & composition', $v('fabric'), ['class' => 'span2', 'placeholder' => '78% Nylon, 22% Spandex · 4-way stretch']) ?>
          <?= textarea_field('care', 'Care instructions', $v('care'), ['rows' => 2]) ?>
          <?= textarea_field('fit_notes', 'Fit notes', $v('fit_notes'), ['rows' => 2, 'placeholder' => 'True to size. Model is 5\'6" wearing S.']) ?>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><div><h3>Images</h3><p>Portrait 4:5 works best (1200 × 1500 px). The lowest order number is the main image. JPG, PNG or WEBP up to 5 MB.</p></div></div>
        <?php if ($images): ?>
          <div class="thumbs mb">
            <?php foreach ($images as $im): ?>
              <figure>
                <img src="<?= e(upload_url($im['path'])) ?>" alt="">
                <figcaption><input type="number" name="img[<?= (int) $im['id'] ?>][sort]" value="<?= (int) $im['sort'] ?>" title="Order" style="width:52px;height:26px;padding:0 4px">
                  <label class="check" title="Delete this image" style="color:var(--red)"><input type="checkbox" name="img[<?= (int) $im['id'] ?>][delete]" value="1"> <?= icon('trash', 13) ?></label></figcaption>
                <input type="hidden" name="img[<?= (int) $im['id'] ?>][alt]" value="<?= e((string) $im['alt']) ?>">
                <?= str_starts_with($im['path'], 'products/ph-') ? '<small class="muted">Placeholder</small>' : '' ?>
              </figure>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple data-preview="#newImages">
        <div id="newImages"></div>
      </div>

      <div class="card flush">
        <div class="card-head"><div><h3>Sizes, colours and stock</h3><p>One row per size and colour combination. Stock is tracked per row.</p></div>
          <div class="row"><button type="button" class="btn btn-sm" id="genBtn"><?= icon('grid', 14) ?> Generate grid</button><button type="button" class="btn btn-sm" data-add-row="variantTpl" data-target="#variantBody"><?= icon('plus', 14) ?> Add row</button></div></div>
        <div id="genBox" class="note" style="margin:0 20px 14px;display:none">
          <div class="form-grid">
            <label class="field"><span>Sizes (comma separated)</span><input type="text" id="genSizes" value="XS, S, M, L, XL"></label>
            <label class="field"><span>Colours as Name:#hex (comma separated)</span><input type="text" id="genColors" value="Navy:#2f4463, Blush:#e8c4c4"></label>
          </div>
          <div class="row mt"><label class="field" style="width:140px"><span>Stock per row</span><input type="number" id="genStock" value="10" min="0"></label><button type="button" class="btn btn-dark btn-sm" id="genGo" style="margin-top:22px">Add these rows</button></div>
        </div>
        <div class="table-wrap"><table class="t">
          <thead><tr><th>Size</th><th>Colour</th><th>Swatch</th><th>Variant SKU</th><th>Price ± (₹)</th><th>Stock</th><th></th></tr></thead>
          <tbody id="variantBody">
            <?php foreach ($variants as $r) { echo $variantRow((string) $r['id'], $r); } ?>
          </tbody>
        </table></div>
        <template id="variantTpl"><?= $variantRow('__i__', []) ?></template>
        <div style="padding:12px 20px 18px">
          <?= field('stock', 'Stock (only used when there are no variant rows)', $v('stock', 0), ['type' => 'number', 'attrs' => ['min' => '0', 'style' => 'max-width:160px']]) ?>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><div><h3>Search engine listing</h3><p>Shown in Google results and when the link is shared. Falls back to the name and short description.</p></div></div>
        <div class="form-grid">
          <?= field('meta_title', 'Meta title', $v('meta_title'), ['class' => 'span2', 'attrs' => ['maxlength' => '190', 'data-count' => '#mtc'], 'help' => '<span id="mtc">0</span> / 60 characters recommended']) ?>
          <?= textarea_field('meta_description', 'Meta description', $v('meta_description'), ['rows' => 2, 'class' => 'span2', 'help' => 'Aim for 140–160 characters.']) ?>
        </div>
      </div>
    </div>

    <div class="stack">
      <div class="card">
        <div class="card-head"><h3>Visibility</h3></div>
        <?= toggle_field('active', 'Live on the store', (bool) $v('active', 1), 'Hidden products stay in order history.') ?>
        <?= toggle_field('featured', 'Featured', (bool) $v('featured', 0), 'Shown first in listings and the home page.') ?>
        <?= toggle_field('new_arrival', 'New arrival', (bool) $v('new_arrival', 1), 'Appears in the new arrivals carousel.') ?>
        <?= toggle_field('best_seller', 'Best seller', (bool) $v('best_seller', 0), 'Appears in the best sellers row.') ?>
      </div>
      <div class="card">
        <div class="card-head"><h3>Organisation</h3></div>
        <?= select_field('category_id', 'Category', array_column($cats, 'name', 'id'), $v('category_id')) ?>
        <div class="mt"><?= field('series', 'Home page series', $v('series'), ['attrs' => ['list' => 'seriesList'], 'help' => 'Groups products into a “Main Series” grid on the home page, e.g. Dress, Jumpsuit, Set.']) ?></div>
        <datalist id="seriesList"><?php foreach ($seriesList as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
        <div class="mt"><?= field('tags', 'Tags', $v('tags'), ['placeholder' => 'yoga, gym, high waist', 'help' => 'Comma separated. Improves search.']) ?></div>
      </div>
      <div class="card">
        <div class="card-head"><h3>Pricing</h3><?= $margin !== null ? badge($margin . '% margin', $margin >= 40 ? 'green' : ($margin >= 20 ? 'amber' : 'red')) : '' ?></div>
        <div class="form-grid">
          <?= field('price', 'Selling price', $v('price'), ['type' => 'number', 'prefix' => '₹', 'required' => true, 'attrs' => ['step' => '0.01', 'min' => '1']]) ?>
          <?= field('mrp', 'MRP', $v('mrp'), ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '0.01', 'min' => '0']]) ?>
          <?= field('cost_price', 'Cost price', $v('cost_price'), ['type' => 'number', 'prefix' => '₹', 'attrs' => ['step' => '0.01', 'min' => '0'], 'help' => 'Private. Used for margin and stock value.']) ?>
          <?= field('low_stock_at', 'Low-stock alert at', $v('low_stock_at', 5), ['type' => 'number', 'attrs' => ['min' => '0']]) ?>
        </div>
        <small class="help">Prices include GST. The discount badge is worked out from MRP and selling price.</small>
      </div>
      <div class="card">
        <div class="card-head"><h3>Tax and shipping</h3></div>
        <div class="form-grid">
          <?= select_field('gst_rate', 'GST rate', ['0' => '0%', '5' => '5%', '12' => '12%', '18' => '18%', '28' => '28%'], (string) (int) $v('gst_rate', (float) Settings::get('gst_low_rate', 5))) ?>
          <?= field('hsn', 'HSN code', $v('hsn', Settings::get('default_hsn', '6104'))) ?>
          <?= field('weight_grams', 'Packed weight', $v('weight_grams', 300), ['type' => 'number', 'suffix' => 'g', 'attrs' => ['min' => '1'], 'class' => 'span2', 'help' => 'Used for courier rates and Shiprocket.']) ?>
        </div>
        <small class="help">Confirm HSN and GST rate with your accountant.</small>
      </div>
    </div>
  </div>
  <div class="sticky-actions">
    <button class="btn btn-primary btn-lg"><?= icon('check', 18) ?> <?= $p ? 'Save product' : 'Create product' ?></button>
    <a class="btn btn-lg" href="products.php">Cancel</a>
  </div>
</form>
<script>
(function () {
  var box = document.getElementById('genBox');
  document.getElementById('genBtn').addEventListener('click', function () { box.style.display = box.style.display === 'none' ? 'block' : 'none'; });
  document.getElementById('genGo').addEventListener('click', function () {
    var sizes = document.getElementById('genSizes').value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    var colors = document.getElementById('genColors').value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    var stock = document.getElementById('genStock').value || 0;
    var tpl = document.getElementById('variantTpl').innerHTML, body = document.getElementById('variantBody'), n = 0;
    if (!colors.length) colors = [''];
    if (!sizes.length) sizes = [''];
    colors.forEach(function (c) {
      var parts = c.split(':'), name = (parts[0] || '').trim(), hex = (parts[1] || '').trim();
      sizes.forEach(function (s) {
        body.insertAdjacentHTML('beforeend', tpl.replace(/__i__/g, 'g' + Date.now() + (n++)));
        var row = body.lastElementChild, inputs = row.querySelectorAll('input');
        inputs[0].value = s; inputs[1].value = name; if (/^#[0-9a-f]{6}$/i.test(hex)) inputs[2].value = hex; inputs[5].value = stock;
      });
    });
    box.style.display = 'none';
  });
})();
</script>
<?php layout_end();
