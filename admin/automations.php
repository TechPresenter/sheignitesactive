<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
$me = require_admin('marketing');

$tab = in_array(get('tab'), ['flows', 'activity', 'settings'], true) ? get('tab') : 'flows';

function auto_delay_label(int $minutes): string
{
    if ($minutes <= 0) {
        return 'Immediately';
    }
    $d = intdiv($minutes, 1440);
    $h = intdiv($minutes % 1440, 60);
    $m = $minutes % 60;
    $parts = array_filter([$d ? $d . ' day' . ($d === 1 ? '' : 's') : '', $h ? $h . ' h' : '', $m ? $m . ' min' : '']);
    return 'After ' . implode(' ', $parts);
}

/** Sample token values from the latest real order and cart, for previews and test sends. */
function auto_sample_vars(): array
{
    $order = db_row('SELECT * FROM orders ORDER BY id DESC LIMIT 1');
    $cart = db_row('SELECT * FROM carts ORDER BY id DESC LIMIT 1');
    $vars = Automation::vars($order, null, $cart);
    $url = rtrim((string) cfg('app.url'), '/');
    // Fill gaps so a preview never shows blanks when the store has no orders or carts yet
    return $vars + [
        'order_no' => 'SI261214DEMO1', 'total' => money(2899), 'payment_method' => 'Prepaid', 'track_url' => $url . '/track', 'pay_url' => $url . '/track',
        'invoice_url' => $url . '/track', 'review_url' => $url . '/track', 'courier' => 'Delhivery', 'tracking_no' => 'AWB1234567890', 'tracking_url' => $url . '/track',
        'city' => 'New Delhi', 'order_summary' => '<p style="color:#9b8b85">[Order items, totals and delivery address appear here]</p>', 'delivery_days' => (string) Settings::get('delivery_days', '3–7'),
        'cart_url' => $url . '/cart', 'cart_total' => money(2899), 'cart_items' => '<p style="color:#9b8b85">[Items left in the cart appear here]</p>', 'cart_count' => '1',
    ];
}

if (is_post()) {
    $action = (string) post('action');
    $id = (int) post('id');

    if ($action === 'toggle' && $id) {
        db_update('automations', ['enabled' => isset($_POST['enabled']) ? 1 : 0, 'updated_at' => now()], 'id = ?', [$id]);
        audit('automation_toggled', 'automation', $id, ['enabled' => isset($_POST['enabled'])]);
        flash('Automation ' . (isset($_POST['enabled']) ? 'switched on.' : 'switched off.'));
        redirect('automations.php');
    }
    if ($action === 'save' && $id) {
        $a = db_row('SELECT * FROM automations WHERE id = ?', [$id]);
        if (!$a) {
            redirect('automations.php');
        }
        $delay = max(0, (int) post('delay_days')) * 1440 + max(0, (int) post('delay_hours')) * 60 + max(0, (int) post('delay_minutes'));
        $data = ['name' => mb_substr((string) post('name'), 0, 120) ?: $a['name'], 'description' => mb_substr((string) post('description'), 0, 255) ?: null, 'enabled' => isset($_POST['enabled']) ? 1 : 0, 'delay_minutes' => $delay, 'updated_at' => now()];
        if ($a['channel'] === 'email') {
            $data['subject'] = mb_substr((string) post('subject'), 0, 255);
            $data['body_html'] = (string) ($_POST['body_html'] ?? '');
            if ($data['subject'] === '' || trim($data['body_html']) === '') {
                flash('An email automation needs a subject and a message.', 'error');
                redirect('automations.php?edit=' . $id);
            }
        } else {
            $data['wa_template'] = preg_replace('/[^a-z0-9_]/', '', strtolower((string) post('wa_template'))) ?: null;
            $data['wa_language'] = preg_replace('/[^A-Za-z_]/', '', (string) post('wa_language')) ?: 'en';
            $data['wa_params'] = mb_substr((string) post('wa_params'), 0, 500) ?: null;
        }
        db_update('automations', $data, 'id = ?', [$id]);
        audit('automation_updated', 'automation', $id, ['key' => $a['key']]);
        flash('Automation saved.');
        redirect('automations.php?edit=' . $id);
    }
    if ($action === 'test' && $id) {
        $a = db_row('SELECT * FROM automations WHERE id = ?', [$id]);
        if ($a && $a['channel'] === 'email') {
            $vars = auto_sample_vars();
            $vars['name'] = $me['name'];
            $vars['first_name'] = explode(' ', $me['name'])[0];
            $subject = Automation::render((string) $a['subject'], $vars, false);
            Mailer::queue($me['email'], '[Test] ' . $subject, Mailer::layout($subject, Automation::render((string) $a['body_html'], $vars, true), (string) $a['key']), $me['name'], 'automation:test');
            flash('Test email queued to ' . e($me['email']) . (cfg('mail.enabled') ? '.' : '. It will be delivered once SMTP is switched on.'));
        } else {
            flash('Test sends are available for email automations. WhatsApp templates can be tested from Snapkio.', 'info');
        }
        redirect('automations.php?edit=' . $id);
    }
    if ($action === 'run_due') {
        [$done, $skipped, $failed] = Automation::runDue(100);
        audit('automations_run', 'automation', '', ['done' => $done, 'skipped' => $skipped, 'failed' => $failed]);
        flash("Due jobs processed: $done sent, $skipped skipped, $failed failed.", $failed ? 'warn' : 'success');
        redirect('automations.php?tab=activity');
    }
    if ($action === 'settings') {
        $coupon = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) post('recovery_coupon')));
        Settings::set('recovery_coupon', $coupon);
        Settings::set('abandoned_after_minutes', (string) max(15, (int) post('abandoned_after_minutes')));
        audit('automation_settings_updated', 'settings');
        flash('Automation settings saved.');
        redirect('automations.php?tab=settings');
    }
    redirect('automations.php');
}

