<?php
declare(strict_types=1);

/**
 * Brings an installed store up to date when new files are uploaded, for hosts without a shell.
 * admin/includes/init.php calls runIfNeeded() for a signed-in admin. Each version runs once; every step can be
 * repeated safely, and until it has run the storefront simply does without the new columns (see ready()).
 */
final class Upgrade
{
    public const VERSION = 14;

    /** Settings added by this version. Written only when the store has no value yet. */
    private const DEFAULTS = [
        'processing_days' => '1–2', 'delivery_days' => '3–7', 'free_shipping_min' => '1999', 'return_window_days' => '7', 'international_enabled' => '0',
        'express_fee' => '0', 'express_days' => '', 'special_handling_fee' => '0', 'return_shipping_fee' => '0', 'refund_days' => '5–7', 'credit_note_seq' => '0',
    ];

    /** md5 of every policy text this store has shipped with before. A page is replaced only while it still matches one of them. */
    private const OLD_POLICY_TEXT = [
        'privacy-policy' => ['44ee28f39ad6ffc5e5bc297e1b359589', 'bbb568a3a6b3b37b056223960d5dc621'],
        'return-exchange-refund-policy' => ['d25844b4d713cec71731b4052559f76f'],
        'shipping-delivery-policy' => ['b3442be32de7f3cd289363ccfae4f048'],
        'cancellation-policy' => ['a97cf7f50514889c1e4629ffa6304e0b'],
        'product-quality-warranty-policy' => ['4cd425ba70dff76120b3dbd6f3a76aac'],
        'terms-conditions' => ['0755d5b8c6087901a8929a5e396176b4'],
    ];

    /** True once the tables and columns of this version exist. */
    public static function ready(): bool
    {
        return (int) Settings::get('schema_version', 0) >= self::VERSION;
    }

    /** SQL for every delivery-related charge on an order, usable before and after the upgrade. */
    public static function feesSql(string $t = 'o'): string
    {
        return "$t.shipping_fee + $t.cod_fee" . (self::ready() ? " + $t.express_fee + $t.handling_fee" : '');
    }

