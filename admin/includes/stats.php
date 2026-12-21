<?php
declare(strict_types=1);

/** Shared sales queries for the dashboard, analytics and reports. */

/** A "sale" is an order that is paid or COD and not cancelled/returned. */
const SALE_SQL = "o.payment_status IN ('paid','cod') AND o.status NOT IN ('cancelled','returned')";

function sales_totals(string $from, string $to): array
{
    $r = db_row('SELECT COUNT(*) AS orders, COALESCE(SUM(o.total),0) AS revenue, COALESCE(SUM(o.discount),0) AS discount, COALESCE(SUM(o.tax),0) AS tax, COALESCE(SUM(' . Upgrade::feesSql() . '),0) AS shipping, COUNT(DISTINCT o.email) AS buyers FROM orders o WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ?', [$from, $to]);
    $units = (int) db_val('SELECT COALESCE(SUM(i.qty),0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ?', [$from, $to]);
    return [
        'orders' => (int) $r['orders'], 'revenue' => (float) $r['revenue'], 'discount' => (float) $r['discount'], 'tax' => (float) $r['tax'],
        'shipping' => (float) $r['shipping'], 'buyers' => (int) $r['buyers'], 'units' => $units,
        'aov' => (int) $r['orders'] > 0 ? (float) $r['revenue'] / (int) $r['orders'] : 0.0,
    ];
}

/** Revenue and orders per day (or per month when the range is long). Returns [labels, revenue[], orders[]]. */
function sales_series(string $from, string $to): array
{
    $days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    $monthly = $days > 120;
    $fmt = $monthly ? '%Y-%m' : '%Y-%m-%d';
    $rows = db_all("SELECT DATE_FORMAT(o.created_at, '$fmt') AS k, SUM(o.total) AS revenue, COUNT(*) AS orders FROM orders o WHERE " . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY k', [$from, $to]);
    $map = [];
    foreach ($rows as $r) {
        $map[$r['k']] = $r;
    }
    $labels = $rev = $ord = [];
    if ($monthly) {
        for ($t = strtotime(date('Y-m-01', strtotime($from))); $t <= strtotime($to); $t = strtotime('+1 month', $t)) {
            $k = date('Y-m', $t);
            $labels[] = date('M y', $t);
            $rev[] = round((float) ($map[$k]['revenue'] ?? 0), 2);
            $ord[] = (int) ($map[$k]['orders'] ?? 0);
        }
    } else {
        for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
            $k = date('Y-m-d', $t);
            $labels[] = date('d M', $t);
            $rev[] = round((float) ($map[$k]['revenue'] ?? 0), 2);
            $ord[] = (int) ($map[$k]['orders'] ?? 0);
        }
    }
    return [$labels, $rev, $ord];
}

function top_products(string $from, string $to, int $limit = 8): array
{
    return db_all('SELECT i.product_id, i.name, SUM(i.qty) AS units, SUM(i.total) AS revenue, (SELECT path FROM product_images WHERE product_id = i.product_id ORDER BY sort, id LIMIT 1) AS image FROM order_items i JOIN orders o ON o.id = i.order_id WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY i.product_id, i.name ORDER BY revenue DESC LIMIT ' . $limit, [$from, $to]);
}

function stars(float|int|null $rating): string
{
    $r = (int) round((float) $rating);
    return '<span class="stars">' . str_repeat('★', $r) . '<i>' . str_repeat('★', max(0, 5 - $r)) . '</i></span>';
}
