<?php
declare(strict_types=1);

/** Server-side SEO for the single-page storefront: title, meta, Open Graph, JSON-LD, analytics, custom code. */
final class Seo
{
    /** @return array{title:string,description:string,image:?string,canonical:string,noindex:bool,jsonld:array,status:int} */
    public static function forPath(string $path): array
    {
        $site = rtrim((string) cfg('app.url'), '/');
        $store = (string) Settings::get('store_name', 'SHE IGNITES ACTIVE & CO');
        $brand = 'SHE IGNITES';
        $meta = [
            'title' => (string) Settings::get('seo_title', $store . ' — Activewear for women'),
            'description' => (string) Settings::get('seo_description', 'Squat-proof, buttery-soft activewear for women. Designed in New Delhi.'),
            'image' => Settings::get('og_image') ? $site . '/uploads/' . ltrim((string) Settings::get('og_image'), '/') : $site . '/uploads/brand/logo.jpg',
            'canonical' => $site . ($path === '' ? '/' : '/' . $path),
            'noindex' => false, 'jsonld' => [], 'status' => 200, 'type' => 'website',
        ];
        $seg = explode('/', $path);

        if ($path === '') {
            $meta['jsonld'][] = [
                '@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $store, 'url' => $site, 'logo' => $site . '/uploads/brand/logo.jpg',
                'address' => ['@type' => 'PostalAddress', 'streetAddress' => (string) Settings::get('store_address', ''), 'addressLocality' => 'New Delhi', 'addressRegion' => 'Delhi', 'postalCode' => '110059', 'addressCountry' => 'IN'],
                'sameAs' => array_values(array_filter(array_map(fn($k) => Settings::get($k), ['instagram_url', 'facebook_url', 'youtube_url', 'x_url', 'pinterest_url', 'linkedin_url', 'threads_url', 'telegram_url', 'snapchat_url']))),
            ];
            $meta['jsonld'][] = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $store, 'url' => $site,
                'potentialAction' => ['@type' => 'SearchAction', 'target' => $site . '/shop?q={search_term_string}', 'query-input' => 'required name=search_term_string']];
        } elseif ($seg[0] === 'product' && isset($seg[1])) {
            $p = db_row('SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM products p JOIN categories c ON c.id = p.category_id WHERE p.slug = ? AND p.active = 1', [$seg[1]]);
            if ($p) {
                $img = db_val('SELECT path FROM product_images WHERE product_id = ? ORDER BY sort, id LIMIT 1', [$p['id']]);
                $rating = db_row('SELECT ROUND(AVG(rating),1) AS avg, COUNT(*) AS n FROM reviews WHERE product_id = ? AND status = "approved"', [$p['id']]);
                $meta['title'] = ($p['meta_title'] ?: $p['name']) . ' | ' . $brand;
                $meta['description'] = mb_substr((string) ($p['meta_description'] ?: $p['short_desc'] ?: strip_tags((string) $p['description'])), 0, 300);
                $meta['image'] = $img ? $site . '/uploads/' . $img : $meta['image'];
                $meta['type'] = 'product';
                $ld = [
                    '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'sku' => $p['sku'], 'description' => $meta['description'],
                    'image' => [$meta['image']], 'brand' => ['@type' => 'Brand', 'name' => $brand], 'category' => $p['category_name'],
                    'offers' => ['@type' => 'Offer', 'url' => $meta['canonical'], 'priceCurrency' => 'INR', 'price' => number_format((float) $p['price'], 2, '.', ''),
                        'availability' => 'https://schema.org/' . ((int) $p['stock'] > 0 ? 'InStock' : 'OutOfStock'), 'itemCondition' => 'https://schema.org/NewCondition'],
                ];
                if ((int) ($rating['n'] ?? 0) > 0) {
                    $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => (string) $rating['avg'], 'reviewCount' => (int) $rating['n']];
                }
                $meta['jsonld'][] = $ld;
                $meta['jsonld'][] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $site . '/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $p['category_name'], 'item' => $site . '/shop/' . $p['category_slug']],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $p['name'], 'item' => $meta['canonical']],
                ]];
            } else {
                $meta['title'] = 'Product not found | ' . $brand;
                $meta['status'] = 404;
                $meta['noindex'] = true;
            }
        } elseif ($seg[0] === 'shop') {
            if (isset($seg[1])) {
                $c = db_row('SELECT * FROM categories WHERE slug = ? AND active = 1', [$seg[1]]);
                if ($c) {
                    $meta['title'] = ($c['meta_title'] ?: $c['name'] . ' for Women') . ' | ' . $brand;
                    $meta['description'] = (string) ($c['meta_description'] ?: ($c['description'] . ' Shop ' . $c['name'] . ' at ' . $brand . ' — free shipping above ₹' . Settings::get('free_shipping_min', '1999') . '.'));
                } else {
                    $meta['status'] = 404;
                    $meta['noindex'] = true;
                }
            } else {
                $meta['title'] = 'Shop All Activewear | ' . $brand;
                $meta['description'] = 'Browse leggings, sports bras, dresses, jumpsuits, jackets and co-ord sets from ' . $brand . '.';
            }
            if (!empty($_GET)) {
                $meta['canonical'] = $site . '/' . $path; // filtered views canonicalise to the clean URL
            }
        } elseif ($seg[0] === 'blog') {
            if (isset($seg[1])) {
                $post = db_row("SELECT * FROM blog_posts WHERE slug = ? AND status = 'published' AND published_at <= NOW()", [$seg[1]]);
                if ($post) {
                    $meta['title'] = ($post['meta_title'] ?: $post['title']) . ' | ' . $brand;
                    $meta['description'] = mb_substr((string) ($post['meta_description'] ?: $post['excerpt'] ?: strip_tags((string) $post['body'])), 0, 300);
                    $meta['image'] = $post['og_image'] ? $site . '/uploads/' . $post['og_image'] : ($post['cover'] ? $site . '/uploads/' . $post['cover'] : $meta['image']);
                    $meta['type'] = 'article';
                    if (!empty($post['canonical_url']) && filter_var($post['canonical_url'], FILTER_VALIDATE_URL)) {
                        $meta['canonical'] = $post['canonical_url'];
                    }
                    $meta['noindex'] = (bool) (int) $post['noindex'];
                    $meta['jsonld'][] = ['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post['title'], 'description' => $meta['description'], 'image' => [$meta['image']],
                        'datePublished' => date('c', strtotime((string) $post['published_at'])), 'dateModified' => date('c', strtotime((string) ($post['updated_at'] ?: $post['published_at']))),
                        'author' => ['@type' => 'Organization', 'name' => $post['author'] ?: $store], 'publisher' => ['@type' => 'Organization', 'name' => $store, 'logo' => ['@type' => 'ImageObject', 'url' => $site . '/uploads/brand/logo.jpg']],
                        'mainEntityOfPage' => $meta['canonical']];
                } else {
                    $meta['status'] = 404;
                    $meta['noindex'] = true;
                }
            } else {
                $meta['title'] = 'The SHE IGNITES Journal — Fit, fabric and movement | ' . $brand;
                $meta['description'] = 'Fit guides, fabric care and movement tips from ' . $brand . '.';
            }
        } elseif ($seg[0] === 'faqs') {
            $meta['title'] = 'Frequently Asked Questions | ' . $brand;
            $meta['description'] = 'Answers about orders, shipping, returns, payments, sizing and care at ' . $brand . '.';
            $qa = db_all('SELECT question, answer FROM chat_faqs WHERE active = 1 AND show_public = 1 ORDER BY sort, id LIMIT 40');
            if ($qa) {
                $meta['jsonld'][] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($r) => ['@type' => 'Question', 'name' => $r['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(str_replace('**', '', (string) $r['answer']))]], $qa)];
            }
        } elseif ($seg[0] === 'pages' && isset($seg[1])) {
            $pg = db_row('SELECT title FROM pages WHERE slug = ? AND active = 1', [$seg[1]]);
            if ($pg) {
                $meta['title'] = $pg['title'] . ' | ' . $brand;
                $meta['description'] = $pg['title'] . ' of ' . $store . '.';
            } else {
                $meta['status'] = 404;
                $meta['noindex'] = true;
            }
        } else {
            $static = [
                'about' => ['About Us', 'The story behind ' . $brand . ' — activewear designed in New Delhi for women who move on their own terms.'],
                'contact' => ['Contact Us', 'Get in touch with ' . $brand . ' for orders, sizing help, returns and collaborations.'],
                'track' => ['Track Your Order', 'Track your ' . $brand . ' order with your order number.'],
                'size-guide' => ['Size Guide — How to Measure for Activewear', 'Bust, waist and hip chart for sizes XS to XL, with fit tips for leggings and sports bras from ' . $brand . '.'],
                'reels' => ['Shop by Reels — Watch and Shop', 'Short videos of ' . $brand . ' activewear in motion. Watch a look, tap the product and buy it.'],
                'sitemap' => ['Sitemap', 'Every page, category, product and article on ' . $brand . ' in one place.'],
                'cart' => ['Your Bag', ''], 'checkout' => ['Checkout', ''], 'wishlist' => ['Wishlist', ''], 'account' => ['My Account', ''], 'order' => ['Order', ''],
            ];
            if (isset($static[$seg[0]])) {
                $meta['title'] = $static[$seg[0]][0] . ' | ' . $brand;
                $meta['description'] = $static[$seg[0]][1] ?: $meta['description'];
                $meta['noindex'] = in_array($seg[0], ['cart', 'checkout', 'wishlist', 'account', 'order'], true);
            } else {
                $meta['title'] = 'Page not found | ' . $brand;
                $meta['status'] = 404;
                $meta['noindex'] = true;
            }
        }
        return $meta;
    }

    public static function headTags(array $m): string
    {
        $t = [];
        $t[] = '<meta name="description" content="' . e($m['description']) . '">';
        if ($kw = Settings::get('seo_keywords')) {
            $t[] = '<meta name="keywords" content="' . e((string) $kw) . '">';
        }
        $t[] = '<link rel="canonical" href="' . e($m['canonical']) . '">';
        $t[] = '<meta name="robots" content="' . ($m['noindex'] || Settings::bool('maintenance_mode') || cfg('app.env') !== 'production' && Settings::bool('seo_block_nonprod', false) ? 'noindex, nofollow' : 'index, follow, max-image-preview:large') . '">';
        $t[] = '<meta property="og:site_name" content="' . e((string) Settings::get('store_name', 'SHE IGNITES')) . '">';
        $t[] = '<meta property="og:type" content="' . e($m['type']) . '">';
        $t[] = '<meta property="og:title" content="' . e($m['title']) . '">';
        $t[] = '<meta property="og:description" content="' . e($m['description']) . '">';
        $t[] = '<meta property="og:url" content="' . e($m['canonical']) . '">';
        if ($m['image']) {
            $t[] = '<meta property="og:image" content="' . e($m['image']) . '">';
        }
        $t[] = '<meta property="og:locale" content="en_IN">';
        $t[] = '<meta name="twitter:card" content="summary_large_image">';
        $t[] = '<meta name="twitter:title" content="' . e($m['title']) . '">';
        $t[] = '<meta name="twitter:description" content="' . e($m['description']) . '">';
        foreach ($m['jsonld'] as $ld) {
            $t[] = '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
        }
        return implode("\n    ", $t);
    }

    /**
     * Analytics scripts load unless the visitor chose essential cookies only, or the address itself carries private data
     * (order links hold the customer's email, reset links hold a token) that those services would otherwise record.
     */
    private static function trackingAllowed(): bool
    {
        if (($_COOKIE['si_consent'] ?? 'all') === 'essential') {
            return false;
        }
        foreach (['email', 'phone', 'token'] as $k) {
            if (isset($_GET[$k])) {
                return false;
            }
        }
        return true;
    }

    /** Fonts of the active storefront style. */
    public static function styleFonts(): string
    {
        return Storefront::style() === 'studio' ? '<link href="https://fonts.googleapis.com/css2?family=League+Spartan:wght@600;700;800&family=Outfit:wght@300;400;500;600;700&family=Playfair+Display:ital,wght@1,600;1,700&display=swap" rel="stylesheet">' : '';
    }

    /** Published page designs for the storefront script, and the fonts they use. */
    public static function design(): string
    {
        try {
            $json = json_encode(Builder::boot(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $out = '';
            foreach (Builder::usedFonts() as $url) {
                $out .= "\n    <link href=\"" . e($url) . '" rel="stylesheet">';
            }
            return $out . "\n    <script>window.__SI_DESIGN__=" . $json . '</script>';
        } catch (Throwable $e) {
            error_log('[designer] ' . $e->getMessage());
            return '';
        }
    }

    /** Verification tags, analytics pixels, custom CSS and the owner's custom head code. */
    public static function headCode(): string
    {
        $out = [];
        if ($fonts = self::styleFonts()) {
            $out[] = $fonts;
        }
        if ($v = Settings::get('gsc_verification')) {
            $out[] = '<meta name="google-site-verification" content="' . e((string) $v) . '">';
        }
        if ($v = Settings::get('bing_verification')) {
            $out[] = '<meta name="msvalidate.01" content="' . e((string) $v) . '">';
        }
        if ($v = Settings::get('fb_domain_verification')) {
            $out[] = '<meta name="facebook-domain-verification" content="' . e((string) $v) . '">';
        }
        $tracking = self::trackingAllowed();
        $ga = (string) Settings::get('ga4_id', '');
        $hasGtm = (bool) preg_match('/^GTM-[A-Z0-9]{4,}$/', (string) Settings::get('gtm_id', ''));
        // With Tag Manager on, Google Analytics is loaded by the container, so the direct tag is skipped (no double counting).
        if ($tracking && !$hasGtm && preg_match('/^G-[A-Z0-9]{4,}$/', $ga)) {
            $out[] = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . $ga . '"></script><script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","' . $ga . '");</script>';
        }
        $gtm = (string) Settings::get('gtm_id', '');
        if ($tracking && preg_match('/^GTM-[A-Z0-9]{4,}$/', $gtm)) {
            $out[] = "<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','" . $gtm . "');</script>";
        }
        $clarity = (string) Settings::get('clarity_id', '');
        if ($tracking && preg_match('/^[a-z0-9]{8,14}$/', $clarity)) {
            $out[] = '<script>(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script","' . $clarity . '");</script>';
        }
        $px = (string) Settings::get('meta_pixel_id', '');
        if ($tracking && preg_match('/^\d{8,20}$/', $px)) {
            $out[] = "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','" . $px . "');fbq('track','PageView');</script>";
        }
        $css = trim((string) Settings::get('custom_css', ''));
        if ($css !== '') {
            $out[] = '<style id="custom-css">' . str_replace('</style', '<\/style', $css) . '</style>';
        }
        $head = trim((string) Settings::get('custom_head', ''));
        if ($head !== '') {
            $out[] = $head;
        }
        return implode("\n    ", $out);
    }

    public static function bodyCode(): string
    {
        $out = [];
        $gtm = (string) Settings::get('gtm_id', '');
        if (self::trackingAllowed() && preg_match('/^GTM-[A-Z0-9]{4,}$/', $gtm)) {
            $out[] = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $gtm . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
        }
        $out[] = trim((string) Settings::get('custom_body', ''));
        return trim(implode("\n", $out));
    }
}
