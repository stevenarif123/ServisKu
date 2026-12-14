<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../../includes/stock-availability.php';

// Stok sebelum mutasi pertama adalah titik awal, bukan bukti penerimaan.
function reconstructStock(PDO $db, array $balances): array
{
    $result = [];
    foreach ($balances as $row) {
        $result[$row['id']] = ['inventory_id'=>$row['id'], 'opening'=>null, 'expected'=>null,
            'physical'=>$row['physical'], 'movements'=>0, 'invalid'=>0];
    }
    $rows = $db->query('SELECT inventory_id, type, quantity, stock_before, stock_after
        FROM stock_transactions ORDER BY inventory_id, id');
    while ($m = $rows->fetch(PDO::FETCH_ASSOC)) {
        $id = $m['inventory_id'];
        if (!isset($result[$id])) continue; // PRAGMA foreign_key_check menandai referensi hilang.
        $row = &$result[$id];
        $before = $m['stock_before'];
        $after = $m['stock_after'];
        $qty = $m['quantity'];
        if ($row['movements']++ === 0) $row['opening'] = $row['expected'] = $before;
        $delta = match ($m['type']) {
            'masuk','retur' => $qty,
            'keluar' => -(int)$qty,
            'adjustment' => $after < $before ? -(int)$qty : $qty,
            default => null,
        };
        if (!is_int($before) || !is_int($after) || !is_int($qty) || $qty <= 0
            || $before < 0 || $after < 0 || $before !== $row['expected']
            || $delta === null || (int)$after - (int)$before !== $delta) {
            $row['invalid']++;
        }
        $row['expected'] = (int)$row['expected'] + (int)$delta;
        unset($row);
    }
    return array_values($result);
}

/** Hanya baca salinan eksplisit. Jangan memuat bootstrap aplikasi atau mengakses lampiran. */
function inspectCopy(PDO $db): array
{
    $db->beginTransaction();
    try {
        $columns = static function (string $table) use ($db): array {
            return array_column($db->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
        };
        $all = static fn(string $sql): array => $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $result = [
            'integrity' => $db->query('PRAGMA quick_check')->fetchColumn() === 'ok',
            'foreign_key_conflicts' => count($all('PRAGMA foreign_key_check')),
            'stock' => StockAvailability::balances($db),
            'invalid_reservations' => $all("SELECT d.service_id, d.inventory_id FROM service_details d
                LEFT JOIN services s ON s.id=d.service_id LEFT JOIN inventory i ON i.id=d.inventory_id
                WHERE d.inventory_id IS NOT NULL AND
                    (s.id IS NULL OR i.id IS NULL OR d.quantity IS NULL OR d.quantity <= 0)"),
            'service_gifts_charged' => null,
            'retail_gifts_charged' => null,
            'retail_overpayments' => null,
            'journal' => null,
            'corrections' => null,
            'stock_reconstruction' => null,
            'serial_balances' => null,
            'serial_ownership' => null,
            'unverified_parts' => null,
        ];
        if (!array_diff(['id','inventory_id','quantity','stock_before','stock_after','type'], $columns('stock_transactions'))) {
            $result['stock_reconstruction'] = reconstructStock($db, $result['stock']);
        }
        if (in_array('stock_state', $columns('service_details'), true)) {
            $result['unverified_parts'] = $all("SELECT service_id, SUM(quantity) AS affected
                FROM service_details d JOIN services s ON s.id=d.service_id
                WHERE d.stock_state IS NULL AND s.payment_status <> 'lunas' AND s.status <> 'batal'
                  AND s.deleted_at IS NULL GROUP BY service_id");
            // Jumlah unit bisa seimbang meski SN dikaitkan ke nota yang salah.
            $result['serial_ownership'] = $all("SELECT n.inventory_id, COUNT(*) AS affected
                FROM serial_numbers n
                LEFT JOIN stock_events e ON e.id=(SELECT MAX(id) FROM stock_events WHERE serial_id=n.id)
                LEFT JOIN service_details d ON e.reference_type='service' AND d.id=e.detail_id
                    AND d.service_id=e.reference_id AND d.inventory_id=n.inventory_id
                    AND d.quantity=1 AND LOWER(TRIM(d.used_sn))=LOWER(TRIM(n.serial_number))
                LEFT JOIN services s ON s.id=d.service_id AND s.deleted_at IS NULL AND s.status <> 'batal'
                    AND s.payment_status <> 'lunas' AND d.stock_state=n.status
                LEFT JOIN sales_items r ON e.reference_type='sale' AND r.id=e.detail_id
                    AND r.sale_id=e.reference_id AND r.inventory_id=n.inventory_id
                    AND r.quantity=1 AND LOWER(TRIM(r.serial_number))=LOWER(TRIM(n.serial_number))
                LEFT JOIN sales_transactions t ON t.id=r.sale_id AND t.payment_status='dp' AND n.status='dipesan'
                WHERE n.status IN ('dipesan','terpasang') AND
                    (e.kind IS NOT n.status OR e.inventory_id IS NOT n.inventory_id
                     OR n.sold_service_id IS NOT NULL OR n.sold_at IS NOT NULL OR (s.id IS NULL AND t.id IS NULL))
                GROUP BY n.inventory_id");
        }
        if (in_array('has_serial', $columns('inventory'), true)
            && !array_diff(['id','inventory_id','status','serial_number'], $columns('serial_numbers'))) {
            $result['serial_balances'] = $all("SELECT i.id AS inventory_id,
                SUM(CASE WHEN n.status='tersedia' THEN 1 ELSE 0 END) AS available,
                SUM(CASE WHEN n.status='dipesan' THEN 1 ELSE 0 END) AS reserved,
                SUM(CASE WHEN n.status='terpasang' THEN 1 ELSE 0 END) AS installed,
                SUM(CASE WHEN n.status='karantina' THEN 1 ELSE 0 END) AS quarantine,
                SUM(CASE WHEN n.id IS NOT NULL AND (i.has_serial <> 1 OR n.status IS NULL OR n.status NOT IN
                    ('tersedia','dipesan','terpasang','karantina','terjual','keluar')) THEN 1 ELSE 0 END) AS invalid
                FROM inventory i LEFT JOIN serial_numbers n ON n.inventory_id=i.id
                WHERE i.has_serial=1 OR n.id IS NOT NULL GROUP BY i.id");
        }
        // Hanya periksa tabel unit yang struktur kolomnya dikenali.
        // Jangan keluarkan nomor seri, nama pelanggan, atau bukti transaksi.
        $result['serial_conflicts'] = null;
        foreach (StockAvailability::serialTables($db) as $table => $serial) {
            $result['serial_conflicts'] ??= [];
            $groups = $all("SELECT inventory_id, SUM(n) AS affected FROM (
                    SELECT inventory_id, LOWER(TRIM(COALESCE($serial,''))) AS unit, COUNT(*) AS n
                    FROM $table GROUP BY inventory_id, LOWER(TRIM(COALESCE($serial,'')))
                ) WHERE unit='' OR n>1 GROUP BY inventory_id");
            foreach ($groups as $group) $result['serial_conflicts'][] = $group;
        }
        if (in_array('is_promo_item', $columns('service_details'), true)) {
            $result['service_gifts_charged'] = $all("SELECT service_id, SUM(sell_price * quantity) AS line_amount
                FROM service_details WHERE is_promo_item=1 AND sell_price>0 GROUP BY service_id");
        }
        if (in_array('is_promo_item', $columns('sales_items'), true)) {
            $result['retail_gifts_charged'] = $all("SELECT sale_id, SUM(line_total) AS line_amount
                FROM sales_items WHERE is_promo_item=1 AND line_total>0 GROUP BY sale_id");
        }
        if (!array_diff(['sale_id','amount'],$columns('sales_payments')) &&
            !array_diff(['id','grand_total'],$columns('sales_transactions'))) {
            $paid = in_array('paid_total',$columns('sales_transactions'),true) ? 's.paid_total' : '0';
            $result['retail_overpayments'] = $all("SELECT s.id AS sale_id,
                MAX($paid,COALESCE(SUM(p.amount),0))-s.grand_total AS excess
                FROM sales_transactions s LEFT JOIN sales_payments p ON p.sale_id=s.id
                GROUP BY s.id HAVING excess>0");
        }
        // Cari kandidat selisih dengan ID internal. Bukti, nama pelanggan dan nomor seri tetap di salinan.
        if (!array_diff(['id','paid_amount','dp_amount','total_bill'], $columns('services'))) {
            $result['service_overpayments'] = $all("SELECT id AS service_id,MAX(paid_amount,dp_amount)-total_bill AS excess
                FROM services WHERE paid_amount>total_bill OR dp_amount>total_bill");
        }
        if (!array_diff(['type','description','amount'], $columns('finance_logs'))) {
            // Penerimaan lama sempat dicatat sebagai beban walau barang belum terjual.
            $result['legacy_po_expense'] = $all("SELECT id AS finance_id,amount FROM finance_logs
                WHERE type='pengeluaran' AND description LIKE 'Penerimaan PO #%'");
        }
        if ($columns('purchase_order_items') && $columns('stock_transactions')) {
            $result['po_stock_difference'] = $all("WITH held AS (
                SELECT po_id, inventory_id, SUM(received_qty) AS delta FROM purchase_order_items
                WHERE inventory_id IS NOT NULL GROUP BY po_id,inventory_id
                UNION ALL SELECT reference_id, inventory_id,-SUM(quantity) FROM stock_transactions
                WHERE type='masuk' AND reference_type='purchase_order' GROUP BY reference_id,inventory_id
            ), differences AS (SELECT po_id,inventory_id,SUM(delta) AS delta FROM held GROUP BY po_id,inventory_id)
            SELECT po_id,SUM(ABS(delta)) AS affected FROM differences GROUP BY po_id HAVING affected>0");
            if ($columns('finance_events')) {
                $result['po_cost_difference'] = $all("WITH goods AS (
                    SELECT po_id,SUM(received_qty*unit_price) AS value,SUM(quantity*unit_price) AS ordered,
                        SUM(quantity-received_qty) AS pending, SUM(quantity) AS units, SUM(received_qty) AS received
                        FROM purchase_order_items GROUP BY po_id
                ), entries AS (
                    SELECT e.po_id,SUM(CASE WHEN f.type='persediaan' THEN f.amount ELSE 0 END) AS booked,
                        SUM(CASE WHEN f.type='bayar_pemasok' THEN f.amount ELSE 0 END) AS paid
                    FROM finance_events e JOIN finance_logs f ON f.id=e.finance_log_id
                    WHERE e.po_id IS NOT NULL GROUP BY e.po_id
                ) SELECT p.id AS po_id, COALESCE(e.booked,0)-g.value-
                    CASE WHEN g.pending=0 THEN p.shipping_cost WHEN g.ordered>0
                         THEN ROUND(p.shipping_cost*g.value/g.ordered)
                         WHEN g.units>0 THEN ROUND(p.shipping_cost*g.received/g.units) ELSE 0 END AS delta
                    FROM purchase_orders p JOIN goods g ON g.po_id=p.id LEFT JOIN entries e ON e.po_id=p.id
                    WHERE delta<>0 OR e.paid>e.booked");
            }
        }
        if ($columns('payment_journal')) {
            if (isset($result['service_overpayments']) && in_array('paid_total',$columns('sales_transactions'),true)) {
                $result['service_journal_difference'] = $all("SELECT s.id AS service_id,
                    s.paid_amount-COALESCE(SUM(j.received),0) AS delta FROM services s
                    LEFT JOIN payment_journal j ON j.service_id=s.id GROUP BY s.id HAVING delta<>0");
                $result['retail_journal_difference'] = $all("SELECT t.id AS sale_id,
                    t.paid_total-COALESCE(SUM(j.received),0) AS delta FROM sales_transactions t
                    LEFT JOIN payment_journal j ON j.sale_id=t.id GROUP BY t.id HAVING delta<>0");
                $result['unlinked_income'] = $all("SELECT f.id AS finance_id,f.amount FROM finance_logs f
                    LEFT JOIN payment_journal j ON j.finance_log_id=f.id WHERE f.type='pendapatan' AND j.id IS NULL");
            }
            $result['journal'] = $all("SELECT j.id, j.service_id, j.sale_id, j.created_at, j.method,
                j.tendered, j.received, j.change_amount, f.amount AS finance_amount, p.amount AS retail_amount,
                p.sale_id AS linked_sale_id
                FROM payment_journal j LEFT JOIN finance_logs f ON f.id=j.finance_log_id
                LEFT JOIN sales_payments p ON p.id=j.sales_payment_id ORDER BY j.id");
        }
        if ($columns('payment_corrections')) {
            $result['corrections'] = $all("SELECT c.id,c.service_id,c.sale_id,c.kind,c.quantity,c.amount,
                c.decided_at,c.method,c.requested_by,c.decided_by,f.type AS finance_type,f.amount AS finance_amount,
                (SELECT COUNT(*) FROM stock_transactions t WHERE t.reference_type='correction'
                    AND t.reference_id=c.id AND t.type='retur' AND t.quantity=c.quantity) AS returns_count
                FROM payment_corrections c LEFT JOIN finance_logs f ON f.id=c.finance_log_id
                WHERE c.status='approved' ORDER BY c.id");
        }
        return $result;
    } finally {
        $db->rollBack();
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;
if ($argc !== 3 || $argv[1] !== '--copy' || !is_file($argv[2])) {
    fwrite(STDERR, "Gunakan php tools/servisku/inspect-copy.php --copy <salinan.sqlite>\n");
    exit(2);
}
try {
    $db = new PDO('sqlite:' . realpath($argv[2]), null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
    ]);
    echo json_encode(inspectCopy($db), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    fwrite(STDERR, "Pemeriksaan gagal. Periksa PDO SQLite, akses salinan dan struktur tabel. " . $e->getMessage() . "\n");
    exit(1);
}
