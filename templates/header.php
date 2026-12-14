<?php
/**
 * ServisKu - Template Header
 * Gunakan: include BASE_PATH . '/templates/header.php';
 * Variabel yang perlu didefinisikan sebelum include:
 * - $pageTitle (string) - Judul halaman
 * - $activePage (string) - Nama halaman aktif untuk sidebar highlight
 */
// Server bawaan PHP di Windows kadang memotong halaman ketika mengirim potongan HTML besar.
// Kumpulkan HTML dan kompres bila didukung. API, unduhan dan server produksi tetap memakai alur biasa.
if (PHP_SAPI === 'cli-server' && PHP_OS_FAMILY === 'Windows') {
    $compressPage = function_exists('ob_gzhandler') && !ini_get('zlib.output_compression') && !headers_sent();
    ob_start($compressPage ? 'ob_gzhandler' : null);
}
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
require_once BASE_PATH.'/includes/service-workflow.php';
$abandonedCount=count(ServiceWorkflow::waiting((int)get_setting('abandoned_days','90')));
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
    <link href="<?= BASE_URL ?>/assets/css/local.css" rel="stylesheet">
    <style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
    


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
    <link rel="stylesheet" href="<?=BASE_URL?>/assets/css/operations.css">
    <script defer src="<?=BASE_URL?>/assets/js/operations.js"></script>
    <link rel="stylesheet" href="<?=BASE_URL?>/assets/css/desk.css?v=<?=filemtime(BASE_PATH.'/assets/css/desk.css')?>">
    <script defer src="<?=BASE_URL?>/assets/js/desk.js?v=<?=filemtime(BASE_PATH.'/assets/js/desk.js')?>"></script>
</head>
<body data-page="<?=htmlspecialchars(basename($_SERVER['SCRIPT_NAME'],'.php'))?>" class="sk-app bg-surface text-on-surface antialiased font-body overflow-x-hidden">
<div class="flex min-h-screen">
