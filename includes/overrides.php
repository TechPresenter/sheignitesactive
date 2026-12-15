<?php
declare(strict_types=1);

/**
 * Lets Admin → Settings override payment and SMTP values from config.php.
 * Empty settings never override, so config.php remains the fallback.
 */
function apply_setting_overrides(): void
{
    try {
        $s = Settings::all();
    } catch (Throwable) {
        return; // database not installed yet
    }
    $map = [
        'pay_default'            => 'payments.default',
        'pay_cashfree_mode'      => 'payments.cashfree.mode',
        'pay_cashfree_app_id'    => 'payments.cashfree.app_id',
        'pay_cashfree_secret'    => 'payments.cashfree.secret_key',
        'pay_razorpay_key_id'    => 'payments.razorpay.key_id',
        'pay_razorpay_secret'    => 'payments.razorpay.key_secret',
        'pay_razorpay_webhook'   => 'payments.razorpay.webhook_secret',
        'smtp_host'              => 'mail.host',
        'smtp_port'              => 'mail.port',
        'smtp_encryption'        => 'mail.encryption',
        'smtp_username'          => 'mail.username',
        'smtp_password'          => 'mail.password',
        'smtp_from_email'        => 'mail.from_email',
        'smtp_from_name'         => 'mail.from_name',
        'smtp_reply_to'          => 'mail.reply_to',
    ];
    foreach ($map as $key => $path) {
        if (isset($s[$key]) && $s[$key] !== '') {
            cfg_set($path, $s[$key]);
        }
    }
    foreach (['cashfree_enabled' => 'payments.cashfree.enabled', 'razorpay_enabled' => 'payments.razorpay.enabled', 'smtp_enabled' => 'mail.enabled'] as $key => $path) {
        if (isset($s[$key]) && $s[$key] !== '') {
            cfg_set($path, in_array($s[$key], ['1', 'true', 'on'], true));
        }
    }
}

function cfg_set(string $path, mixed $value): void
{
    $node = &$GLOBALS['si_config'];
    foreach (explode('.', $path) as $part) {
        if (!isset($node[$part]) || !is_array($node[$part])) {
            $node[$part] = $node[$part] ?? [];
        }
        $node = &$node[$part];
    }
    $node = $value;
}
