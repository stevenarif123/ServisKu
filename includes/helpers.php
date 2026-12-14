<?php
// =============================================================================
// ServisKu - Helper Functions
// =============================================================================

require_once __DIR__ . '/config.php';

// ── Format & Display ──────────────────────────────────────────────────────────

/** Format angka ke format Rupiah */
function formatRupiah(float $amount): string {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

/** Format tanggal ke format Indonesia */
function formatDate(string $date, bool $withTime = true): string {
    if (empty($date)) return '-';
    $bulan = ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $ts = strtotime($date);
    $d = date('d', $ts);
    $m = $bulan[(int)date('m', $ts)];
    $y = date('Y', $ts);
    $t = $withTime ? ', ' . date('H:i', $ts) : '';
    return "{$d} {$m} {$y}{$t}";
}

/** Format tanggal relatif (misal: 2 hari yang lalu) */
function formatRelativeDate(string $date): string {
    $diff = time() - strtotime($date);
    if ($diff < 60)      return 'Baru saja';
    if ($diff < 3600)    return floor($diff/60) . ' menit lalu';
    if ($diff < 86400)   return floor($diff/3600) . ' jam lalu';
    if ($diff < 604800)  return floor($diff/86400) . ' hari lalu';
    return formatDate($date, false);
}

/** Format nomor WA: 08xx → 628xx */
function formatPhoneWA(string $phone): string {
    if (str_starts_with(trim($phone),'+')) return preg_replace('/[^0-9]/','',$phone);
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (str_starts_with($phone, '0')) {
        $phone = WA_COUNTRY_CODE . substr($phone, 1);
    } elseif (!str_starts_with($phone, WA_COUNTRY_CODE)) {
        $phone = WA_COUNTRY_CODE . $phone;
    }
    return $phone;
}

/** Hitung selisih hari antara dua tanggal */
function daysDiff(string $from, string $to = 'now'): int {
    $f = new DateTime($from);
    $t = new DateTime($to);
    return (int) $f->diff($t)->days;
}

// ── Generate & Slug ───────────────────────────────────────────────────────────

/** Generate nomor servis unik: SRV-YYYYMMDD-XXX */
function serviskuAuditFields(mixed $data): array {
    require_once __DIR__ . '/request-policy.php';
    return ServisKuPolicy::auditFields($data);
}

function generateServiceNumber(): string {
    require_once __DIR__ . '/db.php';
    $today = date('Ymd');
    $prefix = 'SRV-' . $today . '-';

    // Retry loop untuk handle race condition (BUG 30 fix)
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $last = db_one(
            "SELECT service_number FROM services WHERE service_number LIKE ? ORDER BY id DESC LIMIT 1",
            [$prefix . '%']
        );
        if ($last) {
            $seq = (int) substr($last['service_number'], -3) + 1 + $attempt;
        } else {
            $seq = 1 + $attempt;
        }
        $candidate = $prefix . str_pad($seq, 3, '0', STR_PAD_LEFT);

        // Cek apakah sudah ada (race condition check)
        $exists = db_one("SELECT id FROM services WHERE service_number = ?", [$candidate]);
        if (!$exists) return $candidate;
    }

    // Fallback: tambahkan random suffix
    return $prefix . str_pad(rand(100, 999), 3, '0', STR_PAD_LEFT) . '-' . substr(uniqid(), -3);
}

/** Generate nomor penjualan POS unik: POS-YYYYMMDD-XXX */
function generateSaleNumber(string $prefix = 'POS'): string {
    require_once __DIR__ . '/db.php';
    $today = date('Ymd');
    $prefix = strtoupper(trim($prefix)) ?: 'POS';
    $fullPrefix = $prefix . '-' . $today . '-';

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $last = db_one(
            "SELECT sale_number FROM sales_transactions WHERE sale_number LIKE ? ORDER BY id DESC LIMIT 1",
            [$fullPrefix . '%']
        );
        if ($last) {
            $seq = (int) substr($last['sale_number'], -3) + 1 + $attempt;
        } else {
            $seq = 1 + $attempt;
        }
        $candidate = $fullPrefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);

        $exists = db_one("SELECT id FROM sales_transactions WHERE sale_number = ?", [$candidate]);
        if (!$exists) return $candidate;
    }

    return $fullPrefix . str_pad(rand(100, 999), 3, '0', STR_PAD_LEFT) . '-' . substr(uniqid(), -3);
}

