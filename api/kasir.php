<?php
// =============================================================================
// ServisKu - API: Kasir / Pembayaran
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/promo-pricing.php';
require_once BASE_PATH . '/includes/payment-journal.php';
require_once BASE_PATH . '/includes/checkout.php';
require_once BASE_PATH . '/includes/service-workflow.php';
require_once BASE_PATH . '/includes/stock-units.php';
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

        $where = ["s.deleted_at IS NULL", "s.payment_status != 'lunas'", "s.status NOT IN ('batal','diambil')"];
        $params = [];

        if ($status !== '') {
            $where[] = 's.status = ?';
            $params[] = $status;
        }

        if ($search !== '') {
            $where[] = '(s.service_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ? OR normalized_phone(c.phone) LIKE ? OR s.device_brand LIKE ? OR s.device_model LIKE ?)';
            $kw = '%' . $search . '%';
            $params = array_merge($params, [$kw, $kw, $kw, (customerPhone($search,true) ?: '#').'%', $kw, $kw]);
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
             WHERE s.id = ? AND s.deleted_at IS NULL", [$id]
        );
        if (!$svc) jsonError('Servis tidak ditemukan', 404);

        $receiptPath = normalizeUploadPath((string)($svc['payment_receipt_photo'] ?? ''));
        // Sebuah bukti DP tidak dapat digunakan untuk pembayaran berikutnya.
        if ($receiptPath !== '' && $svc['payment_status'] === 'dp'
            && db_one("SELECT 1 FROM sqlite_master WHERE name='payment_journal'")
            && db_one('SELECT 1 FROM payment_journal WHERE receipt_photo=?', [$receiptPath])) {
            $receiptPath = '';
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
        $sisaTagihan  = $svc['status'] === 'batal' ? 0 : max(0, $totalBill - $dpAmount);

        jsonSuccess([
            'service'          => $svc,
            'parts'            => $parts,
            'total_parts'      => $totalParts,
            'service_fee'      => $serviceFee,
            'discount'         => $discount,
            'total_bill'       => $totalBill,
            'dp_amount'        => $dpAmount,
            'refunded'         => Checkout::refunded('service', $id),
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
    require_once BASE_PATH . '/includes/reports.php';
    try {
        $day = new ShopReport(substr($date,0,7),1,$date,$date);
    } catch (DomainException | TypeError $e) {
        jsonError('Tanggal tidak valid.',422);
    }
    $rows = $day->transactions('', '', 'service');
    $totalRevenue = $day->summary['pendapatan_servis'];
    jsonSuccess(['transactions' => $rows, 'total_revenue' => $totalRevenue, 'date' => $date]);
}

// ── POST: Proses Pembayaran ───────────────────────────────────────────────────
if ($method === 'POST') {
    requireRole(['admin', 'kasir']);

    if ($action === 'upload-proof') {
        $serviceId = (int)($_POST['service_id'] ?? 0);
        $proofMethod = trim((string)($_POST['payment_method'] ?? ''));

        if ($serviceId <= 0) jsonError('service_id wajib diisi');

        if (!in_array($proofMethod, ['transfer','qris','debit','kredit','lainnya'], true)) {
            jsonError('Pilih metode nontunai untuk bukti ini.');
        }
        $file = $_FILES['proof'] ?? $_FILES['photo'] ?? null;
        try {
            $file = Checkout::validateProof($file);
        } catch (DomainException $e) {
            jsonError($e->getMessage());
        }
        $newPath = null;
        try {
            Checkout::requireSchema();
            db()->beginTransaction();
            $locked = db_exec("UPDATE services SET version=version+1 WHERE id=? AND deleted_at IS NULL
                AND status<>'batal' AND payment_status IN ('belum_bayar','dp')", [$serviceId]);
            if (!$locked) throw new DomainException('Nota tidak ditemukan atau sudah ditutup.');
            $newPath = handleImageUpload($file, 'payment-proofs/service_' . $serviceId);
            if (!$newPath) throw new DomainException('Gagal menyimpan bukti pembayaran. Periksa format dan ukuran berkas.');
            db_update('services', ['payment_receipt_photo'=>$newPath, 'payment_receipt_method'=>$proofMethod],
                'id=?', [$serviceId]);
            db_insert('service_logs', ['service_id'=>$serviceId, 'type'=>'payment_proof_uploaded',
                'message'=>'Bukti pembayaran diunggah (' . $proofMethod . ')', 'user_id'=>currentUser()['id']]);
            logAudit('update','services',$serviceId,null,['payment_method'=>$proofMethod]);
            $version = db_one('SELECT version FROM services WHERE id=?', [$serviceId])['version'];
            db()->commit();
        } catch (Throwable $e) {
            if (db()->inTransaction()) db()->rollBack();
            if ($newPath) deleteUploadedFile($newPath);
            jsonError($e instanceof DomainException ? $e->getMessage() : 'Bukti pembayaran gagal disimpan.');
        }

        jsonSuccess([
            'version' => $version,
            'service_id' => $serviceId,
            'receipt_photo' => $newPath,
            'receipt_photo_url' => BASE_URL . '/' . ltrim($newPath, '/'),
            'payment_method' => $proofMethod,
        ], 'Bukti pembayaran berhasil diupload');
    }

    $data      = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    if (!in_array($action, ['','pay'], true)) jsonError('Aksi kasir tidak valid.');
    Checkout::run('service.pay', $data, static function () use ($data) {
        $pdo = db();
        $user = currentUser();
        $serviceId = (int)($data['service_id'] ?? 0);
        $method_ = Checkout::method($data['payment_method'] ?? null);
        $paid = Checkout::amount($data['paid_amount'] ?? null);
        $svc = db_one('SELECT * FROM services WHERE id=?', [$serviceId]);
        if (!$svc || $svc['deleted_at'] !== null || $svc['status'] === 'batal') {
            throw new DomainException('Servis sudah dibatalkan atau dihapus.');
        }
        if (!in_array($svc['payment_status'], ['belum_bayar','dp'], true)) {
            throw new DomainException('Servis sudah lunas atau ditutup.');
        }
        if (isset($data['expected_version']) && (int)$data['expected_version'] !== (int)$svc['version']) {
            throw new DomainException('Versi servis berubah. Muat ulang rincian pembayaran.');
        }
        $dpBefore = (int)$svc['dp_amount'];
        Checkout::checkBalance('service', $serviceId, $dpBefore, $data);
        if ($dpBefore !== (int)$svc['paid_amount']) throw new DomainException('Saldo servis tidak konsisten.');
        $serviceFee = Checkout::amount($data['service_fee'] ?? $svc['service_fee']);
        $manual = Checkout::amount($data['discount'] ?? $svc['discount']);
        if ($svc['payment_status'] === 'dp' && $manual !== (int)$svc['discount']) {
            throw new DomainException('Diskon terkunci setelah DP.');
        }
        ServiceWorkflow::verify($serviceId,$serviceFee);
        $quote = PromoPricing::service($pdo, $serviceId, $serviceFee, $manual);
        $totalBill = $quote['total'];
        if (isset($data['expected_total']) && (int)$data['expected_total'] !== $totalBill) {
            throw new DomainException('Total berubah. Muat ulang rincian sebelum menerima pembayaran.');
        }
        if (!$totalBill && ($paid || !empty($data['is_dp']) || $method_!=='tunai')) {
            throw new DomainException('Tutup tagihan nol tanpa uang atau DP melalui metode tunai.');
        }
        if ($dpBefore > $totalBill || ($paid === 0 && $totalBill > 0)) throw new DomainException('Jumlah bayar tidak sesuai.');
        $settlement = PromoPricing::payment($totalBill-$dpBefore, $paid, $method_);
        $acceptedPay = $settlement['received'];
        $kembalian = $settlement['change'];
        $newPaid = $dpBefore + $acceptedPay;
        $payStatus = $newPaid === $totalBill ? 'lunas' : 'dp';
        if ($payStatus === 'dp' && array_key_exists('is_dp', $data) && !$data['is_dp']) {
            throw new DomainException('Pembayaran kurang. Pilih Simpan DP untuk pembayaran sebagian.');
        }
        $receiptPhoto = null;
        if ($method_ !== 'tunai') {
            $receiptPhoto = $data['receipt_photo'] ?? $svc['payment_receipt_photo'];
            if (!is_string($receiptPhoto) || $receiptPhoto !== $svc['payment_receipt_photo']
                || $method_ !== $svc['payment_receipt_method']
                || !preg_match("~^uploads/payment-proofs/service_{$serviceId}/img_[a-zA-Z0-9_-]+\\.(jpg|jpeg|png|webp)$~iD", $receiptPhoto)
                || !is_file(BASE_PATH . '/' . $receiptPhoto) || !@getimagesize(BASE_PATH . '/' . $receiptPhoto)
                || db_one('SELECT 1 FROM payment_journal WHERE receipt_photo=?', [$receiptPhoto])) {
                throw new DomainException('Unggah bukti baru yang sesuai dengan nota dan metode pembayaran.');
            }
        }
        $updateData = [
            'service_fee'=>$serviceFee, 'discount'=>$quote['discount'], 'total_bill'=>$totalBill,
            'total_parts_cost'=>$quote['parts'], 'total_parts_modal'=>$quote['cost'],
            'payment_method'=>$method_, 'payment_status'=>$payStatus, 'paid_amount'=>$newPaid,
            'dp_amount'=>$newPaid, 'version'=>(int)$svc['version']+1,
            'payment_receipt_photo'=>$receiptPhoto, 'payment_receipt_method'=>$receiptPhoto ? $method_ : null,
        ];
        $shouldFinalizeStock = $payStatus === 'lunas';
        if ($shouldFinalizeStock) {
            $updateData['paid_at'] = date('Y-m-d H:i:s');
        }
        if (empty($quote['locked'])) {
            db_delete('service_details', 'service_id = ? AND is_promo_item = 1', [$serviceId]);
            $updateData['promo_id'] = $quote['promo']['id'] ?? null;
        }
        if ($quote['gift'] !== null) {
            $gift = $quote['gift'];
            db_insert('service_details', [
                'service_id' => $serviceId,
                'inventory_id' => $gift['id'],
                'quantity' => 1,
                'cost_price' => $gift['buy_price'],
                'buy_price' => $gift['buy_price'],
                'sell_price' => 0,
                'notes' => '--PROMO-- ' . $gift['name'],
                'stock_state' => 'dipesan',
                'installed_at' => null,
                'is_promo_item' => 1,
            ]);
        }

        StockAvailability::checkService($pdo, $serviceId);
        StockUnits::service($serviceId, $shouldFinalizeStock ? 'settle' : 'check');
        // Stok part workshop baru benar-benar dikurangi saat pembayaran lunas.
        if ($shouldFinalizeStock) {
            finalizeStockForServicePayment($serviceId, $user['id'], $svc['service_number']);
        }

        if (db_update('services', $updateData, 'id=? AND version=?', [$serviceId, $svc['version']]) !== 1) {
            throw new DomainException('Servis berubah. Muat ulang rincian.');
        }

        // Catat ke finance_logs
        $financeId = db_insert('finance_logs', [
            'type'        => 'pendapatan',
            'description' => "Pembayaran servis {$svc['service_number']}" . ($payStatus === 'dp' ? ' (DP)' : ''),
            'amount'      => $acceptedPay,
            'period'      => date('Y-m'),
            'receipt_photo' => $receiptPhoto,
            'user_id'     => $user['id'],
        ]);

        PaymentJournal::record($pdo, [
            'service_id' => $serviceId, 'finance_log_id' => $financeId,
            'tendered' => $paid, 'received' => $acceptedPay, 'change_amount' => $kembalian,
            'method' => $method_, 'payment_status' => $payStatus,
            'receipt_photo' => $receiptPhoto,
            'received_by' => $user['id'], 'request_id' => $data['request_id'],
        ]);

        // Log servis
        db_insert('service_logs', [
            'service_id' => $serviceId,
            'type'       => 'payment',
            'message'    => "Pembayaran {$method_}: " . formatRupiah($acceptedPay) . ($payStatus === 'dp' ? ' (DP)' : ' (Lunas)'),
            'user_id'    => $user['id'],
        ]);

        logAudit('payment', 'services', $serviceId, null, [
            'amount'=>$acceptedPay, 'payment_method'=>$method_, 'payment_status'=>$payStatus,
        ]);

        // Hanya siapkan tautan. Tindakan cetak dan kirim menunggu hasil commit di kasir.
        $waLink = null;
        if ($shouldFinalizeStock && $svc['status']==='siap_diambil') {
            $full = db_one("SELECT s.*, c.name AS customer_name, c.phone AS customer_phone
                FROM services s JOIN customers c ON c.id=s.customer_id WHERE s.id=?", [$serviceId]);
            $message = generateWAMessage($full,'status_siap_diambil');
            if ($message && $full['customer_phone']) $waLink = generateWALink($full['customer_phone'], $message);
        }
        return [[
            'payment_status'=>$payStatus, 'total_bill'=>$totalBill, 'paid_amount'=>$newPaid,
            'received'=>$acceptedPay, 'kembalian'=>$kembalian, 'wa_link'=>$waLink,
            'print_url'=>BASE_URL . '/cetak-nota.php?id=' . $serviceId . '&type=pembayaran&print=1',
        ], $shouldFinalizeStock ? 'Pembayaran lunas! Kembalian: ' . formatRupiah($kembalian) : 'DP berhasil disimpan'];
    });
}

// ── PUT: Update diskon / service fee ─────────────────────────────────────────
if ($method === 'PUT') {
    requireRole(['admin', 'kasir']);
    $id   = (int) ($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    $allowed = ['service_fee', 'discount', 'warranty_days', 'warranty_notes', 'technician_id'];
    $update  = [];
    foreach ($allowed as $f) {
        if (array_key_exists($f, $data)) $update[$f] = $data[$f];
    }
    if (empty($update)) jsonError('Tidak ada data');

    try {
        $total = Checkout::editService($id, $update);
    } catch (Throwable $e) {
        jsonError($e instanceof DomainException ? $e->getMessage() : 'Data gagal diperbarui.', 409);
    }
    jsonSuccess(['total_bill'=>$total], 'Data diperbarui');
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
