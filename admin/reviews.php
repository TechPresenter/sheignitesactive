<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/stats.php';
$me = require_admin('reviews');

if (is_post()) {
    $action = (string) post('action');
    $ids = array_map('intval', (array) ($_POST['ids'] ?? (post('id') ? [post('id')] : [])));
    if ($action === 'purge_demo') {
        $n = dbq('DELETE FROM reviews WHERE customer_id IS NULL AND order_id IS NULL')->rowCount();
        audit('reviews_demo_removed', 'review', '', ['count' => $n]);
        flash("$n demo review" . ($n === 1 ? '' : 's') . ' removed.');
    } elseif ($action === 'reply' && $ids) {
        db_update('reviews', ['reply' => (string) post('reply') ?: null, 'replied_at' => post('reply') !== '' ? now() : null], 'id = ?', [$ids[0]]);
        flash('Reply saved.');
    } elseif (in_array($action, ['approved', 'rejected', 'pending'], true) && $ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        dbq("UPDATE reviews SET status = ? WHERE id IN ($in)", array_merge([$action], $ids));
        audit('reviews_' . $action, 'review', implode(',', $ids));
        flash(count($ids) . ' review' . (count($ids) === 1 ? '' : 's') . ' marked ' . $action . '.');
    } elseif ($action === 'delete' && $ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        dbq("DELETE FROM reviews WHERE id IN ($in)", $ids);
        flash('Review deleted.');
    }
    redirect(url_with([]));
}

