<?php
declare(strict_types=1);

require_once __DIR__ . "/Pdf.php";

/** GST tax invoice: one set of figures (data), a web page (render) and a PDF file (pdf). */
final class Invoice
{
    private const RED = [202, 35, 41];
    private const INK = [31, 27, 28];
    private const SOFT = [92, 86, 88];
    private const MUTED = [138, 131, 133];
    private const LINE = [232, 226, 216];
    private const CREAM = [253, 249, 240];
    private const ZEBRA = [251, 248, 243];

    /**
     * Everything the invoice shows, worked out once so the page and the PDF always agree.
     * html() and pdfDoc() draw any document of this shape; CreditNote uses them too.
     */
    public static function data(array $o, array $items): array
    {
        $storeState = (string) Settings::get('store_state', 'Delhi');
        $inter = strcasecmp(trim((string) $o['state']), trim($storeState)) !== 0;
        $ratio = (float) $o['subtotal'] > 0 ? ((float) $o['subtotal'] - (float) $o['discount']) / (float) $o['subtotal'] : 1;
        $lines = [];
        $taxable = 0.0;
        $tax = 0.0;
        $qty = 0;
        foreach (array_values($items) as $i => $it) {
            $gross = (float) $it['total'] * $ratio;
            $lineTax = (float) $it['tax'];
            $lineTaxable = $gross - $lineTax;
            $taxable += $lineTaxable;
            $tax += $lineTax;
            $qty += (int) $it['qty'];
            $lines[] = [
                'n' => $i + 1, 'name' => (string) $it['name'], 'variant' => trim(($it['size'] ?? '') . ' ' . ($it['color'] ?? '')), 'sku' => (string) $it['sku'], 'hsn' => (string) $it['hsn'],
                'qty' => (int) $it['qty'], 'rate' => $lineTaxable / max(1, (int) $it['qty']), 'taxable' => $lineTaxable, 'gst_rate' => (float) $it['gst_rate'], 'tax' => $lineTax, 'gross' => $gross,
            ];
        }
        $store = (string) Settings::get('store_name', 'SHE IGNITES ACTIVE & CO');
        $final = $o['payment_status'] === 'paid' || $o['payment_method'] === 'cod';
        $status = $o['payment_status'] === 'paid' ? ['PAID', [47, 143, 91]] : ($o['payment_method'] === 'cod' ? ['CASH ON DELIVERY', self::INK] : ['PAYMENT PENDING', [196, 128, 20]]);
        if (($o['status'] ?? '') === 'cancelled') {
            $status = ['CANCELLED', self::MUTED];
        }
        $address = array_values(array_filter([
            (string) $o['address1'], (string) ($o['address2'] ?? ''), !empty($o['landmark']) ? 'Landmark: ' . $o['landmark'] : '',
            trim($o['city'] . ', ' . $o['state'] . ' – ' . $o['pincode']),
        ], fn($v) => trim($v) !== ''));
        $ref = (string) ($o['gateway_payment_id'] ?? '');
        $payment = $o['payment_method'] === 'cod' ? 'Cash on delivery' : 'Prepaid' . ($o['payment_gateway'] ? ' via ' . ucfirst((string) $o['payment_gateway']) : '');
        $units = count($lines) . ' item' . (count($lines) === 1 ? '' : 's') . ' · ' . $qty . ' unit' . ($qty === 1 ? '' : 's');
        $date = date('d M Y', strtotime((string) ($o['paid_at'] ?: $o['created_at'])));
        return self::seller() + [
            'title' => $final ? 'TAX INVOICE' : 'PROFORMA INVOICE',
            'number' => (string) ($o['invoice_no'] ?: ''),
            'order_no' => (string) $o['order_no'],
            'meta' => [['Invoice no', (string) ($o['invoice_no'] ?: '—')], ['Order no', (string) $o['order_no']], ['Date', $date]],
            'status' => $status[0], 'status_color' => $status[1],
            'cards' => [
                ['Billed & shipped to', (string) $o['name'], array_values(array_filter([...$address, (string) $o['phone'], (string) $o['email']], fn($v) => $v !== ''))],
                ['Payment', $payment, array_values(array_filter(['Status: ' . ucfirst(strtolower($status[0])), $ref !== '' ? 'Ref: ' . $ref : '']))],
                ['Supply details', (string) $o['state'], ['Place of supply', 'Tax: ' . ($inter ? 'IGST' : 'CGST + SGST'), $units]],
            ],
            'inter' => $inter,
            'lines' => $lines,
            'taxable' => $taxable, 'tax' => $tax,
            'charges' => self::charges($o),
            'notes' => (float) $o['discount'] > 0 ? [['Discount applied' . ($o['coupon_code'] ? ' (' . $o['coupon_code'] . ')' : ''), -(float) $o['discount']]] : [],
            'total_label' => 'Grand total',
            'total' => (float) $o['total'],
            'words' => self::words((float) $o['total']),
            'foot_title' => 'Thank you for shopping with ' . $store,
            'foot' => 'Easy exchange within ' . Settings::get('return_window_days', '7') . ' days of delivery. This is a computer-generated invoice and does not need a signature.',
            'file' => 'Invoice-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($o['invoice_no'] ?: $o['order_no'])) . '.pdf',
        ];
    }

