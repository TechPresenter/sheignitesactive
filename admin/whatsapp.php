<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('marketing');

$tab = in_array(get('tab'), ['overview', 'campaign', 'log', 'contacts'], true) ? get('tab') : 'overview';
$connected = Snapkio::enabled();

const WA_AUDIENCES = [
    'optin'        => 'Customers who opted in to WhatsApp',
    'optin_buyers' => 'Opted-in customers who have placed an order',
];

function wa_audience(string $audience, int $limit = 0): array
{
    $sql = "SELECT c.id, c.name, c.email, c.phone FROM customers c WHERE c.active = 1 AND c.whatsapp_optin = 1 AND c.phone IS NOT NULL AND c.phone <> ''";
    if ($audience === 'optin_buyers') {
        $sql .= " AND EXISTS (SELECT 1 FROM orders o WHERE o.customer_id = c.id AND o.status NOT IN ('cancelled'))";
    }
    return db_all($sql . ' ORDER BY c.id' . ($limit ? ' LIMIT ' . $limit : ''));
}

if (is_post()) {
    $action = (string) post('action');

    if ($action === 'queue_campaign') {
        $template = preg_replace('/[^a-z0-9_]/', '', strtolower((string) post('template')));
        $audience = isset(WA_AUDIENCES[post('audience')]) ? (string) post('audience') : 'optin';
        $lines = array_values(array_filter(array_map('trim', explode("\n", (string) ($_POST['params'] ?? ''))), fn($l) => $l !== ''));
        $when = (string) post('scheduled_at');
        $scheduledAt = $when !== '' && strtotime($when) ? date('Y-m-d H:i:s', strtotime($when)) : null;
        if ($template === '') {
            flash('Choose or type the name of an approved template.', 'error');
            redirect('whatsapp.php?tab=campaign');
        }
        $people = wa_audience($audience);
        if (!$people) {
            flash('No customers in that audience have opted in to WhatsApp yet.', 'error');
            redirect('whatsapp.php?tab=campaign');
        }
        $campaignId = db_insert('campaigns', [
            'subject' => mb_substr((string) post('name') ?: 'WhatsApp · ' . $template, 0, 255), 'body_html' => implode("\n", $lines), 'audience' => $audience,
            'recipients' => 0, 'admin_id' => $me['id'], 'created_at' => now(), 'channel' => 'whatsapp', 'wa_template' => $template,
        ]);
        $url = rtrim((string) cfg('app.url'), '/');
        $seen = [];
        foreach ($people as $p) {
            $phone = preg_replace('/\D/', '', (string) $p['phone']);
            if (strlen($phone) < 10 || isset($seen[$phone])) {
                continue;
            }
            $seen[$phone] = true;
            $vars = ['name' => $p['name'], 'first_name' => explode(' ', trim((string) $p['name']))[0], 'coupon_code' => (string) Settings::get('recovery_coupon', 'IGNITE10'), 'shop_url' => $url . '/shop', 'site_url' => $url, 'store_name' => (string) Settings::get('store_name', 'SHE IGNITES')];
            Snapkio::queue($phone, $template, array_map(fn($l) => Automation::render($l, $vars, false), $lines), 'campaign:' . $campaignId, $scheduledAt);
        }
        db_update('campaigns', ['recipients' => count($seen)], 'id = ?', [$campaignId]);
        audit('wa_campaign_queued', 'campaign', $campaignId, ['template' => $template, 'recipients' => count($seen)]);
        flash('WhatsApp campaign queued for ' . count($seen) . ' customer' . (count($seen) === 1 ? '' : 's') . ($scheduledAt ? ', scheduled for ' . dt($scheduledAt) : '') . '.' . ($connected ? '' : ' Messages are held until Snapkio is connected.'));
        redirect('whatsapp.php?tab=log');
    }
    if ($action === 'retry_failed') {
        $n = dbq("UPDATE whatsapp_log SET status = 'queued', attempts = 0, error = NULL, scheduled_at = NOW() WHERE status = 'failed'")->rowCount();
        audit('wa_retry_failed', 'whatsapp', '', ['count' => $n]);
        flash($n . ' failed message' . ($n === 1 ? '' : 's') . ' moved back to the queue.');
        redirect('whatsapp.php?tab=log');
    }
    if ($action === 'retry_one') {
        dbq("UPDATE whatsapp_log SET status = 'queued', attempts = 0, error = NULL, scheduled_at = NOW() WHERE id = ? AND status = 'failed'", [(int) post('id')]);
        flash('Message moved back to the queue.');
        redirect('whatsapp.php?tab=log');
    }
    if ($action === 'cancel_queued') {
        $n = dbq("DELETE FROM whatsapp_log WHERE status = 'queued'")->rowCount();
        audit('wa_queue_cleared', 'whatsapp', '', ['count' => $n]);
        flash($n . ' queued message' . ($n === 1 ? '' : 's') . ' cancelled.');
        redirect('whatsapp.php?tab=log');
    }
    if ($action === 'process') {
        if (!$connected) {
            flash('Connect Snapkio first, then send the queue.', 'error');
        } else {
            [$sent, $failed] = Snapkio::processQueue(120);
            flash("Queue processed: $sent sent, $failed failed.", $failed ? 'warn' : 'success');
        }
        redirect('whatsapp.php?tab=log');
    }
    if ($action === 'sync_contacts') {
        if (!$connected) {
            flash('Connect Snapkio first to sync contacts.', 'error');
            redirect('whatsapp.php?tab=contacts');
        }
        $ok = 0;
        $err = '';
        foreach (wa_audience('optin', 200) as $p) {
            try {
                Snapkio::upsertContact((string) $p['phone'], (string) $p['name'], $p['email'], true, 'website');
                $ok++;
            } catch (Throwable $ex) {
                $err = $ex->getMessage();
                break;
            }
        }
        audit('wa_contacts_synced', 'whatsapp', '', ['count' => $ok]);
        flash($err ? 'Synced ' . $ok . ' contacts, then stopped: ' . e($err) : $ok . ' opted-in customer' . ($ok === 1 ? '' : 's') . ' synced to Snapkio.', $err ? 'error' : 'success');
        redirect('whatsapp.php?tab=contacts');
    }
    redirect('whatsapp.php');
}