$status = get('status', 'pending');
$where = ['1=1'];
$params = [];
if ($status === 'demo') {
    $where[] = 'r.customer_id IS NULL AND r.order_id IS NULL';
} elseif (in_array($status, ['pending', 'approved', 'rejected'], true)) {
    $where[] = 'r.status = ?';
    $params[] = $status;
}
if ((int) get('rating') >= 1) {
    $where[] = 'r.rating = ?';
    $params[] = (int) get('rating');
}
if (($q = get('q')) !== '') {
    $where[] = '(r.name LIKE ? OR r.body LIKE ? OR p.name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$w = implode(' AND ', $where);
$per = 20;
$total = (int) db_val("SELECT COUNT(*) FROM reviews r JOIN products p ON p.id = r.product_id WHERE $w", $params);
$rows = db_all("SELECT r.*, p.name AS product, p.slug FROM reviews r JOIN products p ON p.id = r.product_id WHERE $w ORDER BY r.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);

$counts = array_column(db_all('SELECT status, COUNT(*) AS n FROM reviews GROUP BY status'), 'n', 'status');
$demo = (int) db_val('SELECT COUNT(*) FROM reviews WHERE customer_id IS NULL AND order_id IS NULL');
$avg = (float) db_val("SELECT COALESCE(AVG(rating),0) FROM reviews WHERE status = 'approved'");
$dist = array_column(db_all("SELECT rating, COUNT(*) AS n FROM reviews WHERE status = 'approved' GROUP BY rating"), 'n', 'rating');
$approved = (int) ($counts['approved'] ?? 0);
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';

layout_start('Reviews', 'reviews.php', ['subtitle' => 'Approve, reply to and manage product reviews. Only approved reviews show on the storefront.']);
?>
<?php if ($demo > 0): ?>
  <div class="note warn mb split">
    <span><b><?= $demo ?> demo reviews</b> were added so the storefront could be previewed. They are not from real customers — remove them before the store goes live.</span>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="purge_demo"><button class="btn btn-sm btn-danger" data-confirm="Delete all <?= $demo ?> demo reviews?">Remove demo reviews</button></form>
  </div>
<?php endif; ?>
<div class="grid g-1-2 mb">
  <div class="card">
    <div class="card-head"><h3>Store rating</h3></div>
    <div style="font-size:40px;font-weight:700;line-height:1"><?= $approved ? number_format($avg, 1) : '—' ?> <span style="font-size:18px"><?= stars($avg) ?></span></div>
    <p class="muted" style="margin:6px 0 0"><?= $approved ?> approved review<?= $approved === 1 ? '' : 's' ?> · <?= (int) ($counts['pending'] ?? 0) ?> waiting</p>
  </div>
  <div class="card">
    <?php for ($s = 5; $s >= 1; $s--): $n = (int) ($dist[$s] ?? 0); ?>
      <div class="row" style="margin-bottom:6px;flex-wrap:nowrap"><span style="width:46px" class="nowrap"><?= $s ?> ★</span><span class="bar" style="flex:1"><i style="width:<?= $approved ? round($n / $approved * 100) : 0 ?>%"></i></span><span style="width:34px" class="r muted"><?= $n ?></span></div>
    <?php endfor; ?>
  </div>
</div>
<div class="chips">
  <?php foreach (['pending' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $label): ?>
    <a class="chip<?= $status === $k ? ' on' : '' ?>" href="reviews.php?status=<?= $k ?>"><?= $label ?> <b><?= $k === 'all' ? array_sum($counts) : (int) ($counts[$k] ?? 0) ?></b></a>
  <?php endforeach; if ($demo): ?><a class="chip<?= $status === 'demo' ? ' on' : '' ?>" href="reviews.php?status=demo">Demo content <b><?= $demo ?></b></a><?php endif; ?>
</div>
<form class="filters" method="get">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search reviewer, product or text">
  <select name="rating" data-autosubmit><option value="">Any rating</option><?php for ($s = 5; $s >= 1; $s--): ?><option value="<?= $s ?>"<?= (int) get('rating') === $s ? ' selected' : '' ?>><?= $s ?> stars</option><?php endfor; ?></select>
  <button class="btn btn-dark">Search</button>
</form>

<?php if (!$rows): ?>
  <div class="card empty"><h3>No reviews here</h3><p>New reviews from customers land in “Awaiting approval”.</p></div>
<?php endif; ?>
<?php foreach ($rows as $r): ?>
  <div class="card">
    <div class="split" style="align-items:flex-start">
      <div>
        <?= stars((int) $r['rating']) ?> <b style="margin-left:6px"><?= e((string) $r['title']) ?></b>
        <div class="muted" style="font-size:12.5px;margin-top:2px"><?= e($r['name']) ?> · <?= dt($r['created_at'], 'd M Y') ?> · on <a target="_blank" href="<?= e($base) ?>product/<?= e($r['slug']) ?>"><?= e($r['product']) ?></a></div>
      </div>
      <div class="row"><?= $r['verified'] ? badge('Verified buyer', 'green') : badge('Unverified', 'grey') ?><?= $r['customer_id'] === null && $r['order_id'] === null ? badge('Demo', 'amber') : '' ?><?= status_badge($r['status']) ?></div>
    </div>
    <p style="margin:12px 0"><?= nl2br(e((string) $r['body'])) ?></p>
    <?php if ($r['reply']): ?><div class="note mb"><b>Store reply:</b> <?= nl2br(e($r['reply'])) ?></div><?php endif; ?>
    <div class="row">
      <?php foreach (['approved' => ['Approve', 'btn-primary'], 'rejected' => ['Reject', ''], 'pending' => ['Move to pending', 'btn-ghost']] as $to => [$label, $cls]): if ($r['status'] === $to) { continue; } ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="action" value="<?= $to ?>"><button class="btn btn-sm <?= $cls ?>"><?= $label ?></button></form>
      <?php endforeach; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger" data-confirm="Delete this review permanently?"><?= icon('trash', 14) ?></button></form>
      <details style="flex:1;min-width:260px"><summary class="link-btn" style="cursor:pointer;display:inline-block"><?= $r['reply'] ? 'Edit reply' : 'Reply publicly' ?></summary>
        <form method="post" class="mt"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="action" value="reply">
          <textarea name="reply" rows="2" placeholder="Thank the customer or address their concern"><?= e((string) $r['reply']) ?></textarea>
          <button class="btn btn-sm mt">Save reply</button>
        </form>
      </details>
    </div>
  </div>
<?php endforeach; ?>
<?php if ($rows): ?><div class="card flush mt"><?= pagination($total, $per) ?></div><?php endif; ?>
<?php layout_end();
