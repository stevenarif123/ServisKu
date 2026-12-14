<?php
// =============================================================================
// ServisKu - API: Users CRUD
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── Self-service: Ganti password sendiri (semua role) ─────────────────────────
if ($action === 'change_password') {
    requireAuth();
    if ($method !== 'POST') jsonError('Method tidak diizinkan', 405);

    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $currentPw = $data['current_password'] ?? '';
    $newPw     = $data['new_password'] ?? '';
    $confirmPw = $data['confirm_password'] ?? '';

    if (empty($currentPw)) jsonError('Password lama wajib diisi');
    if (strlen($newPw) < 6) jsonError('Password baru minimal 6 karakter');
    if ($newPw !== $confirmPw) jsonError('Konfirmasi password tidak cocok');

    $user = currentUser();
    $dbUser = db_one("SELECT id, password FROM users WHERE id = ?", [$user['id']]);
    if (!$dbUser || !password_verify($currentPw, $dbUser['password'])) {
        jsonError('Password lama salah');
    }

    db_update('users', [
        'password' => password_hash($newPw, PASSWORD_DEFAULT),
        'must_change_password' => 0,
    ], 'id = ?', [$user['id']]);

    // Pembaruan DB berhasil. Hentikan pengalihan wajib pada sesi ini.
    $_SESSION['must_change_password'] = 0;
    logAudit('change_password', 'users', $user['id']);
    jsonSuccess(null, 'Password berhasil diubah');
}

// ── Admin: Reset password user lain ───────────────────────────────────────────
if ($action === 'reset_password') {
    requireRole(['admin']);
    if ($method !== 'POST') jsonError('Method tidak diizinkan', 405);

    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $userId = (int)($data['user_id'] ?? 0);
    $newPw  = $data['new_password'] ?? '';

    if (!$userId) jsonError('user_id wajib diisi');
    if (strlen($newPw) < 6) jsonError('Password baru minimal 6 karakter');

    $target = db_one("SELECT id, username FROM users WHERE id = ?", [$userId]);
    if (!$target) jsonError('User tidak ditemukan', 404);

    db_update('users', [
        'password' => password_hash($newPw, PASSWORD_DEFAULT),
        'must_change_password' => 1,
    ], 'id = ?', [$userId]);

    logAudit('reset_password', 'users', $userId);
    jsonSuccess(null, "Password user '{$target['username']}' berhasil direset. User akan diminta ganti password saat login berikutnya.");
}

// ── Semua endpoint di bawah ini butuh role admin ──────────────────────────────
requireRole(['admin']);

if ($method === 'GET') {
    $rows = db_query("SELECT id, username, full_name, role, phone, is_active, created_at FROM users ORDER BY role, full_name");
    jsonSuccess($rows);
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $un  = trim($data['username']  ?? '');
    $fn  = trim($data['full_name'] ?? '');
    $pw  = $data['password'] ?? '';
    $role= $data['role'] ?? 'teknisi';

    if (empty($un) || empty($fn)) jsonError('Username dan nama wajib diisi');
    if (strlen($pw) < 6) jsonError('Password minimal 6 karakter');
    if (!in_array($role, ['admin','kasir','teknisi'])) jsonError('Role tidak valid');

    $exists = db_one("SELECT id FROM users WHERE username = ?", [$un]);
    if ($exists) jsonError("Username '{$un}' sudah digunakan");

    $id = db_insert('users', [
        'username'  => $un,
        'password'  => password_hash($pw, PASSWORD_DEFAULT),
        'full_name' => $fn,
        'role'      => $role,
        'phone'     => trim($data['phone'] ?? ''),
        'is_active' => 1,
        'must_change_password' => 1,
    ]);
    logAudit('create', 'users', $id, null, ['username' => $un, 'role' => $role]);
    jsonSuccess(['id' => $id], "User '{$fn}' berhasil ditambahkan. User akan diminta ganti password saat login pertama.");
}

if ($method === 'PUT') {
    $id   = (int) ($_GET['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $old  = db_one("SELECT * FROM users WHERE id = ?", [$id]);
    if (!$old) jsonError('User tidak ditemukan', 404);

    $update = [];
    if (isset($data['full_name']) && trim($data['full_name'])) $update['full_name'] = trim($data['full_name']);
    if (isset($data['username'])  && trim($data['username']))  $update['username']  = trim($data['username']);
    if (isset($data['role'])) {
        if (!in_array($data['role'], ['admin', 'kasir', 'teknisi'], true)) {
            jsonError('Role tidak valid');
        }
        $update['role'] = $data['role'];
    }
    if (isset($data['phone']))     $update['phone']     = trim($data['phone']);
    if (isset($data['is_active'])) $update['is_active'] = (int)$data['is_active'];

    if (!empty($data['password']) && strlen($data['password']) >= 6) {
        $update['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        $update['must_change_password'] = 1;
    }

    if (empty($update)) jsonError('Tidak ada data yang diubah');

    // Cek username unik jika diubah
    if (isset($update['username']) && $update['username'] !== $old['username']) {
        $exists = db_one("SELECT id FROM users WHERE username = ? AND id != ?", [$update['username'], $id]);
        if ($exists) jsonError("Username '{$update['username']}' sudah digunakan");
    }

    db_update('users', $update, 'id = ?', [$id]);
    logAudit('update', 'users', $id, $old, $update);
    jsonSuccess(null, 'User berhasil diperbarui');
}

jsonError('Method tidak diizinkan', 405);
