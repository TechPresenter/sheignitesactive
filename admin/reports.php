<?php
declare(strict_types=1);
require __DIR__ . '/includes/init.php';
require __DIR__ . '/includes/stats.php';
$me = require_admin('analytics');

[$from, $to, $days] = date_range(30);
$R = [$from, $to];
$tab = get('tab', 'sales');
$tabsList = ['sales' => 'Sales', 'products' => 'Products', 'categories' => 'Categories', 'tax' => 'GST / tax', 'payments' => 'Payments', 'customers' => 'Customers', 'coupons' => 'Coupons', 'shipping' => 'Shipping'];
if (!isset($tabsList[$tab])) {
    $tab = 'sales';
}
$export = get('export') === 'csv';
$storeState = (string) Settings::get('store_state', 'Delhi');
// Taxable value of a line after the order-level discount is spread across items
$TAXABLE = '(i.total * (o.subtotal - o.discount) / NULLIF(o.subtotal, 0) - i.tax)';
$FEES = Upgrade::feesSql();
// GST views: a refunded invoice stays in, because its credit note (listed separately) is what reduces the tax
$INVOICED = '((' . SALE_SQL . ')' . (Upgrade::ready() ? " OR EXISTS (SELECT 1 FROM credit_notes cn WHERE cn.order_id = o.id)" : '') . ')';

$head = [];
$rows = [];
$totals = null;
$note = '';

