<?php
// =============================================================================
// ServisKu - API: Upload Foto Kondisi Fisik
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin','kasir']);
require_once BASE_PATH.'/includes/service-intake.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method tidak diizinkan', 405);
}

try {
    $subdir='photos/draft_'.ServiceIntake::key($_POST['draft_id'] ?? null);
} catch (DomainException $e) {
    jsonError($e->getMessage(),422);
}

if (empty($_FILES['photo'])) {
    jsonError('Tidak ada file yang dikirim');
}

$file = $_FILES['photo'];

// Multiple file support (array upload)
if (is_array($file['name'])) {
    $uploaded = [];
    $count    = count($file['name']);
    for ($i = 0; $i < $count; $i++) {
        $singleFile = [
            'name'     => $file['name'][$i],
            'type'     => $file['type'][$i],
            'tmp_name' => $file['tmp_name'][$i],
            'error'    => $file['error'][$i],
            'size'     => $file['size'][$i],
        ];
        $path = handleImageUpload($singleFile, $subdir);
        if ($path) {
            $uploaded[] = $path;
        }
    }
    if (empty($uploaded)) jsonError('Semua file gagal diupload. Pastikan format gambar (JPG/PNG) dan ukuran <5MB');
    jsonSuccess(['paths' => $uploaded, 'count' => count($uploaded)], count($uploaded) . ' foto berhasil diupload');
} else {
    // Single file
    $path = handleImageUpload($file, $subdir);
    if (!$path) {
        jsonError('Gagal upload foto. Pastikan format gambar (JPG/PNG/WEBP) dan ukuran maksimal 5MB');
    }
    jsonSuccess(['path' => $path, 'url' => BASE_URL . '/' . $path], 'Foto berhasil diupload');
}
