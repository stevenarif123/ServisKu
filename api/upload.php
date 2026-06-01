<?php
// =============================================================================
// ServisKu - API: Upload Foto Kondisi Fisik
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method tidak diizinkan', 405);
}

$serviceId = trim($_POST['service_id'] ?? 'temp_' . session_id());
$subdir    = 'photos/' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $serviceId);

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
