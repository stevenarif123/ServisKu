<?php
// =============================================================================
// ServisKu - API: WhatsApp Communication Logs (View & Re-send)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

header('Content-Type: application/json; charset=utf-8');

// ── Autentikasi: user harus login ─────────────────────────────────────────────
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'unauthorized']);
    exit;
}

// ── Otorisasi: hanya admin, owner, atau kasir ─────────────────────────────────
$user = currentUser();
$allowedRoles = ['admin', 'owner', 'kasir'];
if (!$user || !in_array($user['role'], $allowedRoles)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'forbidden']);
    exit;
}

// ── Route berdasarkan method ──────────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    handleGetLogs();
} elseif ($method === 'POST') {
    handlePostAction();
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'method_not_allowed']);
    exit;
}

// =============================================================================
// GET: Ambil communication_logs dengan filter
// Query params: ?status=failed&date_from=2025-01-01&date_to=2025-01-31&customer_id=5&limit=50&offset=0
// =============================================================================
function handleGetLogs(): void {
    $status     = trim($_GET['status'] ?? '');
    $dateFrom   = trim($_GET['date_from'] ?? '');
    $dateTo     = trim($_GET['date_to'] ?? '');
    $customerId = !empty($_GET['customer_id']) ? (int)$_GET['customer_id'] : null;
    $limit      = max(1, min(200, (int)($_GET['limit'] ?? 50)));
    $offset     = max(0, (int)($_GET['offset'] ?? 0));

    // Build WHERE conditions
    $conditions = ["cl.channel = 'whatsapp'"];
    $params = [];

    if (!empty($status)) {
        $conditions[] = "cl.status = ?";
        $params[] = $status;
    }

    if (!empty($dateFrom)) {
        $conditions[] = "date(cl.created_at) >= ?";
        $params[] = $dateFrom;
    }

    if (!empty($dateTo)) {
        $conditions[] = "date(cl.created_at) <= ?";
        $params[] = $dateTo;
    }

    if ($customerId !== null) {
        $conditions[] = "cl.customer_id = ?";
        $params[] = $customerId;
    }

    $whereClause = implode(' AND ', $conditions);

    // Count total
    $countSql = "SELECT COUNT(*) as total FROM communication_logs cl WHERE {$whereClause}";
    $countRow = db_one($countSql, $params);
    $total = $countRow ? (int)$countRow['total'] : 0;

    // Fetch logs with customer name join
    $sql = "SELECT cl.*, c.name AS customer_name, c.phone AS customer_phone
            FROM communication_logs cl
            LEFT JOIN customers c ON c.id = cl.customer_id
            WHERE {$whereClause}
            ORDER BY cl.created_at DESC
            LIMIT ? OFFSET ?";

    $queryParams = array_merge($params, [$limit, $offset]);
    $logs = db_query($sql, $queryParams);

    echo json_encode([
        'success' => true,
        'data'    => [
            'logs'   => $logs,
            'total'  => $total,
            'limit'  => $limit,
            'offset' => $offset,
        ],
    ]);
    exit;
}

// =============================================================================
// POST: Handle actions (resend)
// Body: { "action": "resend", "log_id": 123 }
// =============================================================================
function handlePostAction(): void {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    $action = trim($data['action'] ?? '');

    if ($action === 'resend') {
        handleResend($data);
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Supported actions: resend']);
        exit;
    }
}

// =============================================================================
// Resend: Kirim ulang pesan yang gagal
// =============================================================================
function handleResend(array $data): void {
    $logId = !empty($data['log_id']) ? (int)$data['log_id'] : 0;

    if ($logId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'log_id_required']);
        exit;
    }

    // Ambil record asli
    $original = db_one(
        "SELECT cl.*, c.phone AS customer_phone
         FROM communication_logs cl
         LEFT JOIN customers c ON c.id = cl.customer_id
         WHERE cl.id = ?",
        [$logId]
    );

    if (!$original) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'log_not_found']);
        exit;
    }

    // Hanya bisa re-send pesan yang gagal
    if ($original['status'] !== 'failed') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'only_failed_can_resend', 'current_status' => $original['status']]);
        exit;
    }

    // Ambil nomor telepon dari customer
    $phone = $original['customer_phone'] ?? '';
    if (empty($phone)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'customer_phone_not_found']);
        exit;
    }

    // Normalisasi nomor telepon
    $normalizedPhone = formatPhoneWA($phone);
    if (empty($normalizedPhone) || strlen($normalizedPhone) < 10) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_phone_format', 'phone' => $phone]);
        exit;
    }

    // Ambil pesan asli
    $message = $original['message'] ?? '';
    if (empty($message)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'original_message_empty']);
        exit;
    }

    // Generate client_message_id baru
    $clientMessageId = generate_uuid();

    // Kirim via WA Gateway
    $result = wa_gateway_send_text($normalizedPhone, $message, $clientMessageId);

    $user = currentUser();

    if ($result === null) {
        // Gateway unreachable - buat record baru dengan status failed
        $newLogId = db_insert('communication_logs', [
            'customer_id'    => $original['customer_id'],
            'service_id'     => $original['service_id'],
            'channel'        => 'whatsapp',
            'direction'      => 'outgoing',
            'type'           => $original['type'] ?? 'resend',
            'message'        => $message,
            'status'         => 'failed',
            'failure_reason' => 'gateway_unreachable',
            'user_id'        => $user['id'],
        ]);

        http_response_code(502);
        echo json_encode([
            'success' => false,
            'error'   => 'gateway_unreachable',
            'data'    => ['new_log_id' => $newLogId],
        ]);
        exit;
    }

    // Sukses - buat record baru dengan status queued
    $newLogId = db_insert('communication_logs', [
        'customer_id'    => $original['customer_id'],
        'service_id'     => $original['service_id'],
        'channel'        => 'whatsapp',
        'direction'      => 'outgoing',
        'type'           => $original['type'] ?? 'resend',
        'message'        => $message,
        'status'         => 'queued',
        'wa_message_id'  => $result['waMessageId'] ?? null,
        'user_id'        => $user['id'],
    ]);

    // Log ke audit
    logAudit('wa_resend', 'communication_logs', $newLogId, null, [
        'original_log_id' => $logId,
        'phone'           => $normalizedPhone,
        'message'         => mb_substr($message, 0, 100),
    ]);

    echo json_encode([
        'success' => true,
        'data'    => [
            'new_log_id'      => $newLogId,
            'clientMessageId' => $clientMessageId,
            'status'          => 'queued',
        ],
    ]);
    exit;
}
