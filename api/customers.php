<?php
// =============================================================================
// ServisKu - API: Customers CRUD
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

switch ($method) {
    case 'GET':
        if ($action === 'search') {
            // Autocomplete: cari pelanggan by nama atau telepon
            $q    = trim($_GET['q'] ?? '');
            $limit = (int) ($_GET['limit'] ?? 10);
            if (empty($q)) { jsonSuccess([]); }
            $rows = db_query(
                "SELECT id, name, phone, email, address, total_services
                 FROM customers
                 WHERE name LIKE ? OR phone LIKE ?
                 ORDER BY total_services DESC, name ASC
                 LIMIT ?",
                ["%{$q}%", "%{$q}%", $limit]
            );
            jsonSuccess($rows);
        }

        if ($action === 'detail') {
            $id  = (int) ($_GET['id'] ?? 0);
            $row = db_one("SELECT * FROM customers WHERE id = ?", [$id]);
            if (!$row) jsonError('Pelanggan tidak ditemukan', 404);
            // Ambil riwayat servis
            $row['services'] = db_query(
                "SELECT id, service_number, device_brand, device_model, device_type, status, payment_status,
                        payment_method, paid_amount, paid_at, total_bill, created_at
                 FROM services WHERE customer_id = ? AND deleted_at IS NULL ORDER BY created_at DESC LIMIT 20",
                [$id]
            );

            // Customer lifetime value stats
            $row['lifetime_stats'] = db_one(
                "SELECT COUNT(*) AS total_services,
                        COALESCE(SUM(CASE WHEN payment_status = 'lunas' THEN paid_amount ELSE 0 END), 0) AS total_spent,
                        COALESCE(AVG(CASE WHEN payment_status = 'lunas' THEN paid_amount ELSE NULL END), 0) AS avg_spend,
                        MIN(created_at) AS first_service,
                        MAX(created_at) AS last_service
                 FROM services WHERE customer_id = ? AND deleted_at IS NULL",
                [$id]
            );

            jsonSuccess($row);
        }

        // List semua pelanggan (paginated)
        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 20;
        $search  = trim($_GET['search'] ?? '');
        $whereClause = '';
        $params  = [];
        if ($search) {
            $whereClause = "WHERE name LIKE ? OR phone LIKE ? OR email LIKE ?";
            $params = ["%{$search}%", "%{$search}%", "%{$search}%"];
        }
        $total  = db_one("SELECT COUNT(*) as c FROM customers {$whereClause}", $params)['c'];
        $pag    = paginate($total, $page, $perPage);
        $rows   = db_query(
            "SELECT id, name, phone, email, address, total_services, created_at
             FROM customers {$whereClause}
             ORDER BY total_services DESC, name ASC
             LIMIT ? OFFSET ?",
            [...$params, $perPage, $pag['offset']]
        );
        jsonSuccess(['customers' => $rows, 'pagination' => $pag]);
        break;

    case 'POST':
        requireRole(['admin', 'kasir']);
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $name    = trim($data['name'] ?? '');
        $phone   = trim($data['phone'] ?? '');
        $email   = trim($data['email'] ?? '');
        $address = trim($data['address'] ?? '');
        $notes   = trim($data['notes'] ?? '');

        if (empty($name))  jsonError('Nama pelanggan wajib diisi');
        if (empty($phone)) jsonError('Nomor telepon wajib diisi');

        // Cek duplikat nomor HP
        $existing = db_one("SELECT id, name FROM customers WHERE phone = ?", [$phone]);
        if ($existing) {
            jsonError("Nomor HP sudah terdaftar atas nama: {$existing['name']}", 409, ['existing_id' => $existing['id']]);
        }

        $id = db_insert('customers', [
            'name'    => $name,
            'phone'   => $phone,
            'email'   => $email,
            'address' => $address,
            'notes'   => $notes,
        ]);

        logAudit('create', 'customers', $id, null, ['name' => $name, 'phone' => $phone]);
        jsonSuccess(['id' => $id, 'name' => $name, 'phone' => $phone], 'Pelanggan berhasil ditambahkan');
        break;

    case 'PUT':
        requireRole(['admin', 'kasir']);
        $id   = (int) ($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $old  = db_one("SELECT * FROM customers WHERE id = ?", [$id]);
        if (!$old) jsonError('Pelanggan tidak ditemukan', 404);

        $name    = trim($data['name']    ?? $old['name']);
        $phone   = trim($data['phone']   ?? $old['phone']);
        $email   = trim($data['email']   ?? $old['email'] ?? '');
        $address = trim($data['address'] ?? $old['address'] ?? '');
        $notes   = trim($data['notes']   ?? $old['notes'] ?? '');

        if (empty($name))  jsonError('Nama pelanggan wajib diisi');
        if (empty($phone)) jsonError('Nomor telepon wajib diisi');

        db_update('customers', [
            'name' => $name, 'phone' => $phone,
            'email' => $email, 'address' => $address, 'notes' => $notes,
        ], 'id = ?', [$id]);

        logAudit('update', 'customers', $id, $old, ['name' => $name, 'phone' => $phone]);
        jsonSuccess(['id' => $id], 'Data pelanggan diperbarui');
        break;

    case 'DELETE':
        requireRole(['admin']);
        $id  = (int) ($_GET['id'] ?? 0);
        $old = db_one("SELECT * FROM customers WHERE id = ?", [$id]);
        if (!$old) jsonError('Pelanggan tidak ditemukan', 404);

        // Cek apakah punya servis aktif
        $activeCount = db_one(
            "SELECT COUNT(*) as c FROM services WHERE customer_id = ? AND status NOT IN ('diambil','batal')",
            [$id]
        )['c'];
        if ($activeCount > 0) {
            jsonError("Tidak bisa hapus: pelanggan masih punya {$activeCount} servis aktif", 400);
        }

        db_delete('customers', 'id = ?', [$id]);
        logAudit('delete', 'customers', $id, $old, null);
        jsonSuccess(null, 'Pelanggan berhasil dihapus');
        break;

    default:
        jsonError('Method tidak diizinkan', 405);
}
