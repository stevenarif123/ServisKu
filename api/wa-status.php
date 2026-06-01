<?php
// =============================================================================
// ServisKu - API: WhatsApp Gateway Status (Polling Endpoint)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonError('Method tidak diizinkan', 405);
}

// Skip slow PID check - just try to connect directly to gateway
$status = wa_gateway_status();

if ($status === null) {
    jsonSuccess([
        'gatewayRunning' => false,
        'state'          => 'disconnected',
        'stateChangedAt' => null,
        'account'        => null,
        'queue'          => null,
        'uptime'         => null,
    ]);
    exit;
}

jsonSuccess([
    'gatewayRunning' => true,
    'state'          => $status['state'] ?? 'disconnected',
    'stateChangedAt' => $status['stateChangedAt'] ?? null,
    'account'        => $status['account'] ?? null,
    'queue'          => $status['queue'] ?? null,
    'uptime'         => $status['uptime'] ?? null,
]);
exit;
