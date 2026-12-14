<?php
// =============================================================================
// ServisKu - Halaman Login
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

// Jika sudah login, langsung ke dashboard
if (isLoggedIn()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$error    = '';
$redirect = sanitize($_GET['redirect'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = 'Username dan password wajib diisi.';
    } else {
        $user = login($username, $password);
        if ($user) {
            logAudit('login', 'users', $user['id']);
            $dest = !empty($redirect) ? urldecode($redirect) : BASE_URL . '/index.php';
            header('Location: ' . $dest);
            exit;
        } else {
            $error = 'Nama pengguna atau kata sandi salah. Silakan coba lagi.';
        }
    }
}

$shopName = get_setting('shop_name', APP_NAME);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= htmlspecialchars($shopName) ?></title>
    <!-- Fonts API & Material Symbols -->
    <link href="<?= BASE_URL ?>/assets/css/local.css" rel="stylesheet">
    <style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
    

    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛠️</text></svg>">
<link rel="stylesheet" href="<?=BASE_URL?>/assets/css/desk.css?v=<?=filemtime(BASE_PATH.'/assets/css/desk.css')?>">
</head>
<body class="sk-app sk-login bg-surface text-on-surface flex items-center justify-center min-h-screen p-4">
<main class="w-full max-w-md">
    <div class="sk-panel sk-login-box">
        <div class="text-center mb-8">
            <div class="sk-logo"><svg viewBox="0 0 36 36" class="sk-mark" aria-hidden="true"><rect width="36" height="36" fill="#184fbc" rx="10"/><path d="M24 9h-8l-5 5 4 4h6l4 4-5 5h-8" stroke="white" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/><circle cx="25" cy="9" r="2.4" fill="#7ce7cc"/></svg>ServisKu
            </div>
            <h1 class="text-2xl font-bold text-on-surface mb-1"><?= strcasecmp(trim($shopName), 'ServisKu')===0 ? 'Masuk ke akun' : htmlspecialchars($shopName) ?></h1>
            <p class="text-sm text-outline">Gunakan akun petugas toko.</p>
        </div>

        <?php if ($error): ?>
        <div role="alert" class="bg-status-danger-bg border border-status-danger/30 text-status-danger rounded-md p-4 text-sm mb-6 flex items-center gap-2">
            <span aria-hidden="true" class="material-symbols-outlined text-base">warning</span>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
        <?php endif; ?>

        <form method="POST" action="" id="login-form" autocomplete="on">
            <?php if ($redirect): ?>
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
            <?php endif; ?>

            <div class="mb-5">
                <label class="block text-sm font-medium text-on-surface mb-1" for="username">Nama pengguna</label>
                <div class="relative">
                    <span aria-hidden="true" class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[20px] pointer-events-none">person</span>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="w-full pl-10 pr-4 py-2.5 text-sm border border-outline/50 rounded-md bg-surface-container-lowest focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
                        placeholder="Nama pengguna"
                        value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                        required
                        autocomplete="username"
                        autofocus
                    >
                </div>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-medium text-on-surface mb-1" for="password">Kata sandi</label>
                <div class="relative">
                    <span aria-hidden="true" class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[20px] pointer-events-none">lock</span>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="w-full pl-10 pr-10 py-2.5 text-sm border border-outline/50 rounded-md bg-surface-container-lowest focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
                        placeholder="Kata sandi"
                        required
                        autocomplete="current-password"
                    >
                    <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-outline hover:text-on-surface transition-colors flex items-center justify-center" onclick="togglePassword()" id="toggle-pw" aria-label="Tampilkan kata sandi" aria-pressed="false">
                        <span aria-hidden="true" class="material-symbols-outlined text-[20px]">visibility</span>
                    </button>
                </div>
            </div>

            <button type="submit" class="w-full py-3 bg-primary hover:bg-primary-hover text-white text-base font-semibold rounded-md transition-colors" id="btn-login">
                Masuk
            </button>
        </form>

        <div class="text-center mt-8 text-xs text-outline space-y-1">
            <p><?= htmlspecialchars($shopName) ?> v<?= APP_VERSION ?></p>
        </div>
    </div>
</main>

<script>
function togglePassword() {
    const pw  = document.getElementById('password');
    const btn = document.getElementById('toggle-pw').querySelector('.material-symbols-outlined');
    document.getElementById('toggle-pw').setAttribute('aria-pressed', String(pw.type === 'password'));
    if (pw.type === 'password') {
        pw.type = 'text';
        btn.textContent = 'visibility_off';
    } else {
        pw.type = 'password';
        btn.textContent = 'visibility';
    }
}

// Loading state on submit
document.getElementById('login-form').addEventListener('submit', function() {
    const btn = document.getElementById('btn-login');
    btn.textContent = 'Memproses...';
    btn.disabled = true;
});
</script>
</body>
</html>
