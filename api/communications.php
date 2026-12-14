<?php
// =============================================================================
// ServisKu - API: Communication Logs (Riwayat Komunikasi Pelanggan)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$user   = currentUser();

// ── GET: Riwayat komunikasi ───────────────────────────────────────────────────
if ($method === 'GET') {
    // By customer
    if ($action === 'by_customer') {
        $customerId = (int)($_GET['customer_id'] ?? 0);
        if (!$customerId) jsonError('customer_id wajib diisi');

        $rows = db_query(
            "SELECT cl.*, u.full_name AS user_name, s.service_number
             FROM communication_logs cl
             JOIN users u ON u.id = cl.user_id
             LEFT JOIN services s ON s.id = cl.service_id
             WHERE cl.customer_id = ? AND s.deleted_at IS NULL
             ORDER BY cl.created_at DESC
             LIMIT 50",
            [$customerId]
        );
        jsonSuccess($rows);
    }

    // By service
    if ($action === 'by_service') {
        $serviceId = (int)($_GET['service_id'] ?? 0);
        if (!$serviceId) jsonError('service_id wajib diisi');

        $rows = db_query(
            "SELECT cl.*, u.full_name AS user_name, c.name AS customer_name
             FROM communication_logs cl
             JOIN users u ON u.id = cl.user_id
             JOIN customers c ON c.id = cl.customer_id
             JOIN services s ON s.id=cl.service_id AND s.deleted_at IS NULL
             WHERE cl.service_id = ?
             ORDER BY cl.created_at DESC
             LIMIT 30",
            [$serviceId]
        );
        jsonSuccess($rows);
    }

    // Recent communications
    $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
    $rows = db_query(
        "SELECT cl.*, u.full_name AS user_name, c.name AS customer_name, s.service_number
         FROM communication_logs cl
         JOIN users u ON u.id = cl.user_id
         JOIN customers c ON c.id = cl.customer_id
         LEFT JOIN services s ON s.id = cl.service_id
         WHERE s.deleted_at IS NULL
         ORDER BY cl.created_at DESC
         LIMIT ?",
        [$limit]
    );
    jsonSuccess($rows);
}

// ── POST: Log komunikasi baru ─────────────────────────────────────────────────
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    $customerId = (int)($data['customer_id'] ?? 0);
    $serviceId  = (int)($data['service_id'] ?? 0);
    $channel    = trim($data['channel'] ?? 'whatsapp');
    $direction  = trim($data['direction'] ?? 'outgoing');
    $type       = trim($data['type'] ?? 'status_update');
    $message    = trim($data['message'] ?? '');
    $status     = trim($data['status'] ?? 'sent');

    if (!$customerId) jsonError('customer_id wajib diisi');
    if (empty($type)) jsonError('Tipe komunikasi wajib diisi');

    $customer = db_one("SELECT id FROM customers WHERE id = ?", [$customerId]);
    if (!$customer) jsonError('Pelanggan tidak ditemukan', 404);
    if ($serviceId && !db_one('SELECT 1 FROM services WHERE id=? AND customer_id=? AND deleted_at IS NULL',[$serviceId,$customerId])) {
        jsonError('Tiket aktif pelanggan tidak ditemukan.',404);
    }

    $validChannels = ['whatsapp', 'sms', 'phone', 'email', 'in_person'];
    if (!in_array($channel, $validChannels)) $channel = 'whatsapp';

    $validDirections = ['outgoing', 'incoming'];
    if (!in_array($direction, $validDirections)) $direction = 'outgoing';

    $id = db_insert('communication_logs', [
        'customer_id' => $customerId,
        'service_id'  => $serviceId ?: null,
        'channel'     => $channel,
        'direction'   => $direction,
        'type'        => $type,
        'message'     => $message ?: null,
        'status'      => $status,
        'user_id'     => $user['id'],
    ]);

    jsonSuccess(['id' => $id], 'Komunikasi tercatat');
}

jsonError('Method tidak diizinkan', 405);
