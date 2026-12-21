<?php
declare(strict_types=1);

/**
 * Numbers for Admin → Website traffic. Needs stats.php (SALE_SQL: what counts as a sale).
 * Every figure belongs to the visits that STARTED in the chosen period, so all tabs agree with each other.
 */
final class TrafficReport
{
    /** What visits can be grouped by. */
    private const DIMS = [
        'channel' => 's.channel', 'source' => 's.source', 'ref_host' => 's.ref_host', 'device' => 's.device', 'browser' => 's.browser', 'os' => 's.os', 'screen' => 's.screen', 'country' => 's.country',
        'lang' => 's.lang', 'site_lang' => 's.site_lang', 'theme' => 's.theme', 'entry_path' => 's.entry_path', 'exit_path' => 's.exit_path', 'utm_content' => 's.utm_content', 'utm_term' => 's.utm_term',
    ];
    /** "This step or a later one", so a shopper who adds to the bag straight from a reel is not lost between two steps. */
    public const STEPS = ['visit' => 'Visited the store', 'product' => 'Looked at a product', 'add' => 'Added to bag', 'checkout' => 'Started checkout', 'order' => 'Placed an order'];

    private string $where;
    private array $args;

    /** $from and $to are "Y-m-d H:i:s"; $to itself is not included. */
    public function __construct(public readonly string $from, public readonly string $to, public readonly string $device = '', public readonly string $channel = '')
    {
        $this->where = 's.started_at >= ? AND s.started_at < ?';
        $this->args = [$from, $to];
        if ($device !== '') {
            $this->where .= ' AND s.device = ?';
            $this->args[] = $device;
        }
        if ($channel !== '') {
            $this->where .= ' AND s.channel = ?';
            $this->args[] = $channel;
        }
    }

    public function filtered(): bool
    {
        return $this->device !== '' || $this->channel !== '';
    }

    /** Sales per visit, read from the orders themselves: an order cancelled later stops counting here as well. */
    private function sales(): array
    {
        return ['LEFT JOIN (SELECT t.session_id, COUNT(*) AS orders, SUM(o.total) AS revenue FROM traffic_orders t JOIN orders o ON o.id = t.order_id WHERE t.at >= ? AND ' . SALE_SQL . ' GROUP BY t.session_id) x ON x.session_id = s.id', [$this->from]];
    }

    private const SUMS = 'COUNT(*) AS sessions, COUNT(DISTINCT s.vkey) AS visitors, COALESCE(SUM(s.views),0) AS views, COALESCE(SUM(s.engaged),0) AS engaged, COALESCE(SUM(s.views <= 1 AND s.actions = 0),0) AS bounces,
        COALESCE(SUM(s.did_product OR s.did_add OR s.did_checkout OR x.orders IS NOT NULL),0) AS f_product, COALESCE(SUM(s.did_add OR s.did_checkout OR x.orders IS NOT NULL),0) AS f_add, COALESCE(SUM(s.did_checkout OR x.orders IS NOT NULL),0) AS f_checkout,
        COALESCE(SUM(x.orders IS NOT NULL),0) AS buyers, COALESCE(SUM(x.orders),0) AS orders, COALESCE(SUM(x.revenue),0) AS revenue';

    /** Add the rates to a row of sums. */
    private static function rates(array $r): array
    {
        foreach ($r as $k => $v) {
            if (!in_array($k, ['label', 'utm_source', 'utm_medium', 'revenue'], true)) {
                $r[$k] = (int) $v;
            }
        }
        $n = max(1, $r['sessions']);
        $r['revenue'] = (float) $r['revenue'];
        return $r + ['per_session' => $r['views'] / $n, 'time' => $r['engaged'] / $n, 'bounce' => $r['bounces'] / $n * 100, 'conversion' => $r['buyers'] / $n * 100, 'rps' => $r['revenue'] / $n];
    }

    public function totals(): array
    {
        [$join, $a] = $this->sales();
        $r = db_row('SELECT ' . self::SUMS . ', COALESCE(SUM(s.is_returning = 1),0) AS back, COALESCE(SUM(s.is_returning = 0),0) AS fresh, COALESCE(SUM(s.is_returning IS NULL),0) AS unknown FROM traffic_sessions s ' . $join . ' WHERE ' . $this->where, [...$a, ...$this->args]);
        return self::rates($r);
    }

