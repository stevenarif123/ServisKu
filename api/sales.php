<?php
// =============================================================================
// ServisKu - API: Sales POS Retail / Aksesoris
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/promo-pricing.php';
require_once BASE_PATH . '/includes/payment-journal.php';
require_once BASE_PATH . '/includes/checkout.php';
require_once BASE_PATH . '/includes/reports.php';
require_once BASE_PATH . '/includes/stock-units.php';

requireAuth();
requireRole(['admin', 'kasir']);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$user   = currentUser();

function getSaleById(int $saleId): ?array {
    return db_one(
        "SELECT st.*,
                COALESCE(c.name, 'Pelanggan Umum') AS customer_name,
                c.phone AS customer_phone,
                u.full_name AS cashier_name
         FROM sales_transactions st
         LEFT JOIN customers c ON c.id = st.customer_id
         LEFT JOIN users u ON u.id = st.cashier_id
         WHERE st.id = ?",
        [$saleId]
    );
}

function calculateSaleTotals(int $saleId, ?float $trxDiscount = null, ?float $trxTax = null): array {
    $sum = db_one(
        "SELECT
            COALESCE(SUM(sell_price * quantity), 0) AS gross,
            COALESCE(SUM(discount), 0) AS item_discount,
            COALESCE(SUM(line_total), 0) AS net_items
         FROM sales_items
         WHERE sale_id = ?",
        [$saleId]
    ) ?: ['gross' => 0, 'item_discount' => 0, 'net_items' => 0];

    $sale       = db_one("SELECT discount, tax FROM sales_transactions WHERE id = ?", [$saleId]);
    $discount   = max(0, $trxDiscount ?? (float)($sale['discount'] ?? 0));
    $tax        = max(0, $trxTax ?? (float)($sale['tax'] ?? 0));
    $gross      = (float)($sum['gross'] ?? 0);
    $itemDisc   = (float)($sum['item_discount'] ?? 0);
    $netItems   = max(0, (float)($sum['net_items'] ?? 0));
    $grandTotal = max(0, $netItems - $discount + $tax);

    return [
        'gross'           => $gross,
        'item_discount'   => $itemDisc,
        'net_items'       => $netItems,
        'transaction_discount' => $discount,
        'tax'             => $tax,
        'grand_total'     => $grandTotal,
    ];
}

function refreshSaleSummary(int $saleId, ?float $trxDiscount = null, ?float $trxTax = null): array {
    $sale = db_one('SELECT promo_id, discount, tax, grand_total, payment_status FROM sales_transactions WHERE id = ?', [$saleId]);
    if (!$sale) throw new RuntimeException('Nota retail tidak ditemukan.');
    if ($sale['payment_status'] !== 'belum_bayar') {
        $locked = calculateSaleTotals($saleId, (float)$sale['discount'], (float)$sale['tax']);
        if ((float)$locked['grand_total'] !== (float)$sale['grand_total']) {
            throw new RuntimeException('Rincian setelah pembayaran berubah. Periksa nota sebelum melanjutkan.');
        }
        return $locked;
    }
    $line = db_one('SELECT COALESCE(SUM(line_total),0) AS net FROM sales_items WHERE sale_id = ? AND COALESCE(is_promo_item,0) = 0', [$saleId]);
    // Promo barang tetap mengizinkan potongan manual saat isi nota berubah.
    $hadGift = $sale['promo_id'] && db_one(
        'SELECT 1 FROM sales_items WHERE sale_id = ? AND is_promo_item = 1 LIMIT 1', [$saleId]
    );
    $autoDiscount = $sale['promo_id'] && !$hadGift && ($trxDiscount === null || $trxDiscount === (float)$sale['discount']);
    $manual = $autoDiscount ? 0 : ($trxDiscount ?? (float)$sale['discount']);
    $quote = PromoPricing::quote(db(), (float)$line['net'], $manual, $trxTax ?? (float)$sale['tax'], 0, $saleId);
    $trxDiscount = $quote['discount'];
    $trxTax = $quote['tax'];
    db_delete('sales_items', 'sale_id = ? AND is_promo_item = 1', [$saleId]);
    db_update('sales_transactions', ['promo_id' => $quote['promo']['id'] ?? null], 'id = ?', [$saleId]);
    if ($quote['gift'] !== null) {
        $gift = $quote['gift'];
        db_insert('sales_items', [
            'sale_id' => $saleId,
            'inventory_id' => $gift['id'],
            'item_type' => 'inventory',
            'item_name' => '--PROMO-- ' . $gift['name'],
            'unit' => 'pcs',
            'quantity' => 1,
            'buy_price' => $gift['buy_price'],
            'sell_price' => $gift['sell_price'],
            'discount' => $gift['sell_price'],
            'line_total' => 0,
            'is_promo_item' => 1,
        ]);
    }
    $totals = calculateSaleTotals($saleId, $trxDiscount, $trxTax);
    $totals['grand_total'] = $quote['total'];

    db_update('sales_transactions', [
        'subtotal'   => $totals['gross'],
        'discount'   => $totals['transaction_discount'],
        'tax'        => $totals['tax'],
        'grand_total'=> $totals['grand_total'],
    ], 'id = ?', [$saleId]);

    return $totals;
}

