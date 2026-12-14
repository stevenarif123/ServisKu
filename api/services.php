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
require_once BASE_PATH.'/includes/service-workflow.php';
require_once BASE_PATH.'/includes/service-intake.php';

$method = $_SERVER['REQUEST_METHOD'];
if (in_array($_SERVER['REQUEST_METHOD'] ?? '', ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
    require_once BASE_PATH . '/includes/stock-availability.php';
    require_once BASE_PATH . '/includes/stock-units.php';
    require_once BASE_PATH . '/includes/checkout.php';
    StockAvailability::guardEdits(db());
}
$action = $_GET['action'] ?? '';

// ── GET ───────────────────────────────────────────────────────────────────────
if ($method === 'GET') {

    if ($action === 'warranty') {
        $sn = trim($_GET['service_number'] ?? '');
        if (empty($sn)) jsonError('Nomor servis wajib diisi');

        $s = db_one(
            "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone
             FROM services s JOIN customers c ON c.id = s.customer_id
             WHERE s.service_number = ? AND s.deleted_at IS NULL", [$sn]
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

        $s['workflow']=ServiceWorkflow::detail($id);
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
        $where[]  = "(s.service_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ? OR normalized_phone(c.phone) LIKE ?)";
        $params   = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%", (customerPhone($search,true) ?: '#').'%']);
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
    if (!in_array($deviceType,['laptop','hp','tablet','lainnya'],true)) jsonError('Pilih kategori perangkat yang tersedia.');
    if (empty($complaint))  jsonError('Keluhan pelanggan wajib diisi');

    // Cek customer ada
    $customer = db_one("SELECT id FROM customers WHERE id = ?", [$customerId]);
    if (!$customer) jsonError('Pelanggan tidak ditemukan', 404);

    $user = currentUser();

    $warrantyDays=(int)get_setting('default_warranty_days','30');
    if (empty(trim($data['device_brand'] ?? ''))) jsonError('Merk perangkat wajib diisi.');
    $tech=(int)($data['technician_id'] ?? 0);
    if ($tech && !db_one("SELECT id FROM users WHERE id=? AND role='teknisi' AND is_active=1",[$tech])) {
        jsonError('Teknisi tidak aktif.');
    }
    if (!ServiceWorkflow::available()) jsonError('Penerimaan memerlukan skema v6. Hubungi admin.',409);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Kunci penulisan sebelum memeriksa pengulangan dan membuat nomor tiket.
        if (db_exec('UPDATE customers SET total_services=total_services WHERE id=?',[$customerId])!==1) {
            throw new DomainException('Pelanggan berubah. Pilih ulang profil.');
        }
        $draft=ServiceIntake::key($data['draft_id'] ?? null);
        $payload=$data;
        unset($payload['signature']);
        ksort($payload);
        $fingerprint=hash_hmac('sha256',json_encode($payload,JSON_THROW_ON_ERROR),$draft);
        $existing=db_one("SELECT i.fingerprint,s.id,s.service_number,s.deleted_at FROM service_intakes i
            JOIN services s ON s.id=i.service_id WHERE i.draft_id=?",[$draft]);
        if ($existing) {
            if ($existing['deleted_at']!==null || !hash_equals($existing['fingerprint'],$fingerprint)) {
                throw new DomainException('Draf ini sudah diterima. Periksa riwayat sebelum membuat tiket baru.');
            }
            $pdo->rollBack();
            jsonSuccess(['id'=>$existing['id'],'service_number'=>$existing['service_number'],
                'print_url'=>BASE_URL.'/cetak-nota.php?id='.$existing['id'],'wa_sent'=>false,'wa_link'=>null],'Tiket sudah tersimpan.');
        }
        $intake=ServiceIntake::validate($data);
        $serviceNumber=generateServiceNumber();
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
            'checklist_condition'=> json_encode($data['checklist'],JSON_THROW_ON_ERROR),
            'photos'             => $intake['photos'],
            'signature'          => $data['signature'],
            'tc_agreed'          => 1,
            'tc_agreed_at'       => date('Y-m-d H:i:s'),
            'technician_id'      => $tech ?: null,
            'status'             => 'antrian',
            'priority'           => $data['priority'] ?? 'normal',
            'estimated_cost'     => Checkout::amount($data['estimated_cost'] ?? 0),
            'warranty_days'      => $warrantyDays,
            'received_by'        => $user['id'],
        ]);

        db_insert('service_intakes',$intake+['service_id'=>$serviceId,'draft_id'=>$draft,'fingerprint'=>$fingerprint]);
        logAudit('create','services',$serviceId,null,['service_number'=>$serviceNumber]);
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
        jsonError($e instanceof DomainException ? $e->getMessage() : 'Gagal membuat servis. Periksa draf dan coba lagi.',409);
    }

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
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $old  = db_one("SELECT * FROM services WHERE id = ? AND deleted_at IS NULL", [$id]);
    if (!$old) jsonError('Servis tidak ditemukan', 404);

    $user = currentUser();

    if (in_array($action,['estimate','decision','inspection'],true)) {
        $pdo=db();
        try {
            $pdo->beginTransaction();
            lockServiceForStatus($old);
            $result=ServiceWorkflow::record($old,$action,$data);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            jsonError($e instanceof DomainException ? $e->getMessage() : 'Catatan workshop gagal disimpan.',409);
        }
        jsonSuccess($result,$result['message']);
    }

    // Update status
    if ($action === 'status') {
        requireRole(['admin', 'kasir', 'teknisi']);
        $newStatus = $data['status'] ?? '';
        $validStatuses = ['antrian','dicek','menunggu_part','dikerjakan','selesai','siap_diambil','diambil','batal'];
        if (!in_array($newStatus, $validStatuses)) jsonError('Status tidak valid');

        $updateData = ['status' => $newStatus];

        if ($newStatus==='dikerjakan') $updateData['completed_at']=null;
        $pdo = db();
        try {
            $pdo->beginTransaction();
            lockServiceForStatus($old);
            if ($newStatus === 'diambil' && $old['payment_status'] !== 'lunas') {
                throw new DomainException('Selesaikan pembayaran sampai lunas sebelum penyerahan.');
            }
            if (isset($data['version']) && (int)$data['version']!==(int)$old['version']) throw new DomainException('Muat ulang versi tiket.');
            ServiceWorkflow::transition($old,$newStatus);
            if ($newStatus==='diambil') {
                $paid=db_one("SELECT SUM(received) paid, MAX(payment_status='lunas') settled FROM payment_journal WHERE service_id=?",[$id]);
                if (!$paid['settled'] || (int)$paid['paid']!==(int)$old['total_bill']
                    || (int)$old['paid_amount']!==(int)$old['total_bill']
                    || db_one("SELECT 1 FROM payment_corrections WHERE service_id=? AND status<>'rejected'",[$id])) {
                    throw new DomainException('Periksa pelunasan di jurnal dan koreksi sebelum serah terima.');
                }
                $proof=[];
                $proxy=!empty($data['proxy']);
                foreach (['receiver','authorization','evidence','accessories'] as $key) {
                    $value=trim($data[$key]??'');
                    if (($value==='' && ($key!=='authorization'||$proxy)) || strlen($value)>500) {
                        throw new DomainException('Lengkapi penerima, bukti, kelengkapan dan izin bila diwakilkan.');
                    }
                    $proof[$key]=$value;
                }
                $now=new DateTimeImmutable();
                $days=max(0,(int)$old['warranty_days']);
                $updateData['picked_up_at']=$now->format('Y-m-d H:i:s');
                $updateData['warranty_until']=$days ? $now->modify("+$days days")->format('Y-m-d') : null;
                db_insert('service_handoffs',$proof+['service_id'=>$id,'actor_id'=>$user['id'],'proxy'=>(int)$proxy,
                    'serial'=>$old['serial_number'],'terms'=>$old['warranty_notes'],'warranty_days'=>$days,
                    'warranty_until'=>$updateData['warranty_until'],'reminder'=>(int)(!$proxy && !empty($data['reminder']))]);
            }
            if ($newStatus === 'batal') {
                releaseServiceParts($old, ($data['disposition'] ?? '') === 'karantina');
                $updateData += ['total_bill'=>0, 'total_parts_cost'=>0, 'total_parts_modal'=>0];
            }
            db_update('services', $updateData, 'id = ?', [$id]);
            db_insert('service_logs', [
                'service_id' => $id, 'type' => 'status_change', 'old_value' => $old['status'],
                'new_value' => $newStatus, 'message' => $data['message'] ?? null, 'user_id' => $user['id'],
            ]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            jsonError($e instanceof DomainException || APP_DEBUG ? $e->getMessage() : 'Status servis gagal disimpan.');
        }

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
        $tech   = $techId ? db_one("SELECT id, full_name FROM users WHERE id = ? AND role = 'teknisi' AND is_active=1", [$techId]) : null;
        if ($techId && !$tech) jsonError('Teknisi tidak tersedia.');
        if (!db_exec("UPDATE services SET technician_id=?,version=version+1 WHERE id=? AND deleted_at IS NULL AND status NOT IN ('batal','diambil')",[$techId ?: null,$id])) jsonError('Tiket ditutup.');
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
    $allowed = ['priority', 'service_fee', 'warranty_days', 'warranty_notes', 'initial_diagnosis'];
    $update  = [];
    foreach ($allowed as $field) {
        if (isset($data[$field])) $update[$field] = $data[$field];
    }
    if (empty($update)) jsonError('Tidak ada data yang diubah');
    try {
        Checkout::editService($id, $update);
    } catch (Throwable $e) {
        jsonError($e instanceof DomainException ? $e->getMessage() : 'Data gagal diperbarui.', 409);
    }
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

    $pdo = db();
    try {
        $pdo->beginTransaction();
        lockServiceForStatus($old);
        releaseServiceParts($old);
        db_exec("UPDATE services SET deleted_at=datetime('now','localtime'), deleted_by=?,
            updated_at=datetime('now','localtime') WHERE id=?", [$user['id'], $id]);
        db_exec('UPDATE customers SET total_services=(SELECT COUNT(*) FROM services WHERE customer_id=customers.id AND deleted_at IS NULL) WHERE id=?',[$old['customer_id']]);
        db_insert('service_logs', [
            'service_id'=>$id, 'type'=>'deleted', 'message'=>'Servis dihapus (soft delete)', 'user_id'=>$user['id'],
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($e instanceof DomainException || APP_DEBUG ? $e->getMessage() : 'Servis gagal dihapus.');
    }
    logAudit('delete', 'services', $id, $old, null);
    jsonSuccess(null, 'Servis berhasil dihapus');
}

jsonError('Method tidak diizinkan', 405);

// ── Helpers ───────────────────────────────────────────────────────────────────
function lockServiceForStatus(array $service): void {
    $changed = db_exec("UPDATE services SET version=version+1 WHERE id=? AND version=? AND deleted_at IS NULL
        AND payment_status <> 'dikembalikan'",
        [$service['id'], $service['version']]);
    if ($changed !== 1) throw new DomainException('Servis berubah atau sudah dihapus. Muat ulang servis.');
}

function releaseServiceParts(array $service, bool $quarantineConfirmed = false): void {
    if (in_array($service['payment_status'], ['dp','lunas'], true) || $service['dp_amount'] > 0 || $service['paid_amount'] > 0) {
        throw new DomainException('Selesaikan koreksi pembayaran sebelum membatalkan nota.');
    }
    $id = (int)$service['id'];
    StockUnits::requireSchema();
    if (!$quarantineConfirmed && db_one("SELECT 1 FROM service_details WHERE service_id=? AND stock_state='terpasang'", [$id])) {
        throw new DomainException('Lepas part terpasang dan konfirmasi karantina sebelum membatalkan servis.');
    }
    StockUnits::service($id, 'release');
    db_delete('service_details', 'service_id=?', [$id]);
}