$counts = ['queued' => 0, 'sent' => 0, 'failed' => 0];
foreach (db_all('SELECT status, COUNT(*) AS n FROM whatsapp_log GROUP BY status') as $r) {
    $counts[$r['status']] = (int) $r['n'];
}
$optIn = (int) db_val("SELECT COUNT(*) FROM customers WHERE active = 1 AND whatsapp_optin = 1 AND phone IS NOT NULL AND phone <> ''");

layout_start('WhatsApp', 'whatsapp.php', [
    'subtitle' => 'Order updates and campaigns on WhatsApp through Snapkio, on Meta\'s official WhatsApp Business API.',
    'actions' => '<a class="btn" href="integrations.php?tab=whatsapp">' . icon('plug', 16) . ' Connection</a><a class="btn btn-primary" href="whatsapp.php?tab=campaign">' . icon('send', 16) . ' New campaign</a>',
]);
echo tabs(['overview' => 'Overview', 'campaign' => 'Campaign', 'log' => 'Message log', 'contacts' => 'Contacts'], $tab);

if ($tab === 'overview'):
?>
<div class="kpis">
  <?= kpi('Connection', $connected ? 'Connected' : 'Not connected', $connected ? 'Sending number ' . e(mask_secret((string) Settings::get('snapkio_phone_number_id'))) : '<a href="integrations.php?tab=whatsapp">Add your Snapkio API key</a>', 'plug') ?>
  <?= kpi('Opted-in customers', number_format($optIn), 'Can receive marketing messages', 'users') ?>
  <?= kpi('Sent', number_format($counts['sent']), 'Accepted by Snapkio', 'check') ?>
  <?= kpi('In queue', number_format($counts['queued']), 'Sent on the next worker run', 'clock') ?>
  <?= kpi('Failed', number_format($counts['failed']), $counts['failed'] ? '<a href="whatsapp.php?tab=log&amp;status=failed">Review and retry</a>' : 'No delivery errors', 'alert') ?>
