<?php
// =============================================================================
// ServisKu - API: Sales POS Retail / Aksesoris
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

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
    // 1. Bersihkan promo item sebelumnya agar tidak duplicate
    db_delete('sales_items', 'sale_id = ? AND is_promo_item = 1', [$saleId]);
    
    // 2. Clear current promo_id
    db_update('sales_transactions', ['promo_id' => null], 'id = ?', [$saleId]);

    // 3. Hitung sementara untuk cek syarat promo
    $tempTotals = calculateSaleTotals($saleId, $trxDiscount, $trxTax);
    $currentNet = $tempTotals['net_items'];

    // 4. Cari promo terbaik (aktif, valid, min_spend <= currentNet)
    $date = date('Y-m-d');
    $promo = db_one("SELECT * FROM promotions 
                     WHERE is_active = 1 
                     AND (start_date IS NULL OR start_date <= ?)
                     AND (end_date IS NULL OR end_date >= ?)
                     AND min_spend <= ?
                     ORDER BY min_spend DESC LIMIT 1", [$date, $date, $currentNet]);

    if ($promo) {
        db_update('sales_transactions', ['promo_id' => $promo['id']], 'id = ?', [$saleId]);

        if ($promo['type'] === 'free_item' && $promo['reward_item_id']) {
            $item = db_one("SELECT * FROM inventory WHERE id = ?", [$promo['reward_item_id']]);
            if ($item) {
                // Insert free item dengan diskon 100%
                $sellPrice = (float)($item['sell_price']);
                db_insert('sales_items', [
                    'sale_id' => $saleId,
                    'inventory_id' => $item['id'],
                    'item_type' => 'inventory',
                    'item_name' => '--PROMO-- ' . $item['name'],
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'buy_price' => (float)($item['cost_price'] ?? 0),
                    'sell_price' => $sellPrice,
                    'discount' => $sellPrice, 
                    'line_total' => 0,
                    'is_promo_item' => 1
                ]);
            }
        } elseif ($promo['type'] === 'discount_nominal') {
            $trxDiscount = (float)$promo['reward_value'];
        } elseif ($promo['type'] === 'discount_percent') {
            $trxDiscount = $currentNet * ((float)$promo['reward_value'] / 100);
        }
    } else {
        // Jika tidak ada promo, pastikan diskon promo dinolkan
        // (opsional: kita abaikan jika cashier menginput manual $trxDiscount)
    }

    // 5. Hitung final setelah promo dimasukkan/diubah
    $totals = calculateSaleTotals($saleId, $trxDiscount, $trxTax);

    db_update('sales_transactions', [
        'subtotal'   => $totals['gross'],
        'discount'   => $totals['transaction_discount'],
        'tax'        => $totals['tax'],
        'grand_total'=> $totals['grand_total'],
    ], 'id = ?', [$saleId]);

    return $totals;
}

function assertSaleEditable(array $sale): void {
    if (($sale['status'] ?? '') === 'voided') {
        jsonError('Transaksi sudah dibatalkan');
    }
    if (($sale['payment_status'] ?? '') === 'lunas') {
        jsonError('Transaksi sudah lunas dan tidak dapat diubah');
    }
}

