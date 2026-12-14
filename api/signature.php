<?php
// =============================================================================
// ServisKu - API: Simpan Tanda Tangan Digital
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin','kasir']);
require_once BASE_PATH.'/includes/service-intake.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonError('Method tidak diizinkan',405);
$data=json_decode(file_get_contents('php://input'),true) ?? $_POST;
try {
    $relPath=ServiceIntake::signature($data['draft_id'] ?? '',$data['signature'] ?? null);
} catch (Throwable $e) {
    jsonError($e instanceof DomainException ? $e->getMessage() : 'Tanda tangan gagal disimpan.',422);
}

jsonSuccess([
    'path' => $relPath,
    'url'  => BASE_URL . '/' . $relPath,
    'size' => filesize(BASE_PATH.'/'.$relPath),
], 'Tanda tangan berhasil disimpan');