function saleSnapshot(array $sale, array $items): string {
    $lines = [];
    foreach ($items as $item) {
        $lines[$item['id']] = [$item['inventory_id'],$item['quantity'],$item['serial_number'],
            $item['sell_price'],$item['discount'],$item['line_total'],$item['is_promo_item']];
    }
    ksort($lines);
    return hash('sha256', json_encode([$sale['id'],$sale['customer_id'],$sale['promo_id'],
        $sale['discount'],$sale['tax'],$sale['paid_total'],$lines], JSON_THROW_ON_ERROR));
}

// Kunci penulis SQLite sebelum membaca rincian, status DP dan stok terakhir.
function lockSale(int $saleId, bool $payment = false): array {
    if (!$payment) {
        db()->beginTransaction();
        db_exec('UPDATE sales_transactions SET status=status WHERE id=?', [$saleId]);
    } elseif (!db()->inTransaction()) {
        throw new LogicException('Pembayaran harus dalam transaksi.');
    }
    $sale = getSaleById($saleId);
    if (!$sale || $sale['status'] === 'voided' || $sale['payment_status'] === 'lunas'
        || (!$payment && $sale['payment_status'] !== 'belum_bayar')) {
        throw new DomainException('Nota tidak ditemukan, sudah ditutup atau terkunci oleh pembayaran.');
    }
    return $sale;
}

