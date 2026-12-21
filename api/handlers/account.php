<?php
declare(strict_types=1);

function account_profile(): array
{
    $c = require_customer();
    $errors = [];
    $name = str_input('name');
    if ($name === '' || mb_strlen($name) > 120) {
        $errors['name'] = $name === '' ? 'Name is required.' : 'Name is too long.';
    }
    [$phone, $phoneIso] = phone_input('phone', 'phone_country', $errors, true);
    $wa = $waIso = null;
    if (!input('whatsapp_same', true) && str_input('whatsapp') !== '') {
        [$wa, $waIso] = phone_input('whatsapp', 'whatsapp_country', $errors, false);
        if ($wa === $phone && $waIso === $phoneIso) {
            $wa = $waIso = null;
        }
    }
    $gender = str_input('gender');
    $gender = in_array($gender, ['female', 'male', 'other'], true) ? $gender : null;
    $dob = str_input('dob');
    if ($dob !== '') {
        $t = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) ? strtotime($dob) : false;
        if (!$t || date('Y-m-d', $t) !== $dob || $t > time() || $t < strtotime('-110 years')) {
            $errors['dob'] = 'Enter a valid date of birth.';
        }
    }
    if ($errors) {
        throw new ApiError('Please correct the highlighted fields.', 422, $errors);
    }
    $data = ['name' => $name, 'phone' => $phone, 'phone_country' => $phoneIso, 'whatsapp' => $wa, 'whatsapp_country' => $waIso, 'gender' => $gender, 'dob' => $dob !== '' ? $dob : null];
    // Older clients send the two consent flags with the profile; newer ones save them under Preferences
    foreach (['newsletter', 'whatsapp_optin'] as $flag) {
        if (array_key_exists($flag, body())) {
            $data[$flag] = input($flag) ? 1 : 0;
        }
    }
    db_update('customers', $data, 'id = ?', [$c['id']]);
    return customer_public($c);
}

/** Profile photo: any JPG, PNG or WEBP is re-encoded to a 400 px square JPEG, which also strips metadata. */
function account_avatar(): array
{
    $c = require_customer();
    rate_limit('avatar', 10, 600);
    $file = $_FILES['avatar'] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new ApiError(in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'That photo is too large. Choose one under 5 MB.' : 'Choose a photo to upload.', 422);
    }
    if ($file['size'] > min(5 * 1024 * 1024, Security::uploadMaxBytes())) {
        throw new ApiError('That photo is too large. Choose one under 5 MB.', 422);
    }
    $info = @getimagesize($file['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] > 8000 || $info[1] > 8000) {
        throw new ApiError('Upload a JPG, PNG or WEBP photo.', 422);
    }
    if (!function_exists('imagecreatefromstring')) {
        throw new ApiError('Photo uploads are not available on this server yet.', 503);
    }
    $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
    if (!$src) {
        throw new ApiError('That photo could not be read. Try another one.', 422);
    }
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {      // respect phone camera rotation
        $o = (int) (@exif_read_data($file['tmp_name'])['Orientation'] ?? 1);
        $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($deg) {
            $src = imagerotate($src, $deg, 0);
        }
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $side = min($w, $h);
    $dst = imagecreatetruecolor(400, 400);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 4), 400, 400, $side, $side);
    $dir = rtrim((string) cfg('uploads.dir'), '/\\') . '/avatars';
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new ApiError('The photo could not be saved.', 500);
    }
    $name = 'avatars/' . date('Ymd') . '-' . random_token(8) . '.jpg';
    if (!imagejpeg($dst, dirname($dir) . '/' . $name, 86)) {
        throw new ApiError('The photo could not be saved.', 500);
    }
    account_avatar_unlink($c['avatar'] ?? null);
    db_update('customers', ['avatar' => $name], 'id = ?', [$c['id']]);
    return customer_public($c);
}

function account_avatar_unlink(?string $path): void
{
    if ($path && preg_match('#^avatars/[A-Za-z0-9._-]+$#', $path)) {
        @unlink(rtrim((string) cfg('uploads.dir'), '/\\') . '/' . $path);
    }
}

function account_avatar_delete(): array
{
    $c = require_customer();
    account_avatar_unlink($c['avatar'] ?? null);
    db_update('customers', ['avatar' => null], 'id = ?', [$c['id']]);
    return customer_public($c);
}

