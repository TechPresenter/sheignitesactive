<?php
declare(strict_types=1);

/**
 * Admin bootstrap: session auth, roles, CSRF, flash messages, layout and form helpers.
 * Every admin page starts with:  require __DIR__ . '/includes/init.php';  require_admin('area');
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once SI_ROOT . '/includes/Invoice.php';
require_once SI_ROOT . '/includes/Totp.php';
require_once SI_ROOT . '/includes/QrCode.php';
require_once SI_ROOT . '/includes/integrations/Shiprocket.php';
require_once SI_ROOT . '/includes/payments/Cashfree.php';
require_once SI_ROOT . '/includes/payments/Razorpay.php';
require_once __DIR__ . '/icons.php';

si_session_start();
Security::headers(true);
if (Security::blocked()) {
    http_response_code(403);
    exit('Access from this network address is blocked.');
}
Security::sessionGuard('admin', !defined('SI_NO_TOUCH'));

/* ------------------------------------------------------------------ Navigation */

const ADMIN_NAV = [
    'Overview' => [
        ['index.php',      'Dashboard',     'home',     'dashboard'],
        ['analytics.php',  'Analytics',     'chart',    'analytics'],
        ['traffic.php',    'Website traffic', 'globe',  'analytics'],
        ['reports.php',    'Reports',       'report',   'analytics'],
    ],
    'Sales' => [
        ['orders.php',     'Orders',        'bag',      'orders'],
        ['carts.php',      'Abandoned carts', 'cart',   'orders'],
        ['returns.php',    'Returns',       'refresh',  'returns'],
        ['refunds.php',    'Refunds',       'rupee',    'refunds'],
        ['customers.php',  'Customers',     'users',    'customers'],
        ['reviews.php',    'Reviews',       'star',     'reviews'],
        ['messages.php',   'Enquiries',     'mail',     'messages'],
    ],
    'Catalogue' => [
        ['products.php',   'Products',      'tag',      'catalog'],
        ['categories.php', 'Categories',    'grid',     'catalog'],
        ['inventory.php',  'Inventory',     'box',      'inventory'],
    ],
    'Marketing' => [
        ['coupons.php',    'Coupons',       'ticket',   'marketing'],
        ['banners.php',    'Banners',       'image',    'marketing'],
        ['reels.php',      'Reels',         'play',     'marketing'],
        ['newsletter.php', 'Email campaigns', 'send',   'marketing'],
        ['whatsapp.php',   'WhatsApp',      'whatsapp', 'marketing'],
        ['automations.php', 'Automations',  'bolt',     'marketing'],
        ['seo.php',        'SEO',           'search',   'marketing'],
    ],
    'Storefront' => [
        ['builder.php',    'Designer',      'brush',    'storefront'],
        ['customize.php',  'Customize',     'image',      'storefront'],
        ['design.php',     'Product design', 'grid',    'storefront'],
        ['features.php',   'Features',      'toggle',   'storefront'],
        ['pages.php',      'Pages & policies', 'file',  'storefront'],
        ['blog.php',       'Blog',          'edit',     'storefront'],
        ['chatbot.php?tab=knowledge', 'FAQs',  'report',   'storefront'],
        ['chatbot.php',    'AI assistant',  'spark',    'storefront'],
        ['code.php',       'Custom code',   'code',     'system'],
    ],
    'Configuration' => [
        ['settings.php',   'Settings',      'cog',      'settings'],
        ['shipping.php',   'Shipping',      'truck',    'settings'],
        ['integrations.php', 'Integrations', 'plug',    'system'],
        ['emails.php',     'Email log',     'inbox',    'settings'],
        ['status.php',     'System status', 'alert',    'system'],
        ['security.php',   'Security',      'lock',     'system'],
        ['team.php',       'Team',          'shield',   'system'],
        ['audit.php',      'Activity log',  'clock',    'system'],
    ],
];

/** Areas each role may open. Owner can open everything. */
const ROLE_AREAS = [
    'manager' => ['dashboard', 'analytics', 'orders', 'returns', 'refunds', 'customers', 'reviews', 'messages', 'catalog', 'inventory', 'marketing', 'storefront', 'settings'],
    'staff'   => ['dashboard', 'orders', 'returns', 'refunds', 'customers', 'reviews', 'messages', 'inventory'],
];

