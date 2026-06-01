<?php
// =============================================================================
// ServisKu - API: Services CRUD
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-helper.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── GET ───────────────────────────────────────────────────────────────────────
if ($method === 'GET') {

    if ($action === 'warranty') {
        $sn = trim($_GET['service_number'] ?? '');
        if (empty($sn)) jsonError('Nomor servis wajib diisi');

        $s = db_one(
            "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone
             FROM services s JOIN customers c ON c.id = s.customer_id
             WHERE s.service_number = ?", [$sn]
        );
        if (!$s) jsonError('Nomor servis tidak ditemukan', 404);

        $parts = db_query(
            "SELECT sd.*, i.name AS part_name
             FROM service_details sd JOIN inventory i ON i.id = sd.inventory_id
             WHERE sd.service_id = ?", [$s['id']]
        );

        $warrantyValid    = isWarrantyValid($s['warranty_until'] ?? '');
        $warrantyExpired  = !empty($s['warranty_until']) && !$warrantyValid;

        jsonSuccess([
            'service'          => $s,
            'parts'            => $parts,
            'warranty_valid'   => $warrantyValid,
            'warranty_expired' => $warrantyExpired,
            'warranty_until_formatted' => $s['warranty_until'] ? formatDate($s['warranty_until'], false) : null,
        ]);
    }

    if ($action === 'detail') {
        $id = (int) ($_GET['id'] ?? 0);
        $s  = db_one(
            "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone,
                    u.full_name AS technician_name
             FROM services s
             JOIN customers c ON c.id = s.customer_id
             LEFT JOIN users u ON u.id = s.technician_id
             WHERE s.id = ? AND s.deleted_at IS NULL", [$id]
        );
        if (!$s) jsonError('Servis tidak ditemukan', 404);

        $s['parts'] = db_query(
            "SELECT sd.*, i.name AS part_name, i.category
             FROM service_details sd JOIN inventory i ON i.id = sd.inventory_id
             WHERE sd.service_id = ? ORDER BY sd.installed_at", [$id]
        );
        $s['logs'] = db_query(
            "SELECT sl.*, u.full_name AS user_name
             FROM service_logs sl JOIN users u ON u.id = sl.user_id
             WHERE sl.service_id = ? ORDER BY sl.created_at DESC", [$id]
        );

        // Generate WA link untuk status saat ini
        $statusEvent = 'status_' . $s['status'];
        $s['wa_link'] = generateWALinkForService($s, $statusEvent);

        // Selalu sediakan wa_chat_link untuk tombol Chat WA (langsung ke nomor pelanggan)
        $customerPhone = $s['customer_phone'] ?? '';
        if (!empty($customerPhone)) {
            $s['wa_chat_link'] = 'https://wa.me/' . formatPhoneWA($customerPhone);
        } else {
            $s['wa_chat_link'] = null;
        }

        jsonSuccess($s);
    }

    if ($action === 'maintenance-due') {
        requireRole(['admin', 'kasir']);
        jsonSuccess(getMaintenanceDueCustomers());
    }

    // List services (with filter)
    $page     = max(1, (int) ($_GET['page'] ?? 1));
    $perPage  = (int) ($_GET['per_page'] ?? 20);
    $search   = trim($_GET['search'] ?? '');
    $status   = trim($_GET['status'] ?? '');
    $techId   = (int) ($_GET['technician_id'] ?? 0);

    $where  = ["s.deleted_at IS NULL"];
    $params = [];
    if ($search) {
        $where[]  = "(s.service_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)";
        $params   = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
    }
    if ($status) {
        $where[]  = "s.status = ?";
        $params[] = $status;
    }
    if ($techId) {
        $where[]  = "s.technician_id = ?";
        $params[] = $techId;
    }

    $whereStr = 'WHERE ' . implode(' AND ', $where);
    $total    = db_one(
        "SELECT COUNT(*) as c FROM services s JOIN customers c ON c.id = s.customer_id {$whereStr}",
        $params
    )['c'];
    $pag  = paginate($total, $page, $perPage);
    $rows = db_query(
        "SELECT s.id, s.service_number, s.device_brand, s.device_model, s.device_type,
                s.status, s.priority, s.total_bill, s.payment_status, s.created_at,
                c.name AS customer_name, c.phone AS customer_phone,
                u.full_name AS technician_name
         FROM services s
         JOIN customers c ON c.id = s.customer_id
         LEFT JOIN users u ON u.id = s.technician_id
         {$whereStr}
         ORDER BY CASE s.priority WHEN 'urgent' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END,
                  s.created_at DESC
         LIMIT ? OFFSET ?",
        [...$params, $perPage, $pag['offset']]
    );

    jsonSuccess(['services' => $rows, 'pagination' => $pag]);
}

