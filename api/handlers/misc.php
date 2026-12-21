<?php
declare(strict_types=1);

function misc_newsletter(): array
{
    rate_limit('newsletter', 5, 600);
    $f = require_fields(['email' => ['required' => true, 'type' => 'email', 'max' => 190]]);
    dbq('INSERT INTO newsletter_subscribers (email, source, active, created_at) VALUES (?, ?, 1, ?) ON DUPLICATE KEY UPDATE active = 1', [strtolower($f['email']), str_input('source', 'footer'), now()]);
    Traffic::note('newsletter');
    return ['message' => 'You are on the list. Welcome to the movement.'];
}

function misc_contact(): array
{
    rate_limit('contact', 5, 600);
    $f = require_fields([
        'name'    => ['required' => true, 'max' => 120],
        'email'   => ['required' => true, 'type' => 'email', 'max' => 190],
        'phone'   => ['type' => 'phone'],
        'subject' => ['max' => 190],
        'message' => ['required' => true, 'max' => 4000],
        'order_no'=> ['max' => 20],
    ]);
    $id = db_insert('contact_messages', $f + ['status' => 'new', 'ip' => client_ip(), 'created_at' => now()]);
    $to = (string) Settings::get('store_email', cfg('mail.from_email'));
    if ($to) {
        $inner = '<h2 style="margin:0 0 10px">New website enquiry #' . $id . '</h2>'
            . '<p><strong>' . e($f['name']) . '</strong> · ' . e($f['email']) . ($f['phone'] ? ' · ' . e($f['phone']) : '') . '</p>'
            . ($f['order_no'] ? '<p>Order: ' . e($f['order_no']) . '</p>' : '')
            . '<p>' . nl2br(e($f['message'])) . '</p>';
        Mailer::queue($to, '[Website] ' . ($f['subject'] ?: 'New enquiry') . ' — ' . $f['name'], Mailer::layout('New enquiry', $inner), null, 'contact', ['contact_id' => $id]);
    }
    return ['message' => 'Thanks! We have received your message and will reply within one business day.'];
}

/**
 * Web cron for hosts without CLI cron: schedule a GET to /api/cron/run?key=<cron key> every 5 minutes.
 * The key is shown in Admin → System status.
 */
function misc_cron(): array
{
    $key = (string) Settings::get('cron_key', '');
    if ($key === '' || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
        throw new ApiError('Invalid cron key.', 403);
    }
    @set_time_limit(120);
    return ['log' => Worker::run()];
}

/** Liveness probe for uptime monitors: confirms PHP and the database respond. */
function misc_health(): array
{
    return ['status' => 'ok', 'db' => (bool) db_val('SELECT 1'), 'time' => date('c')];
}