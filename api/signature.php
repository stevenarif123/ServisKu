<?php
// =============================================================================
// ServisKu - API: Simpan Tanda Tangan Digital
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method tidak diizinkan', 405);
}

$data      = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$base64    = $data['signature'] ?? '';
$serviceId = trim($data['service_id'] ?? 'temp_' . session_id());

if (empty($base64)) {
    jsonError('Data tanda tangan kosong');
}

// Validasi format base64 PNG
if (!preg_match('/^data:image\/(png|jpeg|gif);base64,/', $base64)) {
    jsonError('Format tanda tangan tidak valid');
}

// Decode base64
$imageData = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $base64));
if ($imageData === false || strlen($imageData) < 100) {
    jsonError('Data tanda tangan rusak atau kosong');
}

// Simpan ke folder signatures
$sigDir = UPLOAD_PATH . '/signatures';
if (!is_dir($sigDir)) {
    mkdir($sigDir, 0755, true);
}

$safeId   = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $serviceId);
$filename = "sig_{$safeId}_" . date('YmdHis') . ".png";
$fullPath = $sigDir . '/' . $filename;
$relPath  = 'uploads/signatures/' . $filename;

if (file_put_contents($fullPath, $imageData) === false) {
    jsonError('Gagal menyimpan tanda tangan ke server');
}

jsonSuccess([
    'path' => $relPath,
    'url'  => BASE_URL . '/' . $relPath,
    'size' => strlen($imageData),
], 'Tanda tangan berhasil disimpan');