/* ------------------------------------------------------------------ Auth */

function admin_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $id = (int) ($_SESSION['admin_id'] ?? 0);
        $u = $id ? db_row('SELECT id, name, email, role, password_hash, totp_enabled FROM admin_users WHERE id = ? AND active = 1', [$id]) : null;
        if ($u) {
            // A password change anywhere ends the sessions that signed in with the old one.
            if (isset($_SESSION['admin_sig']) && !hash_equals((string) $_SESSION['admin_sig'], Security::sig($u['password_hash']))) {
                Security::adminSignOut('password');
                $u = null;
            } else {
                $_SESSION['admin_sig'] ??= Security::sig($u['password_hash']);
                unset($u['password_hash']);
            }
        } elseif ($id) {
            Security::adminSignOut();
        }
    }
    return $u;
}

function can(string $area): bool
{
    $u = admin_user();
    if (!$u) {
        return false;
    }
    return $u['role'] === 'owner' || $area === '' || in_array($area, ROLE_AREAS[$u['role']] ?? [], true);
}

function require_admin(string $area = ''): array
{
    $u = admin_user();
    if (!$u) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $_SESSION['admin_return'] = $_SERVER['REQUEST_URI'] ?? '';
        }
        $why = (string) ($_SESSION['admin_out'] ?? '');
        unset($_SESSION['admin_out']);
        redirect('login.php' . ($why !== '' ? '?out=' . urlencode($why) : ''));
    }
    Upgrade::runIfNeeded();     // new files on a host without a shell: bring the database up to date once
    // When the owner requires two-step sign-in, an admin without it can only reach the page that sets it up.
    if (Security::cfg()['require_admin_2fa'] && (int) ($u['totp_enabled'] ?? 0) !== 1 && !in_array(basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')), ['profile.php', 'logout.php', 'ping.php'], true)) {
        flash('Two-step sign-in is required for every admin. Set it up below to continue.', 'warn');
        redirect('profile.php#twostep');
    }
    if (!can($area)) {
        http_response_code(403);
        layout_start('No access', '');
        echo '<div class="card empty"><h3>You do not have access to this area</h3><p>Ask the store owner to change your role.</p></div>';
        layout_end();
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (Security::postTooLarge()) {
            // PHP dropped the whole form because it was bigger than the server accepts; say so instead of "session expired"
            flash('That upload was too large for the server (' . Security::sizeText((int) ($_SERVER['CONTENT_LENGTH'] ?? 0)) . ' sent, the server accepts ' . Security::sizeText(Security::phpBytes('post_max_size')) . ' per form). Nothing was saved. Choose smaller files, or fewer at a time.', 'error');
            redirect((string) ($_SERVER['REQUEST_URI'] ?? 'index.php'));
        }
        csrf_verify();
    }
    return $u;
}

function csrf_token(): string
{
    if (empty($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = random_token(20);
    }
    return $_SESSION['admin_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(403);
        exit('Session expired. Go back, refresh the page and try again.');
    }
}

/* ------------------------------------------------------------------ Request helpers */

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function post(string $key, mixed $default = ''): mixed
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function get(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_scalar($v) ? trim((string) $v) : $default;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['admin_flash'][] = [$type, $message];
}

function url_with(array $params): string
{
    $q = array_merge($_GET, $params);
    $q = array_filter($q, fn($v) => $v !== null && $v !== '');
    return basename($_SERVER['SCRIPT_NAME']) . ($q ? '?' . http_build_query($q) : '');
}

function dt(?string $datetime, string $format = 'd M Y, h:i A'): string
{
    return $datetime ? date($format, strtotime($datetime)) : '—';
}

function ago(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $d = time() - strtotime($datetime);
    return match (true) {
        $d < 60 => 'just now', $d < 3600 => floor($d / 60) . ' min ago', $d < 86400 => floor($d / 3600) . ' h ago',
        $d < 86400 * 30 => floor($d / 86400) . ' d ago', default => date('d M Y', strtotime($datetime)),
    };
}

function mask_secret(?string $s): string
{
    $s = (string) $s;
    return $s === '' ? '' : (strlen($s) <= 8 ? str_repeat('•', strlen($s)) : substr($s, 0, 4) . str_repeat('•', 10) . substr($s, -4));
}

/** Save posted values for the given setting keys. Secrets left blank or still masked keep their stored value. */
function save_settings(array $keys, array $secretKeys = [], array $toggleKeys = []): void
{
    foreach ($keys as $k) {
        if (in_array($k, $toggleKeys, true)) {
            Settings::set($k, isset($_POST[$k]) ? '1' : '0');
            continue;
        }
        if (!array_key_exists($k, $_POST)) {
            continue;
        }
        $v = is_array($_POST[$k]) ? json_encode($_POST[$k], JSON_UNESCAPED_UNICODE) : trim((string) $_POST[$k]);
        if (in_array($k, $secretKeys, true) && ($v === '' || str_contains($v, '•'))) {
            continue;
        }
        Settings::set($k, $v);
    }
}

function csv_export(string $filename, array $headers, iterable $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers, ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, array_values($r)), ',', '"', '');
    }
    fclose($out);
    exit;
}

