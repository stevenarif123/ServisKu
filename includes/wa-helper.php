<?php
// =============================================================================
// ServisKu - WhatsApp Helper (wa.me Click-to-Chat - GRATIS)
// =============================================================================

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

/**
 * Generate wa.me click-to-chat link
 * @param  string $phone   Nomor telepon (format bebas, akan di-normalize)
 * @param  string $message Pesan yang sudah di-format
 * @return string URL wa.me yang bisa dibuka langsung
 */
function generateWALink(string $phone, string $message): string {
    $phone = formatPhoneWA($phone);
    $text  = urlencode($message);
    return "https://wa.me/{$phone}?text={$text}";
}

/**
 * Generate pesan WA dari template berdasarkan trigger event
 * @param  array  $service   Data servis (dari tabel services + customer)
 * @param  string $event     Nama trigger event (misal: 'status_selesai')
 * @return string|null       Pesan yang sudah diisi placeholder, atau null jika template tidak aktif
 */
function generateWAMessage(array $service, string $event): ?string {
    $template = db_one(
        "SELECT template FROM wa_templates WHERE trigger_event = ? AND is_active = 1",
        [$event]
    );
    if (!$template) return null;

    $shopName = get_setting('shop_name', 'ServisKu');
    $unit     = trim(($service['device_brand'] ?? '') . ' ' . ($service['device_model'] ?? ''));
    if (empty($unit)) $unit = $service['device_type'] ?? 'Perangkat';

    $placeholders = [
        '{nama}'      => $service['customer_name'] ?? ($service['name'] ?? '-'),
        '{no_servis}' => $service['service_number'] ?? '-',
        '{unit}'      => $unit,
        '{status}'    => getStatusLabel($service['status'] ?? ''),
        '{toko}'      => $shopName,
    ];

    return str_replace(array_keys($placeholders), array_values($placeholders), $template['template']);
}

/**
 * Generate wa.me link berdasarkan template event untuk satu servis
 * @param  array  $service  Data servis (harus ada: customer phone, service_number, dll)
 * @param  string $event    Trigger event name
 * @return string|null      wa.me URL atau null jika template tidak aktif
 */
function generateWALinkForService(array $service, string $event): ?string {
    $message = generateWAMessage($service, $event);
    if ($message === null) return null;

    $phone = $service['customer_phone'] ?? ($service['phone'] ?? '');
    if (empty($phone)) return null;

    // Log komunikasi otomatis
    logCommunication(
        (int)($service['customer_id'] ?? 0),
        (int)($service['id'] ?? 0),
        $event,
        $message
    );

    return generateWALink($phone, $message);
}

/**
 * Catat komunikasi ke communication_logs
 */
function logCommunication(int $customerId, int $serviceId, string $type, string $message, string $channel = 'whatsapp'): void {
    if ($customerId <= 0) return;

    require_once __DIR__ . '/auth.php';
    $user = currentUser();
    if (!$user) return;

    db_insert('communication_logs', [
        'customer_id' => $customerId,
        'service_id'  => $serviceId ?: null,
        'channel'     => $channel,
        'direction'   => 'outgoing',
        'type'        => $type,
        'message'     => $message ?: null,
        'status'      => 'generated',
        'user_id'     => $user['id'],
    ]);
}

/**
 * Generate wa.me link reminder maintenance untuk pelanggan
 */
function generateMaintenanceReminderLink(array $customer, array $lastService): ?string {
    $template = db_one(
        "SELECT template FROM wa_templates WHERE trigger_event = 'reminder_maintenance' AND is_active = 1"
    );
    if (!$template) return null;

    $shopName = get_setting('shop_name', 'ServisKu');
    $unit     = trim(($lastService['device_brand'] ?? '') . ' ' . ($lastService['device_model'] ?? ''));
    if (empty($unit)) $unit = $lastService['device_type'] ?? 'Perangkat';

    $placeholders = [
        '{nama}' => $customer['name'],
        '{unit}' => $unit,
        '{toko}' => $shopName,
    ];

    $message = str_replace(array_keys($placeholders), array_values($placeholders), $template['template']);
    return generateWALink($customer['phone'], $message);
}

/**
 * Kirim pesan WA via gateway (jika aktif & connected) atau fallback ke wa.me link
 *
 * Decision tree:
 * 1. Generate message dari template → null = return null
 * 2. Ambil phone dari service data → kosong = return null
 * 3. Jika wa_gateway_enabled() DAN wa_auto_send = '1':
 *    a. Cek gateway status
 *    b. Jika state='banned' → log status='failed' + failure_reason='account_banned', fallthrough ke wa.me
 *    c. Jika connected → kirim via gateway, log status='queued', return 'sent'
 *    d. Jika unreachable/not connected → log status='failed' + failure_reason='gateway_unreachable', fallthrough ke wa.me
 * 4. Fallback: log komunikasi dan return generateWALink()
 *
 * @param  array  $service  Data servis (harus ada: customer phone, service_number, dll)
 * @param  string $event    Trigger event name
 * @return string|null      'sent' jika via gateway, wa.me URL jika fallback, null jika template/phone tidak ada
 */
