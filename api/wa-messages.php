<?php
// =============================================================================
// ServisKu - API: WhatsApp Messages (from communication_logs)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

requireAuth();
if (!hasRole(['admin', 'kasir'])) {
    jsonError('Akses ditolak', 403);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonError('Method tidak diizinkan', 405);
}

$chatId = isset($_GET['chatId']) ? trim($_GET['chatId']) : '';
$phone  = isset($_GET['phone']) ? trim($_GET['phone']) : '';
$customerId = isset($_GET['customer_id']) ? (int)$_GET['customer_id'] : 0;
$limit  = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 50;

// Determine how to find messages - by chatId (phone@s.whatsapp.net), phone, or customer_id
$where = "cl.channel = 'whatsapp'";
$params = [];

if (!empty($chatId)) {
    // Extract phone from chatId (remove @s.whatsapp.net or @c.us)
    $extractedPhone = preg_replace('/@(s\.whatsapp\.net|c\.us)$/', '', $chatId);
    $where .= " AND (cl.from_phone = ? OR cl.from_phone = ? OR c.phone LIKE ? OR cl.chat_id = ?)";
    $params[] = $extractedPhone;
    $params[] = '0' . substr($extractedPhone, 2); // format 08xxx
    $params[] = '%' . substr($extractedPhone, -8) . '%'; // last 8 digits
    $params[] = $chatId;
} elseif (!empty($phone)) {
    $normalized = formatPhoneWA($phone);
    $where .= " AND (cl.from_phone = ? OR c.phone LIKE ?)";
    $params[] = $normalized;
    $params[] = '%' . substr($normalized, -8) . '%';
} elseif ($customerId > 0) {
    $where .= " AND cl.customer_id = ?";
    $params[] = $customerId;
} else {
    jsonError('Parameter chatId, phone, atau customer_id wajib diisi', 400);
}

$sql = "SELECT cl.id, cl.wa_message_id, cl.direction, cl.message, cl.media_path,
               cl.status, cl.created_at, cl.from_phone,
               CASE WHEN cl.direction = 'outgoing' THEN 1 ELSE 0 END as fromMe
        FROM communication_logs cl
        LEFT JOIN customers c ON c.id = cl.customer_id
        WHERE {$where}
        ORDER BY cl.created_at ASC
        LIMIT ?";

$queryParams = array_merge($params, [$limit]);
$rows = db_query($sql, $queryParams);

$messages = [];
foreach ($rows as $row) {
    $messages[] = [
        'id'        => $row['wa_message_id'] ?? ('local_' . $row['id']),
        'from'      => $row['from_phone'] ?? '',
        'body'      => $row['message'] ?? '',
        'type'      => $row['media_path'] ? 'media' : 'chat',
        'timestamp' => strtotime($row['created_at']),
        'fromMe'    => (bool)$row['fromMe'],
        'hasMedia'  => !empty($row['media_path']),
        'ack'       => $row['status'] === 'read' ? 3 : ($row['status'] === 'delivered' ? 2 : ($row['status'] === 'sent' ? 1 : 0)),
    ];
}

jsonSuccess(['messages' => $messages]);
exit;
