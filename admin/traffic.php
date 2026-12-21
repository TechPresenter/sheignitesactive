<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/stats.php';
require __DIR__ . '/includes/traffic-report.php';
$me = require_admin('analytics');
$ready = Traffic::ready();
$canSet = can('settings');
$canDelete = can('system');   // store owner only
$cookiePath = (string) cfg('app.base_path', '/');

/* ------------------------------------------------------------------ settings */
if (is_post()) {
    $action = (string) post('action');
    if ($action === 'device') {
        $off = post('exclude') === '1';
        setcookie(Traffic::OFF_COOKIE, $off ? '1' : '', ['expires' => $off ? time() + 86400 * 730 : time() - 3600, 'path' => $cookiePath, 'secure' => si_is_https(), 'samesite' => 'Lax']);
        flash($off ? 'This browser will not be counted any more.' : 'This browser is counted again when you are signed out of the admin.');
    } elseif ($action === 'save' && $canSet) {
        Settings::set('traffic_enabled', isset($_POST['traffic_enabled']) ? '1' : '0');
        $keep = (int) post('traffic_retention_days');
        if (isset(Traffic::RETENTION[$keep])) {
            Settings::set('traffic_retention_days', (string) $keep);
        }
        $gone = Traffic::purge();
        audit('traffic_settings', 'settings', '', ['enabled' => Traffic::enabled(), 'retention_days' => Traffic::retentionDays(), 'removed' => $gone]);
        flash('Settings saved.' . ($gone ? ' ' . number_format($gone) . ' older visits were removed.' : ''));
    } elseif ($action === 'delete' && $canDelete) {
        if ($ready && strtoupper((string) post('confirm_word')) === 'DELETE') {
            $n = (int) db_val('SELECT COUNT(*) FROM traffic_sessions');
            Traffic::deleteAll();
            audit('traffic_deleted', 'settings', '', ['visits' => $n]);
            flash(number_format($n) . ' visits were deleted. Counting starts again from now.');
        } else {
            flash('Nothing was deleted. Type DELETE in the box to confirm.', 'error');
        }
    } else {
        flash('You do not have permission to change this.', 'error');
    }
    redirect('traffic.php?tab=settings');
}

/* ------------------------------------------------------------------ period and filters */
$tabs = ['overview' => 'Overview', 'live' => 'Live now', 'sources' => 'Sources', 'pages' => 'Pages', 'products' => 'Products', 'audience' => 'Audience', 'behaviour' => 'Behaviour', 'settings' => 'Settings'];
$tab = isset($tabs[get('tab')]) ? get('tab') : 'overview';
$device = isset(Traffic::DEVICES[get('device')]) ? get('device') : '';
$channel = isset(Traffic::CHANNELS[get('channel')]) ? get('channel') : '';

[$from, $to, $days] = date_range(30);
$today = date('Y-m-d');
$prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
$prevFrom = date('Y-m-d', strtotime($from . ' -' . $days . ' days'));
// A period that includes today is not finished yet, so the one before is cut at the same time of day.
$cut = $to === $today;
$now = new TrafficReport($from . ' 00:00:00', date('Y-m-d 00:00:00', strtotime($to . ' +1 day')), $device, $channel);
$prev = new TrafficReport($prevFrom . ' 00:00:00', $cut ? $prevTo . date(' H:i:s') : $from . ' 00:00:00', $device, $channel);
$since = $ready ? db_val('SELECT MIN(started_at) FROM traffic_sessions') : null;
$compare = $since !== null && $since < $prev->from;   // a comparison needs data from the whole earlier period

