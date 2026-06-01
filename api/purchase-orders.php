<?php
// =============================================================================
// ServisKu - API: Purchase Orders (PO ke Supplier)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$method = $_SERVER['REQUEST_METHOD'];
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

    // Create PO
    if ($action === 'create') {
        $supplierId = (int)($data['supplier_id'] ?? 0);
        if (!$supplierId) jsonError('Supplier wajib dipilih');

        $supplier = db_one("SELECT id FROM suppliers WHERE id = ? AND is_active = 1", [$supplierId]);
        if (!$supplier) jsonError('Supplier tidak ditemukan', 404);

        $poNumber = generatePONumber();
        $poId = db_insert('purchase_orders', [
            'po_number'     => $poNumber,
            'supplier_id'   => $supplierId,
            'status'        => 'draft',
            'expected_date' => $data['expected_date'] ?? null,
            'shipping_cost' => (float)($data['shipping_cost'] ?? 0),
            'notes'         => trim($data['notes'] ?? ''),
            'created_by'    => $user['id'],
        ]);

        logAudit('create', 'purchase_orders', $poId, null, ['po_number' => $poNumber]);
        jsonSuccess(['id' => $poId, 'po_number' => $poNumber], 'PO berhasil dibuat');
    }

    // Add item to PO
    if ($action === 'add_item') {
        $poId = (int)($data['po_id'] ?? 0);
        $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po) jsonError('PO tidak ditemukan', 404);
        if ($po['status'] === 'received') jsonError('PO sudah diterima, tidak bisa diubah');

        $inventoryId = (int)($data['inventory_id'] ?? 0);
        $itemName = trim($data['item_name'] ?? '');
        $qty = (int)($data['quantity'] ?? 1);
        $unitPrice = (float)($data['unit_price'] ?? 0);

        if ($inventoryId) {
            $inv = db_one("SELECT id, name FROM inventory WHERE id = ?", [$inventoryId]);
            if (!$inv) jsonError('Item inventory tidak ditemukan', 404);
            if (empty($itemName)) $itemName = $inv['name'];
        }

        if (empty($itemName)) jsonError('Nama item wajib diisi');
        if ($qty <= 0) jsonError('Quantity harus lebih dari 0');
        if ($unitPrice < 0) jsonError('Harga satuan tidak valid');

        $lineTotal = $qty * $unitPrice;

        $itemId = db_insert('purchase_order_items', [
            'po_id'        => $poId,
            'inventory_id' => $inventoryId ?: null,
            'item_name'    => $itemName,
            'quantity'     => $qty,
            'unit_price'   => $unitPrice,
            'line_total'   => $lineTotal,
            'notes'        => trim($data['notes'] ?? ''),
        ]);

        $totals = recalcPO($poId);
        jsonSuccess(['item_id' => $itemId, 'totals' => $totals], 'Item ditambahkan ke PO');
    }

    // Remove item from PO
    if ($action === 'remove_item') {
        $itemId = (int)($data['item_id'] ?? 0);
        $item = db_one("SELECT * FROM purchase_order_items WHERE id = ?", [$itemId]);
        if (!$item) jsonError('Item tidak ditemukan', 404);

        $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$item['po_id']]);
        if ($po['status'] === 'received') jsonError('PO sudah diterima, tidak bisa diubah');

        db_delete('purchase_order_items', 'id = ?', [$itemId]);
        $totals = recalcPO($item['po_id']);
        jsonSuccess(['totals' => $totals], 'Item dihapus dari PO');
    }

    // Update status PO
    if ($action === 'update_status') {
        $poId = (int)($data['po_id'] ?? 0);
        $newStatus = trim($data['status'] ?? '');
        $validStatuses = ['draft', 'ordered', 'partial', 'received', 'cancelled'];

        if (!in_array($newStatus, $validStatuses)) jsonError('Status tidak valid');

        $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po) jsonError('PO tidak ditemukan', 404);

        $updateData = ['status' => $newStatus];
        if ($newStatus === 'received') {
            $updateData['received_date'] = date('Y-m-d H:i:s');
        }

        db_update('purchase_orders', $updateData, 'id = ?', [$poId]);
        logAudit('update', 'purchase_orders', $poId, ['status' => $po['status']], ['status' => $newStatus]);
        jsonSuccess(null, 'Status PO diperbarui ke: ' . $newStatus);
    }

    // Receive items — update stock
    if ($action === 'receive_items') {
        $poId = (int)($data['po_id'] ?? 0);
        $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$poId]);
        if (!$po) jsonError('PO tidak ditemukan', 404);
        if ($po['status'] === 'cancelled') jsonError('PO sudah dibatalkan');

        $items = $data['items'] ?? [];
        if (empty($items)) jsonError('Data item penerimaan wajib diisi');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $allReceived = true;

            foreach ($items as $receiveItem) {
                $itemId = (int)($receiveItem['item_id'] ?? 0);
                $receivedQty = (int)($receiveItem['received_qty'] ?? 0);
                if ($itemId <= 0 || $receivedQty <= 0) continue;

                $poItem = db_one("SELECT * FROM purchase_order_items WHERE id = ? AND po_id = ?", [$itemId, $poId]);
                if (!$poItem) continue;

                $newReceivedQty = (int)$poItem['received_qty'] + $receivedQty;
                if ($newReceivedQty > (int)$poItem['quantity']) {
                    throw new RuntimeException("Qty diterima melebihi qty order untuk item: {$poItem['item_name']}");
                }

                // Update received qty
                db_exec(
                    "UPDATE purchase_order_items SET received_qty = ? WHERE id = ?",
                    [$newReceivedQty, $itemId]
                );

                // Update stock jika linked ke inventory
                if ($poItem['inventory_id']) {
                    $inv = db_one("SELECT id, stock, name, unit FROM inventory WHERE id = ?", [$poItem['inventory_id']]);
                    if ($inv) {
                        $stockBefore = (int)$inv['stock'];
                        $stockAfter = $stockBefore + $receivedQty;

                        db_exec("UPDATE inventory SET stock = stock + ?, updated_at = datetime('now','localtime') WHERE id = ?",
                            [$receivedQty, $poItem['inventory_id']]);

                        db_insert('stock_transactions', [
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
                    }
                }

                if ($newReceivedQty < (int)$poItem['quantity']) {
                    $allReceived = false;
                }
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

            // BUG 28 fix: Catat pengeluaran berdasarkan nilai item yang diterima batch ini
            // (bukan total PO, agar partial receipt juga tercatat)
            $batchValue = 0;
            foreach ($items as $receiveItem) {
                $itemId = (int)($receiveItem['item_id'] ?? 0);
                $receivedQty = (int)($receiveItem['received_qty'] ?? 0);
                if ($itemId <= 0 || $receivedQty <= 0) continue;
                $poItem = db_one("SELECT unit_price FROM purchase_order_items WHERE id = ?", [$itemId]);
                if ($poItem) $batchValue += $receivedQty * (float)$poItem['unit_price'];
            }

            if ($batchValue > 0) {
                // Tambahkan proporsi ongkir jika fully received
                $shippingPortion = 0;
                if ($newStatus === 'received') {
                    $shippingPortion = (float)($po['shipping_cost'] ?? 0);
                }
                db_insert('finance_logs', [
                    'type'        => 'pengeluaran',
                    'description' => "Penerimaan PO #{$po['po_number']}" . ($newStatus === 'received' ? ' (Lunas + Ongkir)' : ' (Partial)'),
                    'amount'      => $batchValue + $shippingPortion,
                    'period'      => date('Y-m'),
                    'user_id'     => $user['id'],
                ]);
            }

            $pdo->commit();

            logAudit('receive', 'purchase_orders', $poId, null, ['status' => $newStatus]);
            jsonSuccess(['status' => $newStatus], $newStatus === 'received' ? 'Semua item PO diterima' : 'Penerimaan partial tersimpan');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            jsonError(APP_DEBUG ? $e->getMessage() : 'Gagal memproses penerimaan');
        }
    }

    jsonError('Action tidak valid', 400);
}

