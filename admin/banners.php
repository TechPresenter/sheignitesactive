<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('marketing');

const BANNER_POSITIONS = [
    'home_main'  => ['Main banner (after the header)', 'Edge-to-edge image slider at the very top of the home page. Upload finished artwork: 1966×835 px for desktop and 900×1100 px for phones.'],
    'home_strip' => ['Offer strip', 'Thin image strip directly under the main banner. 1920×150 px (phones: 900×220 px). Several strips rotate.'],
    'home_wide'  => ['Slim wide banner', 'Wide image banner between home sections. 2000×415 px (phones: 900×500 px).'],
    'home_showcase' => ['Phone slider banner', 'Wide image shown with the phone slider section. 2000×835 px (phones: 900×1100 px). Choose above or below the slider in Product design → Phone slider.'],
    'hero'       => ['Banner cards', 'Square offer cards in the carousel under the strip. Recommended image 1000×1000 px.'],
    'sale'       => ['Sale banner', 'The promotional band in the middle of the home page. An image is optional; the background colour is used otherwise.'],
    'collection' => ['Collection banners', 'Wide banners that introduce a category or collection. Recommended image 1600×700 px.'],
];
$dtIn = fn(string $v): ?string => $v !== '' && strtotime($v) ? date('Y-m-d H:i:s', strtotime($v)) : null;
$dtOut = fn(?string $v): string => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';

if (is_post()) {
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'toggle' && $id) {
        dbq('UPDATE banners SET active = 1 - active WHERE id = ?', [$id]);
        audit('banner_toggled', 'banner', $id);
        flash('Banner visibility updated.');
        redirect('banners.php');
    }
    if ($action === 'delete' && $id) {
        dbq('DELETE FROM banners WHERE id = ?', [$id]);
        audit('banner_deleted', 'banner', $id);
        flash('Banner deleted.');
        redirect('banners.php');
    }
    if ($action === 'save') {
        $back = $id ? 'banners.php?edit=' . $id : 'banners.php?new=1&position=' . urlencode((string) post('position'));
        $position = isset(BANNER_POSITIONS[post('position')]) ? (string) post('position') : 'hero';
        $bg = (string) post('bg_color');
        $data = [
            'position' => $position, 'eyebrow' => mb_substr((string) post('eyebrow'), 0, 120) ?: null, 'title' => mb_substr((string) post('title'), 0, 190) ?: null,
            'subtitle' => mb_substr((string) post('subtitle'), 0, 255) ?: null, 'cta_text' => mb_substr((string) post('cta_text'), 0, 60) ?: null,
            'link' => mb_substr((string) post('link'), 0, 255) ?: null, 'bg_color' => preg_match('/^#[0-9a-fA-F]{6}$/', $bg) ? $bg : null,
            'sort' => (int) post('sort'), 'active' => isset($_POST['active']) ? 1 : 0, 'show_text' => isset($_POST['show_text']) ? 1 : 0,
            'starts_at' => $dtIn((string) post('starts_at')), 'ends_at' => $dtIn((string) post('ends_at')),
        ];
        // A title is optional when the banner is finished artwork; a banner needs a title or an image.
        if ($data['title'] === null) {
            $hasImage = !empty($_FILES['image']['name']) || ($id && !isset($_POST['remove_image']) && db_val('SELECT image FROM banners WHERE id = ?', [$id]));
            if (!$hasImage) {
                flash('Add a title or upload an image.', 'error');
                redirect($back);
            }
        }
        if (!empty($_FILES['image']['name'])) {
            try {
                $data['image'] = store_upload($_FILES['image'], 'banners');
            } catch (RuntimeException $ex) {
                flash(e($ex->getMessage()), 'error');
                redirect($back);
            }
        } elseif (isset($_POST['remove_image'])) {
            $data['image'] = null;
        }
        if (!empty($_FILES['image_mobile']['name'])) {
            try {
                $data['image_mobile'] = store_upload($_FILES['image_mobile'], 'banners');
            } catch (RuntimeException $ex) {
                flash(e($ex->getMessage()), 'error');
                redirect($back);
            }
        } elseif (isset($_POST['remove_image_mobile'])) {
            $data['image_mobile'] = null;
        }
        if ($id) {
            db_update('banners', $data, 'id = ?', [$id]);
            audit('banner_updated', 'banner', $id);
            flash('Banner saved.');
        } else {
            $id = db_insert('banners', $data);
            audit('banner_created', 'banner', $id);
            flash('Banner created.');
        }
        redirect('banners.php');
    }
    redirect('banners.php');
}

