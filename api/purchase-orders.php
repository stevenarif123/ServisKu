<?php
// =============================================================================
// ServisKu - API: Purchase Orders (PO ke Supplier)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

require_once BASE_PATH . '/includes/checkout.php';
requireRole(['admin', 'kasir']);

$method = $_SERVER['REQUEST_METHOD'];
if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
    require_once BASE_PATH . '/includes/stock-availability.php';
    require_once BASE_PATH . '/includes/stock-units.php';
    StockAvailability::guardSerials(db());
}
$action = $_GET['action'] ?? '';
$user   = currentUser();

// ── Helper: Generate PO Number ────────────────────────────────────────────────
function generatePONumber(): string {
    $today = date('Ymd');
    $prefix = 'PO-' . $today . '-';
    $last = db_one(
        "SELECT po_number FROM purchase_orders WHERE po_number LIKE ? ORDER BY id DESC LIMIT 1",
        [$prefix . '%']
    );
    $seq = $last ? ((int)substr($last['po_number'], -3) + 1) : 1;
    return $prefix . str_pad($seq, 3, '0', STR_PAD_LEFT);
}

// ── Helper: Recalculate PO totals ─────────────────────────────────────────────
function recalcPO(int $poId): array {
    $subtotal = (float)(db_one(
        "SELECT COALESCE(SUM(line_total), 0) AS total FROM purchase_order_items WHERE po_id = ?",
        [$poId]
    )['total'] ?? 0);

    $po = db_one("SELECT shipping_cost FROM purchase_orders WHERE id = ?", [$poId]);
    $shipping = (float)($po['shipping_cost'] ?? 0);
    $total = $subtotal + $shipping;

    db_update('purchase_orders', [
        'subtotal' => $subtotal,
        'total'    => $total,
    ], 'id = ?', [$poId]);

    return ['subtotal' => $subtotal, 'shipping_cost' => $shipping, 'total' => $total];
}

// ── GET ───────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    if ($action === 'detail') {
        $id = (int)($_GET['id'] ?? 0);
        $po = db_one(
            "SELECT po.*, s.name AS supplier_name, s.phone AS supplier_phone,
                    u.full_name AS created_by_name
             FROM purchase_orders po
             JOIN suppliers s ON s.id = po.supplier_id
             JOIN users u ON u.id = po.created_by
             WHERE po.id = ?",
            [$id]
        );
        if (!$po) jsonError('PO tidak ditemukan', 404);

        $po['items'] = db_query(
            "SELECT poi.*, i.name AS inventory_name, i.sku, i.stock AS current_stock
             FROM purchase_order_items poi
             LEFT JOIN inventory i ON i.id = poi.inventory_id
             WHERE poi.po_id = ?
             ORDER BY poi.id ASC",
            [$id]
        );

        jsonSuccess($po);
    }

    // List PO
    $status = trim($_GET['status'] ?? '');
    $supplierId = (int)($_GET['supplier_id'] ?? 0);
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 20;

    $where = [];
    $params = [];
    if ($status) { $where[] = "po.status = ?"; $params[] = $status; }
    if ($supplierId) { $where[] = "po.supplier_id = ?"; $params[] = $supplierId; }

    $whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $total = db_one("SELECT COUNT(*) AS c FROM purchase_orders po {$whereStr}", $params)['c'];
    $pag = paginate($total, $page, $perPage);

    $rows = db_query(
        "SELECT po.*, s.name AS supplier_name, u.full_name AS created_by_name
         FROM purchase_orders po
         JOIN suppliers s ON s.id = po.supplier_id
         JOIN users u ON u.id = po.created_by
         {$whereStr}
         ORDER BY po.created_at DESC
         LIMIT ? OFFSET ?",
        [...$params, $perPage, $pag['offset']]
    );

    jsonSuccess(['orders' => $rows, 'pagination' => $pag]);
}

