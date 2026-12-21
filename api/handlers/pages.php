<?php
declare(strict_types=1);

function page_tokens(string $html): string
{
    $pending = '<span class="pending">(to be updated)</span>';
    $email = Settings::get('store_email') ? '<a href="mailto:' . e(Settings::get('store_email')) . '">' . e(Settings::get('store_email')) . '</a>' : '';
    $contact = array_filter(['Email' => $email, 'Phone' => e((string) Settings::get('store_phone', '')), 'WhatsApp' => e((string) Settings::get('store_whatsapp', ''))]);
    $rupees = fn(float $n): string => '₹' . number_format($n, fmod($n, 1) > 0 ? 2 : 0);
    $fee = Settings::float('shipping_fee', 79);
    $freeMin = Settings::float('free_shipping_min', 1999);
    $freeText = $fee <= 0 ? 'Standard shipping is currently free on every order.'
        : 'Standard shipping is ' . $rupees($fee) . ' per order.' . ($freeMin > 0 ? ' It is free on ' . (Settings::bool('cod_free_shipping') ? '' : 'prepaid ') . 'orders of ' . $rupees($freeMin) . ' or more after discounts.' : '');
    $returnFee = Settings::float('return_shipping_fee');
    $returnText = $returnFee > 0 ? 'return shipping of ' . $rupees($returnFee) . ' is deducted from your refund. You see this amount before you submit the request.'
        : 'reasonable return shipping may be charged where the law permits, but only if the amount is shown to you before you submit the request.';
    $map = [
        '{{contact_options}}'   => $contact ? implode(' or ', $contact) : $pending,
        '{{contact_lines}}'     => $contact ? implode('<br>', array_map(fn($k, $v) => $k . ': ' . $v, array_keys($contact), $contact)) : 'Email: ' . $pending,
        '{{free_shipping_text}}' => $freeText,
        '{{return_shipping_text}}' => $returnText,
        '{{refund_days}}'       => e((string) Settings::get('refund_days', '5–7')),
        '{{store_name}}'        => e((string) Settings::get('store_name', 'SHE IGNITES ACTIVE & CO')),
        '{{legal_name}}'        => e((string) Settings::get('legal_name', 'SHE IGNITES ACTIVE & CO')),
        '{{gstin}}'             => e((string) Settings::get('gstin', '')),
        '{{store_address}}'     => e((string) Settings::get('store_address', '')),
        '{{store_email}}'       => Settings::get('store_email') ? '<a href="mailto:' . e(Settings::get('store_email')) . '">' . e(Settings::get('store_email')) . '</a>' : $pending,
        '{{store_phone}}'       => Settings::get('store_phone') ? e(Settings::get('store_phone')) : $pending,
        '{{store_whatsapp}}'    => Settings::get('store_whatsapp') ? e(Settings::get('store_whatsapp')) : $pending,
        '{{grievance_officer}}' => Settings::get('grievance_officer') ? e(Settings::get('grievance_officer')) : e((string) Settings::get('legal_name', '')),
        '{{site_url}}'          => e((string) cfg('app.url')),
        '{{return_window_days}}'=> e((string) Settings::get('return_window_days', '7')),
        '{{free_shipping_min}}' => e(number_format(Settings::float('free_shipping_min', 1999))),
        '{{processing_days}}'   => e((string) Settings::get('processing_days', '1–2')),
        '{{delivery_days}}'     => e((string) Settings::get('delivery_days', '3–7')),
    ];
    return strtr($html, $map);
}

function pages_index(): array
{
    return db_all('SELECT slug, title FROM pages WHERE active = 1 AND show_footer = 1 ORDER BY sort, title');
}

function pages_show(string $slug): array
{
    $p = db_row('SELECT slug, title, body, updated_at' . (Upgrade::ready() ? ', effective_from, version' : '') . ' FROM pages WHERE slug = ? AND active = 1', [$slug]);
    if (!$p) {
        throw new ApiError('Page not found.', 404);
    }
    $p['body'] = page_tokens((string) $p['body']);
    return $p;
}
