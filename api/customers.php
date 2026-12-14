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

function matchingCustomers(string $phone,int $except=0): array {
    if (!$phone) return [];
    return db_query("SELECT id,name,phone,total_services FROM customer_directory WHERE phone_key=? AND id<>? ORDER BY id",[$phone,$except]);
}

switch ($method) {
    case 'GET':
        if ($action === 'candidates') {
            requireRole(['admin','kasir']);
            jsonSuccess(matchingCustomers(customerPhone(trim($_GET['phone'] ?? ''))));
        }

        if ($action === 'search') {
            // Autocomplete: cari pelanggan by nama atau telepon
            $q    = trim($_GET['q'] ?? '');
            $limit = (int) ($_GET['limit'] ?? 10);
            if (empty($q)) { jsonSuccess([]); }
            $rows = db_query(
                "SELECT id, name, phone, email, address, total_services
                 FROM customer_directory
                 WHERE name LIKE ? OR phone LIKE ? OR phone_key LIKE ?
                 ORDER BY total_services DESC, name ASC
                 LIMIT ?",
                ["%{$q}%", "%{$q}%", (customerPhone($q,true) ?: '#').'%', min(50,max(1,$limit))]
            );
            jsonSuccess($rows);
        }

        if ($action === 'detail') {
            $id  = (int) ($_GET['id'] ?? 0);
            $row = db_one("SELECT * FROM customer_directory WHERE id = ?", [$id]);
            if (!$row) jsonError('Pelanggan tidak ditemukan', 404);
            // Ambil riwayat servis
            $row['services'] = db_query(
                "SELECT id, service_number, serial_number, device_brand, device_model, device_type, status, payment_status,
                        payment_method, paid_amount, paid_at, total_bill, created_at
                 FROM services WHERE customer_id = ? AND deleted_at IS NULL ORDER BY created_at DESC, id DESC",
                [$id]
            );

            $row['duplicates']=matchingCustomers($row['phone_key'],$id);
            $devices=[];
            foreach ($row['services'] as $ticket) {
                $sn=strtoupper(trim($ticket['serial_number'] ?? ''));
                $key=$sn!=='' ? 'sn:'.$sn : 'ticket:'.$ticket['id'];
                $devices[$key] ??= ['serial_number'=>$sn,'model'=>trim($ticket['device_type'].' '.$ticket['device_brand'].' '.$ticket['device_model']),'tickets'=>[]];
                $devices[$key]['tickets'][]=['id'=>$ticket['id'],'number'=>$ticket['service_number'],'date'=>$ticket['created_at']];
            }
            $row['devices']=array_values($devices);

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
            $whereClause = "WHERE name LIKE ? OR phone LIKE ? OR email LIKE ? OR phone_key LIKE ?";
            $params = ["%{$search}%", "%{$search}%", "%{$search}%", (customerPhone($search,true) ?: '#').'%'];
        }
        $total  = db_one("SELECT COUNT(*) as c FROM customer_directory {$whereClause}", $params)['c'];
        $pag    = paginate($total, $page, $perPage);
        $rows   = db_query(
            "SELECT id, name, phone, email, address, total_services, created_at
             FROM customer_directory {$whereClause}
             ORDER BY total_services DESC, name ASC
             LIMIT ? OFFSET ?",
            [...$params, $perPage, $pag['offset']]
        );
        jsonSuccess(['customers' => $rows, 'pagination' => $pag]);
        break;

    case 'POST':
        requireRole(['admin', 'kasir']);
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        if ($action==='merge') {
            if (!isAdmin()) jsonError('Penggabungan profil hanya untuk admin.',403);
            $source=(int)($data['source_id'] ?? 0);
            $target=(int)($data['target_id'] ?? 0);
            if (!$source || !$target || $source===$target || ($data['confirmed'] ?? null)!==true) {
                jsonError('Konfirmasi dua profil yang berbeda sebelum menggabungkan.',422);
            }
            try {
                db()->beginTransaction();
                db_exec('UPDATE customers SET total_services=total_services WHERE id=?',[$target]);
                $old=db_one('SELECT * FROM customers WHERE id=?',[$source]);
                $dest=db_one('SELECT * FROM customer_directory WHERE id=?',[$target]);
                if (!$old || !$dest || !$dest['phone_key'] || customerPhone($old['phone'])!==$dest['phone_key']
                    || ($data['phone_key'] ?? null)!==$dest['phone_key']) {
                    throw new DomainException('Nomor atau profil berubah. Periksa ulang kedua profil.');
                }
                db_insert('customer_merges',['source_id'=>$source,'target_id'=>$target,'merged_by'=>currentUser()['id'],
                    'source_record'=>json_encode($old,JSON_THROW_ON_ERROR)]);
                foreach (['services','sales_transactions','communication_logs','wa_message_queue'] as $table) {
                    db_exec("UPDATE $table SET customer_id=? WHERE customer_id=?",[$target,$source]);
                }
                if (db_one("SELECT 1 FROM sqlite_master WHERE name='wa_inbox'")) {
                    db_exec('UPDATE wa_inbox SET customer_id=? WHERE customer_id=?',[$target,$source]);
                    // Pilihan berhenti tetap berlaku jika salah satu profil menolak pengingat.
                    db_exec("INSERT INTO reminder_preferences(customer_id,enabled,actor_id,updated_at)
                        SELECT ?,enabled,actor_id,updated_at FROM reminder_preferences WHERE customer_id=?
                        ON CONFLICT(customer_id) DO UPDATE SET enabled=0,actor_id=excluded.actor_id,updated_at=excluded.updated_at
                        WHERE excluded.enabled=0",[$target,$source]);
                    db_exec('DELETE FROM reminder_preferences WHERE customer_id=?',[$source]);
                    if (db_one('SELECT 1 FROM reminder_preferences WHERE customer_id=? AND enabled=0',[$target])) {
                        db_exec("UPDATE wa_message_queue SET status='cancelled' WHERE trigger_event='maintenance'
                            AND status='pending' AND service_id IN (SELECT id FROM services WHERE customer_id=?)",[$target]);
                    }
                }
                db_delete('customers','id=?',[$source]);
                db_exec("UPDATE customers SET phone=?,total_services=(SELECT COUNT(*) FROM services WHERE customer_id=? AND deleted_at IS NULL) WHERE id=?",
                    [$dest['phone_key'],$target,$target]);
                logAudit('merge','customers',$target,null,['customer_id'=>$source]);
                db()->commit();
            } catch (Throwable $e) {
                if (db()->inTransaction()) db()->rollBack();
                jsonError($e instanceof DomainException ? $e->getMessage() : 'Penggabungan gagal. Semua profil dipertahankan.',409);
            }
            jsonSuccess(['id'=>$target],'Riwayat profil sudah digabung.');
        }
        $name    = trim($data['name'] ?? '');
        $phone   = trim($data['phone'] ?? '');
        $email   = trim($data['email'] ?? '');
        $address = trim($data['address'] ?? '');
        $notes   = trim($data['notes'] ?? '');

        if (empty($name))  jsonError('Nama pelanggan wajib diisi');
        if (empty($phone)) jsonError('Nomor telepon wajib diisi');

        $phone=customerPhone($phone);
        if (!$phone) jsonError('Nomor telepon tidak valid.');
        db()->beginTransaction();
        db_exec('UPDATE customers SET phone=phone WHERE 0');
        $matches=matchingCustomers($phone);
        if ($matches) {
            db()->rollBack();
            jsonError('Nomor sudah terdaftar. Pilih profil yang cocok.',409,['candidates'=>$matches]);
        }

        $id = db_insert('customers', [
            'name'    => $name,
            'phone'   => $phone,
            'email'   => $email,
            'address' => $address,
            'notes'   => $notes,
        ]);

        logAudit('create', 'customers', $id, null, ['name' => $name, 'phone' => $phone]);
        db()->commit();
        jsonSuccess(['id' => $id, 'name' => $name, 'phone' => $phone], 'Pelanggan berhasil ditambahkan');
        break;

    case 'PUT':
        requireRole(['admin', 'kasir']);
        $id   = (int) ($_GET['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $old  = db_one("SELECT * FROM customers WHERE id = ?", [$id]);
        if (!$old) jsonError('Pelanggan tidak ditemukan', 404);

        $name    = trim($data['name']    ?? $old['name']);
        $phone   = trim($data['phone']   ?? $old['phone']);
        $email   = trim($data['email']   ?? $old['email'] ?? '');
        $address = trim($data['address'] ?? $old['address'] ?? '');
        $notes   = trim($data['notes']   ?? $old['notes'] ?? '');

        if (empty($name))  jsonError('Nama pelanggan wajib diisi');
        if (empty($phone)) jsonError('Nomor telepon wajib diisi');

        $phone=customerPhone($phone);
        if (!$phone) jsonError('Nomor telepon tidak valid.');
        db()->beginTransaction();
        db_exec('UPDATE customers SET phone=phone WHERE id=?',[$id]);
        if (matchingCustomers($phone,$id)) {
            db()->rollBack();
            jsonError('Nomor dipakai profil lain. Periksa kandidat di detail pelanggan.',409);
        }
        if (customerPhone($old['phone'])!==$phone && db_one("SELECT 1 FROM sqlite_master WHERE name='wa_inbox'")) {
            db_exec("INSERT INTO reminder_preferences(customer_id,enabled,actor_id) VALUES(?,0,?)
                ON CONFLICT(customer_id) DO UPDATE SET enabled=0,actor_id=excluded.actor_id,updated_at=CURRENT_TIMESTAMP",
                [$id,currentUser()['id']]);
            db_exec("UPDATE wa_message_queue SET status='cancelled' WHERE status='pending' AND trigger_event='maintenance'
                AND service_id IN (SELECT id FROM services WHERE customer_id=?)",[$id]);
        }
        db_update('customers', [
            'name' => $name, 'phone' => $phone,
            'email' => $email, 'address' => $address, 'notes' => $notes,
        ], 'id = ?', [$id]);

        logAudit('update', 'customers', $id, $old, ['name' => $name, 'phone' => $phone]);
        db()->commit();
        jsonSuccess(['id' => $id], 'Data pelanggan diperbarui');
        break;

    case 'DELETE':
        requireRole(['admin']);
        $id  = (int) ($_GET['id'] ?? 0);
        $old = db_one("SELECT * FROM customers WHERE id = ?", [$id]);
        if (!$old) jsonError('Pelanggan tidak ditemukan', 404);

        // Cek apakah punya servis aktif
        $activeCount = db_one(
            "SELECT COUNT(*) as c FROM services WHERE customer_id = ? AND deleted_at IS NULL AND status NOT IN ('diambil','batal')",
            [$id]
        )['c'];
        if ($activeCount > 0) {
            jsonError("Tidak bisa hapus: pelanggan masih punya {$activeCount} servis aktif", 400);
        }

        if (db_one('SELECT 1 FROM services WHERE customer_id=? UNION ALL SELECT 1 FROM sales_transactions WHERE customer_id=?
            UNION ALL SELECT 1 FROM communication_logs WHERE customer_id=? UNION ALL SELECT 1 FROM wa_message_queue WHERE customer_id=?',[$id,$id,$id,$id])) {
            jsonError('Profil memiliki riwayat. Gunakan penggabungan untuk profil duplikat.',409);
        }
        if (db_one("SELECT 1 FROM sqlite_master WHERE name='wa_inbox'") &&
            db_one('SELECT 1 FROM wa_inbox WHERE customer_id=? UNION ALL SELECT 1 FROM reminder_preferences WHERE customer_id=?',[$id,$id])) {
            jsonError('Riwayat kontak perlu dipertahankan. Gunakan penggabungan.',409);
        }
        db_delete('customers', 'id = ?', [$id]);
        logAudit('delete', 'customers', $id, $old, null);
        jsonSuccess(null, 'Pelanggan berhasil dihapus');
        break;

    default:
        jsonError('Method tidak diizinkan', 405);
}
