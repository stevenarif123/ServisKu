<?php
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/promo-pricing.php';

$action = (string)($_GET['action'] ?? '');
requireRole($action === 'evaluate' ? ['admin', 'kasir'] : ['admin']);
$method = $_SERVER['REQUEST_METHOD'];
header('Content-Type: application/json; charset=utf-8');

function promotionDate(mixed $value): ?string {
    $s = trim((string)$value);
    if ($s === '') return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $s);
    if (!$date || $date->format('Y-m-d') !== $s) jsonError('Tanggal promo tidak valid.');
    return $s;
}

function promotionNumber(mixed $value): float {
    if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0) {
        jsonError('Gunakan nilai angka yang tidak negatif.');
    }
    return (float)$value;
}

try {
    if ($action === 'list' && $method === 'GET') {
        $sql = 'SELECT p.*, i.name AS reward_item_name FROM promotions p
                LEFT JOIN inventory i ON p.reward_item_id = i.id';
        if (!empty($_GET['active_only'])) $sql .= ' WHERE p.is_active = 1';
        jsonSuccess(db_query($sql . ' ORDER BY p.is_active DESC, p.min_spend DESC, p.id ASC'));
    }

    if ($method !== 'POST') jsonError('Gunakan POST untuk tindakan ini.', 405);
    $input = $_POST ?: (json_decode(file_get_contents('php://input'), true) ?: []);
    if (!is_array($input)) jsonError('Data promo tidak valid.');

    if ($action === 'evaluate') {
        $net = promotionNumber($input['total'] ?? 0);
        $manual = promotionNumber($input['discount'] ?? 0);
        $serviceId = (int)($input['service_id'] ?? 0);
        $quote = $serviceId > 0 && isset($input['service_fee'])
            ? PromoPricing::service(db(), $serviceId, promotionNumber($input['service_fee']), $manual)
            : PromoPricing::quote(db(), $net, $manual);
        if (!empty($quote['locked'])) $quote['promo'] = null;
        // Pertahankan res.promo untuk kasir lama. HPP hadiah tidak dikirim ke browser.
        echo json_encode([
            'success' => true, 'promo' => $quote['promo'],
            'data' => ['discount' => $quote['discount'], 'total' => $quote['total']],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!in_array($action, ['create', 'update', 'delete', 'toggle'], true)) jsonError('Tindakan promo tidak dikenal.');
    $id = (int)($input['id'] ?? $_GET['id'] ?? 0);
    if ($action !== 'create') {
        $old = db_one('SELECT * FROM promotions WHERE id = ?', [$id]);
        if (!$old) jsonError('Promo tidak ditemukan.', 404);
        if ($action === 'delete' || $action === 'toggle') {
            // Jangan memutus referensi transaksi yang sudah mempunyai promo_id.
            $active = $action === 'delete' ? 0 : (int)!(int)$old['is_active'];
            db_update('promotions', ['is_active' => $active], 'id = ?', [$id]);
            logAudit('update', 'promotions', $id, $old, ['is_active' => $active]);
            jsonSuccess(['id' => $id], $active ? 'Promo diaktifkan.' : 'Promo dinonaktifkan.');
        }
    }

    $name = trim((string)($input['name'] ?? ''));
    $type = (string)($input['type'] ?? '');
    $length = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
    if ($name === '' || $length > 120) jsonError('Isi nama promo, maksimal 120 karakter.');
    if (!in_array($type, ['free_item', 'discount_nominal', 'discount_percent'], true)) jsonError('Pilih jenis promo yang tersedia.');
    $start = promotionDate($input['start_date'] ?? '');
    $end = promotionDate($input['end_date'] ?? '');
    if ($start && $end && $end < $start) jsonError('Tanggal akhir harus sama atau setelah tanggal mulai.');
    $itemId = null;
    $value = null;
    if ($type === 'free_item') {
        $itemId = (int)($input['reward_item_id'] ?? 0);
        $item = db_one('SELECT id FROM inventory WHERE id = ? AND is_active = 1 AND has_serial = 0', [$itemId]);
        if (!$item) jsonError('Pilih barang aktif tanpa nomor seri untuk bonus.');
    } else {
        $value = promotionNumber($input['reward_value'] ?? 0);
        if ($type === 'discount_nominal') $value = PromoPricing::rupiah($value);
        if ($value <= 0 || ($type === 'discount_percent' && $value > 100)) {
            jsonError('Diskon harus lebih dari nol. Batas diskon persentase adalah 100%.');
        }
    }
    $row = [
        'name' => $name, 'type' => $type,
        'min_spend' => PromoPricing::rupiah(promotionNumber($input['min_spend'] ?? 0)),
        'reward_item_id' => $itemId, 'reward_value' => $value,
        'start_date' => $start, 'end_date' => $end,
        'is_active' => (int)((int)($input['is_active'] ?? 1) === 1),
    ];
    if ($action === 'create') $id = db_insert('promotions', $row);
    else db_update('promotions', $row, 'id = ?', [$id]);
    logAudit($action, 'promotions', $id, $old ?? null, $row);
    jsonSuccess(['id' => $id], 'Promo disimpan.');
} catch (DomainException | InvalidArgumentException $e) {
    jsonError($e->getMessage(), 422);
} catch (PDOException $e) {
    jsonError('Promo belum dapat diproses. Periksa versi skema dan koneksi database.', 500);
}
