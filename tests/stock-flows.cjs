'use strict';

const assert = require('node:assert/strict');
const { test } = require('node:test');
const { sandbox } = require('./transactions.cjs');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const fs = require('node:fs');
const os = require('node:os');
const backup = require('../tools/servisku/backup.cjs');

function ok(response) {
  assert.equal(response.success, true, response.message);
  return response.data;
}
function reject(response, reason) {
  assert.equal(response.success, false, response.message);
  if (reason) assert.match(response.message, reason);
}

function flow(name, run) {
  test(name, () => sandbox(false, ctx => {
    const { db, one, post, file } = ctx;
    db.exec("INSERT INTO users(id,username,password,full_name,role) VALUES " +
      "(91,'kasir1','-','Kasir uji 1','kasir'), (92,'kasir2','-','Kasir uji 2','kasir'), (93,'teknisi1','-','Teknisi uji','teknisi')");
    db.exec('UPDATE services SET technician_id=93 WHERE id=1');
    const create = (sns, stock=sns.length) => post('inventory','',{
      name:'Modul', sku:'T04-3', has_serial:1, stock, sell_price:80000, buy_price:50000, serial_numbers:sns
    });
    const reserve = (sn='U-1', quantity=1) => post('service-details','',{inventory_id:3,used_sn:sn,quantity},{service_id:1},'POST',93);
    const part = (id, install=false) => post('service-details',install?'install':'',{},
      {service_id:1, detail_id:id},install?'POST':'DELETE',93);
    const status = (value,disposition) => post('services','status',{status:value,disposition},{id:1},'PUT',93);
    const draft = (user=91) => ok(post('sales','create',{}, {},'POST',user)).id;
    const add = (sale, sn='U-1', user=91) => post('sales','add_item',
      {sale_id:sale, inventory_id:3, serial_number:sn, quantity:1}, {}, 'POST',user);
    const salePay = (sale, paid=80000, dp=false) => post('sales','pay',
      {sale_id:sale, payment_method:'tunai', paid_amount:paid,is_dp:dp}, {}, 'POST',91);
    const stock = (action,sns,quantity=sns.length) => post('inventory',action,{quantity,serial_numbers:sns},{id:3});
    const unit = () => one("SELECT * FROM serial_numbers WHERE inventory_id=3 AND serial_number='U-1'");
    const balance = () => ok(post('inventory','detail',{}, {id:3},'GET')).balance;
    const inspect = () => JSON.parse(execFileSync('php',[path.resolve(__dirname,'../tools/servisku/inspect-copy.php'),
      '--copy',file],{encoding:'utf8',windowsHide:true}));
    return run({...ctx,create,reserve,part,status,draft,add,salePay,stock,unit,balance,inspect});
  }));
}

flow('A06 Pembatalan, pelepasan sekali, DP retail dan pelunasan', ({one,create,reserve,status,draft,add,salePay,unit,balance,post,pay}) => {
  ok(create(['U-1','U-2']));
  const sale = draft();
  ok(add(sale));
  reject(add(sale,' u-1 '), /keranjang/i);
  reject(post('sales','update_item_qty',{sale_id:sale,item_id:1,quantity:2}), /seri/i);
  reject(reserve('',1), /seri/i);
  reject(reserve('U-1',2), /seri/i);
  ok(reserve(' u-1 '));
  assert.equal(unit().status,'dipesan');
  assert.equal(unit().sold_at,null);
  assert.equal(balance().workshop,1);
  reject(salePay(sale), /seri/i);
  assert.equal(one('SELECT count(*) n FROM payment_journal').n,0);
  ok(status('batal'));
  assert.equal(unit().status,'tersedia');
  assert.equal(balance().available,2);
  reject(reserve());
  reject(pay(80000,0),/dibatalkan/);
  ok(salePay(sale,30000,true));
  assert.equal(unit().status,'dipesan');
  assert.equal(balance().retail,1);
  reject(status('batal'));
  assert.equal(unit().status,'dipesan');
  reject(status('dikerjakan'));
  reject(reserve(), /ditutup|dibatalkan/i);
  ok(salePay(sale,50000));
  assert.equal(unit().status,'terjual');
  assert.equal(balance().available,1);
  reject(reserve(), /ditutup|dibatalkan/i);
  assert.equal(one("SELECT COUNT(*) n FROM stock_events WHERE kind='dilepas'").n,1);
  assert.equal(one("SELECT SUM(quantity) n FROM stock_transactions WHERE reference_type='sale'").n,1);
  assert.equal(one('SELECT SUM(received) n FROM payment_journal').n,80000);
  const history = ok(post('inventory','serial_history',{}, {id:3,serial_id:unit().id},'GET'));
  assert.deepEqual(history.map(e=>e.kind),['terjual','dipesan','dilepas','dipesan','masuk']);
  assert.equal(history[2].document_number,'SRV-T04-001');
  reject(post('inventory','serial_history',{}, {id:2,serial_id:unit().id},'GET'));
});

