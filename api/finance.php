<?php
// =============================================================================
// ServisKu - API: Finance Logs (Pengeluaran manual)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $period = $_GET['period'] ?? date('Y-m');
    $type   = $_GET['type']   ?? '';
    $where  = ["strftime('%Y-%m', fl.created_at) = ?"];
    $params = [$period];
    if ($type) { $where[] = "fl.type = ?"; $params[] = $type; }
    $rows = db_query(
        "SELECT fl.*, u.full_name AS user_name FROM finance_logs fl
         JOIN users u ON u.id = fl.user_id
         WHERE " . implode(' AND ', $where) . " ORDER BY fl.created_at DESC",
        $params
    );
    jsonSuccess($rows);
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $type = trim($data['type'] ?? 'pengeluaran');
    $desc = trim($data['description'] ?? '');
    $amt  = (float)($data['amount'] ?? 0);
    if (empty($desc)) jsonError('Keterangan wajib diisi');
    if ($amt <= 0)    jsonError('Jumlah harus lebih dari 0');
    $user = currentUser();
    $id   = db_insert('finance_logs', [
        'type'        => $type,
        'description' => $desc,
        'amount'      => $amt,
        'period'      => date('Y-m'),
        'user_id'     => $user['id'],
    ]);
    logAudit('create', 'finance_logs', $id, null, ['type' => $type, 'amount' => $amt]);
    jsonSuccess(['id' => $id], 'Catatan berhasil disimpan');
}

if ($method === 'DELETE') {
    requireRole(['admin']);
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) jsonError('ID wajib diisi');
    $existing = db_one("SELECT id FROM finance_logs WHERE id = ?", [$id]);
    if (!$existing) jsonError('Catatan tidak ditemukan', 404);
    db_delete('finance_logs', 'id = ?', [$id]);
    logAudit('delete', 'finance_logs', $id, $existing, null);
    jsonSuccess(null, 'Catatan dihapus');
}

jsonError('Method tidak diizinkan', 405);
