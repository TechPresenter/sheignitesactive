<?php
declare(strict_types=1);

/** Blog (journal) and FAQ endpoints. */

function blog_card(array $p): array
{
    $words = str_word_count(strip_tags((string) ($p['body'] ?? '')));
    return [
        'id'           => (int) $p['id'],
        'title'        => $p['title'],
        'slug'         => $p['slug'],
        'excerpt'      => $p['excerpt'],
        'cover'        => media_url($p['cover'] ?? null, 1200),
        'cover_alt'    => ($p['cover_alt'] ?? '') ?: $p['title'],
        'category'     => ($p['category'] ?? '') ?: null,
        'featured'     => (bool) (int) ($p['featured'] ?? 0),
        'author'       => $p['author'] ?: 'SHE IGNITES',
        'tags'         => array_values(array_filter(array_map('trim', explode(',', (string) $p['tags'])))),
        'published_at' => $p['published_at'],
        'read_minutes' => max(1, (int) ceil($words / 200)),
    ];
}

function blog_index(): array
{
    $where = "status = 'published' AND published_at <= NOW()";
    $params = [];
    if (($tag = trim((string) ($_GET['tag'] ?? ''))) !== '') {
        $where .= ' AND FIND_IN_SET(?, REPLACE(tags, ", ", ","))';
        $params[] = $tag;
    }
    if (($cat = trim((string) ($_GET['category'] ?? ''))) !== '') {
        $where .= ' AND category = ?';
        $params[] = $cat;
    }
    if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') {
        $where .= ' AND (title LIKE ? OR excerpt LIKE ? OR tags LIKE ? OR body LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per = 9;
    $total = (int) db_val("SELECT COUNT(*) FROM blog_posts WHERE $where", $params);
    $rows = db_all("SELECT * FROM blog_posts WHERE $where ORDER BY published_at DESC, id DESC LIMIT $per OFFSET " . (($page - 1) * $per), $params);
    $tags = [];
    foreach (db_all("SELECT tags FROM blog_posts WHERE status = 'published' AND published_at <= NOW()") as $r) {
        foreach (array_filter(array_map('trim', explode(',', (string) $r['tags']))) as $t) {
            $tags[$t] = ($tags[$t] ?? 0) + 1;
        }
    }
    arsort($tags);
    $live = "status = 'published' AND published_at <= NOW()";
    $categories = array_map(fn($r) => ['name' => $r['category'], 'count' => (int) $r['n']], db_all("SELECT category, COUNT(*) AS n FROM blog_posts WHERE $live AND category IS NOT NULL AND category <> '' GROUP BY category ORDER BY n DESC, category"));
    $featured = array_map('blog_card', db_all("SELECT * FROM blog_posts WHERE $live ORDER BY featured DESC, published_at DESC LIMIT 3"));
    $popular = array_map('blog_card', db_all("SELECT * FROM blog_posts WHERE $live ORDER BY views DESC, published_at DESC LIMIT 4"));
    return ['posts' => array_map('blog_card', $rows), 'page' => $page, 'pages' => (int) ceil($total / $per), 'total' => $total, 'tags' => array_keys($tags),
        'categories' => $categories, 'featured' => $featured, 'popular' => $popular];
}

function blog_show(string $slug): array
{
    $p = db_row("SELECT * FROM blog_posts WHERE slug = ? AND status = 'published' AND published_at <= NOW()", [$slug]);
    if (!$p) {
        throw new ApiError('Article not found.', 404);
    }
    dbq('UPDATE blog_posts SET views = views + 1 WHERE id = ?', [$p['id']]);
    $related = db_all("SELECT * FROM blog_posts WHERE status = 'published' AND published_at <= NOW() AND id <> ? ORDER BY (category <=> ?) DESC, published_at DESC LIMIT 3", [$p['id'], $p['category']]);
    $prev = db_row("SELECT title, slug FROM blog_posts WHERE status = 'published' AND published_at <= NOW() AND published_at < ? ORDER BY published_at DESC LIMIT 1", [$p['published_at']]);
    $next = db_row("SELECT title, slug FROM blog_posts WHERE status = 'published' AND published_at <= NOW() AND published_at > ? ORDER BY published_at ASC LIMIT 1", [$p['published_at']]);
    return blog_card($p) + ['body' => (string) $p['body'], 'related' => array_map('blog_card', $related), 'prev' => $prev, 'next' => $next];
}

