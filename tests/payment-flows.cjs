'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const { randomUUID } = require('node:crypto');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const { sandbox } = require('./transactions.cjs');
const { reconcile } = require('../tools/servisku/reconcile.cjs');

function ok(result) {
  assert.equal(result.success,true,result.message);
  return result.data;
}
function reject(result, pattern) {
  assert.equal(result.success,false,result.message);
  if (pattern) assert.match(result.message,pattern);
}
function flow(name, run) {
  test(name, () => sandbox(false, ctx => {
    const { post, db, one, file } = ctx;
    db.exec("INSERT INTO users(id,username,password,full_name,role) VALUES " +
      "(91,'kasir1','-','Kasir fiktif','kasir'), (92,'admin2','-','Admin kedua','admin'),(93,'tek','-','Teknisi','teknisi')");
    const service = (data={}, user=1) => post('kasir','pay',{service_id:1,service_fee:80000,
      payment_method:'tunai',paid_amount:80000,...data},{},'POST',user);
    const sale = (data={}, user=1) => post('sales','pay',{sale_id:1,payment_method:'tunai',paid_amount:80000,...data},{},'POST',user);
    const correction = (data={},user=91) => post('corrections','request',{source:'service',number:'SRV-T04-001',
      request_id:randomUUID(),method:'tunai',reason:'Permintaan uji',evidence:'REF-001',...data},{},'POST',user);
    const decide = (data={},user=1) => post('corrections','decide',{id:1,status:'approved',decision_note:'Bukti sesuai',
      request_id:randomUUID(),...data},{},'POST',user);
    const count = table => one('SELECT count(*) n FROM '+table).n;
    const report = () => reconcile(JSON.parse(execFileSync('php',[path.resolve(__dirname,'../tools/servisku/inspect-copy.php'),
      '--copy',file],{encoding:'utf8',windowsHide:true})));
    const create = () => ok(post('inventory','',{name:'Modul',sku:'T05-SN',has_serial:1,stock:1,
      sell_price:80000,buy_price:50000,serial_numbers:['U-1']}));
    const balance = () => ok(post('inventory','detail',{}, {id:3},'GET')).balance;
    const reserve = () => ok(post('service-details','',{inventory_id:3,quantity:1,used_sn:'U-1'},{service_id:1}));
    const install = () => post('service-details','install',{},{service_id:1,detail_id:1});
    const saleNo = () => one('SELECT sale_number FROM sales_transactions WHERE id=1').sale_number;
    return run({...ctx,service,sale,correction,decide,count,report,create,balance,reserve,install,saleNo});
  }));
}

const dp = {paid_amount:30000,is_dp:1,expected_paid:0,request_id:'pay-dp-001'};
const refund = {amount:30000,kind:'refund_dp',disposition:'lepas_reservasi'};
const item = {kind:'return',line_id:1,expected_returned:0,amount:80000,quantity:1,disposition:'tersedia'};

flow('T18 Servis mengulang hasil awal meski DP sudah dilunasi', ({service,count,one,post}) => {
  reject(service({...dp,request_id:null}),/ID permintaan/);
  const first = ok(service(dp));
  assert.deepEqual(ok(service(dp)),first);
  reject(service({...dp,paid_amount:31000}),/ID permintaan/);
  reject(service(dp,91),/petugas/);
  reject(service({expected_paid:0}),/Saldo/);
  reject(service({expected_version:-1}),/Versi/);
  reject(service({expected_total:79000}),/Total/);
  const paid = ok(service({paid_amount:70000,expected_paid:30000}));
  assert.equal(paid.received,50000);
  assert.equal(paid.kembalian,20000);
  assert.deepEqual(ok(service(dp)),first);
  assert.equal(count('checkout_requests'),2);
  assert.equal(count('payment_journal'),2);
  assert.equal(count('communication_logs'),0);
  assert.equal(one('SELECT SUM(amount) n FROM finance_logs').n,80000);
  reject(post('finance','',{}, {id:1},'DELETE'),/dihapus/);
  reject(post('finance','',{type:'pendapatan',amount:2000,description:'uji'}),/manual/);
});

