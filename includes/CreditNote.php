<?php
declare(strict_types=1);

require_once __DIR__ . '/Invoice.php';

/**
 * GST credit note: issued once for every refund paid against a tax invoice, numbered in its own gapless series.
 * The figures are stored as they were on the day, so a later change to the order or the settings never alters one.
 */
final class CreditNote
{
    /** Issue the note for a finished refund. Call inside the transaction that marks it done, so a number is never lost. */
    public static function issue(array $refund): ?array
    {
        $o = db_row('SELECT * FROM orders WHERE id = ?', [$refund['order_id']]);
        if (!$o || !$o['invoice_no'] || db_val('SELECT 1 FROM credit_notes WHERE refund_id = ?', [$refund['id']])) {
            return null;
        }
        $d = self::figures($o, $refund);
        dbq("UPDATE settings SET `value` = CAST(`value` AS UNSIGNED) + 1 WHERE `key` = 'credit_note_seq'");
        $seq = (int) db_val("SELECT `value` FROM settings WHERE `key` = 'credit_note_seq'");
        $no = (db_val("SELECT `value` FROM settings WHERE `key` = 'credit_note_prefix'") ?: 'CN/') . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
        $invoiceDate = (string) ($o['paid_at'] ?: $o['created_at']);      // the date printed on the invoice
        $d['number'] = $no;
        $d['meta'] = [['Credit note', $no], ['Invoice no', (string) $o['invoice_no']], ['Date', date('d M Y')]];
        $d['file'] = 'Credit-note-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $no) . '.pdf';
        [$cgst, $sgst] = $d['inter'] ? [0.0, 0.0] : Invoice::halves($d['tax']);
        $id = db_insert('credit_notes', [
            'note_no' => $no, 'seq' => $seq, 'order_id' => $o['id'], 'order_no' => $o['order_no'], 'refund_id' => $refund['id'], 'return_id' => $refund['return_id'],
            'invoice_no' => $o['invoice_no'], 'invoice_date' => $invoiceDate, 'customer' => $o['name'], 'place_of_supply' => (string) ($o['place_of_supply'] ?: $o['state']),
            'inter_state' => (int) $d['inter'], 'taxable' => round($d['taxable'], 2),
            'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $d['inter'] ? round($d['tax'], 2) : 0,
            'charges' => round(array_sum(array_column($d['charges'], 1)) + array_sum(array_column($d['notes'], 1)), 2),
            'total' => $refund['amount'], 'reason' => mb_substr($d['reason'], 0, 190), 'snapshot' => json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
        return self::find($id);
    }

    public static function find(int $id): ?array
    {
        return db_row('SELECT * FROM credit_notes WHERE id = ?', [$id]);
    }

    public static function data(array $note): array
    {
        return json_decode((string) $note['snapshot'], true, 512, JSON_THROW_ON_ERROR);
    }

    public static function render(array $note): string
    {
        return Invoice::html(self::data($note));
    }

    public static function download(array $note): never
    {
        Invoice::send(self::data($note));
    }

    /**
     * The same figures as the invoice, for the part being refunded: the accepted units of a return, or an even share
     * of every line when the refund is not tied to particular items (a cancellation is the whole invoice).
     */
    private static function figures(array $o, array $r): array
    {
        $items = Orders::items((int) $o['id']);
        $full = Invoice::data($o, $items);
        $ret = $r['return_id'] ? db_row('SELECT * FROM return_requests WHERE id = ?', [$r['return_id']]) : null;
        $lines = $charges = $notes = [];
        if ($ret) {
            $back = array_column(db_all('SELECT * FROM return_items WHERE return_id = ?', [$ret['id']]), null, 'order_item_id');
            foreach ($items as $i => $it) {
                $ri = $back[$it['id']] ?? null;
                if ($ri && (int) $ri['accepted_qty'] > 0) {
                    $lines[] = self::line($full['lines'][$i], (float) $ri['refund_amount'], (int) $ri['accepted_qty']);
                }
            }
            if ((float) $ret['refund_charges'] > 0) {
                $charges = array_values(array_filter(Invoice::charges($o), fn($c) => $c[1] > 0));
            }
            if ((float) $ret['return_shipping'] > 0) {
                $notes[] = ['Less: return shipping', -(float) $ret['return_shipping']];
            }
        } else {
            $share = (float) $o['total'] > 0 ? min(1, (float) $r['amount'] / (float) $o['total']) : 1;
            foreach ($full['lines'] as $l) {
                $lines[] = self::line($l, $l['gross'] * $share, $l['qty']);
            }
            foreach (Invoice::charges($o) as [$label, $amount]) {
                if ($amount > 0) {
                    $charges[] = [$label, $amount * $share];
                }
            }
        }
        foreach ($lines as $i => $l) {
            $lines[$i]['n'] = $i + 1;
        }
        // An earlier part refund can leave less than the items' value: show the difference instead of hiding it.
        $diff = round((float) $r['amount'] - array_sum(array_column($lines, 'gross')) - array_sum(array_column($charges, 1)) - array_sum(array_column($notes, 1)), 2);
        if (abs($diff) >= 0.02) {
            $notes[] = [$diff < 0 ? 'Less: refunded earlier' : 'Adjustment', $diff];
        }
        $reason = $ret ? Returns::reason($ret['reason']) : ($r['kind'] === 'cancellation' ? 'Order cancelled' : ((string) $r['note'] ?: 'Refund'));
        $qty = array_sum(array_column($lines, 'qty'));
        $cards = $full['cards'];
        $cards[0][0] = 'Credited to';
        $cards[1] = ['Refund', Refunds::METHODS[$r['method']] ?? 'Refund', ['Ref: ' . $r['gateway_ref'], 'Reason: ' . $reason]];
        $cards[2][2] = ['Place of supply', 'Tax: ' . ($full['inter'] ? 'IGST' : 'CGST + SGST'), 'Order ' . $o['order_no'] . ' · ' . $qty . ' unit' . ($qty === 1 ? '' : 's')];
        return array_merge($full, [
            'title' => 'CREDIT NOTE', 'status' => 'REFUNDED', 'status_color' => [47, 143, 91], 'cards' => $cards, 'lines' => $lines,
            'taxable' => array_sum(array_column($lines, 'taxable')), 'tax' => array_sum(array_column($lines, 'tax')),
            'charges' => $charges, 'notes' => $notes, 'total_label' => 'Total credited', 'total' => (float) $r['amount'], 'words' => Invoice::words((float) $r['amount']),
            'reason' => $reason, 'foot_title' => 'Credit note against invoice ' . $o['invoice_no'],
            'foot' => 'This credit note reduces the value of the invoice above. It is computer-generated and does not need a signature.',
        ]);
    }

    /** One invoice line re-stated for $gross rupees and $qty units, keeping its own tax share. */
    private static function line(array $l, float $gross, int $qty): array
    {
        $tax = $l['gross'] > 0 ? round($l['tax'] * $gross / $l['gross'], 2) : 0.0;
        return ['qty' => $qty, 'rate' => ($gross - $tax) / max(1, $qty), 'taxable' => $gross - $tax, 'tax' => $tax, 'gross' => $gross] + $l;
    }
}
