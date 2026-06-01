<?php
// =============================================================================
// ServisKu - API: Notifications (Notifikasi Internal)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$user   = currentUser();

// ── GET: Ambil notifikasi user ────────────────────────────────────────────────
if ($method === 'GET') {
    if ($action === 'count') {
        $count = db_one(
            "SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0",
            [$user['id']]
        )['c'];
        jsonSuccess(['unread' => (int)$count]);
    }

    $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
    $rows = db_query(
        "SELECT id, type, title, message, link, is_read, created_at
         FROM notifications
         WHERE user_id = ?
         ORDER BY created_at DESC
         LIMIT ?",
        [$user['id'], $limit]
    );
    jsonSuccess($rows);
}

// ── POST: Tandai dibaca / kirim notifikasi ────────────────────────────────────
if ($method === 'POST') {
    if ($action === 'read') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id) {
            db_exec(
                "UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?",
                [$id, $user['id']]
            );
        }
        jsonSuccess(null, 'Notifikasi ditandai dibaca');
    }

    if ($action === 'read_all') {
        db_exec(
            "UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0",
            [$user['id']]
        );
        jsonSuccess(null, 'Semua notifikasi ditandai dibaca');
    }

    // Admin/kasir: kirim notifikasi ke user tertentu
    if ($action === 'send') {
        requireRole(['admin', 'kasir']);
        $data    = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $targetId = (int)($data['user_id'] ?? 0);
        $title    = trim($data['title'] ?? '');
        $message  = trim($data['message'] ?? '');
        $link     = trim($data['link'] ?? '');
        $type     = trim($data['type'] ?? 'info');

        if (!$targetId) jsonError('user_id wajib diisi');
        if (empty($title)) jsonError('Judul notifikasi wajib diisi');

        $target = db_one("SELECT id FROM users WHERE id = ? AND is_active = 1", [$targetId]);
        if (!$target) jsonError('User tidak ditemukan', 404);

        $id = db_insert('notifications', [
            'user_id'  => $targetId,
            'type'     => $type,
            'title'    => $title,
            'message'  => $message ?: null,
            'link'     => $link ?: null,
        ]);
        jsonSuccess(['id' => $id], 'Notifikasi terkirim');
    }

    jsonError('Action tidak valid', 400);
}

// ── DELETE: Hapus notifikasi ──────────────────────────────────────────────────
if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        db_exec("DELETE FROM notifications WHERE id = ? AND user_id = ?", [$id, $user['id']]);
    }
    jsonSuccess(null, 'Notifikasi dihapus');
}

jsonError('Method tidak diizinkan', 405);
