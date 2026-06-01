<?php
// =============================================================================
// ServisKu - API: Kirim Notifikasi WA Status Servis via Gateway
// POST: { service_id, status }
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-helper.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method tidak diizinkan', 405);
}

$data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$serviceId = (int)($data['service_id'] ?? 0);
$status = trim($data['status'] ?? '');

if (!$serviceId) jsonError('service_id wajib diisi', 400);
if (empty($status)) jsonError('status wajib diisi', 400);

// Ambil data servis + customer
$service = db_one(
    "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone
     FROM services s JOIN customers c ON c.id = s.customer_id
     WHERE s.id = ?", [$serviceId]
);
if (!$service) jsonError('Servis tidak ditemukan', 404);

$phone = $service['customer_phone'] ?? '';
if (empty($phone)) jsonError('Nomor pelanggan kosong', 400);

// Generate pesan dari template
$event = 'status_' . $status;
$message = generateWAMessage($service, $event);
if (!$message) jsonError('Template WA tidak aktif untuk status ini', 404);

// Kirim via gateway
if (!wa_gateway_enabled()) {
    jsonError('WA Gateway tidak aktif', 503);
}

$result = wa_gateway_send_text($phone, $message);

if ($result === null) {
    jsonError('Gateway tidak dapat dihubungi', 502);
}

// Log ke communication_logs
$user = currentUser();
db_insert('communication_logs', [
    'customer_id' => (int)($service['customer_id'] ?? 0),
    'service_id'  => $serviceId,
    'channel'     => 'whatsapp',
    'direction'   => 'outgoing',
    'type'        => $event,
    'message'     => $message,
    'status'      => 'queued',
    'user_id'     => $user['id'] ?? 0,
]);

jsonSuccess([
    'status' => 'queued',
    'phone'  => formatPhoneWA($phone),
]);
exit;
