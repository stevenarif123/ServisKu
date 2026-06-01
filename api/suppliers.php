<?php
// =============================================================================
// ServisKu - API: Suppliers CRUD
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── GET ───────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    if ($action === 'search') {
        $q = trim($_GET['q'] ?? '');
        $limit = (int)($_GET['limit'] ?? 10);
        if (empty($q)) jsonSuccess([]);
        $rows = db_query(
            "SELECT id, name, contact_person, phone, email
             FROM suppliers WHERE is_active = 1 AND (name LIKE ? OR contact_person LIKE ? OR phone LIKE ?)
             ORDER BY name ASC LIMIT ?",
            ["%{$q}%", "%{$q}%", "%{$q}%", $limit]
        );
        jsonSuccess($rows);
    }

    if ($action === 'detail') {
        $id = (int)($_GET['id'] ?? 0);
        $row = db_one("SELECT * FROM suppliers WHERE id = ?", [$id]);
        if (!$row) jsonError('Supplier tidak ditemukan', 404);

        // Riwayat PO
        $row['purchase_orders'] = db_query(
            "SELECT id, po_number, status, order_date, total, received_date
             FROM purchase_orders WHERE supplier_id = ?
             ORDER BY created_at DESC LIMIT 20",
            [$id]
        );

        // Total pembelian
        $row['stats'] = db_one(
            "SELECT COUNT(*) AS total_po,
                    COALESCE(SUM(CASE WHEN status = 'received' THEN total ELSE 0 END), 0) AS total_spent
             FROM purchase_orders WHERE supplier_id = ?",
            [$id]
        );

        jsonSuccess($row);
    }

    // List semua supplier
    $search = trim($_GET['search'] ?? '');
    $where = ['is_active = 1'];
    $params = [];
    if ($search) {
        $where[] = "(name LIKE ? OR contact_person LIKE ? OR phone LIKE ?)";
        $params = ["%{$search}%", "%{$search}%", "%{$search}%"];
    }
    $whereStr = 'WHERE ' . implode(' AND ', $where);
    $rows = db_query(
        "SELECT s.*, 
                (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.id) AS total_po,
                (SELECT COALESCE(SUM(po.total), 0) FROM purchase_orders po WHERE po.supplier_id = s.id AND po.status = 'received') AS total_spent
         FROM suppliers s {$whereStr}
         ORDER BY s.name ASC",
        $params
    );
    jsonSuccess($rows);
}

// ── POST ──────────────────────────────────────────────────────────────────────
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $name = trim($data['name'] ?? '');
    if (empty($name)) jsonError('Nama supplier wajib diisi');

    $id = db_insert('suppliers', [
        'name'           => $name,
        'contact_person' => trim($data['contact_person'] ?? ''),
        'phone'          => trim($data['phone'] ?? ''),
        'email'          => trim($data['email'] ?? ''),
        'address'        => trim($data['address'] ?? ''),
        'notes'          => trim($data['notes'] ?? ''),
    ]);

    logAudit('create', 'suppliers', $id, null, ['name' => $name]);
    jsonSuccess(['id' => $id], "Supplier '{$name}' berhasil ditambahkan");
}

// ── PUT ───────────────────────────────────────────────────────────────────────
if ($method === 'PUT') {
    $id = (int)($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $old = db_one("SELECT * FROM suppliers WHERE id = ?", [$id]);
    if (!$old) jsonError('Supplier tidak ditemukan', 404);

    $name = trim($data['name'] ?? $old['name']);
    if (empty($name)) jsonError('Nama supplier wajib diisi');

    db_update('suppliers', [
        'name'           => $name,
        'contact_person' => trim($data['contact_person'] ?? $old['contact_person'] ?? ''),
        'phone'          => trim($data['phone'] ?? $old['phone'] ?? ''),
        'email'          => trim($data['email'] ?? $old['email'] ?? ''),
        'address'        => trim($data['address'] ?? $old['address'] ?? ''),
        'notes'          => trim($data['notes'] ?? $old['notes'] ?? ''),
    ], 'id = ?', [$id]);

    logAudit('update', 'suppliers', $id, $old, ['name' => $name]);
    jsonSuccess(['id' => $id], "Supplier '{$name}' berhasil diperbarui");
}

// ── DELETE (soft) ─────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    requireRole(['admin']);
    $id = (int)($_GET['id'] ?? 0);
    $old = db_one("SELECT * FROM suppliers WHERE id = ?", [$id]);
    if (!$old) jsonError('Supplier tidak ditemukan', 404);

    db_update('suppliers', ['is_active' => 0], 'id = ?', [$id]);
    logAudit('delete', 'suppliers', $id, $old, null);
    jsonSuccess(null, "Supplier '{$old['name']}' berhasil dihapus");
}

jsonError('Method tidak diizinkan', 405);
