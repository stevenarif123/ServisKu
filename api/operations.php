<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));
foreach (['config','db','auth','helpers','checkout'] as $include) require_once BASE_PATH."/includes/$include.php";
requireRole(['admin','kasir']);
if ($_SERVER['REQUEST_METHOD']!=='POST') jsonError('Gunakan POST.',405);
$action=$_GET['action']??'';
$data=json_decode(file_get_contents('php://input'),true)??$_POST;
$actor=currentUser()['id'];
function field(array $data,string $key,bool $required=true): string {
    $value=trim($data[$key]??'');
    if (($required && $value==='') || strlen($value)>500) throw new DomainException('Lengkapi catatan, maksimal 500 karakter.');
    return $value;
}
if ($action==='claim') {
    Checkout::run('warranty.claim',$data,static function () use ($actor,$data) {
        $id=Checkout::amount($data['service_id']??null);
        $ticket=db_one("SELECT CASE WHEN h.service_id IS NULL THEN s.serial_number ELSE h.serial END sn,
            CASE WHEN h.service_id IS NULL THEN s.warranty_until ELSE h.warranty_until END expiry
            FROM services s LEFT JOIN service_handoffs h ON h.service_id=s.id
            WHERE s.id=? AND s.status='diambil' AND s.deleted_at IS NULL",[$id]);
        if (!$ticket) throw new DomainException('Tiket tidak dapat diklaim.');
        $sn=field($data,'presented_serial');
        $review=[];
        if (!isWarrantyValid($ticket['expiry']??'')) $review[]='Di luar masa garansi';
        if (!trim($ticket['sn']??'') || strcasecmp(trim($ticket['sn']),$sn)!==0) $review[]='Periksa SN';
        $claim=db_insert('warranty_claims',['service_id'=>$id,'original_serial'=>$ticket['sn'],'presented_serial'=>$sn,
            'reason'=>field($data,'reason'),'submitted_by'=>$actor,'review'=>implode(' · ',$review)?:'Sesuai']);
        logAudit('create','warranty_claims',$claim,null,['service_id'=>$id]);
        return [['id'=>$claim],'Menunggu keputusan admin.'];
    });
}
if ($action==='decide_claim') {
    if (!isAdmin()) jsonError('Memerlukan admin.',403);
    Checkout::run('warranty.decide',$data,static function () use ($actor,$data) {
        $decision=field($data,'decision');
        $id=Checkout::amount($data['claim_id']??null);
        if (!in_array($decision,['approved','rejected'],true)
            || !db_exec("UPDATE warranty_claims SET decision=?,decided_by=?,decided_at=CURRENT_TIMESTAMP,note=?,cost=?,replacement_serial=?
                WHERE id=? AND decision='pending' AND service_id IN (SELECT id FROM services WHERE deleted_at IS NULL)",
                [$decision,$actor,field($data,'note'),Checkout::amount($data['cost']??null),field($data,'replacement_serial',false),$id])) {
            throw new DomainException('Klaim tidak tersedia atau telah diputuskan.');
        }
        logAudit('update','warranty_claims',$id,null,['decision'=>$decision]);
        return [['id'=>$id],'Keputusan tersimpan.'];
    });
}
if (in_array($action,['open_shift','close_shift','review_shift'],true)) {
    require_once BASE_PATH.'/includes/shifts.php';
    Checkout::run('cash.'.$action,$data,static fn()=>CashShift::save($action,$data,$actor));
}
if ($action==='preference') {
    Checkout::run('wa.preference',$data,static function () use ($actor,$data) {
        $customer=Checkout::amount($data['customer_id']??null);
        $value=Checkout::amount($data['enabled']??null);
        if ($value>1 || !db_one('SELECT 1 FROM customers WHERE id=?',[$customer])) throw new DomainException('Periksa pelanggan.');
        db_exec('INSERT INTO reminder_preferences(customer_id,enabled,actor_id) VALUES(?,?,?)
            ON CONFLICT(customer_id) DO UPDATE SET enabled=excluded.enabled,actor_id=excluded.actor_id,updated_at=CURRENT_TIMESTAMP',
            [$customer,$value,$actor]);
        if (!$value) db_exec("UPDATE wa_message_queue SET status='cancelled',updated_at=CURRENT_TIMESTAMP
            WHERE status='pending' AND trigger_event='maintenance' AND service_id IN (SELECT id FROM services WHERE customer_id=?)",[$customer]);
        $evidence=field($data,'note');
        logAudit('preference','customers',$customer,null,['is_active'=>$value]);
        return [['enabled'=>$value,'evidence'=>$evidence],'Pilihan pelanggan disimpan.'];
    });
}
if ($action==='schedule') {
    require_once BASE_PATH.'/includes/wa-helper.php';
    jsonSuccess(['count'=>scheduleMaintenance()],'Daftar pengingat diperbarui.');
}
if ($action==='refresh') {
    require_once BASE_PATH.'/includes/messaging.php';
    if (!wa_gateway_enabled()) jsonError('Gateway tidak aktif.',409);
    $id=(int)($data['queue_id']??0);
    $item=db_one('SELECT client_message_id FROM wa_message_queue WHERE id=?',[$id]);
    if (!$item) jsonError('Antrean tidak tersedia.',404);
    $result=wa_gateway_message_status($item['client_message_id']);
    jsonSuccess(['status'=>Messaging::reconcile($id,$result)],'Status diperiksa.');
}
if ($action==='manual') {
    require_once BASE_PATH.'/includes/wa-helper.php';
    scheduleMaintenance();
    Checkout::run('wa.manual',$data,static function () use ($actor,$data) {
        $id=Checkout::amount($data['queue_id']??null);
        if (!db_exec("UPDATE wa_message_queue SET status='manual',sent_at=CURRENT_TIMESTAMP,updated_at=CURRENT_TIMESTAMP
            WHERE id=? AND status IN ('pending','failed')",[$id])) throw new DomainException('Status berubah. Periksa antrean sebelum mengirim.');
        $evidence=field($data,'note');
        logAudit('manual','wa_message_queue',$id,null,['user_id'=>$actor,'status'=>'manual']);
        return [['id'=>$id,'evidence'=>$evidence],'Kiriman manual dikonfirmasi.'];
    });
}
jsonError('Tindakan tidak dikenal.',404);