if ($method === 'GET') {
    // Cleanup: hapus draft kosong yang lebih dari 24 jam
    if ($action === 'cleanup_drafts') {
        $deleted = db_exec(
            "DELETE FROM sales_transactions
             WHERE status = 'draft'
               AND id NOT IN (SELECT DISTINCT sale_id FROM sales_items)
               AND created_at < datetime('now', 'localtime', '-24 hours')"
        );
        jsonSuccess(['deleted' => $deleted], "Berhasil membersihkan {$deleted} draft kosong");
    }

    // Cari draft aktif milik kasir ini (untuk reuse)
    if ($action === 'active_draft') {
        $draft = db_one(
            "SELECT st.id, st.sale_number, st.status, st.created_at
             FROM sales_transactions st
             WHERE st.cashier_id = ? AND st.status = 'draft'
               AND st.created_at >= datetime('now', 'localtime', '-24 hours')
             ORDER BY st.created_at DESC LIMIT 1",
            [$user['id']]
        );
        jsonSuccess($draft);
    }

    if ($action === 'detail') {
        $id   = (int) ($_GET['id'] ?? 0);
        $sale = getSaleById($id);
        if (!$sale) jsonError('Transaksi tidak ditemukan', 404);

        $items = db_query(
            "SELECT si.*, i.name AS inventory_name, i.stock AS current_stock
             FROM sales_items si
             LEFT JOIN inventory i ON i.id = si.inventory_id
             WHERE si.sale_id = ?
             ORDER BY si.id DESC",
            [$id]
        );

        $payments = db_query(
            "SELECT sp.*, u.full_name AS received_by_name
             FROM sales_payments sp
             JOIN users u ON u.id = sp.received_by
             WHERE sp.sale_id = ?
             ORDER BY sp.paid_at DESC, sp.id DESC",
            [$id]
        );

        $totals = calculateSaleTotals($id, (float)$sale['discount'], (float)$sale['tax']);
        $remaining = $sale['status'] === 'voided' ? 0 : max(0, $totals['grand_total'] - (float)$sale['paid_total']);

        jsonSuccess([
            'sale'      => $sale,
            'snapshot'  => saleSnapshot($sale, $items),
            'refunded'  => Checkout::refunded('sale', $id),
            'items'     => $items,
            'payments'  => $payments,
            'totals'    => $totals,
            'remaining' => $remaining,
        ]);
    }

    if ($action === 'list') {
        $date = $_GET['date'] ?? date('Y-m-d');

        $rows = db_query(
            "SELECT st.id, st.sale_number, st.sale_type, st.status, st.payment_status,
                    st.grand_total, st.paid_total, st.payment_method, st.created_at, st.paid_at,
                    COALESCE(c.name, 'Pelanggan Umum') AS customer_name,
                    u.full_name AS cashier_name
             FROM sales_transactions st
             LEFT JOIN customers c ON c.id = st.customer_id
             LEFT JOIN users u ON u.id = st.cashier_id
             WHERE date(st.created_at) = ? OR (st.payment_status='dp' AND CAST(? AS INTEGER)=1)
             ORDER BY st.created_at DESC",
            [$date, (int)($_GET['include_dp'] ?? 0)]
        );

        try {
            $day = new ShopReport(substr($date,0,7),1,$date,$date,false);
        } catch (DomainException | TypeError $e) {
            jsonError('Tanggal tidak valid.',422);
        }
        jsonSuccess([
            'transactions' => $rows,
            'date'         => $date,
            'income_today' => $day->summary['received_retail'],
        ]);
    }

    jsonError('Action GET tidak valid', 400);
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    if ($action === 'create') {
        $customerId = (int)($data['customer_id'] ?? 0);
        $notes      = trim($data['notes'] ?? '');

        if ($customerId > 0) {
            $exists = db_one("SELECT id FROM customers WHERE id = ?", [$customerId]);
            if (!$exists) jsonError('Pelanggan tidak ditemukan', 404);
        }

        $saleNumber = generateSaleNumber('POS');
        $saleId = db_insert('sales_transactions', [
            'sale_number'    => $saleNumber,
            'created_at'     => date('Y-m-d H:i:s'),
            'sale_type'      => 'retail',
            'customer_id'    => $customerId > 0 ? $customerId : null,
            'status'         => 'draft',
            'subtotal'       => 0,
            'discount'       => 0,
            'tax'            => 0,
            'grand_total'    => 0,
            'paid_total'     => 0,
            'change_amount'  => 0,
            'payment_status' => 'belum_bayar',
            'notes'          => $notes ?: null,
            'cashier_id'     => $user['id'],
        ]);

        logAudit('create', 'sales_transactions', $saleId, null, [
            'sale_number' => $saleNumber,
            'sale_type'   => 'retail',
        ]);

        jsonSuccess([
            'id'          => $saleId,
            'sale_number' => $saleNumber,
        ], 'Draft transaksi retail dibuat');
    }

    if ($action === 'set_customer') {
        $saleId     = (int)($data['sale_id'] ?? 0);
        $customerId = (int)($data['customer_id'] ?? 0);

        if (!$saleId) jsonError('sale_id wajib diisi');

        if ($customerId > 0) {
            $exists = db_one("SELECT id FROM customers WHERE id = ?", [$customerId]);
            if (!$exists) jsonError('Pelanggan tidak ditemukan', 404);
        }

        if (!db_update('sales_transactions', ['customer_id'=>$customerId > 0 ? $customerId : null],
            "id=? AND payment_status='belum_bayar' AND status<>'voided'", [$saleId])) {
            jsonError('Nota tidak ditemukan atau sudah terkunci.', 409);
        }

        jsonSuccess(['sale_id' => $saleId], 'Pelanggan transaksi diperbarui');
    }

    if ($action === 'add_item') {
        $saleId      = (int)($data['sale_id'] ?? 0);
        $inventoryId = (int)($data['inventory_id'] ?? 0);
        $qty         = filter_var($data['quantity'] ?? 1, FILTER_VALIDATE_INT);
        $sellPriceIn = (float)($data['sell_price'] ?? 0);
        $lineDisc    = max(0, (float)($data['discount'] ?? 0));
        $notes       = trim($data['notes'] ?? '');

        if (!$saleId) jsonError('sale_id wajib diisi');
        if (!$inventoryId) jsonError('inventory_id wajib diisi');
        if ($qty <= 0) jsonError('Quantity harus lebih dari 0');

        try {
            lockSale($saleId);
            $item = db_one("SELECT * FROM inventory WHERE id = ? AND is_active = 1", [$inventoryId]);
            if (!$item) throw new DomainException('Item inventory tidak ditemukan.');
            StockUnits::requireSchema();
            $unit = StockUnits::line($item, $qty, $data['serial_number'] ?? null);
            if ($unit && db_one('SELECT 1 FROM sales_items WHERE sale_id=? AND inventory_id=?
                AND LOWER(TRIM(serial_number))=LOWER(TRIM(?))', [$saleId,$inventoryId,$unit['serial_number']])) {
                throw new DomainException('Nomor seri sudah ada dalam keranjang.');
            }

            $sellPrice = $sellPriceIn > 0 ? $sellPriceIn : (float)$item['sell_price'];
            $buyPrice  = (float)($item['buy_price'] ?: $item['cost_price']);
            $existingLine = $unit ? null : db_one(
                "SELECT * FROM sales_items WHERE sale_id = ? AND inventory_id = ? AND item_type = 'inventory' AND COALESCE(serial_number, '') = '' AND COALESCE(is_promo_item,0) = 0 LIMIT 1",
                [$saleId, $inventoryId]
            );
            $newQty = $qty + (int)($existingLine['quantity'] ?? 0);

            if ((int)$item['stock'] < $newQty) {
                throw new DomainException('Stok tidak cukup. Stok tersedia: ' . (int)$item['stock']);
            }

            $grossLine = $sellPrice * $newQty;
            $existingDiscount = (float)($existingLine['discount'] ?? 0);
            $lineDisc = min($grossLine, $existingDiscount + $lineDisc);
            $lineTotal = max(0, $grossLine - $lineDisc);
            if ($existingLine) {
                db_update('sales_items', [
                    'quantity'   => $newQty,
                    'buy_price'  => $buyPrice,
                    'sell_price' => $sellPrice,
                    'discount'   => $lineDisc,
                    'line_total' => $lineTotal,
                    'notes'      => $notes ?: ($existingLine['notes'] ?? null),
                ], 'id = ? AND sale_id = ?', [(int)$existingLine['id'], $saleId]);
            } else {
                db_insert('sales_items', [
                    'sale_id'           => $saleId,
                    'inventory_id'      => $inventoryId,
                    'item_type'         => 'inventory',
                    'item_name'         => $item['name'],
                    'sku_snapshot'      => $item['sku'] ?? null,
                    'category_snapshot' => $item['category'] ?? null,
                    'unit'              => $item['unit'] ?? 'pcs',
                    'quantity'          => $newQty,
                    'buy_price'         => $buyPrice,
                    'sell_price'        => $sellPrice,
                    'discount'          => $lineDisc,
                    'line_total'        => $lineTotal,
                    'serial_number'     => $unit['serial_number'] ?? null,
                    'is_service_fee'    => 0,
                    'notes'             => $notes ?: null,
                ]);
            }

            $totals = refreshSaleSummary($saleId);
            db_update('sales_transactions', [
                'status' => $totals['grand_total'] > 0 ? 'open' : 'draft',
            ], 'id = ?', [$saleId]);

            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            jsonError($e instanceof DomainException || APP_DEBUG ? $e->getMessage() : 'Gagal menambah item.');
        }

        jsonSuccess(['sale_id' => $saleId], 'Item berhasil ditambahkan');
    }

    if (in_array($action, ['update_item_qty', 'remove_item'], true)) {
        $saleId = (int)($data['sale_id'] ?? 0);
        $itemId = (int)($data['item_id'] ?? 0);
        $qty = $action === 'remove_item' ? 0 : filter_var($data['quantity'] ?? null, FILTER_VALIDATE_INT);
        if (!$saleId || !$itemId || $qty === false || $qty < 0) jsonError('Rincian atau jumlah tidak valid.');
        try {
            lockSale($saleId);
            $line = db_one('SELECT * FROM sales_items WHERE id=? AND sale_id=?', [$itemId, $saleId]);
            if (!$line || $line['is_promo_item']) throw new DomainException('Baris ini tidak dapat diubah.');
            if ($qty === 0) {
                db_delete('sales_items', 'id=? AND sale_id=?', [$itemId, $saleId]);
            } else {
                if ($line['serial_number'] !== null && $qty !== 1) throw new DomainException('Satu unit per nomor seri.');
                if ($line['inventory_id']) {
                    $stock = db_one('SELECT stock FROM inventory WHERE id=?', [$line['inventory_id']]);
                    if (!$stock || $stock['stock'] < $qty) throw new DomainException('Stok tidak cukup.');
                }
                $gross = (float)$line['sell_price'] * $qty;
                $discount = min($gross, (float)$line['discount']);
                db_update('sales_items', ['quantity'=>$qty, 'discount'=>$discount, 'line_total'=>$gross-$discount],
                    'id=? AND sale_id=?', [$itemId, $saleId]);
            }
            $totals = refreshSaleSummary($saleId);
            db_update('sales_transactions', ['status'=>$totals['grand_total'] > 0 ? 'open' : 'draft'], 'id=?', [$saleId]);
            db()->commit();
        } catch (Throwable $e) {
            if (db()->inTransaction()) db()->rollBack();
            jsonError($e instanceof DomainException || APP_DEBUG ? $e->getMessage() : 'Gagal mengubah item.');
        }
        jsonSuccess(['sale_id'=>$saleId], 'Keranjang diperbarui');
    }

    if ($action === 'pay') {
        $proof = $_FILES['proof'] ?? null;
        $data['proof_hash'] = null;
        if ($proof) {
            try {
                $proof = Checkout::validateProof($proof);
                $data['proof_hash'] = hash_file('sha256', $proof['tmp_name']);
            } catch (DomainException $e) {
                jsonError($e->getMessage());
            }
        }
        Checkout::run('sale.pay', $data, static function (Checkout $transaction) use ($data, $user, $proof) {
            $saleId = (int)($data['sale_id'] ?? 0);
            $methodPay = Checkout::method($data['payment_method'] ?? null);
            $paidInput = Checkout::amount($data['paid_amount'] ?? null);
            $isDP = !empty($data['is_dp']);
            $notes = trim($data['notes'] ?? '');
            $sale = lockSale($saleId, true);
            $items = db_query('SELECT * FROM sales_items WHERE sale_id=?', [$saleId]);
            if (!$items) throw new DomainException('Belum ada item dalam transaksi.');
            if (isset($data['snapshot']) && $data['snapshot'] !== saleSnapshot($sale, $items)) {
                throw new DomainException('Keranjang berubah. Muat ulang sebelum menerima pembayaran.');
            }
            Checkout::checkBalance('sale', $saleId, (int)$sale['paid_total'], $data);
            $trxDiscount = Checkout::amount($data['discount'] ?? $sale['discount']);
            $trxTax = Checkout::amount($data['tax'] ?? $sale['tax']);
            if ($sale['payment_status'] === 'dp' &&
                ($trxDiscount !== (int)$sale['discount'] || $trxTax !== (int)$sale['tax'])) {
                throw new DomainException('Diskon dan pajak terkunci setelah DP.');
            }
            $totals = refreshSaleSummary($saleId, $trxDiscount, $trxTax);
            StockAvailability::checkSale(db(), $saleId);
            $grandTotal  = (float)$totals['grand_total'];
            if (isset($data['expected_total']) && (int)$data['expected_total'] !== (int)$grandTotal) {
                throw new DomainException('Total retail berubah. Muat ulang keranjang sebelum menerima pembayaran.');
            }
            $paidBefore  = (float)$sale['paid_total'];
            if ($paidBefore > $grandTotal) throw new DomainException('Saldo retail melebihi tagihan.');
            $remaining = $grandTotal - $paidBefore;

            if (!$paidInput && $remaining>0) throw new DomainException('Jumlah bayar harus lebih dari 0.');
            if (!$remaining && ($paidInput || $isDP || $methodPay!=='tunai')) {
                throw new DomainException('Tutup tagihan nol tanpa uang atau DP melalui metode tunai.');
            }
            if (!$isDP && $paidInput < $remaining) {
                throw new DomainException('Pembayaran kurang. Sisa tagihan: ' . formatRupiah($remaining));
            }

            $newPaidRaw  = $paidBefore + $paidInput;
            $isNowLunas  = $newPaidRaw >= $grandTotal;
            $payStatus   = $isNowLunas ? 'lunas' : 'dp';
            $settlement = PromoPricing::payment($remaining, $paidInput, $methodPay);
            $change = $settlement['change'];
            $acceptedPay = $settlement['received'];
            $receipt = $methodPay === 'tunai' ? null : $transaction->saveRetailProof($saleId, $proof);

            StockUnits::retail($saleId, $sale['payment_status'] === 'dp', $isNowLunas);
            $salesPaymentId = db_insert('sales_payments', [
                'sale_id'      => $saleId,
                'method'       => $methodPay,
                'amount'       => $acceptedPay,
                'reference_no' => null,
                'notes'        => $notes ?: null,
                'received_by'  => $user['id'],
                'paid_at'      => date('Y-m-d H:i:s'),
            ]);

            if ($isNowLunas) {
                $inventoryItems = db_query(
                    "SELECT * FROM sales_items WHERE sale_id = ? AND inventory_id IS NOT NULL",
                    [$saleId]
                );

                foreach ($inventoryItems as $line) {
                    $invId = (int)$line['inventory_id'];
                    $qty   = (int)$line['quantity'];
                    if ($invId <= 0 || $qty <= 0) continue;

                    $inv = db_one("SELECT id, name, stock FROM inventory WHERE id = ?", [$invId]);
                    if (!$inv) {
                        throw new RuntimeException('Item inventory tidak ditemukan saat finalisasi stok.');
                    }

                    $stockBefore = (int)$inv['stock'];
                    if ($stockBefore < $qty) {
                        throw new RuntimeException("Stok tidak cukup untuk {$inv['name']}. Tersisa {$stockBefore}, butuh {$qty}.");
                    }

                    $stockAfter = $stockBefore - $qty;

                    db_update('inventory', ['stock' => $stockAfter], 'id = ?', [$invId]);

                    db_insert('stock_transactions', [
                        'inventory_id'   => $invId,
                        'type'           => 'keluar',
                        'quantity'       => $qty,
                        'stock_before'   => $stockBefore,
                        'stock_after'    => $stockAfter,
                        'reference_type' => 'sale',
                        'reference_id'   => $saleId,
                        'unit_price'     => (float)$line['sell_price'],
                        'notes'          => 'Penjualan retail ' . ($sale['sale_number'] ?? ''),
                        'user_id'        => $user['id'],
                    ]);
                }
            }

            db_update('sales_transactions', [
                'status'         => $isNowLunas ? 'completed' : 'partial',
                'payment_status' => $payStatus,
                'payment_method' => $methodPay,
                'paid_total'     => min($newPaidRaw, $grandTotal),
                'change_amount'  => $change,
                'paid_at'        => $isNowLunas ? date('Y-m-d H:i:s') : ($sale['paid_at'] ?? null),
            ], 'id = ?', [$saleId]);

            $financeId = null;
            if ($acceptedPay > 0) {
                $financeId = db_insert('finance_logs', [
                    'type'        => 'pendapatan',
                    'description' => 'Pembayaran retail ' . ($sale['sale_number'] ?? '') . ($isNowLunas ? ' (Lunas)' : ' (DP)'),
                    'amount'      => $acceptedPay,
                    'receipt_photo' => $receipt,
                    'period'      => date('Y-m'),
                    'user_id'     => $user['id'],
                ]);
            }

            PaymentJournal::record(db(), [
                'sale_id' => $saleId, 'finance_log_id' => $financeId, 'sales_payment_id' => $salesPaymentId,
                'tendered' => $paidInput, 'received' => $acceptedPay, 'change_amount' => $change,
                'method' => $methodPay, 'payment_status' => $isNowLunas ? 'lunas' : 'dp',
                'receipt_photo' => $receipt,
                'received_by' => $user['id'], 'request_id' => $data['request_id'],
            ]);

            logAudit('payment', 'sales_transactions', $saleId, null, [
                'amount'         => $acceptedPay,
                'payment_method' => $methodPay,
                'payment_status' => $payStatus,
                'grand_total'    => $grandTotal,
            ]);

            return [[
                'received'        => $acceptedPay,
                'sale_id'         => $saleId,
                'payment_status'  => $payStatus,
                'grand_total'     => $grandTotal,
                'paid_total'      => min($newPaidRaw, $grandTotal),
                'remaining'       => max(0, $grandTotal - min($newPaidRaw, $grandTotal)),
                'change_amount'   => $change,
            ], $isNowLunas ? 'Transaksi retail lunas' : 'Pembayaran DP retail tersimpan'];
        });
    }

    jsonError('Action POST tidak valid', 400);
}

jsonError('Method tidak diizinkan', 405);