$editId = (int) get('edit');
$a = $editId ? db_row('SELECT * FROM automations WHERE id = ?', [$editId]) : null;

$pending = (int) db_val("SELECT COUNT(*) FROM automation_jobs WHERE status = 'pending'");
layout_start($a ? 'Edit automation' : 'Automations', 'automations.php', [
    'subtitle' => $a ? e($a['name']) . ' · triggered when: ' . e(strtolower(Automation::EVENTS[$a['trigger_event']] ?? $a['trigger_event'])) : 'Emails and WhatsApp messages that send themselves when something happens in the store.',
    'actions' => $a ? '<a class="btn" href="automations.php">' . icon('x', 16) . ' Back to all automations</a>'
        : '<a class="btn" href="builder.php?page=emails">' . icon('brush', 16) . ' Design the emails</a> <form method="post">' . csrf_field() . '<input type="hidden" name="action" value="run_due"><button class="btn">' . icon('refresh', 16) . ' Run due jobs now' . ($pending ? ' (' . $pending . ')' : '') . '</button></form>',
]);

if ($a):
    $delay = (int) $a['delay_minutes'];
    $vars = auto_sample_vars();
?>
<div class="grid g-3-2">
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
    <div class="card-head"><div><h3><?= $a['channel'] === 'email' ? 'Email automation' : 'WhatsApp automation' ?></h3><p>Key <code><?= e($a['key']) ?></code> · <?= (int) $a['sent_count'] ?> sent so far</p></div><?= $a['channel'] === 'email' ? badge('Email', 'rose') : badge('WhatsApp', 'green') ?></div>
    <div class="form-grid">
      <?= field('name', 'Name', $a['name'], ['required' => true]) ?>
      <?= field('description', 'Internal note', $a['description']) ?>
    </div>
    <div class="form-grid c3 mt">
      <?= field('delay_days', 'Wait · days', intdiv($delay, 1440), ['type' => 'number', 'attrs' => ['min' => '0', 'max' => '90']]) ?>
      <?= field('delay_hours', 'hours', intdiv($delay % 1440, 60), ['type' => 'number', 'attrs' => ['min' => '0', 'max' => '23']]) ?>
      <?= field('delay_minutes', 'minutes', $delay % 60, ['type' => 'number', 'attrs' => ['min' => '0', 'max' => '59']]) ?>
    </div>
    <small class="help">Currently: <b><?= e(auto_delay_label($delay)) ?></b> after the trigger. Before a delayed message goes out, the store re-checks that it is still relevant (for example, the cart was not purchased).</small>
    <?php if ($a['channel'] === 'email'): ?>
      <div class="mt"><?= field('subject', 'Subject', $a['subject'], ['required' => true, 'attrs' => ['maxlength' => 255]]) ?></div>
      <div class="mt"><?= textarea_field('body_html', 'Message (HTML)', $a['body_html'], ['rows' => 16, 'mono' => true, 'help' => 'Wrapped in the branded email layout. Use the tokens listed on the right.']) ?></div>
    <?php else: ?>
      <div class="form-grid mt">
        <?= field('wa_template', 'Snapkio template name', $a['wa_template'], ['placeholder' => 'order_confirmation', 'attrs' => ['class' => 'mono'], 'help' => 'Exactly as approved in Snapkio.']) ?>
        <?= field('wa_language', 'Template language', $a['wa_language'] ?: 'en', ['placeholder' => 'en']) ?>
        <?= field('wa_params', 'Template body values', $a['wa_params'], ['class' => 'span-all', 'attrs' => ['class' => 'mono'], 'placeholder' => '{{first_name}},{{order_no}},{{total}}', 'help' => 'Comma-separated tokens, in the order of {{1}}, {{2}}, … in the template body.']) ?>
      </div>
      <?php if (!Snapkio::enabled()): ?><p class="note warn mt">Snapkio is not connected, so this automation is skipped. Connect it in <a href="integrations.php?tab=whatsapp">Integrations → WhatsApp</a>.</p><?php endif; ?>
    <?php endif; ?>
    <div class="mt"><?= toggle_field('enabled', 'Enabled', (bool) $a['enabled'], 'When off, this message is never sent.') ?></div>
    <div class="form-actions">
      <button class="btn btn-primary">Save automation</button>
      <?php if ($a['channel'] === 'email'): ?><button class="btn" name="action" value="test" formnovalidate><?= icon('mail', 16) ?> Send test to me</button><?php endif; ?>
    </div>
  </form>
  <div class="stack">
    <?php if ($a['channel'] === 'email'): ?>
    <div class="card">
      <div class="card-head"><div><h3>Preview</h3><p>Saved version, filled with your most recent order and cart.</p></div></div>
      <p style="margin:0 0 10px"><span class="muted">Subject:</span> <b><?= e(Automation::render((string) $a['subject'], $vars, false)) ?></b></p>
      <iframe class="preview-frame" sandbox title="Email preview" style="height:520px" srcdoc="<?= e(Mailer::layout('Preview', Automation::render((string) $a['body_html'], $vars, true), (string) $a['key'])) ?>"></iframe>
    </div>
    <?php else: ?>
    <div class="card">
      <div class="card-head"><h3>Values that would be sent</h3></div>
      <ul class="list">
        <?php $i = 1; foreach (array_filter(array_map('trim', explode(',', (string) $a['wa_params']))) as $p): ?>
          <li><span><code>{{<?= $i++ ?>}}</code> <?= e($p) ?></span><b><?= e(Automation::render($p, $vars, false)) ?></b></li>
        <?php endforeach; if ($i === 1): ?><li class="muted">No variables configured.</li><?php endif; ?>
      </ul>
    </div>
    <?php endif; ?>
    <div class="card">
      <div class="card-head"><div><h3>Tokens</h3><p>Replaced with real values when the message is sent.</p></div></div>
      <div class="row" style="gap:6px">
        <?php foreach (['first_name', 'name', 'order_no', 'total', 'order_summary', 'track_url', 'pay_url', 'invoice_url', 'review_url', 'courier', 'tracking_no', 'tracking_url', 'cart_items', 'cart_url', 'cart_total', 'coupon_code', 'shop_url', 'store_name'] as $tk): ?>
          <button type="button" class="chip mono" data-copy="{{<?= $tk ?>}}">{{<?= $tk ?>}}</button>
        <?php endforeach; ?>
      </div>
      <small class="help">Click a token to copy it. <code>{{order_summary}}</code> and <code>{{cart_items}}</code> are tables and work in email only. Order tokens are empty in cart and welcome flows.</small>
    </div>
  </div>
