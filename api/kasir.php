<?php
// =============================================================================
// ServisKu - API: Kasir / Pembayaran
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

// ── GET: Ambil ringkasan tagihan ──────────────────────────────────────────────
if ($method === 'GET') {

    if ($action === 'list-unpaid') {
        $search = trim($_GET['search'] ?? '');
        $status = trim($_GET['status'] ?? '');
        $limit  = (int)($_GET['limit'] ?? 80);
        $limit  = max(1, min(200, $limit));

        $where = ["s.payment_status != 'lunas'", "s.status NOT IN ('batal','diambil')"];
        $params = [];

        if ($status !== '') {
            $where[] = 's.status = ?';
            $params[] = $status;
        }

        if ($search !== '') {
            $where[] = '(s.service_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ? OR s.device_brand LIKE ? OR s.device_model LIKE ?)';
            $kw = '%' . $search . '%';
            $params = array_merge($params, [$kw, $kw, $kw, $kw, $kw]);
        }

        $rows = db_query(
            "SELECT s.id, s.service_number, s.status, s.priority,
                    s.total_bill, s.dp_amount, s.payment_status, s.payment_method,
                    s.payment_receipt_photo, s.payment_receipt_method,
                    s.device_type, s.device_brand, s.device_model,
                    s.created_at, s.updated_at,
                    c.name AS customer_name, c.phone AS customer_phone
             FROM services s
             JOIN customers c ON c.id = s.customer_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY
                CASE s.priority WHEN 'urgent' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END,
                s.created_at DESC
             LIMIT ?",
            [...$params, $limit]
        );

        $services = array_map(function(array $r) {
            $receiptPath = normalizeUploadPath((string)($r['payment_receipt_photo'] ?? ''));
            $totalBill = (float)($r['total_bill'] ?? 0);
            $dpAmount  = (float)($r['dp_amount'] ?? 0);
            $r['sisa_tagihan'] = max(0, $totalBill - $dpAmount);
            $r['payment_receipt_photo'] = $receiptPath ?: null;
            $r['payment_receipt_url'] = $receiptPath ? (BASE_URL . '/' . ltrim($receiptPath, '/')) : null;
            return $r;
        }, $rows);

        jsonSuccess(['services' => $services]);
    }

    if ($action === 'summary') {
        $id  = (int) ($_GET['id'] ?? 0);
        $svc = db_one(
            "SELECT s.*,
                    c.name AS customer_name, c.phone AS customer_phone, c.email AS customer_email,
                    u.full_name AS technician_name,
                    r.full_name AS received_by_name
             FROM services s
             JOIN customers c ON c.id = s.customer_id
             LEFT JOIN users u ON u.id = s.technician_id
             LEFT JOIN users r ON r.id = s.received_by
             WHERE s.id = ?", [$id]
        );
        if (!$svc) jsonError('Servis tidak ditemukan', 404);

        $receiptPath = normalizeUploadPath((string)($svc['payment_receipt_photo'] ?? ''));
        if ($receiptPath === '') {
            $receiptRow = db_one(
                "SELECT receipt_photo
                 FROM finance_logs
                 WHERE type = 'pendapatan'
                   AND description LIKE ?
                   AND receipt_photo IS NOT NULL
                   AND TRIM(receipt_photo) != ''
                 ORDER BY id DESC
                 LIMIT 1",
                ['%' . $svc['service_number'] . '%']
            );
            if (!empty($receiptRow['receipt_photo'])) {
                $receiptPath = normalizeUploadPath((string)$receiptRow['receipt_photo']);
            }
                }

        $parts = db_query(
            "SELECT sd.*, i.name AS part_name, i.category
             FROM service_details sd JOIN inventory i ON i.id = sd.inventory_id
             WHERE sd.service_id = ? ORDER BY sd.installed_at",
            [$id]
        );

        $totalParts   = array_sum(array_map(fn($p) => $p['sell_price'] * $p['quantity'], $parts));
        $serviceFee   = (float)($svc['service_fee'] ?? 0);
        $discount     = (float)($svc['discount'] ?? 0);
        $dpAmount     = (float)($svc['dp_amount'] ?? 0);
        $totalBill    = max(0, $totalParts + $serviceFee - $discount);
        $sisaTagihan  = max(0, $totalBill - $dpAmount);

        jsonSuccess([
            'service'          => $svc,
            'parts'            => $parts,
            'total_parts'      => $totalParts,
            'service_fee'      => $serviceFee,
            'discount'         => $discount,
            'total_bill'       => $totalBill,
            'dp_amount'        => $dpAmount,
            'sisa_tagihan'     => $sisaTagihan,
            'payment_status'   => $svc['payment_status'],
            'payment_method'   => $svc['payment_method'],
            'payment_receipt_method' => $svc['payment_receipt_method'] ?? null,
            'receipt_photo'    => $receiptPath,
            'receipt_photo_url'=> $receiptPath ? (BASE_URL . '/' . ltrim($receiptPath, '/')) : null,
        ]);
    }

    // List transaksi harian
    $date    = $_GET['date'] ?? date('Y-m-d');
    $rows    = db_query(
        "SELECT s.id, s.service_number, s.total_bill, s.paid_amount, s.payment_method,
                s.payment_status, s.paid_at, s.service_fee,
                c.name AS customer_name,
                s.device_type, s.device_brand, s.device_model
         FROM services s JOIN customers c ON c.id = s.customer_id
         WHERE date(s.paid_at) = ? AND s.payment_status = 'lunas'
         ORDER BY s.paid_at DESC",
        [$date]
    );
    $totalRevenue = array_sum(array_column($rows, 'paid_amount'));
    jsonSuccess(['transactions' => $rows, 'total_revenue' => $totalRevenue, 'date' => $date]);
}

