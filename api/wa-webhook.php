<?php
// =============================================================================
// ServisKu - API: WhatsApp Webhook (Incoming Messages from WA_Gateway)
// =============================================================================
// Endpoint ini menerima POST dari WA_Gateway saat ada pesan masuk.
// Tidak menggunakan session auth, melainkan Bearer token validation.
// =============================================================================

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/helpers.php';

// ── Hanya terima POST ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// ── Validasi Authorization Bearer token ───────────────────────────────────────
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

// Apache kadang tidak meneruskan Authorization header, coba dari getallheaders()
if (empty($authHeader) && function_exists('getallheaders')) {
    $headers = getallheaders();
    $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
}

$token = '';
if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches)) {
    $token = trim($matches[1]);
}

$expectedToken = get_setting('wa_gateway_token', '');

if (empty($token) || empty($expectedToken) || !hash_equals($expectedToken, $token)) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// ── Parse JSON body ───────────────────────────────────────────────────────────
$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody, true);

if (!$payload || !is_array($payload)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Invalid JSON body']);
    exit;
}

// ── Ekstrak field dari payload ─────────────────────────────────────────────────
$messageId  = $payload['id'] ?? '';
$from       = $payload['from'] ?? '';
$chatId     = $payload['chatId'] ?? '';
$body       = $payload['body'] ?? '';
$type       = $payload['type'] ?? 'chat';
$timestamp  = $payload['timestamp'] ?? null;
$fromMe     = $payload['fromMe'] ?? false;
$hasMedia   = $payload['hasMedia'] ?? false;
$mediaData  = $payload['mediaData'] ?? null;
$contact    = $payload['contact'] ?? null;

// ── Normalisasi nomor telepon ─────────────────────────────────────────────────
// Strip @c.us atau @s.whatsapp.net suffix dari field 'from'
$phoneRaw = preg_replace('/@(c\.us|s\.whatsapp\.net)$/', '', $from);
$normalizedPhone = formatPhoneWA($phoneRaw);

// ── Match ke customer_id ──────────────────────────────────────────────────────
$customerId = 0;

// Cari customer berdasarkan nomor telepon yang sudah dinormalisasi
// Coba beberapa variasi format nomor
$customer = db_one(
    "SELECT id FROM customers WHERE REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '+', '') = ?
     OR REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '+', '') = ?",
    [$normalizedPhone, $phoneRaw]
);

if (!$customer) {
    // Coba format dengan awalan 0 (misal: 081234567890)
    $phoneWithZero = '0' . substr($normalizedPhone, strlen(WA_COUNTRY_CODE));
    $customer = db_one(
        "SELECT id FROM customers WHERE REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '+', '') = ?",
        [$phoneWithZero]
    );
}

if ($customer) {
    $customerId = (int) $customer['id'];
}

// ── Handle media: simpan base64 ke file jika ada ──────────────────────────────
$mediaPath = null;

if ($hasMedia && $mediaData && is_array($mediaData)) {
    $mediaBase64 = $mediaData['data'] ?? '';
    $mimetype    = $mediaData['mimetype'] ?? 'application/octet-stream';

    if (!empty($mediaBase64)) {
        // Tentukan ekstensi file berdasarkan mimetype
        $extMap = [
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
            'image/gif'       => 'gif',
            'audio/ogg'       => 'ogg',
            'audio/mpeg'      => 'mp3',
            'video/mp4'       => 'mp4',
            'application/pdf' => 'pdf',
        ];
        $ext = $extMap[$mimetype] ?? 'bin';

        // Buat direktori wa-media jika belum ada
        $mediaDir = UPLOAD_PATH . '/wa-media';
        if (!is_dir($mediaDir)) {
            mkdir($mediaDir, 0755, true);
        }

        // Generate nama file unik
        $filename = 'wa_' . date('Ymd_His') . '_' . substr(md5($messageId . uniqid()), 0, 8) . '.' . $ext;
        $fullPath = $mediaDir . '/' . $filename;

        // Decode dan simpan
        $decoded = base64_decode($mediaBase64, true);
        if ($decoded !== false) {
            file_put_contents($fullPath, $decoded);
            $mediaPath = 'uploads/wa-media/' . $filename;
        }
    }
}

// ── Konversi timestamp ke datetime ────────────────────────────────────────────
$receivedAt = null;
if ($timestamp) {
    // Timestamp dari whatsapp-web.js biasanya dalam detik (Unix timestamp)
    $receivedAt = date('Y-m-d H:i:s', (int) $timestamp);
}

// ── Insert ke communication_logs ──────────────────────────────────────────────
$logData = [
    'customer_id'   => $customerId,
    'service_id'    => null,
    'channel'       => 'whatsapp',
    'direction'     => 'incoming',
    'type'          => 'incoming_message',
    'message'       => $body ?: null,
    'wa_message_id' => $messageId ?: null,
    'chat_id'       => $chatId ?: null,
    'from_phone'    => $normalizedPhone,
    'media_path'    => $mediaPath,
    'status'        => 'received',
    'received_at'   => $receivedAt,
    'user_id'       => 0, // System (no user session)
];

db_insert('communication_logs', $logData);

// ── Response sukses ───────────────────────────────────────────────────────────
http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['success' => true]);
exit;