</div>

<?php else:
    echo tabs(['flows' => 'Flows', 'activity' => 'Activity', 'settings' => 'Settings'], $tab);

    if ($tab === 'flows'):
        $rows = db_all('SELECT * FROM automations ORDER BY sort, id');
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r['trigger_event']][] = $r;
        }
        if (!cfg('mail.enabled')): ?>
          <div class="note warn mb">SMTP is switched off, so automatic emails are being held in the queue. Connect your mail server in <a href="integrations.php?tab=email">Integrations → Email</a>.</div>
        <?php endif;
        foreach (Automation::EVENTS as $event => $label):
            if (empty($groups[$event])) {
                continue;
            } ?>
<div class="card flush mb">
  <div class="card-head" style="padding-bottom:14px"><div><h3><?= e($label) ?></h3><p>Trigger <code><?= e($event) ?></code></p></div></div>
  <div class="table-wrap"><table class="t">
    <thead><tr><th style="width:70px">On</th><th>Automation</th><th>Channel</th><th>Timing</th><th class="r">Sent</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($groups[$event] as $r): ?>
      <tr>
        <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
          <label class="switch" style="display:block" title="<?= $r['enabled'] ? 'Switch off' : 'Switch on' ?>"><input type="checkbox" name="enabled" value="1"<?= $r['enabled'] ? ' checked' : '' ?> data-autosubmit aria-label="Enable <?= e($r['name']) ?>"><i></i></label></form></td>
        <td><a href="automations.php?edit=<?= (int) $r['id'] ?>"><b><?= e($r['name']) ?></b></a><small><?= e((string) $r['description']) ?></small></td>
        <td><?= $r['channel'] === 'email' ? badge('Email', 'rose') : badge('WhatsApp', 'green') ?><?= $r['channel'] === 'whatsapp' ? '<small class="mono">' . e((string) $r['wa_template']) . '</small>' : '' ?></td>
        <td class="nowrap"><?= e(auto_delay_label((int) $r['delay_minutes'])) ?></td>
        <td class="r"><?= number_format((int) $r['sent_count']) ?></td>
        <td><div class="actions"><a class="btn btn-sm" href="automations.php?edit=<?= (int) $r['id'] ?>"><?= icon('edit', 14) ?> Edit</a></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
        <?php endforeach;
        if (!$rows): ?><div class="card empty"><h3>No automations installed</h3><p>Run the database seed to install the default flows.</p></div><?php endif;

    elseif ($tab === 'activity'):
        $status = in_array(get('status'), ['pending', 'done', 'skipped', 'failed'], true) ? get('status') : '';
        $counts = ['pending' => 0, 'done' => 0, 'skipped' => 0, 'failed' => 0];
        foreach (db_all('SELECT status, COUNT(*) AS n FROM automation_jobs GROUP BY status') as $c) {
            $counts[$c['status']] = (int) $c['n'];
        }
        $where = $status ? 'j.status = ?' : '1 = 1';
        $params = $status ? [$status] : [];
        $per = 30;
        $total = (int) db_val("SELECT COUNT(*) FROM automation_jobs j WHERE $where", $params);
        $rows = db_all("SELECT j.*, a.name, a.channel, o.order_no FROM automation_jobs j JOIN automations a ON a.id = j.automation_id LEFT JOIN orders o ON o.id = j.order_id WHERE $where ORDER BY j.id DESC LIMIT $per OFFSET " . ((page_num() - 1) * $per), $params);
