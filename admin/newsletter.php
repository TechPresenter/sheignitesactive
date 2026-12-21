<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('marketing');

$tab = in_array(get('tab'), ['subscribers', 'compose', 'history'], true) ? get('tab') : 'subscribers';

const NL_AUDIENCES = [
    'subscribers' => 'Newsletter subscribers',
    'customers'   => 'All customers with an account',
    'buyers'      => 'Customers who have placed an order',
];

/** @return array<int, array{email:string, name:?string}> */
function nl_recipients(string $audience): array
{
    return match ($audience) {
        'customers' => db_all('SELECT email, name FROM customers WHERE active = 1 ORDER BY id'),
        'buyers'    => db_all("SELECT o.email, MAX(o.name) AS name FROM orders o WHERE o.status NOT IN ('cancelled') GROUP BY o.email ORDER BY MAX(o.id)"),
        default     => db_all('SELECT s.email, (SELECT c.name FROM customers c WHERE c.email = s.email LIMIT 1) AS name FROM newsletter_subscribers s WHERE s.active = 1 ORDER BY s.id'),
    };
}

function nl_render(string $body, ?string $name): string
{
    $full = trim((string) $name) !== '' ? trim((string) $name) : 'there';
    $url = rtrim((string) cfg('app.url'), '/');
    return Automation::render($body, [
        'name' => $full, 'first_name' => explode(' ', $full)[0], 'store_name' => (string) Settings::get('store_name', 'SHE IGNITES'),
        'shop_url' => $url . '/shop', 'site_url' => $url, 'coupon_code' => (string) Settings::get('recovery_coupon', 'IGNITE10'),
    ], false);
}

