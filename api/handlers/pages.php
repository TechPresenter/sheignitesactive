<?php
declare(strict_types=1);

function page_tokens(string $html): string
{
    $pending = '<span class="pending">(to be updated)</span>';
    $map = [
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
    $p = db_row('SELECT slug, title, body, updated_at FROM pages WHERE slug = ? AND active = 1', [$slug]);
    if (!$p) {
        throw new ApiError('Page not found.', 404);
    }
    $p['body'] = page_tokens((string) $p['body']);
    return $p;
}
