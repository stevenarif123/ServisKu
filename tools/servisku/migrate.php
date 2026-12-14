<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__, 2) . '/includes/schema-migrations.php';

$mode = $argv[1] ?? '';
$file = $argc === 3 ? realpath($argv[2]) : false;
if (!in_array($mode, ['--check', '--apply'], true) || !$file || !is_file($file)) {
    fwrite(STDERR, "Gunakan php tools/servisku/migrate.php --check atau --apply diikuti jalur database yang sudah ada.\n");
    exit(1);
}

try {
    // Tanpa SQLITE_OPEN_CREATE, jalur yang salah tidak menghasilkan basis kosong.
    $flags = $mode === '--apply' ? PDO::SQLITE_OPEN_READWRITE : PDO::SQLITE_OPEN_READONLY;
    $db = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::SQLITE_ATTR_OPEN_FLAGS => $flags,
    ]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('PRAGMA trusted_schema=OFF');
    $db->exec('PRAGMA foreign_keys=ON');
    if ($mode === '--check') $db->exec('PRAGMA query_only=ON');

    $before = ServisKuSchema::inspect($db);
    $result = $mode === '--apply' ? ServisKuSchema::apply($db) : $before;
    echo json_encode([
        'mode' => $mode,
        'previous_version' => $before['version'],
        'changed' => $before['version'] !== $result['version'],
        'schema' => $result,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
    exit($result['status'] === 'current' ? 0 : 2);
} catch (PDOException $error) {
    fwrite(STDERR, "SQLite tidak dapat menyelesaikan operasi. Periksa hak akses, skema, ruang disk dan transaksi aktif. Kode " . $error->getCode() . PHP_EOL);
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Migrasi dihentikan. ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
