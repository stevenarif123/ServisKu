'use strict';
const {test}=require('node:test');
const assert=require('node:assert/strict');
const {sandbox}=require('./transactions.cjs');
const {randomUUID}=require('node:crypto');
const ok=r=>{assert.equal(r.success,true,r.message);return r.data;};
const reject=(r,pattern)=>{assert.equal(r.success,false,r.message);if(pattern)assert.match(r.message,pattern);};
function run(name,fn){
  test(name,()=>sandbox(false,ctx=>{
    ctx.db.exec("INSERT INTO users(id,username,password,full_name,role) VALUES(91,'cash','-','Uji','kasir')");
    const act=(action,data={},user=1)=>ctx.post('operations',action,{request_id:randomUUID(),...data},{},'POST',user);
    return fn({...ctx,act});
  }));
}

run('T29 T30 Pelunasan, izin wakil, batas akhir garansi, SN dan keputusan terkunci',({db,post,one,act,pay})=>{
  db.exec("UPDATE services SET serial_number='A',warranty_notes='Asli',status='siap_diambil';"+
    "INSERT INTO service_checks(service_id,estimate_id,outcome,notes,accessories,checked_by,ready_at) VALUES(1,1,'pass','OK','Tas',1,CURRENT_TIMESTAMP)");
  const pickup=()=>post('services','status',{status:'diambil',receiver:'A',evidence:'Nota',accessories:'Tas',proxy:1,authorization:'Surat',reminder:1},{id:1},'PUT');
  reject(pickup(),/lunas/);
  db.exec("UPDATE services SET payment_status='lunas'");
  reject(pickup(),/jurnal/);
  db.exec("UPDATE services SET payment_status='belum_bayar'");
  ok(pay(300000,300000));ok(pickup());reject(pickup());
  const proof=one('SELECT * FROM service_handoffs');
  assert.deepEqual([proof.authorization,proof.reminder,proof.terms],['Surat',0,'Asli']);
  const claim=sn=>ok(act('claim',{service_id:1,presented_serial:sn,reason:'Tombol'},91)).id;
  const mismatch=claim('B');
  assert.match(one('SELECT review FROM warranty_claims').review,/SN/);
  const decision={claim_id:mismatch,decision:'approved',replacement_serial:'C',cost:25000,note:'Diperiksa'};
  reject(act('decide_claim',decision,91));ok(act('decide_claim',decision));reject(act('decide_claim',decision));
  assert.deepEqual(proof,one('SELECT * FROM service_handoffs'));
  assert.equal(one('SELECT replacement_serial FROM warranty_claims').replacement_serial,'C');
  for(const [offset,expected] of [['+0 day','Sesuai'],['-1 day','Di luar masa garansi']]){
    db.prepare("UPDATE service_handoffs SET warranty_until=date('now','+8 hours',?)").run(offset);
    assert.equal(one('SELECT review FROM warranty_claims WHERE id='+claim('A')).review,expected);
  }
});

run('T29 Serah terima sah dengan tagihan nol dan tanpa garansi',({db,pay,post,one})=>{
  db.exec("UPDATE services SET status='siap_diambil',warranty_days=0;"+
    "INSERT INTO service_checks(service_id,estimate_id,outcome,notes,accessories,checked_by,ready_at) VALUES(1,1,'pass','OK','Tas',1,CURRENT_TIMESTAMP)");
  ok(pay(0,0));
  ok(post('services','status',{status:'diambil',receiver:'Pemilik',evidence:'Nota',accessories:'Tas'},{id:1},'PUT'));
  assert.equal(one('SELECT warranty_until FROM service_handoffs').warranty_until,null);
  assert.equal(one('SELECT SUM(received) n FROM payment_journal').n,0);
});

