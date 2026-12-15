<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('settings');

$tab = in_array(get('tab'), ['queue', 'log'], true) ? get('tab') : 'queue';

if (is_post()) {
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'process') {
        if (!cfg('mail.enabled')) {
            flash('SMTP is switched off, so nothing was sent. Enable it in <a href="integrations.php?tab=email">Integrations → Email</a>.', 'error');
        } else {
            [$sent, $failed] = Mailer::processQueue(40);
            audit('email_queue_processed', 'email', '', ['sent' => $sent, 'failed' => $failed]);
            flash("Queue processed: $sent sent, $failed failed.", $failed ? 'warn' : 'success');
        }
        redirect('emails.php');
    }
    if ($action === 'retry_one' && $id) {
        dbq("UPDATE email_queue SET status = 'pending', attempts = 0, last_error = NULL, scheduled_at = NOW() WHERE id = ? AND status IN ('failed','retry')", [$id]);
        flash('Message moved back to the front of the queue.');
        redirect('emails.php?' . http_build_query(array_filter(['status' => get('status'), 'q' => get('q')])));
    }
    if ($action === 'retry_failed') {
        $n = dbq("UPDATE email_queue SET status = 'pending', attempts = 0, last_error = NULL, scheduled_at = NOW() WHERE status = 'failed'")->rowCount();
        audit('email_retry_failed', 'email', '', ['count' => $n]);
        flash($n . ' failed message' . ($n === 1 ? '' : 's') . ' queued again.');
        redirect('emails.php');
    }
    if ($action === 'retry_all') {
        $n = dbq("UPDATE email_queue SET status = 'pending', attempts = 0, last_error = NULL, scheduled_at = NOW() WHERE status IN ('failed','retry')")->rowCount();
        audit('email_retry_all', 'email', '', ['count' => $n]);
        flash($n . ' message' . ($n === 1 ? '' : 's') . ' reset and queued again.');
        redirect('emails.php');
    }
    if ($action === 'delete' && $id) {
        dbq('DELETE FROM email_queue WHERE id = ?', [$id]);
        audit('email_deleted', 'email', $id);
        flash('Message deleted.');
        redirect('emails.php?' . http_build_query(array_filter(['status' => get('status'), 'q' => get('q')])));
    }
    if ($action === 'purge_sent') {
        $n = dbq("DELETE FROM email_queue WHERE status = 'sent' AND sent_at < DATE_SUB(NOW(), INTERVAL 30 DAY)")->rowCount();
        dbq('DELETE FROM email_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)');
        audit('email_purged', 'email', '', ['count' => $n]);
        flash($n . ' sent message' . ($n === 1 ? '' : 's') . ' older than 30 days removed.');
        redirect('emails.php');
    }
    redirect('emails.php');
}

$counts = ['pending' => 0, 'sending' => 0, 'retry' => 0, 'sent' => 0, 'failed' => 0];
foreach (db_all('SELECT status, COUNT(*) AS n FROM email_queue GROUP BY status') as $r) {
    $counts[$r['status']] = (int) $r['n'];
}
$waiting = $counts['pending'] + $counts['retry'];

layout_start('Email log', 'emails.php', [
    'subtitle' => 'Every email the store sends goes through this queue: order updates, automations, campaigns and password resets.',
    'actions' => '<a class="btn" href="integrations.php?tab=email">' . icon('plug', 16) . ' SMTP settings</a>'
        . '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="process"><button class="btn btn-primary">' . icon('send', 16) . ' Process queue now' . ($waiting ? ' (' . $waiting . ')' : '') . '</button></form>',
]);
if (!cfg('mail.enabled')): ?>
  <div class="note warn mb"><?= icon('alert', 16) ?> <b>Email is being held.</b> SMTP is switched off, so <?= $waiting ?> message<?= $waiting === 1 ? ' is' : 's are' ?> waiting safely in the queue. Nothing is lost: they are delivered as soon as you enable SMTP in <a href="integrations.php?tab=email">Integrations → Email</a>.</div>
