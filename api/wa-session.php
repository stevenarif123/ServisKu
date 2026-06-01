<?php
// =============================================================================
// ServisKu - API: WhatsApp Session Management Proxy
// =============================================================================
// POST ?action=start  - Start new WhatsApp session (generate QR)
// POST ?action=logout - Logout current session and destroy credentials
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

// Only admin/owner can manage sessions
if (!hasRole(['admin'])) {
    jsonError('Akses ditolak. Hanya admin/owner yang dapat mengelola sesi WA.', 403);
}

// Only respond to POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method tidak diizinkan', 405);
}

// Get action from query parameter
$action = $_GET['action'] ?? '';

if (!in_array($action, ['start', 'logout'])) {
    jsonError('Parameter action tidak valid. Gunakan: start atau logout', 400);
}

// Execute action (gateway reachability checked by the request itself)
switch ($action) {
    case 'start':
        $result = wa_gateway_start_session();

        if ($result === null) {
            jsonError('Tidak dapat menghubungi WA Gateway', 502);
        }

        // Log session start attempt
        logAudit('wa_session_start', 'wa_sessions', $_SESSION['user_id'], null, [
            'result_state' => $result['state'] ?? 'unknown',
        ]);

        jsonSuccess([
            'state'   => $result['state'] ?? 'qr_pending',
            'message' => $result['message'] ?? 'Sesi dimulai',
        ]);
        break;

    case 'logout':
        $result = wa_gateway_logout();

        if ($result === null) {
            jsonError('Tidak dapat menghubungi WA Gateway', 502);
        }

        // Log session logout
        logAudit('wa_session_logout', 'wa_sessions', $_SESSION['user_id'], null, [
            'result_state' => $result['state'] ?? 'disconnected',
        ]);

        jsonSuccess([
            'state'   => $result['state'] ?? 'disconnected',
            'message' => $result['message'] ?? 'Sesi berhasil di-logout',
        ]);
        break;
}