run('T35 Salinan v6 dicadangkan, ditingkatkan dua kali kemudian dipulihkan ke direktori lain',async({file,db,one})=>{
  const path=require('node:path'),fs=require('node:fs'),os=require('node:os');
  const {execFileSync}=require('node:child_process'),{DatabaseSync}=require('node:sqlite');
  const backup=require('../tools/servisku/backup.cjs');
  const root=path.dirname(path.dirname(file));
  assert.ok(fs.existsSync(path.join(root,'.synthetic-servisku')));
  const scratch=fs.mkdtempSync(path.join(os.tmpdir(),'servisku-rollback-'));
  const primary=path.join(scratch,'backup'),restored=path.join(scratch,'restore');
  fs.mkdirSync(primary);fs.mkdirSync(restored);
  try{
    db.exec("DROP TABLE reminder_events; DROP TABLE reminder_preferences; DROP TABLE wa_inbox; DROP TABLE cash_shifts;"+
      "DROP TABLE po_receipts; DROP TABLE po_approvals; DROP TABLE warranty_claims; DROP TABLE service_handoffs;"+
      "DELETE FROM schema_migrations WHERE version=7");
    const saved=await backup.create(root,primary);
    for(const expected of [true,false]){
      const result=JSON.parse(execFileSync('php',[path.resolve(__dirname,'../tools/servisku/migrate.php'),'--apply',file],
        {encoding:'utf8',windowsHide:true}));
      assert.equal(result.changed,expected);assert.equal(result.schema.version,7);
    }
    const restore=backup.restoreTest(root,primary,saved.id,restored);
    const copy=new DatabaseSync(path.join(restore.output,'database','servisku.db'),{readOnly:true});
    try{
      assert.equal(copy.prepare('SELECT MAX(version) n FROM schema_migrations').get().n,6);
      assert.equal(copy.prepare('SELECT COUNT(*) n FROM services').get().n,1);
      assert.equal(copy.prepare('PRAGMA integrity_check').get().integrity_check,'ok');
      assert.equal(one('SELECT MAX(version) n FROM schema_migrations').n,7);
    }finally{copy.close();}
  } finally{
    if(path.dirname(scratch)===os.tmpdir() && path.basename(scratch).startsWith('servisku-rollback-'))
      fs.rmSync(scratch,{recursive:true,force:true,maxRetries:3});
  }
});
run('T47 Kegagalan terjadwal, stok dan antrean ditampilkan tanpa data pelanggan',({db,file})=>{
  const path=require('node:path'),{execFileSync}=require('node:child_process');
  const cwd=path.dirname(path.dirname(file));
  db.exec("UPDATE inventory SET has_serial=1 WHERE id=1; INSERT INTO wa_message_queue(client_message_id,phone,body,status) VALUES('Uji','628100000000','Pribadi','uncertain')");
  const report=execFileSync('php',['-d','open_basedir='+cwd,'-d','allow_url_fopen=0','-r',
    "if(!is_file('.synthetic-servisku')) exit(82); require 'includes/db.php'; require 'includes/health.php';"+
    "ShopHealth::job('backup','failed'); echo json_encode(ShopHealth::summary());"],{cwd,encoding:'utf8',windowsHide:true});
  const facts=JSON.parse(report);
  assert.match(facts.Cadangan,/Gagal/);assert.equal(facts['Konflik stok atau SN'],1);
  assert.equal(facts['Pesan tertunda atau bermasalah'],1);assert.doesNotMatch(report,/Pribadi|628100000000|Pelanggan simulasi/);
});
run('T31 Ulangi pembuatan PO dan penambahan baris setelah respons hilang',({db,post,one})=>{
  db.exec("INSERT INTO suppliers(id,name) VALUES(1,'Pemasok')");
  const send=(action,data,user=91)=>post('purchase-orders',action,data,{},'POST',user);
  const create={supplier_id:1,shipping_cost:10000,request_id:randomUUID()};
  const po=ok(send('create',create));
  assert.deepEqual(ok(send('create',create)),po);
  reject(send('create',{...create,shipping_cost:20000}),/sudah dipakai/);
  reject(send('create',create,1),/petugas/);
  assert.equal(one('SELECT COUNT(*) n FROM purchase_orders').n,1);
  assert.equal(one('SELECT total FROM purchase_orders').total,10000);
  const line={po_id:po.id,inventory_id:1,quantity:10,unit_price:6000,request_id:randomUUID()};
  reject(send('add_item',{...line,quantity:0}),/Jumlah/);
  const added=ok(send('add_item',line));
  assert.deepEqual(ok(send('add_item',line)),added);
  reject(send('add_item',{...line,quantity:5}),/sudah dipakai/);
  assert.equal(one('SELECT COUNT(*) n FROM purchase_order_items').n,1);
  assert.equal(one('SELECT total FROM purchase_orders').total,70000);
  assert.equal(one('SELECT COUNT(*) n FROM checkout_requests WHERE operation LIKE \'po.%\'').n,2);
  ok(send('add_item',{...line,request_id:randomUUID()}));
  assert.equal(one('SELECT total FROM purchase_orders').total,130000);
});

