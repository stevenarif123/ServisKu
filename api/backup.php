<?php
// =============================================================================
// ServisKu - API: Backup & Restore Database
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin']);

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

require_once BASE_PATH . '/includes/backup-runner.php';
if (fullBackupEnabled()) {
    requireRole(['admin']);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['action'] ?? '') === 'list-full') {
        try {
            jsonSuccess(runFullBackup('list'));
        } catch (Throwable $error) {
            jsonError('Daftar cadangan lengkap tidak dapat dibaca. Periksa Node dan lokasi cadangan.', 503);
        }
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'DELETE' && str_starts_with((string)($_GET['filename'] ?? ''), 'servisku_set_')) {
        jsonError('Cadangan lengkap dikelola melalui rotasi dan arsip privat.', 409);
    }
}

$backupDir = BASE_PATH . '/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

// ── GET: List backups ─────────────────────────────────────────────────────────
if ($method === 'GET') {
    if ($action === 'list') {
        $files = glob($backupDir . '/servisku_backup_*.db');
        $backups = [];
        foreach ($files as $file) {
            $basename = basename($file);
            $backups[] = [
                'filename' => $basename,
                'size'     => filesize($file),
                'size_mb'  => round(filesize($file) / 1024 / 1024, 2),
                'date'     => date('Y-m-d H:i:s', filemtime($file)),
            ];
        }
        // Sort by date descending
    if (fullBackupEnabled()) {
        try {
            $sets = runFullBackup('list');
        } catch (Throwable $error) {
            jsonError('Gagal memuat cadangan lengkap. Periksa lokasi dan konfigurasi Node.', 503);
        }
        foreach ($sets['items'] as $set) {
            $backups[] = [
                'filename' => $set['id'],
                'name' => $set['id'],
                'date' => date('Y-m-d H:i:s', strtotime($set['createdAt'])),
                'size' => (int)$set['size'],
                'size_kb' => round($set['size'] / 1024, 1),
                'type' => 'full',
                'files' => $set['files'],
                'restore_mode' => 'separate_directory',
            ];
        }
    }
    usort($backups, fn($a, $b) => strcmp($b['date'], $a['date']));
        jsonSuccess($backups);
    }

    jsonError('Action tidak valid', 400);
}

// ── POST: Create backup / Restore ─────────────────────────────────────────────
if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    if ($action === 'create') {
        if (fullBackupEnabled()) {
            try {
                $full = createFullBackup();
            } catch (Throwable $error) {
                $code = preg_match('/^[A-Z0-9_]+$/D', $error->getMessage()) ? $error->getMessage() : 'BACKUP_GAGAL';
                jsonError('Cadangan lengkap gagal. ' . $code, 503);
            }
            logAudit('backup_create', 'system', 0, null, ['type' => 'full_backup', 'quantity' => $full['files']]);
            jsonSuccess($full, fullBackupMessage($full));
        }
        $timestamp = date('Ymd_His');
        $backupFile = $backupDir . "/servisku_backup_{$timestamp}.db";

        // Checkpoint WAL sebelum backup
        try {
            db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (PDOException $e) {
            // Ignore jika gagal
        }

        // Copy database file
        if (!copy(DB_PATH, $backupFile)) {
            jsonError('Gagal membuat backup. Periksa permission folder backups/');
        }

        $size = filesize($backupFile);
        logAudit('backup_create', 'system', 0, null, [
            'filename' => basename($backupFile),
            'size' => $size,
        ]);

        jsonSuccess([
            'filename' => basename($backupFile),
            'size_mb'  => round($size / 1024 / 1024, 2),
            'path'     => $backupFile,
        ], 'Backup berhasil dibuat');
    }

    if ($action === 'restore') {
        if (fullBackupEnabled()) {
            jsonError('Mode cadangan lengkap aktif. Uji pemulihan di lokasi terpisah sebelum mengganti data toko.', 409);
        }
        $filename = trim($data['filename'] ?? '');
        if (empty($filename)) jsonError('Nama file backup wajib diisi');

        // Sanitize filename — hanya izinkan karakter aman
        if (!preg_match('/^servisku_backup_[\w]+\.db$/', $filename)) {
            jsonError('Nama file backup tidak valid');
        }

        $backupFile = $backupDir . '/' . $filename;
        if (!file_exists($backupFile)) {
            jsonError('File backup tidak ditemukan', 404);
        }

        // Validasi bahwa file adalah SQLite database yang valid
        $testPdo = null;
        try {
            $testPdo = new PDO('sqlite:' . $backupFile);
            $testPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $result = $testPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetch();
            if (!$result) {
                jsonError('File backup bukan database ServisKu yang valid');
            }
        } catch (PDOException $e) {
            jsonError('File backup corrupt atau bukan database SQLite yang valid');
        } finally {
            $testPdo = null;
        }

        // Buat backup dari database saat ini sebelum restore
        $preRestoreBackup = $backupDir . "/servisku_backup_before_restore_{$filename}";
        try {
            db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (PDOException $e) {}

        copy(DB_PATH, $preRestoreBackup);

        // Tutup koneksi database aktif
        // Note: PHP PDO singleton perlu di-reset
        // Karena kita pakai singleton, kita harus copy file langsung
        if (!copy($backupFile, DB_PATH)) {
            // Rollback: kembalikan pre-restore backup
            if (file_exists($preRestoreBackup)) {
                copy($preRestoreBackup, DB_PATH);
            }
            jsonError('Gagal melakukan restore. Database dikembalikan ke kondisi sebelumnya.');
        }

        logAudit('backup_restore', 'system', 0, null, [
            'filename' => $filename,
            'pre_restore_backup' => basename($preRestoreBackup),
        ]);

        jsonSuccess([
            'restored_from' => $filename,
            'pre_restore_backup' => basename($preRestoreBackup),
        ], 'Database berhasil di-restore dari backup. Silakan refresh halaman.');
    }

    jsonError('Action tidak valid', 400);
}

// ── DELETE: Hapus backup ──────────────────────────────────────────────────────
if ($method === 'DELETE') {
    $filename = trim($_GET['filename'] ?? '');
    if (empty($filename)) jsonError('Nama file wajib diisi');

    if (!preg_match('/^servisku_backup_[\w]+\.db$/', $filename)) {
        jsonError('Nama file tidak valid');
    }

    $file = $backupDir . '/' . $filename;
    if (!file_exists($file)) jsonError('File tidak ditemukan', 404);

    unlink($file);
    // Hapus juga file WAL/SHM jika ada
    if (file_exists($file . '-wal')) unlink($file . '-wal');
    if (file_exists($file . '-shm')) unlink($file . '-shm');
    if (file_exists($file . '-journal')) unlink($file . '-journal');

    logAudit('backup_delete', 'system', 0, null, ['filename' => $filename]);
    jsonSuccess(null, 'Backup berhasil dihapus');
}

jsonError('Method tidak diizinkan', 405);
