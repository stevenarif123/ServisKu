<?php
// =============================================================================
// ServisKu - Cron: Auto Backup Database
// Jalankan: php cron/backup-db.php
// Cron schedule: 0 2 * * * (setiap jam 2 pagi)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';

$isCli       = PHP_SAPI === 'cli';
$isManualWeb = !$isCli && (($_GET['manual'] ?? '') === '1');

// Hanya izinkan eksekusi via CLI cron atau mode manual web (?manual=1)
if (!$isCli && !$isManualWeb) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Forbidden\n";
    exit(1);
}

// Manual web wajib login sebagai admin
if ($isManualWeb) {
    require_once BASE_PATH . '/includes/auth.php';
    require_once BASE_PATH . '/includes/helpers.php';
    requireRole(['admin']);
    header('Content-Type: text/plain; charset=utf-8');
    $user = currentUser();
    echo "[INFO] Manual backup oleh: " . ($user['full_name'] ?? 'Admin') . "\n";
}

require_once BASE_PATH.'/includes/health.php';
if ($isCli && is_file(DB_PATH)) ShopHealth::start('backup');
$source      = DB_PATH;
require_once BASE_PATH . '/includes/backup-runner.php';
if (fullBackupEnabled()) {
    try {
        $full = createFullBackup();
        if ($isCli) ShopHealth::job('backup','ok');
        echo '[OK] ' . $full['filename'] . ' ' . fullBackupMessage($full) . PHP_EOL;
        exit(0);
    } catch (Throwable $error) {
        $code = preg_match('/^[A-Z0-9_]+$/D', $error->getMessage()) ? $error->getMessage() : 'BACKUP_GAGAL';
        echo '[ERROR] Cadangan lengkap gagal. ' . $code . PHP_EOL;
        exit(1);
    }
}

$backupDir   = BACKUP_PATH;
$retainCount = BACKUP_RETAIN_COUNT; // default 7
$walPath     = $source . '-wal';

if (!file_exists($source)) {
    echo "[SKIP] Database belum ada: {$source}\n";
    exit(0);
}

// Buat folder backups jika belum ada
if (!is_dir($backupDir) && !mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
    echo "[ERROR] Gagal membuat folder backup: {$backupDir}\n";
    exit(1);
}

if (!is_writable($backupDir)) {
    echo "[ERROR] Folder backup tidak bisa ditulis: {$backupDir}\n";
    exit(1);
}

// Generate nama file backup
$timestamp   = date('Ymd_His');
$backupFile  = $backupDir . "/servisku_backup_{$timestamp}.db";
$lockDb      = null;
$checkpoint  = [0, 0, 0];
$tableCount  = 0;

/**
 * Jalankan checkpoint WAL dan kembalikan status SQLite.
 *
 * Format hasil pragma: [busy, log_frames, checkpointed_frames]
 */
function runWalCheckpoint(SQLite3 $db): array
{
    $result = $db->query('PRAGMA wal_checkpoint(TRUNCATE)');
    if (!$result) {
        throw new RuntimeException('Checkpoint WAL gagal dijalankan.');
    }

    $row = $result->fetchArray(SQLITE3_NUM);
    if (!is_array($row) || count($row) < 3) {
        throw new RuntimeException('Status checkpoint WAL tidak valid.');
    }

    return [intval($row[0]), intval($row[1]), intval($row[2])];
}

/**
 * Verifikasi file backup dengan membuka snapshot secara independen.
 */