run('T31 T32 Persetujuan, barang rusak, dua kiriman, duplikat dan ongkir',({db,post,one})=>{
  db.exec("INSERT INTO suppliers(id,name) VALUES(1,'Pemasok')");
  const po=(action,data={},user=1)=>post('purchase-orders',action,{request_id:randomUUID(),po_id:1,...data},{},'POST',user);
  ok(po('create',{supplier_id:1,shipping_cost:10000}));
  const line={inventory_id:1,quantity:10,unit_price:6000};
  ok(po('add_item',line));
  const receive=(n,prior,evidence,damaged='')=>po('receive_items',{request_id:randomUUID(),expected_received:prior,evidence,damaged,items:[{item_id:1,received_qty:n}]});
  reject(receive(4,0,'A'),/disetujui/);
  reject(po('update_status',{status:'ordered',expected_total:70000},91));
  ok(po('update_status',{status:'ordered',expected_total:70000}));
  reject(po('add_item',line)); reject(po('update_status',{status:'received'}));
  reject(receive(4,0,'')); ok(receive(0,0,'Tolak','10 rusak dikembalikan'));
  assert.equal(one('SELECT stock FROM inventory WHERE id=1').stock,1);
  ok(receive(4,0,'A'));reject(receive(4,4,'A'));reject(receive(7,4,'B'));
  ok(receive(6,4,'B'));
  assert.equal(one('SELECT status FROM purchase_orders').status,'received');
  assert.deepEqual({...one('SELECT SUM(amount) total,SUM(freight) freight,COUNT(*) n FROM po_receipts')},{total:70000,freight:10000,n:3});
  assert.equal(one('SELECT stock FROM inventory WHERE id=1').stock,11);
});
run('T33 Laci bersama, uang fisik 595 ribu, alasan dan tinjauan pemilik',({db,act,post,pay,one})=>{
  db.exec('DELETE FROM cash_shifts');
  reject(pay(300000,300000),/giliran/);
  const id=ok(act('open_shift',{opening:200000},91)).id;
  reject(act('open_shift',{opening:0}));
  ok(pay(300000,300000));
  db.exec("INSERT INTO payment_journal(service_id,tendered,received,change_amount,method,payment_status,received_by,request_id) VALUES"+
    "(1,250000,200000,50000,'tunai','lunas',1,'sim-cash'),(1,150000,150000,0,'qris','lunas',1,'sim-qr');"+
    "INSERT INTO checkout_requests(request_id,operation,actor_id,fingerprint) VALUES('sim-refund','test',91,'x');"+
    "INSERT INTO finance_logs(type,description,amount,user_id) VALUES('pengembalian','Uji',20000,1);"+
    "INSERT INTO payment_corrections(service_id,kind,quantity,amount,method,disposition,reason,evidence,requested_by,status,decided_by,finance_log_id,request_id) "+
    "VALUES(1,'refund_dp',0,20000,'tunai','karantina','Uji','Uji',91,'approved',1,last_insert_rowid(),'sim-refund')");
  const expense=ok(post('finance','',{amount:80000,description:'Uji',method:'tunai'}));
  const close={shift_id:id,counted:595000,expected:600000,expected_qris:150000,counted_qris:150000};
  reject(act('close_shift',close,91),/alasan/);ok(act('close_shift',{...close,note:'Kas kurang'},91));
  const shift=one('SELECT * FROM cash_shifts');
  assert.equal(shift.variance,-5000);assert.equal(JSON.parse(shift.totals).find(x=>x.method==='qris').incoming,150000);
  reject(post('finance','',{}, {id:expense.id},'DELETE'));
  reject(act('review_shift',{shift_id:id,note:'Cek'},91));ok(act('review_shift',{shift_id:id,note:'Diselidiki'}));
});
run('T33 Selisih QRIS dan transfer yang saling meniadakan tetap ditinjau',({db,act,post,one})=>{
  db.exec('DELETE FROM cash_shifts');
  const id=ok(act('open_shift',{opening:80000},91)).id;
  db.exec("INSERT INTO payment_journal(service_id,tendered,received,change_amount,method,payment_status,received_by,request_id) "+
    "VALUES(1,150000,150000,0,'qris','dp',1,'test-qr-001')");
  ok(post('finance','',{amount:20000,description:'Pemasok',method:'transfer'}));
  const close={shift_id:id,counted:80000,expected:80000,expected_qris:150000,expected_transfer:-20000};
  reject(act('close_shift',close,91),/bukti/);
  const counted={...close,counted_qris:'145000',counted_transfer:'-15000'};
  reject(act('close_shift',{...counted,expected_qris:149000},91),/berubah/);
  reject(act('close_shift',counted,91),/alasan/);
  assert.equal(one('SELECT closed_at FROM cash_shifts').closed_at,null);
  const submit={...counted,note:'Periksa metode dua bukti',request_id:randomUUID()};
  assert.deepEqual(ok(act('close_shift',submit,91)),ok(act('close_shift',submit,91)));
  const shift=one('SELECT * FROM cash_shifts');
  assert.equal(shift.variance,0);
  assert.deepEqual(JSON.parse(shift.totals).map(x=>[x.method,x.expected,x.counted,x.variance]),
    [['qris',150000,145000,-5000],['transfer',-20000,-15000,5000]]);
  const review={shift_id:id,note:'Bukti sudah diperiksa'};
  reject(act('review_shift',review,91));
  ok(act('review_shift',review));
  reject(act('review_shift',review));
});

run('T35 T36 Simulasi lima giliran terpisah di salinan',({db,act,post,one})=>{
  db.exec('DELETE FROM cash_shifts');
  for(let day=1;day<=5;day++){
    const id=ok(act('open_shift',{opening:100000},91)).id;
    ok(post('finance','',{description:'Uji '+day,amount:day*1000}));
    const total=100000-day*1000;
    ok(act('close_shift',{shift_id:id,counted:total,expected:total},91));
  }
  assert.equal(one('SELECT COUNT(*) n FROM cash_shifts WHERE variance=0').n,5);
});