switch ($tab) {
    case 'sales':
        $head = ['Date', 'Orders', 'Units', 'Gross sales', 'Discounts', 'Shipping & COD fees', 'GST included', 'Net revenue', 'Avg order'];
        $data = db_all('SELECT DATE(o.created_at) AS d, COUNT(*) AS orders, (SELECT COALESCE(SUM(i.qty),0) FROM order_items i JOIN orders x ON x.id = i.order_id WHERE DATE(x.created_at) = DATE(o.created_at) AND x.payment_status IN ("paid","cod") AND x.status NOT IN ("cancelled","returned")) AS units,
            SUM(o.subtotal) AS gross, SUM(o.discount) AS discount, SUM(' . $FEES . ') AS shipping, SUM(o.tax) AS tax, SUM(o.total) AS total FROM orders o WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY d ORDER BY d DESC', $R);
        $t = ['orders' => 0, 'units' => 0, 'gross' => 0, 'discount' => 0, 'shipping' => 0, 'tax' => 0, 'total' => 0];
        foreach ($data as $r) {
            $rows[] = [dt($r['d'], 'd M Y'), (int) $r['orders'], (int) $r['units'], (float) $r['gross'], (float) $r['discount'], (float) $r['shipping'], (float) $r['tax'], (float) $r['total'], (int) $r['orders'] ? (float) $r['total'] / (int) $r['orders'] : 0];
            foreach ($t as $k => $_) {
                $t[$k] += (float) $r[$k];
            }
        }
        $totals = ['Total', (int) $t['orders'], (int) $t['units'], $t['gross'], $t['discount'], $t['shipping'], $t['tax'], $t['total'], $t['orders'] ? $t['total'] / $t['orders'] : 0];
        $moneyCols = [3, 4, 5, 6, 7, 8];
        break;

    case 'products':
        $head = ['Product', 'SKU', 'Size', 'Colour', 'Units sold', 'Revenue', 'GST included', 'Current stock'];
        $data = db_all('SELECT i.name, i.sku, i.size, i.color, SUM(i.qty) AS units, SUM(i.total) AS revenue, SUM(i.tax) AS tax, (SELECT stock FROM product_variants WHERE id = i.variant_id) AS stock FROM order_items i JOIN orders o ON o.id = i.order_id WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY i.product_id, i.variant_id, i.name, i.sku, i.size, i.color ORDER BY revenue DESC', $R);
        $t = [0, 0, 0];
        foreach ($data as $r) {
            $rows[] = [$r['name'], $r['sku'], $r['size'], $r['color'], (int) $r['units'], (float) $r['revenue'], (float) $r['tax'], $r['stock'] !== null ? (int) $r['stock'] : ''];
            $t[0] += (int) $r['units'];
            $t[1] += (float) $r['revenue'];
            $t[2] += (float) $r['tax'];
        }
        $totals = ['Total', '', '', '', $t[0], $t[1], $t[2], ''];
        $moneyCols = [5, 6];
        break;

    case 'categories':
        $head = ['Category', 'Orders', 'Units sold', 'Revenue', 'Share of sales'];
        $data = db_all('SELECT c.name, COUNT(DISTINCT o.id) AS orders, SUM(i.qty) AS units, SUM(i.total) AS revenue FROM order_items i JOIN orders o ON o.id = i.order_id JOIN products p ON p.id = i.product_id JOIN categories c ON c.id = p.category_id WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY c.id, c.name ORDER BY revenue DESC', $R);
        $sum = array_sum(array_map(fn($r) => (float) $r['revenue'], $data));
        foreach ($data as $r) {
            $rows[] = [$r['name'], (int) $r['orders'], (int) $r['units'], (float) $r['revenue'], ($sum > 0 ? round((float) $r['revenue'] / $sum * 100, 1) : 0) . '%'];
        }
        $totals = ['Total', '', array_sum(array_column($rows, 2)), $sum, '100%'];
        $moneyCols = [3];
        break;

    case 'tax':
        $view = get('view', 'rate');
        if ($view === 'register') {
            $head = ['Invoice no', 'Invoice date', 'Order', 'Customer', 'Place of supply', 'Supply type', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Shipping & fees', 'Invoice total'];
            $data = db_all("SELECT o.invoice_no, COALESCE(o.paid_at, o.created_at) AS d, o.order_no, o.name, o.state, o.total, ($FEES) AS ship, (SELECT COALESCE(SUM(i.tax),0) FROM order_items i WHERE i.order_id = o.id) AS tax, (o.subtotal - o.discount) AS goods FROM orders o WHERE " . $INVOICED . ' AND o.invoice_no IS NOT NULL AND DATE(o.created_at) BETWEEN ? AND ? ORDER BY o.invoice_no', $R);
            foreach ($data as $r) {
                $inter = strcasecmp(trim((string) $r['state']), $storeState) !== 0;
                $tax = (float) $r['tax'];
                $rows[] = [$r['invoice_no'], dt($r['d'], 'd M Y'), $r['order_no'], $r['name'], $r['state'], $inter ? 'Inter-state' : 'Intra-state', (float) $r['goods'] - $tax, $inter ? 0 : $tax / 2, $inter ? 0 : $tax / 2, $inter ? $tax : 0, (float) $r['ship'], (float) $r['total']];
            }
            $moneyCols = [6, 7, 8, 9, 10, 11];
        } elseif ($view === 'credit') {
            $head = ['Credit note', 'Date', 'Against invoice', 'Invoice date', 'Order', 'Customer', 'Place of supply', 'Supply type', 'Reason', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Charges', 'Total credited'];
            foreach (Upgrade::ready() ? db_all('SELECT * FROM credit_notes WHERE DATE(created_at) BETWEEN ? AND ? ORDER BY id', $R) : [] as $r) {
                $rows[] = [$r['note_no'], dt($r['created_at'], 'd M Y'), $r['invoice_no'], dt($r['invoice_date'], 'd M Y'), $r['order_no'], $r['customer'], $r['place_of_supply'], (int) $r['inter_state'] ? 'Inter-state' : 'Intra-state', (string) $r['reason'],
                    (float) $r['taxable'], (float) $r['cgst'], (float) $r['sgst'], (float) $r['igst'], (float) $r['charges'], (float) $r['total']];
            }
            $moneyCols = [9, 10, 11, 12, 13, 14];
        } elseif ($view === 'hsn') {
            $head = ['HSN', 'GST rate', 'Units', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total tax'];
            $data = db_all("SELECT COALESCE(i.hsn, '—') AS hsn, i.gst_rate, SUM(i.qty) AS units, SUM($TAXABLE) AS taxable,
                SUM(CASE WHEN o.state = ? THEN i.tax ELSE 0 END) AS intra, SUM(CASE WHEN o.state <> ? THEN i.tax ELSE 0 END) AS inter FROM order_items i JOIN orders o ON o.id = i.order_id WHERE " . $INVOICED . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY hsn, i.gst_rate ORDER BY hsn, i.gst_rate', [$storeState, $storeState, $from, $to]);
            foreach ($data as $r) {
                $rows[] = [$r['hsn'], (float) $r['gst_rate'] . '%', (int) $r['units'], (float) $r['taxable'], (float) $r['intra'] / 2, (float) $r['intra'] / 2, (float) $r['inter'], (float) $r['intra'] + (float) $r['inter']];
            }
            $moneyCols = [3, 4, 5, 6, 7];
        } elseif ($view === 'state') {
            $head = ['State (place of supply)', 'Supply type', 'Orders', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total tax'];
            $data = db_all("SELECT o.state, COUNT(DISTINCT o.id) AS orders, SUM($TAXABLE) AS taxable, SUM(i.tax) AS tax FROM order_items i JOIN orders o ON o.id = i.order_id WHERE " . $INVOICED . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.state ORDER BY taxable DESC', $R);
            foreach ($data as $r) {
                $inter = strcasecmp(trim((string) $r['state']), $storeState) !== 0;
                $tax = (float) $r['tax'];
                $rows[] = [$r['state'], $inter ? 'Inter-state' : 'Intra-state', (int) $r['orders'], (float) $r['taxable'], $inter ? 0 : $tax / 2, $inter ? 0 : $tax / 2, $inter ? $tax : 0, $tax];
            }
            $moneyCols = [3, 4, 5, 6, 7];
        } else {
            $view = 'rate';
            $head = ['GST rate', 'Units', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total tax', 'Gross (incl. GST)'];
            $data = db_all("SELECT i.gst_rate, SUM(i.qty) AS units, SUM($TAXABLE) AS taxable, SUM(CASE WHEN o.state = ? THEN i.tax ELSE 0 END) AS intra, SUM(CASE WHEN o.state <> ? THEN i.tax ELSE 0 END) AS inter FROM order_items i JOIN orders o ON o.id = i.order_id WHERE " . $INVOICED . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY i.gst_rate ORDER BY i.gst_rate', [$storeState, $storeState, $from, $to]);
            foreach ($data as $r) {
                $tax = (float) $r['intra'] + (float) $r['inter'];
                $rows[] = [(float) $r['gst_rate'] . '%', (int) $r['units'], (float) $r['taxable'], (float) $r['intra'] / 2, (float) $r['intra'] / 2, (float) $r['inter'], $tax, (float) $r['taxable'] + $tax];
            }
            $moneyCols = [2, 3, 4, 5, 6, 7];
        }
        if ($rows && $view !== 'register') {
            $totals = ['Total'];
            for ($c = 1; $c < count($head); $c++) {
                $totals[] = in_array($c, $moneyCols, true) || in_array($head[$c], ['Units', 'Orders'], true) ? array_sum(array_map(fn($r) => is_numeric($r[$c]) ? (float) $r[$c] : 0, $rows)) : '';
            }
        }
        $note = 'Prices are GST-inclusive. Supplies delivered within ' . e($storeState) . ' carry CGST + SGST; all other states carry IGST. GSTIN ' . e((string) Settings::get('gstin', '')) . '. Shipping and COD fees are listed separately in the invoice register — confirm their tax treatment, the GSTIN, HSN codes and rates with your accountant before filing. These figures are before credit notes: subtract the Credit notes view, which is dated by the day each note was issued.';
        break;

    case 'payments':
        $head = ['Date', 'Order', 'Customer', 'Method', 'Gateway', 'Payment reference', 'Status', 'Amount', 'Refunded'];
        $data = db_all("SELECT o.created_at, o.order_no, o.name, o.payment_method, o.payment_gateway, o.gateway_payment_id, o.payment_status, o.total, o.refund_amount FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.payment_status IN ('paid','cod','refunded') ORDER BY o.id DESC", $R);
        foreach ($data as $r) {
            $rows[] = [dt($r['created_at'], 'd M Y'), $r['order_no'], $r['name'], $r['payment_method'] === 'cod' ? 'COD' : 'Prepaid', ucfirst((string) $r['payment_gateway']), (string) $r['gateway_payment_id'], ucfirst($r['payment_status']), (float) $r['total'], (float) $r['refund_amount']];
        }
        $totals = ['Total', '', '', '', '', '', '', array_sum(array_column($rows, 7)), array_sum(array_column($rows, 8))];
        $moneyCols = [7, 8];
        $note = 'Use this list to reconcile against Cashfree / Razorpay settlement reports and courier COD remittances.';
        break;

    case 'customers':
        $head = ['Customer', 'Email', 'Phone', 'City', 'Orders', 'Revenue', 'Avg order', 'First order', 'Last order'];
        $data = db_all('SELECT MAX(o.name) AS name, o.email, MAX(o.phone) AS phone, MAX(o.city) AS city, COUNT(*) AS orders, SUM(o.total) AS revenue, MIN(o.created_at) AS first_o, MAX(o.created_at) AS last_o FROM orders o WHERE ' . SALE_SQL . ' AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.email ORDER BY revenue DESC LIMIT 500', $R);
        foreach ($data as $r) {
            $rows[] = [$r['name'], $r['email'], $r['phone'], $r['city'], (int) $r['orders'], (float) $r['revenue'], (float) $r['revenue'] / max(1, (int) $r['orders']), dt($r['first_o'], 'd M Y'), dt($r['last_o'], 'd M Y')];
        }
        $moneyCols = [5, 6];
        break;

    case 'coupons':
        $head = ['Coupon', 'Orders', 'Discount given', 'Revenue from these orders', 'Avg order', 'Discount as % of revenue'];
        $data = db_all('SELECT o.coupon_code, COUNT(*) AS orders, SUM(o.discount) AS discount, SUM(o.total) AS revenue FROM orders o WHERE ' . SALE_SQL . ' AND o.coupon_code IS NOT NULL AND DATE(o.created_at) BETWEEN ? AND ? GROUP BY o.coupon_code ORDER BY revenue DESC', $R);
        foreach ($data as $r) {
            $rows[] = [$r['coupon_code'], (int) $r['orders'], (float) $r['discount'], (float) $r['revenue'], (float) $r['revenue'] / max(1, (int) $r['orders']), ((float) $r['revenue'] > 0 ? round((float) $r['discount'] / (float) $r['revenue'] * 100, 1) : 0) . '%'];
        }
        $moneyCols = [2, 3, 4];
        break;

    case 'shipping':
        $head = ['Order', 'Placed', 'Destination', 'PIN', 'Courier', 'AWB', 'Status', 'Shipped', 'Delivered', 'Days to deliver', 'Shipping charged'];
        $data = db_all("SELECT o.order_no, o.created_at, o.city, o.state, o.pincode, o.courier, o.tracking_no, o.status, o.shipped_at, o.delivered_at, ($FEES) AS fee FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ? AND o.status IN ('packed','shipped','delivered','returned') ORDER BY o.id DESC", $R);
        foreach ($data as $r) {
            $daysToDeliver = $r['delivered_at'] && $r['shipped_at'] ? round((strtotime($r['delivered_at']) - strtotime($r['shipped_at'])) / 86400, 1) : '';
            $rows[] = [$r['order_no'], dt($r['created_at'], 'd M Y'), $r['city'] . ', ' . $r['state'], $r['pincode'], (string) $r['courier'], (string) $r['tracking_no'], ucfirst($r['status']), $r['shipped_at'] ? dt($r['shipped_at'], 'd M Y') : '', $r['delivered_at'] ? dt($r['delivered_at'], 'd M Y') : '', $daysToDeliver, (float) $r['fee']];
        }
        $moneyCols = [10];
        break;
}

if ($export) {
    $out = array_map(fn($r) => array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $r), $rows);
    if ($totals) {
        $out[] = array_map(fn($v) => is_float($v) ? round($v, 2) : $v, $totals);
    }
    csv_export('report-' . $tab . (isset($view) ? '-' . $view : '') . '-' . $from . '-to-' . $to, $head, $out);
}

$cell = function (mixed $v, int $i) use ($moneyCols): string {
    if (in_array($i, $moneyCols, true) && is_numeric($v)) {
        return '<td class="r nowrap">' . money((float) $v) . '</td>';
    }
    return '<td' . (is_int($v) ? ' class="c"' : '') . '>' . e((string) $v) . '</td>';
};

layout_start('Reports', 'reports.php', [
    'subtitle' => $tabsList[$tab] . ' report · ' . dt($from, 'd M Y') . ' to ' . dt($to, 'd M Y') . ' · ' . count($rows) . ' row' . (count($rows) === 1 ? '' : 's'),
    'actions' => '<a class="btn" href="' . e(url_with(['export' => 'csv'])) . '">' . icon('download', 16) . ' Download CSV</a><button class="btn" onclick="window.print()">' . icon('print', 16) . ' Print</button>',
]);
echo tabs($tabsList, $tab);
?>
<div class="split mb no-print" style="flex-wrap:wrap"><?= range_picker($from, $to) ?>
  <?php if ($tab === 'tax'): ?>
    <div class="row">
      <?php foreach (['rate' => 'By GST rate', 'hsn' => 'HSN summary', 'state' => 'By state', 'register' => 'Invoice register', 'credit' => 'Credit notes'] as $k => $label): ?>
        <a class="chip<?= $view === $k ? ' on' : '' ?>" href="<?= e(url_with(['view' => $k])) ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php if ($note): ?><div class="note mb"><?= $note ?></div><?php endif; ?>
<div class="card flush">
  <div class="table-wrap"><table class="t">
    <thead><tr><?php foreach ($head as $i => $h): ?><th class="<?= in_array($i, $moneyCols, true) ? 'r' : '' ?>"><?= e($h) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?><tr><?php foreach ($r as $i => $v) { echo $cell($v, $i); } ?></tr><?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="<?= count($head) ?>" class="c muted" style="padding:48px">No data for this period. Try a wider date range.</td></tr><?php endif; ?>
    <?php if ($rows && $totals): ?><tr style="font-weight:700;background:#fbf8f5"><?php foreach ($totals as $i => $v) { echo $cell($v, $i); } ?></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php layout_end();