// ── PUT: Update PO header ─────────────────────────────────────────────────────
if ($method === 'PUT') {
    $id = (int)($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$id]);
    if (!$po) jsonError('PO tidak ditemukan', 404);
    if ($po['status'] === 'received') jsonError('PO sudah diterima, tidak bisa diubah');

    $update = [];
    if (isset($data['expected_date'])) $update['expected_date'] = $data['expected_date'];
    if (isset($data['shipping_cost'])) {
        $update['shipping_cost'] = (float)$data['shipping_cost'];
        $update['total'] = (float)$po['subtotal'] + (float)$data['shipping_cost'];
    }
    if (isset($data['notes'])) $update['notes'] = trim($data['notes']);

    if (empty($update)) jsonError('Tidak ada data yang diubah');

    db_update('purchase_orders', $update, 'id = ?', [$id]);
    jsonSuccess(null, 'PO berhasil diperbarui');
}

// ── DELETE ─────────────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    requireRole(['admin']);
    $id = (int)($_GET['id'] ?? 0);
    $po = db_one("SELECT * FROM purchase_orders WHERE id = ?", [$id]);
    if (!$po) jsonError('PO tidak ditemukan', 404);

    if ($po['status'] === 'received') {
        jsonError('PO yang sudah diterima tidak bisa dihapus');
    }

    db_delete('purchase_order_items', 'po_id = ?', [$id]);
    db_delete('purchase_orders', 'id = ?', [$id]);
    logAudit('delete', 'purchase_orders', $id, $po, null);
    jsonSuccess(null, 'PO berhasil dihapus');
}

jsonError('Method tidak diizinkan', 405);
