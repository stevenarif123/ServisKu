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

require_once BASE_PATH.'/includes/messaging.php';
jsonSuccess(['chats'=>Messaging::chats($search,$limit,$offset)]);