/** Mini-markup used for FAQ and chat answers: **bold**, new lines, bullets, links and site paths. */
function rich_text_html(string $text): string
{
    $base = rtrim((string) cfg('app.base_path', '/'), '/');
    $html = e(trim($text));
    $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
    $html = preg_replace_callback('~(https?://[^\s<]+)~', fn($m) => '<a href="' . $m[1] . '" target="_blank" rel="noopener">' . $m[1] . '</a>', $html);
    $html = preg_replace_callback('~(?<![\w/">])(/(?:shop|pages|track|contact|about|blog|faqs|account|cart)[\w\-/?=&%.]*)~', fn($m) => '<a href="' . $base . $m[1] . '">' . $m[1] . '</a>', $html);
    return nl2br($html);
}

function faqs_index(): array
{
    $rows = db_all("SELECT id, question, answer, COALESCE(NULLIF(category, ''), 'General') AS category FROM chat_faqs WHERE active = 1 AND show_public = 1 ORDER BY FIELD(category, 'Orders & shipping', 'Returns & exchange', 'Payments', 'Sizing & fit', 'Products & care', 'General'), sort, id");
    $groups = [];
    foreach ($rows as $r) {
        $groups[$r['category']][] = ['id' => (int) $r['id'], 'question' => $r['question'], 'answer' => $r['answer'], 'answer_html' => rich_text_html((string) $r['answer'])];
    }
    $out = [];
    foreach ($groups as $category => $items) {
        $out[] = ['category' => $category, 'items' => $items];
    }
    return ['groups' => $out];
}

/** Data for the HTML sitemap page (/sitemap). Paths are storefront router paths. */
function sitemap_index(): array
{
    $sections = [];
    $sections[] = ['title' => tr('Main pages', 'मुख्य पेज'), 'links' => [
        ['label' => tr('Home', 'होम'), 'path' => '/'], ['label' => tr('Shop all', 'सभी प्रोडक्ट'), 'path' => '/shop'],
        ['label' => tr('New arrivals', 'नए प्रोडक्ट'), 'path' => '/shop?new=1'], ['label' => tr('Best sellers', 'बेस्ट सेलर'), 'path' => '/shop?best=1'],
        ['label' => tr('Offers', 'ऑफ़र'), 'path' => '/shop?sale=1'], ['label' => tr('About us', 'हमारे बारे में'), 'path' => '/about'],
        ['label' => tr('Contact us', 'संपर्क करें'), 'path' => '/contact'], ['label' => tr('Blog', 'ब्लॉग'), 'path' => '/blog'],
        ['label' => tr('FAQs', 'सवाल-जवाब'), 'path' => '/faqs'], ['label' => tr('Size guide', 'साइज़ गाइड'), 'path' => '/size-guide'],
        ['label' => tr('Track order', 'ऑर्डर ट्रैक करें'), 'path' => '/track'],
    ]];
    $sections[] = ['title' => tr('Shop by category', 'कैटेगरी'), 'links' => array_map(
        fn($c) => ['label' => tr((string) $c['name'], $c['name_hi']), 'path' => '/shop/' . $c['slug']],
        db_all('SELECT name, name_hi, slug FROM categories WHERE active = 1 ORDER BY sort, name')
    )];
    $sections[] = ['title' => tr('Products', 'प्रोडक्ट'), 'links' => array_map(
        fn($p) => ['label' => $p['name'], 'path' => '/product/' . $p['slug']],
        db_all('SELECT name, slug FROM products WHERE active = 1 ORDER BY name LIMIT 500')
    )];
    $posts = db_all("SELECT title, slug FROM blog_posts WHERE status = 'published' AND published_at <= NOW() ORDER BY published_at DESC LIMIT 200");
    if ($posts) {
        $sections[] = ['title' => tr('Journal', 'ब्लॉग लेख'), 'links' => array_map(fn($p) => ['label' => $p['title'], 'path' => '/blog/' . $p['slug']], $posts)];
    }
    $sections[] = ['title' => tr('Policies', 'नीतियाँ'), 'links' => array_map(
        fn($p) => ['label' => $p['title'], 'path' => '/pages/' . $p['slug']],
        db_all('SELECT title, slug FROM pages WHERE active = 1 ORDER BY sort, title')
    )];
    $sections[] = ['title' => tr('My account', 'मेरा अकाउंट'), 'links' => [
        ['label' => tr('Sign in / Register', 'साइन इन / रजिस्टर'), 'path' => '/account'], ['label' => tr('My orders', 'मेरे ऑर्डर'), 'path' => '/account/orders'],
        ['label' => tr('Wishlist', 'विशलिस्ट'), 'path' => '/wishlist'], ['label' => tr('Bag', 'बैग'), 'path' => '/cart'],
    ]];
    return ['sections' => $sections, 'xml' => rtrim((string) cfg('app.base_path', '/'), '/') . '/sitemap.xml'];
}
/** Size chart and measuring guide, edited in Admin → Product design → Size guide. */
function size_guide(): array
{
    return Design::sizeGuide();
}