flow('T18 Dua proses mengirim DP retail yang sama dan hanya satu menerima uang', async ({cart,race,count,one,sale,post}) => {
  ok(cart());
  const data = {sale_id:1,payment_method:'tunai',...dp};
  const [a,b] = await race([{user:1,post:data},{user:1,post:data}]);
  assert.deepEqual(ok(a),ok(b));
  assert.equal(count('sales_payments'),1);
  assert.equal(count('payment_journal'),1);
  assert.equal(one('SELECT paid_total FROM sales_transactions').paid_total,30000);
  reject(sale({expected_paid:0}),/Saldo/);
  reject(sale({discount:2000}),/terkunci/);
  reject(sale({tax:5000}),/terkunci/);
  reject(post('sales','set_customer',{sale_id:1,customer_id:1}),/terkunci/);
  const final = ok(sale({paid_amount:70000}));
  assert.equal(final.change_amount,20000);
  assert.equal(final.received,50000);
  assert.deepEqual(ok(sale(dp)),a.data);
  assert.equal(count('sales_payments'),2);
  assert.equal(count('stock_transactions'),1);
});

flow('T18 Harga dan pelanggan retail berubah sesudah layar dibuka', ({cart,sale,post,count}) => {
  ok(cart());
  const {snapshot} = ok(post('sales','detail',{}, {id:1},'GET'));
  ok(post('sales','set_customer',{sale_id:1,customer_id:1}));
  reject(sale({snapshot}),/keranjang/i);
  reject(sale({expected_total:79999}),/total/i);
  assert.equal(count('checkout_requests'),0);
});

flow('T18 Promo kedaluwarsa sebelum pembayaran dan harga DP lintas hari', ({db,post,cart,sale,count}) => {
  db.exec("INSERT INTO promotions(name,type,min_spend,reward_value) VALUES('Potongan','discount_nominal',75000,10000)");
  ok(cart());
  db.exec('UPDATE promotions SET is_active=0');
  reject(sale({paid_amount:70000,expected_total:70000,discount:10000}),/berubah/);
  assert.equal(count('payment_journal'),0);
  db.exec('UPDATE promotions SET is_active=1');
  ok(sale({...dp,expected_total:70000,discount:10000}));
  db.exec("UPDATE promotions SET is_active=0; UPDATE sales_transactions SET created_at='2025-12-01 00:00:00'");
  const list = ok(post('sales','list',{}, {date:'2026-12-13',include_dp:1},'GET'));
  assert.equal(list.transactions.length,1);
  const final = ok(sale({paid_amount:40000,expected_total:70000,discount:10000}));
  assert.equal(final.payment_status,'lunas');
  assert.equal(final.paid_total,70000);
});

flow('T18 Bukti gagal, nominal pecahan, metode salah dan kelebihan nontunai', ({service,sale,cart,count,post}) => {
  reject(post('kasir','upload-proof',{service_id:1,payment_method:'transfer'}),/unggah/);
  reject(service({payment_method:'qris',receipt_photo:'uploads/tidak-ada.png'}),/bukti/);
  reject(service({payment_method:'transfer',paid_amount:90000}),/melebihi/);
  reject(service({payment_method:'salah'}),/metode/i);
  reject(service({paid_amount:10.5}),/bulat/);
  ok(cart());
  reject(sale({payment_method:'debit',paid_amount:100000}),/melebihi/);
  reject(sale({payment_method:'transfer'}),/bukti/i);
  for (const name of ['finance_logs','sales_payments','payment_journal','checkout_requests','stock_transactions']) {
    assert.equal(count(name),0,name);
  }
});

flow('T19 DP dan nota final terkunci dari kedua jalur sunting', ({service,post,one,db}) => {
  db.exec("UPDATE services SET status='antrian' WHERE id=1");
  ok(service(dp));
  reject(post('services','status',{status:'diambil'},{id:1},'PUT'),/lunas/);
  for (const status of ['dp','lunas']) {
    for (const api of ['services','kasir']) reject(post(api,'',{service_fee:1},{id:1},'PUT'),/terkunci/);
    reject(post('services','status',{status:'batal'},{id:1},'PUT'),/koreksi/);
    reject(post('services','',{}, {id:1},'DELETE'),/koreksi/);
    assert.equal(one('SELECT payment_status FROM services').payment_status,status);
    if (status==='dp') {
      reject(service({service_fee:79000}),/berubah/);
      reject(service({discount:1}),/terkunci/);
      db.exec('UPDATE services SET dp_amount=10000,paid_amount=10000');
      reject(service(),/jurnal/);
      db.exec('UPDATE services SET dp_amount=30000,paid_amount=30000');
      ok(service());
    }
  }
});