    public static function runIfNeeded(): void
    {
        if (self::ready()) {
            return;
        }
        try {
            if ((int) db_val("SELECT GET_LOCK('si_upgrade', 15)") !== 1) {
                return;
            }
            try {
                // another request may have finished it while this one waited for the lock
                if ((int) db_val("SELECT `value` FROM settings WHERE `key` = 'schema_version'") < self::VERSION) {
                    self::run();
                }
            } finally {
                db_val("SELECT RELEASE_LOCK('si_upgrade')");
            }
        } catch (Throwable $e) {
            error_log('[upgrade] ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        }
    }

    public static function run(): void
    {
        self::schema(dirname(__DIR__) . '/database/migrations_014.sql');
        foreach (self::DEFAULTS as $k => $v) {
            if (db_val('SELECT 1 FROM settings WHERE `key` = ? AND `value` IS NOT NULL', [$k]) === null) {
                Settings::set($k, $v);
            }
        }
        if (Settings::get('credit_note_prefix') === null) {
            Settings::set('credit_note_prefix', self::creditPrefix());
        }
        $pages = self::policies();
        $refunds = self::refunds();
        Settings::set('schema_version', (string) self::VERSION);
        audit('store_upgraded', 'system', (string) self::VERSION, ['policies' => $pages, 'refunds_added' => $refunds]);
    }

    /** Run a migration file statement by statement. Columns that exist already are skipped (also on MySQL, which has no ADD COLUMN IF NOT EXISTS). */
    private static function schema(string $file): void
    {
        $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents($file));
        foreach (array_filter(array_map('trim', explode(';', (string) $sql))) as $q) {
            if (preg_match('/^ALTER TABLE (\w+) ADD COLUMN IF NOT EXISTS (\w+)/', $q, $m)) {
                if (db_val('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$m[1], $m[2]])) {
                    continue;
                }
                $q = str_replace(' IF NOT EXISTS', '', $q);
            }
            db()->exec($q);
        }
    }

    /** "SI/26-27/" becomes "CN/26-27/": the credit notes have their own series for the same financial year. */
    private static function creditPrefix(): string
    {
        $year = date('n') >= 4 ? date('y') . '-' . (date('y') + 1) : (date('y') - 1) . '-' . date('y');
        return preg_match('~(\d{2}-\d{2})~', (string) Settings::get('invoice_prefix', ''), $m) ? 'CN/' . $m[1] . '/' : 'CN/' . $year . '/';
    }

    /** Put the current policy texts in place. Returns what happened to each page. */
    private static function policies(): array
    {
        $pages = [];
        require dirname(__DIR__) . '/database/pages_seed.php';
        $today = date('Y-m-d');
        $out = [];
        foreach ($pages as $i => [$slug, $title, $body]) {
            $p = db_row('SELECT * FROM pages WHERE slug = ?', [$slug]);
            if (!$p) {
                db_insert('pages', ['slug' => $slug, 'title' => $title, 'body' => $body, 'show_footer' => 1, 'sort' => $i + 1, 'active' => 1, 'effective_from' => $today, 'version' => 1, 'updated_at' => now()]);
                $out[$slug] = 'added';
                continue;
            }
            if (self::hash((string) $p['body']) === self::hash($body)) {
                $out[$slug] = 'current';
            } elseif (in_array(self::hash((string) $p['body']), self::OLD_POLICY_TEXT[$slug] ?? [], true)) {
                self::archive(['effective_from' => $p['effective_from'] ?: self::statedDate($p)] + $p, 'Store update');
                db_update('pages', ['body' => $body, 'version' => (int) $p['version'] + 1, 'effective_from' => $today, 'updated_at' => now()], 'id = ?', [$p['id']]);
                $out[$slug] = 'updated';
                continue;
            } else {
                $out[$slug] = 'kept';   // edited by the store: never overwritten
            }
            if (!$p['effective_from']) {
                db_update('pages', ['effective_from' => self::statedDate($p)], 'id = ?', [$p['id']]);
            }
        }
        Settings::set('policy_update', (string) json_encode(['version' => self::VERSION, 'pages' => $out]));
        return $out;
    }

    private static function hash(string $body): string
    {
        return md5(str_replace("\r\n", "\n", trim($body)));
    }

    /** The date written in the text ("Effective date: 14 December 2026"), else the day the page was last saved. */
    private static function statedDate(array $p): string
    {
        $t = preg_match('/Effective (?:date|from):?\s*(\d{1,2} [A-Za-z]+ \d{4})/', strip_tags((string) $p['body']), $m) ? strtotime($m[1]) : false;
        return date('Y-m-d', $t ?: strtotime((string) ($p['updated_at'] ?: 'now')));
    }

    /** Keep the text a page has now, before it is replaced. */
    public static function archive(array $page, string $by): void
    {
        db_insert('page_versions', [
            'page_id' => $page['id'], 'slug' => $page['slug'], 'version' => (int) $page['version'], 'title' => $page['title'], 'body' => $page['body'],
            'effective_from' => $page['effective_from'] ?: null, 'replaced_by' => mb_substr($by, 0, 120), 'replaced_at' => now(),
        ]);
    }

    /** Orders cancelled after payment, and refunds recorded the old way on the order, get their row in Refunds. */
    private static function refunds(): int
    {
        $n = 0;
        foreach (db_all("SELECT o.* FROM orders o LEFT JOIN refunds r ON r.order_id = o.id WHERE r.id IS NULL AND ((o.status = 'cancelled' AND o.payment_status = 'paid') OR (o.payment_status = 'refunded' AND o.refund_amount > 0))") as $o) {
            $done = $o['payment_status'] === 'refunded';
            db_insert('refunds', [
                'refund_no' => Refunds::number(), 'order_id' => $o['id'], 'kind' => $o['status'] === 'cancelled' ? 'cancellation' : 'other',
                'amount' => $done ? $o['refund_amount'] : $o['total'], 'method' => 'original', 'status' => $done ? 'done' : 'pending',
                'gateway_ref' => $done ? db_val("SELECT gateway_ref FROM payment_transactions WHERE order_id = ? AND event = 'refund_recorded' ORDER BY id DESC LIMIT 1", [$o['id']]) : null,
                'created_at' => $o['cancelled_at'] ?: ($o['refunded_at'] ?: now()), 'done_at' => $done ? $o['refunded_at'] : null,
            ]);
            $n++;
        }
        return $n;
    }
}