flow('A06 SN bukan milik nota dan data lama tidak dilepas otomatis', ({db,create,reserve,status,unit,inspect,one,pay}) => {
  ok(create(['U-1']));
  ok(reserve());
  db.exec("UPDATE stock_events SET reference_id=95 WHERE kind='dipesan'");
  assert.deepEqual(inspect().serial_ownership,[{inventory_id:3,affected:1}]);
  reject(status('batal'), /terikat/i);
  reject(pay(80000,0), /terikat/i);
  assert.equal(unit().status,'dipesan');
  assert.equal(one('SELECT count(*) n FROM payment_journal').n,0);
  db.exec("UPDATE service_details SET stock_state=NULL; UPDATE serial_numbers SET status='terjual',sold_service_id=1");
  reject(status('batal'), /lama/i);
  const report = inspect();
  assert.deepEqual(report.unverified_parts,[{service_id:1,affected:1}]);
  assert.equal(unit().status,'terjual');
  assert.equal(one('SELECT count(*) n FROM service_details').n,1);
});

flow('A06 Pemasangan, pembatalan dan karantina tidak menambah stok bebas', ({create,reserve,part,status,balance,stock,unit,inspect}) => {
  ok(create(['U-1']));
  const id = ok(reserve()).detail_id;
  ok(part(id,true));
  reject(part(id,true), /dipasang/i);
  assert.deepEqual(balance(),{id:3,physical:1,workshop:0,retail:0,installed:1,quarantine:0,available:0});
  reject(status('batal'), /karantina/i);
  assert.equal(unit().status,'terpasang');
  ok(status('batal','karantina'));
  assert.deepEqual(balance(),{id:3,physical:1,workshop:0,retail:0,installed:0,quarantine:1,available:0});
  assert.equal(unit().status,'karantina');
  reject(stock('stock_out',['U-1']),/stok/i);
  assert.equal(inspect().stock.find(row=>row.id===3).quarantine,1);
});

flow('A06 Hapus part, kunci DP dan catat satu penjualan servis', ({one,create,reserve,part,pay,status,unit,balance}) => {
  ok(create(['U-1']));
  const first = ok(reserve()).detail_id;
  ok(part(first));
  reject(part(first));
  assert.equal(unit().status,'tersedia');
  const second = ok(reserve()).detail_id;
  ok(pay(30000,0));
  ok(part(second,true));
  assert.equal(one('SELECT total_bill FROM services WHERE id=1').total_bill,80000);
  reject(part(second));
  reject(status('batal'), /koreksi/i);
  assert.equal(unit().status,'terpasang');
  ok(pay(50000,0));
  reject(part(second));
  reject(pay(50000,0));
  assert.equal(unit().status,'terjual');
  assert.equal(unit().sold_service_id,1);
  assert.equal(balance().physical,0);
  assert.equal(one("SELECT COUNT(*) n FROM stock_transactions WHERE reference_type='service'").n,1);
});