    /** The seller's details as printed at the top of every document. */
    public static function seller(): array
    {
        $store = (string) Settings::get('store_name', 'SHE IGNITES ACTIVE & CO');
        return [
            'store' => $store,
            'legal' => (string) Settings::get('legal_name', $store),
            'tagline' => (string) Settings::get('store_tagline', ''),
            'store_address' => (string) Settings::get('store_address', ''),
            'gstin' => (string) Settings::get('gstin', ''),
            'store_state' => (string) Settings::get('store_state', 'Delhi'),
            'store_state_code' => (string) Settings::get('store_state_code', '07'),
            'store_email' => (string) Settings::get('store_email', ''),
            'store_phone' => (string) Settings::get('store_phone', ''),
            'site' => (string) preg_replace('~^https?://~', '', rtrim((string) cfg('app.url'), '/')),
        ];
    }

    /** Charges on an order as [label, amount]. Shipping always shows ("Free" when zero), the rest only when charged. */
    public static function charges(array $o): array
    {
        $out = [['Shipping', (float) $o['shipping_fee']]];
        foreach (['cod_fee' => 'COD fee', 'express_fee' => 'Express delivery', 'handling_fee' => 'Special handling'] as $k => $label) {
            if ((float) ($o[$k] ?? 0) > 0) {
                $out[] = [$label, (float) $o[$k]];
            }
        }
        return $out;
    }

    private static function logoFile(): string
    {
        $logo = dirname(__DIR__) . '/uploads/brand/logo.jpg';
        return is_file($logo) ? $logo : '';
    }

