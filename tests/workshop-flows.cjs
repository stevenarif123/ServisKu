'use strict';

const {test}=require('node:test');
const assert=require('node:assert/strict');
const {sandbox}=require('./transactions.cjs');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const {createHash}=require('node:crypto');

function fixturePhp(file,source) {
  const cwd=path.dirname(path.dirname(file));
  return execFileSync('php',['-d','open_basedir='+cwd,'-d','allow_url_fopen=0','-r',
    "if(!is_file('.synthetic-servisku')) exit(1); "+source],{cwd,encoding:'utf8',windowsHide:true}).trim();
}

const ok=r=>{assert.equal(r.success,true,r.message);return r.data;};
const reject=(r,pattern)=>{assert.equal(r.success,false,r.message);if(pattern)assert.match(r.message,pattern);};
function flow(name,fn) {
  test(name,()=>sandbox(false,ctx=>{
    const {db,post,one}=ctx;
    db.exec("INSERT INTO users(id,username,password,full_name,role) VALUES(91,'cash','-','Uji','kasir'),(92,'tech','-','Uji','teknisi'),(93,'other','-','Uji','teknisi');"+
      "DELETE FROM service_estimates; UPDATE services SET status='antrian',technician_id=92 WHERE id=1;");
    const service=()=>one('SELECT * FROM services WHERE id=1');
    const act=(action,data,actor=92)=>post('services',action,{version:service().version,...data},{id:1},'PUT',actor);
    const status=(status,user)=>act('status',{status},user);
    const estimate=(fee=80000,parts=[])=>act('estimate',{fee,parts,schedule:'2026-12-20',diagnosis:'Uji modul'});
    const decide=(id,decision='approved',evidence='Catatan loket',actor=91)=>act('decision',{estimate_id:id,decision,channel:'loket',evidence},actor);
    const check=(outcome,notes='Tombol kembali normal')=>act('inspection',{outcome,notes,accessories:'Adaptor dan tas'});
    const reserve=()=>post('service-details','',{inventory_id:1,quantity:1},{service_id:1},'POST',92);
    const install=id=>post('service-details','install',{},{service_id:1,detail_id:id},'POST',92);
    return fn({...ctx,act,service,status,estimate,decide,check,reserve,install});
  }));
}

flow('T25 Profil lokal dan internasional, duplikat, konfirmasi serta riwayat perangkat',
({post,db,one})=>{
  const create=phone=>post('customers','',{name:'Uji',phone});
  const first=ok(create('0812-3456-7890'));
  assert.equal(first.phone,'6281234567890');
  reject(create('+62 812 3456 7890'));
  const second=ok(create('085612340000'));
  reject(post('customers','',{phone:'081234567890'},{id:second.id},'PUT'));
  db.exec("UPDATE customers SET phone='0812 3456 7890' WHERE id=3; UPDATE services SET customer_id=3,serial_number='SN-A';"+
    "INSERT INTO services(service_number,device_type,complaint,customer_id,serial_number) VALUES('UJI-2','HP','Uji',2,'sn-a')");
  const detail=()=>ok(post('customers','detail',{},{id:first.id},'GET'));
  assert.equal(detail().duplicates.length,1);
  assert.equal(ok(post('customers','search',{},{q:'+62 81234567890'},'GET')).length,2);
  const merge=(confirmed,actor=1)=>post('customers','merge',{source_id:3,target_id:2,confirmed,phone_key:first.phone},{},'POST',actor);
  reject(merge(false));reject(merge(true,91));
  assert.equal(one('SELECT customer_id FROM services WHERE id=1').customer_id,3);
  db.exec("INSERT INTO reminder_preferences(customer_id,actor_id,enabled) VALUES(3,1,0),(2,1,1);"+
    "INSERT INTO wa_inbox(customer_id,phone,body,direction) VALUES(3,'6281234567890','Uji','in')");
  ok(merge(true));reject(merge(true));
  assert.equal(one('SELECT enabled FROM reminder_preferences WHERE customer_id=2').enabled,0);
  assert.equal(one('SELECT customer_id FROM wa_inbox').customer_id,2);
  assert.equal(detail().total_services,2);
  assert.equal(detail().devices[0].tickets.length,2);
  assert.equal(one('SELECT merged_by FROM customer_merges').merged_by,1);
});

