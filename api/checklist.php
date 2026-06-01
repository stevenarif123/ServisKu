<?php
// =============================================================================
// ServisKu - API: Checklist Templates
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $type  = trim($_GET['type'] ?? '');
    $where = $type ? "WHERE device_type = ? AND is_active = 1" : "WHERE is_active = 1";
    $params = $type ? [$type] : [];
    $items = db_query("SELECT * FROM checklist_templates {$where} ORDER BY device_type, sort_order", $params);
    jsonSuccess($items);
}

if ($method === 'POST') {
    requireRole(['admin']);
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $type = trim($data['device_type'] ?? '');
    $name = trim($data['item_name'] ?? '');
    if (empty($type) || empty($name)) jsonError('device_type dan item_name wajib diisi');
    $maxOrder = db_one("SELECT MAX(sort_order) as m FROM checklist_templates WHERE device_type = ?", [$type])['m'] ?? 0;
    $id = db_insert('checklist_templates', ['device_type' => $type, 'item_name' => $name, 'sort_order' => $maxOrder + 1]);
    jsonSuccess(['id' => $id], 'Item checklist berhasil ditambahkan');
}

if ($method === 'DELETE') {
    requireRole(['admin']);
    $id = (int) ($_GET['id'] ?? 0);
    db_exec("UPDATE checklist_templates SET is_active = 0 WHERE id = ?", [$id]);
    jsonSuccess(null, 'Item checklist dihapus');
}

jsonError('Method tidak diizinkan', 405);
