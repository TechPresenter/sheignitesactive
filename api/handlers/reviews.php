<?php
declare(strict_types=1);

function reviews_index(string $slug): array
{
    $p = db_row('SELECT id FROM products WHERE slug = ? AND active = 1', [$slug]);
    if (!$p) {
        throw new ApiError('Product not found.', 404);
    }
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per = 6;
    $count = (int) db_val('SELECT COUNT(*) FROM reviews WHERE product_id = ? AND status = "approved"', [$p['id']]);
    $avg = db_val('SELECT ROUND(AVG(rating), 1) FROM reviews WHERE product_id = ? AND status = "approved"', [$p['id']]);
    $breakdown = ['5' => 0, '4' => 0, '3' => 0, '2' => 0, '1' => 0];
    foreach (db_all('SELECT rating, COUNT(*) AS n FROM reviews WHERE product_id = ? AND status = "approved" GROUP BY rating', [$p['id']]) as $r) {
        $breakdown[(string) $r['rating']] = (int) $r['n'];
    }
    $rows = db_all('SELECT id, name, rating, title, body, verified, reply, created_at FROM reviews WHERE product_id = ? AND status = "approved" ORDER BY created_at DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), [$p['id']]);
    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['rating'] = (int) $r['rating'];
        $r['verified'] = (bool) $r['verified'];
    }
    unset($r);
    $c = current_customer();
    $can = Settings::bool('feature_reviews', true) && $c && !db_val('SELECT id FROM reviews WHERE product_id = ? AND customer_id = ?', [$p['id'], $c['id']]);
    return [
        'summary' => ['average' => $avg !== null ? (float) $avg : null, 'count' => $count, 'breakdown' => $breakdown],
        'reviews' => $rows, 'page' => $page, 'pages' => (int) ceil($count / $per), 'can_review' => (bool) $can,
    ];
}

function reviews_create(string $slug): array
{
    if (!Settings::bool('feature_reviews', true)) {
        throw new ApiError('Reviews are currently turned off.', 403);
    }
    $c = require_customer();
    rate_limit('review', 6, 3600);
    $p = db_row('SELECT id, name FROM products WHERE slug = ? AND active = 1', [$slug]);
    if (!$p) {
        throw new ApiError('Product not found.', 404);
    }
    $rating = (int) input('rating', 0);
    $f = require_fields(['title' => ['max' => 160], 'body' => ['required' => true, 'max' => 2000, 'label' => 'Review']]);
    if ($rating < 1 || $rating > 5) {
        throw new ApiError('Please correct the highlighted fields.', 422, ['rating' => 'Choose a rating from 1 to 5 stars.']);
    }
    if (db_val('SELECT id FROM reviews WHERE product_id = ? AND customer_id = ?', [$p['id'], $c['id']])) {
        throw new ApiError('You have already reviewed this product.', 409);
    }
    $orderId = db_val("SELECT o.id FROM orders o JOIN order_items i ON i.order_id = o.id WHERE o.customer_id = ? AND i.product_id = ? AND o.status NOT IN ('cancelled') ORDER BY o.id DESC LIMIT 1", [$c['id'], $p['id']]);
    if (!$orderId) {
        $orderId = db_val("SELECT o.id FROM orders o JOIN order_items i ON i.order_id = o.id WHERE o.email = ? AND i.product_id = ? AND o.status NOT IN ('cancelled') ORDER BY o.id DESC LIMIT 1", [$c['email'], $p['id']]);
    }
    $verified = $orderId ? 1 : 0;
    $auto = $verified && Settings::bool('reviews_auto_approve', false);
    db_insert('reviews', [
        'product_id' => $p['id'], 'customer_id' => $c['id'], 'order_id' => $orderId ?: null, 'name' => $c['name'],
        'rating' => $rating, 'title' => $f['title'] ?: null, 'body' => $f['body'], 'verified' => $verified,
        'status' => $auto ? 'approved' : 'pending', 'created_at' => now(),
    ]);
    return ['message' => $auto ? 'Thank you! Your review is live.' : 'Thank you! Your review will appear once it is approved.'];
}
