<?php
declare(strict_types=1);

require_once SI_ROOT . '/includes/integrations/Http.php';

/**
 * Location helpers for checkout.
 *   GET /geo/reverse?lat=&lng=   coordinates -> address parts (OpenStreetMap Nominatim)
 *   GET /geo/pincode/{pin}       PIN code -> city, state, localities (India Post directory)
 * Results are cached so the public services are called rarely.
 */

const GEO_STATES = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];

/** Map a state name from an outside source onto the names the checkout uses. */
function geo_state(string $name): string
{
    $n = strtolower(trim(preg_replace('/\s+/', ' ', str_replace('&', 'and', $name))));
    $alias = ['nct of delhi' => 'Delhi', 'national capital territory of delhi' => 'Delhi', 'new delhi' => 'Delhi', 'orissa' => 'Odisha', 'pondicherry' => 'Puducherry', 'uttaranchal' => 'Uttarakhand',
        'jammu and kashmir' => 'Jammu and Kashmir', 'andaman and nicobar' => 'Andaman and Nicobar Islands', 'dadra and nagar haveli' => 'Dadra and Nagar Haveli and Daman and Diu', 'daman and diu' => 'Dadra and Nagar Haveli and Daman and Diu',
        'the dadra and nagar haveli and daman and diu' => 'Dadra and Nagar Haveli and Daman and Diu', 'chattisgarh' => 'Chhattisgarh', 'telengana' => 'Telangana'];
    if (isset($alias[$n])) {
        return $alias[$n];
    }
    foreach (GEO_STATES as $s) {
        if (strtolower($s) === $n) {
            return $s;
        }
    }
    return '';
}

function geo_cache_get(string $key): ?array
{
    try {
        $row = db_row('SELECT data FROM geo_cache WHERE cache_key = ? AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)', [$key]);
        return $row ? (json_decode((string) $row['data'], true) ?: null) : null;
    } catch (Throwable) {
        return null;
    }
}

function geo_cache_put(string $key, array $data): void
{
    try {
        dbq('REPLACE INTO geo_cache (cache_key, data, created_at) VALUES (?, ?, NOW())', [$key, json_encode($data, JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable) {
    }
}

function geo_reverse(): array
{
    $lat = (float) ($_GET['lat'] ?? 0);
    $lng = (float) ($_GET['lng'] ?? 0);
    // India's bounding box, with margin
    if ($lat < 6 || $lat > 37.5 || $lng < 68 || $lng > 97.5) {
        throw new ApiError('We could not match that location to an address in India. Please type your address.', 422);
    }
    $key = sprintf('rev:%.3f,%.3f', $lat, $lng);   // ~110 m grid: precise enough, and cacheable
    if ($hit = geo_cache_get($key)) {
        return $hit;
    }
    rate_limit('geo', 12, 600);
    $url = 'https://nominatim.openstreetmap.org/reverse?' . http_build_query(['format' => 'jsonv2', 'lat' => round($lat, 5), 'lon' => round($lng, 5), 'zoom' => 18, 'addressdetails' => 1, 'accept-language' => 'en']);
    try {
        $res = Http::request('GET', $url, ['Referer: ' . cfg('app.url')], null, 12);
    } catch (Throwable $e) {
        throw new ApiError('Location lookup is not available right now. Please type your address.', 503);
    }
    $a = $res['data']['address'] ?? null;
    if ($res['status'] !== 200 || !is_array($a)) {
        throw new ApiError('We could not find an address for that location. Please type it in.', 404);
    }
    $pick = function (array $keys) use ($a): string {
        foreach ($keys as $k) {
            if (!empty($a[$k])) {
                return (string) $a[$k];
            }
        }
        return '';
    };
    $line = trim(implode(', ', array_filter([$pick(['house_number']), $pick(['road', 'pedestrian', 'residential']), $pick(['neighbourhood', 'quarter'])])), ', ');
    $area = $pick(['suburb', 'city_district', 'village', 'hamlet', 'town']);
    $city = $pick(['city', 'town', 'municipality', 'county', 'state_district', 'village']);
    $pin = preg_replace('/\D/', '', $pick(['postcode']));
    $out = [
        'address1'  => $line !== '' ? $line : $area,
        'area'      => $line !== '' ? $area : '',
        'city'      => $city,
        'state'     => geo_state($pick(['state', 'union_territory', 'region'])),
        'pincode'   => strlen($pin) === 6 ? $pin : '',
        'formatted' => (string) ($res['data']['display_name'] ?? ''),
    ];
    geo_cache_put($key, $out);
    return $out;
}

function geo_pincode(string $pin): array
{
    $key = 'pin:' . $pin;
    if ($hit = geo_cache_get($key)) {
        return $hit;
    }
    rate_limit('geo_pin', 30, 600);
    try {
        $res = Http::request('GET', 'https://api.postalpincode.in/pincode/' . $pin, [], null, 10);
    } catch (Throwable) {
        throw new ApiError('PIN code lookup is not available right now.', 503);
    }
    $entry = $res['data'][0] ?? null;
    $offices = is_array($entry) ? ($entry['PostOffice'] ?? null) : null;
    if ($res['status'] !== 200 || !is_array($offices) || !$offices) {
        throw new ApiError('We could not find that PIN code.', 404);
    }
    $first = $offices[0];
    $out = [
        'pincode' => $pin,
        'city'    => (string) ($first['District'] ?? $first['Block'] ?? ''),
        'state'   => geo_state((string) ($first['State'] ?? '')),
        'areas'   => array_values(array_unique(array_filter(array_map(fn($o) => (string) ($o['Name'] ?? ''), array_slice($offices, 0, 15))))),
    ];
    geo_cache_put($key, $out);
    return $out;
}
