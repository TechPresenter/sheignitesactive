<?php
declare(strict_types=1);

const OTP_MINUTES = 10;
const OTP_RESEND_SECONDS = 45;
const OTP_MAX_ATTEMPTS = 5;

function auth_sign_in(int $customerId): array
{
    db_update('customers', ['last_login_at' => now()], 'id = ?', [$customerId]);
    session_regenerate_id(true);
    Security::customerSignedIn($customerId, (string) db_val('SELECT password_hash FROM customers WHERE id = ?', [$customerId]));
    return customer_public(['id' => $customerId]);
}

function auth_countries(): array
{
    return Countries::list();
}

function auth_register(): array
{
    rate_limit('register', 5, 600);
    $errors = [];
    $name = str_input('name');
    $email = strtolower(str_input('email'));
    $password = (string) input('password', '');
    if ($name === '') {
        $errors['name'] = 'Name is required.';
    } elseif (mb_strlen($name) > 120) {
        $errors['name'] = 'Name is too long.';
    }
    if ($email === '') {
        $errors['email'] = 'Email is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors['email'] = 'Enter a valid email address.';
    }
    [$phone, $phoneIso] = phone_input('phone', 'phone_country', $errors, true);
    // WhatsApp number: the mobile number unless the shopper gives another one
    $wa = null;
    $waIso = null;
    if (!input('whatsapp_same', true) && str_input('whatsapp') !== '') {
        [$wa, $waIso] = phone_input('whatsapp', 'whatsapp_country', $errors, false);
        if ($wa === $phone && $waIso === $phoneIso) {
            $wa = $waIso = null;
        }
    }
    if ($password === '') {
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters.';
    }
    if (!isset($errors['email']) && db_val('SELECT id FROM customers WHERE email = ?', [$email])) {
        $errors['email'] = 'An account with this email already exists. Sign in instead.';
    }
    if ($errors) {
        throw new ApiError('Please correct the highlighted fields.', 422, $errors);
    }
    $id = db_insert('customers', [
        'name' => $name, 'email' => $email, 'phone' => $phone, 'phone_country' => $phoneIso, 'whatsapp' => $wa, 'whatsapp_country' => $waIso,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'newsletter' => input('newsletter') ? 1 : 0, 'whatsapp_optin' => input('whatsapp_optin') ? 1 : 0, 'active' => 1, 'last_login_at' => now(), 'created_at' => now(),
    ]);
    Automation::trigger('customer_registered', ['customer' => db_row('SELECT * FROM customers WHERE id = ?', [$id])]);
    if (input('newsletter')) {
        dbq('INSERT IGNORE INTO newsletter_subscribers (email, source, active, created_at) VALUES (?, "register", 1, ?)', [$email, now()]);
    }
    return auth_sign_in($id);
}

function auth_login(): array
{
    rate_limit('login', 10, 600);
    $f = require_fields(['email' => ['required' => true, 'type' => 'email'], 'password' => ['required' => true]]);
    $email = strtolower($f['email']);
    if (($wait = Security::lockedFor('customer', $email)) > 0) {
        header('Retry-After: ' . $wait);
        throw new ApiError('Too many wrong passwords. Try again in ' . Security::waitText($wait) . ', or sign in with an email code.', 429);
    }
    $c = db_row('SELECT * FROM customers WHERE email = ? AND active = 1', [$email]);
    if (!$c || !password_verify($f['password'], (string) $c['password_hash'])) {
        Security::loginFailed('customer', $email);
        throw new ApiError('Incorrect email or password.', 401);
    }
    Security::loginCleared('customer', $email);
    if (password_needs_rehash($c['password_hash'], PASSWORD_DEFAULT)) {
        db_update('customers', ['password_hash' => password_hash($f['password'], PASSWORD_DEFAULT)], 'id = ?', [$c['id']]);
    }
    unset($_SESSION['otp_login_at']);
    return auth_sign_in((int) $c['id']);
}

function auth_logout(): array
{
    Security::customerSignOut();
    session_regenerate_id(true);
    return ['message' => 'Signed out.'];
}

function auth_me(): ?array
{
    return customer_public(current_customer(), false);
}

