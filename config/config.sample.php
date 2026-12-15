<?php
/**
 * SHE IGNITES ACTIVE & CO — application configuration.
 * Copy this file to config/config.php and fill in real values.
 * Never commit config.php or place keys in public content.
 */
return [
    'app' => [
        'name'      => 'SHE IGNITES ACTIVE & CO',
        'env'       => 'local',            // local | production
        'debug'     => true,
        // Public base URL of the storefront (no trailing slash). Used in emails and payment return URLs.
        'url'       => 'http://localhost/Sheignites',
        // Path prefix the app lives under on this host ('/' on a root domain).
        'base_path' => '/Sheignites/',
        'timezone'  => 'Asia/Kolkata',
        'currency'  => 'INR',
    ],
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'sheignites',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],
    'session' => [
        'name'     => 'SIACTIVE',
        'lifetime' => 60 * 60 * 24 * 14,  // 14 days
        'secure'   => false,              // true on https
    ],
    'mail' => [
        'host'       => 'smtp.hostinger.com',
        'port'       => 587,
        'encryption' => 'tls',            // tls | ssl | none
        'username'   => '',
        'password'   => '',
        'from_email' => 'orders@example.com',
        'from_name'  => 'SHE IGNITES',
        'reply_to'   => '',
        'enabled'    => false,            // false = queue only, never dial SMTP
        'max_attempts' => 5,
    ],
    'payments' => [
        'default' => 'cashfree',          // cashfree | razorpay
        'cashfree' => [
            'enabled'    => true,
            'mode'       => 'sandbox',    // sandbox | production
            'app_id'     => '',
            'secret_key' => '',
            'webhook_secret' => '',
        ],
        'razorpay' => [
            'enabled'    => true,
            'key_id'     => '',
            'key_secret' => '',
            'webhook_secret' => '',
        ],
    ],
    'uploads' => [
        'dir'      => __DIR__ . '/../uploads',
        'url'      => '/Sheignites/uploads',
        'max_size' => 5 * 1024 * 1024,
    ],
];