// ── POST ──────────────────────────────────────────────────────────────────────
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    // Simpan ID dan hasil bersama draf agar pengulangan setelah koneksi putus aman.
    if ($action === 'create') {
        Checkout::run('po.create', $data, static function () use ($data, $user) {
            $supplierId = (int)($data['supplier_id'] ?? 0);
            if (!db_one('SELECT id FROM suppliers WHERE id=? AND is_active=1', [$supplierId])) {
                throw new DomainException('Pilih pemasok yang aktif.');
            }
            $shipping = Checkout::amount($data['shipping_cost'] ?? 0);
            $poNumber = generatePONumber();
            $poId = db_insert('purchase_orders', [
                'po_number'     => $poNumber,
                'supplier_id'   => $supplierId,
                'status'        => 'draft',
                'expected_date' => $data['expected_date'] ?? null,
                'shipping_cost' => $shipping,
                'total'         => $shipping,
                'notes'         => trim($data['notes'] ?? ''),
                'created_by'    => $user['id'],
            ]);
            logAudit('create', 'purchase_orders', $poId, null, ['po_number' => $poNumber]);
            return [['id' => $poId, 'po_number' => $poNumber], 'PO berhasil dibuat'];
        });
    }

    if ($action === 'add_item') {
        Checkout::run('po.add_item', $data, static function () use ($data) {
            $poId = (int)($data['po_id'] ?? 0);
            $po = db_one('SELECT status FROM purchase_orders WHERE id=?', [$poId]);
            if (!$po) throw new DomainException('PO tidak ditemukan.');
            if ($po['status'] !== 'draft') throw new DomainException('Rincian PO terkunci.');

            $inventoryId = (int)($data['inventory_id'] ?? 0);
            $inv = db_one('SELECT name FROM inventory WHERE id=? AND is_active=1', [$inventoryId]);
            if (!$inv) throw new DomainException('Pilih barang persediaan yang aktif.');
            $name = trim($data['item_name'] ?? '') ?: $inv['name'];
            if ($name === '') throw new DomainException('Nama barang wajib diisi.');
            $qty = filter_var($data['quantity'] ?? 1, FILTER_VALIDATE_INT);
            if ($qty === false || $qty < 1) throw new DomainException('Jumlah harus lebih dari 0.');
            $unitPrice = Checkout::amount($data['unit_price'] ?? 0);

            $itemId = db_insert('purchase_order_items', [
                'po_id'        => $poId,
                'inventory_id' => $inventoryId,
                'item_name'    => $name,
                'quantity'     => $qty,
                'unit_price'   => $unitPrice,
                'line_total'   => Checkout::amount($qty * $unitPrice),
                'notes'        => trim($data['notes'] ?? ''),
            ]);
            return [['item_id' => $itemId, 'totals' => recalcPO($poId)], 'Item ditambahkan ke PO'];
        });
    }

    if (in_array($action, ['remove_item', 'update_status'], true)) {
        db()->beginTransaction();
        db_exec('UPDATE purchase_orders SET id=id WHERE id=-1');
    }

    // Remove item from PO
    if ($action === 'remove_item') {
        $itemId = (int)($data['item_id'] ?? 0);
        $item = db_one("SELECT * FROM purchase_order_items WHERE id = ?", [$itemId]);
        if (!$item) jsonError('Item tidak ditemukan', 404);

        $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$item['po_id']]);
        if (!$po || $po['status'] !== 'draft') jsonError('Rincian PO terkunci.');

        db_delete('purchase_order_items', 'id = ?', [$itemId]);
        $totals = recalcPO($item['po_id']);
        db()->commit();
        jsonSuccess(['totals' => $totals], 'Item dihapus dari PO');
    }

    // Update status PO
    if ($action === 'update_status') {
        $poId = (int)($data['po_id'] ?? 0);
        $newStatus = trim($data['status'] ?? '');
        if (!isAdmin()) jsonError('Persetujuan memerlukan admin.',403);
        $validStatuses = ['ordered', 'cancelled'];

        if (!in_array($newStatus, $validStatuses)) jsonError('Status tidak valid');

        $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po) jsonError('PO tidak ditemukan', 404);

        if ($newStatus==='ordered') {
            if ($po['status']!=='draft' || !db_one('SELECT 1 FROM purchase_order_items WHERE po_id=?',[$poId])
                || db_one('SELECT 1 FROM purchase_order_items WHERE po_id=? AND (inventory_id IS NULL OR received_qty<>0)',[$poId])) {
                jsonError('Periksa baris draf sebelum menyetujui.',409);
            }
            $total=recalcPO($poId)['total'];
            if ($total!=(int)($data['expected_total']??-1)) jsonError('Nilai PO berubah. Muat ulang.',409);
            db_insert('po_approvals',['po_id'=>$poId,'approved_by'=>$user['id'],'total'=>$total]);
        }
        if (!db_update('purchase_orders',['status'=>$newStatus],"id=? AND status IN ('draft','ordered')",[$poId])) {
            jsonError('PO yang sudah diterima atau dibatalkan terkunci.',409);
        }
        logAudit('update', 'purchase_orders', $poId, ['status' => $po['status']], ['status' => $newStatus]);
        db()->commit();
        jsonSuccess(null, 'Status PO diperbarui ke: ' . $newStatus);
    }

    if ($action === 'pay_supplier') {
        if (!isAdmin()) jsonError('Pencatatan pembayaran pemasok memerlukan admin.',403);
        Checkout::run('po.pay', $data, static function () use ($data) {
            $id = Checkout::amount($data['po_id'] ?? null);
            $amount = Checkout::amount($data['amount'] ?? null);
            $method = Checkout::method($data['method'] ?? null);
            $proof = trim($data['evidence'] ?? '');
            if (!$amount || !$proof || strlen($proof)>200) throw new DomainException('Isi nominal dan nomor bukti pembayaran pemasok.');
            $po = db_one("SELECT p.po_number, SUM(CASE WHEN f.type='persediaan' THEN f.amount ELSE -f.amount END) balance
                FROM finance_events e JOIN finance_logs f ON f.id=e.finance_log_id JOIN purchase_orders p ON p.id=e.po_id
                WHERE e.po_id=? GROUP BY p.id",[$id]);
            if (!$po || (int)$po['balance'] !== Checkout::amount($data['expected_balance'] ?? null)
                || $amount > $po['balance']) throw new DomainException('Periksa saldo PO dan nominal pembayaran.');
            $ref = Checkout::postFinance('bayar_pemasok','Pembayaran '.$po['po_number'].' · '.$proof,
                $amount,$method,$id,$data['request_id']);
            logAudit('payment','purchase_orders',$id,null,['amount'=>$amount,'payment_method'=>$method]);
            return [['id'=>$ref,'remaining'=>$po['balance']-$amount],'Pembayaran pemasok dicatat.'];
        });
    }

    // Receive items — update stock
    if ($action === 'receive_items') {
        $poId = (int)($data['po_id'] ?? 0);
        $items = $data['items'] ?? [];
        if (!is_array($items) || !$items) jsonError('Data item penerimaan wajib diisi');
        Checkout::run('po.receive',$data,static function () use ($data,$poId,$items,$user) {
            $po = db_one('SELECT * FROM purchase_orders WHERE id=?', [$poId]);
            if (!$po || in_array($po['status'], ['cancelled','received'], true)) throw new DomainException('PO sudah ditutup.');
            if (!in_array($po['status'],['ordered','partial'],true) || !db_one('SELECT 1 FROM po_approvals WHERE po_id=?',[$poId])) {
                throw new DomainException('PO belum disetujui admin.');
            }
            $proof=trim($data['evidence']??'');
            $damage=trim($data['damaged']??'');
            if ($proof==='' || strlen($proof)>200 || strlen($damage)>500 || db_one('SELECT 1 FROM po_receipts WHERE po_id=? AND evidence=?',[$poId,$proof])) {
                throw new DomainException('Nomor bukti harus unik per pengiriman. Periksa catatan barang rusak.');
            }
            $lines=[];
            $batchValue = 0;
            $received = db_one('SELECT SUM(received_qty) qty,SUM(quantity) units,SUM(quantity * unit_price) gross,
                SUM(received_qty * unit_price) prior FROM purchase_order_items WHERE po_id=?',[$poId]);
            if ((int)$received['qty'] !== Checkout::amount($data['expected_received'] ?? null)) {
                throw new DomainException('Jumlah barang diterima sudah berubah. Muat ulang PO.');
            }
            $shipping = Checkout::amount($po['shipping_cost']);
            $subtotal = Checkout::amount($received['gross']);
            // Untuk PO seluruhnya gratis, ongkir dibagi menurut jumlah unit yang diterima.
            $basis = $subtotal ?: Checkout::amount($received['units']);
            $prior = Checkout::amount($subtotal ? $received['prior'] : $received['qty']);
            $allocate = static fn(int $amount): int => $basis ? (int)round($shipping*$amount/$basis) : 0;
            $freight = 0;
            $receivedAny = false;
            $movements = [];

            foreach ($items as $receiveItem) {
                $itemId = (int)($receiveItem['item_id'] ?? 0);
                $receivedQty = filter_var($receiveItem['received_qty'] ?? null, FILTER_VALIDATE_INT);
                if ($receivedQty === 0) continue;
                if ($itemId <= 0 || !$receivedQty || $receivedQty < 0) throw new DomainException('Jumlah penerimaan tidak valid.');

                $poItem = db_one("SELECT * FROM purchase_order_items WHERE id = ? AND po_id = ?", [$itemId, $poId]);
                if (!$poItem) throw new DomainException('Item bukan bagian PO ini.');
                $receivedAny = true;
                $value = $receivedQty * Checkout::amount($poItem['unit_price']);
                $step = $subtotal ? $value : $receivedQty;
                $share = $allocate($prior+$step) - $allocate($prior);
                $prior += $step;
                $freight += $share;
                $batchValue += $value;
                $lines[]=['item_id'=>$itemId,'quantity'=>$receivedQty,'unit_price'=>$poItem['unit_price'],
                    'shipping'=>$share,'serial_numbers'=>$receiveItem['serial_numbers']??[]];

                $newReceivedQty = (int)$poItem['received_qty'] + $receivedQty;
                if ($newReceivedQty > (int)$poItem['quantity']) {
                    throw new DomainException("Qty diterima melebihi qty order untuk item: {$poItem['item_name']}");
                }

                // Update received qty
                db_exec(
                    "UPDATE purchase_order_items SET received_qty = ? WHERE id = ?",
                    [$newReceivedQty, $itemId]
                );

                // Update stock jika linked ke inventory
                if ($poItem['inventory_id']) {
                    $inv = db_one("SELECT id, stock, name, unit, has_serial, buy_price, cost_price FROM inventory WHERE id = ?", [$poItem['inventory_id']]);
                    if (!$inv) throw new DomainException('Barang PO tidak ditemukan.');
                    $stockBefore = (int)$inv['stock'];
                    $stockAfter = $stockBefore + $receivedQty;

                    $oldCost = $inv['buy_price'] > 0 ? $inv['buy_price'] : $inv['cost_price'];
                    $unitCost = (int)round(($stockBefore*$oldCost+$value+$share)/$stockAfter);
                    db_exec("UPDATE inventory SET stock=?, buy_price=?, cost_price=?, updated_at=datetime('now','localtime') WHERE id=?",
                        [$stockAfter,$unitCost,$unitCost,$poItem['inventory_id']]);

                    $movement = db_insert('stock_transactions', [
                        'inventory_id'   => $poItem['inventory_id'],
                        'type'           => 'masuk',
                        'quantity'       => $receivedQty,
                        'stock_before'   => $stockBefore,
                        'stock_after'    => $stockAfter,
                        'reference_type' => 'purchase_order',
                        'reference_id'   => $poId,
                        'unit_price'     => (float)$poItem['unit_price'],
                        'notes'          => "Penerimaan PO #{$po['po_number']}",
                        'user_id'        => $user['id'],
                    ]);
                    $movements[] = $movement;
                    StockUnits::adjust($inv, $receivedQty, $receiveItem['serial_numbers'] ?? [], $movement);
                } elseif (!empty($receiveItem['serial_numbers'])) {
                    throw new DomainException('Hubungkan item PO ke persediaan sebelum memasukkan nomor seri.');
                }
            }
            $receipt=['po_id'=>$poId,'received_by'=>$user['id'],'evidence'=>$proof,'damaged'=>$damage,
                'lines'=>json_encode($lines,JSON_THROW_ON_ERROR),'amount'=>$batchValue+$freight,'freight'=>$freight];
            if (!$receivedAny) {
                if (!$damage) throw new DomainException('Belum ada barang yang diterima.');
                $receiptId=db_insert('po_receipts',$receipt);
                logAudit('reject','purchase_orders',$poId,null,['receipt'=>$receiptId]);
                return [['status'=>$po['status'],'amount'=>0],'Kiriman ditolak, stok dan kewajiban tidak berubah.'];
            }

            // Check if all items fully received
            $pendingItems = db_one(
                "SELECT COUNT(*) AS c FROM purchase_order_items WHERE po_id = ? AND received_qty < quantity",
                [$poId]
            )['c'];

            $newStatus = $pendingItems > 0 ? 'partial' : 'received';
            $updateData = ['status' => $newStatus];
            if ($newStatus === 'received') {
                $updateData['received_date'] = date('Y-m-d H:i:s');
            }
            db_update('purchase_orders', $updateData, 'id = ?', [$poId]);

            $ref = Checkout::postFinance('persediaan','Penerimaan PO #'.$po['po_number'],
                $batchValue+$freight,null,$poId,$data['request_id']);
            db_insert('po_receipts',$receipt+['finance_log_id'=>$ref]);
            foreach ($movements as $movement) {
                db_exec('INSERT INTO finance_stock_movements (movement_id,finance_log_id) VALUES (?,?)',[$movement,$ref]);
            }
            logAudit('receive','purchase_orders',$poId,null,['status'=>$newStatus,'amount'=>$batchValue+$freight]);
            return [['status'=>$newStatus,'finance_log_id'=>$ref,'amount'=>$batchValue+$freight],
                $newStatus === 'received' ? 'Semua item PO diterima' : 'Penerimaan sebagian tersimpan'];
        });
    }

    jsonError('Action tidak valid', 400);
}

// ── PUT: Update PO header ─────────────────────────────────────────────────────
if ($method === 'PUT') {
    $id = (int)($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$id]);
    if (!$po) jsonError('PO tidak ditemukan', 404);
    if ($po['status'] !== 'draft') jsonError('PO terkunci.');

    $update = [];
    if (isset($data['supplier_id'])) {
        $supplier=(int)$data['supplier_id'];
        if (!db_one('SELECT 1 FROM suppliers WHERE id=? AND is_active=1',[$supplier])) jsonError('Pemasok tidak aktif.');
        $update['supplier_id']=$supplier;
    }
    if (isset($data['expected_date'])) $update['expected_date'] = $data['expected_date'];
    if (isset($data['shipping_cost'])) {
        $cost = filter_var($data['shipping_cost'],FILTER_VALIDATE_INT);
        if ($cost === false || $cost < 0) jsonError('Ongkir tidak valid.');
        $update['shipping_cost'] = $cost;
        $update['total'] = (float)$po['subtotal'] + (float)$data['shipping_cost'];
    }
    if (isset($data['notes'])) $update['notes'] = trim($data['notes']);

    if (empty($update)) jsonError('Tidak ada data yang diubah');

    if (!db_update('purchase_orders',$update,"id=? AND status='draft'",[$id])) jsonError('PO terkunci.',409);
    jsonSuccess(null, 'PO berhasil diperbarui');
}

// ── DELETE ─────────────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    requireRole(['admin']);
    $id = (int)($_GET['id'] ?? 0);
    $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$id]);
    if (!$po) jsonError('PO tidak ditemukan', 404);

    if (!db_delete('purchase_orders', "id=? AND status='draft'", [$id])) {
        jsonError('PO yang sudah diterima tidak bisa dihapus',409);
    }
    logAudit('delete', 'purchase_orders', $id, $po, null);
    jsonSuccess(null, 'PO berhasil dihapus');
}

jsonError('Method tidak diizinkan', 405);
