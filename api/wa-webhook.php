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

require_once BASE_PATH.'/includes/messaging.php';
try { jsonSuccess(Messaging::inbound($payload)); }
catch (DomainException $e) { jsonError($e->getMessage(),422); }
