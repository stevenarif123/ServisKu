<?php
declare(strict_types=1);
require_once __DIR__.'/wa-gateway-client.php';

final class Messaging {
    // JID e164 sudah menyertakan kode negara. Jangan menebak identitas dari angka di belakang.
    public static function address(string $jid): string {
        if (!preg_match('/^([1-9][0-9]{8,14})(?:@(?:c\.us|s\.whatsapp\.net))?$/D',$jid,$m)) {
            throw new DomainException('Nomor lengkap tidak valid.');
        }
        return $m[1];
    }
    public static function contact(string $phone): ?int {
        $matches=db_query('SELECT id FROM customers WHERE normalized_phone(phone)=? LIMIT 2',[$phone]);
        return count($matches)===1?(int)$matches[0]['id']:null;
    }
    public static function inbound(array $event): array {
        $phone=self::address($event['from']??'');
        $provider=trim($event['id']??'');
        $time=filter_var($event['timestamp']??time(),FILTER_VALIDATE_INT);
        if (!empty($event['fromMe']) || !$time || $time<0 || $time>253402300799 || !$provider || strlen($provider)>250) {
            throw new DomainException('Identitas atau waktu pesan tidak valid.');
        }
        $body=trim($event['body']??'');
        $media=null;
        if (!empty($event['hasMedia'])) {
            $media=empty($event['mediaData']['data'])?'failed':'omitted';
            $body=trim($body.' '.($media==='failed'?'[Media gagal diunduh]':'[Media tersedia di perangkat]'));
        }
        if (!$body && $body!=='0') throw new DomainException('Pesan kosong.');
        $created=db_exec("INSERT INTO wa_inbox(phone,customer_id,direction,provider_id,body,media_state,created_at)
            VALUES(?,?,'in',?,?,?,?) ON CONFLICT(phone,provider_id) DO NOTHING",
            [$phone,self::contact($phone),$provider,$body,$media,gmdate('Y-m-d H:i:s',$time)]);
        return ['duplicate'=>!$created];
    }
    public static function chats(string $search,int $limit,int $offset): array {
        $term='%'.$search.'%';
        return db_query("WITH ranked AS (
                SELECT m.*, ROW_NUMBER() OVER(PARTITION BY phone ORDER BY created_at DESC,id DESC) rn,
                SUM(direction='in' AND read_at IS NULL) OVER(PARTITION BY phone) unreadCount FROM wa_inbox m
            ) SELECT m.phone chatId,m.phone,COALESCE(c.name,m.phone) name,m.unreadCount,m.body lastMessage,
                strftime('%Y-%m-%dT%H:%M:%SZ',m.created_at) lastMessageAt
            FROM ranked m LEFT JOIN customers c ON c.id=m.customer_id AND normalized_phone(c.phone)=m.phone
            WHERE m.rn=1 AND (m.phone LIKE ? OR c.name LIKE ?)
            ORDER BY m.created_at DESC,m.id DESC LIMIT ? OFFSET ?",[$term,$term,$limit,$offset]);
    }
    public static function history(string $phone,int $before): array {
        $args=[$phone];
        $clause='';
        if ($before) {
            $cursor=db_one('SELECT created_at,id FROM wa_inbox WHERE phone=? AND id=?',[$phone,$before]);
            if (!$cursor) throw new DomainException('Posisi pesan tidak ditemukan.');
            $clause=' AND (m.created_at,m.id)<(?,CAST(? AS INTEGER))';
            $args[]=$cursor['created_at'];
            $args[]=$cursor['id'];
        }
        $rows=db_query("SELECT m.id,m.body,m.direction,m.media_state,CAST(strftime('%s',m.created_at) AS INTEGER) timestamp,
            q.status FROM wa_inbox m LEFT JOIN wa_message_queue q ON q.id=m.queue_id
            WHERE m.phone=? $clause ORDER BY m.created_at DESC,m.id DESC LIMIT 51",$args);
        $more=count($rows)>50;
        if ($more) array_pop($rows);
        foreach ($rows as &$row) $row['fromMe']=$row['direction']==='out';
        return ['messages'=>array_reverse($rows),'before'=>$more?end($rows)['id']:null];
    }
    public static function read(string $phone,array $ids): void {
        if (!$ids || count($ids)>50) throw new DomainException('Daftar pesan tidak valid.');
        $marks=implode(',',array_fill(0,count($ids),'?'));
        db_exec("UPDATE wa_inbox SET read_at=CURRENT_TIMESTAMP WHERE phone=? AND direction='in' AND read_at IS NULL
            AND id IN ($marks)",[$phone,...array_map('intval',$ids)]);
    }

    // Dipanggil di transaksi penulis. Kontak dan aktor sistem boleh kosong.
    public static function stage(string $key,string $phone,string $message,string $event,?int $actor,?int $service=null,?string $media=null): int {
        $phone=self::address($phone);
        if (!preg_match('/^[a-zA-Z0-9._:-]{8,100}$/D',$key) || (!$media && $message==='') || strlen($message)>16000) {
            throw new DomainException('Periksa ID, tujuan dan isi pesan.');
        }
        $old=db_one('SELECT * FROM wa_message_queue WHERE client_message_id=?',[$key]);
        if ($old) {
            if ($old['phone']!==$phone || $old['body']!==$message || $old['media_path']!==$media
                || $old['created_by']!=$actor || $old['service_id']!=$service || $old['trigger_event']!==$event) {
                throw new DomainException('ID sudah digunakan untuk pesan lain.');
            }
            return (int)$old['id'];
        }
        $customer=self::contact($phone);
        $id=db_insert('wa_message_queue',['client_message_id'=>$key,'phone'=>$phone,'body'=>$message,
            'message_type'=>$media?'media':'text','media_path'=>$media,'created_by'=>$actor,'trigger_event'=>$event,
            'service_id'=>$service,'customer_id'=>$customer,'status'=>'pending']);
        db_insert('wa_inbox',['phone'=>$phone,'customer_id'=>$customer,'actor_id'=>$actor,'queue_id'=>$id,
            'direction'=>'out','body'=>$message?:'[Media]']);
        return $id;
    }
    public static function reconcile(int $id,?array $result): string {
        $row=db_one('SELECT * FROM wa_message_queue WHERE id=?',[$id]);
        if (!$row) throw new DomainException('Antrean tidak ditemukan.');
        $state=$result['status']??(isset($result['error']) && $result['error']!=='not_found'?'failed':'uncertain');
        if (($result['clientMessageId']??$row['client_message_id'])!==$row['client_message_id']) $state='uncertain';
        $allowed=['dispatching'=>['queued','sending','sent','delivered','failed','uncertain'],
            'queued'=>['sending','queued','failed','sent','delivered','uncertain'],
            'sending'=>['queued','sending','failed','sent','delivered','uncertain'],
            'uncertain'=>['sent','delivered','failed','queued','sending'],'sent'=>['delivered']];
        if (!in_array($state,$allowed[$row['status']]??[],true)) return $row['status'];
        $values=['status'=>$state,'updated_at'=>date('Y-m-d H:i:s'),
            'retry_count'=>(int)($result['retryCount']??$row['retry_count']),'failure_reason'=>$result['failureReason']??$result['error']??null,
            'wa_message_id'=>$result['waMessageId']??$row['wa_message_id']];
        if (in_array($state,['sent','delivered'],true)) $values['sent_at']=$row['sent_at']?:$values['updated_at'];
        db_update('wa_message_queue',$values,'id=? AND status=?',[$id,$row['status']]);
        return db_one('SELECT status FROM wa_message_queue WHERE id=?',[$id])['status'];
    }
    public static function submit(string $key,string $phone,string $message,string $event,?int $service=null,?string $media=null): never {
        $actor=(int)currentUser()['id'];
        if (!str_starts_with($phone,'62') || strlen($phone)<10) jsonError('Gateway mendukung nomor Indonesia. Periksa nomor tujuan.',422);
        if (!wa_gateway_enabled() || !wa_risk_acknowledged($actor)) jsonError('Aktifkan gateway dan tinjau pemberitahuan risiko.',403);
        try {
            db()->beginTransaction();
            db_exec('UPDATE wa_message_queue SET id=id WHERE id=-1');
            $id=self::stage($key,$phone,$message,$event,$actor,$service,$media);
            $claim=db_exec("UPDATE wa_message_queue SET status='dispatching' WHERE id=? AND status='pending'",[$id]);
            db()->commit();
        } catch (Throwable $e) {
            if (db()->inTransaction()) db()->rollBack();
            jsonError($e instanceof DomainException?$e->getMessage():'Gagal menyimpan antrean.',409);
        }
        if ($claim) {
            $result=$media?wa_gateway_send_media($phone,BASE_PATH.'/'.$media,mime_content_type(BASE_PATH.'/'.$media),$message,$key)
                :wa_gateway_send_text($phone,$message,$key);
            self::reconcile($id,$result);
        }
        $status=db_one('SELECT status FROM wa_message_queue WHERE id=?',[$id])['status'];
        jsonSuccess(['queue_id'=>$id,'status'=>$status,'clientMessageId'=>$key],'Periksa status pada Antrean WA.');
    }
}