function account_preferences(): array
{
    $c = require_customer();
    $in = input('preferences', []);
    $p = clean_preferences(is_array($in) ? $in : []);
    db_update('customers', ['preferences' => json_encode($p), 'newsletter' => $p['notify']['offers_email'] ? 1 : 0, 'whatsapp_optin' => $p['notify']['order_whatsapp'] || $p['notify']['offers_whatsapp'] ? 1 : 0], 'id = ?', [$c['id']]);
    if ($p['notify']['offers_email']) {
        dbq('INSERT INTO newsletter_subscribers (email, source, active, created_at) VALUES (?, "account", 1, ?) ON DUPLICATE KEY UPDATE active = 1', [$c['email'], now()]);
    } else {
        dbq('UPDATE newsletter_subscribers SET active = 0 WHERE email = ?', [$c['email']]);
    }
    return customer_public($c);
}

function account_password(): array
{
    $c = require_customer();
    $new = (string) input('password', '');
    $viaCode = (int) ($_SESSION['otp_login_at'] ?? 0) > time() - 900;      // just signed in with an emailed code
    if (!$viaCode && !password_verify((string) input('current', ''), (string) $c['password_hash'])) {
        throw new ApiError('Please correct the highlighted fields.', 422, ['current' => 'Current password is incorrect.']);
    }
    if (strlen($new) < 8) {
        throw new ApiError('Please correct the highlighted fields.', 422, ['password' => 'Use at least 8 characters.']);
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    db_update('customers', ['password_hash' => $hash], 'id = ?', [$c['id']]);
    $_SESSION['customer_sig'] = Security::sig($hash);   // this device stays signed in; every other one is signed out
    unset($_SESSION['otp_login_at']);
    return ['message' => 'Password updated.'];
}

function account_orders(): array
{
    $c = require_customer();
    $orders = db_all('SELECT id, order_no, status, payment_status, payment_method, total, created_at, shipped_at, delivered_at, courier, tracking_no, tracking_url FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 50', [$c['id']]);
    foreach ($orders as &$o) {
        if (Upgrade::ready()) {
            $o['can_return'] = Returns::blocked($o) === null;
            $o['return_status'] = array_map(fn($r) => ['type' => $r['type'], 'status' => $r['status']], db_all('SELECT type, status FROM return_requests WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o['id']]))[0] ?? null;
        }
        unset($o['id']);
        $o['total'] = (float) $o['total'];
        $o['items'] = db_all('SELECT name, size, color, qty, price, total, image FROM order_items WHERE order_id = (SELECT id FROM orders WHERE order_no = ?)', [$o['order_no']]);
        foreach ($o['items'] as &$it) {
            $it['image'] = media_url($it['image'], 200);
        }
        unset($it);
    }
    return $orders;
}

function account_addresses(): array
{
    $c = require_customer();
    return db_all('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, id DESC', [$c['id']]);
}

function account_address_save(): array
{
    $c = require_customer();
    $f = require_fields([
        'name' => ['required' => true, 'max' => 120], 'phone' => ['required' => true, 'type' => 'phone'],
        'address1' => ['required' => true, 'max' => 190], 'address2' => ['max' => 190], 'landmark' => ['max' => 120],
        'city' => ['required' => true, 'max' => 80], 'state' => ['required' => true, 'max' => 80],
        'pincode' => ['required' => true, 'type' => 'pincode'], 'label' => ['max' => 40],
    ]);
    if (!in_array(strtoupper(trim((string) input('country', ''))), ['', 'IN', 'INDIA'], true)) {
        throw new ApiError('We deliver within India only.', 422, ['country' => 'We deliver within India only.']);
    }
    $id = (int) input('id', 0);
    $isDefault = input('is_default') ? 1 : 0;
    $data = $f + ['is_default' => $isDefault];
    if ($isDefault) {
        db_update('customer_addresses', ['is_default' => 0], 'customer_id = ?', [$c['id']]);
    }
    if ($id > 0) {
        db_update('customer_addresses', $data, 'id = ? AND customer_id = ?', [$id, $c['id']]);
    } else {
        $count = (int) db_val('SELECT COUNT(*) FROM customer_addresses WHERE customer_id = ?', [$c['id']]);
        if ($count >= 8) {
            throw new ApiError('You can save up to 8 addresses.');
        }
        if ($count === 0) {
            $data['is_default'] = 1;
        }
        $id = db_insert('customer_addresses', $data + ['customer_id' => $c['id']]);
    }
    return db_row('SELECT * FROM customer_addresses WHERE id = ?', [$id]);
}

function account_address_delete(string $id): array
{
    $c = require_customer();
    dbq('DELETE FROM customer_addresses WHERE id = ? AND customer_id = ?', [(int) $id, $c['id']]);
    return ['message' => 'Address removed.'];
}
