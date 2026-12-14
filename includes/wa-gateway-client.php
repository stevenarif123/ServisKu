<?php
// =============================================================================
// ServisKu - WA Gateway REST Client
// Berkomunikasi dengan WA_Gateway Node.js service via HTTP/JSON
// =============================================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

/**
 * Cek apakah WA Gateway mode aktif
 * @return bool True jika setting wa_gateway_enabled = '1'
 */
function wa_gateway_enabled(): bool {
    return get_setting('wa_gateway_enabled', '0') === '1';
}

/**
 * Panggil WA_Bridge_API (generic HTTP request)
 *
 * @param  string $method   HTTP method (GET atau POST)
 * @param  string $endpoint API endpoint path (mis. /api/status)
 * @param  array  $data     Data untuk POST body (akan di-encode JSON)
 * @param  int    $timeout  Timeout dalam detik (default 10)
 * @return array|null       Decoded JSON response, atau null jika gateway unreachable
 */
function wa_gateway_request(string $method, string $endpoint, array $data = [], int $timeout = 10): ?array {
    $baseUrl = get_setting('wa_gateway_url', 'http://127.0.0.1:3001');
    $token   = get_setting('wa_gateway_token', '');

    $url = rtrim($baseUrl, '/') . $endpoint;

    $opts = [
        'http' => [
            'method'        => strtoupper($method),
            'header'        => "Content-Type: application/json\r\n" .
                               "Authorization: Bearer {$token}\r\n",
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ]
    ];

    if (strtoupper($method) === 'POST' && !empty($data)) {
        $opts['http']['content'] = json_encode($data);
    }

    $context  = stream_context_create($opts);
    $response = @file_get_contents($url, false, $context);

    if ($response === false) {
        return null; // Gateway unreachable
    }

    $decoded = json_decode($response, true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Ambil status koneksi WA Gateway
 * GET /api/status
 *
 * @return array|null Response dengan state, account info, queue stats, uptime
 */
function wa_gateway_status(): ?array {
    return wa_gateway_request('GET', '/api/status', [], 3);
}

/**
 * Ambil QR code untuk login WhatsApp
 * GET /api/qr
 *
 * @return array|null Response dengan qr (data URI), qrRaw, expiresIn, pairingCode
 */
function wa_gateway_get_qr(): ?array {
    return wa_gateway_request('GET', '/api/qr');
}

/**
 * Mulai sesi WhatsApp baru (generate QR)
 * POST /api/session/start
 *
 * @return array|null Response dengan state dan message
 */
function wa_gateway_start_session(): ?array {
    return wa_gateway_request('POST', '/api/session/start');
}

/**
 * Logout sesi WhatsApp dan hapus kredensial
 * POST /api/session/logout
 *
 * @return array|null Response dengan state dan message
 */
function wa_gateway_logout(): ?array {
    return wa_gateway_request('POST', '/api/session/logout');
}

/**
 * Kirim pesan teks via WA Gateway
 * POST /api/send/text
 *
 * @param  string      $phone           Nomor tujuan
 * @param  string      $message         Isi pesan teks
 * @param  string|null $clientMessageId UUID untuk idempotency (auto-generate jika null)
 * @return array|null  Response dengan status, clientMessageId, waMessageId, queuePosition
 */
function wa_gateway_send_text(string $phone, string $message, ?string $clientMessageId = null): ?array {
    if (!$clientMessageId) {
        $clientMessageId = generate_uuid();
    }
    return wa_gateway_request('POST', '/api/send/text', [
        'phone'           => $phone,
        'message'         => $message,
        'clientMessageId' => $clientMessageId,
    ]);
}

/**
 * Kirim media via WA Gateway
 * POST /api/send/media
 *
 * @param  string      $phone     Nomor tujuan
 * @param  string      $mediaPath Path file media di filesystem
 * @param  string      $mimeType  MIME type file (mis. image/jpeg)
 * @param  string|null $caption   Caption opsional untuk media
 * @return array|null  Response dengan status, clientMessageId, waMessageId, queuePosition
 */
function wa_gateway_send_media(string $phone, string $mediaPath, string $mimeType, ?string $caption = null, ?string $clientMessageId=null): ?array {
    if (!file_exists($mediaPath)) {
        return null;
    }

    $mediaBase64 = base64_encode(file_get_contents($mediaPath));

    return wa_gateway_request('POST', '/api/send/media', [
        'phone'           => $phone,
        'mediaBase64'     => $mediaBase64,
        'mimeType'        => $mimeType,
        'caption'         => $caption,
        'clientMessageId' => $clientMessageId??generate_uuid(),
    ]);
}

/**
 * Cek status pengiriman pesan
 * GET /api/send/status/:clientMessageId
 *
 * @param  string     $clientMessageId UUID pesan yang ingin dicek
 * @return array|null Response dengan clientMessageId, status, waMessageId, failureReason, updatedAt
 */
function wa_gateway_message_status(string $clientMessageId): ?array {
    return wa_gateway_request('GET', '/api/send/status/'.rawurlencode($clientMessageId));
}

/**
 * Ambil daftar chat WhatsApp
 * GET /api/chats
 *
 * @param  int    $limit  Jumlah chat per halaman (default 50)
 * @param  int    $offset Offset untuk pagination (default 0)
 * @param  string $search Kata kunci pencarian (default kosong)
 * @return array|null Response dengan chats array dan total count
 */
function wa_gateway_get_chats(int $limit = 50, int $offset = 0, string $search = ''): ?array {
    $params = "?limit={$limit}&offset={$offset}";
    if (!empty($search)) {
        $params .= '&search=' . urlencode($search);
    }
    return wa_gateway_request('GET', '/api/chats' . $params);
}

/**
 * Ambil riwayat pesan dalam satu chat
 * GET /api/chats/:chatId/messages
 *
 * @param  string $chatId ID chat (mis. 6281234567890@c.us)
 * @param  int    $limit  Jumlah pesan (default 50)
 * @return array|null Response dengan messages array
 */
function wa_gateway_get_messages(string $chatId, int $limit = 50): ?array {
    $params = "?limit={$limit}";
    return wa_gateway_request('GET', '/api/chats/' . urlencode($chatId) . '/messages' . $params);
}

/**
 * Cek apakah user sudah menerima risk acknowledgment untuk versi disclaimer tertentu
 *
 * @param  int    $userId  ID user yang dicek
 * @param  string $version Versi disclaimer (default '1.0')
 * @return bool   True jika user sudah menerima risiko untuk versi tersebut
 */
function wa_risk_acknowledged(int $userId, string $version = '1.0'): bool {
    $row = db_one(
        "SELECT id FROM wa_risk_acknowledgments WHERE user_id = ? AND disclaimer_version = ?",
        [$userId, $version]
    );
    return $row !== null;
}

/**
 * Alias untuk backward compatibility
 * @deprecated Use wa_risk_acknowledged() instead
 */
function hasAcceptedWaRisk(int $userId, string $version = '1.0'): bool {
    return wa_risk_acknowledged($userId, $version);
}

/**
 * Generate UUID v4
 * @return string UUID format: xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx
 */
function generate_uuid(): string {
    $data = random_bytes(16);
    // Set version to 4 (0100 in binary)
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    // Set variant to RFC 4122 (10xx in binary)
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}