/** Generate SKU inventory */
function generateSKU(string $category = '', string $name = ''): string {
    $cat  = strtoupper(substr(preg_replace('/[^a-z]/i', '', $category ?: 'PART'), 0, 3));
    $nm   = strtoupper(substr(preg_replace('/[^a-z]/i', '', $name    ?: ''), 0, 4));
    $rand = strtoupper(substr(uniqid(), -4));
    return trim("{$cat}-{$nm}-{$rand}", '-');
}

/** Sanitasi input untuk mencegah XSS */
function sanitize(string $input): string {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/** Sanitasi input tapi boleh beberapa tag HTML tertentu */
function sanitizeKeepBr(string $input): string {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// ── File & Image ──────────────────────────────────────────────────────────────

/**
 * Handle upload gambar, resize jika terlalu besar
 * @return string|false Path relatif dari root proyec, atau false jika gagal
 */
function handleImageUpload(array $file, string $subdir): string|false {
    if (($file['error'] ?? null)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
        $file['size'] > MAX_UPLOAD_SIZE) return false;
    $image=@getimagesize($file['tmp_name']);
    $ext=match($image['mime'] ?? '') {
        'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>null,
    };
    if (!$ext || $image[0]*$image[1]>25000000) return false;
    $dir=UPLOAD_PATH.'/'.$subdir;
    if (!is_dir($dir) && !@mkdir($dir,0755,true) && !is_dir($dir)) return false;
    $filename='img_'.bin2hex(random_bytes(16)).'.'.$ext;
    $dest     = $dir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) return false;

    // Resize jika terlalu besar
    resizeImage($dest, MAX_IMAGE_WIDTH);

    return 'uploads/' . $subdir . '/' . $filename;
}

/** Resize gambar agar max width tidak melebihi batas */
function resizeImage(string $path, int $maxWidth): void {
    if (!function_exists('imagecreatefromjpeg')) return; // GD tidak tersedia

    $info = @getimagesize($path);
    if (!$info || $info[0] <= $maxWidth) return;

    [$origW, $origH, $type] = [$info[0], $info[1], $info[2]];
    $ratio  = $maxWidth / $origW;
    $newW   = $maxWidth;
    $newH   = (int) ($origH * $ratio);

    $src = match ($type) {
        IMAGETYPE_JPEG => imagecreatefromjpeg($path),
        IMAGETYPE_PNG  => imagecreatefrompng($path),
        IMAGETYPE_GIF  => imagecreatefromgif($path),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($path) : null,
        default        => null,
    };
    if (!$src) return;

    $dst = imagecreatetruecolor($newW, $newH);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

    match ($type) {
        IMAGETYPE_JPEG => imagejpeg($dst, $path, 85),
        IMAGETYPE_PNG  => imagepng($dst, $path, 7),
        IMAGETYPE_GIF  => imagegif($dst, $path),
        IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($dst, $path, 85) : null,
        default        => null,
    };
    imagedestroy($src);
    imagedestroy($dst);
}

/** Hapus file upload */
function deleteUploadedFile(string $relativePath): void {
    $full = BASE_PATH . '/' . ltrim($relativePath, '/');
    if (file_exists($full) && is_file($full)) {
        unlink($full);
    }
}

// ── API Response ──────────────────────────────────────────────────────────────

/** Kirim JSON response dan exit */
function jsonResponse(mixed $data, int $code = 200, string $message = ''): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => $code >= 200 && $code < 300,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/** Kirim JSON sukses */
function jsonSuccess(mixed $data = null, string $message = 'Berhasil'): never {
    jsonResponse($data, 200, $message);
}

/** Kirim JSON error */
function jsonError(string $message = 'Terjadi kesalahan', int $code = 400, mixed $data = null): never {
    jsonResponse($data, $code, $message);
}

// ── Audit Trail ───────────────────────────────────────────────────────────────

/** Catat perubahan data ke audit_logs */
function logAudit(string $action, string $table, int $recordId, mixed $oldData = null, mixed $newData = null): void {
    require_once __DIR__ . '/auth.php';
    require_once __DIR__ . '/db.php';
    $user = currentUser();
    if (!$user) return;

    db_insert('audit_logs', [
        'user_id'    => $user['id'],
        'action'     => $action,
        'table_name' => $table,
        'record_id'  => $recordId,
            'old_data'   => $oldData ? json_encode(serviskuAuditFields($oldData), JSON_UNESCAPED_UNICODE) : null,
            'new_data'   => $newData ? json_encode(serviskuAuditFields($newData), JSON_UNESCAPED_UNICODE) : null,
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
    ]);
}

// ── Status Labels & Colors ────────────────────────────────────────────────────

function getStatusLabel(string $status): string {
    return match ($status) {
        'antrian'       => 'Antrian',
        'dicek'         => 'Sedang Dicek',
        'menunggu_part' => 'Menunggu Part',
        'dikerjakan'    => 'Dikerjakan',
        'selesai'       => 'Selesai',
        'siap_diambil'  => 'Siap Diambil',
        'diambil'       => 'Sudah Diambil',
        'batal'         => 'Dibatalkan',
        default         => ucfirst($status),
    };
}

function getStatusColor(string $status): string {
    return match ($status) {
        'antrian'       => 'warning',
        'dicek'         => 'info',
        'menunggu_part' => 'secondary',
        'dikerjakan'    => 'primary',
        'selesai'       => 'success',
        'siap_diambil'  => 'success',
        'diambil'       => 'dark',
        'batal'         => 'danger',
        default         => 'secondary',
    };
}

function getPriorityLabel(string $priority): string {
    return match ($priority) {
        'urgent' => 'Urgent',
        'normal' => 'Normal',
        'low'    => 'Rendah',
        default  => ucfirst($priority),
    };
}

function getPaymentStatusLabel(string $status): string {
    return match ($status) {
        'belum_bayar' => 'Belum Bayar',
        'dp'          => 'DP / Cicil',
        'dikembalikan' => 'DP dikembalikan',
        'lunas'       => 'Lunas',
        default       => ucfirst($status),
    };
}

function getRoleLabel(string $role): string {
    return match ($role) {
        'admin'   => 'Admin / Owner',
        'kasir'   => 'Kasir',
        'teknisi' => 'Teknisi',
        default   => ucfirst($role),
    };
}

// ── Misc Utilities ────────────────────────────────────────────────────────────

/** Cek apakah garansi masih berlaku */
function isWarrantyValid(string $warrantyUntil): bool {
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $warrantyUntil);
    return $end && $end->format('Y-m-d') === $warrantyUntil && $warrantyUntil >= date('Y-m-d');
}