/* ------------------------------------------------------------------ UI helpers */

function badge(string $text, string $tone = 'grey'): string
{
    return '<span class="badge badge-' . $tone . '">' . e($text) . '</span>';
}

function status_badge(?string $status): string
{
    $tone = match ($status) {
        'paid', 'delivered', 'approved', 'sent', 'active', 'done', 'recovered', 'converted', 'replied' => 'green',
        'confirmed', 'packed', 'shipped', 'sending', 'read' => 'blue',
        'placed', 'pending', 'retry', 'cod', 'queued', 'new' => 'amber',
        'cancelled', 'failed', 'rejected', 'returned', 'refunded', 'abandoned' => 'red',
        default => 'grey',
    };
    return badge($status === 'cod' ? 'COD' : ucfirst(str_replace('_', ' ', (string) $status)), $tone);
}

function field(string $name, string $label, mixed $value = '', array $o = []): string
{
    $type = $o['type'] ?? 'text';
    $attrs = '';
    foreach ($o['attrs'] ?? [] as $k => $v) {
        $attrs .= ' ' . $k . '="' . e((string) $v) . '"';
    }
    $req = !empty($o['required']) ? ' required' : '';
    $ph = isset($o['placeholder']) ? ' placeholder="' . e($o['placeholder']) . '"' : '';
    $help = isset($o['help']) ? '<small class="help">' . $o['help'] . '</small>' : '';
    $prefix = isset($o['prefix']) ? '<span class="affix">' . e($o['prefix']) . '</span>' : '';
    $suffix = isset($o['suffix']) ? '<span class="affix">' . e($o['suffix']) . '</span>' : '';
    $input = '<input type="' . $type . '" id="f_' . e($name) . '" name="' . e($name) . '" value="' . e((string) $value) . '"' . $ph . $req . $attrs . '>';
    if ($prefix || $suffix) {
        $input = '<div class="affixed">' . $prefix . $input . $suffix . '</div>';
    }
    return '<label class="field ' . ($o['class'] ?? '') . '"><span>' . e($label) . (!empty($o['required']) ? ' <i>*</i>' : '') . '</span>' . $input . $help . '</label>';
}

function textarea_field(string $name, string $label, mixed $value = '', array $o = []): string
{
    $help = isset($o['help']) ? '<small class="help">' . $o['help'] . '</small>' : '';
    return '<label class="field ' . ($o['class'] ?? '') . '"><span>' . e($label) . '</span><textarea id="f_' . e($name) . '" name="' . e($name) . '" rows="' . (int) ($o['rows'] ?? 4) . '"' . (isset($o['placeholder']) ? ' placeholder="' . e($o['placeholder']) . '"' : '') . (!empty($o['mono']) ? ' class="mono"' : '') . '>' . e((string) $value) . '</textarea>' . $help . '</label>';
}

function select_field(string $name, string $label, array $options, mixed $value = '', array $o = []): string
{
    $html = '';
    foreach ($options as $k => $text) {
        $html .= '<option value="' . e((string) $k) . '"' . ((string) $k === (string) $value ? ' selected' : '') . '>' . e((string) $text) . '</option>';
    }
    $help = isset($o['help']) ? '<small class="help">' . $o['help'] . '</small>' : '';
    return '<label class="field ' . ($o['class'] ?? '') . '"><span>' . e($label) . '</span><select id="f_' . e($name) . '" name="' . e($name) . '">' . $html . '</select>' . $help . '</label>';
}

