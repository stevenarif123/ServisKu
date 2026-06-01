<?php
// =============================================================================
// ServisKu - Konfigurasi Global Aplikasi
// =============================================================================

// Cegah akses langsung
if (!defined('BASE_PATH')) {
    define('BASE_PATH', realpath(__DIR__ . '/..'));
}

// ── Informasi Aplikasi ────────────────────────────────────────────────────────
define('APP_NAME',    'ServisKu');
define('APP_VERSION', '1.0.0');

// ── Path & URL ────────────────────────────────────────────────────────────────
// Auto-detect base URL
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$scriptDir  = $scriptName ? str_replace('\\', '/', dirname($scriptName)) : '';
if ($scriptDir === '/' || $scriptDir === '.') {
    $scriptDir = '';
}
$basePath = rtrim($scriptDir, '/');
// Script API & cron berada di subfolder, BASE_URL harus tetap root aplikasi
$basePath = preg_replace('#/(api|cron)$#', '', $basePath);
define('BASE_URL',    $protocol . '://' . $host . $basePath);

define('DB_PATH',     BASE_PATH . '/database/servisku.db');
define('UPLOAD_PATH', BASE_PATH . '/uploads');
define('BACKUP_PATH', BASE_PATH . '/backups');
define('LOG_PATH',    BASE_PATH . '/logs');
define('SESSION_PATH', BASE_PATH . '/storage/sessions');

// ── Timezone ──────────────────────────────────────────────────────────────────
date_default_timezone_set('Asia/Jakarta');

// ── Session ───────────────────────────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    if (!is_dir(SESSION_PATH)) {
        mkdir(SESSION_PATH, 0755, true);
    }
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_strict_mode', 1);
    ini_set('session.cookie_samesite', 'Strict');
    ini_set('session.save_path', SESSION_PATH);
    session_start();
}

// ── Mode Aplikasi ─────────────────────────────────────────────────────────────
define('APP_DEBUG', true); // Set false untuk production

if (APP_DEBUG) {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}

// ── Upload Settings ───────────────────────────────────────────────────────────
define('MAX_UPLOAD_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_IMAGE_TYPES', ['image/jpeg', 'image/png', 'image/gif', 'image/webp']);
define('MAX_IMAGE_WIDTH', 1280); // px, gambar akan di-resize jika lebih besar

// ── Backup Settings ───────────────────────────────────────────────────────────
define('BACKUP_RETAIN_COUNT', 7); // Simpan 7 backup terakhir

// ── WhatsApp ──────────────────────────────────────────────────────────────────
define('WA_COUNTRY_CODE', '62'); // Indonesia

// ── WhatsApp Gateway ──────────────────────────────────────────────────────────
define('WA_GATEWAY_PATH', BASE_PATH . '/wa-gateway');

/**
 * Cek apakah proses WA_Gateway sedang berjalan berdasarkan PID file.
 *
 * @return bool True jika PID file ada dan proses hidup
 */
function wa_gateway_is_running(): bool {
    $pidFile = WA_GATEWAY_PATH . '/.run/gateway.pid';
    if (!file_exists($pidFile)) {
        return false;
    }

    $pid = (int) trim(file_get_contents($pidFile));
    if ($pid <= 0) {
        return false;
    }

    // Windows: gunakan tasklist untuk cek apakah PID masih hidup
    exec("tasklist /FI \"PID eq {$pid}\" 2>NUL", $output);
    return count($output) > 1;
}
