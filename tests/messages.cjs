'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const {randomUUID}=require('node:crypto');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const {sandbox}=require('./transactions.cjs');

function flow(name,fn){
  test(name,()=>sandbox(false,ctx=>{
    const cwd=path.dirname(path.dirname(ctx.file));
    const php=source=>JSON.parse(execFileSync('php',['-d','open_basedir='+cwd,'-d','allow_url_fopen=0','-d','disable_functions=curl_exec,fsockopen,stream_socket_client,mail,exec,system,shell_exec,proc_open','-r',
      "if(!is_file('.synthetic-servisku')) exit(1); require 'includes/db.php'; require 'includes/helpers.php'; require 'includes/messaging.php'; require 'includes/wa-helper.php'; "+source],
      {cwd,encoding:'utf8',windowsHide:true}));
    const act=(action,data={})=>ctx.post('operations',action,{...data,request_id:randomUUID()});
    ctx.db.exec("UPDATE customers SET phone='0812 0000 0001' WHERE id=1");
    return fn({...ctx,act,php});
  }));
}
const ok=r=>{assert.equal(r.success,true,r.message);return r.data;};
flow('U06 nomor lengkap, 60 pesan serentak, media gagal, baca per kontak dan ID penyedia',({php,one,post})=>{
  const a='6281200000001',b='6281300000001';
  assert.equal(php(`
    for($i=1;$i<=60;$i++) {
        $event=['id'=>'p'.$i,'timestamp'=>1797110000,'from'=>'${a}@s.whatsapp.net','body'=>'M'.$i];
        Messaging::inbound($event);
    }
    $dup=Messaging::inbound($event);
    Messaging::inbound(['id'=>'p60','timestamp'=>1797110000,'from'=>'${b}@s.whatsapp.net','body'=>'','hasMedia'=>true]);
    echo json_encode($dup['duplicate']);`),true);
  const chats=()=>ok(post('wa-chats','',{}, {},'GET')).chats;
  const messages=(chatId,before)=>post('wa-messages','',{}, {chatId,before},'GET');
  assert.equal(chats().length,2);assert.equal(chats().find(x=>x.phone===a).unreadCount,60);
  const first=ok(messages(a)),second=ok(messages(a,first.before));
  assert.deepEqual(first.messages.map(x=>x.body),Array.from({length:50},(_,i)=>'M'+(i+11)));
  assert.deepEqual(second.messages.map(x=>x.body),Array.from({length:10},(_,i)=>'M'+(i+1)));
  assert.equal(second.before,null);
  assert.equal(messages(b,first.before).success,false);
  const media=ok(messages(b)).messages[0];
  assert.equal(media.media_state,'failed');
  const user=one("SELECT customer_id,actor_id FROM wa_inbox WHERE media_state='failed'");
  assert.equal(user.customer_id,null);assert.equal(user.actor_id,null);
  assert.equal(one('SELECT COUNT(*) n FROM wa_inbox WHERE customer_id=1').n,60);
  ok(post('wa-messages','',{chatId:a,ids:[media.id,first.messages[0].id]}));
  assert.equal(chats().find(x=>x.phone===a).unreadCount,59);
  assert.equal(chats().find(x=>x.phone===b).unreadCount,1);
});
flow('U06 antrean tanpa koneksi, status monoton dan konfirmasi manual',({php,one,act,post})=>{
  const states=php(`
    $id=Messaging::stage('mock-test-1','6281200000001','Uji','manual',1);
    Messaging::stage('mock-test-1','6281200000001','Uji','manual',1);
    $states=[];
    db_exec("UPDATE wa_message_queue SET status='dispatching' WHERE id=?",[$id]);
    foreach ([null,['status'=>'queued'],['status'=>'sent'],['status'=>'delivered'],['status'=>'queued']] as $r) $states[]=Messaging::reconcile($id,$r);
    $second=Messaging::stage('mock-test-2','6281200000001','Manual','manual',1);
    db_exec("UPDATE wa_message_queue SET status='queued' WHERE id=?",[$second]);
    Messaging::reconcile($second,['status'=>'failed','retryCount'=>3]);
    echo json_encode($states);`);
  assert.deepEqual(states,['uncertain','queued','sent','delivered','delivered']);
  assert.equal(one('SELECT COUNT(*) n FROM wa_inbox').n,2);
  assert.equal(ok(post('wa-comm-logs','',{}, {},'GET')).total,2);
  assert.equal(act('manual',{queue_id:1,note:'x'}).success,false);
  ok(act('manual',{queue_id:2,note:'bukti'}));
  assert.equal(act('manual',{queue_id:2,note:'bukti'}).success,false);
  assert.equal(one('SELECT status FROM wa_message_queue WHERE id=2').status,'manual');
});
flow('U06 dua perangkat, servis baru, tanpa persetujuan, pilihan berhenti dan jadwal ganda',({db,one,act})=>{
  db.exec("UPDATE services SET status='diambil',serial_number='A',picked_up_at='2020-01-05',created_at='2020-01-01';"+
    "INSERT INTO services(id,service_number,customer_id,device_type,serial_number,complaint,status,picked_up_at,created_at) VALUES "+
    "(2,'B',1,'Laptop','B','Uji','diambil','2020-01-06','2020-01-01'),(3,'C',1,'Laptop','C','Uji','diambil','2020-01-07','2020-01-01');"+
    "INSERT INTO service_handoffs(service_id,actor_id,receiver,proxy,evidence,accessories,serial,warranty_days,reminder) "+
    "SELECT id,1,'Uji',0,'X','Tas',serial_number,30,id<>3 FROM services");
  assert.equal(ok(act('schedule')).count,2);assert.equal(ok(act('schedule')).count,0);
  assert.equal(one('SELECT COUNT(*) n FROM wa_message_queue WHERE created_by IS NULL').n,2);
  db.exec("INSERT INTO services(service_number,customer_id,device_type,serial_number,complaint,status) VALUES('A2',1,'Laptop','A','Uji','antrian')");
  ok(act('schedule'));
  assert.equal(one("SELECT service_id FROM wa_message_queue WHERE status='pending'").service_id,2);
  ok(act('preference',{customer_id:1,enabled:0,note:'Berhenti'}));
  assert.equal(ok(act('schedule')).count,0);
  assert.equal(one("SELECT COUNT(*) n FROM wa_message_queue WHERE status='cancelled'").n,2);
  assert.equal(one('SELECT COUNT(*) n FROM wa_message_queue WHERE sent_at IS NOT NULL').n,0);
});