function verifyBackupSnapshot(string $path, int $expectedTableCount): array
{
    $pdo = new PDO('sqlite:' . $path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $integrity = strtolower((string) $pdo->query('PRAGMA integrity_check')->fetchColumn());
    $tableCount = (int) $pdo->query("SELECT count(*) FROM sqlite_master WHERE type = 'table'")->fetchColumn();

    if ($integrity !== 'ok') {
        throw new RuntimeException("Integrity check gagal: {$integrity}");
    }

    if ($tableCount !== $expectedTableCount) {
        throw new RuntimeException("Jumlah tabel backup tidak cocok ({$tableCount} != {$expectedTableCount}).");
    }

    return [$integrity, $tableCount];
}

try {
    if (file_exists($backupFile)) {
        @unlink($backupFile);
    }

    $lastError = 'Backup belum dijalankan.';
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $lockDb = new SQLite3($source);
        $lockDb->busyTimeout(5000);

        try {
            $checkpoint = runWalCheckpoint($lockDb);
            if ($checkpoint[0] !== 0) {
                throw new RuntimeException("Checkpoint WAL sibuk (busy={$checkpoint[0]}).");
            }

            if (!$lockDb->exec('BEGIN IMMEDIATE')) {
                throw new RuntimeException('Gagal mengambil write lock untuk snapshot backup.');
            }

            clearstatcache(true, $walPath);
            $walSize = file_exists($walPath) ? filesize($walPath) : 0;
            if ($walSize === false) {
                $walSize = 0;
            }
            if ($walSize > 0) {
                throw new RuntimeException("WAL masih berisi {$walSize} byte setelah checkpoint.");
            }

            $tableCount = (int) $lockDb->querySingle("SELECT count(*) FROM sqlite_master WHERE type = 'table'");
            if ($tableCount <= 0) {
                throw new RuntimeException('Schema database sumber tidak dapat diverifikasi.');
            }

            if (!copy($source, $backupFile)) {
                throw new RuntimeException('Gagal menyalin file database utama setelah checkpoint.');
            }

            $lockDb->exec('ROLLBACK');
            $lockDb->close();
            $lockDb = null;
            break;
        } catch (Throwable $attemptError) {
            $lastError = $attemptError->getMessage();
            if ($lockDb instanceof SQLite3) {
                @$lockDb->exec('ROLLBACK');
                $lockDb->close();
                $lockDb = null;
            }
            if (file_exists($backupFile)) {
                @unlink($backupFile);
            }
            if ($attempt < 3) {
                usleep(250000);
                continue;
            }
            throw new RuntimeException($lastError);
        }
    }

    [$integrity, $backupTableCount] = verifyBackupSnapshot($backupFile, $tableCount);

    $sizeBytes = filesize($backupFile);
    if ($sizeBytes === false) {
        throw new RuntimeException('Ukuran file backup tidak dapat dibaca.');
    }

    $sizeKb = round($sizeBytes / 1024, 1);

    set_setting('last_backup_file', basename($backupFile));
    set_setting('last_backup_path', $backupFile);
    set_setting('last_backup_size_bytes', (string) $sizeBytes);
    set_setting('last_backup_at', date('Y-m-d H:i:s'));
    set_setting('last_backup_integrity', $integrity);

    echo "[INFO] WAL checkpoint: busy={$checkpoint[0]}, log={$checkpoint[1]}, checkpointed={$checkpoint[2]}\n";
    echo "[OK]   Backup dibuat: {$backupFile} ({$sizeKb} KB)\n";
    echo "[INFO] Integrity check: {$integrity}\n";
    echo "[INFO] Tabel tervalidasi: {$backupTableCount}\n";
} catch (Throwable $e) {
    if ($lockDb instanceof SQLite3) {
        @$lockDb->exec('ROLLBACK');
        $lockDb->close();
    }
    if (file_exists($backupFile)) {
        @unlink($backupFile);
    }

    echo "[ERROR] Gagal membuat backup: " . $e->getMessage() . "\n";
    exit(1);
}

// Hapus backup lama (retain hanya N terakhir)
$existingBackups = glob($backupDir . '/servisku_backup_*.db');
if ($existingBackups !== false && is_array($existingBackups)) {
    rsort($existingBackups); // Sort descending (terbaru dulu)
    $toDelete = array_slice($existingBackups, $retainCount);
    foreach ($toDelete as $old) {
        if (unlink($old)) {
            echo "[DEL]  Backup lama dihapus: " . basename($old) . "\n";
        }
    }
    $existingBackups = glob($backupDir . '/servisku_backup_*.db') ?: [];
} else {
    $existingBackups = [];
}

if ($isCli) ShopHealth::job('backup','ok');
echo "[DONE] Backup selesai. Total backup tersimpan: " . count($existingBackups) . "\n";
exit(0);