?>
<div class="chips">
  <a class="chip<?= $status === '' ? ' on' : '' ?>" href="automations.php?tab=activity">All <b><?= array_sum($counts) ?></b></a>
  <?php foreach (['pending' => 'Scheduled', 'done' => 'Sent', 'skipped' => 'Skipped', 'failed' => 'Failed'] as $k => $label): ?>
    <a class="chip<?= $status === $k ? ' on' : '' ?>" href="automations.php?tab=activity&amp;status=<?= $k ?>"><?= $label ?> <b><?= $counts[$k] ?></b></a>
  <?php endforeach; ?>
</div>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><th>Automation</th><th>Recipient</th><th>Related</th><th>Status</th><th>Runs at</th><th>Result</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><b><?= e($r['name']) ?></b><small><?= $r['channel'] === 'email' ? 'Email' : 'WhatsApp' ?></small></td>
        <td><?= e((string) ($r['channel'] === 'email' ? $r['to_email'] : $r['to_phone'])) ?></td>
        <td><?= $r['order_no'] ? '<a href="order.php?no=' . e($r['order_no']) . '">' . e($r['order_no']) . '</a>' : ($r['cart_id'] ? 'Cart #' . (int) $r['cart_id'] : '<span class="muted">—</span>') ?></td>
        <td><?= $r['status'] === 'pending' ? badge('Scheduled', 'amber') : status_badge($r['status']) ?></td>
        <td class="nowrap muted"><?= dt($r['run_at'], 'd M, h:i A') ?></td>
        <td><small style="color:inherit"><?= e((string) ($r['result'] ?: '—')) ?></small></td>
      </tr>
    <?php endforeach; if (!$rows): ?>
      <tr><td colspan="6" class="c muted" style="padding:40px">No automation activity <?= $status ? 'with this status' : 'yet. Jobs appear here as customers register, order and abandon carts' ?>.</td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
  <?= pagination($total, $per) ?>
