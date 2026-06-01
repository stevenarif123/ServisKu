<?php
// =============================================================================
// ServisKu - API: Inventory CRUD + Stock Management
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/pricing.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── GET ───────────────────────────────────────────────────────────────────────
if ($method === 'GET') {

    if ($action === 'price_suggestion') {
        $suggestion = calculateInventoryPriceSuggestionFromPayload($_GET);
        jsonSuccess($suggestion);
    }

    if ($action === 'search') {
        $q     = trim($_GET['q'] ?? '');
        $limit = (int) ($_GET['limit'] ?? 15);
        if (empty($q)) { jsonSuccess([]); }
        $rows = db_query(
            "SELECT id, name, category, stock, sell_price, unit, sku, has_serial
             FROM inventory
             WHERE (name LIKE ? OR sku LIKE ? OR category LIKE ?) AND is_active = 1 AND stock > 0
             ORDER BY name ASC LIMIT ?",
            ["%{$q}%", "%{$q}%", "%{$q}%", $limit]
        );
        jsonSuccess($rows);
    }

    if ($action === 'low_stock') {
        $rows = db_query(
            "SELECT id, name, category, stock, min_stock, unit, sku
             FROM inventory WHERE stock <= min_stock AND is_active = 1 ORDER BY stock ASC"
        );
        jsonSuccess($rows);
    }

    if ($action === 'detail') {
        $id  = (int) ($_GET['id'] ?? 0);
        $row = db_one("SELECT * FROM inventory WHERE id = ?", [$id]);
        if (!$row) jsonError('Item tidak ditemukan', 404);

        // Riwayat transaksi stok
        $row['transactions'] = db_query(
            "SELECT st.*, u.full_name AS user_name
             FROM stock_transactions st JOIN users u ON u.id = st.user_id
             WHERE st.inventory_id = ? ORDER BY st.created_at DESC LIMIT 30",
            [$id]
        );

        // Serial numbers
        $row['serial_numbers'] = db_query(
            "SELECT * FROM serial_numbers WHERE inventory_id = ? ORDER BY status ASC, created_at DESC LIMIT 50",
            [$id]
        );

        jsonSuccess($row);
    }

    // List semua inventory
    $page      = max(1, (int) ($_GET['page'] ?? 1));
    $perPage   = (int) ($_GET['per_page'] ?? 25);
    $search    = trim($_GET['search'] ?? '');
    $category  = trim($_GET['category'] ?? '');
    $filter    = trim($_GET['filter'] ?? '');

    $where  = ['is_active = 1'];
    $params = [];

    if ($search) {
        $where[]  = "(name LIKE ? OR sku LIKE ? OR category LIKE ?)";
        $params   = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
    }
    if ($category) {
        $where[]  = "category = ?";
        $params[] = $category;
    }
    if ($filter === 'low_stock') {
        $where[] = "stock <= min_stock";
    }

    $whereStr = 'WHERE ' . implode(' AND ', $where);
    $total    = db_one("SELECT COUNT(*) as c FROM inventory {$whereStr}", $params)['c'];
    $pag      = paginate($total, $page, $perPage);

    $rows = db_query(
        "SELECT id, name, category, sku, stock, min_stock, unit,
                buy_price, sell_price, location, has_serial, is_active
         FROM inventory {$whereStr}
         ORDER BY category ASC, name ASC
         LIMIT ? OFFSET ?",
        [...$params, $perPage, $pag['offset']]
    );

    // Ambil daftar kategori untuk filter
    $categories = db_query("SELECT DISTINCT category FROM inventory WHERE is_active = 1 AND category != '' ORDER BY category");

    jsonSuccess([
        'items'      => $rows,
        'pagination' => $pag,
        'categories' => array_column($categories, 'category'),
        'summary'    => [
            'total'     => $total,
            'low_stock' => db_one("SELECT COUNT(*) as c FROM inventory WHERE stock <= min_stock AND is_active = 1")['c'],
        ],
    ]);
}

