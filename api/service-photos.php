<?php
// =============================================================================
// ServisKu - API: Service Photos (mobile upload + missing photo report)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir', 'teknisi']);

$method = $_SERVER['REQUEST_METHOD'];
$action = trim($_GET['action'] ?? '');

if ($method === 'GET') {
    if ($action === 'detail') {
        $serviceId = (int) ($_GET['id'] ?? $_GET['service_id'] ?? 0);
        if ($serviceId <= 0) jsonError('service_id wajib diisi');

        $service = db_one(
            "SELECT s.id, s.service_number, s.status, s.priority, s.device_type, s.device_brand, s.device_model,
                    s.serial_number, s.complaint, s.created_at, s.updated_at, s.photos,
                    c.name AS customer_name, c.phone AS customer_phone
             FROM services s
             JOIN customers c ON c.id = s.customer_id
             WHERE s.id = ? AND s.deleted_at IS NULL",
            [$serviceId]
        );

        if (!$service) jsonError('Servis tidak ditemukan', 404);

        $photos = parsePhotoList($service['photos'] ?? null);
        $service['photos'] = $photos;
        $service['photo_count'] = count($photos);
        $service['missing_photo'] = count($photos) === 0;
        $service['upload_page_url'] = BASE_URL . '/upload-foto.php?service_id=' . $serviceId;

        jsonSuccess($service);
    }

    $search = trim($_GET['search'] ?? '');
    $status = trim($_GET['status'] ?? '');
    $missingOnly = ($_GET['missing_only'] ?? '1') !== '0';
    $limit = (int) ($_GET['limit'] ?? 100);
    $limit = max(1, min(200, $limit));

    $where = ["s.deleted_at IS NULL","s.status NOT IN ('diambil','batal')"];
    $params = [];

    if ($status !== '') {
        $where[] = 's.status = ?';
        $params[] = $status;
    }

    if ($search !== '') {
        $where[] = '(s.service_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ? OR normalized_phone(c.phone) LIKE ? OR s.device_brand LIKE ? OR s.device_model LIKE ?)';
        $kw = '%' . $search . '%';
        $params = array_merge($params, [$kw, $kw, $kw, (customerPhone($search,true) ?: '#').'%', $kw, $kw]);
    }

    $whereSql = implode(' AND ', $where);

    $totalActive = (int) (db_one(
        "SELECT COUNT(*) AS c
         FROM services s
         JOIN customers c ON c.id = s.customer_id
         WHERE {$whereSql}",
        $params
    )['c'] ?? 0);

    $missingRaw = (int) (db_one(
        "SELECT COUNT(*) AS c
         FROM services s
         JOIN customers c ON c.id = s.customer_id
         WHERE {$whereSql}
           AND (s.photos IS NULL OR TRIM(s.photos) = '' OR TRIM(s.photos) = '[]' OR LOWER(TRIM(s.photos)) = 'null')",
        $params
    )['c'] ?? 0);

    $rows = db_query(
        "SELECT s.id, s.service_number, s.status, s.priority, s.device_type, s.device_brand, s.device_model,
                s.created_at, s.updated_at, s.photos,
                c.name AS customer_name, c.phone AS customer_phone
         FROM services s
         JOIN customers c ON c.id = s.customer_id
         WHERE {$whereSql}
         ORDER BY
            CASE s.priority WHEN 'urgent' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END,
            s.created_at DESC
         LIMIT ?",
        [...$params, $limit]
    );

    $services = [];
    foreach ($rows as $row) {
        $photos = parsePhotoList($row['photos'] ?? null);
        $photoCount = count($photos);
        if ($missingOnly && $photoCount > 0) {
            continue;
        }

        $row['photos'] = $photos;
        $row['photo_count'] = $photoCount;
        $row['missing_photo'] = $photoCount === 0;
        $row['unit_name'] = trim(($row['device_brand'] ?? '') . ' ' . ($row['device_model'] ?? '')) ?: ucfirst($row['device_type'] ?? 'Perangkat');
        $services[] = $row;
    }

    jsonSuccess([
        'services' => $services,
        'summary' => [
            'total_active' => $totalActive,
            'missing_photo' => $missingRaw,
            'with_photo' => max(0, $totalActive - $missingRaw),
            'missing_only' => $missingOnly,
            'result_count' => count($services),
        ],
    ]);
}