</div>

    <?php else: ?>
<form method="post" class="card" style="max-width:720px">
  <?= csrf_field() ?><input type="hidden" name="action" value="settings">
  <div class="card-head"><div><h3>Cart recovery</h3><p>Controls when a cart counts as abandoned and which code the reminder emails offer.</p></div></div>
  <div class="form-grid">
    <?= field('abandoned_after_minutes', 'Mark a cart abandoned after', Settings::get('abandoned_after_minutes', '45'), ['type' => 'number', 'suffix' => 'minutes idle', 'attrs' => ['min' => '15', 'max' => '1440'], 'help' => 'Only carts with a known email or phone are followed up.']) ?>
    <?= field('recovery_coupon', 'Coupon offered in reminders', Settings::get('recovery_coupon', 'IGNITE10'), ['attrs' => ['style' => 'text-transform:uppercase'], 'help' => 'Fills the <code>{{coupon_code}}</code> token. Make sure the code exists in <a href="coupons.php">Coupons</a>.']) ?>
  </div>
  <?php if (Settings::get('recovery_coupon') && !db_val('SELECT id FROM coupons WHERE code = ? AND active = 1', [(string) Settings::get('recovery_coupon')])): ?>
    <p class="note warn mt">The coupon <b><?= e((string) Settings::get('recovery_coupon')) ?></b> does not exist or is inactive, so shoppers who use it will see an error.</p>
  <?php endif; ?>
  <div class="form-actions"><button class="btn btn-primary">Save settings</button></div>
</form>
<div class="card mt" style="max-width:720px">
  <div class="card-head"><h3>Background worker</h3></div>
  <p style="margin:0">Delayed automations, the email queue and the WhatsApp queue are processed by <code>cron/run.php</code>. Schedule it every 5 minutes. Last run: <b><?= Settings::get('cron_last_run') ? e(ago((string) Settings::get('cron_last_run'))) : 'never' ?></b>.</p>
</div>
    <?php endif;
endif;
layout_end();