/* ------------------------------------------------------------------ helpers */
$dur = function (float $s): string {
    $s = (int) round($s);
    return $s < 60 ? $s . 's' : ($s < 3600 ? intdiv($s, 60) . 'm ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's' : intdiv($s, 3600) . 'h ' . intdiv($s % 3600, 60) . 'm');
};
$pct = fn(?float $v): string => $v === null ? '—' : (round($v, 1) == round($v) ? (string) round($v) : number_format($v, 1)) . '%';
$plural = fn(int $n, string $one, string $many = ''): string => number_format($n) . ' ' . ($n === 1 ? $one : ($many ?: $one . 's'));
$pageUrl = fn(string $p): string => rtrim($cookiePath, '/') . $p;

/** KPI tile with a change against the period before. $better: 1 up is good, -1 down is good, 0 neutral. */
$tile = function (string $label, string $value, string $sub, string $icon, float $cur, float $old, int $better = 1) use ($compare): string {
    $delta = '';
    if ($compare && $old > 0) {
        $d = ($cur - $old) / $old * 100;
        $tone = $better === 0 || abs($d) < 0.5 ? 'same' : (($d > 0) === ($better > 0) ? 'up' : 'down');
        $delta = '<span class="delta ' . $tone . '" title="Compared with the period before">' . ($d >= 0 ? '▲' : '▼') . ' ' . abs(round($d)) . '%</span>';
    }
    return '<div class="kpi"><div class="kpi-top"><span class="kpi-ic">' . icon($icon, 18) . '</span><span class="kpi-label">' . e($label) . '</span>' . $delta . '</div><div class="kpi-val">' . e($value) . '</div><div class="kpi-sub">' . e($sub) . '</div></div>';
};

/* ------------------------------------------------------------------ tables: one definition for the screen and the CSV file */
$nameOf = fn(array $map) => fn(string $k): string => $map[$k] ?? $k;
$langName = function (string $code): string {
    $n = function_exists('locale_get_display_language') ? (string) locale_get_display_language($code, 'en') : '';
    return ($n !== '' && $n !== $code ? $n : (['en' => 'English', 'hi' => 'Hindi', 'bn' => 'Bengali', 'ta' => 'Tamil', 'te' => 'Telugu', 'mr' => 'Marathi', 'gu' => 'Gujarati', 'kn' => 'Kannada', 'ml' => 'Malayalam', 'pa' => 'Punjabi', 'ur' => 'Urdu'][strtolower(substr($code, 0, 2))] ?? $code)) . (strlen($code) > 2 ? ' (' . $code . ')' : '');
};
// [key, heading, kind]; kinds: text, page, product, bar (number with a bar), int, pct, time, money, dec, when
$full = [['sessions', 'Visits', 'bar'], ['visitors', 'Visitors', 'int'], ['per_session', 'Pages / visit', 'dec'], ['time', 'Avg. time', 'time'], ['bounce', 'Bounce', 'pct'], ['orders', 'Orders', 'int'], ['conversion', 'Conversion', 'pct'], ['revenue', 'Revenue', 'money']];
$short = [['sessions', 'Visits', 'bar'], ['bounce', 'Bounce', 'pct'], ['orders', 'Orders', 'int'], ['conversion', 'Conversion', 'pct']];
$dim = fn(string $d) => fn(int $n): array => $now->by($d, $n);
$T = [
    'channels' => ['sources', 'Channels', 'How people reached the store', [['label', 'Channel', 'text', $nameOf(Traffic::CHANNELS)], ...$full], $dim('channel')],
    'sources' => ['sources', 'Sources', 'The site or app behind each visit', [['label', 'Source', 'text'], ...$full], $dim('source')],
    'campaigns' => ['sources', 'Campaigns', 'Visits that came through a link with campaign tags', [['label', 'Campaign', 'text'], ['utm_source', 'Source', 'text'], ['utm_medium', 'Medium', 'text'], ...$full], fn(int $n) => $now->campaigns($n)],
    'referrers' => ['sources', 'Referring sites', 'Websites that link to you', [['label', 'Website', 'text'], ...$short], $dim('ref_host')],
    'ads' => ['sources', 'Ads and posts', 'The “content” tag of your links', [['label', 'Content tag', 'text'], ...$short], $dim('utm_content')],
    'pages' => ['pages', 'Top pages', 'Every page people opened', [['label', 'Page', 'page'], ['views', 'Views', 'bar'], ['visitors', 'Visitors', 'int'], ['time', 'Avg. time', 'time'], ['scroll', 'Scrolled', 'pct'], ['exits', 'Left here', 'int'], ['exit_rate', 'Exit rate', 'pct']], fn(int $n) => $now->pages($n)],
    'landing' => ['pages', 'Landing pages', 'The first page of a visit', [['label', 'Page', 'page'], ...$short], $dim('entry_path')],
    'exits' => ['pages', 'Exit pages', 'The last page of a visit', [['label', 'Page', 'page'], ...$short], $dim('exit_path')],
    'missing' => ['pages', 'Pages not found (404)', 'Addresses people tried that do not exist. Fix the link, or add a page.', [['label', 'Address', 'text'], ['views', 'Times', 'bar'], ['from', 'Came from', 'text'], ['last', 'Last seen', 'when']], fn(int $n) => $now->missing($n)],
    'products' => ['products', 'From view to sale', 'Visits that looked at a product, added it and bought it', [['label', 'Product', 'product'], ['viewed', 'Viewed', 'bar'], ['added', 'Added to bag', 'int'], ['add_rate', 'Add rate', 'pct'], ['orders', 'Bought', 'int'], ['buy_rate', 'Buy rate', 'pct'], ['units', 'Units', 'int'], ['revenue', 'Revenue', 'money']], fn(int $n) => $now->products($n)],
    'searches' => ['products', 'What people search for', 'Words typed in the store’s search', [['label', 'Search', 'text'], ['times', 'Searches', 'bar'], ['sessions', 'Visits', 'int'], ['found', 'Products found', 'int']], fn(int $n) => $now->searches(false, $n)],
    'nothing' => ['products', 'Searches with no results', 'Demand you are not serving yet: add a product, or these words as product tags', [['label', 'Search', 'text'], ['times', 'Searches', 'bar'], ['sessions', 'Visits', 'int'], ['last', 'Last searched', 'when']], fn(int $n) => $now->searches(true, $n)],
    'filters' => ['products', 'Shop filters used', 'Sizes, colours and sorting people choose', [['label', 'Filter', 'text'], ['times', 'Times', 'bar'], ['sessions', 'Visits', 'int']], fn(int $n) => $now->filters($n)],
    'devices' => ['audience', 'Devices', '', [['label', 'Device', 'text', $nameOf(Traffic::DEVICES)], ...$short], $dim('device')],
    'browsers' => ['audience', 'Browsers', '', [['label', 'Browser', 'text'], ...$short], $dim('browser')],
    'systems' => ['audience', 'Operating systems', '', [['label', 'System', 'text'], ...$short], $dim('os')],
    'screens' => ['audience', 'Screen sizes', 'Width × height in CSS pixels', [['label', 'Screen', 'text', fn(string $s) => str_replace('x', ' × ', $s)], ...$short], $dim('screen')],
    'languages' => ['audience', 'Browser language', '', [['label', 'Language', 'text', $langName], ...$short], $dim('lang')],
    'shown' => ['audience', 'Store language', 'The language the store was shown in', [['label', 'Language', 'text', $nameOf(['en' => 'English', 'hi' => 'Hindi'])], ...$short], $dim('site_lang')],
    'themes' => ['audience', 'Light or dark', 'How the store was shown', [['label', 'Theme', 'text', 'ucfirst'], ...$short], $dim('theme')],
    'countries' => ['audience', 'Countries', 'From your CDN', [['label', 'Country', 'text', fn(string $c) => function_exists('locale_get_display_region') ? (string) locale_get_display_region('-' . $c, 'en') : $c], ...$short], $dim('country')],
    'states' => ['audience', 'Buyers by state', 'From delivery addresses', [['label', 'State', 'text'], ['orders', 'Orders', 'bar'], ['revenue', 'Revenue', 'money']], fn(int $n) => $now->places('state', $n)],
    'cities' => ['audience', 'Buyers by city', 'From delivery addresses', [['label', 'City', 'text'], ['orders', 'Orders', 'bar'], ['revenue', 'Revenue', 'money']], fn(int $n) => $now->places('city', $n)],
    'bots' => ['audience', 'Bots and crawlers', 'Counted apart and never mixed with visitors', [['label', 'Name', 'text'], ['hits', 'Page loads', 'bar']], fn(int $n) => $now->bots($n)],
];

if (($key = get('export')) !== '' && isset($T[$key]) && $ready) {
    [, , , $cols, $fetch] = $T[$key];
    $rows = [];
    foreach ($fetch(5000) as $r) {
        $line = [];
        foreach ($cols as $c) {
            $v = $r[$c[0]] ?? '';
            $line[] = isset($c[3]) ? $c[3]((string) $v) : (is_float($v) ? round($v, 2) : $v);
        }
        $rows[] = $line;
    }
    csv_export('traffic-' . $key . '-' . $from . '-to-' . $to, array_map(fn($c) => $c[1] . (['pct' => ' %', 'time' => ' (seconds)', 'money' => ' (INR)'][$c[2]] ?? ''), $cols), $rows);
}

/** A card with one of the tables above. $only names the columns to show where the card is narrow; the CSV always has all of them. */
$table = function (string $key, string $empty, int $show = 10, array $only = []) use ($T, $dur, $pct, $pageUrl): string {
    [, $title, $desc, $cols, $fetch] = $T[$key];
    $cols = $only ? array_values(array_filter($cols, fn($c) => $c[0] === 'label' || in_array($c[0], $only, true))) : $cols;
    $rows = $fetch(50);
    $html = '<div class="card flush tf-card"><div class="card-head"><div><h3>' . e($title) . '</h3>' . ($desc ? '<p>' . e($desc) . '</p>' : '') . '</div>'
        . ($rows ? '<a class="btn btn-sm" href="' . e(url_with(['export' => $key])) . '" aria-label="Download ' . e($title) . ' as CSV">' . icon('download', 14) . ' CSV</a>' : '') . '</div>';
    if (!$rows) {
        return $html . '<p class="tf-empty">' . $empty . '</p></div>';
    }
    $names = $cols[0][2] === 'page' ? TrafficReport::names(array_column($rows, 'label')) : [];
    $max = 1;
    foreach ($cols as $c) {
        if ($c[2] === 'bar') {
            $max = max(1, ...array_column($rows, $c[0]));
        }
    }
    $html .= '<div class="table-wrap" tabindex="0" role="region" aria-label="' . e($title) . '"><table class="t tf-t"><thead><tr>';
    foreach ($cols as $i => $c) {
        $html .= '<th' . ($i && !in_array($c[2], ['text', 'bar', 'when'], true) ? ' class="r"' : '') . '>' . e($c[1]) . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $n => $r) {
        $html .= '<tr' . ($n >= $show ? ' class="tf-more" hidden' : '') . '>';
        foreach ($cols as $c) {
            $v = $r[$c[0]] ?? null;
            $html .= match ($c[2]) {
                'page' => '<td class="tf-main">' . (str_contains((string) $v, '/:') ? '<b>' . e($names[$v] ?? (string) $v) . '</b>' : '<a href="' . e($pageUrl((string) $v)) . '" target="_blank" rel="noopener">' . e($names[$v] ?? (string) $v) . '</a>') . (isset($names[$v]) ? '<small>' . e((string) $v) . '</small>' : '') . '</td>',
                'product' => '<td class="tf-main"><a href="product.php?id=' . (int) $r['id'] . '">' . e((string) $v) . '</a></td>',
                'bar' => '<td class="tf-bar"><b>' . number_format((int) $v) . '</b><span class="bar"><i style="width:' . round((int) $v / $max * 100) . '%"></i></span></td>',
                'int' => '<td class="r">' . ($v === null ? '—' : number_format((int) $v)) . '</td>',
                'dec' => '<td class="r">' . number_format((float) $v, 1) . '</td>',
                'pct' => '<td class="r">' . $pct($v === null ? null : (float) $v) . '</td>',
                'time' => '<td class="r nowrap">' . $dur((float) $v) . '</td>',
                'money' => '<td class="r nowrap">' . money(round((float) $v)) . '</td>',
                'when' => '<td class="nowrap">' . ago((string) $v) . '</td>',
                default => '<td class="tf-main">' . (($v ?? '') === '' ? '<span class="muted">—</span>' : e(isset($c[3]) ? $c[3]((string) $v) : (string) $v)) . '</td>',
            };
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div>';
    $left = count($rows) - $show;
    return $html . ($left > 0 ? '<button type="button" class="tf-show" data-tf-more>Show ' . $left . ' more</button>' : '') . '</div>';
};

/* ------------------------------------------------------------------ page */
$dateText = $from === $to ? dt($from, 'd M Y') : dt($from, 'd M Y') . ' to ' . dt($to, 'd M Y');
layout_start('Website traffic', 'traffic.php', [
    'subtitle' => 'Counted by your own store, with no outside service. ' . ($tab === 'live' || $tab === 'settings' ? '' : e($dateText) . '.'),
    'actions' => $tab === 'live' || $tab === 'settings' ? '' : range_picker($from, $to),
]);
$v = fn(string $f): string => 'assets/' . $f . '?v=' . (int) @filemtime(__DIR__ . '/assets/' . $f);
echo '<link rel="stylesheet" href="' . $v('traffic.css') . '">';

if (!$ready) {
    echo '<div class="card empty"><h3>The visit tables could not be created</h3><p>Upload <code>database/migrations_015.sql</code> with the new files and open this page again. The reason is in <code>storage/logs/app.log</code>.</p></div>';
    layout_end();
    exit;
}
echo tabs($tabs, $tab);

if (!Traffic::enabled() && $tab !== 'settings') {
    echo '<div class="flash flash-warn">' . icon('alert', 16) . '<span>Counting is switched off, so no new visits are recorded. <a href="traffic.php?tab=settings">Switch it on</a></span></div>';
}

if ($tab !== 'settings'): ?>
<form class="tf-filters" method="get" aria-label="Filter visits">
  <?php foreach ($_GET as $k => $val): if (in_array($k, ['tab', 'range', 'from', 'to'], true) && is_scalar($val)): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $val) ?>"><?php endif; endforeach; ?>
  <select name="device" aria-label="Device" data-autosubmit><option value="">All devices</option><?php foreach (Traffic::DEVICES as $k => $n): ?><option value="<?= $k ?>"<?= $k === $device ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
  <select name="channel" aria-label="Channel" data-autosubmit><option value="">All channels</option><?php foreach (Traffic::CHANNELS as $k => $n): ?><option value="<?= $k ?>"<?= $k === $channel ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
  <?php if ($device || $channel): ?><a class="btn btn-sm btn-ghost" href="<?= e(url_with(['device' => null, 'channel' => null, 'page' => null])) ?>"><?= icon('x', 14) ?> Clear filters</a><?php endif; ?>
</form>
<?php endif;

$none = !$since;
if ($none && !in_array($tab, ['live', 'settings'], true)) { ?>
<div class="card tf-start">
  <span class="tf-start-ic"><?= icon('globe', 26) ?></span>
  <div><h3>No visits recorded yet</h3>
    <p>Counting begins with the first visitor from now on. Visits made before this page existed were not recorded, so there is no history to show.</p>
    <p>To test it: open the store in a private window (there you are not signed in as an admin), look at two or three pages, then open <a href="traffic.php?tab=live">Live now</a>.</p></div>
</div>
<?php }

/* ================================================================== OVERVIEW */
if ($tab === 'overview' && !$none) {
    $c = $now->totals();
    $p = $compare ? $prev->totals() : ['visitors' => 0, 'sessions' => 0, 'views' => 0, 'per_session' => 0, 'time' => 0, 'bounce' => 0, 'conversion' => 0, 'rps' => 0, 'revenue' => 0];
    $was = fn(string $text): string => $compare ? 'before: ' . $text : '';
    $unit = $days === 1 ? 'hour' : ($days <= 92 ? 'day' : 'week');
    $points = $unit === 'hour' ? 24 : ($unit === 'day' ? $days : (int) ceil($days / 7));
    $cs = $now->series($unit, $points);
    $ps = $compare ? (new TrafficReport($prev->from, $now->from, $device, $channel))->series($unit, $points) : null;
    $labels = $full2 = [];
    for ($i = 0; $i < $points; $i++) {
        $start = strtotime($from . ($unit === 'hour' ? " +$i hours" : ' +' . $i * ($unit === 'week' ? 7 : 1) . ' days'));
        $labels[] = date($unit === 'hour' ? 'ga' : 'j M', $start);
        $full2[] = $unit === 'hour' ? date('g a', $start) . ' to ' . date('g a', $start + 3600) : ($unit === 'day' ? date('D, j M', $start) : date('j M', $start) . ' to ' . date('j M', min(strtotime($to), $start + 6 * 86400)));
        $end = $start + ['hour' => 3600, 'day' => 86400, 'week' => 7 * 86400][$unit];
        if ($start > time() || $end <= strtotime((string) $since)) {
            foreach ($cs as $k => $_) {
                $cs[$k][$i] = null;   // not happened yet, or before counting began: a gap, not a zero
            }
        }
    }
    [$sales, $linked] = $now->reconcile();
    $act = $now->actions(); ?>
<p class="tf-note"><?php if ($compare): ?>Arrows compare with <?= e($prevFrom === $prevTo ? dt($prevFrom, 'd M') : dt($prevFrom, 'd M') . ' to ' . dt($prevTo, 'd M')) ?><?= $cut ? ', up to the same time of day' : '' ?>.<?php else: ?>Counting since <?= e(dt($since)) ?>. A comparison appears once the period before has data as well.<?php endif; ?></p>
<div class="kpis tf-kpis">
  <?= $tile('Visitors', number_format($c['visitors']), $was(number_format($p['visitors'])), 'users', $c['visitors'], $p['visitors']) ?>
  <?= $tile('Visits', number_format($c['sessions']), $was(number_format($p['sessions'])), 'external', $c['sessions'], $p['sessions']) ?>
  <?= $tile('Page views', number_format($c['views']), $was(number_format($p['views'])), 'file', $c['views'], $p['views']) ?>
  <?= $tile('Pages per visit', number_format($c['per_session'], 1), $was(number_format($p['per_session'], 1)), 'grid', $c['per_session'], $p['per_session']) ?>
  <?= $tile('Time per visit', $dur($c['time']), $was($dur($p['time'])), 'clock', $c['time'], $p['time']) ?>
  <?= $tile('Bounce rate', $pct($c['bounce']), $was($pct($p['bounce'])), 'logout', $c['bounce'], $p['bounce'], -1) ?>
  <?= $tile('Conversion', $pct($c['conversion']), $plural($c['buyers'], 'visit') . ' with an order', 'bag', $c['conversion'], $p['conversion']) ?>
  <?= $tile('Revenue per visit', money(round($c['rps'], $c['rps'] < 100 ? 2 : 0)), money(round($c['revenue'])) . ' from ' . $plural($c['orders'], 'order'), 'rupee', $c['rps'], $p['rps']) ?>
</div>

<div class="card">
  <div class="card-head"><div><h3><?= ['hour' => 'Hour by hour', 'day' => 'Day by day', 'week' => 'Week by week'][$unit] ?></h3><p><?= e($dateText) ?></p></div>
    <div class="tf-seg" role="group" aria-label="What the chart shows"><button type="button" data-tf-metric="visitors" aria-pressed="true">Visitors</button><button type="button" data-tf-metric="sessions" aria-pressed="false">Visits</button><button type="button" data-tf-metric="views" aria-pressed="false">Page views</button></div></div>
  <div class="tf-line" tabindex="0" role="img" aria-label="Visitors over time. The numbers are in the table below the chart." data-tf-line="<?= e(json_encode(['labels' => $labels, 'full' => $full2, 'cur' => $cs, 'prev' => $ps, 'names' => ['visitors' => 'Visitors', 'sessions' => 'Visits', 'views' => 'Page views']])) ?>"></div>
  <?php if ($ps): ?><div class="legend tf-legend"><span style="--c:#ca2329">This period</span><span style="--c:#a3a7b1">Period before</span></div><?php endif; ?>
  <details class="tf-data"><summary>Show as a table</summary><div class="table-wrap"><table class="t"><thead><tr><th>When</th><th class="r">Visitors</th><th class="r">Visits</th><th class="r">Page views</th></tr></thead><tbody>
    <?php foreach ($full2 as $i => $l): if ($cs['views'][$i] === null) { continue; } ?><tr><td><?= e($l) ?></td><td class="r"><?= number_format($cs['visitors'][$i]) ?></td><td class="r"><?= number_format($cs['sessions'][$i]) ?></td><td class="r"><?= number_format($cs['views'][$i]) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></details>
</div>

<div class="grid g2 mt">
  <?= $table('channels', 'No visits match this period and filter.', 8, ['sessions', 'bounce', 'orders', 'conversion']) ?>
  <?= $table('pages', 'No pages were opened in this period.', 8, ['views', 'visitors', 'time']) ?>
</div>

<div class="grid g3 mt">
  <div class="card">
    <div class="card-head"><div><h3>New or returning</h3><p>Share of visits</p></div></div>
    <?php $mix = [['New', $c['fresh'], '#ca2329'], ['Returning', $c['back'], '#2f5f9e'], ['Not known', $c['unknown'], '#c9ccd4']]; $all = max(1, $c['sessions']); ?>
    <div class="tf-split" aria-hidden="true"><?php foreach ($mix as [$n, $x, $col]): if ($x): ?><i style="flex:<?= $x ?>;background:<?= $col ?>"></i><?php endif; endforeach; ?></div>
    <ul class="donut-legend"><?php foreach ($mix as [$n, $x, $col]): ?><li><span style="--c:<?= $col ?>"><?= $n ?></span><b><?= number_format($x) ?> · <?= $pct($x / $all * 100) ?></b></li><?php endforeach; ?></ul>
    <p class="tf-small">“Not known” are visitors who did not accept analytics cookies. Nothing is stored in their browser, so they cannot be recognised on another day.</p>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>What visitors did</h3><p>Visits with at least one</p></div></div>
    <ul class="list tf-list">
      <?php foreach (['view_item' => 'Looked at a product', 'add_to_cart' => 'Added to bag', 'begin_checkout' => 'Started checkout', 'search' => 'Used the search', 'filter' => 'Filtered the shop', 'sign_up' => 'Created an account', 'newsletter' => 'Joined the newsletter'] as $k => $n): ?><li><span><?= $n ?></span><b><?= number_format($act[$k] ?? 0) ?></b></li><?php endforeach; ?>
    </ul>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Orders and visits</h3><p>Checked against your orders</p></div></div>
    <ul class="list tf-list"><li><span>Sales in this period</span><b><?= number_format($sales) ?></b></li><li><span>Linked to a visit</span><b><?= number_format($linked) ?></b></li><li><span>Without a visit</span><b><?= number_format($sales - $linked) ?></b></li></ul>
    <p class="tf-small">Order amounts come from the orders themselves, never from the browser. An order is linked only when the shopper accepted analytics cookies, so orders from everyone else count as “Without a visit”. These three numbers ignore the filters.</p>
  </div>
</div>

<details class="card mt tf-how"><summary>How these numbers are counted</summary>
  <ul>
    <li><b>Visit:</b> pages opened by one person with no gap longer than <?= Traffic::SESSION_MINUTES ?> minutes. A visit belongs to the day it started.</li>
    <li><b>Visitor:</b> one browser. People who did not accept analytics cookies count once per day, so over a longer period the same person can count more than once.</li>
    <li><b>Time per visit:</b> only while the page is visible and being used. It stops after two minutes without a touch, click or scroll.</li>
    <li><b>Bounce:</b> one page opened and nothing else done: no search, filter, bag or sign-up.</li>
    <li><b>Conversion:</b> visits with a sale, divided by all visits. A sale is a paid or COD order that was not cancelled or returned, the same as on the Analytics page.</li>
    <li><b>Not counted:</b> signed-in admins, browsers you excluded, bots, the design preview, and people whose browser sends Do Not Track or Global Privacy Control. The total is therefore a little below the real number, and will not match Google Analytics exactly.</li>
  </ul>
</details>
<?php }

/* ================================================================== LIVE */
if ($tab === 'live') { ?>
<div id="tfLive" data-url="traffic-live.php?<?= e(http_build_query(array_filter(['device' => $device, 'channel' => $channel]))) ?>">
  <div class="grid tf-live-top">
    <div class="card tf-now"><p><span class="tf-pulse"></span> On the site now</p><strong data-l="now">–</strong><small data-l="state" role="status">Loading…</small></div>
    <div class="card">
      <div class="card-head"><div><h3>Pages opened, last 30 minutes</h3><p><b data-l="views">–</b> pages · <b data-l="half">–</b> visits · <b data-l="bags">–</b> added to bag</p></div></div>
      <div class="tf-mins" data-l="bars" role="img" aria-label="Pages opened per minute"></div>
      <div class="tf-mins-axis"><span data-l="from"></span><span>Now</span></div>
    </div>
  </div>
  <div class="grid g2 mt">
    <div class="card"><div class="card-head"><div><h3>Open right now</h3><p>The page each visitor is on</p></div></div><ul class="list tf-list" data-l="pages"></ul></div>
    <div class="card"><div class="card-head"><div><h3>Just happened</h3><p>Newest first</p></div></div><ul class="tf-feed" data-l="feed"></ul></div>
  </div>
  <div class="grid g2 mt">
    <div class="card"><div class="card-head"><h3>They came from</h3></div><ul class="list tf-list" data-l="sources"></ul></div>
    <div class="card"><div class="card-head"><h3>They are using</h3></div><ul class="list tf-list" data-l="devices"></ul></div>
  </div>
</div>
<?php }

/* ================================================================== SOURCES */
if ($tab === 'sources') {
    if (!$none) {
        echo $table('channels', 'No visits match this period and filter.');
        echo $table('sources', 'No visits match this period and filter.');
        echo $table('campaigns', 'No visits came through a tagged link in this period. Make one below and use it in your Instagram bio, WhatsApp messages or ads.');
        echo '<div class="grid g2 mt">' . $table('referrers', 'No other website sent visitors in this period.') . $table('ads', 'Add a “content” tag to your links to compare two posts or ads.') . '</div>';
    }
    $site = rtrim((string) cfg('app.url'), '/');
    $targets = ['/' => 'Home', '/shop' => 'All products', '/shop?new=1' => 'New arrivals', '/shop?sale=1' => 'Sale', '/reels' => 'Reels'];
    foreach (db_all('SELECT name, slug FROM categories WHERE active = 1 ORDER BY sort, name') as $r) {
        $targets['/shop/' . $r['slug']] = 'Category: ' . $r['name'];
    }
    foreach (db_all('SELECT name, slug FROM products WHERE active = 1 ORDER BY name LIMIT 200') as $r) {
        $targets['/product/' . $r['slug']] = 'Product: ' . $r['name'];
    } ?>
<div class="card mt" id="utm">
  <div class="card-head"><div><h3>Campaign link builder</h3><p>Use a tagged link wherever you share the store, and its visits, orders and revenue show up under Campaigns.</p></div></div>
  <div class="tf-presets" role="group" aria-label="Quick choices"><?php foreach (['Instagram bio' => 'instagram|bio', 'Instagram story' => 'instagram|story', 'Instagram ad' => 'instagram|paid_social', 'Facebook post' => 'facebook|social', 'WhatsApp message' => 'whatsapp|message', 'YouTube' => 'youtube|social', 'Google ad' => 'google|cpc', 'Email' => 'newsletter|email', 'Influencer' => 'influencer|social'] as $n => $x): ?><button type="button" class="chip" data-utm-preset="<?= e($x) ?>"><?= e($n) ?></button><?php endforeach; ?></div>
  <div class="form-grid" data-utm="<?= e($site) ?>">
    <label class="field"><span>Page to open</span><select id="utm_page"><?php foreach ($targets as $p => $n): ?><option value="<?= e($p) ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
    <?= field('utm_campaign', 'Campaign name', '', ['placeholder' => 'diwali_sale', 'attrs' => ['maxlength' => 80], 'help' => 'One name for the whole campaign, the same in every link.']) ?>
    <?= field('utm_source', 'Source', 'instagram', ['attrs' => ['maxlength' => 60], 'help' => 'Where the link is placed.']) ?>
    <?= field('utm_medium', 'Medium', 'bio', ['attrs' => ['maxlength' => 60], 'help' => 'The kind of link. Use cpc or paid_social for ads.']) ?>
    <?= field('utm_content', 'Content (optional)', '', ['placeholder' => 'red_set_video', 'attrs' => ['maxlength' => 80], 'help' => 'To tell two posts or ads of one campaign apart.', 'class' => 'span-all']) ?>
  </div>
  <div class="tf-link"><output id="utm_out" for="utm_page f_utm_campaign f_utm_source f_utm_medium f_utm_content"></output><button type="button" class="btn btn-primary" id="utm_copy"><?= icon('copy', 16) ?> Copy link</button></div>
</div>
<?php }

/* ================================================================== PAGES */
if ($tab === 'pages' && !$none) {
    echo $table('pages', 'No pages were opened in this period.', 15);
    echo '<div class="grid g2 mt">' . $table('landing', 'No visits in this period.') . $table('exits', 'No visits in this period.') . '</div>';
    echo '<div class="mt">' . $table('missing', 'Good news: nobody reached a missing page in this period.') . '</div>';
}

/* ================================================================== PRODUCTS */
if ($tab === 'products' && !$none) {
    echo $table('products', 'Nobody opened a product in this period.', 15);
    echo '<p class="tf-note">Each number is a count of visits. “Bought” and revenue come from the orders placed in those visits, so a product can be bought without being viewed in the same visit.</p>';
    echo '<div class="grid g2 mt">' . $table('searches', 'Nobody used the search in this period.') . $table('nothing', 'Every search found something in this period.') . '</div>';
    echo '<div class="mt">' . $table('filters', 'Nobody used the shop filters in this period.') . '</div>';
}

/* ================================================================== AUDIENCE */
if ($tab === 'audience' && !$none) {
    $hasCountry = (bool) $now->by('country', 1);
    echo '<div class="grid g2">' . $table('devices', 'No visits in this period.') . $table('systems', 'No visits in this period.') . '</div>';
    echo '<div class="grid g2 mt">' . $table('browsers', 'No visits in this period.') . $table('screens', 'No visits in this period.') . '</div>';
    echo '<div class="grid g3 mt">' . $table('languages', 'No visits in this period.', 6, ['sessions', 'conversion']) . $table('shown', 'No visits in this period.', 6, ['sessions', 'conversion']) . $table('themes', 'No visits in this period.', 6, ['sessions', 'conversion']) . '</div>';
    echo '<h2 class="tf-h2">Location</h2><div class="note tf-loc">' . ($hasCountry
        ? 'The country comes from your CDN. Cities and states are only known for buyers, from their delivery address: finding the city of every visitor would mean sending their network address to an outside company, and this store does not do that.'
        : 'Cities and states are only known for buyers, from their delivery address. Finding the location of every visitor would mean sending their network address to an outside company, and this store does not do that. If you put the store behind Cloudflare, the visitor’s country appears here by itself.') . '</div>';
    echo '<div class="grid ' . ($hasCountry ? 'g3' : 'g2') . ' mt">' . ($hasCountry ? $table('countries', '', 10, ['sessions', 'conversion']) : '') . $table('states', 'No sales in this period.') . $table('cities', 'No sales in this period.') . '</div>';
}
if ($tab === 'audience') {
    echo '<div class="mt">' . $table('bots', 'No bot has opened the store in this period.') . '</div>';
}

/* ================================================================== BEHAVIOUR */
if ($tab === 'behaviour' && !$none) {
    $c = $now->totals();
    $steps = TrafficReport::funnel($c);
    $base = max(1, $c['sessions']);
    $heat = $now->heat();
    $peak = max(1, max(array_map('max', $heat)));
    $dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $hourName = fn(int $h): string => ($h % 12 ?: 12) . ($h < 12 ? ' am' : ' pm');
    $best = [0, 0, 0];
    foreach ($heat as $d => $row) {
        foreach ($row as $h => $n) {
            if ($n > $best[2]) {
                $best = [$d, $h, $n];
            }
        }
    } ?>
<div class="card">
  <div class="card-head"><div><h3>From visit to order</h3><p>Visits that reached each step or a later one</p></div></div>
  <ol class="tf-funnel">
    <?php foreach ($steps as $i => [$k, $n]): $before = $i ? $steps[$i - 1][1] : $n; ?>
    <li><div class="tf-f-head"><span><?= TrafficReport::STEPS[$k] ?></span><b><?= number_format($n) ?> <small><?= $pct($n / $base * 100) ?></small></b></div>
      <div class="tf-f-bar"><i style="width:<?= max($n ? .5 : 0, round($n / $base * 100, 1)) ?>%"></i></div>
      <?php if ($i): ?><p><?= $before ? ($before - $n ? number_format($before - $n) . ' left before this step (' . $pct(($before - $n) / $before * 100) . ')' : 'Nobody left before this step') : 'Nobody reached the step before' ?></p><?php endif; ?></li>
    <?php endforeach; ?>
  </ol>
</div>
<div class="grid g2 mt">
  <?php foreach ([['device', 'Funnel by device', Traffic::DEVICES], ['channel', 'Funnel by channel', Traffic::CHANNELS]] as [$d, $title, $names]): $rows = $now->by($d, 10); ?>
  <div class="card flush tf-card"><div class="card-head"><div><h3><?= $title ?></h3><p>Share of visits that reached each step</p></div></div>
    <?php if ($rows): ?><div class="table-wrap" tabindex="0" role="region" aria-label="<?= $title ?>"><table class="t tf-t"><thead><tr><th></th><th class="r">Visits</th><th class="r">Product</th><th class="r">Bag</th><th class="r">Checkout</th><th class="r">Order</th></tr></thead><tbody>
      <?php foreach ($rows as $r): $f = TrafficReport::funnel($r); ?><tr><td><?= e($names[$r['label']] ?? $r['label']) ?></td><td class="r"><b><?= number_format($r['sessions']) ?></b></td><?php foreach (array_slice($f, 1) as [, $n]): ?><td class="r"><?= $pct($n / max(1, $r['sessions']) * 100) ?><small><?= number_format($n) ?></small></td><?php endforeach; ?></tr><?php endforeach; ?>
    </tbody></table></div><?php else: ?><p class="tf-empty">No visits in this period.</p><?php endif; ?></div>
  <?php endforeach; ?>
</div>

<div class="card mt">
  <div class="card-head"><div><h3>When people visit</h3><p><?= $best[2] ? 'Busiest: ' . $dayNames[$best[0]] . ' around ' . $hourName($best[1]) . ', ' . $plural($best[2], 'visit') . '. India time.' : 'No visits in this period.' ?></p></div>
    <div class="tf-scale" aria-hidden="true">Fewer <i style="--v:.12"></i><i style="--v:.35"></i><i style="--v:.6"></i><i style="--v:.8"></i><i style="--v:1"></i> More</div></div>
  <div class="tf-heat" role="img" aria-label="Visits by weekday and hour. The numbers are in the table below.">
    <?php foreach ($heat as $d => $row): ?><span><?= $dayNames[$d] ?></span><?php foreach ($row as $h => $n): ?><i<?= $n ? ' style="--v:' . round(.12 + .88 * $n / $peak, 3) . '"' : ' class="zero"' ?> data-tip="<?= $dayNames[$d] . ', ' . $hourName($h) . ' to ' . $hourName(($h + 1) % 24) ?>|<?= $plural($n, 'visit') ?>"></i><?php endforeach; endforeach; ?>
    <span></span><?php for ($h = 0; $h < 24; $h += 3): ?><em><?= ($h % 12 ?: 12) . ($h < 12 ? 'a' : 'p') ?></em><?php endfor; ?>
  </div>
  <details class="tf-data"><summary>Show as a table</summary><div class="table-wrap"><table class="t"><thead><tr><th>Hour</th><?php foreach ($dayNames as $n): ?><th class="r"><?= $n ?></th><?php endforeach; ?></tr></thead><tbody><?php for ($h = 0; $h < 24; $h++): ?><tr><td class="nowrap"><?= $hourName($h) ?></td><?php for ($d = 0; $d < 7; $d++): ?><td class="r"><?= $heat[$d][$h] ?></td><?php endfor; ?></tr><?php endfor; ?></tbody></table></div></details>
</div>

<?php $per = 20; $total = $c['sessions']; $list = $now->journeys($per, (page_num() - 1) * $per);
    $names = TrafficReport::names(array_merge(...array_map(fn($s) => array_column(array_filter($s['steps'], fn($x) => $x['t'] === 'view'), 'path'), $list ?: [['steps' => []]]))); ?>
<div class="card flush mt" id="journeys">
  <div class="card-head"><div><h3>Visitor journeys</h3><p>Single visits, step by step. They are anonymous: there is no name, address or order number here.</p></div></div>
  <div class="tf-journeys">
  <?php foreach ($list as $s): $kinds = array_column($s['steps'], 't'); ?>
    <details><summary>
      <span class="tf-j-when"><?= e(dt($s['started_at'], 'd M, g:i a')) ?></span>
      <span class="tf-j-what"><b><?= e($s['source']) ?></b> · <?= e(Traffic::DEVICES[$s['device']] ?? $s['device']) ?>, <?= e($s['browser']) ?><small>Started on <?= e($names[$s['entry_path']] ?? $s['entry_path']) ?></small></span>
      <span class="tf-j-num"><?= $plural((int) $s['views'], 'page') ?> · <?= $dur((float) $s['engaged']) ?></span>
      <span class="tf-j-tag"><?= in_array('order', $kinds, true) ? badge('Ordered', 'green') : ($s['did_checkout'] ? badge('Checkout', 'amber') : ($s['did_add'] ? badge('Added to bag', 'blue') : '')) ?></span>
    </summary>
    <ul class="timeline">
      <?php foreach ($s['steps'] as $x): ?><li<?= $x['t'] === 'view' ? '' : ' class="done"' ?>><b><?= e(TrafficReport::describe($x['t'], $x['t'] === 'view' ? ($names[$x['path']] ?? $x['path']) : ($x['t'] === 'order' ? (string) $x['total'] : $x['term']), $x['name'] ?? null, !empty($x['missing']))) ?></b>
        <small><?= e(dt($x['at'], 'g:i:s a')) ?><?= $x['t'] === 'view' ? ($x['engaged'] ? ' · ' . $dur((float) $x['engaged']) : '') . ($x['scroll'] ? ' · scrolled ' . (int) $x['scroll'] . '%' : '') : '' ?><?= $x['t'] === 'search' && $x['results'] !== null ? ' · ' . $plural((int) $x['results'], 'product') . ' found' : '' ?><?= $x['t'] === 'order' && !$x['sale'] ? ' · not paid, or cancelled later' : '' ?></small></li><?php endforeach; ?>
    </ul></details>
  <?php endforeach; if (!$list): ?><p class="tf-empty">No visits match this period and filter.</p><?php endif; ?>
  </div>
  <?= $list ? pagination($total, $per) : '' ?>
</div>
<?php }

/* ================================================================== SETTINGS */
if ($tab === 'settings') {
    $mine = isset($_COOKIE[Traffic::OFF_COOKIE]);
    $count = (int) db_val('SELECT COUNT(*) FROM traffic_sessions');
    $mb = (float) db_val("SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) / 1048576 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'traffic\\_%'"); ?>
<div class="grid g-3-2">
  <div class="stack">
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="save">
      <div class="card-head"><div><h3>Counting</h3><p><?= $count ? $plural($count, 'visit') . ' stored since ' . e(dt($since, 'd M Y')) . ', ' . number_format($mb, 1) . ' MB' : 'No visits stored yet' ?></p></div></div>
      <?= toggle_field('traffic_enabled', 'Count visits to the store', Traffic::enabled(), 'When off, nothing new is recorded. What was recorded before stays.') ?>
      <div style="max-width:320px;margin-top:14px"><?= select_field('traffic_retention_days', 'Keep visits for', Traffic::RETENTION, (string) Traffic::retentionDays(), ['help' => 'Older visits are deleted automatically. Choosing a shorter time deletes them right away.']) ?></div>
      <?php if ($canSet): ?><div class="form-actions"><button class="btn btn-primary">Save</button></div><?php else: ?><p class="tf-small">Your role can view these settings but not change them.</p><?php endif; ?>
    </form>
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="device"><input type="hidden" name="exclude" value="<?= $mine ? '0' : '1' ?>">
      <div class="card-head"><div><h3>This browser</h3><p><span class="dot <?= $mine ? 'off' : 'ok' ?>"></span><?= $mine ? 'Not counted, even when you are signed out.' : 'Not counted while you are signed in to the admin. Counted like any visitor when you are signed out.' ?></p></div></div>
      <p class="tf-small" style="margin-top:0">Do this once on every phone and computer your team uses, so your own visits do not raise the numbers. It is remembered in a cookie on this browser.</p>
      <button class="btn" style="margin-top:14px"><?= $mine ? 'Count this browser again' : 'Never count this browser' ?></button>
    </form>
    <?php if ($canDelete): ?>
    <form method="post" class="card" data-confirm="Delete every recorded visit? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="action" value="delete">
      <div class="card-head"><div><h3>Delete all traffic data</h3><p>Removes every visit, page view, search and bot count. Orders, customers and products are not touched. This cannot be undone.</p></div></div>
      <div class="row"><input type="text" name="confirm_word" placeholder="Type DELETE" autocomplete="off" aria-label="Type DELETE to confirm" style="width:160px"><button class="btn btn-danger"<?= $count ? '' : ' disabled' ?>><?= icon('trash', 16) ?> Delete <?= $count ? $plural($count, 'visit') : 'visits' ?></button></div>
    </form>
    <?php endif; ?>
  </div>
  <div class="card tf-privacy">
    <div class="card-head"><h3>Privacy</h3></div>
    <h4>Stored</h4>
    <ul><li>Pages opened, time on them and how far they were scrolled</li><li>The site, app or campaign a visit came from</li><li>Type of device, browser, system, screen size and language</li><li>Products viewed or added, and words typed in the store’s search</li><li>Which visit an order was placed in</li></ul>
    <h4>Never stored</h4>
    <ul><li>Network (IP) addresses and full browser signatures</li><li>Names, emails, phone numbers or PIN codes. If one is typed in the search or sits in a link, it is left out.</li><li>Order numbers and sign-in or reset codes from page addresses</li></ul>
    <h4>Consent</h4>
    <ul><li>“Accept all” in the cookie notice: a random number is kept in that browser, so a later visit counts as returning.</li><li>“Essential only”, or no choice: nothing is kept in the browser for this. The visitor is counted with a code that changes every day and cannot be traced back once the day is over. Their orders are not linked to the visit.</li><li>Do Not Track or Global Privacy Control: the visit is not recorded at all.</li></ul>
    <p class="tf-small">Everything stays in your own database. The supplied <a href="pages.php">privacy policy</a> mentions this; keep that line if you rewrite the policy.</p>
  </div>
</div>
<?php }

echo '<script src="' . $v('traffic.js') . '" defer></script>';
layout_end();
