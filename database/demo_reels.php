<?php
/**
 * Sample reels for previewing the "Shop by Reels" section: short slow-zoom clips made from the store's
 * own product photos. Needs ffmpeg on the PATH (developer machines only; not required on the server).
 *   php database/demo_reels.php            create
 *   php database/demo_reels.php --purge    remove
 */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}
$up = rtrim((string) cfg('uploads.dir'), '/\\');
foreach (db_all('SELECT id, video, poster FROM reels WHERE is_demo = 1') as $r) {
    Reels::deleteFile($r['video']);
    Reels::deleteFile($r['poster']);
    foreach (['reel_products', 'reel_likes', 'reel_comments', 'reel_events'] as $t) {
        dbq("DELETE FROM $t WHERE reel_id = ?", [$r['id']]);
    }
    dbq('DELETE FROM reels WHERE id = ?', [$r['id']]);
}
if (in_array('--purge', $argv, true)) {
    exit("Sample reels removed.\n");
}
$photos = db_all('SELECT pi.path, pi.product_id, p.name FROM product_images pi JOIN products p ON p.id = pi.product_id WHERE p.active = 1 AND pi.path NOT LIKE "%.svg" ORDER BY pi.product_id, pi.sort, pi.id LIMIT 6');
if (!$photos) {
    exit("No product photos found to build sample reels from.\n");
}
@mkdir("$up/reels", 0775, true);
$others = array_map('intval', array_column(db_all('SELECT id FROM products WHERE active = 1 ORDER BY best_seller DESC, sold DESC LIMIT 8'), 'id'));
$moves = [
    "zoompan=z='min(zoom+0.0007,1.14)':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)'",
    "zoompan=z='if(eq(on,1),1.14,max(zoom-0.0007,1.0))':x='iw/2-(iw/zoom/2)':y='ih/2-(ih/zoom/2)'",
    "zoompan=z='1.12':x='iw/2-(iw/zoom/2)':y='(ih-ih/zoom)*on/180'",
    "zoompan=z='1.12':x='iw/2-(iw/zoom/2)':y='(ih-ih/zoom)*(1-on/180)'",
];
foreach ($photos as $i => $ph) {
    $src = "$up/{$ph['path']}";
    $video = 'reels/sample-' . ($i + 1) . '.mp4';
    $poster = 'reels/sample-' . ($i + 1) . '.jpg';
    $fit = 'scale=1440:2560:force_original_aspect_ratio=increase,crop=1440:2560';
    $cmd = sprintf('ffmpeg -y -loglevel error -loop 1 -i %s -vf "%s,%s:d=180:s=720x1280:fps=30" -t 6 -c:v libx264 -preset medium -crf 24 -pix_fmt yuv420p -movflags +faststart -an %s',
        escapeshellarg($src), $fit, $moves[$i % count($moves)], escapeshellarg("$up/$video"));
    exec($cmd, $out, $code);
    exec(sprintf('ffmpeg -y -loglevel error -i %s -vf "scale=720:1280:force_original_aspect_ratio=increase,crop=720:1280" -frames:v 1 -q:v 3 %s', escapeshellarg($src), escapeshellarg("$up/$poster")));
    if ($code !== 0 || !is_file("$up/$video")) {
        echo "ffmpeg failed for {$ph['path']} (is ffmpeg installed?)\n";
        continue;
    }
    $id = db_insert('reels', ['title' => 'Sample reel ' . ($i + 1), 'caption' => 'Sample reel made from a product photo. Replace it with your own video.', 'video' => $video, 'poster' => $poster,
        'duration' => 6, 'active' => 1, 'is_demo' => 1, 'sort' => $i * 10, 'created_at' => now()]);
    $link = array_values(array_unique(array_merge([(int) $ph['product_id']], array_slice(array_values(array_diff($others, [(int) $ph['product_id']])), $i % 4, 2))));
    foreach ($link as $k => $pid) {
        dbq('INSERT INTO reel_products (reel_id, product_id, sort) VALUES (?, ?, ?)', [$id, $pid, $k]);
    }
    echo "reel #$id  $video  " . round(filesize("$up/$video") / 1024) . " KB  products: " . implode(',', $link) . "\n";
}