flow('T25 T28 Tiket terhapus tidak muncul pada hitungan, pencarian, foto atau kasir',({post,one,db})=>{
  db.exec('UPDATE customers SET total_services=1');
  ok(post('services','',{},{id:1},'DELETE'));
  assert.equal(one('SELECT total_services FROM customers').total_services,0);
  for(const action of ['detail','warranty']) reject(post('services',action,{},{id:1,service_number:'SRV-T04-001'},'GET'));
  assert.deepEqual(ok(post('services','',{},{},'GET')).services,[]);
  assert.equal(ok(post('customers','detail',{},{id:1},'GET')).services.length,0);
  assert.equal(ok(post('service-photos','',{},{},'GET')).summary.total_active,0);
  assert.deepEqual(ok(post('kasir','list-unpaid',{},{},'GET')).services,[]);
  reject(post('services','assign',{technician_id:92},{id:1},'PUT'));
});

flow('T26 Bukti palsu, syarat lama dan tanda tangan kosong ditolak tanpa membuat tiket',({post,one})=>{
  const data={customer_id:1,device_type:'laptop',device_brand:'Contoh',complaint:'Uji',draft_id:'a'.repeat(32)};
  reject(post('services','',data),/persetujuan/i);
  reject(post('signature','',{draft_id:data.draft_id,signature:'data:image/png;base64,AA=='}));
  reject(post('services','',{...data,tc_agreed:1,terms_version:'lama',signature:'uploads/signatures/sig.png'}));
  assert.equal(one('SELECT COUNT(*) n FROM services').n,1);
});

flow('T26 Draf loket terpisah, bukti unik, pengulangan identik dan arsip versi syarat',({file,db,post,one})=>{
  const png=fixturePhp(file,"$im=imagecreatetruecolor(100,40); imagefill($im,0,0,0xffffff);"+
    "imageline($im,5,30,80,10,0); ob_start(); imagepng($im); echo base64_encode(ob_get_clean());");
  const draft_id='b'.repeat(32);
  const sign=actor=>ok(post('signature','',{draft_id,signature:'data:image/png;base64,'+png},{},'POST',actor)).path;
  const sig=sign(1);
  const other=sign(91);
  assert.notEqual(sig,sign(1));
  db.exec("UPDATE settings SET value='Syarat A' WHERE key='tc_text'");
  const checklist=Object.fromEntries(db.prepare("SELECT item_name FROM checklist_templates WHERE device_type='laptop' AND is_active=1").all().map(r=>[r.item_name,'baik']));
  const data={draft_id,customer_id:1,device_type:'laptop',device_brand:'Uji',complaint:'Port USB',checklist,
    tc_agreed:1,terms_version:createHash('sha256').update('Syarat A').digest('hex'),signature:sig,technician_id:92};
  const submit=change=>post('services','',{...data,...change});
  reject(submit({signature:other}),/tanda tangan/i);
  reject(submit({checklist:{}}),/kondisi/i);
  reject(submit({photos:['uploads/foto.png']}),/foto/i);
  const accepted=ok(submit({}));
  db.exec("UPDATE settings SET value='Syarat B' WHERE key='tc_text'");
  assert.equal(ok(submit({})).id,accepted.id);
  reject(submit({complaint:'Baru'}));
  assert.equal(one('SELECT terms FROM service_intakes').terms,'Syarat A');
  assert.equal(one('SELECT COUNT(*) n FROM service_intakes').n,1);
  assert.equal(one('SELECT technician_id FROM services WHERE id=2').technician_id,92);
});

flow('T27 Revisi biaya membekukan pengerjaan, otorisasi baru wajib dan keputusan lama tetap ada',
({status,estimate,decide,service,act,reserve,pay,post,one})=>{
  reject(status('dikerjakan'));reject(status('dicek',93));ok(status('dicek'));
  reject(status('dikerjakan'));reject(reserve());reject(pay(80000,80000));
  const a=ok(estimate());reject(decide(a.id,'approved',''));reject(decide(a.id,'approved','Uji',92));
  ok(decide(a.id,'rejected'));reject(status('dikerjakan'));reject(decide(a.id));
  const b=ok(estimate());ok(decide(b.id));ok(status('dikerjakan'));
  reject(act('estimate',{version:0}),/versi/i);
  reject(pay(90000,90000),/persetujuan/);
  reject(post('kasir','',{service_fee:90000},{id:1},'PUT'),/persetujuan/);
  const c=ok(estimate(90000));
  assert.equal(service().status,'dicek');
  reject(decide(b.id));reject(status('dikerjakan'));reject(pay(80000,80000));
  ok(decide(c.id));ok(status('dikerjakan'));
  assert.equal(one("SELECT COUNT(*) n FROM service_estimates WHERE decision='approved'").n,2);
  assert.equal(service().service_fee,90000);
});

