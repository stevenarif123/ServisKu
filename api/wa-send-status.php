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
if (!isKasir()) jsonError('Kirim melalui admin atau kasir.',403);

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
     WHERE s.id = ? AND s.deleted_at IS NULL", [$serviceId]
);
if (!$service) jsonError('Servis tidak ditemukan', 404);

$phone = $service['customer_phone'] ?? '';
if (empty($phone)) jsonError('Nomor pelanggan kosong', 400);

// Generate pesan dari template
$event = 'status_' . $status;
$message = generateWAMessage($service, $event);
if (!$message) jsonError('Template WA tidak aktif untuk status ini', 404);

require_once BASE_PATH.'/includes/messaging.php';
if ($status!==$service['status']) jsonError('Status telah berubah.',409);
$key='service-'.$serviceId.'-v'.$service['version'].'-'.$status;
Messaging::submit($key,customerPhone($phone),$message,$event,$serviceId);