function toggle_field(string $name, string $label, bool $checked, string $help = ''): string
{
    return '<label class="switch-row"><span class="switch"><input type="checkbox" name="' . e($name) . '" value="1"' . ($checked ? ' checked' : '') . '><i></i></span><span class="switch-text"><strong>' . e($label) . '</strong>' . ($help ? '<small>' . $help . '</small>' : '') . '</span></label>';
}

function page_num(): int
{
    return max(1, (int) ($_GET['page'] ?? 1));
}

function pagination(int $total, int $per): string
{
    $pages = (int) ceil($total / max(1, $per));
    if ($pages <= 1) {
        return '<div class="pager"><span>' . number_format($total) . ' record' . ($total === 1 ? '' : 's') . '</span></div>';
    }
    $cur = min(page_num(), $pages);
    $html = '<div class="pager"><span>' . number_format($total) . ' records · page ' . $cur . ' of ' . $pages . '</span><div>';
    $html .= $cur > 1 ? '<a class="btn btn-sm" href="' . e(url_with(['page' => $cur - 1])) . '">‹ Prev</a>' : '';
    for ($i = max(1, $cur - 2); $i <= min($pages, $cur + 2); $i++) {
        $html .= '<a class="btn btn-sm' . ($i === $cur ? ' btn-dark' : '') . '" href="' . e(url_with(['page' => $i])) . '">' . $i . '</a>';
    }
    $html .= $cur < $pages ? '<a class="btn btn-sm" href="' . e(url_with(['page' => $cur + 1])) . '">Next ›</a>' : '';
    return $html . '</div></div>';
}

/** A chart placeholder rendered by admin.js. $series = [['name'=>..,'data'=>[..],'color'=>'#hex'], ...] */
function chart(string $type, array $labels, array $series, int $height = 260, array $opts = []): string
{
    return '<div class="chart" style="height:' . $height . 'px" data-type="' . e($type) . '" data-labels="' . e(json_encode($labels)) . '" data-series="' . e(json_encode($series)) . '" data-opts="' . e(json_encode($opts ?: new stdClass())) . '"></div>';
}

function kpi(string $label, string $value, string $sub = '', string $iconName = 'chart', ?float $deltaPct = null, array $spark = []): string
{
    $delta = '';
    if ($deltaPct !== null) {
        $delta = '<span class="delta ' . ($deltaPct >= 0 ? 'up' : 'down') . '">' . ($deltaPct >= 0 ? '▲' : '▼') . ' ' . abs(round($deltaPct)) . '%</span>';
    }
    $sp = $spark ? '<div class="spark" data-spark="' . e(json_encode(array_values($spark))) . '"></div>' : '';
    return '<div class="kpi"><div class="kpi-top"><span class="kpi-ic">' . icon($iconName, 18) . '</span><span class="kpi-label">' . e($label) . '</span>' . $delta . '</div><div class="kpi-val">' . $value . '</div><div class="kpi-sub">' . $sub . '</div>' . $sp . '</div>';
}

function pct_change(float $now, float $before): ?float
{
    if ($before <= 0) {
        return $now > 0 ? 100.0 : null;
    }
    return ($now - $before) / $before * 100;
}

/** Tabs: $tabs = ['key' => 'Label']; current from ?tab= */
function tabs(array $tabs, string $current): string
{
    $html = '<div class="tabs">';
    foreach ($tabs as $k => $label) {
        $html .= '<a href="' . e(url_with(['tab' => $k, 'page' => null])) . '" class="' . ($k === $current ? 'on' : '') . '">' . $label . '</a>';
    }
    return $html . '</div>';
}

/**
 * Date range from ?from=&to= or ?range=today|yesterday|7|30|90|365 (default $defaultDays).
 * Both ends are whole days, so "yesterday" ends at 23:59:59. Dates that do not exist are ignored, swapped ones are put right.
 * With $defaultDays = 0 the default is "all dates": from and to come back as '' (no limit) and days as 0.
 * Returns [from, to, days, key of the choice in use].
 */