function sendOrGenerateWALink(array $service, string $event): ?string {
    require_once __DIR__ . '/wa-gateway-client.php';

    // 1. Generate message dari template
    $message = generateWAMessage($service, $event);
    if ($message === null) return null;

    // 2. Ambil phone dari service data
    $phone = $service['customer_phone'] ?? ($service['phone'] ?? '');
    if (empty($phone)) return null;

    // 3. Coba kirim via gateway jika aktif dan auto_send enabled
    if (wa_gateway_enabled() && get_setting('wa_auto_send', '1') === '1') {

        // 3a. Cek gateway status
        $status = wa_gateway_status();

        // 3b. Account banned → do NOT attempt to send, log failed, fallthrough ke wa.me
        if ($status && ($status['state'] ?? '') === 'banned') {
            logCommunicationWithStatus(
                (int)($service['customer_id'] ?? 0),
                (int)($service['id'] ?? 0),
                $event,
                $message,
                'failed',
                'account_banned'
            );
            // Fall through to wa.me link fallback below
        }
        // 3c. Gateway connected → kirim via API
        elseif ($status && ($status['state'] ?? '') === 'connected') {
            $result = wa_gateway_send_text($phone, $message);
            if ($result && isset($result['status'])) {
                // Log dengan status queued
                logCommunicationWithStatus(
                    (int)($service['customer_id'] ?? 0),
                    (int)($service['id'] ?? 0),
                    $event,
                    $message,
                    'queued'
                );
                return 'sent';
            }
            // Send call failed (gateway returned unexpected response) → log failed, fallthrough
            logCommunicationWithStatus(
                (int)($service['customer_id'] ?? 0),
                (int)($service['id'] ?? 0),
                $event,
                $message,
                'failed',
                'gateway_unreachable'
            );
        }
        // 3d. Gateway unreachable atau not connected → log failed, fallthrough ke wa.me
        else {
            $failureReason = ($status === null) ? 'gateway_unreachable' : 'gateway_not_connected';
            logCommunicationWithStatus(
                (int)($service['customer_id'] ?? 0),
                (int)($service['id'] ?? 0),
                $event,
                $message,
                'failed',
                $failureReason
            );
        }
    } else {
        // 4. Fallback: log komunikasi biasa
        logCommunication(
            (int)($service['customer_id'] ?? 0),
            (int)($service['id'] ?? 0),
            $event,
            $message
        );
    }

    // Return wa.me link sebagai fallback
    return generateWALink($phone, $message);
}

/**
 * Catat komunikasi ke communication_logs dengan status dan failure_reason tertentu
 *
 * @param int         $customerId    ID pelanggan
 * @param int         $serviceId     ID servis
 * @param string      $type          Tipe event trigger
 * @param string      $message       Isi pesan
 * @param string      $status        Status log (queued, failed, generated, sent)
 * @param string|null $failureReason Alasan gagal (opsional)
 */
function logCommunicationWithStatus(int $customerId, int $serviceId, string $type, string $message, string $status = 'generated', ?string $failureReason = null): void {
    if ($customerId <= 0) return;

    require_once __DIR__ . '/auth.php';
    $user = currentUser();
    if (!$user) return;

    $data = [
        'customer_id'    => $customerId,
        'service_id'     => $serviceId ?: null,
        'channel'        => 'whatsapp',
        'direction'      => 'outgoing',
        'type'           => $type,
        'message'        => $message ?: null,
        'status'         => $status,
        'user_id'        => $user['id'],
    ];

    if ($failureReason !== null) {
        $data['failure_reason'] = $failureReason;
    }

    db_insert('communication_logs', $data);
}

/**
 * Ambil daftar pelanggan yang butuh reminder maintenance
 * @return array List [customer + last_service + wa_link]
 */
function getMaintenanceDueCustomers(): array {
    $days      = (int) get_setting('maintenance_reminder_days', '180');
    $cutoff    = date('Y-m-d', strtotime("-{$days} days"));
    $shopName  = get_setting('shop_name', 'ServisKu');

    $rows = db_query(
        "SELECT
            c.id AS customer_id, c.name, c.phone,
            s.id AS service_id, s.service_number, s.device_type, s.device_brand, s.device_model,
            s.completed_at,
            MAX(s.completed_at) AS last_completed
         FROM customers c
         JOIN services s ON s.customer_id = c.id
         WHERE s.status = 'diambil'
           AND date(s.completed_at) <= ?
         GROUP BY c.id
         HAVING last_completed <= ?
         ORDER BY last_completed ASC",
        [$cutoff, $cutoff]
    );

    foreach ($rows as &$row) {
        $unit = trim(($row['device_brand'] ?? '') . ' ' . ($row['device_model'] ?? ''));
        if (empty($unit)) $unit = $row['device_type'] ?? 'Perangkat';

        $template = db_one("SELECT template FROM wa_templates WHERE trigger_event = 'reminder_maintenance' AND is_active = 1");
        if ($template) {
            $placeholders = ['{nama}' => $row['name'], '{unit}' => $unit, '{toko}' => $shopName];
            $message = str_replace(array_keys($placeholders), array_values($placeholders), $template['template']);
            $row['wa_link'] = generateWALink($row['phone'], $message);
        } else {
            $row['wa_link'] = null;
        }
        $row['days_ago'] = daysDiff($row['last_completed'] ?? $row['completed_at']);
    }

    return $rows;
}
