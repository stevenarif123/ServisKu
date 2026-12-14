<?php
// =============================================================================
// ServisKu - Cron: Cleanup Draft Transaksi Retail yang Abandoned
// Jalankan harian: php cron/cleanup-drafts.php
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';

require_once BASE_PATH.'/includes/health.php';
ShopHealth::start('cleanup');
$cutoff = 24; // jam

// Hapus draft kosong (tanpa item) yang lebih dari X jam
$deletedEmpty = db_exec(
    "DELETE FROM sales_transactions
     WHERE status = 'draft'
       AND id NOT IN (SELECT DISTINCT sale_id FROM sales_items)
       AND created_at < datetime('now', 'localtime', '-{$cutoff} hours')"
);

// Hapus draft dengan item yang lebih dari 7 hari (abandoned cart)
$abandonedDrafts = db_query(
    "SELECT id FROM sales_transactions
     WHERE status = 'draft'
       AND created_at < datetime('now', 'localtime', '-7 days')"
);

$deletedAbandoned = 0;
foreach ($abandonedDrafts as $draft) {
    db_delete('sales_items', 'sale_id = ?', [$draft['id']]);
    db_delete('sales_transactions', 'id = ?', [$draft['id']]);
    $deletedAbandoned++;
}

ShopHealth::job('cleanup','ok');
$timestamp = date('Y-m-d H:i:s');
echo "[{$timestamp}] Cleanup selesai: {$deletedEmpty} draft kosong dihapus, {$deletedAbandoned} draft abandoned dihapus.\n";