    /** Visits grouped by one dimension, biggest first. */
    public function by(string $dim, int $limit = 50): array
    {
        $col = self::DIMS[$dim];
        [$join, $a] = $this->sales();
        return array_map(fn($r) => self::rates($r), db_all("SELECT $col AS label, " . self::SUMS . " FROM traffic_sessions s $join WHERE {$this->where} AND $col IS NOT NULL AND $col <> '' GROUP BY $col ORDER BY sessions DESC, label LIMIT $limit", [...$a, ...$this->args]));
    }

    public function campaigns(int $limit = 50): array
    {
        [$join, $a] = $this->sales();
        return array_map(fn($r) => self::rates($r), db_all("SELECT COALESCE(s.utm_campaign, '(no campaign name)') AS label, COALESCE(s.utm_source, '') AS utm_source, COALESCE(s.utm_medium, '') AS utm_medium, " . self::SUMS
            . " FROM traffic_sessions s $join WHERE {$this->where} AND (s.utm_campaign IS NOT NULL OR s.utm_source IS NOT NULL OR s.utm_medium IS NOT NULL) GROUP BY s.utm_campaign, s.utm_source, s.utm_medium ORDER BY sessions DESC LIMIT $limit", [...$a, ...$this->args]));
    }

    /** Points for the chart: hours for one day, days up to three months, weeks beyond. Keys 0..n-1 count from $from, so two periods line up. */
    public function series(string $unit, int $points): array
    {
        $key = $unit === 'hour' ? 'HOUR(s.started_at)' : 'FLOOR(DATEDIFF(s.started_at, ?) / ' . ($unit === 'week' ? 7 : 1) . ')';
        $rows = db_all("SELECT $key AS k, COUNT(DISTINCT s.vkey) AS visitors, COUNT(*) AS sessions, SUM(s.views) AS views FROM traffic_sessions s WHERE {$this->where} GROUP BY k", [...($unit === 'hour' ? [] : [$this->from]), ...$this->args]);
        $out = ['visitors' => array_fill(0, $points, 0), 'sessions' => array_fill(0, $points, 0), 'views' => array_fill(0, $points, 0)];
        foreach ($rows as $r) {
            foreach (array_keys($out) as $m) {
                if ((int) $r['k'] < $points) {
                    $out[$m][(int) $r['k']] = (int) $r[$m];
                }
            }
        }
        return $out;
    }

    /** Visits started per weekday (0 = Monday) and hour. */
    public function heat(): array
    {
        $g = array_fill(0, 7, array_fill(0, 24, 0));
        foreach (db_all("SELECT WEEKDAY(s.started_at) AS d, HOUR(s.started_at) AS h, COUNT(*) AS n FROM traffic_sessions s WHERE {$this->where} GROUP BY d, h", $this->args) as $r) {
            $g[(int) $r['d']][(int) $r['h']] = (int) $r['n'];
        }
        return $g;
    }