for (const channel of ['service','sale']) {
  flow('T17 Gagal pada keuangan, jurnal atau audit membatalkan seluruh pembayaran '+channel, ctx => {
    const {db,cart,count,one} = ctx;
    if (channel==='sale') ok(cart());
    db.exec("INSERT INTO promotions(name,type,min_spend,reward_item_id) VALUES('Hadiah uji','free_item',75000,2)");
    const pay = () => ctx[channel]({request_id:'ulang-setelah-gagal'});
    for (const table of ['finance_logs','payment_journal','audit_logs']) {
      db.exec("CREATE TRIGGER fail BEFORE INSERT ON "+table+" BEGIN SELECT RAISE(ABORT,'uji'); END");
      reject(pay(),/gagal disimpan/);
      db.exec('DROP TRIGGER fail');
      for (const name of ['finance_logs','sales_payments','payment_journal','stock_events','stock_transactions','checkout_requests','service_details']) {
        assert.equal(count(name),0,name);
      }
      assert.equal(one('SELECT SUM(stock) n FROM inventory').n,2);
      assert.equal(count('sales_items'),channel==='service'?0:1);
      assert.equal(one('SELECT paid_amount FROM services').paid_amount,0);
      assert.equal(count("audit_logs WHERE action='payment'"),0);
    }
    const saved = ok(pay());
    assert.deepEqual(ok(pay()),saved);
    assert.equal(count('payment_journal'),1);
    assert.equal(count("audit_logs WHERE action='payment'"),1);
    assert.equal(one('SELECT stock FROM inventory WHERE id=2').stock,0);
  });
}

flow('T20 Retur sebagian dibatasi per baris dan pengulangan tidak menggandakan mutasi', ctx => {
  const {db,post,sale,saleNo,correction,decide,count,one,report} = ctx;
  db.exec('UPDATE inventory SET stock=3 WHERE id=1');
  ok(post('sales','create'));
  ok(post('sales','add_item',{sale_id:1,inventory_id:1,quantity:3}));
  ok(sale({paid_amount:240000}));
  const data = {...item,source:'sale',number:saleNo()};
  reject(correction({...data,quantity:4}),/jumlah/i);
  reject(correction({...data,line_id:30}),/barang/i);
  reject(correction({...data,amount:80001}),/nilai/);
  reject(correction({...data,evidence:''}),/bukti/);
  reject(correction({...data,reason:''}),/alasan/);
  const req = {...data,request_id:'retur-001'};
  const first = ok(correction(req));
  assert.deepEqual(ok(correction(req)),first);
  reject(correction(data),/pengajuan/);
  reject(decide({},91),/admin/);
  const decision = {request_id:'approve-001'};
  const approved = ok(decide(decision));
  assert.deepEqual(ok(decide(decision)),approved);
  reject(decide(),/diputuskan/);
  reject(correction(data),/berubah/);
  assert.equal(one('SELECT stock FROM inventory WHERE id=1').stock,1);
  assert.equal(count("stock_transactions WHERE type='retur'"),1);
  assert.equal(count("finance_logs WHERE type='pengembalian'"),1);
  reject(post('finance','',{}, {id:2},'DELETE'),/dihapus/);
  const doc = ok(post('corrections','lookup',{}, {source:'sale',number:saleNo()},'GET'));
  assert.equal(doc.lines[0].available,2);
  assert.equal(doc.balance,160000);
  ok(correction({...data,quantity:2,amount:160000,expected_returned:1}));
  ok(decide({id:2}));
  assert.equal(one('SELECT paid_total FROM sales_transactions').paid_total,240000);
  assert.equal(count('payment_journal'),1);
  assert.equal(count("stock_transactions WHERE type='retur'"),2);
  assert.equal(report().cash_by_day.reduce((n,r)=>n+r.net,0),0);
  assert.equal(report().absolute_finance_difference,0);
});