function mergeDuplicateSaleItems(int $saleId): void {
    $groups = db_query(
        "SELECT inventory_id, sell_price, buy_price,
                GROUP_CONCAT(id) AS ids,
                SUM(quantity) AS total_quantity,
                SUM(discount) AS total_discount,
                COUNT(*) AS line_count
         FROM sales_items
         WHERE sale_id = ?
           AND item_type = 'inventory'
           AND inventory_id IS NOT NULL
           AND COALESCE(serial_number, '') = ''
         GROUP BY inventory_id, sell_price, buy_price
         HAVING COUNT(*) > 1",
        [$saleId]
    );

    foreach ($groups as $group) {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$group['ids']))));
        if (count($ids) < 2) continue;

        sort($ids);
        $keepId = array_shift($ids);
        $qty = (int)$group['total_quantity'];
        $sellPrice = (float)$group['sell_price'];
        $discount = min($sellPrice * $qty, (float)$group['total_discount']);
        $lineTotal = max(0, ($sellPrice * $qty) - $discount);

        db_update('sales_items', [
            'quantity'   => $qty,
            'discount'   => $discount,
            'line_total' => $lineTotal,
        ], 'id = ? AND sale_id = ?', [$keepId, $saleId]);

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        db_delete('sales_items', "id IN ({$placeholders}) AND sale_id = ?", [...$ids, $saleId]);
    }

    if ($groups) {
        refreshSaleSummary($saleId);
    }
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
        mergeDuplicateSaleItems($id);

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
        $remaining = max(0, $totals['grand_total'] - (float)$sale['paid_total']);

        jsonSuccess([
            'sale'      => $sale,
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
             WHERE date(st.created_at) = ?
             ORDER BY st.created_at DESC",
            [$date]
        );

        $todayIncome = db_one(
            "SELECT COALESCE(SUM(amount), 0) AS total
             FROM sales_payments
             WHERE date(paid_at) = ?",
            [$date]
        );

        jsonSuccess([
            'transactions' => $rows,
            'date'         => $date,
            'income_today' => (float)($todayIncome['total'] ?? 0),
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
        $sale = getSaleById($saleId);
        if (!$sale) jsonError('Transaksi tidak ditemukan', 404);
        assertSaleEditable($sale);

        if ($customerId > 0) {
            $exists = db_one("SELECT id FROM customers WHERE id = ?", [$customerId]);
            if (!$exists) jsonError('Pelanggan tidak ditemukan', 404);
        }

        db_update('sales_transactions', [
            'customer_id' => $customerId > 0 ? $customerId : null,
        ], 'id = ?', [$saleId]);

        jsonSuccess(['sale_id' => $saleId], 'Pelanggan transaksi diperbarui');
    }

    if ($action === 'add_item') {
        $saleId      = (int)($data['sale_id'] ?? 0);
        $inventoryId = (int)($data['inventory_id'] ?? 0);
        $qty         = (int)($data['quantity'] ?? 1);
        $sellPriceIn = (float)($data['sell_price'] ?? 0);
        $lineDisc    = max(0, (float)($data['discount'] ?? 0));
        $notes       = trim($data['notes'] ?? '');

        if (!$saleId) jsonError('sale_id wajib diisi');
        if (!$inventoryId) jsonError('inventory_id wajib diisi');
        if ($qty <= 0) jsonError('Quantity harus lebih dari 0');

        $sale = getSaleById($saleId);
        if (!$sale) jsonError('Transaksi tidak ditemukan', 404);
        assertSaleEditable($sale);

        $item = db_one("SELECT * FROM inventory WHERE id = ? AND is_active = 1", [$inventoryId]);
        if (!$item) jsonError('Item inventory tidak ditemukan', 404);

        $sellPrice = $sellPriceIn > 0 ? $sellPriceIn : (float)$item['sell_price'];
        $buyPrice  = (float)($item['buy_price'] ?? $item['cost_price'] ?? 0);
        $existingLine = db_one(
            "SELECT * FROM sales_items WHERE sale_id = ? AND inventory_id = ? AND item_type = 'inventory' AND COALESCE(serial_number, '') = '' LIMIT 1",
            [$saleId, $inventoryId]
        );
        $newQty = $qty + (int)($existingLine['quantity'] ?? 0);

        if ((int)$item['stock'] < $newQty) {
            jsonError('Stok tidak cukup. Stok tersedia: ' . (int)$item['stock']);
        }

        $grossLine = $sellPrice * $newQty;
        $existingDiscount = (float)($existingLine['discount'] ?? 0);
        $lineDisc = min($grossLine, $existingDiscount + $lineDisc);
        $lineTotal = max(0, $grossLine - $lineDisc);

        db()->beginTransaction();
        try {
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
                    'serial_number'     => null,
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
            jsonError('Gagal menambah item: ' . $e->getMessage(), 500);
        }

        jsonSuccess(['sale_id' => $saleId], 'Item berhasil ditambahkan');
    }

    if ($action === 'update_item_qty') {
        $saleId = (int)($data['sale_id'] ?? 0);
        $itemId = (int)($data['item_id'] ?? 0);
        $qty    = (int)($data['quantity'] ?? 0);

        if (!$saleId || !$itemId) jsonError('sale_id dan item_id wajib diisi');
        if ($qty < 0) jsonError('Quantity tidak valid');

        $sale = getSaleById($saleId);
        if (!$sale) jsonError('Transaksi tidak ditemukan', 404);
        assertSaleEditable($sale);

        $line = db_one("SELECT * FROM sales_items WHERE id = ? AND sale_id = ?", [$itemId, $saleId]);
        if (!$line) jsonError('Item transaksi tidak ditemukan', 404);

        if ($qty === 0) {
            db_delete('sales_items', 'id = ? AND sale_id = ?', [$itemId, $saleId]);
            $totals = refreshSaleSummary($saleId);
            db_update('sales_transactions', [
                'status' => $totals['grand_total'] > 0 ? 'open' : 'draft',
            ], 'id = ?', [$saleId]);
            jsonSuccess(['sale_id' => $saleId], 'Item dihapus dari keranjang');
        }

        if (!empty($line['inventory_id'])) {
            $stock = db_one("SELECT stock FROM inventory WHERE id = ?", [(int)$line['inventory_id']]);
            if ($stock && (int)$stock['stock'] < $qty) {
                jsonError('Stok tidak cukup. Stok tersedia: ' . (int)$stock['stock']);
            }
        }

        $grossLine = (float)$line['sell_price'] * $qty;
        $discount = min($grossLine, (float)($line['discount'] ?? 0));
        $lineTotal = max(0, $grossLine - $discount);

        db_update('sales_items', [
            'quantity'   => $qty,
            'discount'   => $discount,
            'line_total' => $lineTotal,
        ], 'id = ? AND sale_id = ?', [$itemId, $saleId]);

        $totals = refreshSaleSummary($saleId);
        db_update('sales_transactions', [
            'status' => $totals['grand_total'] > 0 ? 'open' : 'draft',
        ], 'id = ?', [$saleId]);

        jsonSuccess(['sale_id' => $saleId], 'Quantity item diperbarui');
    }

    if ($action === 'remove_item') {
        $saleId = (int)($data['sale_id'] ?? 0);
        $itemId = (int)($data['item_id'] ?? 0);

        if (!$saleId || !$itemId) jsonError('sale_id dan item_id wajib diisi');

        $sale = getSaleById($saleId);
        if (!$sale) jsonError('Transaksi tidak ditemukan', 404);
        assertSaleEditable($sale);

        $item = db_one("SELECT * FROM sales_items WHERE id = ? AND sale_id = ?", [$itemId, $saleId]);
        if (!$item) jsonError('Item transaksi tidak ditemukan', 404);

        db()->beginTransaction();
        try {
            db_delete('sales_items', 'id = ? AND sale_id = ?', [$itemId, $saleId]);
            $totals = refreshSaleSummary($saleId);
            db_update('sales_transactions', [
                'status' => $totals['grand_total'] > 0 ? 'open' : 'draft',
            ], 'id = ?', [$saleId]);
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            jsonError('Gagal menghapus item: ' . $e->getMessage(), 500);
        }

        jsonSuccess(['sale_id' => $saleId], 'Item berhasil dihapus');
    }

    if ($action === 'pay') {
        $saleId     = (int)($data['sale_id'] ?? 0);
        $methodPay  = trim($data['payment_method'] ?? '');
        $paidInput  = (float)($data['paid_amount'] ?? 0);
        $isDP       = !empty($data['is_dp']);
        $trxDiscount= max(0, (float)($data['discount'] ?? 0));
        $trxTax     = max(0, (float)($data['tax'] ?? 0));
        $notes      = trim($data['notes'] ?? '');

        if (!$saleId) jsonError('sale_id wajib diisi');
        if ($paidInput <= 0) jsonError('Jumlah bayar harus lebih dari 0');
        if (empty($methodPay)) jsonError('Metode pembayaran wajib dipilih');

        $sale = getSaleById($saleId);
        if (!$sale) jsonError('Transaksi tidak ditemukan', 404);
        if (($sale['status'] ?? '') === 'voided') jsonError('Transaksi sudah dibatalkan');
        if (($sale['payment_status'] ?? '') === 'lunas') jsonError('Transaksi sudah lunas');

        $items = db_query("SELECT * FROM sales_items WHERE sale_id = ?", [$saleId]);
        if (empty($items)) jsonError('Belum ada item dalam transaksi');

        db()->beginTransaction();
        try {
            $totals = refreshSaleSummary($saleId, $trxDiscount, $trxTax);
            $grandTotal  = (float)$totals['grand_total'];
            $paidBefore  = (float)$sale['paid_total'];
            $remaining   = max(0, $grandTotal - $paidBefore);

            if (!$isDP && $paidInput < $remaining) {
                throw new RuntimeException('Pembayaran kurang. Sisa tagihan: ' . formatRupiah($remaining));
            }

            $newPaidRaw  = $paidBefore + $paidInput;
            $isNowLunas  = $newPaidRaw >= $grandTotal;
            $payStatus   = $isNowLunas ? 'lunas' : 'dp';
            $change      = ($isNowLunas && $paidInput > $remaining) ? ($paidInput - $remaining) : 0;
            $acceptedPay = min($paidInput, $remaining);

            db_insert('sales_payments', [
                'sale_id'      => $saleId,
                'method'       => $methodPay,
                'amount'       => $paidInput,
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

            if ($acceptedPay > 0) {
                db_insert('finance_logs', [
                    'type'        => 'pendapatan',
                    'description' => 'Pembayaran retail ' . ($sale['sale_number'] ?? '') . ($isNowLunas ? ' (Lunas)' : ' (DP)'),
                    'amount'      => $acceptedPay,
                    'period'      => date('Y-m'),
                    'user_id'     => $user['id'],
                ]);
            }

            logAudit('payment', 'sales_transactions', $saleId, null, [
                'amount'         => $paidInput,
                'accepted'       => $acceptedPay,
                'method'         => $methodPay,
                'payment_status' => $payStatus,
                'grand_total'    => $grandTotal,
            ]);

            db()->commit();

            jsonSuccess([
                'sale_id'         => $saleId,
                'payment_status'  => $payStatus,
                'grand_total'     => $grandTotal,
                'paid_total'      => min($newPaidRaw, $grandTotal),
                'remaining'       => max(0, $grandTotal - min($newPaidRaw, $grandTotal)),
                'change_amount'   => $change,
            ], $isNowLunas ? 'Transaksi retail lunas' : 'Pembayaran DP retail tersimpan');
        } catch (Throwable $e) {
            db()->rollBack();
            jsonError($e->getMessage(), 400);
        }
    }

    jsonError('Action POST tidak valid', 400);
}

jsonError('Method tidak diizinkan', 405);
