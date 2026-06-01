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
            $error = 'Username atau password salah. Silakan coba lagi.';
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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    
    <style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
    
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    "colors": {
                        "primary": "#3c608a",
                        "primary-hover": "#2f547d",
                        "surface": "#f7f9fb",
                        "surface-container-lowest": "#ffffff",
                        "on-surface": "#2a3439",
                        "outline": "#717c82",
                        "status-danger": "#9f403d",
                        "status-danger-bg": "#fef2f2"
                    }
                }
            }
        }
    </script>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛠️</text></svg>">
</head>
<body class="bg-surface text-on-surface flex items-center justify-center min-h-screen p-4">
<div class="w-full max-w-md">
    <div class="bg-surface-container-lowest border border-outline/30 rounded-xl p-8 shadow-sm">
        <div class="text-center mb-8">
            <div class="w-16 h-16 bg-surface border border-outline/30 rounded-lg flex items-center justify-center text-3xl mx-auto mb-4">
                🛠️
            </div>
            <h1 class="text-2xl font-bold text-on-surface mb-1"><?= htmlspecialchars($shopName) ?></h1>
            <p class="text-sm text-outline">Masuk ke sistem manajemen servis</p>
        </div>

        <?php if ($error): ?>
        <div class="bg-status-danger-bg border border-status-danger/30 text-status-danger rounded-md p-4 text-sm mb-6 flex items-center gap-2">
            <span class="material-symbols-outlined text-base">warning</span>
            <span><?= htmlspecialchars($error) ?></span>
        </div>
        <?php endif; ?>

        <form method="POST" action="" id="login-form" autocomplete="on">
            <?php if ($redirect): ?>
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
            <?php endif; ?>

            <div class="mb-5">
                <label class="block text-sm font-medium text-on-surface mb-1" for="username">Username</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[20px] pointer-events-none">person</span>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="w-full pl-10 pr-4 py-2.5 text-sm border border-outline/50 rounded-md bg-surface-container-lowest focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
                        placeholder="Masukkan username"
                        value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                        required
                        autocomplete="username"
                        autofocus
                    >
                </div>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-medium text-on-surface mb-1" for="password">Password</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[20px] pointer-events-none">lock</span>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="w-full pl-10 pr-10 py-2.5 text-sm border border-outline/50 rounded-md bg-surface-container-lowest focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
                        placeholder="Masukkan password"
                        required
                        autocomplete="current-password"
                    >
                    <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-outline hover:text-on-surface transition-colors flex items-center justify-center" onclick="togglePassword()" id="toggle-pw" title="Tampilkan password">
                        <span class="material-symbols-outlined text-[20px]">visibility</span>
                    </button>
                </div>
            </div>

            <button type="submit" class="w-full py-3 bg-primary hover:bg-primary-hover text-white text-base font-semibold rounded-md transition-colors" id="btn-login">
                Masuk ke Sistem &rarr;
            </button>
        </form>

        <div class="text-center mt-8 text-xs text-outline space-y-1">
            <p><?= htmlspecialchars($shopName) ?> v<?= APP_VERSION ?></p>
            <p class="opacity-80">Login default: <strong>admin / admin123</strong></p>
        </div>
    </div>
</div>

<script>
function togglePassword() {
    const pw  = document.getElementById('password');
    const btn = document.getElementById('toggle-pw').querySelector('.material-symbols-outlined');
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