</div>
<div class="grid g2">
  <div class="card">
    <div class="card-head"><h3>How WhatsApp sending works</h3></div>
    <ul class="list">
      <li><span><span class="dot <?= $connected ? 'ok' : 'off' ?>"></span>Snapkio account <?= $connected ? 'connected' : 'not connected yet' ?></span><a class="btn btn-sm" href="integrations.php?tab=whatsapp">Settings</a></li>
      <li><span>Only templates approved by Meta can be sent outside a 24-hour customer chat, so every message here is a template.</span></li>
      <li><span>Order updates go to customers who left the "updates on WhatsApp" box ticked at checkout.</span></li>
      <li><span>Campaigns and cart reminders go only to customers who opted in to WhatsApp offers.</span></li>
      <li><span>Messages are queued and sent by the background worker, with retries when Snapkio is busy.</span></li>
    </ul>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Automatic WhatsApp messages</h3><p>Switch these on once the matching templates are approved in Snapkio.</p></div><a href="automations.php">Automations</a></div>
    <ul class="list">
      <?php foreach (db_all("SELECT * FROM automations WHERE channel = 'whatsapp' ORDER BY sort, id") as $a): ?>
        <li><span><b><?= e($a['name']) ?></b><br><small class="muted">Template <code><?= e((string) $a['wa_template']) ?></code> · <?= (int) $a['sent_count'] ?> queued so far</small></span><?= $a['enabled'] ? badge('On', 'green') : badge('Off', 'grey') ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>

<?php elseif ($tab === 'campaign'):
    $templates = [];
    $tplError = '';
    if ($connected) {
        try {
            $templates = Snapkio::templates();
        } catch (Throwable $ex) {
            $tplError = $ex->getMessage();
        }
    }
    $audCounts = ['optin' => count(wa_audience('optin')), 'optin_buyers' => count(wa_audience('optin_buyers'))];
?>
<?php if (!$connected): ?><div class="note warn mb">Snapkio is not connected. You can prepare a campaign, but messages stay in the queue until you add the API key in <a href="integrations.php?tab=whatsapp">Integrations → WhatsApp</a>.</div><?php endif; ?>
<?php if ($tplError): ?><div class="note warn mb">Could not load templates from Snapkio (<?= e($tplError) ?>). Type the template name exactly as it is approved.</div><?php endif; ?>
<div class="grid g-2-1">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="queue_campaign">
    <div class="card-head"><div><h3>New WhatsApp campaign</h3><p>Sends one approved template to each customer in the audience.</p></div></div>
    <div class="form-grid">
      <?= field('name', 'Campaign name', '', ['placeholder' => 'Winter drop announcement', 'help' => 'For your own reference in the history.']) ?>
      <label class="field"><span>Template <i>*</i></span>
        <input type="text" name="template" list="waTemplates" required placeholder="winter_drop_offer" class="mono">
        <datalist id="waTemplates">
          <?php foreach ($templates as $t): if (is_array($t) && !empty($t['name'])): ?>
            <option value="<?= e((string) $t['name']) ?>"><?= e(trim(((string) ($t['language'] ?? '')) . ' ' . ((string) ($t['status'] ?? '')))) ?></option>
          <?php endif; endforeach; ?>
        </datalist>
        <small class="help"><?= $templates ? count($templates) . ' template' . (count($templates) === 1 ? '' : 's') . ' found in your Snapkio workspace.' : 'The exact name of a template approved in Snapkio.' ?></small>
      </label>
      <?php
        $opts = [];
        foreach (WA_AUDIENCES as $k => $label) {
            $opts[$k] = $label . ' (' . number_format($audCounts[$k]) . ')';
        }
        echo select_field('audience', 'Audience', $opts, 'optin');
        echo field('scheduled_at', 'Send at', '', ['type' => 'datetime-local', 'help' => 'Leave empty to send on the next worker run.']);
        echo textarea_field('params', 'Template body values', "{{first_name}}\n{{coupon_code}}\n{{shop_url}}", ['rows' => 5, 'mono' => true, 'class' => 'span-all', 'help' => 'One line per template variable, in order ({{1}}, {{2}}, …). Tokens: <code>{{first_name}}</code> <code>{{name}}</code> <code>{{coupon_code}}</code> <code>{{shop_url}}</code>. Leave empty for templates without variables.']);
      ?>
    </div>
    <div class="form-actions"><button class="btn btn-primary" data-confirm="Queue this template for everyone in the audience?"><?= icon('send', 16) ?> Queue campaign</button></div>
  </form>
  <div class="card">
    <div class="card-head"><h3>Before you send</h3></div>
    <ul class="list">
      <li><span>Create and submit the template in Snapkio first. Marketing templates need Meta approval.</span></li>
      <li><span>The number of lines above must match the number of variables in the template body.</span></li>
      <li><span>Meta charges per conversation. Check your Snapkio balance before a large send.</span></li>
      <li><span>Only opted-in customers are included. <b><?= number_format($optIn) ?></b> so far.</span></li>
    </ul>
    <p style="margin:14px 0 0"><a class="btn btn-sm" href="https://snapkio.com/app/developer" target="_blank" rel="noopener"><?= icon('external', 14) ?> Open Snapkio</a></p>
  </div>
