<?php
/** One-click unsubscribe from marketing email. Linked from every campaign and marketing automation. */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$email = strtolower(trim((string) ($_GET['e'] ?? '')));
$ok = filter_var($email, FILTER_VALIDATE_EMAIL) && hash_equals(Mailer::unsubscribeToken($email), (string) ($_GET['t'] ?? ''));
if ($ok) {
    dbq('INSERT INTO newsletter_subscribers (email, source, active, created_at) VALUES (?, "unsubscribe", 0, NOW()) ON DUPLICATE KEY UPDATE active = 0', [$email]);
    dbq('UPDATE customers SET newsletter = 0 WHERE email = ?', [$email]);
}
$base = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
http_response_code($ok ? 200 : 400);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Email preferences | SHE IGNITES</title>
<style>body{margin:0;font-family:Helvetica,Arial,sans-serif;background:#f3f4f6;color:#222;display:grid;place-items:center;min-height:100vh}
.box{background:#fff;max-width:460px;margin:24px;padding:40px 36px;border-radius:8px;text-align:center;border-top:4px solid #ca2329}
h1{font-size:15px;letter-spacing:.22em;color:#ca2329;margin:0 0 18px}h2{font-size:22px;margin:0 0 10px}p{color:#666;line-height:1.6;margin:0 0 22px}
a{display:inline-block;background:#ca2329;color:#fff;text-decoration:none;padding:12px 24px;border-radius:4px;font-weight:600}</style></head>
<body><div class="box"><h1>SHE IGNITES</h1>
<?php if ($ok): ?>
  <h2>You are unsubscribed</h2><p><?= e($email) ?> will no longer receive offers and newsletters from us. Order updates for purchases you make will still be sent.</p>
<?php else: ?>
  <h2>This link is not valid</h2><p>The unsubscribe link is incomplete or has been changed. Use the link from the most recent email, or contact us and we will remove you.</p>
<?php endif; ?>
<a href="<?= e($base) ?>">Back to the store</a></div></body></html>
