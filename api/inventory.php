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
require_once BASE_PATH . '/includes/stock-availability.php';
require_once BASE_PATH . '/includes/stock-units.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
if (in_array($_SERVER['REQUEST_METHOD'] ?? '', ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
    StockAvailability::guardEdits(db());
}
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
        StockAvailability::view(db());
        $rows = db_query(
            "SELECT i.id, name, category, f.available AS stock, sell_price, unit, sku, has_serial
             FROM inventory i JOIN servisku_free_stock f ON f.id=i.id
             WHERE (name LIKE ? OR sku LIKE ? OR category LIKE ?) AND is_active = 1 AND f.available > 0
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

    if ($action === 'serial_history') {
        $id = (int)($_GET['id'] ?? 0);
        $serialId = (int)($_GET['serial_id'] ?? 0);
        if (!db_one('SELECT 1 FROM serial_numbers WHERE inventory_id=? AND id=?', [$id,$serialId])) {
            jsonError('Nomor seri tidak ditemukan.', 404);
        }
        if (!db_one("SELECT 1 FROM sqlite_master WHERE type='table' AND name='stock_events'")) jsonSuccess([]);
        jsonSuccess(db_query("SELECT e.kind, e.created_at, e.reference_type, e.reference_id,
            COALESCE(s.service_number, r.sale_number, p.po_number,
                CASE WHEN e.reference_type='correction' THEN 'Koreksi #' || e.reference_id END) AS document_number
            FROM stock_events e
            LEFT JOIN services s ON e.reference_type='service' AND s.id=e.reference_id
            LEFT JOIN sales_transactions r ON e.reference_type='sale' AND r.id=e.reference_id
            LEFT JOIN stock_transactions t ON e.reference_type='stock' AND t.id=e.reference_id
            LEFT JOIN purchase_orders p ON t.reference_type='purchase_order' AND p.id=t.reference_id
            WHERE e.inventory_id=? AND e.serial_id=? ORDER BY e.id DESC", [$id,$serialId]));
    }

    if ($action === 'detail') {
        $id  = (int) ($_GET['id'] ?? 0);
        $row = db_one("SELECT * FROM inventory WHERE id = ?", [$id]);
        if (!$row) jsonError('Item tidak ditemukan', 404);

        StockAvailability::view(db());
        $row['balance'] = db_one('SELECT * FROM servisku_free_stock WHERE id=?', [$id]);

        // Riwayat transaksi stok
        $row['transactions'] = db_query(
            "SELECT st.*, u.full_name AS user_name
             FROM stock_transactions st JOIN users u ON u.id = st.user_id
             WHERE st.inventory_id = ? ORDER BY st.created_at DESC LIMIT 30",
            [$id]
        );

        // Serial numbers
        $row['serial_numbers'] = db_query(
            "SELECT id, serial_number, status
             FROM serial_numbers WHERE inventory_id = ? ORDER BY status ASC, id DESC",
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
        $qty = filter_var($data['quantity'] ?? null, FILTER_VALIDATE_INT);
        $note = trim($data['notes'] ?? '');
        $user = currentUser();

        if (!$inventoryId) jsonError('ID inventory wajib diisi');
        if ($qty === false || $qty < 0 || ($qty === 0 && $action !== 'stock_adjust')) jsonError('Jumlah harus lebih dari 0');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_exec('UPDATE inventory SET stock=stock WHERE id=?', [$inventoryId]);
            $item = db_one('SELECT * FROM inventory WHERE id=? AND is_active=1', [$inventoryId]);
            if (!$item) throw new DomainException('Item tidak ditemukan.');
            $oldStock = (int)$item['stock'];
            $newStock = match ($action) {
                'stock_in' => $oldStock + $qty,
                'stock_out' => $oldStock - $qty,
                'stock_adjust' => $qty,
            };
            $delta = $newStock - $oldStock;
            if (!$delta) throw new DomainException('Stok tidak berubah.');
            $balance = db_one('SELECT available FROM servisku_free_stock WHERE id=?', [$inventoryId]);
            if ($delta < 0 && $balance['available'] < -$delta) throw new DomainException('Stok bebas tidak cukup.');
            db_update('inventory', ['stock'=>$newStock], 'id=?', [$inventoryId]);

            $transType = match($action) {
                'stock_in'     => 'masuk',
                'stock_out'    => 'keluar',
                'stock_adjust' => 'adjustment',
                default        => 'masuk',
            };

            $movement = db_insert('stock_transactions', [
                'inventory_id'      => $inventoryId,
                'type'              => $transType,
                'quantity'          => abs($delta),
                'stock_before'      => $oldStock,
                'stock_after'       => $newStock,
                'reference_type'    => 'manual',
                'reference_id'      => null,
                'unit_price'        => $data['unit_price'] ?? $item['buy_price'],
                'notes'             => $note,
                'user_id'           => $user['id'],
            ]);

            StockUnits::adjust($item, $delta, $data['serial_numbers'] ?? [], $movement);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            jsonError($e instanceof DomainException || APP_DEBUG ? $e->getMessage() : 'Gagal update stok');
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

    $initial = filter_var($data['stock'] ?? 0, FILTER_VALIDATE_INT);
    if ($initial === false || $initial < 0) jsonError('Stok awal tidak valid.');
    db()->beginTransaction();
    try {
        $id = db_insert('inventory', [
            'name'       => $name,
            'category'   => trim($data['category'] ?? ''),
            'sku'        => $sku,
            'unit'       => $data['unit'] ?? 'pcs',
            'stock'      => $initial,
            'min_stock'  => (int) ($data['min_stock'] ?? 0),
            'buy_price'  => $buyPrice,
            'sell_price' => $sellPrice,
            'location'   => trim($data['location'] ?? ''),
            'has_serial' => !empty($data['has_serial']) ? 1 : 0,
            'notes'      => trim($data['notes'] ?? ''),
        ]);

        // Log transaksi awal jika ada stok
        $movement = 0;
        if ($initial > 0) {
            $user = currentUser();
            $movement = db_insert('stock_transactions', [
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
        StockUnits::adjust(['id'=>$id, 'has_serial'=>!empty($data['has_serial'])],
            $initial, $data['serial_numbers'] ?? [], $movement);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        jsonError($e instanceof DomainException || APP_DEBUG ? $e->getMessage() : 'Item gagal disimpan.');
    }

    logAudit('create', 'inventory', $id, null, ['name' => $name]);
    jsonSuccess(['id' => $id, 'sku' => $sku], "Item '{$name}' berhasil ditambahkan");
}

// ── PUT (Update) ──────────────────────────────────────────────────────────────
if ($method === 'PUT') {
    requireRole(['admin', 'kasir']);
    $id   = (int) ($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $old  = db_one("SELECT * FROM inventory WHERE id = ?", [$id]);
    if (!$old) jsonError('Item tidak ditemukan', 404);

    $name = trim($data['name'] ?? $old['name']);
    if (empty($name)) jsonError('Nama item wajib diisi');

    if (isset($data['stock']) && (int)$data['stock'] < 0) {
        jsonError('Stok tidak boleh negatif');
    }

    $oldStock = (int)($old['stock'] ?? 0);
    $newStock = filter_var($data['stock'] ?? $oldStock, FILTER_VALIDATE_INT);
    if ($newStock === false) jsonError('Stok tidak valid.');
    $tracked = filter_var($data['has_serial'] ?? $old['has_serial'], FILTER_VALIDATE_INT);
    if (!in_array($tracked, [0, 1], true)) jsonError('Pilihan pelacakan tidak valid.');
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

    db()->beginTransaction();
    try {
        StockUnits::requireSchema();
        $locked = db_exec('UPDATE inventory SET stock=stock WHERE id=? AND stock=? AND has_serial=?',
            [$id,$oldStock,$old['has_serial']]);
        if (!$locked) throw new DomainException('Stok berubah. Muat ulang item.');
        if ($tracked !== (int)$old['has_serial'] && ($oldStock || $newStock ||
            db_one('SELECT 1 FROM serial_numbers WHERE inventory_id=?', [$id]))) {
            throw new DomainException('Pelacakan hanya bisa diubah pada stok kosong tanpa riwayat nomor seri.');
        }
        if ($tracked && $oldStock !== $newStock) throw new DomainException('Gunakan menu stok masuk atau keluar untuk item berserial.');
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
            'has_serial' => $tracked,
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
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        jsonError($e instanceof DomainException || APP_DEBUG ? $e->getMessage() : 'Periksa saldo stok dan reservasi.');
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