flow('A06 Kegagalan log membatalkan pelepasan dan penghapusan rincian', ({create,reserve,db,status,unit,balance,post}) => {
  ok(create(['U-1']));
  ok(reserve());
  reject(status('antrian'));
  db.exec("UPDATE services SET status='antrian' WHERE id=1");
  db.exec("CREATE TRIGGER fail BEFORE INSERT ON service_logs BEGIN SELECT RAISE(ABORT,'simulasi gagal'); END");
  reject(status('batal'));
  assert.equal(unit().status,'dipesan');
  assert.equal(balance().available,0);
  db.exec('DROP TRIGGER fail');
  ok(post('services','',{}, {id:1}, 'DELETE'));
  assert.equal(unit().status,'tersedia');
  assert.equal(balance().available,1);
  reject(reserve());
});

flow('T15 Stok awal, masuk, keluar, penyesuaian dan PO divalidasi per SN', ({create,db,one,post,stock,balance,unit,reserve,inspect}) => {
  reject(create(['U-1'],2),/jumlah/i);
  reject(create(['U-1',' u-1 ']),/seri/i);
  assert.equal(one('SELECT COUNT(*) n FROM stock_transactions').n,0);
  ok(create(['U-1']));
  reject(stock('stock_in',['u-1']),/seri/i);
  reject(stock('stock_in',['U-2'],2),/jumlah/i);
  ok(stock('stock_in',['U-2']));
  ok(reserve());
  reject(stock('stock_out',['U-1']),/seri/i);
  reject(post('inventory','',{has_serial:0},{id:3},'PUT'),/pelacakan/i);
  ok(stock('stock_adjust',['U-2'],1));
  assert.equal(unit().status,'dipesan');
  assert.equal(balance().available,0);
  db.exec("INSERT INTO suppliers(id,name) VALUES(1,'Uji');" +
    "INSERT INTO purchase_orders(id,po_number,supplier_id,status,created_by) VALUES(1,'PO-UJI',1,'ordered',1);" +
    "INSERT INTO purchase_order_items(id,po_id,inventory_id,item_name,quantity,unit_price) VALUES(1,1,3,'Modul',2,50000);INSERT INTO po_approvals(po_id,approved_by,total) VALUES(1,1,100000)");
  const receive = sns => post('purchase-orders','receive_items',{po_id:1,evidence:'bukti-001',request_id:'po-test-'+sns.join('-'),expected_received:0,items:[{item_id:1,received_qty:2,serial_numbers:sns}]});
  reject(receive(['U-3']),/jumlah/i);
  assert.equal(one('SELECT received_qty FROM purchase_order_items').received_qty,0);
  assert.equal(balance().physical,1);
  ok(receive(['U-3','U-4']));
  ok(receive(['U-3','U-4']));
  assert.equal(balance().physical,3);
  assert.equal(one('SELECT SUM(amount) n FROM finance_logs').n,100000);
  const report = inspect();
  assert.equal(JSON.stringify(report).includes('U-1'),false);
  assert.deepEqual(report.stock_reconstruction.find(r=>r.inventory_id===3),
    {inventory_id:3,opening:0,expected:3,physical:3,movements:4,invalid:0});
  assert.deepEqual(report.serial_balances[0],{inventory_id:3,available:2,reserved:1,installed:0,quarantine:0,invalid:0});
  assert.deepEqual(report.serial_ownership,[]);
  db.exec('UPDATE stock_transactions SET stock_before=99 WHERE id=2; UPDATE inventory SET stock=5 WHERE id=3');
  const damaged = inspect().stock_reconstruction.find(r=>r.inventory_id===3);
  assert.equal(damaged.invalid,1);
  assert.equal(damaged.expected,3);
  assert.equal(damaged.physical,5);
  assert.equal(one('SELECT stock FROM inventory WHERE id=3').stock,5);
});

flow('T16 Dua proses kasir memperebutkan satu unit berserial', async ({one,create,draft,add,race,unit,balance}) => {
  ok(create(['U-1']));
  const requests = [91,92].map(user => {
    const sale = draft(user);
    ok(add(sale,'U-1',user));
    return {user,post:{sale_id:sale,paid_amount:80000,payment_method:'tunai'}};
  });
  const results = await race(requests);
  assert.equal(results.filter(r=>r.success).length,1,JSON.stringify(results));
  reject(results.find(r=>!r.success),/stok/i);
  const winner = requests[results.findIndex(r=>r.success)];
  assert.equal(unit().status,'terjual');
  assert.equal(balance().physical,0);
  assert.equal(one("SELECT COUNT(*) n FROM sales_transactions WHERE payment_status='belum_bayar' AND paid_total=0").n,1);
  assert.equal(one("SELECT COUNT(*) n FROM stock_transactions WHERE reference_type='sale'").n,1);
  assert.equal(one("SELECT reference_id FROM stock_events WHERE kind='terjual'").reference_id,winner.post.sale_id);
  for (const table of ['sales_payments','finance_logs','payment_journal']) {
    assert.equal(one('SELECT COUNT(*) n FROM '+table).n,1);
  }
  assert.equal(one('SELECT received_by FROM payment_journal').received_by,winner.user);
});