    public function pages(int $limit = 50): array
    {
        $rows = db_all("SELECT v.path AS label, COUNT(*) AS views, COUNT(DISTINCT s.vkey) AS visitors, COUNT(DISTINCT s.id) AS sessions, AVG(v.engaged) AS time, AVG(NULLIF(v.scroll, 0)) AS scroll
            FROM traffic_sessions s JOIN traffic_views v ON v.session_id = s.id WHERE {$this->where} AND v.missing = 0 GROUP BY v.path ORDER BY views DESC, label LIMIT $limit", $this->args);
        $exits = array_column(db_all("SELECT s.exit_path AS p, COUNT(*) AS n FROM traffic_sessions s WHERE {$this->where} GROUP BY s.exit_path", $this->args), 'n', 'p');
        return array_map(fn($r) => ['label' => $r['label'], 'views' => (int) $r['views'], 'visitors' => (int) $r['visitors'], 'time' => (float) $r['time'], 'scroll' => $r['scroll'] === null ? null : (float) $r['scroll'],
            'exits' => (int) ($exits[$r['label']] ?? 0), 'exit_rate' => min(100, (int) ($exits[$r['label']] ?? 0) / max(1, (int) $r['sessions']) * 100)], $rows);
    }

    /** Addresses that do not exist, with the site most of those visits came from. */
    public function missing(int $limit = 50): array
    {
        return array_map(fn($r) => ['label' => $r['label'], 'views' => (int) $r['views'], 'sessions' => (int) $r['sessions'], 'from' => $r['entered'] ? ($r['source'] ?: 'Direct') : 'A link on your own site', 'last' => $r['last']],
            db_all("SELECT v.path AS label, COUNT(*) AS views, COUNT(DISTINCT s.id) AS sessions, MAX(v.at) AS last, MAX(s.entry_path = v.path) AS entered, MAX(IF(s.entry_path = v.path, s.source, NULL)) AS source
                FROM traffic_sessions s JOIN traffic_views v ON v.session_id = s.id WHERE {$this->where} AND v.missing = 1 GROUP BY v.path ORDER BY views DESC, label LIMIT $limit", $this->args));
    }

    /** Products: visits that looked, visits that added, and what was bought in those visits (from the orders). */
    public function products(int $limit = 50): array
    {
        $out = [];
        $blank = ['viewed' => 0, 'added' => 0, 'orders' => 0, 'units' => 0, 'revenue' => 0.0];
        foreach (db_all("SELECT e.product_id AS id, COUNT(DISTINCT IF(e.type = 'view_item', s.id, NULL)) AS viewed, COUNT(DISTINCT IF(e.type = 'add_to_cart', s.id, NULL)) AS added
            FROM traffic_sessions s JOIN traffic_events e ON e.session_id = s.id WHERE {$this->where} AND e.type IN ('view_item','add_to_cart') GROUP BY e.product_id", $this->args) as $r) {
            $out[(int) $r['id']] = ['viewed' => (int) $r['viewed'], 'added' => (int) $r['added']] + $blank;
        }
        foreach (db_all("SELECT i.product_id AS id, COUNT(DISTINCT s.id) AS orders, SUM(i.qty) AS units, SUM(i.total) AS revenue FROM traffic_sessions s JOIN traffic_orders t ON t.session_id = s.id JOIN orders o ON o.id = t.order_id JOIN order_items i ON i.order_id = o.id
            WHERE {$this->where} AND " . SALE_SQL . ' AND i.product_id IS NOT NULL GROUP BY i.product_id', $this->args) as $r) {
            $out[(int) $r['id']] = ['orders' => (int) $r['orders'], 'units' => (int) $r['units'], 'revenue' => (float) $r['revenue']] + ($out[(int) $r['id']] ?? $blank);
        }
        $names = $out ? array_column(db_all('SELECT id, name FROM products WHERE id IN (' . implode(',', array_keys($out)) . ')'), 'name', 'id') : [];
        $rows = [];
        foreach ($out as $id => $r) {
            $base = max(1, $r['viewed']);
            $rows[] = ['id' => $id, 'label' => $names[$id] ?? 'Deleted product #' . $id] + $r + ['add_rate' => $r['viewed'] ? min(100, $r['added'] / $base * 100) : null, 'buy_rate' => $r['viewed'] ? min(100, $r['orders'] / $base * 100) : null];
        }
        usort($rows, fn($a, $b) => [$b['viewed'], $b['added'], $b['orders']] <=> [$a['viewed'], $a['added'], $a['orders']]);
        return array_slice($rows, 0, $limit);
    }

    /** What visitors typed in the store's own search. "Found" is how many products the latest of those searches returned. */
    public function searches(bool $emptyOnly = false, int $limit = 50): array
    {
        $rows = db_all("SELECT e.term AS label, COUNT(*) AS times, COUNT(DISTINCT s.id) AS sessions, MAX(e.at) AS last, SUBSTRING_INDEX(GROUP_CONCAT(e.results ORDER BY e.id DESC), ',', 1) AS found
            FROM traffic_sessions s JOIN traffic_events e ON e.session_id = s.id WHERE {$this->where} AND e.type = 'search' GROUP BY e.term" . ($emptyOnly ? " HAVING found = '0'" : '') . " ORDER BY times DESC, label LIMIT $limit", $this->args);
        return array_map(fn($r) => ['label' => $r['label'], 'times' => (int) $r['times'], 'sessions' => (int) $r['sessions'], 'found' => $r['found'] === null ? null : (int) $r['found'], 'last' => $r['last']], $rows);
    }

    public function filters(int $limit = 50): array
    {
        $names = ['size' => 'Size', 'color' => 'Colour', 'sort' => 'Sorted by', 'min' => 'Lowest price', 'max' => 'Highest price', 'in_stock' => 'Only in stock'];
        $sorts = ['price_asc' => 'price, low to high', 'price_desc' => 'price, high to low', 'new' => 'newest', 'popular' => 'most popular', 'discount' => 'biggest discount'];
        return array_map(function ($r) use ($names, $sorts) {
            [$k, $v] = array_pad(explode(':', $r['term'], 2), 2, '');
            return ['label' => $k === 'in_stock' ? $names[$k] : ($names[$k] ?? $k) . ': ' . ($k === 'sort' ? $sorts[$v] ?? $v : ($k === 'min' || $k === 'max' ? '₹' : '') . $v), 'times' => (int) $r['times'], 'sessions' => (int) $r['sessions']];
        }, db_all("SELECT e.term, COUNT(*) AS times, COUNT(DISTINCT s.id) AS sessions FROM traffic_sessions s JOIN traffic_events e ON e.session_id = s.id WHERE {$this->where} AND e.type = 'filter' GROUP BY e.term ORDER BY times DESC, e.term LIMIT $limit", $this->args));
    }

    /** Visits in which something happened: [type => visits]. */
    public function actions(): array
    {
        return array_map('intval', array_column(db_all("SELECT e.type, COUNT(DISTINCT s.id) AS n FROM traffic_sessions s JOIN traffic_events e ON e.session_id = s.id WHERE {$this->where} GROUP BY e.type", $this->args), 'n', 'type'));
    }

    /** Funnel steps of one row of sums: [[name, visits], ...]. */
    public static function funnel(array $r): array
    {
        return [['visit', $r['sessions']], ['product', $r['f_product']], ['add', $r['f_add']], ['checkout', $r['f_checkout']], ['order', $r['buyers']]];
    }

    public function count(): int
    {
        return (int) db_val("SELECT COUNT(*) FROM traffic_sessions s WHERE {$this->where}", $this->args);
    }

    /** Recent visits with everything they did, newest first. Nothing here says who the person is. */
    public function journeys(int $limit, int $offset = 0): array
    {
        $rows = array_column(db_all("SELECT s.* FROM traffic_sessions s WHERE {$this->where} ORDER BY s.started_at DESC, s.id DESC LIMIT $limit OFFSET $offset", $this->args), null, 'id');
        if (!$rows) {
            return [];
        }
        $in = implode(',', array_map('intval', array_keys($rows)));
        foreach ($rows as &$r) {
            $r['steps'] = [];
        }
        unset($r);
        foreach (db_all("SELECT session_id, at, path, missing, engaged, scroll FROM traffic_views WHERE session_id IN ($in) ORDER BY id") as $v) {
            $rows[$v['session_id']]['steps'][] = ['t' => 'view', 'o' => 0] + $v;
        }
        foreach (db_all("SELECT e.session_id, e.at, e.type AS t, e.term, e.results, e.qty, e.value, p.name FROM traffic_events e LEFT JOIN products p ON p.id = e.product_id WHERE e.session_id IN ($in) AND e.type <> 'view_item' ORDER BY e.id") as $v) {
            $rows[$v['session_id']]['steps'][] = ['o' => 1] + $v;
        }
        foreach (db_all("SELECT t.session_id, t.at, o.total, (" . SALE_SQL . ") AS sale FROM traffic_orders t JOIN orders o ON o.id = t.order_id WHERE t.session_id IN ($in)") as $v) {
            $rows[$v['session_id']]['steps'][] = ['t' => 'order', 'o' => 2] + $v;
        }
        foreach ($rows as &$r) {
            usort($r['steps'], fn($a, $b) => [$a['at'], $a['o']] <=> [$b['at'], $b['o']]);
        }
        unset($r);
        return array_values($rows);
    }

    /** Where buyers are, from delivery addresses: all sales of the period, or only those of the filtered visits. */
    public function places(string $col, int $limit = 50): array
    {
        $col = $col === 'city' ? "CONCAT(o.city, ', ', o.state)" : 'o.state';
        [$join, $where, $args] = $this->filtered()
            ? ['JOIN traffic_orders t ON t.order_id = o.id JOIN traffic_sessions s ON s.id = t.session_id', $this->where, $this->args]
            : ['', 'o.created_at >= ? AND o.created_at < ?', [$this->from, $this->to]];
        return array_map(fn($r) => ['label' => $r['label'], 'orders' => (int) $r['orders'], 'revenue' => (float) $r['revenue']],
            db_all("SELECT $col AS label, COUNT(*) AS orders, SUM(o.total) AS revenue FROM orders o $join WHERE $where AND " . SALE_SQL . " GROUP BY label ORDER BY orders DESC, revenue DESC LIMIT $limit", $args));
    }

    /** Sales in the period according to the orders table, and how many of them are linked to a visit. */
    public function reconcile(): array
    {
        $r = db_row('SELECT COUNT(*) AS total, COUNT(t.order_id) AS linked FROM orders o LEFT JOIN traffic_orders t ON t.order_id = o.id WHERE o.created_at >= ? AND o.created_at < ? AND ' . SALE_SQL, [$this->from, $this->to]);
        return [(int) $r['total'], (int) $r['linked']];
    }

    public function bots(int $limit = 50): array
    {
        return array_map(fn($r) => ['label' => $r['name'], 'hits' => (int) $r['hits']], db_all("SELECT name, SUM(hits) AS hits FROM traffic_bots WHERE day >= ? AND day <= ? GROUP BY name ORDER BY hits DESC LIMIT $limit", [substr($this->from, 0, 10), date('Y-m-d', strtotime($this->to) - 1)]));
    }

    /* ------------------------------------------------------------------ right now */

    /** A visit is "on the site now" when the open page reported in during the last three minutes and was not closed. */
    private const NOW_SQL = 's.last_at >= ? AND s.left_at IS NULL';

    private static function nowArg(): string
    {
        return date('Y-m-d H:i:s', time() - 180);
    }

    /** [visitors on the site now, visitors today] for the dashboard, or null when tracking is off or has no table yet. */
    public static function brief(): ?array
    {
        if (!Traffic::enabled() || !Traffic::ready()) {
            return null;
        }
        return [(int) db_val('SELECT COUNT(*) FROM traffic_sessions s WHERE ' . self::NOW_SQL, [self::nowArg()]),
            (int) db_val('SELECT COUNT(DISTINCT vkey) FROM traffic_sessions WHERE started_at >= ?', [date('Y-m-d 00:00:00')])];
    }

    /** Everything on the Live tab. */
    public static function live(string $device = '', string $channel = ''): array
    {
        $f = '';
        $a = [];
        foreach (['device' => $device, 'channel' => $channel] as $k => $v) {
            if ($v !== '') {
                $f .= " AND s.$k = ?";
                $a[] = $v;
            }
        }
        $now = db_all('SELECT s.vkey, s.exit_path, s.source, s.device FROM traffic_sessions s WHERE ' . self::NOW_SQL . $f . ' ORDER BY s.last_at DESC LIMIT 2000', [self::nowArg(), ...$a]);
        $group = function (string $k) use ($now): array {
            $n = array_count_values(array_column($now, $k));
            arsort($n);
            return array_slice($n, 0, 10, true);
        };
        $pages = $group('exit_path');
        $start = strtotime(date('Y-m-d H:i:00')) - 29 * 60;
        $since = date('Y-m-d H:i:s', $start);
        $bars = array_fill(0, 30, 0);
        foreach (db_all("SELECT FLOOR(TIMESTAMPDIFF(SECOND, ?, v.at) / 60) AS m, COUNT(*) AS n FROM traffic_views v JOIN traffic_sessions s ON s.id = v.session_id WHERE v.at >= ?$f GROUP BY m", [$since, $since, ...$a]) as $r) {
            if ((int) $r['m'] >= 0 && (int) $r['m'] < 30) {
                $bars[(int) $r['m']] = (int) $r['n'];
            }
        }
        $half = (int) db_val("SELECT COUNT(*) FROM traffic_sessions s WHERE s.last_at >= ?$f", [$since, ...$a]);
        $bags = (int) db_val("SELECT COUNT(*) FROM traffic_events e JOIN traffic_sessions s ON s.id = e.session_id WHERE e.at >= ? AND e.type = 'add_to_cart'$f", [$since, ...$a]);
        $feed = db_all("(SELECT v.at, 'view' AS t, v.path AS x, NULL AS n, s.device, s.source, v.missing AS m, v.id AS i FROM traffic_views v JOIN traffic_sessions s ON s.id = v.session_id WHERE v.at >= ?$f ORDER BY v.at DESC, v.id DESC LIMIT 25)
            UNION ALL (SELECT e.at, e.type, e.term, p.name, s.device, s.source, 0, e.id FROM traffic_events e JOIN traffic_sessions s ON s.id = e.session_id LEFT JOIN products p ON p.id = e.product_id WHERE e.at >= ? AND e.type <> 'view_item'$f ORDER BY e.at DESC, e.id DESC LIMIT 25)
            UNION ALL (SELECT t.at, 'order', CAST(o.total AS CHAR), NULL, s.device, s.source, 0, t.order_id FROM traffic_orders t JOIN traffic_sessions s ON s.id = t.session_id JOIN orders o ON o.id = t.order_id WHERE t.at >= ?$f ORDER BY t.at DESC LIMIT 25)
            ORDER BY at DESC, i DESC LIMIT 25", [$since, ...$a, $since, ...$a, $since, ...$a]);
        $names = self::names([...array_keys($pages), ...array_map(fn($r) => (string) $r['x'], array_filter($feed, fn($r) => $r['t'] === 'view'))]);
        $list = fn(array $n, array $label = []): array => array_map(fn($k, $v) => [$label[$k] ?? (string) $k, $v], array_keys($n), $n);
        return [
            'now' => count($now), 'half' => $half, 'bags' => $bags, 'views' => array_sum($bars), 'bars' => $bars,
            'mins' => array_map(fn($i) => date('g:i a', $start + $i * 60), range(0, 29)), 'at' => date('g:i:s a'),
            'pages' => array_map(fn($k, $v) => [$names[$k] ?? (string) $k, (string) $k, $v], array_keys($pages), $pages),
            'sources' => $list($group('source')), 'devices' => $list($group('device'), Traffic::DEVICES),
            'feed' => array_map(fn($r) => ['at' => date('g:i a', strtotime($r['at'])), 'what' => self::describe($r['t'], $r['t'] === 'view' ? ($names[$r['x']] ?? (string) $r['x']) : $r['x'], $r['n'], (bool) $r['m']), 'who' => (Traffic::DEVICES[$r['device']] ?? $r['device']) . ' · ' . $r['source'], 'kind' => $r['t']], $feed),
        ];
    }

    /** One step in words. Plain text: escape it before printing. */
    public static function describe(string $type, ?string $x = null, ?string $product = null, bool $missing = false): string
    {
        return match ($type) {
            'view' => ($missing ? 'Reached a missing page: ' : 'Opened ') . $x,
            'add_to_cart' => 'Added to bag: ' . ($product ?? 'a product'),
            'begin_checkout' => 'Started checkout',
            'search' => 'Searched for “' . $x . '”',
            'filter' => 'Filtered the shop by ' . str_replace([':', '_'], [': ', ' '], (string) $x),
            'sign_up' => 'Created an account',
            'newsletter' => 'Joined the newsletter',
            'order' => 'Placed an order of ' . money((float) $x),
            default => ucfirst(str_replace('_', ' ', $type)),
        };
    }

    /* ------------------------------------------------------------------ page names */

    /** Readable names for page addresses: [address => name]. Looks products, categories, articles and policies up in one go each. */
    public static function names(array $paths): array
    {
        $fixed = ['/' => 'Home', '/shop' => 'All products', '/cart' => 'Bag', '/checkout' => 'Checkout', '/account' => 'Account and sign-in', '/wishlist' => 'Wishlist', '/track' => 'Track order', '/about' => 'Our story', '/contact' => 'Contact', '/blog' => 'Blog',
            '/faqs' => 'FAQs', '/size-guide' => 'Size guide', '/reels' => 'Reels', '/sitemap' => 'Sitemap', '/order/:number' => 'An order page', '/shop?new=1' => 'New arrivals', '/shop?best=1' => 'Best sellers', '/shop?sale=1' => 'Sale'];
        $want = $out = [];
        foreach (array_unique($paths) as $p) {
            $p = (string) $p;
            if (isset($fixed[$p])) {
                $out[$p] = $fixed[$p];
            } elseif (preg_match('#^/(product|shop|blog|pages)/([a-z0-9-]+)(\?.*)?$#D', $p, $m)) {
                $want[$m[1]][$m[2]][] = $p;
            } elseif (preg_match('#^/shop\?(?:.*&)?series=([^&]+)#', $p, $m)) {
                $out[$p] = $m[1] . ' series';
            } elseif (preg_match('#^/account/([a-z-]+)$#D', $p, $m)) {
                $out[$p] = 'Account: ' . str_replace('-', ' ', $m[1]);
            }
        }
        $tables = ['product' => 'SELECT slug, name AS n FROM products', 'shop' => 'SELECT slug, name AS n FROM categories', 'blog' => 'SELECT slug, title AS n FROM blog_posts', 'pages' => 'SELECT slug, title AS n FROM pages'];
        foreach ($want as $kind => $slugs) {
            $keys = array_map('strval', array_keys($slugs));
            foreach (db_all($tables[$kind] . ' WHERE slug IN (' . implode(',', array_fill(0, count($keys), '?')) . ')', $keys) as $r) {
                foreach ($slugs[$r['slug']] ?? [] as $p) {
                    $out[$p] = $r['n'];
                }
            }
        }
        return $out;
    }
}