</div>
<?php
    $hist = db_all("SELECT c.*, (SELECT COUNT(*) FROM whatsapp_log w WHERE w.source = CONCAT('campaign:', c.id) AND w.status = 'sent') AS sent, (SELECT COUNT(*) FROM whatsapp_log w WHERE w.source = CONCAT('campaign:', c.id) AND w.status = 'failed') AS failed, (SELECT COUNT(*) FROM whatsapp_log w WHERE w.source = CONCAT('campaign:', c.id) AND w.status = 'queued') AS queued FROM campaigns c WHERE c.channel = 'whatsapp' ORDER BY c.id DESC LIMIT 20");
?>
<div class="card flush mt">
  <div class="card-head" style="padding-bottom:14px"><h3>Recent WhatsApp campaigns</h3></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Campaign</th><th>Template</th><th class="r">Recipients</th><th class="r">Queued</th><th class="r">Sent</th><th class="r">Failed</th><th>Created</th></tr></thead>
    <tbody>
    <?php foreach ($hist as $h): ?>
      <tr><td><b><?= e($h['subject']) ?></b><small><?= e(WA_AUDIENCES[$h['audience']] ?? $h['audience']) ?></small></td><td class="mono"><?= e((string) $h['wa_template']) ?></td><td class="r"><?= (int) $h['recipients'] ?></td><td class="r"><?= (int) $h['queued'] ?></td><td class="r"><?= (int) $h['sent'] ?></td><td class="r"><?= (int) $h['failed'] ? badge((string) $h['failed'], 'red') : '0' ?></td><td class="nowrap muted"><?= dt($h['created_at']) ?></td></tr>
    <?php endforeach; if (!$hist): ?>
      <tr><td colspan="7" class="c muted" style="padding:30px">No WhatsApp campaigns yet.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</div>

