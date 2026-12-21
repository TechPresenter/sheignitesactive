<?php
declare(strict_types=1);

require_once __DIR__ . '/integrations/Shiprocket.php';

/**
 * Background worker shared by the CLI cron (cron/run.php) and the web cron URL (/api/cron/run?key=...).
 * Delivers queues, runs delayed automations, flags abandoned carts, expires unpaid orders,
 * syncs courier tracking and does housekeeping. Safe to call every few minutes.
 */
final class Worker
{
    /** @return string[] log lines */
    public static function run(): array
    {
        $log = [];
        $say = function (string $line) use (&$log): void {
            $log[] = '[' . date('H:i:s') . '] ' . $line;
        };

        // Only one run at a time (a slow SMTP server must not stack up overlapping runs)
        $lock = fopen(sys_get_temp_dir() . '/sheignites-worker.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return ['[' . date('H:i:s') . '] Another worker run is still in progress; skipped.'];
        }

        try {
            // 1. Abandoned carts: idle for N minutes with a way to reach the shopper
            $idle = max(15, (int) Settings::get('abandoned_after_minutes', 45));
            $carts = db_all("SELECT * FROM carts WHERE status = 'active' AND item_count > 0 AND (email IS NOT NULL OR phone IS NOT NULL) AND updated_at < DATE_SUB(NOW(), INTERVAL $idle MINUTE) LIMIT 100");
            foreach ($carts as $cart) {
                db_update('carts', ['status' => 'abandoned', 'abandoned_at' => now()], 'id = ?', [$cart['id']]);
                $cart['status'] = 'abandoned';
                $customer = $cart['customer_id'] ? db_row('SELECT * FROM customers WHERE id = ?', [$cart['customer_id']]) : null;
                Automation::trigger('cart_abandoned', ['cart' => $cart] + ($customer ? ['customer' => $customer] : []));
            }
            $say('Abandoned carts flagged: ' . count($carts));

            // 2. Win-back: customers whose last order was 60–61 days ago
            $inactive = db_all("SELECT c.* FROM customers c WHERE c.active = 1 AND EXISTS (SELECT 1 FROM orders o WHERE o.customer_id = c.id) AND (SELECT MAX(created_at) FROM orders o WHERE o.customer_id = c.id) BETWEEN DATE_SUB(NOW(), INTERVAL 61 DAY) AND DATE_SUB(NOW(), INTERVAL 60 DAY) AND NOT EXISTS (SELECT 1 FROM automation_jobs j JOIN automations a ON a.id = j.automation_id WHERE j.customer_id = c.id AND a.trigger_event = 'customer_inactive' AND j.created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)) LIMIT 50");
            foreach ($inactive as $c) {
                Automation::trigger('customer_inactive', ['customer' => $c]);
            }
            $say('Win-back candidates: ' . count($inactive));

            // 3. Delayed automation jobs
            [$done, $skipped, $failed] = Automation::runDue(80);
            $say("Automations: done=$done skipped=$skipped failed=$failed");

            // 4. Outbound queues
            [$sent, $bad] = Mailer::processQueue(40);
            $say("Email queue: sent=$sent failed=$bad" . (cfg('mail.enabled') ? '' : ' (SMTP is off; messages stay queued)'));
            [$wsent, $wbad] = Snapkio::processQueue(120);
            $say("WhatsApp queue: sent=$wsent failed=$wbad");

            // 5. Release stock from online orders never paid within 2 hours
            $stale = db_all("SELECT * FROM orders WHERE payment_method = 'online' AND payment_status IN ('pending','failed') AND status = 'placed' AND created_at < DATE_SUB(NOW(), INTERVAL 2 HOUR)");
            foreach ($stale as $o) {
                Orders::cancel($o, 'Payment not completed within 2 hours', 'system');
            }
            $say('Expired unpaid orders cancelled: ' . count($stale));

            // 6. Shiprocket tracking sync for shipments in transit (the webhook is the primary path)
            if (Shiprocket::enabled()) {
                $n = 0;
                foreach (db_all("SELECT * FROM orders WHERE status IN ('packed','shipped') AND tracking_no IS NOT NULL AND sr_shipment_id IS NOT NULL AND updated_at < DATE_SUB(NOW(), INTERVAL 3 HOUR) LIMIT 25") as $o) {
                    try {
                        $t = Shiprocket::track((string) $o['tracking_no']);
                        $status = (string) ($t['shipment_track'][0]['current_status'] ?? '');
                        if ($status !== '') {
                            db_update('orders', ['shipping_status' => mb_substr($status, 0, 80), 'updated_at' => now()], 'id = ?', [$o['id']]);
                            $mapped = Shiprocket::mapStatus($status);
                            if ($mapped === 'delivered' && $o['status'] !== 'delivered') {
                                Orders::deliver($o);
                            } elseif ($mapped === 'shipped' && $o['status'] !== 'shipped') {
                                Orders::ship($o, (string) $o['courier'], (string) $o['tracking_no'], (string) $o['tracking_url']);
                            }
                            $n++;
                        }
                    } catch (Throwable $e) {
                        $say('Shiprocket track failed for ' . $o['order_no'] . ': ' . $e->getMessage());
                    }
                }
                $say("Shiprocket shipments synced: $n");
            }

            // 7. Housekeeping
            dbq('DELETE FROM password_resets WHERE expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
            dbq("DELETE FROM carts WHERE status IN ('active','abandoned') AND updated_at < DATE_SUB(NOW(), INTERVAL 45 DAY)");
            dbq('DELETE FROM pincode_cache WHERE checked_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
            dbq('DELETE FROM rate_hits WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)');
            dbq('DELETE FROM rate_counters WHERE expires_at < ?', [time()]);
            dbq('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 30 * 86400)]);
            dbq('DELETE FROM product_viewers WHERE seen_at < ?', [date('Y-m-d H:i:s', time() - 600)]);
            if (time() - (int) Settings::get('sessions_gc_at', '0') > 3600) {
                Settings::set('sessions_gc_at', (string) time());
                $gone = Security::gcSessions();
                if ($gone) {
                    $say("Stale sessions removed: $gone");
                }
            }
            Traffic::purge();
            dbq("DELETE FROM email_queue WHERE status = 'sent' AND sent_at < DATE_SUB(NOW(), INTERVAL 90 DAY)");
            dbq('DELETE FROM chat_sessions WHERE last_at < DATE_SUB(NOW(), INTERVAL 180 DAY)');
            Settings::set('cron_last_run', now());
            $say('Done.');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $log;
    }
}