/** Email a 6-digit sign-in code. The reply is the same whether or not the account exists. */
function auth_otp_request(): array
{
    rate_limit('otp_request', 5, 600);
    $f = require_fields(['email' => ['required' => true, 'type' => 'email']]);
    $out = ['message' => 'If an account exists for that email, a 6-digit code is on its way.', 'resend_in' => OTP_RESEND_SECONDS, 'expires_in' => OTP_MINUTES * 60];
    $c = db_row('SELECT id, name, email FROM customers WHERE email = ? AND active = 1', [strtolower($f['email'])]);
    if (!$c) {
        return $out;
    }
    $last = db_row('SELECT created_at FROM login_otps WHERE customer_id = ? ORDER BY id DESC LIMIT 1', [$c['id']]);
    if ($last && strtotime($last['created_at']) > time() - OTP_RESEND_SECONDS) {
        throw new ApiError('Please wait a few seconds before asking for another code.', 429);
    }
    if ((int) db_val('SELECT COUNT(*) FROM login_otps WHERE customer_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$c['id']]) >= 6) {
        throw new ApiError('Too many codes requested. Please try again in an hour.', 429);
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    dbq('UPDATE login_otps SET used_at = NOW() WHERE customer_id = ? AND used_at IS NULL', [$c['id']]);
    db_insert('login_otps', ['customer_id' => $c['id'], 'code_hash' => password_hash($code, PASSWORD_DEFAULT), 'expires_at' => date('Y-m-d H:i:s', time() + OTP_MINUTES * 60), 'ip' => client_ip(), 'created_at' => now()]);
    $subject = $code . ' is your SHE IGNITES sign-in code';
    $html = Mailer::loginCode($c['name'], $code, OTP_MINUTES);
    $sent = false;
    if (cfg('mail.enabled')) {
        try {
            Mailer::sendNow($c['email'], $subject, $html, $c['name']);   // a code must not wait for the queue
            $sent = true;
        } catch (Throwable $e) {
            error_log('[otp] direct send failed, queued instead: ' . $e->getMessage());
        }
    }
    if (!$sent) {
        Mailer::queue($c['email'], $subject, $html, $c['name'], 'login_code');
    }
    // Local preview only: with email switched off there is no inbox to read, so the code is handed back to the page.
    if (cfg('app.env') === 'local' && !cfg('mail.enabled')) {
        $out['dev_code'] = $code;
    }
    return $out;
}

function auth_otp_verify(): array
{
    rate_limit('otp_verify', 15, 600);
    $f = require_fields(['email' => ['required' => true, 'type' => 'email'], 'code' => ['required' => true]]);
    $code = preg_replace('/\D/', '', $f['code']);
    $c = db_row('SELECT id FROM customers WHERE email = ? AND active = 1', [strtolower($f['email'])]);
    $otp = $c ? db_row('SELECT * FROM login_otps WHERE customer_id = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1', [$c['id']]) : null;
    if (!$otp) {
        throw new ApiError('That code is not valid. Request a new one.', 422, ['code' => 'That code is not valid. Request a new one.']);
    }
    if (strtotime($otp['expires_at']) < time()) {
        db_update('login_otps', ['used_at' => now()], 'id = ?', [$otp['id']]);
        throw new ApiError('That code has expired. Request a new one.', 410);
    }
    if ((int) $otp['attempts'] >= OTP_MAX_ATTEMPTS) {
        db_update('login_otps', ['used_at' => now()], 'id = ?', [$otp['id']]);
        throw new ApiError('Too many wrong tries. Request a new code.', 429);
    }
    if (strlen($code) !== 6 || !password_verify($code, $otp['code_hash'])) {
        dbq('UPDATE login_otps SET attempts = attempts + 1 WHERE id = ?', [$otp['id']]);
        $left = OTP_MAX_ATTEMPTS - (int) $otp['attempts'] - 1;
        $msg = $left > 0 ? 'Wrong code. ' . $left . ($left === 1 ? ' try' : ' tries') . ' left.' : 'Wrong code. Request a new one.';
        throw new ApiError($msg, 422, ['code' => $msg]);
    }
    db_update('login_otps', ['used_at' => now()], 'id = ?', [$otp['id']]);
    $_SESSION['otp_login_at'] = time();
    return auth_sign_in((int) $c['id']);
}

function auth_forgot(): array
{
    rate_limit('forgot', 3, 900);
    $f = require_fields(['email' => ['required' => true, 'type' => 'email']]);
    $c = db_row('SELECT id, name, email FROM customers WHERE email = ? AND active = 1', [strtolower($f['email'])]);
    if ($c) {
        $token = random_token(24);
        db_insert('password_resets', ['customer_id' => $c['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => date('Y-m-d H:i:s', time() + 3600)]);
        $link = rtrim((string) cfg('app.url'), '/') . '/account/reset?token=' . $token;
        Mailer::queue($c['email'], 'Reset your SHE IGNITES password', Mailer::passwordReset($c['name'], $link), $c['name'], 'password_reset');
    }
    return ['message' => 'If an account exists for that email, a reset link is on its way.'];
}

function auth_reset(): array
{
    $f = require_fields(['token' => ['required' => true], 'password' => ['required' => true]]);
    if (strlen($f['password']) < 8) {
        throw new ApiError('Please correct the highlighted fields.', 422, ['password' => 'Use at least 8 characters.']);
    }
    $r = db_row('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()', [hash('sha256', $f['token'])]);
    if (!$r) {
        throw new ApiError('This reset link is invalid or has expired. Please request a new one.', 400);
    }
    db_update('customers', ['password_hash' => password_hash($f['password'], PASSWORD_DEFAULT)], 'id = ?', [$r['customer_id']]);
    db_update('password_resets', ['used_at' => now()], 'id = ?', [$r['id']]);
    return auth_sign_in((int) $r['customer_id']);
}