flow('T27 Harga, jenis dan jumlah part harus tercantum dalam estimasi terbaru',
({status,estimate,decide,reserve,install,check,one,post})=>{
  ok(status('dicek'));
  const item={inventory_id:1,price:80000,quantity:1};
  reject(estimate(50000,[{...item,price:1}]));
  ok(decide(ok(estimate(50000,[item])).id));
  reject(post('service-details','',{inventory_id:1,quantity:1,sell_price:81000},{service_id:1},'POST',92),/persetujuan/);
  reject(post('service-details','',{inventory_id:2,quantity:1},{service_id:1},'POST',92),/persetujuan/);
  const id=ok(reserve()).detail_id;
  reject(install(id));ok(status('dikerjakan'));reject(check('pass'),/reservasi/);
  ok(install(id));ok(check('pass'));
  assert.equal(one('SELECT total_bill FROM services').total_bill,130000);
});

flow('T28 Pembayaran dini, uji gagal, pemeriksaan ulang, kesiapan dan penyerahan',
({act,status,estimate,decide,check,service,pay,one})=>{
  ok(status('dicek'));ok(decide(ok(estimate()).id));ok(status('dikerjakan'));
  reject(status('selesai'));reject(status('siap_diambil',91));
  reject(check('fail',''));ok(check('fail','Masih mati'));
  assert.equal(service().status,'dikerjakan');reject(status('siap_diambil',91));
  ok(check('pass'));assert.equal(service().status,'selesai');
  ok(pay(80000,80000));assert.equal(service().status,'selesai');
  reject(status('siap_diambil',92));ok(status('siap_diambil',91));
  assert.ok(one('SELECT ready_at FROM service_checks ORDER BY id DESC').ready_at);
  assert.equal(one('SELECT COUNT(*) n FROM service_checks').n,2);
  reject(status('diambil',91));
  const proof={status:'diambil',receiver:'Wakil',proxy:1,evidence:'Form A',accessories:'Tas'};
  reject(act('status',proof,91),/izin/);
  ok(act('status',{...proof,authorization:'Izin A'},91));assert.ok(service().picked_up_at);
  reject(status('dikerjakan'));
});

flow('T28 Usia pengambilan berdasarkan waktu konfirmasi siap',({file,db,status,estimate,decide,check})=>{
  const count=()=>Number(fixturePhp(file,"require 'includes/db.php';require 'includes/service-workflow.php';echo count(ServiceWorkflow::waiting(90));"));
  db.exec("UPDATE services SET created_at=datetime('now','-120 days')");
  ok(status('dicek'));ok(decide(ok(estimate()).id));ok(status('menunggu_part'));
  assert.equal(count(),0);
  ok(status('dikerjakan'));ok(check('pass'));ok(status('siap_diambil',91));
  assert.equal(count(),0);
  db.exec("UPDATE service_checks SET ready_at=datetime('now','-91 days')");
  assert.equal(count(),1);
  db.exec("UPDATE services SET deleted_at=CURRENT_TIMESTAMP");
  assert.equal(count(),0);
});

flow('T28 Hasil uji dan status kembali jika catatan gagal disimpan',({db,status,estimate,decide,check,service,one})=>{
  ok(status('dicek'));ok(decide(ok(estimate()).id));ok(status('dikerjakan'));
  db.exec("CREATE TRIGGER fail BEFORE INSERT ON service_logs BEGIN SELECT RAISE(ABORT,'uji'); END;");
  reject(check('pass'));
  assert.equal(service().status,'dikerjakan');
  assert.equal(one('SELECT COUNT(*) n FROM service_checks').n,0);
});