// ── POST (Create Service) ─────────────────────────────────────────────────────
if ($method === 'POST') {
    requireRole(['admin', 'kasir']);

    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    // Validasi wajib
    $customerId  = (int) ($data['customer_id'] ?? 0);
    $deviceType  = trim($data['device_type']  ?? '');
    $complaint   = trim($data['complaint']    ?? '');

    if (!$customerId) jsonError('Pelanggan wajib dipilih');
    if (empty($deviceType)) jsonError('Tipe perangkat wajib diisi');
    if (empty($complaint))  jsonError('Keluhan pelanggan wajib diisi');

    // Cek customer ada
    $customer = db_one("SELECT id FROM customers WHERE id = ?", [$customerId]);
    if (!$customer) jsonError('Pelanggan tidak ditemukan', 404);

    $user = currentUser();

    // Generate nomor servis
    $serviceNumber = generateServiceNumber();

    // Masa garansi default
    $warrantyDays = (int) get_setting('default_warranty_days', '30');

    // Foto: ambil dari session temp upload jika ada
    $photos = $data['photos'] ?? [];
    if (is_string($photos)) $photos = json_decode($photos, true) ?? [];

    // Signature
    $signature  = $data['signature']   ?? null;
    $tcAgreed   = !empty($data['tc_agreed']) ? 1 : 0;
    $tcAgreedAt = $tcAgreed ? date('Y-m-d H:i:s') : null;

    // Checklist kondisi fisik
    $checklist = $data['checklist'] ?? [];
    if (is_string($checklist)) $checklist = json_decode($checklist, true) ?? [];

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $serviceId = db_insert('services', [
            'service_number'     => $serviceNumber,
            'customer_id'        => $customerId,
            'device_type'        => $deviceType,
            'device_brand'       => trim($data['device_brand']      ?? ''),
            'device_model'       => trim($data['device_model']      ?? ''),
            'serial_number'      => trim($data['serial_number']     ?? ''),
            'device_password'    => trim($data['device_password']   ?? ''),
            'complaint'          => $complaint,
            'initial_diagnosis'  => trim($data['initial_diagnosis'] ?? ''),
            'checklist_condition'=> $checklist ? json_encode($checklist, JSON_UNESCAPED_UNICODE) : null,
            'photos'             => $photos ? json_encode($photos, JSON_UNESCAPED_UNICODE) : null,
            'signature'          => $signature,
            'tc_agreed'          => $tcAgreed,
            'tc_agreed_at'       => $tcAgreedAt,
            'status'             => 'antrian',
            'priority'           => $data['priority'] ?? 'normal',
            'estimated_cost'     => (float) ($data['estimated_cost'] ?? 0),
            'warranty_days'      => $warrantyDays,
            'received_by'        => $user['id'],
        ]);

        // Update counter pelanggan
        db_exec("UPDATE customers SET total_services = total_services + 1, updated_at = datetime('now','localtime') WHERE id = ?", [$customerId]);

        // Log awal
        db_insert('service_logs', [
            'service_id' => $serviceId,
            'type'       => 'status_change',
            'new_value'  => 'antrian',
            'message'    => 'Servis diterima: ' . $complaint,
            'user_id'    => $user['id'],
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError(APP_DEBUG ? ('Gagal membuat servis: ' . $e->getMessage()) : 'Gagal membuat servis');
    }

    // Generate QR Code path (placeholder, QR generate saat cetak nota)
    logAudit('create', 'services', $serviceId, null, ['service_number' => $serviceNumber]);

    // Generate WA link (user konfirmasi kirim dari frontend)
    $serviceData = db_one(
        "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone
         FROM services s JOIN customers c ON c.id = s.customer_id
         WHERE s.id = ?", [$serviceId]
    );
    $waResponse = ['wa_sent' => false, 'wa_link' => null];
    $waMessage = generateWAMessage($serviceData, 'status_antrian');
    if ($waMessage !== null) {
        $phone = $serviceData['customer_phone'] ?? '';
        if (!empty($phone)) {
            $waResponse['wa_link'] = generateWALink($phone, $waMessage);
        }
    }

    jsonSuccess(array_merge([
        'id'             => $serviceId,
        'service_number' => $serviceNumber,
        'print_url'      => BASE_URL . '/cetak-nota.php?id=' . $serviceId,
    ], $waResponse), 'Servis berhasil ditambahkan: ' . $serviceNumber);
}

// ── PUT (Update Status / Data) ────────────────────────────────────────────────
if ($method === 'PUT') {
    $id   = (int) ($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $old  = db_one("SELECT * FROM services WHERE id = ?", [$id]);
    if (!$old) jsonError('Servis tidak ditemukan', 404);

    $user = currentUser();

    // Update status
    if ($action === 'status') {
        requireRole(['admin', 'kasir', 'teknisi']);
        $newStatus = $data['status'] ?? '';
        $validStatuses = ['antrian','dicek','menunggu_part','dikerjakan','selesai','siap_diambil','diambil','batal'];
        if (!in_array($newStatus, $validStatuses)) jsonError('Status tidak valid');

        $updateData = ['status' => $newStatus];

        // Set completed_at saat status selesai
        if (in_array($newStatus, ['selesai', 'siap_diambil']) && empty($old['completed_at'])) {
            $updateData['completed_at'] = date('Y-m-d H:i:s');
            // Set warranty_until
            $warrantyDays = (int) ($old['warranty_days'] ?? 30);
            $updateData['warranty_until'] = date('Y-m-d', strtotime("+{$warrantyDays} days"));
        }

        // BUG 9 fix: Saat dibatalkan, reset total tagihan dan hapus parts
        if ($newStatus === 'batal') {
            $updateData['total_bill'] = 0;
            $updateData['total_parts_cost'] = 0;
            $updateData['total_parts_modal'] = 0;
            // Hapus service_details (reservasi part) karena servis dibatalkan
            db_delete('service_details', 'service_id = ?', [$id]);
        }

        db_update('services', $updateData, 'id = ?', [$id]);

        // Log status change
        db_insert('service_logs', [
            'service_id' => $id,
            'type'       => 'status_change',
            'old_value'  => $old['status'],
            'new_value'  => $newStatus,
            'message'    => $data['message'] ?? null,
            'user_id'    => $user['id'],
        ]);

        logAudit('update', 'services', $id, ['status' => $old['status']], ['status' => $newStatus]);

        // Generate WA link (TIDAK auto-send, user konfirmasi dulu dari frontend)
        $updatedService = db_one(
            "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone
             FROM services s JOIN customers c ON c.id = s.customer_id WHERE s.id = ?", [$id]
        );

        $waResponse = ['wa_sent' => false, 'wa_link' => null];
        $waMessage = generateWAMessage($updatedService, 'status_' . $newStatus);
        if ($waMessage !== null) {
            $phone = $updatedService['customer_phone'] ?? '';
            if (!empty($phone)) {
                $waResponse['wa_link'] = generateWALink($phone, $waMessage);
            }
        }

        // Notifikasi internal: beritahu kasir saat servis selesai
        if (in_array($newStatus, ['selesai', 'siap_diambil'])) {
            $unit = trim(($old['device_brand'] ?? '') . ' ' . ($old['device_model'] ?? '')) ?: $old['device_type'];
            notifyRole(
                ['admin', 'kasir'],
                'service_completed',
                "Servis {$old['service_number']} selesai",
                "Perangkat {$unit} sudah selesai dikerjakan dan siap untuk proses pembayaran.",
                BASE_URL . "/kasir.php?service_id={$id}"
            );
        }

        jsonSuccess(array_merge([
            'id'         => $id,
            'new_status' => $newStatus,
            'customer_phone' => formatPhoneWA($updatedService['customer_phone'] ?? ''),
        ], $waResponse), 'Status diperbarui ke: ' . getStatusLabel($newStatus));
    }

    // Assign teknisi
    if ($action === 'assign') {
        requireRole(['admin', 'kasir']);
        $techId = (int) ($data['technician_id'] ?? 0);
        $tech   = $techId ? db_one("SELECT id, full_name FROM users WHERE id = ? AND role = 'teknisi'", [$techId]) : null;
        db_update('services', ['technician_id' => $techId ?: null], 'id = ?', [$id]);
        db_insert('service_logs', [
            'service_id' => $id, 'type' => 'note',
            'message'    => 'Assign ke teknisi: ' . ($tech['full_name'] ?? 'Tidak ada'),
            'user_id'    => $user['id'],
        ]);

        // Kirim notifikasi ke teknisi yang di-assign
        if ($tech) {
            $unit = trim(($old['device_brand'] ?? '') . ' ' . ($old['device_model'] ?? '')) ?: $old['device_type'];
            notify(
                $tech['id'],
                'service_assigned',
                "Servis baru di-assign ke Anda",
                "Servis {$old['service_number']} ({$unit}) telah di-assign kepada Anda.",
                BASE_URL . "/index.php?view=workshop"
            );
        }

        jsonSuccess(null, 'Teknisi berhasil di-assign');
    }

    // Update data umum
    requireRole(['admin', 'kasir']);
    $allowed = ['priority', 'estimated_cost', 'service_fee', 'warranty_days', 'warranty_notes', 'initial_diagnosis'];
    $update  = [];
    foreach ($allowed as $field) {
        if (isset($data[$field])) $update[$field] = $data[$field];
    }
    if (empty($update)) jsonError('Tidak ada data yang diubah');
    db_update('services', $update, 'id = ?', [$id]);

    // Jika biaya jasa/diskon berubah, total tagihan harus dihitung ulang
    if (array_key_exists('service_fee', $update) || array_key_exists('discount', $update)) {
        recalcServiceBill($id);
    }

    logAudit('update', 'services', $id, $old, $update);
    jsonSuccess(null, 'Data servis diperbarui');
}

// ── DELETE ────────────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    requireRole(['admin']);
    $id  = (int) ($_GET['id'] ?? 0);
    $old = db_one("SELECT * FROM services WHERE id = ? AND deleted_at IS NULL", [$id]);
    if (!$old) jsonError('Servis tidak ditemukan', 404);

    if (!in_array($old['status'], ['batal', 'antrian'])) {
        jsonError('Hanya servis dengan status Antrian atau Batal yang bisa dihapus');
    }

    $user = currentUser();

    // Soft delete: tandai sebagai dihapus, bukan hapus permanen
    db_exec(
        "UPDATE services SET deleted_at = datetime('now','localtime'), deleted_by = ?, updated_at = datetime('now','localtime') WHERE id = ?",
        [$user['id'], $id]
    );

    db_insert('service_logs', [
        'service_id' => $id,
        'type'       => 'deleted',
        'message'    => 'Servis dihapus (soft delete)',
        'user_id'    => $user['id'],
    ]);

    logAudit('delete', 'services', $id, $old, null);
    jsonSuccess(null, 'Servis berhasil dihapus');
}

jsonError('Method tidak diizinkan', 405);

// ── Helpers ───────────────────────────────────────────────────────────────────
function recalcServiceBill(int $serviceId): float {
    $parts = db_one(
        "SELECT COALESCE(SUM(sell_price * quantity), 0) AS total_parts,
                COALESCE(SUM(buy_price * quantity), 0) AS total_modal
         FROM service_details
         WHERE service_id = ?",
        [$serviceId]
    );

    $svc = db_one("SELECT service_fee, discount FROM services WHERE id = ?", [$serviceId]);
    $partsTotal = (float) ($parts['total_parts'] ?? 0);
    $partsModal = (float) ($parts['total_modal'] ?? 0);
    $serviceFee = (float) ($svc['service_fee'] ?? 0);
    $discount   = (float) ($svc['discount'] ?? 0);
    $totalBill  = max(0, $partsTotal + $serviceFee - $discount);

    db_update('services', [
        'total_parts_cost'  => $partsTotal,
        'total_parts_modal' => $partsModal,
        'total_bill'        => $totalBill,
    ], 'id = ?', [$serviceId]);

    return $totalBill;
}
