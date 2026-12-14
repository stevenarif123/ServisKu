<?php
// =============================================================================
// ServisKu - Authentication & Session Management
// =============================================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

// ── Core Auth Functions ───────────────────────────────────────────────────────

/**
 * Coba login dengan username & password
 * @return array|false Data user jika sukses, false jika gagal
 */
function login(string $username, string $password): array|false {
    $user = db_one(
        "SELECT * FROM users WHERE username = ? AND is_active = 1",
        [trim($username)]
    );
    if (!$user) return false;
    if (!password_verify($password, $user['password'])) return false;

    // Simpan ke session (jangan simpan password)
    $_SESSION['user_id']   = $user['id'];
    $_SESSION['username']  = $user['username'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role']      = $user['role'];
    $_SESSION['login_at']  = time();
    $_SESSION['must_change_password'] = (int)($user['must_change_password'] ?? 0);

    // Regenerate session ID untuk keamanan
    session_regenerate_id(true);

    return $user;
}

/** Logout dan hancurkan session */
function logout(): void {
    $user = currentUser();
    if ($user) {
        // Catat ke audit log
        require_once __DIR__ . '/helpers.php';
        logAudit('logout', 'users', $user['id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

/** Cek apakah pengguna sudah login */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/** Ambil data user yang sedang login (dari session + DB) */
function currentUser(): ?array {
    static $cache = null;
    if (!isLoggedIn()) return null;
    if ($cache !== null) return $cache;
    $cache = db_one("SELECT * FROM users WHERE id = ? AND is_active = 1", [$_SESSION['user_id']]);
    return $cache;
}

/** Ambil role user yang sedang login */
function currentRole(): string {
    return $_SESSION['role'] ?? '';
}

/**
 * Pastikan user sudah login; redirect ke login jika belum
 * Gunakan di awal setiap halaman yang butuh autentikasi
 */
function requireAuth(): void {
    if (isLoggedIn()) {
        require_once __DIR__ . '/db.php';
        require_once __DIR__ . '/request-policy.php';
        $active = db_one(
            'SELECT id, is_active, role, must_change_password FROM users WHERE id = ?',
            [(int)$_SESSION['user_id']]
        );
        ServisKuPolicy::refreshSession($_SESSION, $active);
    }
    if (!isLoggedIn()) {
        $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '');
        header("Location: " . BASE_URL . "/login.php?redirect={$redirect}");
        exit;
    }

    // Force password change jika diperlukan
    if (!empty($_SESSION['must_change_password'])) {
        $currentUri = $_SERVER['REQUEST_URI'] ?? '';
        // Izinkan akses ke API change_password dan halaman pengaturan
        $isAllowed = ServisKuPolicy::allowDuringReset(
            $currentUri,
            $_SERVER['REQUEST_METHOD'] ?? '',
            $_GET['action'] ?? null
        );
        if (!$isAllowed) {
            header("Location: " . BASE_URL . "/pengaturan.php?force_change_password=1");
            exit;
        }
    }
}

/**
 * Pastikan user punya role tertentu
 * @param string|array $roles Role atau array of roles yang diizinkan
 */
function requireRole(string|array $roles): void {
    requireAuth();
    $roles = (array) $roles;
    if (!in_array(currentRole(), $roles)) {
        // Akses ditolak
        http_response_code(403);
        include BASE_PATH . '/templates/403.php';
        exit;
    }
}

/** Cek apakah user punya role tertentu (tanpa redirect) */
function hasRole(string|array $roles): bool {
    if (!isLoggedIn()) return false;
    return in_array(currentRole(), (array) $roles);
}

/** Cek apakah user adalah admin */
function isAdmin(): bool { return hasRole('admin'); }

/** Cek apakah user adalah kasir atau admin */
function isKasir(): bool { return hasRole(['admin', 'kasir']); }

/** Cek apakah user adalah teknisi */
function isTeknisi(): bool { return hasRole(['admin', 'teknisi']); }

// ── Password Management ───────────────────────────────────────────────────────

/** Hash password baru */
function hashPassword(string $password): string {
    return password_hash($password, PASSWORD_DEFAULT);
}

/** Validasi kekuatan password (min 6 karakter) */
function validatePassword(string $password): bool {
    return strlen($password) >= 6;
}

/** Ganti password user */
function changePassword(int $userId, string $newPassword): bool {
    if (!validatePassword($newPassword)) return false;
    $hashed = hashPassword($newPassword);
    $rows   = db_exec(
        "UPDATE users SET password = ?, updated_at = datetime('now','localtime') WHERE id = ?",
        [$hashed, $userId]
    );
    return $rows > 0;
}