// ── POST (Create) ─────────────────────────────────────────────────────────────
if ($method === 'POST') {
    requireRole(['admin', 'kasir']);

    if ($action === 'stock_in' || $action === 'stock_out' || $action === 'stock_adjust') {
        $inventoryId = (int) ($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $qty  = (int) ($data['quantity'] ?? 0);
        $note = trim($data['notes'] ?? '');
        $user = currentUser();

        if (!$inventoryId) jsonError('ID inventory wajib diisi');
        if ($qty <= 0)     jsonError('Jumlah harus lebih dari 0');

        $item = db_one("SELECT * FROM inventory WHERE id = ?", [$inventoryId]);
        if (!$item) jsonError('Item tidak ditemukan', 404);

        $oldStock = (int) $item['stock'];
        $newStock = match ($action) {
            'stock_in'     => $oldStock + $qty,
            'stock_out'    => $oldStock - $qty,
            'stock_adjust' => $qty, // qty = stok akhir
            default        => $oldStock,
        };

        if ($newStock < 0) jsonError("Stok tidak cukup. Stok saat ini: {$oldStock}");

        // Gunakan atomic update untuk mencegah race condition
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($action === 'stock_out') {
                // Atomic check-and-decrement
                $affected = db_exec(
                    "UPDATE inventory SET stock = stock - ?, updated_at = datetime('now','localtime') WHERE id = ? AND stock >= ?",
                    [$qty, $inventoryId, $qty]
                );
                if ($affected === 0) {
                    throw new RuntimeException("Stok tidak cukup. Stok saat ini mungkin sudah berubah.");
                }
            } elseif ($action === 'stock_in') {
                db_exec(
                    "UPDATE inventory SET stock = stock + ?, updated_at = datetime('now','localtime') WHERE id = ?",
                    [$qty, $inventoryId]
                );
            } else {
                // stock_adjust: set langsung
                db_update('inventory', ['stock' => $newStock], 'id = ?', [$inventoryId]);
            }

            $transType = match($action) {
                'stock_in'     => 'masuk',
                'stock_out'    => 'keluar',
                'stock_adjust' => 'adjustment',
                default        => 'masuk',
            };

            db_insert('stock_transactions', [
                'inventory_id'      => $inventoryId,
                'type'              => $transType,
                'quantity'          => $qty,
                'stock_before'      => $oldStock,
                'stock_after'       => $newStock,
                'reference_type'    => $data['reference_type'] ?? 'manual',
                'reference_id'      => $data['reference_id'] ?? null,
                'unit_price'        => $data['unit_price'] ?? $item['buy_price'],
                'notes'             => $note,
                'user_id'           => $user['id'],
            ]);

            // Handle serial numbers jika ada
            if (!empty($data['serial_numbers']) && $item['has_serial']) {
                $sns = is_array($data['serial_numbers']) ? $data['serial_numbers'] : explode("\n", $data['serial_numbers']);
                foreach ($sns as $sn) {
                    $sn = trim($sn);
                    if (empty($sn)) continue;
                    if ($action === 'stock_in') {
                        db_insert('serial_numbers', [
                            'inventory_id' => $inventoryId,
                            'serial_number' => $sn,
                            'status'       => 'tersedia',
                        ]);
                    }
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            jsonError(APP_DEBUG ? $e->getMessage() : "Gagal update stok");
        }

        logAudit('stock_' . $action, 'inventory', $inventoryId, ['stock' => $oldStock], ['stock' => $newStock]);
        jsonSuccess(['stock_before' => $oldStock, 'stock_after' => $newStock],
            "Stok berhasil diupdate: {$oldStock} → {$newStock} {$item['unit']}");
    }

    // Create item baru
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $name = trim($data['name'] ?? '');
    if (empty($name)) jsonError('Nama item wajib diisi');

    $sku = trim($data['sku'] ?? '') ?: generateSKU($data['category'] ?? '');
    $priceSuggestion = calculateInventoryPriceSuggestionFromPayload($data);
    $buyPrice = (float) $priceSuggestion['hpp'];
    $submittedSellPrice = normalizeInventoryPricingNumber($data['sell_price'] ?? 0);
    $sellPrice = $submittedSellPrice > 0 ? $submittedSellPrice : (float) $priceSuggestion['harga_jual_saran'];

    $id = db_insert('inventory', [
        'name'       => $name,
        'category'   => trim($data['category'] ?? ''),
        'sku'        => $sku,
        'unit'       => $data['unit'] ?? 'pcs',
        'stock'      => (int) ($data['stock'] ?? 0),
        'min_stock'  => (int) ($data['min_stock'] ?? 0),
        'buy_price'  => $buyPrice,
        'sell_price' => $sellPrice,
        'location'   => trim($data['location'] ?? ''),
        'has_serial' => !empty($data['has_serial']) ? 1 : 0,
        'notes'      => trim($data['notes'] ?? ''),
    ]);

    // Log transaksi awal jika ada stok
    if ((int)($data['stock'] ?? 0) > 0) {
        $user = currentUser();
        db_insert('stock_transactions', [
            'inventory_id'   => $id,
            'type'           => 'masuk',
            'quantity'       => (int)$data['stock'],
            'stock_before'   => 0,
            'stock_after'    => (int)$data['stock'],
            'reference_type' => 'initial',
            'unit_price'     => $buyPrice,
            'notes'          => 'Stok awal',
            'user_id'        => $user['id'],
        ]);
    }

    logAudit('create', 'inventory', $id, null, ['name' => $name]);
    jsonSuccess(['id' => $id, 'sku' => $sku], "Item '{$name}' berhasil ditambahkan");
}

// ── PUT (Update) ──────────────────────────────────────────────────────────────
if ($method === 'PUT') {
    requireRole(['admin', 'kasir']);
    $id   = (int) ($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $old  = db_one("SELECT * FROM inventory WHERE id = ?", [$id]);
    if (!$old) jsonError('Item tidak ditemukan', 404);

    $name = trim($data['name'] ?? $old['name']);
    if (empty($name)) jsonError('Nama item wajib diisi');

    if (isset($data['stock']) && (int)$data['stock'] < 0) {
        jsonError('Stok tidak boleh negatif');
    }

    $oldStock = (int)($old['stock'] ?? 0);
    $newStock = isset($data['stock']) ? (int)$data['stock'] : $oldStock;
    $pricePayload = $data;
    if (!array_key_exists('buy_price', $pricePayload)) {
        $pricePayload['buy_price'] = $old['buy_price'];
    }
    $priceSuggestion = calculateInventoryPriceSuggestionFromPayload($pricePayload);
    $buyPrice = array_key_exists('buy_price', $data) ? (float) $priceSuggestion['hpp'] : (float) $old['buy_price'];
    $submittedSellPrice = array_key_exists('sell_price', $data)
        ? normalizeInventoryPricingNumber($data['sell_price'])
        : (float) $old['sell_price'];
    $sellPrice = $submittedSellPrice > 0 ? $submittedSellPrice : (float) $priceSuggestion['harga_jual_saran'];

    db_update('inventory', [
        'name'       => $name,
        'category'   => trim($data['category'] ?? $old['category']),
        'sku'        => trim($data['sku'] ?? $old['sku']),
        'unit'       => $data['unit'] ?? $old['unit'],
        'stock'      => $newStock,
        'min_stock'  => (int) ($data['min_stock'] ?? $old['min_stock']),
        'buy_price'  => $buyPrice,
        'sell_price' => $sellPrice,
        'location'   => trim($data['location'] ?? $old['location']),
        'has_serial' => isset($data['has_serial']) ? (int)$data['has_serial'] : $old['has_serial'],
        'notes'      => trim($data['notes'] ?? $old['notes']),
    ], 'id = ?', [$id]);

    if ($newStock !== $oldStock) {
        $user = currentUser();
        db_insert('stock_transactions', [
            'inventory_id'   => $id,
            'type'           => 'adjustment',
            'quantity'       => abs($newStock - $oldStock),
            'stock_before'   => $oldStock,
            'stock_after'    => $newStock,
            'reference_type' => 'manual_edit',
            'reference_id'   => null,
            'unit_price'     => $buyPrice,
            'notes'          => 'Penyesuaian stok dari form edit item',
            'user_id'        => $user['id'],
        ]);
    }

    logAudit('update', 'inventory', $id, $old, ['name' => $name, 'stock' => $newStock]);
    jsonSuccess(['id' => $id], "Item '{$name}' berhasil diperbarui");
}

// ── DELETE (Soft) ─────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    requireRole(['admin']);
    $id  = (int) ($_GET['id'] ?? 0);
    $old = db_one("SELECT name, stock FROM inventory WHERE id = ?", [$id]);
    if (!$old) jsonError('Item tidak ditemukan', 404);
    db_update('inventory', ['is_active' => 0], 'id = ?', [$id]);
    logAudit('delete', 'inventory', $id, $old, null);
    jsonSuccess(null, "Item '{$old['name']}' dihapus (arsip)");
}

jsonError('Method tidak diizinkan', 405);
