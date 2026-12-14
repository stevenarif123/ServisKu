<?php
declare(strict_types=1);

// Opt-in melalui konfigurasi lingkungan proses PHP dan penjadwal yang sama.
function fullBackupEnabled(): bool
{
    return trim((string)getenv('SERVISKU_BACKUP_DIR')) !== ''
        || trim((string)getenv('SERVISKU_BACKUP_MIRROR')) !== '';
}

function runFullBackup(string $action): array
{
    if (!fullBackupEnabled() || !in_array($action, ['create', 'list'], true)) {
        throw new RuntimeException('KONFIGURASI_BACKUP_TIDAK_VALID');
    }
    if (!function_exists('proc_open')) {
        throw new RuntimeException('PROSES_NODE_TIDAK_TERSEDIA');
    }
    $node = getenv('SERVISKU_NODE_BINARY') ?: 'node';
    $root = dirname(__DIR__);
    $script = $root . '/tools/servisku/backup.cjs';
    $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    // Apache dapat menyediakan variabel untuk PHP tanpa mewariskannya ke Node.
    $env = [];
    foreach (['PATH', 'SystemRoot', 'WINDIR', 'TEMP', 'TMP', 'TMPDIR', 'HOME', 'USERPROFILE',
              'SERVISKU_BACKUP_DIR', 'SERVISKU_BACKUP_MIRROR'] as $key) {
        $value = getenv($key);
        if (is_string($value)) $env[$key] = $value;
    }
    $process = @proc_open(
        [$node, $script, $action],
        [0 => ['file', $null, 'r'], 1 => ['pipe', 'w'], 2 => ['file', $null, 'a']],
        $pipes, $root, $env, ['bypass_shell' => true, 'create_process_group' => true]
    );
    if (!is_resource($process)) throw new RuntimeException('NODE_TIDAK_BISA_DIMULAI');
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status = proc_close($process);
    $result = json_decode((string)$out, true);
    if ($status !== 0 || !is_array($result) || ($result['success'] ?? false) !== true
        || !is_array($result['data'] ?? null)) {
        $code = $result['code'] ?? '';
        throw new RuntimeException(is_string($code) && preg_match('/^[A-Z0-9_]{1,80}$/D', $code)
            ? $code : 'PERIKSA_NODE_DAN_KONFIGURASI');
    }
    return $result['data'];
}

function createFullBackup(): array
{
    $data = runFullBackup('create');
    $id = (string)($data['id'] ?? '');
    if (!preg_match('/^servisku_set_\d{8}_\d{6}_[a-zA-Z0-9]{6}$/D', $id)) {
        throw new RuntimeException('RESPONS_BACKUP_TIDAK_VALID');
    }
    $data['filename'] = $id;
    $data['metadataWarning'] = false;
    try {
        set_setting('last_backup_file', $id);
        set_setting('last_backup_path', rtrim((string)getenv('SERVISKU_BACKUP_DIR'), '/\\') . DIRECTORY_SEPARATOR . $id);
        set_setting('last_backup_size_bytes', (string)$data['size']);
        set_setting('last_backup_at', date('Y-m-d H:i:s', strtotime($data['createdAt'])));
        set_setting('last_backup_integrity', 'ok');
    } catch (Throwable $error) {
        // Set sudah terbit. Jangan meminta kasir membuat duplikat hanya karena metadata gagal.
        $data['metadataWarning'] = true;
    }
    return $data;
}

function fullBackupMessage(array $data): string
{
    $messages = ['Cadangan database dan lampiran berhasil diverifikasi.'];
    if (empty($data['mirrored'])) $messages[] = 'Salinan kedua belum dikonfigurasi.';
    if (!empty($data['rotationWarning'])) $messages[] = 'Periksa rotasi cadangan.';
    if (!empty($data['metadataWarning'])) $messages[] = 'Informasi cadangan terakhir belum tersimpan.';
    return implode(' ', $messages);
}