<?php endif;
echo tabs(['queue' => 'Queue', 'log' => 'Delivery log'], $tab);

if ($tab === 'queue'):
    $status = isset($counts[get('status')]) ? get('status') : '';
    $q = get('q');
    $where = ['1 = 1'];
    $params = [];
    if ($status !== '') {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    if ($q !== '') {
        $where[] = '(to_email LIKE ? OR subject LIKE ?)';
        $params[] = '%' . $q . '%';
        $params[] = '%' . $q . '%';
    }
    $w = implode(' AND ', $where);
    $per = 25;
    $total = (int) db_val("SELECT COUNT(*) FROM email_queue WHERE $w", $params);
    $rows = db_all("SELECT id, to_email, to_name, subject, type, status, attempts, last_error, scheduled_at, sent_at, created_at FROM email_queue WHERE $w ORDER BY id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
    $viewId = (int) get('view');
    $view = $viewId ? db_row('SELECT * FROM email_queue WHERE id = ?', [$viewId]) : null;
    $labels = ['pending' => 'Waiting', 'retry' => 'Retrying', 'sending' => 'Sending', 'sent' => 'Sent', 'failed' => 'Failed'];
?>
<div class="split mb" style="flex-wrap:wrap">
  <div class="chips" style="margin:0">
    <a class="chip<?= $status === '' ? ' on' : '' ?>" href="<?= e(url_with(['status' => null, 'page' => null, 'view' => null])) ?>">All <b><?= array_sum($counts) ?></b></a>
    <?php foreach ($labels as $k => $label): if ($k === 'sending' && !$counts[$k]) { continue; } ?>
      <a class="chip<?= $status === $k ? ' on' : '' ?>" href="<?= e(url_with(['status' => $k, 'page' => null, 'view' => null])) ?>"><?= $label ?> <b><?= $counts[$k] ?></b></a>
    <?php endforeach; ?>
  </div>
  <div class="row">
    <form method="get" class="row"><?php if ($status): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search recipient or subject" style="width:240px;height:32px"><button class="btn btn-sm">Search</button></form>
    <?php if ($counts['failed']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry_failed"><button class="btn btn-sm"><?= icon('refresh', 14) ?> Retry failed</button></form><?php endif; ?>
    <?php if ($counts['failed'] + $counts['retry']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry_all"><button class="btn btn-sm">Retry all now</button></form><?php endif; ?>
    <?php if ($counts['sent']): ?><form method="post" data-confirm="Remove sent messages older than 30 days from the queue?"><?= csrf_field() ?><input type="hidden" name="action" value="purge_sent"><button class="btn btn-sm">Clean up old</button></form><?php endif; ?>
  </div>
</div>
<div class="grid <?= $view ? 'g2' : '' ?>">
  <div class="card flush">
    <div class="table-wrap"><table class="t">
      <thead><tr><th>Recipient</th><th>Subject</th><th>Status</th><th class="c">Tries</th><th>Queued</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr<?= $view && (int) $view['id'] === (int) $r['id'] ? ' style="background:var(--rose-soft)"' : '' ?>>
          <td><b><?= e($r['to_email']) ?></b><small><?= e((string) $r['to_name']) ?></small></td>
          <td><a href="<?= e(url_with(['view' => $r['id']])) ?>"><?= e(mb_strimwidth((string) $r['subject'], 0, 60, '…')) ?></a><small><?= e(str_replace(['automation:', 'campaign:'], ['Automation · ', 'Campaign #'], (string) $r['type'])) ?></small></td>
          <td><?= badge($labels[$r['status']] ?? ucfirst($r['status']), ['pending' => 'amber', 'retry' => 'amber', 'sending' => 'blue', 'sent' => 'green', 'failed' => 'red'][$r['status']] ?? 'grey') ?><?= $r['last_error'] ? '<small title="' . e($r['last_error']) . '">' . e(mb_strimwidth((string) $r['last_error'], 0, 70, '…')) . '</small>' : '' ?></td>
          <td class="c"><?= (int) $r['attempts'] ?></td>
          <td class="nowrap muted"><?= e(ago($r['created_at'])) ?><?= $r['sent_at'] ? '<small>sent ' . e(dt($r['sent_at'], 'd M, h:i A')) . '</small>' : ($r['status'] === 'retry' ? '<small>next try ' . e(dt($r['scheduled_at'], 'h:i A')) . '</small>' : '') ?></td>
          <td><div class="actions">
            <a class="btn btn-sm" href="<?= e(url_with(['view' => $r['id']])) ?>" aria-label="View"><?= icon('eye', 14) ?></a>
            <?php if (in_array($r['status'], ['failed', 'retry'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry_one"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm">Retry</button></form><?php endif; ?>
            <form method="post" data-confirm="Delete this message? It will not be sent."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash', 14) ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; if (!$rows): ?>
        <tr><td colspan="6" class="c muted" style="padding:40px"><?= $q !== '' || $status !== '' ? 'No messages match these filters.' : 'No emails yet. Order confirmations and other messages will be listed here.' ?></td></tr>
      <?php endif; ?>
      </tbody>
    </table></div>
    <?= pagination($total, $per) ?>
  </div>
  <?php if ($view): ?>
  <div class="card">
    <div class="card-head"><div><h3><?= e($view['subject']) ?></h3><p>To <?= e($view['to_email']) ?> · queued <?= e(dt($view['created_at'])) ?></p></div><a class="btn btn-sm" href="<?= e(url_with(['view' => null])) ?>">Close</a></div>
    <?php if ($view['last_error']): ?><div class="note warn mb"><b>Last error:</b> <?= e($view['last_error']) ?></div><?php endif; ?>
    <iframe class="preview-frame" sandbox title="Email content" style="height:640px" srcdoc="<?= e((string) $view['body_html']) ?>"></iframe>
  </div>
  <?php endif; ?>
</div>

<?php else:
    $status = in_array(get('status'), ['sent', 'failed'], true) ? get('status') : '';
    $where = $status ? 'status = ?' : '1 = 1';
    $params = $status ? [$status] : [];
    $per = 40;
    $total = (int) db_val("SELECT COUNT(*) FROM email_log WHERE $where", $params);
    $rows = db_all("SELECT * FROM email_log WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
    $lc = array_column(db_all('SELECT status, COUNT(*) AS n FROM email_log GROUP BY status'), 'n', 'status');
?>
<div class="chips">
  <a class="chip<?= $status === '' ? ' on' : '' ?>" href="emails.php?tab=log">All attempts <b><?= array_sum(array_map('intval', $lc)) ?></b></a>
  <a class="chip<?= $status === 'sent' ? ' on' : '' ?>" href="emails.php?tab=log&amp;status=sent">Delivered to server <b><?= (int) ($lc['sent'] ?? 0) ?></b></a>
  <a class="chip<?= $status === 'failed' ? ' on' : '' ?>" href="emails.php?tab=log&amp;status=failed">Failed attempts <b><?= (int) ($lc['failed'] ?? 0) ?></b></a>
</div>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>When</th><th>Recipient</th><th>Subject</th><th class="c">Attempt</th><th>Result</th><th>Server reply</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="nowrap muted"><?= e(dt($r['created_at'], 'd M Y, h:i:s A')) ?></td>
        <td><?= e($r['to_email']) ?></td>
        <td><?= e(mb_strimwidth((string) $r['subject'], 0, 60, '…')) ?></td>
        <td class="c"><?= (int) $r['attempt'] ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><small style="color:inherit"><?= e((string) ($r['error'] ?: 'Accepted')) ?></small></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="6" class="c muted" style="padding:40px">No delivery attempts recorded yet. Each attempt to hand a message to the mail server is logged here.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>
<?php endif; ?>
<?php layout_end();
