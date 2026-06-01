<?php
// =============================================================================
// ServisKu - API: WhatsApp Manual Send (Kirim Pesan Manual via WA Gateway)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

// ── Hanya terima POST ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed']);
    exit;
}

// ── Autentikasi: user harus login ─────────────────────────────────────────────
if (!isLoggedIn()) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'unauthorized']);
    exit;
}

// ── Otorisasi: hanya admin, owner, atau kasir ─────────────────────────────────
$user = currentUser();
$allowedRoles = ['admin', 'owner', 'kasir'];
if (!$user || !in_array($user['role'], $allowedRoles)) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'forbidden']);
    exit;
}

// ── Parse input ───────────────────────────────────────────────────────────────
$data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

$phone      = trim($data['phone'] ?? '');
$message    = trim($data['message'] ?? '');
$mediaPath  = trim($data['media_path'] ?? '');
$serviceId  = !empty($data['service_id']) ? (int)$data['service_id'] : null;
$customerId = !empty($data['customer_id']) ? (int)$data['customer_id'] : null;

// ── Validasi phone ────────────────────────────────────────────────────────────
if (empty($phone)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'phone_required']);
    exit;
}

// Normalisasi nomor telepon
$normalizedPhone = formatPhoneWA($phone);

// Validasi: setelah normalisasi harus berisi angka valid (minimal kode negara + beberapa digit)
if (empty($normalizedPhone) || strlen($normalizedPhone) < 10) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'invalid_phone_format', 'phone' => $phone]);
    exit;
}

// ── Validasi message (wajib jika tidak ada media) ─────────────────────────────
if (empty($message) && empty($mediaPath)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'message_or_media_required']);
    exit;
}

// ── Validasi media file jika media_path diberikan ─────────────────────────────
$fullMediaPath = '';
if (!empty($mediaPath)) {
    // Resolve path relatif terhadap BASE_PATH
    $fullMediaPath = BASE_PATH . '/' . ltrim($mediaPath, '/');
    if (!file_exists($fullMediaPath)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'media_file_not_found', 'media_path' => $mediaPath]);
        exit;
    }
}

// ── Kirim pesan via WA Gateway ────────────────────────────────────────────────
$clientMessageId = generate_uuid();
$result = null;

if (!empty($mediaPath) && !empty($fullMediaPath)) {
    // Kirim media
    $mimeType = mime_content_type($fullMediaPath) ?: 'application/octet-stream';
    $caption  = !empty($message) ? $message : null;
    $result   = wa_gateway_send_media($normalizedPhone, $fullMediaPath, $mimeType, $caption);
} else {
    // Kirim teks
    $result = wa_gateway_send_text($normalizedPhone, $message, $clientMessageId);
}

// ── Handle gateway unreachable ────────────────────────────────────────────────
if ($result === null) {
    // Log komunikasi gagal
    db_insert('communication_logs', [
        'customer_id' => $customerId ?: 0,
        'service_id'  => $serviceId,
        'channel'     => 'whatsapp',
        'direction'   => 'outgoing',
        'type'        => 'manual_send',
        'message'     => $message ?: null,
        'status'      => 'failed',
        'failure_reason' => 'gateway_unreachable',
        'user_id'     => $user['id'],
    ]);

    http_response_code(502);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'gateway_unreachable']);
    exit;
}

// ── Log ke communication_logs ─────────────────────────────────────────────────
$logClientMessageId = $result['clientMessageId'] ?? $clientMessageId;

db_insert('communication_logs', [
    'customer_id'   => $customerId ?: 0,
    'service_id'    => $serviceId,
    'channel'       => 'whatsapp',
    'direction'     => 'outgoing',
    'type'          => 'manual_send',
    'message'       => $message ?: null,
    'status'        => 'queued',
    'wa_message_id' => $result['waMessageId'] ?? null,
    'media_path'    => !empty($mediaPath) ? $mediaPath : null,
    'user_id'       => $user['id'],
]);

// ── Log ke audit_logs ─────────────────────────────────────────────────────────
logAudit('wa_send_manual', 'communication_logs', 0, null, [
    'phone'   => $normalizedPhone,
    'message' => $message ? mb_substr($message, 0, 100) : null,
    'media'   => !empty($mediaPath) ? $mediaPath : null,
]);

// ── Response sukses ───────────────────────────────────────────────────────────
http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => true,
    'data'    => [
        'clientMessageId' => $logClientMessageId,
        'status'          => 'queued',
    ],
]);
exit;