/** Cek apakah barang sudah melewati batas waktu pengambilan */
function isAbandoned(string $createdAt): bool {
    $days = (int) get_setting('abandoned_days', '90');
    return daysDiff($createdAt) >= $days;
}

/** Truncate teks panjang */
function truncate(string $text, int $maxLen = 60): string {
    if (function_exists('mb_strlen')) {
        if (mb_strlen($text) <= $maxLen) return $text;
        return mb_substr($text, 0, $maxLen) . '…';
    }
    if (strlen($text) <= $maxLen) return $text;
    return substr($text, 0, $maxLen) . '…';
}

// ── Notification Helper ───────────────────────────────────────────────────────

/** Kirim notifikasi internal ke user */
function notify(int $userId, string $type, string $title, string $message = '', string $link = ''): int {
    return db_insert('notifications', [
        'user_id' => $userId,
        'type'    => $type,
        'title'   => $title,
        'message' => $message ?: null,
        'link'    => $link ?: null,
    ]);
}

/** Kirim notifikasi ke semua user dengan role tertentu */
function notifyRole(string|array $roles, string $type, string $title, string $message = '', string $link = ''): void {
    $roles = (array) $roles;
    $placeholders = implode(',', array_fill(0, count($roles), '?'));
    $users = db_query(
        "SELECT id FROM users WHERE role IN ({$placeholders}) AND is_active = 1",
        $roles
    );
    foreach ($users as $u) {
        notify($u['id'], $type, $title, $message, $link);
    }
}

/** Pagination helper – kembalikan array info paginasi */
function paginate(int $total, int $page, int $perPage = 20): array {
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page       = max(1, min($page, $totalPages));
    $offset     = ($page - 1) * $perPage;
    return [
        'total'       => $total,
        'per_page'    => $perPage,
        'current'     => $page,
        'total_pages' => $totalPages,
        'offset'      => $offset,
        'has_prev'    => $page > 1,
        'has_next'    => $page < $totalPages,
    ];
}
