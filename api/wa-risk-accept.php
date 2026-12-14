<?php
// =============================================================================
// ServisKu - API: WhatsApp Risk Acknowledgment
// =============================================================================
// POST: Accept risk disclaimer for WhatsApp Web Client integration
// Akses kasir mengikuti persetujuan admin.
// =============================================================================

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

// Require session-based authentication
requireAuth();

if (!isAdmin() && (currentRole()!=='kasir' || !db_one("SELECT 1 FROM wa_risk_acknowledgments a JOIN users u ON u.id=a.user_id
    WHERE u.role='admin' AND u.is_active=1 AND a.disclaimer_version='1.0'"))) {
    jsonError('Admin harus meninjau risiko terlebih dahulu.',403);
}

// Only respond to POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method tidak diizinkan', 405);
}

// Parse JSON body
$input = json_decode(file_get_contents('php://input'), true);

$userId = $_SESSION['user_id'];
$disclaimerVersion = trim($input['disclaimer_version'] ?? '1.0');

// Validate disclaimer_version
if (empty($disclaimerVersion)) {
    jsonError('disclaimer_version tidak boleh kosong', 400);
}

// Check if already accepted for this version
$existing = db_one(
    "SELECT id FROM wa_risk_acknowledgments WHERE user_id = ? AND disclaimer_version = ?",
    [$userId, $disclaimerVersion]
);

if ($existing) {
    jsonSuccess(['already_accepted' => true], 'Risiko sudah diterima sebelumnya');
}

// Insert risk acknowledgment record
db_insert('wa_risk_acknowledgments', [
    'user_id'            => $userId,
    'disclaimer_version' => $disclaimerVersion,
]);

// Log to audit
logAudit('wa_risk_accept', 'wa_risk_acknowledgments', $userId, null, [
    'disclaimer_version' => $disclaimerVersion,
    'accepted_at'        => date('Y-m-d H:i:s'),
]);

jsonSuccess(['accepted' => true], 'Risiko berhasil diterima');
