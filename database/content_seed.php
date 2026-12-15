<?php
/**
 * Starter journal articles and FAQs. Safe to run more than once (existing slugs and questions are skipped).
 *   php database/content_seed.php        (also included by seed.php on a fresh install)
 */
declare(strict_types=1);
if (!function_exists('db')) {
    if (PHP_SAPI !== 'cli') { exit('CLI only'); }
    require __DIR__ . '/../includes/bootstrap.php';
}

/* ---------- Journal ---------- */
$posts = [
    [
        'How to find your size in leggings and sports bras', 'find-your-activewear-size', 'Fit guide',
        'Three measurements, two minutes and no guesswork: how to pick the size that stays put through every squat and stretch.',
        'products/halter-set-2.jpg',
        '<p>The right size is the difference between activewear you forget you are wearing and activewear you keep adjusting. You only need a soft measuring tape and two minutes.</p>
<h2>Take three measurements</h2>
<ul><li><strong>Bust</strong> — around the fullest part, tape level across the back.</li><li><strong>Waist</strong> — the narrowest part of your torso, usually just above the navel.</li><li><strong>Hip</strong> — around the fullest part of your seat, feet together.</li></ul>
<p>Measure over light clothing or underwear, breathe out normally and keep the tape snug, not tight.</p>
<h2>Match them to the chart</h2>
<ul><li><strong>XS</strong> — bust 30–32, waist 24–26, hip 33–35 inches</li><li><strong>S</strong> — bust 32–34, waist 26–28, hip 35–37 inches</li><li><strong>M</strong> — bust 34–36, waist 28–30, hip 37–39 inches</li><li><strong>L</strong> — bust 36–38, waist 30–33, hip 39–42 inches</li><li><strong>XL</strong> — bust 38–41, waist 33–36, hip 42–45 inches</li></ul>
<h2>If you are between two sizes</h2>
<p>For leggings and shorts, choose by your <strong>hip</strong> measurement. Go down a size if you like firm compression for training, and up a size for an easier fit for yoga, travel and lounging. For sports bras, choose by your <strong>bust</strong>; if you prefer more coverage for high-impact sessions, take the larger size.</p>
<h2>A quick fit check at home</h2>
<ul><li>Do a deep squat in front of a mirror in good light. The fabric should stay opaque and the waistband should not roll.</li><li>Raise your arms overhead. A bra band that rides up is too loose.</li><li>Nothing should dig in or leave deep marks after ten minutes.</li></ul>
<p>Still unsure? Use the size guide on any product page, or ask our assistant. And if the size is not right, exchanges are open for 7 days from delivery — keep the tags on until you are sure.</p>
<p><a href="/shop/leggings">Shop leggings</a> · <a href="/shop/sports-bras">Shop sports bras</a></p>',
    ],
    [
        'How to wash activewear so it lasts', 'how-to-wash-activewear', 'Care',
        'Stretch, colour and that soft brushed feel all depend on how you wash. Six simple habits that keep your pieces looking new.',
        'products/halter-set-4.jpg',
        '<p>Performance fabrics are built to stretch, wick sweat and recover their shape. Heat, harsh detergent and rough cycles are what wear them out early. These habits make a real difference.</p>
<h2>1. Wash soon, wash cold</h2>
<p>Do not leave damp kit in a gym bag. Rinse or wash it the same day in <strong>cold water</strong>. Hot water breaks down the elastic fibres that give leggings their stretch.</p>
<h2>2. Turn pieces inside out</h2>
<p>Sweat and body oils sit on the inside. Turning garments inside out cleans them better and protects the outer surface from pilling.</p>
<h2>3. Use less detergent, and skip fabric softener</h2>
<p>Softener coats the fibres and blocks the sweat-wicking finish. A small amount of mild liquid detergent is enough.</p>
<h2>4. Keep rough fabrics away</h2>
<p>Wash activewear with similar smooth fabrics. Zips, hooks, towels and denim cause snags and pilling. A mesh laundry bag helps for bras.</p>
<h2>5. Dry in the shade</h2>
<p>Skip the tumble dryer. Lay flat or hang in the shade; strong direct sun fades colour and weakens elastic over time.</p>
<h2>6. Never iron prints or trims</h2>
<p>If a piece is creased, hang it in a steamy bathroom. Do not iron logos, bonded hems or zips.</p>
<p>Each product page lists its own care notes under <strong>Care</strong>.</p>',
    ],
    [
        'What “squat-proof” really means', 'what-squat-proof-means', 'Fabric',
        'Opacity is not luck. It comes from knit density, fibre blend and fit. Here is what to look for before you buy leggings.',
        'products/halter-set-3.jpg',
        '<p>“Squat-proof” simply means the fabric stays opaque when it is stretched to its limit — in a deep squat, a forward fold or a lunge. Three things decide whether a pair of leggings passes.</p>
<h2>Knit density</h2>
<p>A tightly knitted fabric has less space between yarns, so it stays solid when stretched. Thin, loosely knitted fabric goes sheer the moment it is pulled.</p>
<h2>Fibre blend</h2>
<p>Nylon or polyamide blended with a generous share of spandex gives stretch <em>and</em> recovery. The fabric extends with you and returns to shape instead of thinning out.</p>
<h2>The right size</h2>
<p>Even a dense fabric turns sheer if it is over-stretched. If leggings feel very tight at the hip, they are too small — choose by your hip measurement.</p>
<h2>How to test at home</h2>
<ul><li>Stand with your back to a mirror in bright light and squat low.</li><li>Check lighter colours with extra care; they are less forgiving than dark shades.</li><li>Try them with the underwear you plan to train in.</li></ul>
<p>Our leggings and shorts are cut from dense, brushed four-way-stretch fabric chosen for exactly this test.</p>
<p><a href="/shop/leggings">See the leggings</a> · <a href="/shop/shorts">See the shorts</a></p>',
    ],
];
$added = 0;
foreach ($posts as $i => [$title, $slug, $tag, $excerpt, $cover, $body]) {
    if (db_val('SELECT id FROM blog_posts WHERE slug = ?', [$slug])) {
        continue;
    }
    db_insert('blog_posts', [
        'title' => $title, 'slug' => $slug, 'excerpt' => $excerpt, 'body' => $body, 'cover' => is_file(dirname(__DIR__) . '/uploads/' . $cover) ? $cover : null,
        'author' => 'Team SHE IGNITES', 'tags' => $tag, 'status' => 'published', 'published_at' => date('Y-m-d H:i:s', time() - ($i * 5 + 2) * 86400),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $added++;
}
echo "Journal articles added: $added\n";

/* ---------- FAQs (also used by the chat assistant) ---------- */
$days = (string) Settings::get('return_window_days', '7');
$freeMin = number_format(Settings::float('free_shipping_min', 1999));
$faqs = [
    ['Orders & shipping', 'How long does delivery take?', 'how long, delivery time, when will i get, kitne din', "Orders are dispatched in **1–2 business days** and usually delivered in **3–7 business days** after dispatch. Remote PIN codes can take a little longer. Enter your PIN code on any product page to check."],
    ['Orders & shipping', 'What are the shipping charges?', 'shipping charge, delivery charge, shipping fee, shipping cost', "Shipping is **free on prepaid orders above ₹{$freeMin}**. Below that a flat shipping fee is shown at checkout before you pay. Cash on delivery orders carry a small COD fee."],
    ['Orders & shipping', 'How do I track my order?', 'track my order, tracking link, where is my order', "Go to /track and enter your order number with the email or mobile number used on the order. Once the parcel is dispatched you also get the courier tracking details by email."],
    ['Orders & shipping', 'Do you ship outside India?', 'international, outside india, abroad, usa, uk, dubai, canada', 'We currently deliver **within India only**. International shipping is planned — subscribe to our newsletter and we will let you know when it opens.'],
    ['Returns & exchange', 'What is your return and exchange policy?', 'return policy, exchange policy', "You can request a return or exchange within **{$days} days of delivery**. Items must be unused, unwashed and have their original tags. See the full policy at /pages/return-exchange-refund-policy"],
    ['Returns & exchange', 'When will I get my refund?', 'refund time, refund kab, when refund, paisa wapas', 'Approved refunds are started within **5–7 business days** after we receive and check the item. Your bank or payment provider may take a few more days to show it.'],
    ['Returns & exchange', 'Can I cancel my order?', 'cancel my order, cancel order', 'Yes — you can cancel **before the order is dispatched** from your order page or My account → Orders. If you paid online, the refund goes back to the original payment method.'],
    ['Payments', 'Which payment methods do you accept?', 'payment methods, payment options, how to pay', 'We accept **UPI, credit and debit cards, net banking and wallets** through secure payment gateways, and **Cash on Delivery** on eligible orders.'],
    ['Payments', 'Is Cash on Delivery available?', 'cash on delivery available, cod available', 'Yes, **Cash on Delivery** is available on eligible PIN codes and order values, with a small COD fee shown at checkout.'],
    ['Payments', 'Can I get a GST invoice?', 'gst, invoice, bill, tax invoice', 'Yes — a **GST tax invoice** is issued with every order. You can download it from your order page or from Track order.'],
    ['Sizing & fit', 'How do I choose my size?', 'choose my size, what size, size kaise', 'Measure your bust, waist and hip and match them to the size guide on the product page. Our fits are true to size. Between two sizes? Go down for compression, up for comfort. Read the full guide at /blog/find-your-activewear-size'],
    ['Products & care', 'Are your leggings squat-proof?', 'squat proof, squat-proof, see through, see-through, transparent, opaque', 'Yes. Our leggings and shorts are cut from dense, brushed 4-way-stretch fabric that stays **fully opaque in a deep squat**. If you are between sizes, go with your usual size for the best coverage.'],
    ['Products & care', 'How should I wash my activewear?', 'how to wash, washing instructions, wash care', "Machine wash **cold** with like colours, inside out. No bleach or fabric softener, no tumble dry, and dry in the shade. More tips at /blog/how-to-wash-activewear"],
    ['General', 'Do you have a physical store?', 'store, shop address, showroom, outlet, dukan, visit', 'We are an online-first brand based in New Delhi. Our address is on the Contact page and you can find us on Google Maps from the footer. For try-ons we suggest ordering with our easy exchange.'],
    ['General', 'Do you take bulk or studio orders?', 'bulk, wholesale, studio order, corporate, reseller, customis, customiz, logo', 'Yes, we take **bulk and studio orders**. Share the styles, sizes and quantity through /contact and our team will reply with pricing within one business day.'],
];
$added = 0;
foreach ($faqs as $i => [$category, $question, $keywords, $answer]) {
    $existing = db_row('SELECT id FROM chat_faqs WHERE question = ?', [$question]);
    if ($existing) {
        db_update('chat_faqs', ['category' => $category, 'sort' => $i], 'id = ? AND (category IS NULL OR category = "")', [$existing['id']]);
        continue;
    }
    db_insert('chat_faqs', ['question' => $question, 'category' => $category, 'keywords' => $keywords, 'answer' => $answer, 'active' => 1, 'show_public' => 1, 'sort' => $i, 'updated_at' => now()]);
    $added++;
}
// earlier starter rows with slightly different wording
dbq("UPDATE chat_faqs SET category = 'Products & care' WHERE category IS NULL AND question LIKE '%squat%'");
dbq("UPDATE chat_faqs SET category = 'Orders & shipping' WHERE category IS NULL AND question LIKE '%outside India%'");
dbq("UPDATE chat_faqs SET category = 'Payments' WHERE category IS NULL AND question LIKE '%GST%'");
dbq("UPDATE chat_faqs SET category = 'General' WHERE category IS NULL");
dbq("DELETE f1 FROM chat_faqs f1 JOIN chat_faqs f2 ON f1.keywords = f2.keywords AND f1.id > f2.id");
echo "FAQs added: $added (total " . db_val('SELECT COUNT(*) FROM chat_faqs') . ")\n";
