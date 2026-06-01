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

$service = db_one("SELECT * FROM services WHERE id = ?", [$serviceId]);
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

// ── POST: tambah part ─────────────────────────────────────────────────────────
if ($method === 'POST') {
    requireRole(['admin', 'kasir', 'teknisi']);

    $data        = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $inventoryId = (int) ($data['inventory_id'] ?? 0);
    $qty         = (int) ($data['quantity'] ?? 1);
    $sellPrice   = (float) ($data['sell_price'] ?? 0);
    $usedSN      = trim($data['used_sn'] ?? '');
    $notes       = trim($data['notes'] ?? '');

    if (!$inventoryId) jsonError('Part wajib dipilih');
    if ($qty <= 0)     jsonError('Jumlah harus lebih dari 0');

    $item = db_one("SELECT * FROM inventory WHERE id = ? AND is_active = 1", [$inventoryId]);
    if (!$item) jsonError('Part tidak ditemukan');

    $isPaidService = (($service['payment_status'] ?? '') === 'lunas');

    if ($isPaidService) {
        if ((int)$item['stock'] < $qty) {
            jsonError("Stok tidak cukup. Stok tersedia: {$item['stock']} {$item['unit']}");
        }
    } else {
        // Untuk servis belum lunas: part dianggap reservasi,
        // stok fisik tidak dikurangi sekarang, tapi dibatasi agar total reservasi tidak melebihi stok.
        $reservedOther = (int)(db_one(
            "SELECT COALESCE(SUM(sd.quantity), 0) AS qty
             FROM service_details sd
             JOIN services s ON s.id = sd.service_id
             WHERE sd.inventory_id = ?
               AND sd.service_id != ?
               AND s.payment_status != 'lunas'
               AND s.status != 'batal'
               AND s.deleted_at IS NULL",
            [$inventoryId, $serviceId]
        )['qty'] ?? 0);

        $reservedThis = (int)(db_one(
            "SELECT COALESCE(SUM(quantity), 0) AS qty
             FROM service_details
             WHERE service_id = ? AND inventory_id = ?",
            [$serviceId, $inventoryId]
        )['qty'] ?? 0);

        $maxForThisService = max(0, (int)$item['stock'] - $reservedOther);
        $newReservedThis = $reservedThis + $qty;

        if ($newReservedThis > $maxForThisService) {
            $sisaAdd = max(0, $maxForThisService - $reservedThis);
            jsonError("Stok tidak cukup untuk reservasi. Maksimal tambahan saat ini: {$sisaAdd} {$item['unit']}");
        }
    }

    // Pakai sell_price dari inventory jika tidak di-override (null/tidak dikirim = pakai default)
    // sell_price = 0 diizinkan untuk part gratis/komplimen
    if ($sellPrice < 0) $sellPrice = (float) $item['sell_price'];
    if (!isset($data['sell_price']) && $sellPrice <= 0) $sellPrice = (float) $item['sell_price'];

    // Untuk kompatibilitas schema lama/baru: simpan ke cost_price & buy_price
    $buyPrice = (float)($item['buy_price'] ?? $item['cost_price'] ?? 0);

    $user = currentUser();

    $pdo = db();
    $detailId = 0;
    try {
        $pdo->beginTransaction();

        // Untuk servis yang sudah lunas, stok langsung dikurangi saat part ditambahkan.
        if ($isPaidService) {
            db_update('inventory', ['stock' => $item['stock'] - $qty], 'id = ?', [$inventoryId]);

            db_insert('stock_transactions', [
                'inventory_id'   => $inventoryId,
                'type'           => 'keluar',
                'quantity'       => $qty,
                'stock_before'   => $item['stock'],
                'stock_after'    => $item['stock'] - $qty,
                'reference_type' => 'service',
                'reference_id'   => $serviceId,
                'unit_price'     => $sellPrice,
                'notes'          => "Dipakai di servis #{$service['service_number']}",
                'user_id'        => $user['id'],
            ]);
        }

        // Handle serial number
        if ($item['has_serial']) {
            if ($usedSN === '') {
                throw new RuntimeException('Serial Number wajib diisi untuk item berserial.');
            }

            $snUpdated = db_update(
                'serial_numbers',
                ['status' => 'terjual', 'sold_service_id' => $serviceId, 'sold_at' => date('Y-m-d H:i:s')],
                'inventory_id = ? AND serial_number = ? AND status = ?',
                [$inventoryId, $usedSN, 'tersedia']
            );

            if ($snUpdated <= 0) {
                throw new RuntimeException('Serial Number tidak tersedia / sudah terpakai.');
            }
        }

        // Insert service_detail
        $detailId = db_insert('service_details', [
            'service_id'   => $serviceId,
            'inventory_id' => $inventoryId,
            'quantity'     => $qty,
            'cost_price'   => $buyPrice,
            'buy_price'    => $buyPrice,
            'sell_price'   => $sellPrice,
            'used_sn'      => $usedSN ?: null,
            'notes'        => $notes ?: null,
            'installed_by' => $user['id'],
        ]);

        // Recalculate total tagihan servis
        recalcServiceBill($serviceId);

        // Log servis
        db_insert('service_logs', [
            'service_id' => $serviceId,
            'type'       => 'part_added',
            'message'    => "Part ditambahkan: {$item['name']} x{$qty}",
            'user_id'    => $user['id'],
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonError(APP_DEBUG ? ('Gagal menambahkan part: ' . $e->getMessage()) : 'Gagal menambahkan part');
    }

    logAudit('add_part', 'service_details', $detailId, null, [
        'service_id' => $serviceId, 'part' => $item['name'], 'qty' => $qty
    ]);

    $newStock = $isPaidService ? ((int)$item['stock'] - $qty) : (int)$item['stock'];
    jsonSuccess([
        'detail_id' => $detailId,
        'new_stock' => $newStock,
        'stock_updated' => $isPaidService,
    ], "{$item['name']} berhasil ditambahkan ke servis");
}

// ── DELETE: hapus part dari servis ───────────────────────────────────────────
if ($method === 'DELETE') {
    requireRole(['admin', 'kasir', 'teknisi']);

    $detailId = (int) ($_GET['detail_id'] ?? 0);
    if (!$detailId) jsonError('detail_id wajib diisi');

    $detail = db_one("SELECT sd.*, i.name AS part_name FROM service_details sd JOIN inventory i ON i.id = sd.inventory_id WHERE sd.id = ? AND sd.service_id = ?", [$detailId, $serviceId]);
    if (!$detail) jsonError('Part tidak ditemukan di servis ini', 404);

    $user = currentUser();
    $pdo = db();
    $isPaidService = (($service['payment_status'] ?? '') === 'lunas');
    try {
        $pdo->beginTransaction();

        // Kembalikan stok hanya jika servis sudah lunas (stok memang sudah pernah dipotong).
        if ($isPaidService) {
            db_exec("UPDATE inventory SET stock = stock + ? WHERE id = ?", [$detail['quantity'], $detail['inventory_id']]);

            $currentStock = db_one("SELECT stock FROM inventory WHERE id = ?", [$detail['inventory_id']])['stock'];
            db_insert('stock_transactions', [
                'inventory_id'   => $detail['inventory_id'],
                'type'           => 'retur',
                'quantity'       => $detail['quantity'],
                'stock_before'   => $currentStock - $detail['quantity'],
                'stock_after'    => $currentStock,
                'reference_type' => 'service',
                'reference_id'   => $serviceId,
                'notes'          => "Retur dari servis #{$service['service_number']}",
                'user_id'        => $user['id'],
            ]);
        }

        // Kembalikan status SN jika ada
        if ($detail['used_sn']) {
            db_exec("UPDATE serial_numbers SET status='tersedia', sold_service_id=NULL, sold_at=NULL WHERE inventory_id=? AND serial_number=?",
                [$detail['inventory_id'], $detail['used_sn']]);
        }

        db_delete('service_details', 'id = ?', [$detailId]);

        // Recalculate total
        recalcServiceBill($serviceId);

        db_insert('service_logs', [
            'service_id' => $serviceId,
            'type'       => 'part_removed',
            'message'    => "Part dihapus: {$detail['part_name']} x{$detail['quantity']}",
            'user_id'    => $user['id'],
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonError(APP_DEBUG ? ('Gagal menghapus part: ' . $e->getMessage()) : 'Gagal menghapus part');
    }

    jsonSuccess(null, "{$detail['part_name']} berhasil dihapus dari servis");
}

jsonError('Method tidak diizinkan', 405);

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
