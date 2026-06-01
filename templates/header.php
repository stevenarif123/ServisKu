<?php
/**
 * ServisKu - Template Header
 * Gunakan: include BASE_PATH . '/templates/header.php';
 * Variabel yang perlu didefinisikan sebelum include:
 * - $pageTitle (string) - Judul halaman
 * - $activePage (string) - Nama halaman aktif untuk sidebar highlight
 */
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/includes/config.php';
}
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/helpers.php';

$pageTitle   = $pageTitle   ?? APP_NAME;
$activePage  = $activePage  ?? '';
$shopName    = get_setting('shop_name', APP_NAME);

// WA Gateway status for header indicator
require_once BASE_PATH . '/includes/wa-gateway-client.php';
$waGatewayEnabled = wa_gateway_enabled();

// Alert counts untuk badge sidebar
$lowStockCount   = count(db_query("SELECT id FROM inventory WHERE stock <= min_stock AND is_active = 1"));
$abandonedCount  = count(db_query(
    "SELECT id FROM services WHERE status NOT IN ('diambil','batal')
     AND deleted_at IS NULL
     AND julianday('now','localtime') - julianday(created_at) >= ?",
    [(int) get_setting('abandoned_days', '90')]
));
$notifCount = $lowStockCount + $abandonedCount;

// Notifikasi internal user
$userNotifCount = 0;
if (function_exists('isLoggedIn') && isLoggedIn()) {
    require_once BASE_PATH . '/includes/auth.php';
    $userNotifCount = (int)(db_one(
        "SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0",
        [$_SESSION['user_id'] ?? 0]
    )['c'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= htmlspecialchars($shopName) ?> - Aplikasi Manajemen Servis">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($pageTitle) ?> — <?= htmlspecialchars($shopName) ?></title>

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
                        "secondary-fixed": "#e1e2e8",
                        "on-secondary-fixed-variant": "#595c61",
                        "tertiary-fixed": "#dbdefe",
                        "surface-dim": "#cfdce3",
                        "primary-fixed-dim": "#b9d7ff",
                        "outline-variant": "#a9b4b9",
                        "surface-bright": "#f7f9fb",
                        "on-primary-fixed-variant": "#395e87",
                        "on-error": "#fff7f6",
                        "on-tertiary": "#faf8ff",
                        "tertiary": "#5a5d78",
                        "surface-container-low": "#f0f4f7",
                        "secondary-container": "#e1e2e8",
                        "inverse-on-surface": "#9a9d9f",
                        "surface-container-lowest": "#ffffff",
                        "on-secondary": "#f7f9ff",
                        "error": "#9f403d",
                        "inverse-surface": "#0b0f10",
                        "on-secondary-fixed": "#3d3f44",
                        "inverse-primary": "#a5c9f8",
                        "on-surface-variant": "#566166",
                        "on-tertiary-fixed": "#383c55",
                        "on-tertiary-container": "#4b4e69",
                        "secondary": "#5c5f64",
                        "surface-variant": "#d9e4ea",
                        "on-primary-fixed": "#194169",
                        "surface": "#f7f9fb",
                        "surface-tint": "#3c608a",
                        "on-primary-container": "#2f547c",
                        "on-primary": "#f5f7ff",
                        "surface-container-high": "#e1e9ee",
                        "on-secondary-container": "#4f5257",
                        "surface-container": "#e8eff3",
                        "secondary-fixed-dim": "#d3d4da",
                        "tertiary-dim": "#4e516c",
                        "surface-container-highest": "#d9e4ea",
                        "tertiary-container": "#dbdefe",
                        "primary": "#3c608a",
                        "primary-container": "#d2e4ff",
                        "secondary-dim": "#505358",
                        "primary-fixed": "#d2e4ff",
                        "background": "#f7f9fb",
                        "primary-dim": "#2f547d",
                        "on-surface": "#2a3439",
                        "on-background": "#2a3439",
                        "tertiary-fixed-dim": "#cdd0ef",
                        "error-dim": "#4e0309",
                        "outline": "#717c82",
                        "on-error-container": "#752121",
                        "error-container": "#fe8983",
                        "on-tertiary-fixed-variant": "#545873",
                        "status-success": "#2e7d32",
                        "status-success-bg": "rgba(46, 125, 50, 0.12)",
                        "status-warning": "#b45309",
                        "status-warning-bg": "rgba(180, 83, 9, 0.12)",
                        "status-danger": "#9f403d",
                        "status-danger-bg": "rgba(159, 64, 61, 0.12)",
                        "status-info": "#3c608a",
                        "status-info-bg": "rgba(60, 96, 138, 0.12)"
                    },
                    "borderRadius": {
                        "DEFAULT": "0.25rem",
                        "lg": "0.5rem",
                        "xl": "0.75rem",
                        "full": "9999px"
                    }
                }
            }
        }
    </script>

    <!-- Global JS Config -->
    <script>
        const BASE_URL = '<?= BASE_URL ?>';
        const WA_GATEWAY_ENABLED = <?= $waGatewayEnabled ? 'true' : 'false' ?>;
    </script>

    <!-- WA Status Indicator Styles -->
    <?php if ($waGatewayEnabled): ?>
    <style>
        @keyframes wa-pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.4; }
        }
        .wa-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
        .wa-dot--connected { background-color: #22c55e; }
        .wa-dot--reconnecting { background-color: #eab308; animation: wa-pulse 1.5s ease-in-out infinite; }
        .wa-dot--disconnected { background-color: #9ca3af; }
        .wa-dot--banned { background-color: #ef4444; position: relative; }
        .wa-dot--banned::after {
            content: '×';
            position: absolute;
            top: -3px;
            left: 1px;
            font-size: 8px;
            font-weight: bold;
            color: #fff;
            line-height: 1;
        }
    </style>
    <?php endif; ?>

    <!-- Legacy CSS (Will be gradually phased out) -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/print.css">

    <!-- Favicon -->
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛠️</text></svg>">
</head>
<body class="bg-surface text-on-surface antialiased font-body overflow-x-hidden">
<div class="flex min-h-screen">
