<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('messages');

if (is_post()) {
    $id = (int) post('id');
    $m = db_row('SELECT * FROM contact_messages WHERE id = ?', [$id]);
    $action = (string) post('action');
    if ($m && $action === 'reply') {
        $body = (string) post('body');
        if ($body === '') {
            flash('Write a reply first.', 'error');
        } else {
            $subject = 'Re: ' . ($m['subject'] ?: 'Your enquiry') . ' — SHE IGNITES';
            $inner = '<p>Hi ' . e(explode(' ', $m['name'])[0]) . ',</p><p>' . nl2br(e($body)) . '</p><p style="color:#9b8b85;font-size:13px;border-top:1px solid #eee;padding-top:12px;margin-top:20px">You wrote: ' . nl2br(e(mb_strimwidth($m['message'], 0, 600, '…'))) . '</p>';
            Mailer::queue($m['email'], $subject, Mailer::layout($subject, $inner), $m['name'], 'enquiry_reply', ['contact_id' => $id]);
            db_update('contact_messages', ['status' => 'replied'], 'id = ?', [$id]);
            audit('enquiry_replied', 'message', $id);
            flash('Reply queued to ' . e($m['email']) . '.');
        }
    } elseif ($m && in_array($action, ['new', 'read', 'replied'], true)) {
        db_update('contact_messages', ['status' => $action], 'id = ?', [$id]);
    } elseif ($m && $action === 'delete') {
        dbq('DELETE FROM contact_messages WHERE id = ?', [$id]);
        flash('Enquiry deleted.');
        redirect('messages.php');
    }
    redirect(url_with([]));
}

$status = get('status');
$where = ['1=1'];
$params = [];
if (in_array($status, ['new', 'read', 'replied'], true)) {
    $where[] = 'status = ?';
    $params[] = $status;
}
if (($q = get('q')) !== '') {
    $where[] = '(name LIKE ? OR email LIKE ? OR message LIKE ? OR order_no LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$w = implode(' AND ', $where);
$per = 20;
$total = (int) db_val("SELECT COUNT(*) FROM contact_messages WHERE $w", $params);
$rows = db_all("SELECT * FROM contact_messages WHERE $w ORDER BY id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
$counts = array_column(db_all('SELECT status, COUNT(*) AS n FROM contact_messages GROUP BY status'), 'n', 'status');

$open = (int) get('open');
$cur = $open ? db_row('SELECT * FROM contact_messages WHERE id = ?', [$open]) : null;
if ($cur && $cur['status'] === 'new') {
    db_update('contact_messages', ['status' => 'read'], 'id = ?', [$cur['id']]);
    $cur['status'] = 'read';
}

layout_start('Enquiries', 'messages.php', ['subtitle' => 'Messages from the contact form and hand-offs from the AI assistant.']);
?>
<div class="chips">
  <?php foreach (['' => 'All', 'new' => 'New', 'read' => 'Read', 'replied' => 'Replied'] as $k => $label): ?>
    <a class="chip<?= $status === $k ? ' on' : '' ?>" href="messages.php<?= $k ? '?status=' . $k : '' ?>"><?= $label ?> <b><?= $k === '' ? array_sum($counts) : (int) ($counts[$k] ?? 0) ?></b></a>
  <?php endforeach; ?>
</div>
<div class="grid <?= $cur ? 'g-3-2' : '' ?>">
  <div class="card flush">
    <form class="filters" method="get" style="padding:14px 16px 0;margin-bottom:10px"><input type="hidden" name="status" value="<?= e($status) ?>"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, email, order or text"><button class="btn btn-dark">Search</button></form>
    <div class="table-wrap"><table class="t">
      <thead><tr><th>From</th><th>Message</th><th>Status</th><th>Received</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $m): ?>
        <tr<?= $cur && (int) $cur['id'] === (int) $m['id'] ? ' style="background:#fbf3f3"' : '' ?>>
          <td><a href="<?= e(url_with(['open' => $m['id']])) ?>"><b><?= e($m['name']) ?></b></a><small><?= e($m['email']) ?></small></td>
          <td><a href="<?= e(url_with(['open' => $m['id']])) ?>" style="color:inherit"><?= $m['status'] === 'new' ? '<b>' : '' ?><?= e((string) ($m['subject'] ?: 'Enquiry')) ?><?= $m['status'] === 'new' ? '</b>' : '' ?><small><?= e(mb_strimwidth($m['message'], 0, 90, '…')) ?></small></a></td>
          <td><?= status_badge($m['status']) ?></td>
          <td class="nowrap muted"><?= ago($m['created_at']) ?></td>
        </tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="4" class="c muted" style="padding:44px">No enquiries yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?= pagination($total, $per) ?>
  </div>
  <?php if ($cur): ?>
    <div class="card" style="align-self:start;position:sticky;top:82px">
      <div class="card-head"><div><h3><?= e((string) ($cur['subject'] ?: 'Enquiry')) ?></h3><p><?= dt($cur['created_at']) ?></p></div><?= status_badge($cur['status']) ?></div>
      <p style="margin:0 0 10px"><b><?= e($cur['name']) ?></b> · <a href="mailto:<?= e($cur['email']) ?>"><?= e($cur['email']) ?></a><?= $cur['phone'] ? ' · <a target="_blank" rel="noopener" href="https://wa.me/91' . e(preg_replace('/\D/', '', $cur['phone'])) . '">' . e($cur['phone']) . '</a>' : '' ?>
        <?= $cur['order_no'] ? '<br>Order <a href="order.php?no=' . e($cur['order_no']) . '">' . e($cur['order_no']) . '</a>' : '' ?></p>
      <div class="note mb" style="white-space:pre-wrap"><?= e($cur['message']) ?></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $cur['id'] ?>"><input type="hidden" name="action" value="reply">
        <?= textarea_field('body', 'Reply by email', '', ['rows' => 6, 'placeholder' => 'Type your reply. It is sent in the store email template.']) ?>
        <div class="row mt"><button class="btn btn-primary"><?= icon('send', 16) ?> Send reply</button></div>
      </form>
      <div class="row mt" style="border-top:1px solid var(--line);padding-top:12px">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $cur['id'] ?>"><input type="hidden" name="action" value="<?= $cur['status'] === 'replied' ? 'read' : 'replied' ?>"><button class="btn btn-sm"><?= $cur['status'] === 'replied' ? 'Reopen' : 'Mark as handled' ?></button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $cur['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger" data-confirm="Delete this enquiry?">Delete</button></form>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php layout_end();