    /** 5896 -> "Rupees Five Thousand Eight Hundred Ninety-Six Only" (Indian numbering). */
    public static function words(float $amount): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two = fn(int $n): string => $n < 20 ? $ones[$n] : $tens[intdiv($n, 10)] . ($n % 10 ? '-' . $ones[$n % 10] : '');
        $three = fn(int $n): string => trim(($n >= 100 ? $ones[intdiv($n, 100)] . ' Hundred ' : '') . $two($n % 100));
        $say = function (int $n) use ($two, $three): string {
            if ($n === 0) {
                return 'Zero';
            }
            $parts = [];
            foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$unit, $label]) {
                $q = intdiv($n, $unit);
                $n %= $unit;
                if ($q > 0) {
                    $parts[] = ($q >= 100 ? $three($q) : $two($q)) . ' ' . $label;
                }
            }
            if ($n > 0) {
                $parts[] = $three($n);
            }
            return implode(' ', $parts);
        };
        $amount = round(abs($amount), 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        return 'Rupees ' . $say($rupees) . ($paise > 0 ? ' and ' . $say($paise) . ' Paise' : '') . ' Only';
    }

    /** CGST and SGST in paise that add up to the tax exactly. @return array{0:float,1:float} */
    public static function halves(float $tax): array
    {
        $tax = round($tax, 2);
        $cgst = round($tax / 2, 2);
        return [$cgst, round($tax - $cgst, 2)];
    }

    private static function pct(float $r): string
    {
        return rtrim(rtrim(number_format($r, 2, '.', ''), '0'), '.') . '%';
    }

    /** The invoice as a web page (also prints cleanly on A4). */
    public static function render(array $o, array $items): string
    {
        return self::html(self::data($o, $items));
    }

    public static function html(array $d): string
    {
        $logoFile = self::logoFile();
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $pdfUrl = $uri . (str_contains($uri, '?') ? '&' : '?') . 'format=pdf';
        $logo = $logoFile !== '' ? rtrim((string) cfg('app.base_path', '/'), '/') . '/uploads/brand/logo.jpg?v=' . @filemtime($logoFile) : '';
        $rows = '';
        foreach ($d['lines'] as $l) {
            $half = self::pct($l['gst_rate'] / 2);
            $rows .= '<tr><td class="c muted">' . $l['n'] . '</td><td><strong>' . e($l['name']) . '</strong><small>' . e(trim($l['variant'] . ($l['sku'] !== '' ? ' · SKU ' . $l['sku'] : ''), ' ·')) . '</small></td>'
                . '<td>' . e($l['hsn']) . '</td><td class="c">' . $l['qty'] . '</td><td class="r">' . money($l['rate'], false) . '</td><td class="r">' . money($l['taxable'], false) . '</td>'
                . ($d['inter']
                    ? '<td class="r">' . money($l['tax'], false) . '<small>' . self::pct($l['gst_rate']) . '</small></td>'
                    : '<td class="r">' . money(self::halves($l['tax'])[0], false) . '<small>' . $half . '</small></td><td class="r">' . money(self::halves($l['tax'])[1], false) . '<small>' . $half . '</small></td>')
                . '<td class="r"><strong>' . money($l['gross'], false) . '</strong></td></tr>';
        }
        $taxRows = $d['inter']
            ? '<div><span>IGST</span><span>' . money($d['tax']) . '</span></div>'
            : '<div><span>CGST</span><span>' . money(self::halves($d['tax'])[0]) . '</span></div><div><span>SGST</span><span>' . money(self::halves($d['tax'])[1]) . '</span></div>';
        $contact = implode(' · ', array_filter([$d['store_email'], $d['store_phone'], $d['site']]));
        $css = '*{box-sizing:border-box}body{margin:0;background:#f1eee9;font-family:Inter,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1f1b1c;font-size:13px;line-height:1.5;-webkit-print-color-adjust:exact;print-color-adjust:exact}'
            . '.bar{position:sticky;top:0;z-index:5;background:#1f1b1c;color:#fff;display:flex;gap:10px;align-items:center;justify-content:space-between;padding:10px 18px}.bar b{font-size:13px;letter-spacing:.04em}.bar div{display:flex;gap:8px}'
            . '.btn{display:inline-flex;align-items:center;gap:8px;height:38px;padding:0 18px;border-radius:999px;border:1px solid rgba(255,255,255,.35);color:#fff;background:transparent;font:600 13px/1 inherit;font-family:inherit;text-decoration:none;cursor:pointer}.btn:hover{border-color:#fff}.btn.primary{background:#ca2329;border-color:#ca2329}.btn.primary:hover{background:#b01d23}'
            . '.sheet{max-width:860px;margin:26px auto 40px;background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 18px 50px rgba(40,20,20,.12)}'
            . '.head{background:#fdf9f0;border-bottom:3px solid #ca2329;padding:26px 34px;display:flex;justify-content:space-between;gap:24px;align-items:center}'
            . '.seller{display:flex;gap:18px;align-items:center}.seller img{width:96px;height:96px;border-radius:50%;flex:none}.seller h2{margin:0;font-size:17px;letter-spacing:.06em}'
            . '.tag{color:#ca2329;font-size:10px;letter-spacing:.24em;text-transform:uppercase;font-weight:700;margin:2px 0 6px}.muted{color:#8a8385}.soft{color:#5c5658;font-size:12px;line-height:1.55}'
            . '.meta{text-align:right;flex:none}.meta h1{margin:0 0 8px;font-size:23px;letter-spacing:.2em;color:#ca2329;font-weight:800;white-space:nowrap}.meta table{margin-left:auto;border-collapse:collapse}.meta td{padding:1px 0 1px 14px;font-size:12.5px}.meta td:first-child{color:#8a8385}'
            . '.pill{display:inline-block;margin-top:9px;padding:4px 12px;border-radius:999px;color:#fff;font-size:10px;font-weight:700;letter-spacing:.14em}'
            . '.body{padding:26px 34px 30px}.cards{display:grid;grid-template-columns:1.3fr 1fr 1fr;gap:14px;margin-bottom:22px}.card{border:1px solid #e8e2d8;border-radius:12px;padding:14px 16px}'
            . 'h3{margin:0 0 7px;font-size:10px;letter-spacing:.16em;text-transform:uppercase;color:#ca2329}.card b{font-size:14px}.card div{color:#5c5658}'
            . '.tw{overflow-x:auto;border:1px solid #e8e2d8;border-radius:12px}table.items{width:100%;border-collapse:collapse;min-width:640px}'
            . '.items th{background:#1f1b1c;color:#fff;font-size:10px;letter-spacing:.1em;text-transform:uppercase;padding:11px 10px;text-align:left;font-weight:600;white-space:nowrap}'
            . '.items td{padding:10px;border-top:1px solid #efeae1;vertical-align:top}.items tbody tr:nth-child(even) td{background:#fbf8f3}.items small{display:block;color:#8a8385;font-size:11px;font-weight:400}'
            . '.r{text-align:right!important}.c{text-align:center!important}'
            . '.sum{display:flex;justify-content:space-between;gap:28px;margin-top:20px;align-items:flex-start}.words{flex:1;border-left:3px solid #ca2329;padding:2px 0 2px 14px}.words p{margin:0 0 10px;font-weight:700;font-size:13.5px}.words span{color:#8a8385;font-size:12px}'
            . '.tot{width:310px;flex:none;border:1px solid #e8e2d8;border-radius:12px;overflow:hidden;padding-top:6px}.tot div{display:flex;justify-content:space-between;padding:6px 16px}.tot .d{color:#8a8385;font-size:12px}'
            . '.tot .g{background:#ca2329;color:#fff;font-weight:800;font-size:16px;padding:12px 16px;margin-top:6px;align-items:center}'
            . '.foot{margin-top:26px;padding-top:16px;border-top:1px solid #e8e2d8;display:flex;justify-content:space-between;gap:24px;font-size:11.5px;color:#8a8385}.foot b{display:block;color:#1f1b1c;font-size:13px;margin-bottom:2px}.foot div:last-child{text-align:right;flex:none}'
            . '@media(max-width:700px){.bar b{display:none}.bar{justify-content:center}.head{flex-direction:column;align-items:flex-start;padding:20px}.meta{text-align:left}.meta table{margin-left:0}.meta td{padding:1px 14px 1px 0}.cards{grid-template-columns:1fr}.sum{flex-direction:column}.tot{width:100%}.body{padding:20px}.sheet{margin:0;border-radius:0}.foot{flex-direction:column}.foot div:last-child{text-align:left}.seller img{width:72px;height:72px}}'
            . '@page{size:A4;margin:9mm}@media print{body{background:#fff;font-size:12px}.bar{display:none}.sheet{box-shadow:none;margin:0;max-width:none;border-radius:0}.tw{overflow:visible}table.items{min-width:0}.items tr,.sum,.foot{break-inside:avoid}}';
        $label = $d['title'] . ' ' . ($d['number'] ?: $d['order_no']);
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . e($label) . '</title><style>' . $css . '</style></head><body>'
            . '<div class="bar"><b>' . e(ucwords(strtolower($d['title'])) . ($d['number'] !== '' ? ' ' . $d['number'] : '') . ' · Order ' . $d['order_no']) . '</b><div>'
            . '<a class="btn primary" href="' . e($pdfUrl) . '" download="' . e($d['file']) . '"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 20h14"/></svg>Download PDF</a>'
            . '<button class="btn" type="button" onclick="window.print()"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5M7 17H5a1 1 0 0 1-1-1v-5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v5a1 1 0 0 1-1 1h-2M7 14h10v6H7z"/></svg>Print</button></div></div>'
            . '<div class="sheet"><div class="head"><div class="seller">' . ($logo !== '' ? '<img src="' . e($logo) . '" alt="' . e($d['store']) . '">' : '')
            . '<div><h2>' . e($d['store']) . '</h2>' . ($d['tagline'] !== '' ? '<div class="tag">' . e($d['tagline']) . '</div>' : '')
            . '<div class="soft">' . e($d['legal']) . '<br>' . e($d['store_address']) . '<br>GSTIN <strong style="color:#1f1b1c">' . e($d['gstin']) . '</strong> · State: ' . e($d['store_state']) . ' (' . e($d['store_state_code']) . ')</div></div></div>'
            . '<div class="meta"><h1>' . e($d['title']) . '</h1><table>' . implode('', array_map(fn($m) => '<tr><td>' . e($m[0]) . '</td><td><strong>' . e($m[1]) . '</strong></td></tr>', $d['meta'])) . '</table>'
            . '<span class="pill" style="background:rgb(' . implode(',', $d['status_color']) . ')">' . e($d['status']) . '</span></div></div>'
            . '<div class="body"><div class="cards">'
            . implode('', array_map(fn($c) => '<div class="card"><h3>' . e($c[0]) . '</h3><b>' . e($c[1]) . '</b><div>' . implode('<br>', array_map('e', $c[2])) . '</div></div>', $d['cards'])) . '</div>'
            . '<div class="tw"><table class="items"><thead><tr><th class="c">#</th><th>Item</th><th>HSN</th><th class="c">Qty</th><th class="r">Rate</th><th class="r">Taxable</th>' . ($d['inter'] ? '<th class="r">IGST</th>' : '<th class="r">CGST</th><th class="r">SGST</th>') . '<th class="r">Amount</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
            . '<div class="sum"><div class="words"><h3>Amount in words</h3><p>' . e($d['words']) . '</p><span>All prices include GST. Amounts are in Indian rupees.</span></div>'
            . '<div class="tot"><div><span>Taxable value</span><span>' . money($d['taxable']) . '</span></div>' . $taxRows . implode('', array_map(fn($c) => '<div><span>' . e($c[0]) . '</span><span>' . ($c[1] > 0 ? money($c[1]) : 'Free') . '</span></div>', $d['charges']))
            . implode('', array_map(fn($n) => '<div class="d"><span>' . e($n[0]) . '</span><span>' . money($n[1]) . '</span></div>', $d['notes']))
            . '<div class="g"><span>' . e($d['total_label']) . '</span><span>' . money($d['total']) . '</span></div></div></div>'
            . '<div class="foot"><div><b>' . e($d['foot_title']) . '</b>' . e($d['foot']) . '</div><div>' . e($contact) . '</div></div>'
            . '</div></div></body></html>';
    }

    /** A small JPEG of the logo for the PDF (re-encoded so any upload works). */
    private static function logoJpeg(string $file): string
    {
        if ($file === '') {
            return '';
        }
        $raw = (string) @file_get_contents($file);
        if ($raw === '' || !function_exists('imagecreatefromstring')) {
            return $raw;
        }
        $src = @imagecreatefromstring($raw);
        if (!$src) {
            return $raw;
        }
        $side = min(imagesx($src), imagesy($src));
        $dst = imagecreatetruecolor(360, 360);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 253, 249, 240));
        imagecopyresampled($dst, $src, 0, 0, intdiv(imagesx($src) - $side, 2), intdiv(imagesy($src) - $side, 2), 360, 360, $side, $side);
        ob_start();
        imagejpeg($dst, null, 90);
        return (string) ob_get_clean();
    }

    /** The invoice as a PDF file (returned as bytes). */
    public static function pdf(array $o, array $items): string
    {
        return self::pdfDoc(self::data($o, $items));
    }

    public static function pdfDoc(array $d): string
    {
        $p = new Pdf($d['title'] . ' ' . ($d['number'] ?: $d['order_no']));
        $L = 36.0;
        $R = Pdf::W - 36.0;
        $W = $R - $L;
        $white = [255, 255, 255];

        // Header band: logo and seller on the left, document title and numbers on the right
        $p->rect(0, 0, Pdf::W, 136, self::CREAM);
        $p->rect(0, 136, Pdf::W, 2.4, self::RED);
        $x = $L;
        $logo = self::logoJpeg(self::logoFile());
        if ($logo !== '' && $p->image($logo, $L, 24, 88, 88, true)) {
            $x = $L + 104;
        }
        $y = 44.0;
        $p->font('B', 13)->color(self::INK)->text($x, $y, $d['store'], 'L', 0.5);
        if ($d['tagline'] !== '') {
            $y += 12;
            $p->font('B', 6.6)->color(self::RED)->text($x, $y, mb_strtoupper($d['tagline']), 'L', 1.5);
        }
        $y += 13.5;
        $p->font('R', 8.2)->color(self::SOFT)->text($x, $y, $d['legal']);
        foreach (array_slice($p->wrap($d['store_address'], 212), 0, 3) as $ln) {
            $y += 10.4;
            $p->text($x, $y, $ln);
        }
        $y += 11.5;
        $w = $p->text($x, $y, 'GSTIN ');
        $w += $p->font('B', 8.2)->color(self::INK)->text($x + $w, $y, $d['gstin']);
        $p->font('R', 8.2)->color(self::SOFT)->text($x + $w, $y, '  ·  State: ' . $d['store_state'] . ' (' . $d['store_state_code'] . ')');

        $short = strlen($d['title']) <= 11;
        $p->font('B', $short ? 18 : 13.5)->color(self::RED)->text($R, 48, $d['title'], 'R', $short ? 2.2 : 1.4);
        $my = 66.0;
        foreach ($d['meta'] as [$k, $v]) {
            $vw = $p->font('B', 8.8)->color(self::INK)->text($R, $my, $v, 'R');
            $p->font('R', 8.2)->color(self::MUTED)->text($R - max($vw, 74) - 10, $my, $k, 'R');
            $my += 12.6;
        }
        $p->font('B', 6.6);
        $pw = $p->width($d['status'], 0.9) + 18;
        $p->roundRect($R - $pw, $my - 5, $pw, 15, 7.5, $d['status_color']);
        $p->color($white)->text($R - $pw / 2, $my + 5.2, $d['status'], 'C', 0.9);

        // Three cards: customer, payment, supply
        $gap = 10.0;
        $w1 = 205.0;
        $w2 = ($W - $w1 - 2 * $gap) / 2;
        $cards = [
            [$L, $w1, ...$d['cards'][0]],
            [$L + $w1 + $gap, $w2, ...$d['cards'][1]],
            [$L + $w1 + $gap + $w2 + $gap, $w2, ...$d['cards'][2]],
        ];
        $top = 154.0;
        $p->font('R', 8.3);
        $height = 0.0;
        foreach ($cards as $i => $c) {
            $wrapped = [];
            foreach ($c[4] as $ln) {
                array_push($wrapped, ...$p->wrap((string) $ln, $c[1] - 24));
            }
            $p->font('B', 9.6);
            $head = $p->wrap($c[3], $c[1] - 24);
            $p->font('R', 8.3);
            $cards[$i][4] = $wrapped;
            $cards[$i][3] = $head;
            $height = max($height, 28 + count($head) * 12 + count($wrapped) * 10.8 + 9);
        }
        foreach ($cards as $c) {
            $p->roundRect($c[0], $top, $c[1], $height, 7, $white, self::LINE, 0.7);
            $p->font('B', 6.4)->color(self::RED)->text($c[0] + 12, $top + 16, mb_strtoupper($c[2]), 'L', 1.1);
            $cy = $top + 19;
            foreach ($c[3] as $ln) {
                $cy += 12;
                $p->font('B', 9.6)->color(self::INK)->text($c[0] + 12, $cy, $ln);
            }
            $cy += 1.5;
            foreach ($c[4] as $ln) {
                $cy += 10.8;
                $p->font('R', 8.3)->color(self::SOFT)->text($c[0] + 12, $cy, $ln);
            }
        }

        // Items table
        $cols = $d['inter']
            ? [['#', 22, 'C'], ['ITEM', 0, 'L'], ['HSN', 46, 'L'], ['QTY', 28, 'C'], ['RATE', 56, 'R'], ['TAXABLE', 62, 'R'], ['IGST', 60, 'R'], ['AMOUNT', 66, 'R']]
            : [['#', 22, 'C'], ['ITEM', 0, 'L'], ['HSN', 46, 'L'], ['QTY', 28, 'C'], ['RATE', 54, 'R'], ['TAXABLE', 58, 'R'], ['CGST', 50, 'R'], ['SGST', 50, 'R'], ['AMOUNT', 64, 'R']];
        $cols[1][1] = $W - array_sum(array_column($cols, 1));
        $edges = [];
        $cx = $L;
        foreach ($cols as $c) {
            $edges[] = [$cx, $cx + $c[1]];
            $cx += $c[1];
        }
        $cell = function (int $i, float $y, string $s) use ($p, $cols, $edges): void {
            [$a, $b] = $edges[$i];
            $al = $cols[$i][2];
            $p->text($al === 'R' ? $b - 8 : ($al === 'C' ? ($a + $b) / 2 : $a + 8), $y, $s, $al);
        };
        $headRow = function (float $y) use ($p, $cols, $edges, $L, $W, $white): float {
            $p->roundRect($L, $y, $W, 22, 5, self::INK);
            $p->rect($L, $y + 11, $W, 11, self::INK);
            $p->font('B', 6.6)->color($white);
            foreach ($cols as $i => $c) {
                [$a, $b] = $edges[$i];
                $p->text($c[2] === 'R' ? $b - 8 : ($c[2] === 'C' ? ($a + $b) / 2 : $a + 8), $y + 14, $c[0], $c[2], $c[2] === 'L' ? 0.8 : 0.4);
            }
            return $y + 22;
        };
        $y = $headRow($top + $height + 16);
        $tableTop = $y;
        foreach ($d['lines'] as $n => $l) {
            $itemW = $cols[1][1] - 14;
            $p->font('B', 8.5);
            $name = $p->wrap($l['name'], $itemW);
            $p->font('R', 7.1);
            $sub = $p->wrap(trim($l['variant'] . ($l['sku'] !== '' ? ' · SKU ' . $l['sku'] : ''), ' ·'), $itemW);
            $rowH = max(31.0, 9 + count($name) * 10.6 + count($sub) * 8.8 + 5.5);
            if ($y + $rowH > Pdf::H - 96) {
                $p->line($L, $y, $R, $y, self::LINE, 0.7);
                $p->addPage();
                $y = $headRow(40);
                $tableTop = $y;
            }
            if ($n % 2 === 1) {
                $p->rect($L, $y, $W, $rowH, self::ZEBRA);
            }
            $p->line($L, $y + $rowH, $R, $y + $rowH, self::LINE, 0.5);
            $ty = $y + 14.5;
            $p->font('R', 8.2)->color(self::MUTED);
            $cell(0, $ty, (string) $l['n']);
            $ly = $ty;
            foreach ($name as $ln) {
                $p->font('B', 8.5)->color(self::INK)->text($edges[1][0] + 8, $ly, $ln);
                $ly += 10.6;
            }
            $ly -= 1.4;
            foreach ($sub as $ln) {
                $p->font('R', 7.1)->color(self::MUTED)->text($edges[1][0] + 8, $ly, $ln);
                $ly += 8.8;
            }
            $p->font('R', 8.4)->color(self::INK);
            $cell(2, $ty, $l['hsn']);
            $cell(3, $ty, (string) $l['qty']);
            $cell(4, $ty, money($l['rate'], false));
            $cell(5, $ty, money($l['taxable'], false));
            $taxCols = $d['inter'] ? [[6, $l['tax'], $l['gst_rate']]] : [[6, self::halves($l['tax'])[0], $l['gst_rate'] / 2], [7, self::halves($l['tax'])[1], $l['gst_rate'] / 2]];
            foreach ($taxCols as [$ci, $amt, $rate]) {
                $p->font('R', 8.4)->color(self::INK);
                $cell($ci, $ty, money($amt, false));
                $p->font('R', 6.9)->color(self::MUTED);
                $cell($ci, $ty + 9.2, self::pct($rate));
            }
            $p->font('B', 8.6)->color(self::INK);
            $cell(count($cols) - 1, $ty, money($l['gross'], false));
            $y += $rowH;
        }
        $p->line($L, $tableTop, $L, $y, self::LINE, 0.5);
        $p->line($R, $tableTop, $R, $y, self::LINE, 0.5);

        // Totals on the right, amount in words on the left
        $rowsT = [['Taxable value', $d['taxable']]];
        if ($d['inter']) {
            $rowsT[] = ['IGST', $d['tax']];
        } else {
            $rowsT[] = ['CGST', self::halves($d['tax'])[0]];
            $rowsT[] = ['SGST', self::halves($d['tax'])[1]];
        }
        array_push($rowsT, ...$d['charges']);
        $boxW = 232.0;
        $boxH = 10 + count($rowsT) * 15.5 + count($d['notes']) * 14 + 6 + 30;
        if ($y + 18 + $boxH > Pdf::H - 92) {
            $p->addPage();
            $y = 30;
        }
        $y += 18;
        $bx = $R - $boxW;
        $p->roundRect($bx, $y, $boxW, $boxH, 7, $white, self::LINE, 0.7);
        $ty = $y + 10;
        foreach ($rowsT as [$k, $v]) {
            $ty += 11;
            $p->font('R', 8.8)->color(self::SOFT)->text($bx + 14, $ty, $k);
            $p->color(self::INK);
            if ($k === 'Shipping' && $v <= 0) {
                $p->text($R - 14, $ty, 'Free', 'R');
            } else {
                $p->money($R - 14, $ty, money($v, false));
            }
            $ty += 4.5;
        }
        foreach ($d['notes'] as [$k, $v]) {
            $ty += 10;
            $p->font('R', 7.8)->color(self::MUTED)->text($bx + 14, $ty, $k);
            $p->money($R - 14, $ty, money($v, false));
            $ty += 4;
        }
        $gy = $y + $boxH - 30;
        $p->roundRect($bx, $gy, $boxW, 30, 7, self::RED);
        $p->rect($bx, $gy, $boxW, 12, self::RED);
        $p->font('B', 10)->color($white)->text($bx + 14, $gy + 19, $d['total_label']);
        $p->font('B', 12.5)->money($R - 14, $gy + 19.6, money($d['total'], false));

        $wx = $L + 12;
        $p->rect($L, $y + 2, 2.4, 56, self::RED);
        $p->font('B', 6.4)->color(self::RED)->text($wx, $y + 11, 'AMOUNT IN WORDS', 'L', 1.1);
        $wy = $y + 13;
        $p->font('B', 9.4)->color(self::INK);
        foreach ($p->wrap($d['words'], $W - $boxW - 40) as $ln) {
            $wy += 12.4;
            $p->text($wx, $wy, $ln);
        }
        $p->font('R', 7.8)->color(self::MUTED)->text($wx, $wy + 14, 'All prices include GST. Amounts are in Indian rupees.');

        // Footer at the foot of the last page
        $fy = Pdf::H - 66;
        $p->line($L, $fy, $R, $fy, self::LINE, 0.8);
        $p->font('B', 9.4)->color(self::INK)->text($L, $fy + 17, $d['foot_title']);
        $p->font('R', 7.6)->color(self::MUTED)->text($L, $fy + 29, $d['foot']);
        $contact = array_values(array_filter([$d['store_email'], $d['store_phone'], $d['site']]));
        $cy = $fy + 17;
        foreach (array_slice($contact, 0, 2) as $ln) {
            $p->font('R', 8)->color(self::SOFT)->text($R, $cy, $ln, 'R');
            $cy += 11;
        }
        return $p->output();
    }

    /** Send the PDF to the browser as a download and stop. */
    public static function download(array $o, array $items): never
    {
        self::send(self::data($o, $items));
    }

    public static function send(array $d): never
    {
        $pdf = self::pdfDoc($d);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $d['file'] . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex');
        echo $pdf;
        exit;
    }
}
