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

// Sampai keputusan pemilik, pemicu otomatis hanya menghasilkan tautan.
function sendOrGenerateWALink(array $service,string $event): ?string {
    return generateWALinkForService($service,$event);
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
    if (!db_one("SELECT 1 FROM sqlite_master WHERE name='service_handoffs'")) return [];
    $days=max(1,(int)get_setting('maintenance_reminder_days','180'));
    $cutoff=date('Y-m-d H:i:s',strtotime("-$days days"));
    $template=db_one("SELECT template FROM wa_templates WHERE trigger_event='reminder_maintenance' AND is_active=1");
    if (!$template) return [];
    $rows=db_query("SELECT c.id customer_id,c.name,c.phone,s.id service_id,s.service_number,
            s.device_type,s.device_brand,s.device_model,s.picked_up_at last_completed,h.serial,
            normalized_phone(c.phone) destination
        FROM services s JOIN service_handoffs h ON h.service_id=s.id
        JOIN customers c ON c.id=s.customer_id LEFT JOIN reminder_preferences p ON p.customer_id=c.id
        WHERE s.deleted_at IS NULL AND s.status='diambil' AND h.reminder=1 AND COALESCE(p.enabled,1)=1
          AND TRIM(COALESCE(h.serial,''))<>'' AND normalized_phone(c.phone)<>'' AND s.picked_up_at<=?
          AND NOT EXISTS (SELECT 1 FROM services newer WHERE newer.customer_id=s.customer_id
            AND UPPER(TRIM(newer.serial_number))=UPPER(TRIM(h.serial)) AND newer.deleted_at IS NULL
            AND newer.status<>'batal' AND newer.id<>s.id AND
            (newer.created_at>s.picked_up_at OR newer.picked_up_at>s.picked_up_at OR
             (newer.picked_up_at=s.picked_up_at AND newer.id>s.id) OR
             (newer.status<>'diambil' AND newer.id>s.id)))
        ORDER BY s.picked_up_at,s.id",[$cutoff]);
    $shop=get_setting('shop_name','ServisKu');
    foreach ($rows as &$row) {
        $unit=trim($row['device_brand'].' '.$row['device_model'])?:$row['device_type'];
        $row['message']=strtr($template['template'],['{nama}'=>$row['name'],'{unit}'=>$unit,'{toko}'=>$shop]);
        $row['days_ago']=daysDiff($row['last_completed']);
        $row['period']=substr($row['last_completed'],0,10);
    }
    return $rows;
}

function scheduleMaintenance(): int {
    require_once __DIR__.'/messaging.php';
    db()->beginTransaction();
    try {
        db_exec('UPDATE reminder_events SET period=period WHERE service_id=-1');
        $due=getMaintenanceDueCustomers();
        $created=0;
        $active=[];
        foreach ($due as $row) {
            $service=(int)$row['service_id'];
            $key='maintenance-'.$service.'-'.$row['period'];
            $active[$service]=$row['destination'];
            if (db_one('SELECT 1 FROM reminder_events WHERE service_id=? AND period=?',[$service,$row['period']])) continue;
            $id=Messaging::stage($key,$row['destination'],$row['message'],'maintenance',null,$service);
            db_insert('reminder_events',['service_id'=>$service,'period'=>$row['period'],'queue_id'=>$id]);
            $created++;
        }
        foreach (db_query("SELECT id,service_id,phone FROM wa_message_queue WHERE trigger_event='maintenance' AND status='pending'") as $row) {
            if (($active[$row['service_id']]??null)!==$row['phone']) {
                db_exec("UPDATE wa_message_queue SET status='cancelled',updated_at=CURRENT_TIMESTAMP WHERE id=?",[$row['id']]);
            }
        }
        db()->commit();
        return $created;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}