<?php elseif ($tab === 'log'):
    $status = in_array(get('status'), ['queued', 'sent', 'failed'], true) ? get('status') : '';
    $where = $status ? 'status = ?' : '1 = 1';
    $params = $status ? [$status] : [];
    $per = 30;
    $total = (int) db_val("SELECT COUNT(*) FROM whatsapp_log WHERE $where", $params);
    $rows = db_all("SELECT * FROM whatsapp_log WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
?>
<div class="split mb" style="flex-wrap:wrap">
  <div class="chips" style="margin:0">
    <a class="chip<?= $status === '' ? ' on' : '' ?>" href="whatsapp.php?tab=log">All <b><?= array_sum($counts) ?></b></a>
    <?php foreach (['queued' => 'Queued', 'sent' => 'Sent', 'failed' => 'Failed'] as $k => $label): ?>
      <a class="chip<?= $status === $k ? ' on' : '' ?>" href="whatsapp.php?tab=log&amp;status=<?= $k ?>"><?= $label ?> <b><?= $counts[$k] ?></b></a>
    <?php endforeach; ?>
  </div>
  <div class="row">
    <?php if ($counts['failed']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry_failed"><button class="btn btn-sm"><?= icon('refresh', 14) ?> Retry failed</button></form><?php endif; ?>
    <?php if ($counts['queued']): ?><form method="post" data-confirm="Cancel every queued WhatsApp message?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_queued"><button class="btn btn-sm btn-danger">Cancel queued</button></form><?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="process"><button class="btn btn-sm btn-dark"><?= icon('send', 14) ?> Send queue now</button></form>
  </div>
</div>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>To</th><th>Template</th><th>Values</th><th>Source</th><th>Status</th><th>Scheduled</th><th>Sent</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $vals = json_decode((string) $r['params'], true) ?: []; ?>
      <tr>
        <td class="mono nowrap">+91 <?= e(substr((string) $r['to_phone'], -10)) ?></td>
        <td class="mono"><?= e((string) $r['template']) ?></td>
        <td style="max-width:260px"><small style="color:inherit"><?= e(mb_strimwidth(implode(' · ', array_map('strval', $vals)), 0, 90, '…')) ?: '—' ?></small></td>
        <td><?= e((string) $r['source']) ?></td>
        <td><?= status_badge($r['status']) ?><?= $r['error'] ? '<small title="' . e($r['error']) . '">' . e(mb_strimwidth((string) $r['error'], 0, 60, '…')) . '</small>' : '' ?></td>
        <td class="nowrap muted"><?= dt($r['scheduled_at'], 'd M, h:i A') ?></td>
        <td class="nowrap muted"><?= $r['sent_at'] ? dt($r['sent_at'], 'd M, h:i A') : '—' ?></td>
        <td><?php if ($r['status'] === 'failed'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry_one"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-sm">Retry</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="8" class="c muted" style="padding:40px">No WhatsApp messages <?= $status ? 'with this status' : 'yet. Automations and campaigns will appear here' ?>.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>

<?php else:
    $per = 30;
    $total = $optIn;
    $rows = db_all("SELECT c.id, c.name, c.email, c.phone, c.created_at, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS orders FROM customers c WHERE c.active = 1 AND c.whatsapp_optin = 1 AND c.phone IS NOT NULL AND c.phone <> '' ORDER BY c.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per));
?>
<div class="card mb">
  <div class="split" style="flex-wrap:wrap">
    <div><h3>Sync contacts to Snapkio</h3><p class="muted" style="margin:4px 0 0">Creates or updates up to 200 opted-in customers in your Snapkio CRM with their opt-in recorded, so you can also message them from the Snapkio inbox.</p></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sync_contacts"><button class="btn btn-primary"<?= $connected ? '' : ' disabled' ?>><?= icon('refresh', 16) ?> Sync opted-in customers to Snapkio</button></form>
  </div>
  <?php if (!$connected): ?><p class="note warn" style="margin:14px 0 0">Connect Snapkio in <a href="integrations.php?tab=whatsapp">Integrations → WhatsApp</a> to enable syncing.</p><?php endif; ?>
</div>
<div class="card flush">
  <div class="card-head" style="padding-bottom:14px"><div><h3>Opted-in customers</h3><p>Customers who ticked "WhatsApp offers and updates" on their account.</p></div></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Customer</th><th>WhatsApp number</th><th class="r">Orders</th><th>Joined</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><b><?= e($r['name']) ?></b><small><?= e($r['email']) ?></small></td><td class="mono">+91 <?= e(substr(preg_replace('/\D/', '', (string) $r['phone']), -10)) ?></td><td class="r"><?= (int) $r['orders'] ?></td><td class="nowrap muted"><?= dt($r['created_at'], 'd M Y') ?></td></tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="4" class="c muted" style="padding:40px">No customers have opted in to WhatsApp yet. The opt-in checkbox is on the sign-up and profile pages.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>
<?php endif; ?>
<?php layout_end();