flow('T20 Pengembalian DP servis melepas reservasi dan mengarantina part terpasang', ctx => {
  const {post,create,reserve,install,service,correction,decide,one,balance,count} = ctx;
  create(); reserve(); ok(install());
  ok(service({...dp,service_fee:0}));
  reject(correction(refund),/karantina/);
  ok(correction({...refund,disposition:'karantina'}));
  reject(service({service_fee:0}),/pengajuan/);
  ok(decide());
  assert.equal(one('SELECT payment_status FROM services').payment_status,'dikembalikan');
  assert.equal(one('SELECT status FROM services').status,'batal');
  assert.equal(count('service_details'),1);
  assert.equal(balance().quarantine,1);
  assert.equal(balance().available,0);
  assert.equal(count("stock_transactions WHERE type='retur'"),0);
  reject(post('services','status',{status:'antrian'},{id:1},'PUT'));
  reject(decide(),/diputuskan/);
});

flow('T20 DP retail dilepas sekali tanpa menaikkan fisik', ctx => {
  const {post,create,sale,correction,decide,one,balance,saleNo} = ctx;
  create();
  ok(post('sales','create'));
  ok(post('sales','add_item',{sale_id:1,inventory_id:3,quantity:1,serial_number:'U-1'}));
  ok(sale(dp));
  assert.equal(balance().retail,1);
  const data = {...refund,source:'sale',number:saleNo()};
  reject(correction({...data,amount:10000}),/seluruh DP/);
  ok(correction(data));
  reject(sale(),/pengajuan/);
  ok(decide());
  reject(correction(data));
  reject(sale(),/ditutup/);
  assert.equal(balance().physical,1);
  assert.equal(balance().available,1);
  assert.equal(one('SELECT status FROM serial_numbers').status,'tersedia');
  assert.equal(one('SELECT status FROM sales_transactions').status,'voided');
});

flow('T20 Penolakan oleh admin kedua mempertahankan dana dan reservasi', ctx => {
  const {create,reserve,service,install,correction,decide,count,balance} = ctx;
  create(); reserve(); ok(service({...dp,service_fee:0}));
  reject(correction(refund,93),/kasir/);
  ok(correction(refund,1));
  reject(install(),/koreksi/);
  reject(decide(),/sendiri/);
  reject(decide({decision_note:''},92),/catatan/);
  ok(decide({status:'rejected'},92));
  assert.equal(balance().workshop,1);
  assert.equal(count("finance_logs WHERE type='pengembalian'"),0);
  ok(install());
  ok(service({service_fee:0}));
});

flow('T20 Retur bonus tidak menambah uang keluar atau mengubah harga asal', ctx => {
  const {db,one,service,correction,decide,count} = ctx;
  db.exec("INSERT INTO promotions(name,type,min_spend,reward_item_id) VALUES('Bonus','free_item',75000,2)");
  ok(service());
  reject(correction({...item,amount:1}),/nilai/);
  ok(correction({...item,amount:0}));
  ok(decide());
  assert.equal(one('SELECT stock FROM inventory WHERE id=2').stock,1);
  assert.equal(one('SELECT total_bill FROM services WHERE id=1').total_bill,80000);
  assert.equal(count("finance_logs WHERE type='pengembalian'"),0);
  assert.equal(count("stock_transactions WHERE type='retur'"),1);
});

flow('T20 Gagal mencatat retur SN membatalkan perubahan unit hingga admin mencoba lagi', ctx => {
  const {db,create,reserve,service,correction,decide,balance,post,count,one} = ctx;
  create(); reserve(); ok(service({service_fee:0}));
  ok(correction({...item,disposition:'karantina'}));
  db.exec("CREATE TRIGGER fail BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'uji'); END");
  const payload = {request_id:'putusan-ulang'};
  reject(decide(payload),/gagal disimpan/);
  assert.equal(one('SELECT status FROM payment_corrections').status,'pending');
  assert.equal(one('SELECT status FROM serial_numbers').status,'terjual');
  assert.equal(balance().physical,0);
  assert.equal(count("finance_logs WHERE type='pengembalian'"),0);
  db.exec('DROP TRIGGER fail');
  ok(decide(payload));
  assert.equal(balance().physical,1);
  assert.equal(balance().available,0);
  assert.equal(balance().quarantine,1);
  assert.equal(one('SELECT status FROM serial_numbers').status,'karantina');
  const history = ok(post('inventory','serial_history',{}, {id:3,serial_id:1},'GET'));
  assert.equal(history[0].document_number,'Koreksi #1');
  assert.equal(history[1].document_number,'SRV-T04-001');
});
