<?php
// =============================================================================
// ServisKu - API: WhatsApp QR Code Proxy
// =============================================================================
// GET: Proxies QR code request to WA_Gateway and returns QR data URI
// Requires session auth (admin/owner only)
// =============================================================================

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

// Require session-based authentication
requireAuth();

// Only admin/owner can access QR
if (!hasRole(['admin'])) {
    jsonError('Akses ditolak', 403);
}

// Only respond to GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonError('Method tidak diizinkan', 405);
}

// Skip slow PID check - gateway reachability is checked by the request itself

// Fetch QR from WA_Gateway (longer timeout karena gateway bisa wait up to 15s)
$qrData = wa_gateway_request('GET', '/api/qr', [], 20);

if ($qrData === null) {
    jsonError('Tidak dapat menghubungi WA Gateway', 502);
}

// Check if gateway returned an error (e.g., already connected)
if (isset($qrData['error'])) {
    jsonError($qrData['message'] ?? 'QR tidak tersedia', 409);
}

// Return QR data to frontend
jsonSuccess([
    'qr'          => $qrData['qr'] ?? null,
    'qrRaw'       => $qrData['qrRaw'] ?? null,
    'expiresIn'   => $qrData['expiresIn'] ?? 30,
    'pairingCode' => $qrData['pairingCode'] ?? null,
]);
