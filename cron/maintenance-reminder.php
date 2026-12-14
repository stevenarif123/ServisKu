<?php
// =============================================================================
// ServisKu - Cron: Maintenance Reminder
// Jalankan: php cron/maintenance-reminder.php
// Cron schedule: 0 8 * * * (setiap jam 8 pagi)
// =============================================================================
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }
define('BASE_PATH',dirname(__DIR__));
foreach (['config','db','helpers','wa-helper'] as $file) require_once BASE_PATH."/includes/$file.php";
try {
    require_once BASE_PATH.'/includes/health.php';
    ShopHealth::start('maintenance');
    $count=scheduleMaintenance();
    ShopHealth::job('maintenance','ok');
    echo "Pengingat baru untuk tinjauan manual $count. Pengiriman otomatis ditahan.\n";
} catch (Throwable $e) {
    fwrite(STDERR,"Pengingat gagal. Periksa skema dan penyimpanan.\n");
    exit(1);
}
