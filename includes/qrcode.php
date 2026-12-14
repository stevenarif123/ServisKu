<?php
// =============================================================================
// ServisKu - QR Code Generator Helper
// Menggunakan phpqrcode library
// =============================================================================

/**
 * Generate QR Code dan kembalikan URL atau path
 * Jika library tidak ada, return null (graceful fallback)
 */
function generateQRCode(string $text, int $size = 5): ?string {
    $libPath = BASE_PATH . '/vendor/phpqrcode/qrlib.php';

    // Browser membuat QR lokal bila pustaka PHP tidak dipasang.
    if (!file_exists($libPath)) return null;

    // Gunakan phpqrcode library lokal
    require_once $libPath;

    $dir  = BASE_PATH . '/uploads/qrcodes/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $filename = 'qr_' . preg_replace('/[^a-zA-Z0-9\-_]/', '', $text) . '.png';
    $path     = $dir . $filename;
    $relPath  = 'uploads/qrcodes/' . $filename;

    if (!file_exists($path)) {
        QRcode::png($text, $path, 'M', $size, 2);
    }

    return BASE_URL . '/' . $relPath;
}
