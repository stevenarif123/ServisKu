<?php
// =============================================================================
// ServisKu - API: WhatsApp Chats (from communication_logs + gateway)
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

$limit  = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 50;
$offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Get chats from communication_logs grouped by customer/phone
$where = "cl.channel = 'whatsapp'";
$params = [];

if (!empty($search)) {
    $where .= " AND (c.name LIKE ? OR c.phone LIKE ? OR cl.from_phone LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Get unique conversations with last message
$sql = "SELECT 
    COALESCE(c.id, 0) as customer_id,
    COALESCE(c.name, cl.from_phone, 'Unknown') as name,
    COALESCE(c.phone, cl.from_phone, '') as phone,
    cl.message as lastMessage,
    cl.created_at as lastMessageAt,
    cl.direction,
    (SELECT COUNT(*) FROM communication_logs cl2 
     WHERE cl2.channel = 'whatsapp' 
     AND cl2.direction = 'incoming'
     AND cl2.status = 'received'
     AND COALESCE(cl2.customer_id, 0) = COALESCE(cl.customer_id, 0)
     AND cl2.created_at > COALESCE((SELECT MAX(cl3.created_at) FROM communication_logs cl3 
         WHERE cl3.channel = 'whatsapp' AND cl3.direction = 'outgoing' 
         AND COALESCE(cl3.customer_id, 0) = COALESCE(cl.customer_id, 0)), '1970-01-01')
    ) as unreadCount
FROM communication_logs cl
LEFT JOIN customers c ON c.id = cl.customer_id
WHERE {$where}
AND cl.id = (
    SELECT MAX(cl4.id) FROM communication_logs cl4 
    WHERE cl4.channel = 'whatsapp'
    AND COALESCE(cl4.customer_id, 0) = COALESCE(cl.customer_id, 0)
)
ORDER BY cl.created_at DESC
LIMIT ? OFFSET ?";

$queryParams = array_merge($params, [$limit, $offset]);
$chats = db_query($sql, $queryParams);

// Format response
$formattedChats = [];
foreach ($chats as $chat) {
    $phone = $chat['phone'] ?: '';
    $formattedChats[] = [
        'chatId'        => $phone ? formatPhoneWA($phone) . '@s.whatsapp.net' : 'unknown',
        'name'          => $chat['name'],
        'phone'         => $phone,
        'isGroup'       => false,
        'lastMessage'   => mb_substr($chat['lastMessage'] ?? '', 0, 100),
        'lastMessageAt' => $chat['lastMessageAt'],
        'unreadCount'   => (int)($chat['unreadCount'] ?? 0),
    ];
}

// Count total
$countSql = "SELECT COUNT(DISTINCT COALESCE(cl.customer_id, cl.from_phone)) as total 
             FROM communication_logs cl 
             LEFT JOIN customers c ON c.id = cl.customer_id 
             WHERE cl.channel = 'whatsapp'" . (!empty($search) ? " AND (c.name LIKE ? OR c.phone LIKE ? OR cl.from_phone LIKE ?)" : "");
$countParams = !empty($search) ? ["%{$search}%", "%{$search}%", "%{$search}%"] : [];
$countRow = db_one($countSql, $countParams);
$total = $countRow ? (int)$countRow['total'] : 0;

jsonSuccess(['chats' => $formattedChats, 'total' => $total]);
exit;
