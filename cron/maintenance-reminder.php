<?php
// =============================================================================
// ServisKu - Cron: Maintenance Reminder
// Jalankan: php cron/maintenance-reminder.php
// Cron schedule: 0 8 * * * (setiap jam 8 pagi)
// =============================================================================
define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-helper.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

echo "[ServisKu] Maintenance Reminder - " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('-', 50) . "\n";

$customers = getMaintenanceDueCustomers();

if (empty($customers)) {
    echo "[INFO] Tidak ada pelanggan yang perlu reminder hari ini.\n";
    exit(0);
}

echo "[INFO] Ditemukan " . count($customers) . " pelanggan yang perlu reminder:\n\n";

// Determine if we should auto-send via gateway
$gatewayEnabled = wa_gateway_enabled();
$autoSend       = get_setting('wa_auto_send', '1') === '1';
$canAutoSend    = $gatewayEnabled && $autoSend;

// Check gateway status once if auto-send is possible
$gatewayConnected = false;
if ($canAutoSend) {
    $status = wa_gateway_status();
    $gatewayConnected = $status && ($status['state'] ?? '') === 'connected';
    if ($gatewayConnected) {
        echo "[INFO] WA Gateway connected - pesan akan dikirim otomatis.\n\n";
    } else {
        echo "[WARN] WA Gateway tidak connected - fallback ke wa.me link.\n\n";
    }
}

$sentCount   = 0;
$failedCount = 0;

foreach ($customers as $c) {
    $waLink = $c['wa_link'] ?? null;
    echo "  • {$c['name']} ({$c['phone']}) — {$c['days_ago']} hari lalu\n";

    if (!$waLink) {
        echo "    [SKIP] Template reminder tidak aktif atau nomor kosong.\n";
        continue;
    }

    // If gateway connected and auto-send enabled, send via gateway
    if ($canAutoSend && $gatewayConnected) {
        // Build the reminder message (same logic as getMaintenanceDueCustomers)
        $message = buildMaintenanceReminderMessage($c);

        if ($message) {
            $result = wa_gateway_send_text($c['phone'], $message);

            if ($result && isset($result['status'])) {
                // Log to communication_logs with status 'queued'
                logCronCommunication(
                    (int)$c['customer_id'],
                    (int)($c['service_id'] ?? 0),
                    'reminder_maintenance',
                    $message,
                    'queued'
                );
                echo "    [SENT] Pesan dikirim via WA Gateway (queued).\n";
                $sentCount++;
            } else {
                // Gateway send failed - log as failed, show wa.me link as fallback
                logCronCommunication(
                    (int)$c['customer_id'],
                    (int)($c['service_id'] ?? 0),
                    'reminder_maintenance',
                    $message,
                    'failed',
                    'gateway_send_error'
                );
                echo "    [FAIL] Gagal kirim via gateway. Fallback link: {$waLink}\n";
                $failedCount++;
            }
        } else {
            echo "    Link WA: {$waLink}\n";
        }
    } else {
        // Fallback: show wa.me link (existing behavior)
        // Log as 'generated' for tracking
        $message = buildMaintenanceReminderMessage($c);
        if ($message) {
            logCronCommunication(
                (int)$c['customer_id'],
                (int)($c['service_id'] ?? 0),
                'reminder_maintenance',
                $message,
                'generated'
            );
        }
        echo "    Link WA: {$waLink}\n";
    }
}

echo "\n" . str_repeat('-', 50) . "\n";
if ($canAutoSend && $gatewayConnected) {
    echo "[DONE] Selesai. Terkirim: {$sentCount}, Gagal: {$failedCount}\n";
} else {
    echo "[INFO] Buka link WA di atas dari browser untuk kirim pesan reminder.\n";
}
echo "[DONE] Selesai.\n";
exit(0);

// =============================================================================
// Helper functions for cron context (no user session)
// =============================================================================

/**
 * Build maintenance reminder message from customer data
 * Replicates the template logic from getMaintenanceDueCustomers()
 */
function buildMaintenanceReminderMessage(array $customer): ?string {
    $template = db_one(
        "SELECT template FROM wa_templates WHERE trigger_event = 'reminder_maintenance' AND is_active = 1"
    );
    if (!$template) return null;

    $shopName = get_setting('shop_name', 'ServisKu');
    $unit     = trim(($customer['device_brand'] ?? '') . ' ' . ($customer['device_model'] ?? ''));
    if (empty($unit)) $unit = $customer['device_type'] ?? 'Perangkat';

    $placeholders = [
        '{nama}' => $customer['name'],
        '{unit}' => $unit,
        '{toko}' => $shopName,
    ];

    return str_replace(array_keys($placeholders), array_values($placeholders), $template['template']);
}

/**
 * Log communication from cron context (no user session available)
 * Directly inserts into communication_logs without requiring currentUser()
 */
function logCronCommunication(int $customerId, int $serviceId, string $type, string $message, string $status = 'generated', ?string $failureReason = null): void {
    if ($customerId <= 0) return;

    $data = [
        'customer_id' => $customerId,
        'service_id'  => $serviceId ?: null,
        'channel'     => 'whatsapp',
        'direction'   => 'outgoing',
        'type'        => $type,
        'message'     => $message ?: null,
        'status'      => $status,
        'user_id'     => 0, // Cron job - no user session (system)
    ];

    if ($failureReason !== null) {
        $data['failure_reason'] = $failureReason;
    }

    db_insert('communication_logs', $data);
}
