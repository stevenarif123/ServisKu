<?php
// =============================================================================
// ServisKu - API: Service Details (pemakaian spare part)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

$method    = $_SERVER['REQUEST_METHOD'];
$serviceId = (int) ($_GET['service_id'] ?? 0);

if (!$serviceId) jsonError('service_id wajib diisi');

$service = db_one("SELECT * FROM services WHERE id = ? AND deleted_at IS NULL", [$serviceId]);
if (!$service) jsonError('Servis tidak ditemukan', 404);

// ── GET: list parts yang dipakai ─────────────────────────────────────────────
if ($method === 'GET') {
    $details = db_query(
        "SELECT sd.*, i.name AS part_name, i.category, i.unit, i.has_serial
         FROM service_details sd
         JOIN inventory i ON i.id = sd.inventory_id
         WHERE sd.service_id = ?
         ORDER BY sd.installed_at",
        [$serviceId]
    );

    // Hitung total part
    $totalParts = array_reduce($details, function($sum, $d) {
        return $sum + ((float)($d['sell_price'] ?? 0) * (int)($d['quantity'] ?? 0));
    }, 0.0);

    jsonSuccess(['details' => $details, 'total_parts' => $totalParts]);
}

requireRole(['admin', 'kasir', 'teknisi']);
require_once BASE_PATH . '/includes/stock-availability.php';
require_once BASE_PATH . '/includes/stock-units.php';