$editId = (int) get('edit');
$editing = $editId ? db_row('SELECT * FROM banners WHERE id = ?', [$editId]) : null;
$showForm = $editing || get('new') === '1';
$b = $editing ?: ['id' => 0, 'position' => isset(BANNER_POSITIONS[get('position')]) ? get('position') : 'hero', 'eyebrow' => '', 'title' => '', 'subtitle' => '', 'cta_text' => '', 'link' => '', 'image' => null, 'bg_color' => '#ca2329', 'sort' => 1, 'active' => 1, 'starts_at' => null, 'ends_at' => null];

$all = db_all('SELECT * FROM banners ORDER BY position, sort, id');
$byPos = [];
foreach ($all as $row) {
    $byPos[$row['position']][] = $row;
}
$now = date('Y-m-d H:i:s');

layout_start('Banners', 'banners.php', [
    'subtitle' => 'Finished artwork for the picture sliders on the home page. Switch those sections on in the Designer.',
    'actions' => '<a class="btn" href="builder.php">' . icon('brush', 16) . ' Open the Designer</a> <a class="btn btn-primary" href="banners.php?new=1">' . icon('plus', 16) . ' New banner</a>',
]);
?>
<style>
.banner-thumb { width: 132px; height: 62px; border-radius: 9px; object-fit: cover; display: block; border: 1px solid var(--line); }
.banner-swatch { width: 132px; height: 62px; border-radius: 9px; display: grid; place-items: center; color: #fff; font-size: 11px; letter-spacing: .08em; text-transform: uppercase; }
</style>
<?php if ($showForm): ?>
<form method="post" enctype="multipart/form-data" class="card mb">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
  <div class="card-head"><div><h3><?= $editing ? 'Edit banner' : 'New banner' ?></h3><p>Text is laid over the image on the storefront, so keep photos uncluttered on the side where the copy sits.</p></div><a class="btn btn-sm" href="banners.php">Cancel</a></div>
  <div class="form-grid c4">
    <?= select_field('position', 'Position', array_map(fn($p) => $p[0], BANNER_POSITIONS), $b['position']) ?>
    <?= field('eyebrow', 'Eyebrow (small label)', $b['eyebrow'], ['placeholder' => 'New season · Winter 2026']) ?>
    <?= field('title', 'Title (optional)', $b['title'], ['class' => 'span2', 'placeholder' => 'Move. Ignite. Become.', 'help' => 'Leave empty when the image already has its own text. To print the title on the banner, switch on “Show the title on the banner” below.']) ?>
    <?= field('subtitle', 'Subtitle', $b['subtitle'], ['class' => 'span2']) ?>
    <?= field('cta_text', 'Button text', $b['cta_text'], ['placeholder' => 'Shop new arrivals']) ?>
    <?= field('link', 'Button link', $b['link'], ['placeholder' => '/shop/sets', 'help' => 'A path on the store such as /shop?sale=1.']) ?>
    <?= field('bg_color', 'Background colour', $b['bg_color'] ?: '#ca2329', ['type' => 'color', 'help' => 'Used behind text and when there is no image.']) ?>
    <?= field('sort', 'Order', $b['sort'], ['type' => 'number', 'help' => 'Lower numbers show first.']) ?>
    <?= field('starts_at', 'Show from', $dtOut($b['starts_at']), ['type' => 'datetime-local', 'help' => 'Optional.']) ?>
    <?= field('ends_at', 'Show until', $dtOut($b['ends_at']), ['type' => 'datetime-local', 'help' => 'Optional.']) ?>
    <label class="field span2"><span>Image for phones (optional)</span>
      <input type="file" name="image_mobile" accept="image/jpeg,image/png,image/webp">
      <small class="help">A taller crop for small screens. Without it, the main image is used on phones too.</small>
      <?php if (!empty($b['image_mobile'])): ?><span class="row mt"><img src="<?= e(upload_url($b['image_mobile'])) ?>" alt="" style="height:70px;border-radius:8px"><label class="check"><input type="checkbox" name="remove_image_mobile" value="1"> Remove phone image</label></span><?php endif; ?>
    </label>
    <div class="span2">
      <?= toggle_field('show_text', 'Show the title, subtitle and button on the banner', (bool) ($b['show_text'] ?? !str_starts_with((string) $b['position'], 'home_')), 'Prints the text over the left side of the image. Switch it off when the image is finished artwork with its own text; a title is then used only as the image description.') ?>
    </div>
    <label class="field span2"><span>Image</span>
      <input type="file" name="image" accept="image/jpeg,image/png,image/webp" data-preview="#bannerPreview">
      <small class="help">JPG, PNG or WEBP up to 5 MB. Main banner 1966×835 px, offer strip 1920×150 px, slim wide banner 2000×415 px, banner cards 1000×1000 px, collection 1600×700 px.</small>
      <div id="bannerPreview"></div>
    </label>
    <div class="span2">
      <?php if ($b['image']): ?>
        <img class="banner-thumb" style="width:240px;height:112px" src="<?= e(upload_url($b['image'])) ?>" alt="">
        <label class="check" style="margin-top:8px"><input type="checkbox" name="remove_image" value="1"> Remove the current image</label>
      <?php else: ?>
        <div class="note">No image uploaded. The background colour will be used.</div>
      <?php endif; ?>
    </div>
  </div>
  <div class="mt"><?= toggle_field('active', 'Visible on the storefront', (bool) $b['active'], 'Hidden banners stay saved here for later use.') ?></div>
  <div class="form-actions"><button class="btn btn-primary"><?= $editing ? 'Save banner' : 'Create banner' ?></button><a class="btn btn-ghost" href="banners.php">Cancel</a></div>
</form>
<?php endif; ?>

<?php foreach (BANNER_POSITIONS as $pos => [$label, $hint]): $list = $byPos[$pos] ?? []; ?>
<div class="card flush mb">
  <div class="card-head" style="padding-bottom:14px"><div><h3><?= e($label) ?></h3><p><?= e($hint) ?></p></div><a class="btn btn-sm" href="banners.php?new=1&amp;position=<?= e($pos) ?>"><?= icon('plus', 14) ?> Add</a></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Banner</th><th>Text</th><th>Link</th><th class="c">Order</th><th>Schedule</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($list as $r):
        $state = !$r['active'] ? ['Hidden', 'grey'] : ($r['ends_at'] && $r['ends_at'] < $now ? ['Ended', 'red'] : ($r['starts_at'] && $r['starts_at'] > $now ? ['Scheduled', 'blue'] : ['Live', 'green']));
    ?>
      <tr>
        <td><?php if ($r['image']): ?><img class="banner-thumb" src="<?= e(upload_url($r['image'])) ?>" alt=""><?php else: ?><div class="banner-swatch" style="background:<?= e($r['bg_color'] ?: '#ca2329') ?>">No image</div><?php endif; ?></td>
        <td><b><?= $r['title'] ? e((string) $r['title']) : '<span class="muted">No title</span>' ?></b><small><?= e((string) ($r['eyebrow'] ?: $r['subtitle'])) ?></small></td>
        <td><?= $r['link'] ? '<span class="mono">' . e($r['link']) . '</span><small>' . e((string) $r['cta_text']) . '</small>' : '<span class="muted">—</span>' ?></td>
        <td class="c"><?= (int) $r['sort'] ?></td>
        <td class="nowrap"><?= $r['starts_at'] || $r['ends_at'] ? e(($r['starts_at'] ? dt($r['starts_at'], 'd M') : 'Now') . ' → ' . ($r['ends_at'] ? dt($r['ends_at'], 'd M Y') : 'No end')) : '<span class="muted">Always</span>' ?></td>
        <td><?= badge($state[0], $state[1]) ?></td>
        <td><div class="actions">
          <a class="btn btn-sm" href="banners.php?edit=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm"><?= $r['active'] ? 'Hide' : 'Show' ?></button></form>
          <form method="post" data-confirm="Delete this banner?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash', 14) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; if (!$list): ?>
      <tr><td colspan="7" class="c muted" style="padding:30px">No banners in this position yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php endforeach; ?>
<?php layout_end();
