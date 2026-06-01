<?php
// =============================================================================
// ServisKu - API: Authentication (login/logout)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'logout':
        logout();
        header('Location: ' . BASE_URL . '/login.php');
        exit;

    case 'check':
        // Cek status login (untuk AJAX)
        jsonResponse([
            'logged_in' => isLoggedIn(),
            'user'      => isLoggedIn() ? [
                'id'        => $_SESSION['user_id'],
                'username'  => $_SESSION['username'],
                'full_name' => $_SESSION['full_name'],
                'role'      => $_SESSION['role'],
            ] : null,
        ]);

    default:
        jsonError('Aksi tidak valid', 400);
}