if (is_post()) {
    $action = (string) post('action');

    if ($action === 'toggle_sub') {
        dbq('UPDATE newsletter_subscribers SET active = 1 - active WHERE id = ?', [(int) post('id')]);
        flash('Subscriber updated.');
        redirect('newsletter.php?tab=subscribers');
    }
    if ($action === 'delete_sub') {
        dbq('DELETE FROM newsletter_subscribers WHERE id = ?', [(int) post('id')]);
        audit('subscriber_deleted', 'newsletter', (int) post('id'));
        flash('Subscriber removed.');
        redirect('newsletter.php?tab=subscribers');
    }
    if ($action === 'add_sub') {
        $email = strtolower((string) post('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Enter a valid email address.', 'error');
        } else {
            dbq('INSERT INTO newsletter_subscribers (email, source, active, created_at) VALUES (?, "admin", 1, ?) ON DUPLICATE KEY UPDATE active = 1', [$email, now()]);
            audit('subscriber_added', 'newsletter', $email);
            flash(e($email) . ' is subscribed.');
        }
        redirect('newsletter.php?tab=subscribers');
    }
    if (in_array($action, ['send_test', 'queue_campaign'], true)) {
        $subject = mb_substr((string) post('subject'), 0, 255);
        $body = (string) ($_POST['body_html'] ?? '');
        $audience = isset(NL_AUDIENCES[post('audience')]) ? (string) post('audience') : 'subscribers';
        $_SESSION['nl_draft'] = ['subject' => $subject, 'body_html' => $body, 'audience' => $audience];
        if ($subject === '' || trim($body) === '') {
            flash('Write a subject and a message before sending.', 'error');
            redirect('newsletter.php?tab=compose');
        }
        if ($action === 'send_test') {
            Mailer::queue($me['email'], '[Test] ' . nl_render($subject, $me['name']), Mailer::layout($subject, nl_render($body, $me['name']), 'campaign'), $me['name'], 'campaign:test');
            flash('Test queued to ' . e($me['email']) . '. It is delivered on the next queue run' . (cfg('mail.enabled') ? '.' : ' once SMTP is switched on.'));
            redirect('newsletter.php?tab=compose');
        }
        $recipients = nl_recipients($audience);
        if (!$recipients) {
            flash('That audience has no recipients yet.', 'error');
            redirect('newsletter.php?tab=compose');
        }
        $campaignId = db_insert('campaigns', ['subject' => $subject, 'body_html' => $body, 'audience' => $audience, 'recipients' => 0, 'admin_id' => $me['id'], 'created_at' => now(), 'channel' => 'email']);
        $seen = [];
        foreach ($recipients as $r) {
            $email = strtolower(trim((string) $r['email']));
            if (isset($seen[$email]) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            if (Mailer::isUnsubscribed($email)) {
                continue;
            }
            $seen[$email] = true;
            Mailer::queue($email, nl_render($subject, $r['name']), Mailer::layout($subject, nl_render($body, $r['name']) . Mailer::unsubscribeFooter($email), 'campaign'), $r['name'] ?: null, 'campaign:' . $campaignId, ['campaign' => $campaignId]);
        }
        db_update('campaigns', ['recipients' => count($seen)], 'id = ?', [$campaignId]);
        audit('campaign_queued', 'campaign', $campaignId, ['recipients' => count($seen), 'audience' => $audience]);
        unset($_SESSION['nl_draft']);
        flash('Campaign queued for ' . count($seen) . ' recipient' . (count($seen) === 1 ? '' : 's') . '. Emails go out in batches on each queue run.');
        redirect('newsletter.php?tab=history');
    }
    redirect('newsletter.php');
}

if ($tab === 'subscribers' && get('export') === '1') {
    csv_export('newsletter-subscribers', ['Email', 'Source', 'Active', 'Subscribed at'],
        db_all('SELECT email, source, IF(active = 1, "yes", "no") AS active, created_at FROM newsletter_subscribers ORDER BY id DESC'));
}

$subTotal = (int) db_val('SELECT COUNT(*) FROM newsletter_subscribers WHERE active = 1');
layout_start('Email campaigns', 'newsletter.php', [
    'subtitle' => 'Newsletter subscribers and one-off email campaigns. Automatic emails such as order confirmations live in Automations.',
    'actions' => '<a class="btn" href="newsletter.php?tab=subscribers&amp;export=1">' . icon('download', 16) . ' Export subscribers</a><a class="btn btn-primary" href="newsletter.php?tab=compose">' . icon('send', 16) . ' New campaign</a>',
]);
echo tabs(['subscribers' => 'Subscribers', 'compose' => 'Compose', 'history' => 'History'], $tab);

if ($tab === 'subscribers'):
    $q = get('q');
    $where = '1 = 1';
    $params = [];
    if ($q !== '') {
        $where .= ' AND email LIKE ?';
        $params[] = '%' . $q . '%';
    }
    $per = 30;
    $total = (int) db_val("SELECT COUNT(*) FROM newsletter_subscribers WHERE $where", $params);
    $rows = db_all("SELECT * FROM newsletter_subscribers WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
?>
<div class="filters">
  <form method="get" class="row"><input type="hidden" name="tab" value="subscribers"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by email"><button class="btn">Search</button><?php if ($q !== ''): ?><a class="btn btn-ghost" href="newsletter.php?tab=subscribers">Clear</a><?php endif; ?></form>
  <form method="post" class="row" style="margin-left:auto"><?= csrf_field() ?><input type="hidden" name="action" value="add_sub"><input type="email" name="email" placeholder="Add an email address" required style="width:240px"><button class="btn"><?= icon('plus', 14) ?> Add</button></form>
</div>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Email</th><th>Source</th><th>Status</th><th>Subscribed</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><b><?= e($r['email']) ?></b></td>
        <td><?= e(ucfirst((string) ($r['source'] ?: 'website'))) ?></td>
        <td><?= $r['active'] ? badge('Subscribed', 'green') : badge('Unsubscribed', 'grey') ?></td>
        <td class="nowrap muted"><?= dt($r['created_at'], 'd M Y') ?></td>
        <td><div class="actions">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_sub"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm"><?= $r['active'] ? 'Unsubscribe' : 'Resubscribe' ?></button></form>
          <form method="post" data-confirm="Remove <?= e($r['email']) ?> from the list?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_sub"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm btn-danger" aria-label="Delete"><?= icon('trash', 14) ?></button></form>
        </div></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="5" class="c muted" style="padding:40px"><?= $q !== '' ? 'No subscribers match that search.' : 'No subscribers yet. Sign-ups from the footer form, checkout and registration appear here.' ?></td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>

<?php elseif ($tab === 'compose'):
    $draft = $_SESSION['nl_draft'] ?? ['subject' => '', 'audience' => 'subscribers', 'body_html' => "<h2 style=\"margin:0 0 8px\">Hi {{first_name}},</h2>\n<p>Write your message here.</p>\n<p><a href=\"{{shop_url}}\" style=\"background:#ca2329;color:#ffffff;text-decoration:none;padding:13px 26px;border-radius:999px;display:inline-block;font-weight:600\">Shop now</a></p>"];
    $counts = ['subscribers' => $subTotal, 'customers' => (int) db_val('SELECT COUNT(*) FROM customers WHERE active = 1'), 'buyers' => (int) db_val("SELECT COUNT(DISTINCT email) FROM orders WHERE status NOT IN ('cancelled')")];
    $shell = Mailer::layout('Preview', '<!--NL_BODY-->', 'campaign');
?>
<?php if (!cfg('mail.enabled')): ?><div class="note warn mb">SMTP is switched off, so campaigns are held in the queue and not delivered. Connect your mail server in <a href="integrations.php?tab=email">Integrations → Email</a>.</div><?php endif; ?>
<div class="grid g2">
  <form method="post" class="card" id="nlForm">
    <?= csrf_field() ?>
    <div class="card-head"><div><h3>Compose</h3><p>The message is wrapped in the branded SHE IGNITES email layout.</p></div></div>
    <?= field('subject', 'Subject', $draft['subject'], ['required' => true, 'placeholder' => 'New drop: the Co-ord Edit', 'attrs' => ['maxlength' => 255]]) ?>
    <div class="mt"><?php
      $opts = [];
      foreach (NL_AUDIENCES as $k => $label) {
          $opts[$k] = $label . ' (' . number_format($counts[$k]) . ')';
      }
      echo select_field('audience', 'Audience', $opts, $draft['audience'], ['help' => 'Duplicate addresses are sent only one email.']);
    ?></div>
    <div class="mt"><?= textarea_field('body_html', 'Message (HTML)', $draft['body_html'], ['rows' => 16, 'mono' => true, 'help' => 'Tokens: <code>{{first_name}}</code> <code>{{name}}</code> <code>{{shop_url}}</code> <code>{{site_url}}</code> <code>{{coupon_code}}</code> <code>{{store_name}}</code>']) ?></div>
    <div class="form-actions">
      <button class="btn" name="action" value="send_test"><?= icon('mail', 16) ?> Send test to me</button>
      <button class="btn btn-primary" name="action" value="queue_campaign" data-confirm="Queue this campaign for the selected audience? This cannot be undone once emails start sending."><?= icon('send', 16) ?> Queue campaign</button>
    </div>
  </form>
  <div class="card">
    <div class="card-head"><div><h3>Preview</h3><p>Updates as you type. Tokens are filled in per recipient when the campaign is queued.</p></div></div>
    <iframe class="preview-frame" id="nlPreview" sandbox title="Email preview" style="height:620px"></iframe>
  </div>
</div>
<script>
(function () {
  var shell = <?= json_encode($shell, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
  var ta = document.getElementById('f_body_html'), frame = document.getElementById('nlPreview'), t;
  function draw() { frame.srcdoc = shell.replace('<!--NL_BODY-->', ta.value); }
  ta.addEventListener('input', function () { clearTimeout(t); t = setTimeout(draw, 250); });
  draw();
})();
</script>

<?php else:
    $per = 20;
    $total = (int) db_val("SELECT COUNT(*) FROM campaigns WHERE channel = 'email'");
    $rows = db_all("SELECT c.*, a.name AS admin_name FROM campaigns c LEFT JOIN admin_users a ON a.id = c.admin_id WHERE c.channel = 'email' ORDER BY c.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per));
    $stats = [];
    foreach (db_all("SELECT type, status, COUNT(*) AS n FROM email_queue WHERE type LIKE 'campaign:%' GROUP BY type, status") as $s) {
        $stats[$s['type']][$s['status']] = (int) $s['n'];
    }
?>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Campaign</th><th>Audience</th><th class="r">Recipients</th><th class="r">Queued</th><th class="r">Sent</th><th class="r">Failed</th><th>Created</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $s = $stats['campaign:' . $r['id']] ?? [];
        $queued = ($s['pending'] ?? 0) + ($s['retry'] ?? 0) + ($s['sending'] ?? 0);
    ?>
      <tr>
        <td><b><?= e($r['subject']) ?></b><small>by <?= e((string) ($r['admin_name'] ?: 'Admin')) ?></small></td>
        <td><?= e(NL_AUDIENCES[$r['audience']] ?? $r['audience']) ?></td>
        <td class="r"><?= number_format((int) $r['recipients']) ?></td>
        <td class="r"><?= $queued ? badge((string) $queued, 'amber') : '0' ?></td>
        <td class="r"><?= ($s['sent'] ?? 0) ? badge((string) $s['sent'], 'green') : '0' ?></td>
        <td class="r"><?= ($s['failed'] ?? 0) ? badge((string) $s['failed'], 'red') : '0' ?></td>
        <td class="nowrap muted"><?= dt($r['created_at']) ?></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="7" class="c muted" style="padding:40px">No campaigns sent yet. Compose one to reach your subscribers.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>
<p class="muted" style="font-size:12.5px">Individual messages and delivery errors are in the <a href="emails.php">email log</a>.</p>
<?php endif; ?>
<?php layout_end();
