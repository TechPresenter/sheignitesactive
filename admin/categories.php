<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('catalog');

const CATEGORY_ICONS = ['bra' => 'Sports bra', 'tee' => 'Tee / top', 'leggings' => 'Leggings', 'shorts' => 'Shorts', 'skirt' => 'Skirt', 'dress' => 'Dress', 'jumpsuit' => 'Jumpsuit', 'jacket' => 'Jacket', 'set' => 'Co-ord set', 'longsleeve' => 'Long sleeve', 'accessory' => 'Accessory', 'more' => 'Other'];

if (is_post()) {
    $action = (string) post('action');
    if ($action === 'save') {
        $id = (int) post('id');
        $name = (string) post('name');
        if ($name === '') {
            flash('Category name is required.', 'error');
            redirect('categories.php' . ($id ? '?edit=' . $id : ''));
        }
        $slug = slugify((string) post('slug') ?: $name);
        if (db_val('SELECT id FROM categories WHERE slug = ? AND id <> ?', [$slug, $id])) {
            $slug .= '-' . substr(random_token(2), 0, 4);
        }
        $data = [
            'name' => $name, 'name_hi' => mb_substr((string) post('name_hi'), 0, 120) ?: null, 'slug' => $slug, 'icon' => array_key_exists((string) post('icon'), CATEGORY_ICONS) ? (string) post('icon') : 'more',
            'description' => (string) post('description') ?: null, 'sort' => (int) post('sort'),
            'show_home' => isset($_POST['show_home']) ? 1 : 0, 'active' => isset($_POST['active']) ? 1 : 0,
            'meta_title' => (string) post('meta_title') ?: null, 'meta_description' => (string) post('meta_description') ?: null,
        ];
        if (!empty($_FILES['image']['name'])) {
            try {
                $data['image'] = store_upload($_FILES['image'], 'categories');
            } catch (Throwable $e) {
                flash(e($e->getMessage()), 'error');
            }
        }
        if (isset($_POST['remove_image'])) {
            $data['image'] = null;
        }
        if ($id) {
            db_update('categories', $data, 'id = ?', [$id]);
        } else {
            $id = db_insert('categories', $data);
        }
        audit('category_saved', 'category', $id, ['name' => $name]);
        flash('Category saved.');
        redirect('categories.php');
    }
    if ($action === 'delete') {
        $id = (int) post('id');
        $n = (int) db_val('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]);
        if ($n > 0) {
            flash("Move or delete the $n product" . ($n === 1 ? '' : 's') . ' in this category first.', 'error');
        } else {
            dbq('DELETE FROM categories WHERE id = ?', [$id]);
            audit('category_deleted', 'category', $id);
            flash('Category deleted.');
        }
        redirect('categories.php');
    }
    if ($action === 'order') {
        foreach ((array) ($_POST['sort'] ?? []) as $cid => $s) {
            db_update('categories', ['sort' => (int) $s], 'id = ?', [(int) $cid]);
        }
        flash('Order updated.');
        redirect('categories.php');
    }
}

$rows = db_all('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS products, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.active = 1) AS live,
    (SELECT COALESCE(SUM(i.total),0) FROM order_items i JOIN products p ON p.id = i.product_id JOIN orders o ON o.id = i.order_id WHERE p.category_id = c.id AND o.payment_status IN ("paid","cod") AND o.status NOT IN ("cancelled","returned")) AS revenue
    FROM categories c ORDER BY c.sort, c.name');
$editId = (int) get('edit');
$edit = $editId ? db_row('SELECT * FROM categories WHERE id = ?', [$editId]) : null;
$v = fn(string $k, mixed $d = '') => $edit[$k] ?? $d;
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';

layout_start('Categories', 'categories.php', ['subtitle' => 'How products are grouped in the menu, the shop filters and the home page.']);
?>
<div class="grid g-3-2">
  <form method="post" class="card flush">
    <?= csrf_field() ?><input type="hidden" name="action" value="order">
    <div class="card-head"><h3>All categories</h3><button class="btn btn-sm">Save order</button></div>
    <div class="table-wrap"><table class="t">
      <thead><tr><th style="width:80px">Order</th><th>Category</th><th class="c">Products</th><th class="r">Revenue</th><th>Home</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $c): ?>
        <tr>
          <td><input type="number" name="sort[<?= (int) $c['id'] ?>]" value="<?= (int) $c['sort'] ?>" style="width:64px"></td>
          <td><div class="cell-main"><?php if ($c['image']): ?><img class="thumb" src="<?= e(upload_url($c['image'])) ?>" alt=""><?php endif; ?><div><a href="categories.php?edit=<?= (int) $c['id'] ?>"><b><?= e($c['name']) ?></b></a><small class="mono">/shop/<?= e($c['slug']) ?></small></div></div></td>
          <td class="c"><?= (int) $c['live'] ?><small>of <?= (int) $c['products'] ?></small></td>
          <td class="r"><?= money($c['revenue']) ?></td>
          <td><?= $c['show_home'] ? badge('Shown', 'rose') : badge('Hidden', 'grey') ?></td>
          <td><?= $c['active'] ? badge('Live', 'green') : badge('Off', 'grey') ?></td>
          <td><div class="actions"><a class="btn btn-sm" href="categories.php?edit=<?= (int) $c['id'] ?>"><?= icon('edit', 14) ?></a><a class="btn btn-sm btn-ghost" target="_blank" href="<?= e($base) ?>shop/<?= e($c['slug']) ?>"><?= icon('external', 14) ?></a></div></td>
        </tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="c muted" style="padding:40px">No categories yet. Add the first one on the right.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </form>

  <div class="stack" style="align-self:start">
    <form method="post" enctype="multipart/form-data" class="card">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $v('id', 0) ?>">
      <div class="card-head"><h3><?= $edit ? 'Edit category' : 'Add category' ?></h3><?= $edit ? '<a href="categories.php">+ New instead</a>' : '' ?></div>
      <div class="form-grid">
        <?= field('name', 'Name', $v('name'), ['required' => true]) ?>
        <?= field('slug', 'URL slug', $v('slug'), ['attrs' => ['data-slug-from' => '#f_name']]) ?>
        <?= field('name_hi', 'Name in Hindi', $v('name_hi'), ['class' => 'span2', 'placeholder' => 'लेगिंग्स', 'help' => 'Shown when the shopper switches the store to Hindi. Optional.']) ?>
        <?= select_field('icon', 'Icon', CATEGORY_ICONS, $v('icon', 'more'), ['help' => 'Line icon used in the category grid.']) ?>
        <?= field('sort', 'Order', $v('sort', count($rows) + 1), ['type' => 'number']) ?>
        <?= textarea_field('description', 'Short description', $v('description'), ['rows' => 2, 'class' => 'span2']) ?>
        <label class="field span2"><span>Image (optional)</span><input type="file" name="image" accept="image/*">
          <?php if ($v('image')): ?><span class="row mt"><img src="<?= e(upload_url((string) $v('image'))) ?>" alt="" style="width:60px;height:74px;object-fit:cover;border-radius:8px"><label class="check"><input type="checkbox" name="remove_image" value="1"> Remove image</label></span><?php endif; ?>
          <small class="help">Portrait image for the arch-style category card. Without one, the icon is shown.</small></label>
        <?= field('meta_title', 'SEO title', $v('meta_title'), ['class' => 'span2']) ?>
        <?= textarea_field('meta_description', 'SEO description', $v('meta_description'), ['rows' => 2, 'class' => 'span2']) ?>
      </div>
      <div class="mt">
        <?= toggle_field('active', 'Live', (bool) $v('active', 1), 'Visible in the shop and menus.') ?>
        <?= toggle_field('show_home', 'Show on home page', (bool) $v('show_home', 1), 'Appears in the “Shop by category” grid.') ?>
      </div>
      <div class="form-actions"><button class="btn btn-primary"><?= $edit ? 'Save category' : 'Add category' ?></button></div>
    </form>
    <?php if ($edit): ?>
      <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
        <div class="split"><span class="muted">A category can be deleted once it has no products.</span><button class="btn btn-danger" data-confirm="Delete this category?">Delete</button></div>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php layout_end();