// ── POST: Proses Pembayaran ───────────────────────────────────────────────────
if ($method === 'POST') {
    requireRole(['admin', 'kasir']);

    if ($action === 'upload-proof') {
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $proofMethod = trim((string)($_POST['payment_method'] ?? ''));

        if ($serviceId <= 0) jsonError('service_id wajib diisi');

        $svc = db_one("SELECT id, service_number, payment_status, payment_receipt_photo, payment_receipt_method FROM services WHERE id = ?", [$serviceId]);
        if (!$svc) jsonError('Servis tidak ditemukan', 404);

        if (($svc['payment_status'] ?? '') === 'lunas') {
            jsonError('Servis sudah lunas, bukti pembayaran tidak dapat diubah dari endpoint ini');
        }

        $file = $_FILES['proof'] ?? $_FILES['photo'] ?? null;
        if (!$file) jsonError('File bukti pembayaran belum dipilih');

        $uploadedPath = handleImageUpload($file, 'payment-proofs/service_' . $serviceId);
        if (!$uploadedPath) {
            jsonError('Gagal upload bukti pembayaran. Pastikan format gambar (JPG/PNG/WEBP) dan ukuran maksimal 5MB');
        }

        $oldPath = normalizeUploadPath((string)($svc['payment_receipt_photo'] ?? ''));
        $newPath = normalizeUploadPath((string)$uploadedPath);
        if ($newPath === '') {
            jsonError('Path file bukti pembayaran tidak valid');
        }

        $user = currentUser();
        db_update('services', [
            'payment_receipt_photo' => $newPath,
            'payment_receipt_method' => $proofMethod !== '' ? $proofMethod : ($svc['payment_receipt_method'] ?? null),
        ], 'id = ?', [$serviceId]);

        db_insert('service_logs', [
            'service_id' => $serviceId,
            'type'       => 'payment_proof_uploaded',
            'message'    => 'Bukti pembayaran diupload' . ($proofMethod !== '' ? ' (' . $proofMethod . ')' : ''),
            'user_id'    => $user['id'],
        ]);

        if ($oldPath !== '' && $oldPath !== $newPath) {
            deleteUploadedFile($oldPath);
        }

        logAudit('update', 'services', $serviceId, [
            'payment_receipt_photo' => $oldPath ?: null,
            'payment_receipt_method' => $svc['payment_receipt_method'] ?? null,
        ], [
            'payment_receipt_photo' => $newPath,
            'payment_receipt_method' => $proofMethod !== '' ? $proofMethod : ($svc['payment_receipt_method'] ?? null),
        ]);

        jsonSuccess([
            'service_id' => $serviceId,
            'receipt_photo' => $newPath,
            'receipt_photo_url' => BASE_URL . '/' . ltrim($newPath, '/'),
            'payment_method' => $proofMethod !== '' ? $proofMethod : ($svc['payment_receipt_method'] ?? null),
        ], 'Bukti pembayaran berhasil diupload');
    }

    $data      = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $serviceId = (int) ($data['service_id'] ?? 0);
    $method_   = trim($data['payment_method'] ?? '');
    $paid      = (float) ($data['paid_amount'] ?? 0);
    $discount  = (float) ($data['discount'] ?? 0);
    $serviceFee= (float) ($data['service_fee'] ?? 0);
    $receiptPhotoPayload = normalizeUploadPath((string)($data['receipt_photo'] ?? ''));
    $isDP      = !empty($data['is_dp']);
    $user      = currentUser();

    if (!$serviceId) jsonError('service_id wajib diisi');
    if (empty($method_)) jsonError('Metode pembayaran wajib dipilih');

    // Validasi: service_fee dan discount harus non-negatif (BUG 29 fix)
    if ($serviceFee < 0) jsonError('Biaya jasa tidak boleh negatif');
    if ($discount < 0) jsonError('Diskon tidak boleh negatif');

    $svc = db_one("SELECT * FROM services WHERE id = ?", [$serviceId]);
    if (!$svc) jsonError('Servis tidak ditemukan', 404);
    if ($svc['payment_status'] === 'lunas') jsonError('Servis ini sudah lunas');

    $proofRequiredMethods = ['transfer', 'qris', 'debit', 'kredit', 'lainnya'];
    $receiptPhotoFromService = normalizeUploadPath((string)($svc['payment_receipt_photo'] ?? ''));
    $receiptPhoto = $receiptPhotoPayload ?: $receiptPhotoFromService;

    if (in_array($method_, $proofRequiredMethods, true) && empty($receiptPhoto)) {
        jsonError('Bukti pembayaran wajib diupload untuk metode non-tunai (QRIS/Transfer/Kartu/Lainnya)');
    }

    // Hitung total dari DB (Clean up old promo item first)
    db_delete('service_details', 'service_id = ? AND is_promo_item = 1', [$serviceId]);
    db_update('services', ['promo_id' => null], 'id = ?', [$serviceId]);

    $totalPartsBeforePromo = (float) db_one(
        "SELECT COALESCE(SUM(sell_price * quantity), 0) AS total FROM service_details WHERE service_id = ?",
        [$serviceId]
    )['total'];

    $currentNet = $totalPartsBeforePromo + $serviceFee; // Before discount

    // Cari promo
    $date = date('Y-m-d');
    $promo = db_one("SELECT * FROM promotions 
                     WHERE is_active = 1 
                     AND (start_date IS NULL OR start_date <= ?)
                     AND (end_date IS NULL OR end_date >= ?)
                     AND min_spend <= ?
                     ORDER BY min_spend DESC LIMIT 1", [$date, $date, $currentNet]);

    if ($promo) {
        db_update('services', ['promo_id' => $promo['id']], 'id = ?', [$serviceId]);
        
        if ($promo['type'] === 'free_item' && $promo['reward_item_id']) {
            $item = db_one("SELECT * FROM inventory WHERE id = ?", [$promo['reward_item_id']]);
            if ($item) {
                $itemSellPrice = (float)($item['sell_price']);
                db_insert('service_details', [
                    'service_id' => $serviceId,
                    'inventory_id' => $item['id'],
                    'quantity' => 1,
                    'cost_price' => (float)($item['cost_price'] ?? 0),
                    'sell_price' => $itemSellPrice,
                    'notes' => '--PROMO-- ' . $item['name'],
                    'installed_by' => $user['id'],
                    'is_promo_item' => 1
                ]);
            }
        } elseif ($promo['type'] === 'discount_nominal') {
            $discount = (float)$promo['reward_value'];
        } elseif ($promo['type'] === 'discount_percent') {
            $discount = $currentNet * ((float)$promo['reward_value'] / 100);
        }
    }

    $totalParts = (float) db_one(
        "SELECT COALESCE(SUM(sell_price * quantity), 0) AS total FROM service_details WHERE service_id = ?",
        [$serviceId]
    )['total'];
    $totalPartsModal = (float) db_one(
        "SELECT COALESCE(SUM(buy_price * quantity), 0) AS total FROM service_details WHERE service_id = ? AND is_promo_item = 0",
        [$serviceId]
    )['total'];
    $totalBill = max(0, $totalParts + $serviceFee - $discount);
    $dpBefore  = (float)($svc['dp_amount'] ?? 0);
    $sisaTagihan = max(0, $totalBill - $dpBefore);

    // BUG 5 fix: Izinkan zero-cost services ditandai lunas tanpa pembayaran
    if ($totalBill <= 0 && $paid <= 0) {
        $paid = 0;
        $isDP = false;
    } elseif ($paid <= 0) {
        jsonError('Jumlah bayar harus lebih dari 0');
    }

    // BUG 6 fix: Jika DP tapi pembayaran mencukupi sisa, otomatis jadi lunas
    $newPaid = $dpBefore + $paid;
    if ($isDP && $newPaid >= $totalBill) {
        // Pembayaran DP ternyata sudah cukup untuk lunas
        $payStatus = 'lunas';
    } elseif ($isDP) {
        $payStatus = 'dp';
    } else {
        $payStatus = ($newPaid >= $totalBill) ? 'lunas' : 'dp';
    }

    // BUG 1 fix: dp_amount tidak boleh melebihi total_bill
    $newDpAmount = min($dpBefore + $paid, $totalBill);

    $kembalian = 0;
    if ($payStatus === 'lunas' && $paid > $sisaTagihan) {
        $kembalian = $paid - $sisaTagihan;
    }

    $updateData = [
        'service_fee'      => $serviceFee,
        'discount'         => $discount,
        'total_bill'       => $totalBill,
        'total_parts_cost' => $totalParts,
        'total_parts_modal'=> $totalPartsModal,
        'payment_method'   => $method_,
        'payment_status'   => $payStatus,
        'paid_amount'      => min($newPaid, $totalBill),
        'dp_amount'        => $newDpAmount,
    ];

    if (in_array($method_, $proofRequiredMethods, true)) {
        $updateData['payment_receipt_photo'] = $receiptPhoto ?: null;
        $updateData['payment_receipt_method'] = $method_;
    } else {
        $updateData['payment_receipt_photo'] = null;
        $updateData['payment_receipt_method'] = null;
    }

    if ($payStatus === 'lunas') {
        $updateData['paid_at'] = date('Y-m-d H:i:s');
        // Update status servis ke siap_diambil jika sudah selesai
        if ($svc['status'] === 'selesai') {
            $updateData['status'] = 'siap_diambil';
        }
    }

    $waLink = null;
    $shouldFinalizeStock = ($payStatus === 'lunas' && $svc['payment_status'] !== 'lunas');

    // Optimistic locking: simpan versi saat ini
    $currentVersion = (int)($svc['version'] ?? 1);
    $updateData['version'] = $currentVersion + 1;

    $pdo = db();
    try {
        $pdo->beginTransaction();

        // Optimistic lock check: pastikan tidak ada perubahan concurrent
        $versionCheck = db_exec(
            "UPDATE services SET version = ? WHERE id = ? AND version = ?",
            [$currentVersion + 1, $serviceId, $currentVersion]
        );
        if ($versionCheck === 0) {
            throw new RuntimeException('Data servis telah diubah oleh pengguna lain. Silakan refresh dan coba lagi.');
        }

        // Stok part workshop baru benar-benar dikurangi saat pembayaran lunas.
        if ($shouldFinalizeStock) {
            finalizeStockForServicePayment($serviceId, $user['id'], $svc['service_number']);
        }

        db_update('services', $updateData, 'id = ?', [$serviceId]);

        // Catat ke finance_logs
        db_insert('finance_logs', [
            'type'        => 'pendapatan',
            'description' => "Pembayaran servis {$svc['service_number']}" . ($isDP ? ' (DP)' : ''),
            'amount'      => $paid,
            'period'      => date('Y-m'),
            'receipt_photo' => in_array($method_, $proofRequiredMethods, true) ? ($receiptPhoto ?: null) : null,
            'user_id'     => $user['id'],
        ]);

        // Log servis
        db_insert('service_logs', [
            'service_id' => $serviceId,
            'type'       => 'payment',
            'message'    => "Pembayaran {$method_}: " . formatRupiah($paid) . ($isDP ? ' (DP)' : ' (Lunas)'),
            'user_id'    => $user['id'],
        ]);

        // WA link konfirmasi lunas
        if ($payStatus === 'lunas') {
            $svcFull = db_one(
                "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone
                 FROM services s JOIN customers c ON c.id = s.customer_id WHERE s.id = ?",
                [$serviceId]
            );
            $waLink = generateWALinkForService($svcFull, 'status_siap_diambil');
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonError(APP_DEBUG ? ('Gagal memproses pembayaran: ' . $e->getMessage()) : 'Gagal memproses pembayaran');
    }

    logAudit('payment', 'services', $serviceId, null, [
        'amount' => $paid,
        'method' => $method_,
        'status' => $payStatus,
        'receipt_photo' => in_array($method_, $proofRequiredMethods, true) ? ($receiptPhoto ?: null) : null,
    ]);

    jsonSuccess([
        'payment_status' => $payStatus,
        'total_bill'     => $totalBill,
        'paid_amount'    => $updateData['paid_amount'],
        'kembalian'      => $kembalian,
        'wa_link'        => $waLink,
        'print_url'      => BASE_URL . '/cetak-nota.php?id=' . $serviceId . '&type=pembayaran&print=1',
    ], $payStatus === 'lunas' ? 'Pembayaran lunas! Kembalian: ' . formatRupiah($kembalian) : 'DP berhasil disimpan');
}

// ── PUT: Update diskon / service fee ─────────────────────────────────────────
if ($method === 'PUT') {
    requireRole(['admin', 'kasir']);
    $id   = (int) ($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    $allowed = ['service_fee', 'discount', 'warranty_days', 'warranty_notes', 'technician_id'];
    $update  = [];
    foreach ($allowed as $f) {
        if (array_key_exists($f, $data)) $update[$f] = $data[$f];
    }
    if (empty($update)) jsonError('Tidak ada data');

    // Recalculate total jika ada perubahan fee/diskon
    if (isset($update['service_fee']) || isset($update['discount'])) {
        $svc = db_one("SELECT * FROM services WHERE id = ?", [$id]);
        $parts = db_one(
            "SELECT COALESCE(SUM(sell_price * quantity), 0) AS total FROM service_details WHERE service_id = ?", [$id]
        )['total'];
        $fee  = (float)($update['service_fee'] ?? $svc['service_fee']);
        $disc = (float)($update['discount']    ?? $svc['discount']);
        $update['total_bill'] = max(0, (float)$parts + $fee - $disc);
    }

    db_update('services', $update, 'id = ?', [$id]);
    jsonSuccess(['total_bill' => $update['total_bill'] ?? null], 'Data diperbarui');
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function finalizeStockForServicePayment(int $serviceId, int $userId, string $serviceNumber): void {
    $expectedRows = db_query(
        "SELECT sd.inventory_id,
                COALESCE(SUM(sd.quantity), 0) AS qty,
                COALESCE(AVG(sd.sell_price), 0) AS sell_price
         FROM service_details sd
         WHERE sd.service_id = ?
         GROUP BY sd.inventory_id",
        [$serviceId]
    );

    if (empty($expectedRows)) {
        return;
    }

    // Migration-safe: jika dulu sudah pernah dipotong, hanya kurangi selisih yang belum terpotong.
    $appliedRows = db_query(
        "SELECT inventory_id,
                COALESCE(SUM(CASE WHEN type = 'keluar' THEN quantity
                                  WHEN type = 'retur'  THEN -quantity
                                  ELSE 0 END), 0) AS qty
         FROM stock_transactions
         WHERE reference_type = 'service' AND reference_id = ?
         GROUP BY inventory_id",
        [$serviceId]
    );

    $appliedMap = [];
    foreach ($appliedRows as $r) {
        $appliedMap[(int)$r['inventory_id']] = (int)$r['qty'];
    }

    foreach ($expectedRows as $row) {
        $inventoryId = (int)$row['inventory_id'];
        $expectedQty = (int)$row['qty'];
        if ($expectedQty <= 0) continue;

        $alreadyApplied = max(0, (int)($appliedMap[$inventoryId] ?? 0));
        $toApply = $expectedQty - $alreadyApplied;
        if ($toApply <= 0) continue;

        $inv = db_one("SELECT id, name, stock, unit FROM inventory WHERE id = ?", [$inventoryId]);
        if (!$inv) {
            throw new RuntimeException('Item inventory tidak ditemukan saat finalisasi stok pembayaran.');
        }

        $stockBefore = (int)$inv['stock'];
        if ($stockBefore < $toApply) {
            throw new RuntimeException("Stok {$inv['name']} tidak cukup untuk finalisasi pembayaran. Sisa: {$stockBefore} {$inv['unit']}, dibutuhkan: {$toApply} {$inv['unit']}.");
        }

        $stockAfter = $stockBefore - $toApply;
        db_update('inventory', ['stock' => $stockAfter], 'id = ?', [$inventoryId]);

        db_insert('stock_transactions', [
            'inventory_id'   => $inventoryId,
            'type'           => 'keluar',
            'quantity'       => $toApply,
            'stock_before'   => $stockBefore,
            'stock_after'    => $stockAfter,
            'reference_type' => 'service',
            'reference_id'   => $serviceId,
            'unit_price'     => (float)($row['sell_price'] ?? 0),
            'notes'          => "Finalisasi stok setelah pembayaran servis #{$serviceNumber}",
            'user_id'        => $userId,
        ]);
    }
}

function normalizeUploadPath(string $path): string {
    $path = trim($path);
    if ($path === '') return '';

    if (filter_var($path, FILTER_VALIDATE_URL)) {
        $parsedPath = (string) parse_url($path, PHP_URL_PATH);
        $path = ltrim($parsedPath, '/');
    }

    $basePrefix = trim(BASE_URL, '/');
    if ($basePrefix !== '' && str_starts_with($path, $basePrefix . '/')) {
        $path = substr($path, strlen($basePrefix) + 1);
    }

    $path = ltrim($path, '/');
    if (!str_starts_with($path, 'uploads/')) {
        return '';
    }

    return $path;
}

jsonError('Method tidak diizinkan', 405);