function date_range(int $defaultDays = 30): array
{
    $date = fn(string $k): string => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', get($k), $m) && (int) $m[1] >= 1900 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? get($k) : '';
    [$from, $to, $range] = [$date('from'), $date('to'), get('range')];
    $n = ctype_digit($range) ? min((int) $range, 3650) : 0;
    if ($from !== '' || $to !== '') {
        $key = 'custom';
        $to = $to ?: max($from, date('Y-m-d'));
        $back = $n ?: $defaultDays;
        if ($from === '' && $back > 0) {
            $from = date('Y-m-d', strtotime($to . ' -' . ($back - 1) . ' days'));
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
    } elseif ($range === 'today' || $range === 'yesterday') {
        $key = $range;
        $from = $to = date('Y-m-d', strtotime($range));
    } else {
        $n = $n ?: $defaultDays;
        $key = $n ? (string) $n : 'all';
        [$from, $to] = $n ? [date('Y-m-d', strtotime('-' . ($n - 1) . ' days')), date('Y-m-d')] : ['', ''];
    }
    $days = $from === '' ? 0 : (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    return [$from, $to, $days, $key];
}

/** Quick choices plus custom dates, for the range returned by date_range(). $all adds an "All" choice for pages whose default is every date. */
function range_picker(string $from, string $to, bool $all = false): string
{
    $cur = date_range($all ? 0 : 30)[3];
    $html = '<form class="range" method="get" aria-label="Date range">';
    foreach ($_GET as $k => $v) {
        if (!in_array($k, ['from', 'to', 'range', 'page'], true) && is_scalar($v)) {
            $html .= '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">';
        }
    }
    $choices = ($all ? ['all' => 'All'] : []) + ['today' => 'Today', 'yesterday' => 'Yesterday', '7' => '7 days', '30' => '30 days', '90' => '90 days', '365' => '12 months'];
    foreach ($choices as $k => $label) {
        $on = $cur === (string) $k;
        $html .= '<a class="chip' . ($on ? ' on' : '') . '"' . ($on ? ' aria-current="true"' : '') . ' href="' . e(url_with(['range' => $k === 'all' ? null : $k, 'from' => null, 'to' => null, 'page' => null])) . '">' . $label . '</a>';
    }
    $on = $cur === 'custom';
    return $html . '<details class="range-custom"' . ($on ? ' open' : '') . '><summary class="chip' . ($on ? ' on' : '') . '">' . icon('clock', 14) . ' Custom</summary>'
        . '<div class="range-dates"><input type="date" name="from" value="' . e($from) . '" aria-label="From date"><span>to</span><input type="date" name="to" value="' . e($to) . '" aria-label="To date"><button class="btn btn-sm btn-dark">Apply</button></div></details></form>';
}

/* ------------------------------------------------------------------ Layout */

function layout_start(string $title, string $active, array $o = []): void
{
    $u = admin_user();
    $store = (string) Settings::get('store_name', 'SHE IGNITES');
    $site = rtrim((string) cfg('app.base_path', '/'), '/') . '/';
    $badges = [];
    try {
        $badges = [
            'orders.php'    => (int) db_val("SELECT COUNT(*) FROM orders WHERE status IN ('placed','confirmed') AND payment_status IN ('paid','cod')"),
            'reviews.php'   => (int) db_val("SELECT COUNT(*) FROM reviews WHERE status = 'pending'"),
            'messages.php'  => (int) db_val("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'"),
            'inventory.php' => (int) db_val('SELECT COUNT(*) FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.active = 1 AND v.stock <= ' . (int) Settings::get('low_stock_threshold', 5)),
            'carts.php'     => (int) db_val("SELECT COUNT(*) FROM carts WHERE status = 'abandoned'"),
            'returns.php'   => Upgrade::ready() ? (int) db_val("SELECT COUNT(*) FROM return_requests WHERE status IN ('requested', 'received')") : 0,
            'refunds.php'   => Upgrade::ready() ? (int) db_val("SELECT COUNT(*) FROM refunds WHERE status IN ('pending', 'failed')") : 0,
        ];
    } catch (Throwable) {
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' · ' . e($store) . ' Admin</title><meta name="robots" content="noindex">';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Cormorant+Garamond:wght@600;700&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="assets/admin.css?v=' . @filemtime(dirname(__DIR__) . '/assets/admin.css') . '"></head><body>';
    echo '<div class="shell"><aside class="side" id="side"><a class="brand" href="index.php"><img src="' . e($site) . 'uploads/brand/logo-mark.jpg?v=' . (int) @filemtime(dirname(__DIR__, 2) . '/uploads/brand/logo-mark.jpg') . '" alt=""><span><b>SHE IGNITES</b><small>Store admin</small></span></a><nav>';
    foreach (ADMIN_NAV as $group => $links) {
        $visible = array_filter($links, fn($l) => can($l[3]));
        if (!$visible) {
            continue;
        }
        echo '<div class="nav-group">' . e($group) . '</div>';
        foreach ($visible as [$file, $label, $ic]) {
            $n = $badges[$file] ?? 0;
            echo '<a href="' . $file . '" class="' . ($active === $file ? 'on' : '') . '">' . icon($ic) . '<span>' . e($label) . '</span>' . ($n > 0 ? '<em>' . ($n > 99 ? '99+' : $n) . '</em>' : '') . '</a>';
        }
    }
    echo '</nav><div class="side-foot"><a href="' . e($site) . '" target="_blank">' . icon('external', 16) . '<span>View storefront</span></a></div></aside><div class="side-scrim" data-toggle-side></div>';
    echo '<div class="main"><header class="top"><button class="icon-btn menu-btn" type="button" data-toggle-side aria-label="Menu">' . icon('menu', 20) . '</button>';
    echo '<form class="top-search" action="orders.php" method="get">' . icon('search', 16) . '<input type="search" name="q" placeholder="Search orders by number, name, phone or email"></form><div class="top-right">';
    echo '<a class="top-link" href="' . e($site) . '" target="_blank" title="Open storefront">' . icon('external', 16) . '<span>Storefront</span></a>';
    if ($u) {
        echo '<div class="user" tabindex="0"><span class="avatar">' . e(strtoupper(mb_substr($u['name'], 0, 1))) . '</span><span class="user-meta"><b>' . e($u['name']) . '</b><small>' . e(ucfirst($u['role'])) . '</small></span><div class="user-menu"><a href="profile.php">' . icon('cog', 16) . ' My profile</a><a href="logout.php">' . icon('logout', 16) . ' Sign out</a></div></div>';
    }
    echo '</div></header><div class="content">';
    echo '<div class="page-head"><div><h1>' . e($title) . '</h1>' . (isset($o['subtitle']) ? '<p>' . $o['subtitle'] . '</p>' : '') . '</div><div class="page-actions">' . ($o['actions'] ?? '') . '</div></div>';
    foreach ($_SESSION['admin_flash'] ?? [] as [$type, $msg]) {
        echo '<div class="flash flash-' . e($type) . '">' . icon($type === 'error' ? 'x' : 'check', 16) . '<span>' . $msg . '</span></div>';
    }
    unset($_SESSION['admin_flash']);
}

function layout_end(): void
{
    echo '</div><footer class="foot">SHE IGNITES ACTIVE &amp; CO · Admin · Built by Appsgain Technologies Private Limited</footer></div></div>';
    echo '<script>window.SI_SEC = ' . json_encode(['idle' => Security::adminIdleLeft(), 'warn' => 60, 'csrf' => csrf_token(), 'uploadMax' => Security::uploadMaxBytes(), 'uploadMaxText' => Security::sizeText(Security::uploadMaxBytes()), 'postMax' => Security::phpBytes('post_max_size') === PHP_INT_MAX ? 0 : Security::phpBytes('post_max_size')]) . ';</script><script src="assets/security.js?v=' . @filemtime(dirname(__DIR__) . '/assets/security.js') . '"></script>';
    echo '<script src="assets/admin.js?v=' . @filemtime(dirname(__DIR__) . '/assets/admin.js') . '"></script><script src="assets/pw-toggle.js?v=' . @filemtime(dirname(__DIR__) . '/assets/pw-toggle.js') . '"></script></body></html>';
}
