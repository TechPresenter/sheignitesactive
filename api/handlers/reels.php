<?php
declare(strict_types=1);

/**
 * Shoppable reels.
 *   GET  /reels                    design + every active reel (reels page)
 *   POST /reels/{id}/like          toggle like
 *   POST /reels/{id}/event         { type: view|click|add_to_cart|share, product_id? }
 *   GET  /reels/{id}/comments      approved comments (+ the visitor's own pending ones)
 *   POST /reels/{id}/comments      { name?, body }
 */

function reels_items(int $limit = 0): array
{
    $rows = db_all('SELECT r.*, (SELECT COUNT(*) FROM reel_comments WHERE reel_id = r.id AND status = "approved") AS comment_count
        FROM reels r WHERE r.active = 1 AND (r.video IS NOT NULL OR r.video_url IS NOT NULL OR r.poster IS NOT NULL)
        ORDER BY r.sort, r.id DESC' . ($limit > 0 ? ' LIMIT ' . $limit : ''));
    if (!$rows) {
        return [];
    }
    $in = implode(',', array_map(fn($r) => (int) $r['id'], $rows));
    $byReel = [];
    $sql = str_replace('SELECT p.*,', 'SELECT p.*, rp.reel_id AS reel_id,', PRODUCT_CARD_SQL) . " JOIN reel_products rp ON rp.product_id = p.id WHERE rp.reel_id IN ($in) AND p.active = 1 ORDER BY rp.sort, rp.product_id";
    foreach (db_all($sql) as $p) {
        $byReel[(int) $p['reel_id']][] = product_card($p);
    }
    $vid = Reels::visitor();
    $liked = $vid !== '' ? array_map('intval', array_column(db_all("SELECT reel_id FROM reel_likes WHERE visitor = ? AND reel_id IN ($in)", [$vid]), 'reel_id')) : [];
    return array_map(function ($r) use ($byReel, $liked) {
        $products = $byReel[(int) $r['id']] ?? [];
        return [
            'id'       => (int) $r['id'],
            'title'    => $r['title'],
            'caption'  => $r['caption'],
            'video'    => Reels::videoUrl($r),
            'poster'   => media_url($r['poster'] ?: null, 720) ?? ($products[0]['image'] ?? null),
            'duration' => $r['duration'] !== null ? (int) $r['duration'] : null,
            'likes'    => (int) $r['likes'],
            'views'    => (int) $r['views'],
            'shares'   => (int) $r['shares'],
            'comments' => (int) $r['comment_count'],
            'liked'    => in_array((int) $r['id'], $liked, true),
            'products' => $products,
            'product'  => $products[0] ?? null,
        ];
    }, $rows);
}

function reels_index(): array
{
    return ['design' => Reels::design(), 'items' => reels_items()];
}

function reels_find(string $id): array
{
    $r = db_row('SELECT id, likes, views FROM reels WHERE id = ? AND active = 1', [(int) $id]);
    if (!$r) {
        throw new ApiError('This reel is no longer available.', 404);
    }
    return $r;
}

function reels_like(string $id): array
{
    $r = reels_find($id);
    rate_limit('reel_like', 60, 600);
    $vid = Reels::visitor(true);
    $has = db_val('SELECT 1 FROM reel_likes WHERE reel_id = ? AND visitor = ?', [$r['id'], $vid]);
    if ($has) {
        dbq('DELETE FROM reel_likes WHERE reel_id = ? AND visitor = ?', [$r['id'], $vid]);
    } else {
        dbq('INSERT IGNORE INTO reel_likes (reel_id, visitor, created_at) VALUES (?, ?, ?)', [$r['id'], $vid, now()]);
    }
    $likes = (int) db_val('SELECT COUNT(*) FROM reel_likes WHERE reel_id = ?', [$r['id']]);
    dbq('UPDATE reels SET likes = ? WHERE id = ?', [$likes, $r['id']]);
    return ['liked' => !$has, 'likes' => $likes];
}

/** One funnel event. Views count once per reel per browsing session; everything is rate limited per network. */
function reels_event(string $id, string $kind = 'event'): array
{
    $r = reels_find($id);
    $type = $kind === 'event' ? str_input('type') : $kind;
    if (!in_array($type, ['view', 'click', 'add_to_cart', 'share'], true)) {
        throw new ApiError('Unknown event.', 422);
    }
    if (!ip_rate_ok('reel_event', 900, 600)) {
        return ['recorded' => false];
    }
    Reels::visitor(true);
    $rid = (int) $r['id'];
    $pid = (int) input('product_id', 0);
    if ($pid && !db_val('SELECT 1 FROM reel_products WHERE reel_id = ? AND product_id = ?', [$rid, $pid])) {
        $pid = 0;
    }
    $seen = is_array($_SESSION['reel_seen'] ?? null) ? $_SESSION['reel_seen'] : [];
    $key = $type . ':' . $rid . ($type === 'view' || $type === 'share' ? '' : ':' . $pid);
    if (isset($seen[$key]) && ($type === 'view' || $seen[$key] > time() - 20)) {
        return ['recorded' => false];   // repeat view in this session, or a double tap
    }
    $seen[$key] = time();
    $_SESSION['reel_seen'] = array_slice($seen, -300, null, true);
    if ($type === 'add_to_cart') {
        if (!$pid) {
            throw new ApiError('That product is not linked to this reel.', 422);
        }
        Reels::rememberCart($rid, $pid);
    }
    Reels::record($rid, $type, $pid ?: null);
    return ['recorded' => true];
}

function reels_comments(string $id): array
{
    $r = reels_find($id);
    $mode = Reels::design()['comments'];
    if ($mode === 'off') {
        return ['enabled' => false, 'items' => [], 'total' => 0];
    }
    $vid = Reels::visitor();
    $rows = db_all('SELECT id, name, body, status, created_at, visitor FROM reel_comments WHERE reel_id = ? AND (status = "approved" OR (status = "pending" AND visitor = ? AND ? <> "")) ORDER BY id DESC LIMIT 60', [$r['id'], $vid, $vid]);
    return [
        'enabled' => true,
        'moderated' => $mode === 'approve',
        'total' => (int) db_val('SELECT COUNT(*) FROM reel_comments WHERE reel_id = ? AND status = "approved"', [$r['id']]),
        'items' => array_map(fn($c) => ['id' => (int) $c['id'], 'name' => $c['name'], 'body' => $c['body'], 'pending' => $c['status'] === 'pending', 'mine' => $vid !== '' && $c['visitor'] === $vid, 'created_at' => date('c', strtotime($c['created_at']))], $rows),
    ];
}

function reels_comment_create(string $id): array
{
    $r = reels_find($id);
    $mode = Reels::design()['comments'];
    if ($mode === 'off') {
        throw new ApiError('Comments are turned off.', 403);
    }
    rate_limit('reel_comment', 5, 600);
    $customer = current_customer();
    $name = $customer ? trim(explode(' ', trim((string) $customer['name']))[0]) : trim(preg_replace('/\s+/u', ' ', strip_tags(str_input('name'))));
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags(str_input('body'))));
    $errors = [];
    if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
        $errors['name'] = 'Please enter your name (2 to 40 characters).';
    }
    if ($text === '' || mb_strlen($text) > 300) {
        $errors['body'] = $text === '' ? 'Write a comment first.' : 'Keep comments under 300 characters.';
    } elseif (preg_match('#https?://|www\.|\.(com|in|net|org)\b#i', $text)) {
        $errors['body'] = 'Links are not allowed in comments.';
    }
    if ($errors) {
        throw new ApiError(reset($errors), 422, $errors);
    }
    $status = $mode === 'open' ? 'approved' : 'pending';
    $cid = db_insert('reel_comments', ['reel_id' => $r['id'], 'customer_id' => $customer['id'] ?? null, 'name' => $name, 'body' => $text, 'status' => $status, 'visitor' => Reels::visitor(true), 'ip' => client_ip(), 'created_at' => now()]);
    return [
        'comment' => ['id' => $cid, 'name' => $name, 'body' => $text, 'pending' => $status === 'pending', 'mine' => true, 'created_at' => date('c')],
        'message' => $status === 'pending' ? 'Thanks! Your comment will appear once it is approved.' : 'Comment posted.',
    ];
}