if ($method === 'POST') {
    $serviceId = (int) ($_POST['service_id'] ?? 0);
    if ($serviceId <= 0) jsonError('service_id wajib diisi');

    $service = db_one("SELECT id, service_number, status, photos FROM services WHERE id = ? AND deleted_at IS NULL", [$serviceId]);
    if (!$service) jsonError('Servis tidak ditemukan', 404);
    if (($service['status'] ?? '') === 'batal') jsonError('Servis dibatalkan, foto tidak dapat ditambahkan');

    $subdir = 'photos/service_' . $serviceId;
    $uploadedPaths = [];

    foreach (['photo', 'photos'] as $fieldName) {
        if (!isset($_FILES[$fieldName])) continue;
        $uploadedPaths = array_merge($uploadedPaths, uploadPhotoField($_FILES[$fieldName], $subdir));
    }

    $uploadedPaths = array_values(array_unique(array_filter(array_map('normalizePhotoPath', $uploadedPaths))));
    if (empty($uploadedPaths)) {
        jsonError('Tidak ada foto yang berhasil diupload. Pastikan format JPG/PNG/WEBP dan ukuran maksimal 5MB');
    }

    $existingPhotos = parsePhotoList($service['photos'] ?? null);
    $mergedPhotos = array_values(array_unique(array_merge($existingPhotos, $uploadedPaths)));
    $newPhotosJson = json_encode($mergedPhotos, JSON_UNESCAPED_UNICODE);

    $user = currentUser();
    $pdo = db();

    try {
        $pdo->beginTransaction();

        if (db_update('services',['photos'=>$newPhotosJson],"id=? AND deleted_at IS NULL AND status<>'batal' AND photos IS ?",
            [$serviceId,$service['photos']])!==1) throw new DomainException('Daftar foto berubah. Muat ulang.');

        db_insert('service_logs', [
            'service_id' => $serviceId,
            'type' => 'photo_added',
            'message' => count($uploadedPaths) . ' foto kondisi diupload',
            'user_id' => $user['id'],
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($uploadedPaths as $uploadedPath) deleteUploadedFile($uploadedPath);
        jsonError(APP_DEBUG ? ('Gagal menyimpan foto: ' . $e->getMessage()) : 'Gagal menyimpan foto servis');
    }

    logAudit('update', 'services', $serviceId, ['photos' => $existingPhotos], ['photos' => $mergedPhotos]);

    jsonSuccess([
        'service_id' => $serviceId,
        'uploaded_paths' => $uploadedPaths,
        'photos' => $mergedPhotos,
        'photo_count' => count($mergedPhotos),
    ], count($uploadedPaths) . ' foto berhasil ditambahkan');
}

if ($method === 'DELETE') {
    $payload = json_decode(file_get_contents('php://input'), true) ?? [];
    $serviceId = (int) ($_GET['service_id'] ?? $payload['service_id'] ?? 0);
    $path = trim((string) ($_GET['path'] ?? $payload['path'] ?? ''));

    if ($serviceId <= 0) jsonError('service_id wajib diisi');
    if ($path === '') jsonError('path foto wajib diisi');

    $normalizedPath = normalizePhotoPath($path);
    if ($normalizedPath === '') jsonError('Path foto tidak valid');

    $service = db_one("SELECT id, service_number, photos FROM services WHERE id = ? AND deleted_at IS NULL", [$serviceId]);
    if (!$service) jsonError('Servis tidak ditemukan', 404);

    $existingPhotos = parsePhotoList($service['photos'] ?? null);
    if (!in_array($normalizedPath, $existingPhotos, true)) {
        jsonError('Foto tidak ditemukan pada servis ini', 404);
    }

    if (db_one("SELECT 1 FROM sqlite_master WHERE name='service_intakes'")) {
        $intake=db_one('SELECT photos FROM service_intakes WHERE service_id=?',[$serviceId]);
        if ($intake && in_array($normalizedPath,parsePhotoList($intake['photos']),true)) {
            jsonError('Foto kondisi awal terkunci pada bukti penerimaan.',409);
        }
    }
    $updatedPhotos = array_values(array_filter($existingPhotos, fn($p) => $p !== $normalizedPath));
    $updatedJson = empty($updatedPhotos) ? null : json_encode($updatedPhotos, JSON_UNESCAPED_UNICODE);

    $user = currentUser();
    $pdo = db();

    try {
        $pdo->beginTransaction();

        if (db_update('services',['photos'=>$updatedJson],'id=? AND deleted_at IS NULL AND photos IS ?',
            [$serviceId,$service['photos']])!==1) throw new DomainException('Daftar foto berubah. Muat ulang.');

        db_insert('service_logs', [
            'service_id' => $serviceId,
            'type' => 'photo_removed',
            'message' => 'Foto kondisi dihapus: ' . basename($normalizedPath),
            'user_id' => $user['id'],
        ]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonError(APP_DEBUG ? ('Gagal menghapus foto: ' . $e->getMessage()) : 'Gagal menghapus foto servis');
    }

    deleteUploadedFile($normalizedPath);
    logAudit('update', 'services', $serviceId, ['photos' => $existingPhotos], ['photos' => $updatedPhotos]);

    jsonSuccess([
        'service_id' => $serviceId,
        'photos' => $updatedPhotos,
        'photo_count' => count($updatedPhotos),
    ], 'Foto berhasil dihapus');
}

jsonError('Method tidak diizinkan', 405);

// ── Helpers ───────────────────────────────────────────────────────────────────

/**
 * @return string[]
 */
function parsePhotoList(mixed $raw): array {
    if (is_array($raw)) {
        $list = $raw;
    } elseif (is_string($raw)) {
        $trimmed = trim($raw);
        if ($trimmed === '' || strtolower($trimmed) === 'null') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $list = $decoded;
        } else {
            $list = [$trimmed];
        }
    } else {
        return [];
    }

    $normalized = [];
    foreach ($list as $item) {
        if (!is_string($item)) continue;
        $path = normalizePhotoPath($item);
        if ($path !== '') {
            $normalized[] = $path;
        }
    }

    return array_values(array_unique($normalized));
}

/**
 * @return string[]
 */
function uploadPhotoField(array $fileField, string $subdir): array {
    $paths = [];

    $names = $fileField['name'] ?? null;
    if (is_array($names)) {
        $count = count($names);
        for ($i = 0; $i < $count; $i++) {
            $single = [
                'name' => $fileField['name'][$i] ?? '',
                'type' => $fileField['type'][$i] ?? '',
                'tmp_name' => $fileField['tmp_name'][$i] ?? '',
                'error' => $fileField['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $fileField['size'][$i] ?? 0,
            ];

            $path = handleImageUpload($single, $subdir);
            if ($path) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    $path = handleImageUpload($fileField, $subdir);
    if ($path) {
        $paths[] = $path;
    }

    return $paths;
}

function normalizePhotoPath(string $path): string {
    $path = trim($path);
    if ($path === '') return '';

    if (filter_var($path, FILTER_VALIDATE_URL)) {
        $parsedPath = (string) parse_url($path, PHP_URL_PATH);
        $path = ltrim($parsedPath, '/');
    }

    $basePrefix = trim(BASE_URL, '/');
    if ($basePrefix !== '' && str_starts_with($path, $basePrefix . '/')) {
        $path = substr($path, strlen($basePrefix) + 1);
    }

    $path = ltrim($path, '/');
    if (!str_starts_with($path, 'uploads/')) return '';

    return $path;
}