flow('T13 Pemulihan terpisah dan rekonsiliasi v7 beserta lampiran', async ({db,file,create,reserve,part,pay,post}) => {
  const source = path.dirname(path.dirname(file));
  assert.ok(fs.existsSync(path.join(source,'.synthetic-servisku')));
  fs.writeFileSync(path.join(source,'uploads','bukti.png'),'lampiran fiktif',{flag:'wx'});
  db.exec("UPDATE services SET signature='uploads/bukti.png' WHERE id=1;" +
    "INSERT INTO stock_transactions(inventory_id,type,quantity,stock_before,stock_after,reference_type,user_id) " +
    "SELECT id,'masuk',stock,0,stock,'initial',1 FROM inventory");
  ok(create(['U-1']));
  ok(part(ok(reserve()).detail_id,true));
  ok(pay(80000,0));
  ok(post('corrections','request',{source:'service',number:'SRV-T04-001',request_id:'restore-request',
    method:'tunai',kind:'return',line_id:1,quantity:1,amount:60000,expected_returned:0,
    reason:'Retur uji',evidence:'REF-001',disposition:'karantina'},{},'POST',91));
  ok(post('corrections','decide',{id:1,status:'approved',decision_note:'Uji',request_id:'restore-decision'}));
  const tmp = fs.realpathSync(os.tmpdir());
  const base = fs.mkdtempSync(path.join(tmp,'servisku-v7-'));
  try {
    const dest = path.join(base,'backup');
    const target = path.join(base,'restore');
    fs.mkdirSync(dest);
    fs.mkdirSync(target);
    const saved = await backup.create(source,dest);
    const restored = backup.restoreTest(source,dest,saved.id,target);
    const copy = path.join(restored.output,'database','servisku.db');
    assert.equal(fs.readFileSync(path.join(restored.output,'uploads','bukti.png'),'utf8'),'lampiran fiktif');
    const run = (bin,script,args) => JSON.parse(execFileSync(bin,[path.resolve(__dirname,'../tools/servisku',script),...args],
      {encoding:'utf8',windowsHide:true}));
    const schema = run('php','migrate.php',['--check',copy]).schema;
    assert.equal(schema.version,7);
    assert.equal(schema.status,'current');
    const report = run(process.execPath,'reconcile.cjs',['--copy',copy,'Asia/Makassar']);
    assert.deepEqual(report.issues,[]);
    assert.deepEqual(report.missing,[]);
    assert.equal(report.cash_by_day.reduce((n,g)=>n+g.received,0),80000);
    assert.equal(report.cash_by_day.reduce((n,g)=>n+g.refunded,0),60000);
    assert.equal(report.cash_by_day.reduce((n,g)=>n+g.net,0),20000);
    assert.equal(report.absolute_finance_difference,0);
    const { DatabaseSync } = require('node:sqlite');
    const read = new DatabaseSync(copy,{readOnly:true});
    try {
      assert.deepEqual(read.prepare('SELECT kind FROM stock_events ORDER BY id').all().map(r=>r.kind),
        ['masuk','dipesan','terpasang','terjual','karantina']);
      assert.equal(read.prepare('SELECT COUNT(*) n FROM checkout_requests WHERE response IS NOT NULL').get().n,3);
    } finally { read.close(); }
  } finally {
    const checked = fs.realpathSync(base);
    assert.equal(path.dirname(checked),tmp);
    assert.ok(path.basename(checked).startsWith('servisku-v7-'));
    fs.rmSync(checked,{recursive:true,force:true});
  }
});