if (!in_array($method, ['POST','DELETE'], true)) jsonError('Method tidak diizinkan', 405);
$action = $method === 'DELETE' ? 'release' : ($_GET['action'] ?? '');
if (!in_array($action, ['', 'install', 'release'], true) || ($action === 'release' && $method !== 'DELETE')) {
    jsonError('Aksi part tidak valid.');
}
$data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$user = currentUser();
$pdo = db();
try {
    StockUnits::requireSchema();
    StockAvailability::guardEdits($pdo);
    $pdo->beginTransaction();
    // Ambil hak tulis sebelum membaca ulang stok, pemilik SN dan status nota.
    $changed = db_exec("UPDATE services SET version=version+1 WHERE id=? AND deleted_at IS NULL
        AND status NOT IN ('batal','diambil')
        AND (payment_status='belum_bayar' OR (payment_status='dp' AND ?='install'))", [$serviceId, $action]);
    if (!$changed) throw new DomainException('Servis sudah ditutup, dibatalkan atau menerima pembayaran.');

    require_once BASE_PATH.'/includes/service-workflow.php';
    $current=db_one('SELECT * FROM services WHERE id=?',[$serviceId]);
    ServiceWorkflow::technician($current);
    if (!in_array($current['status'],['dicek','menunggu_part','dikerjakan'],true)
        || ($action==='install' && $current['status']!=='dikerjakan')) {
        throw new DomainException('Periksa status tiket sebelum mengubah part. Pemasangan hanya saat Dikerjakan.');
    }
    if ($action === 'install' && db_one("SELECT 1 FROM sqlite_master WHERE name='payment_corrections'")
        && db_one("SELECT 1 FROM payment_corrections WHERE status='pending' AND service_id=?", [$serviceId])) {
        throw new DomainException('Selesaikan pengajuan koreksi sebelum memasang part.');
    }

    if ($action === '') {
        $inventoryId = (int)($data['inventory_id'] ?? 0);
        $qty = filter_var($data['quantity'] ?? 1, FILTER_VALIDATE_INT);
        if (!$qty || $qty < 1) throw new DomainException('Jumlah harus berupa bilangan bulat positif.');
        $item = db_one('SELECT * FROM inventory WHERE id=? AND is_active=1', [$inventoryId]);
        if (!$item) throw new DomainException('Part tidak ditemukan.');
        $free = db_one('SELECT available FROM servisku_free_stock WHERE id=?', [$inventoryId]);
        if ($qty > $free['available']) throw new DomainException('Stok bebas tidak cukup untuk reservasi ini.');
        $unit = StockUnits::line($item, $qty, $data['used_sn'] ?? null);
        $price = (float)($data['sell_price'] ?? $item['sell_price']);
        $cost = (float)($item['buy_price'] ?: $item['cost_price']);
        $detailId = db_insert('service_details', [
            'service_id'=>$serviceId, 'inventory_id'=>$inventoryId, 'quantity'=>$qty,
            'cost_price'=>$cost, 'buy_price'=>$cost, 'sell_price'=>$price < 0 ? $item['sell_price'] : $price,
            'used_sn'=>$unit['serial_number'] ?? null, 'notes'=>trim($data['notes'] ?? '') ?: null,
            'stock_state'=>'dipesan', 'installed_by'=>null, 'installed_at'=>null,
        ]);
        StockUnits::reservePart($item, $unit, $qty, $serviceId, $detailId);
        $type = 'part_added';
        $message = "Part dipesan: {$item['name']} ×{$qty}";
        $result = ['detail_id'=>$detailId, 'new_stock'=>(int)$item['stock'], 'stock_updated'=>false];
    } else {
        $detailId = (int)($_GET['detail_id'] ?? 0);
        $part = db_one('SELECT d.*, i.name FROM service_details d JOIN inventory i ON i.id=d.inventory_id
            WHERE d.id=? AND d.service_id=?', [$detailId, $serviceId]);
        if (!$part) throw new DomainException('Part tidak ditemukan pada servis ini.');
        if ($part['is_promo_item']) throw new DomainException('Bonus mengikuti aturan promo pada nota.');
        StockUnits::service($serviceId, $action, $detailId);
        if ($action === 'install') {
            db_update('service_details', ['stock_state'=>'terpasang','installed_by'=>$user['id'],
                'installed_at'=>date('Y-m-d H:i:s')], 'id=? AND service_id=?', [$detailId, $serviceId]);
            $type = 'part_installed';
            $message = 'Part dipasang: ' . $part['name'];
        } else {
            db_delete('service_details', 'id=? AND service_id=?', [$detailId, $serviceId]);
            $type = 'part_removed';
            $message = ($part['stock_state'] === 'terpasang' ? 'Part masuk karantina: ' : 'Reservasi dilepas: ') . $part['name'];
        }
        $result = null;
    }
    if ($action!=='release') ServiceWorkflow::verify($serviceId,(int)$current['service_fee']);
    if ($action !== 'install') recalcServiceBill($serviceId);
    db_insert('service_logs', ['service_id'=>$serviceId, 'type'=>$type, 'message'=>$message, 'user_id'=>$user['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonError($e instanceof DomainException || APP_DEBUG ? $e->getMessage() : 'Gagal menyimpan rincian part.');
}
logAudit($type, 'service_details', $detailId, null, ['service_id'=>$serviceId]);
jsonSuccess($result, $message);

// ── Helpers ───────────────────────────────────────────────────────────────────
function recalcServiceBill(int $serviceId): void {
    $partTotal = (float) db_one(
        "SELECT COALESCE(SUM(sell_price * quantity), 0) AS total FROM service_details WHERE service_id = ?",
        [$serviceId]
    )['total'];

    $partModal = (float) db_one(
        "SELECT COALESCE(SUM(buy_price * quantity), 0) AS total FROM service_details WHERE service_id = ?",
        [$serviceId]
    )['total'];

    $svc = db_one("SELECT service_fee, discount FROM services WHERE id = ?", [$serviceId]);
    $total = $partTotal + (float)($svc['service_fee'] ?? 0) - (float)($svc['discount'] ?? 0);

    db_update('services', [
        'total_parts_cost'  => $partTotal,
        'total_parts_modal' => $partModal,
        'total_bill'        => max(0, $total),
    ], 'id = ?', [$serviceId]);
}
