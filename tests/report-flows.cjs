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
function reject(result) {
  assert.equal(result.success,false,result.message);
}
function flow(name,check) {
  test(name,()=>sandbox(false,ctx=>{
    const {db,one,post,file} = ctx;
    const read = (action,query={})=>ok(post('laporan',action,{},query,'GET'));
    const report = period=>read('ringkasan',{period});
    const csv = period=>post('export','',{}, {type:'finance',period},'GET');
    const inspect = ()=>reconcile(JSON.parse(execFileSync('php',
      [path.resolve(__dirname,'../tools/servisku/inspect-copy.php'),'--copy',file],{encoding:'utf8',windowsHide:true})));
    db.exec("INSERT INTO users(id,username,password,full_name,role) VALUES(91,'kasir','-','Kasir uji','kasir')," +
      "(92,'teknisi','-','Teknisi uji','teknisi'); UPDATE services SET technician_id=92 WHERE id=1;" +
      "INSERT INTO stock_transactions(inventory_id,type,quantity,stock_before,stock_after,user_id) " +
      "SELECT id,'masuk',stock,0,stock,1 FROM inventory");
    const order = () => db.exec("INSERT INTO suppliers(id,name) VALUES(1,'Contoh');" +
      "INSERT INTO purchase_orders(id,po_number,supplier_id,status,created_by,shipping_cost) VALUES(1,'PO-A',1,'ordered',1,10000);" +
      "INSERT INTO purchase_order_items(id,po_id,inventory_id,item_name,quantity,unit_price) VALUES(1,1,2,'Modul',10,6000);INSERT INTO po_approvals(po_id,approved_by,total) VALUES(1,1,70000)");
    const receive = (quantity,expected,key=randomUUID())=>post('purchase-orders','receive_items',{po_id:1,
      request_id:key,evidence:'kiriman-'+expected,expected_received:expected,items:[{item_id:1,received_qty:quantity}]});
    const stamp = () => db.exec("UPDATE payment_journal SET created_at='2026-11-15 15:01:00';" +
      "UPDATE finance_events SET recorded_at='2026-11-15 15:02:00';" +
      "UPDATE payment_corrections SET decided_at='2026-11-15 15:03:00' WHERE status='approved'");
    const correct = (params) => {
      const req=ok(post('corrections','request',{source:'sale',number:one('SELECT sale_number FROM sales_transactions').sale_number,
        reason:'Retur uji',evidence:'U06',method:'tunai',request_id:randomUUID(),...params},{},'POST',91));
      ok(post('corrections','decide',{id:req.id,status:'approved',decision_note:'Sesuai',request_id:randomUUID()}));
    };
    return check({...ctx,read,report,csv,inspect,order,receive,stamp,correct});
  }));
}

flow('U02 U07 Periode lokal 23.59 dan 00.01, metode DP, kembalian dan pengakuan penjualan',
({db,post,pay,read,report,csv})=>{
  ok(pay(100000,300000));
  ok(pay(250000,300000));
  db.exec("UPDATE payment_journal SET created_at='2026-11-30 15:59:00',method='qris' WHERE id=1;" +
          "UPDATE payment_journal SET created_at='2026-11-30 16:01:00' WHERE id=2");
  const first=report('2026-11'), last=report('2026-12');
  assert.deepEqual(ok(post('finance','',{}, {period:'2026-12'},'GET')).map(r=>r.created_at),['2026-12-01 00:01:00']);
  assert.equal(first.timezone,'Asia/Makassar');
  assert.equal(first.received,100000);
  assert.equal(first.revenue,0);
  assert.equal(first.pay_methods[0].payment_method,'qris');
  assert.equal(last.received,200000);
  assert.equal(last.revenue,300000);
  assert.equal(last.change_amount,50000);
  assert.equal(last.pay_methods[0].total,200000);
  assert.equal(last.pay_methods[0].payment_method,'tunai');
  const detail=read('transaksi',{from:'2026-12-01',to:'2026-12-01',status:'lunas',search:'SRV-T04'});
  assert.equal(detail.total_rows,1);
  assert.equal(detail.rows[0].paid_at,'2026-12-01 00:01:00');
  assert.equal(ok(post('kasir','',{}, {date:'2026-12-01'},'GET')).total_revenue,300000);
  assert.match(csv('2026-11'),/23:59:00.*qris.*100000/);
  assert.match(csv('2026-12'),/00:01:00.*250000,50000,200000/);
  reject(post('laporan','ringkasan',{}, {period:'2026-13'},'GET'));
  reject(post('export','',{}, {type:'finance',period:'2026-02x'},'GET'));
});

flow('T21 T22 Penjualan Rp480.000, HPP Rp210.000, hasil usaha Rp220.000 dan PO Rp70.000',
({db,post,pay,one,report,read,order,receive,stamp,inspect,csv})=>{
  db.exec('UPDATE inventory SET buy_price=100000,sell_price=150000 WHERE id=1;' +
      'UPDATE inventory SET buy_price=110000,sell_price=200000 WHERE id=2');
  ok(post('service-details','',{inventory_id:1,quantity:1},{service_id:1}));
  ok(pay(300000,150000));
  ok(post('sales','create'));
  ok(post('sales','add_item',{sale_id:1,inventory_id:2,quantity:1}));
  ok(post('sales','pay',{sale_id:1,paid_amount:180000,discount:20000,payment_method:'tunai'}));
  ok(post('finance','',{description:'Listrik',amount:50000,request_id:'expense-01'}));
  order();ok(receive(10,0));
  assert.equal(one('SELECT buy_price FROM inventory WHERE id=2').buy_price,7000);
  stamp();
  const m=report('2026-11');
  assert.deepEqual([m.pendapatan_servis,m.pendapatan_retail,m.hpp,m.expense,m.gross_profit,m.operating_profit],
    [300000,180000,210000,50000,270000,220000]);
  assert.equal(m.inventory_receipt,70000);
  assert.equal(m.supplier_payment,0);
  const margin=read('profit_margin',{period:'2026-11'});
  assert.equal(margin.summary.total_profit,270000);
  assert.equal(margin.retail.profit,70000);
  assert.equal(margin.rows.length,2);
  assert.ok(margin.rows.every(r=>r.stock_ids && r.finance_log_id));
  const tech=read('technician_performance',{period:'2026-11'}).technicians[0];
  assert.equal(tech.profit,200000);
  const rows=csv('2026-11').split(/\r?\n/).slice(1).map(row=>row.split(','));
  assert.deepEqual([15,16,17,19,20,21].map(i=>rows.reduce((sum,row)=>sum+Number(row[i]),0)),
    [480000,480000,210000,50000,220000,70000]);
  assert.deepEqual(inspect().issues,[]);
});

flow('T22 Bulan khusus retail, bulan khusus biaya, bulan kosong dan kolom CSV',
({retail,cart,post,db,read,report,csv})=>{
  ok(cart()); ok(retail(100000));
  ok(post('finance','',{description:'=CONTOH',amount:12000}));
  db.exec("UPDATE finance_events SET recorded_at='2026-11-01 00:00:00';" +
          "UPDATE payment_journal SET created_at='2026-10-01 00:00:01'");
  const result=read('monthly_comparison',{months:3,period:'2026-12'}).data;
  assert.deepEqual(result.map(r=>[r.month,r.jumlah_servis,r.jumlah_retail,r.laba_bersih]),
    [['2026-10',0,1,30000],['2026-11',0,0,-12000],['2026-12',0,0,0]]);
  assert.equal(report('2026-11').trend.length,12);
  assert.match(csv('2026-11'),/'=CONTOH/);
  assert.equal(ok(post('sales','list',{}, {date:'2026-10-01'},'GET')).income_today,80000);
});

flow('U02 Bonus servis dibebankan sekali saat lunas',({db,pay,stamp,report,one})=>{
  db.exec("INSERT INTO promotions(name,type,min_spend,reward_item_id) VALUES('Hadiah','free_item',75000,2)");
  ok(pay(30000,80000));
  db.exec("UPDATE promotions SET is_active=0");
  ok(pay(50000,80000));
  stamp();
  const m=report('2026-11');
  assert.deepEqual([m.revenue,m.hpp,m.gross_profit],[80000,12000,68000]);
  assert.equal(one("SELECT COUNT(*) n FROM stock_transactions WHERE type='keluar'").n,1);
});

flow('U03 Retur sebagian membalik HPP layak jual, karantina menahan pembalikan',
({db,post,correct,stamp,report,one})=>{
  db.exec('UPDATE inventory SET stock=2,buy_price=60000,sell_price=100000 WHERE id=1');
  ok(post('sales','create'));ok(post('sales','add_item',{sale_id:1,inventory_id:1,quantity:2}));
  ok(post('sales','pay',{sale_id:1,paid_amount:200000,payment_method:'tunai'}));
  const item={kind:'return',line_id:1,quantity:1,amount:100000,disposition:'tersedia',expected_returned:0};
  correct(item);stamp();
  const m=report('2026-11');
  assert.deepEqual([m.refunded,m.net,m.revenue,m.hpp,m.gross_profit],[100000,100000,100000,60000,40000]);
  assert.equal(one('SELECT stock FROM inventory WHERE id=1').stock,1);
  correct({...item,disposition:'karantina',expected_returned:1});
  db.exec("UPDATE payment_corrections SET decided_at='2026-12-01 04:00:00' WHERE id=2");
  const after=report('2026-12');
  assert.deepEqual([after.refunded,after.revenue,after.hpp],[100000,-100000,0]);
});

flow('T21 U03 Penerimaan 4 dan 6, pengulangan, ongkir sekali, pembayaran pemasok terpisah',
({order,receive,one,post,db,stamp,report,inspect,csv})=>{
  order();
  const first=ok(receive(4,0,'po-partial'));
  assert.equal(first.amount,28000);
  assert.deepEqual(ok(receive(4,0,'po-partial')),first);
  reject(receive(4,0));
  reject(receive(7,4));
  reject(post('purchase-orders','update_status',{po_id:1,status:'received'}));
  reject(post('purchase-orders','remove_item',{item_id:1}));
  assert.equal(ok(receive(6,4)).amount,42000);
  assert.equal(one('SELECT stock FROM inventory WHERE id=2').stock,11);
  assert.equal(one('SELECT SUM(amount) n FROM finance_logs').n,70000);
  const data={po_id:1,amount:40000,expected_balance:70000,method:'transfer',evidence:'BUKTI',request_id:'po-pay-001'};
  reject(post('purchase-orders','pay_supplier',data,{},'POST',91));
  const paid=ok(post('purchase-orders','pay_supplier',data));
  assert.equal(paid.remaining,30000);
  assert.deepEqual(ok(post('purchase-orders','pay_supplier',data)),paid);
  reject(post('purchase-orders','pay_supplier',{...data,request_id:randomUUID(),expected_balance:30000}));
  stamp();
  const m=report('2026-11');
  const traces=csv('2026-11').split(/\r?\n/).filter(r=>r.includes(',persediaan,')).map(r=>r.split(',')[7]);
  assert.deepEqual(traces,db.prepare("SELECT id FROM stock_transactions WHERE reference_type='purchase_order' ORDER BY id DESC").all().map(r=>String(r.id)));
  assert.equal(traces.length,2);
  assert.deepEqual([m.inventory_receipt,m.supplier_payment,m.expense,m.hpp,m.operating_profit],[70000,40000,0,0,0]);
  assert.deepEqual(inspect().issues,[]);
  db.exec("UPDATE finance_logs SET amount=amount+2000 WHERE id=1");
  assert.ok(inspect().issues.some(r=>r.type==='po_cost_difference' && r.delta===2000));
});

flow('T21 Ongkir barang gratis dibagi per unit dan tidak dihitung dua kali',({order,receive,one,db,inspect})=>{
  order();
  db.exec('UPDATE purchase_order_items SET unit_price=0');
  assert.equal(ok(receive(4,0)).amount,4000);
  assert.deepEqual(inspect().issues,[]);
  assert.equal(ok(receive(6,4)).amount,6000);
  assert.equal(one('SELECT buy_price FROM inventory WHERE id=2').buy_price,2000);
  assert.deepEqual(inspect().issues,[]);
});

flow('T23 Data lama, pembayaran berlebih, biaya PO lama dan selisih mutasi ditandai tanpa menggeser waktu',
({order,db,inspect,one,report})=>{
  order();
  db.exec("UPDATE services SET paid_amount=90000,total_bill=80000,payment_status='lunas',paid_at='2026-11-30 23:59:00';" +
    "UPDATE purchase_order_items SET received_qty=4;" +
    "INSERT INTO finance_logs(type,description,amount,user_id,created_at) VALUES" +
    "('pengeluaran','Penerimaan PO #PO-A (Partial)',24000,1,'2026-11-30 23:59:00')," +
    "('pendapatan','Transaksi lama',90000,1,'2026-11-30 23:59:00')");
  const found=inspect().issues.map(r=>r.type);
  for(const key of ['service_overpayments','service_journal_difference','po_stock_difference','legacy_po_expense','unlinked_income']) {
    assert.ok(found.includes(key),key);
  }
  const m=report('2026-11');
  assert.deepEqual([m.revenue,m.received,m.expense,m.legacy],[80000,0,0,2]);
  assert.equal(one('SELECT paid_at FROM services').paid_at,'2026-11-30 23:59:00');
});

flow('T21 Pengulangan beban dan kegagalan audit penghapusan bersifat atomik',({db,one,post})=>{
  const body={amount:15000,description:'Listrik',method:'tunai',request_id:'expense-audit'};
  const first=ok(post('finance','',body));
  assert.deepEqual(ok(post('finance','',body)), first);
  assert.equal(one('SELECT SUM(amount) AS total FROM finance_logs').total,15000);
  const remove=()=>post('finance','',{},{id:first.id},'DELETE');
  db.exec("CREATE TRIGGER fail BEFORE INSERT ON audit_logs WHEN NEW.action='delete' BEGIN SELECT RAISE(ABORT,'uji'); END;");
  reject(remove());
  assert.equal(one('SELECT COUNT(*) AS n FROM finance_events').n,1);
  db.exec('DROP TRIGGER fail');
  ok(remove());
  assert.equal(one('SELECT COUNT(*) AS n FROM finance_events').n,0);
});

flow('U02 Tagihan nol di kedua kasir tanpa kas semu atau mutasi ganda',({pay,cart,post,one,report,stamp,inspect})=>{
  ok(pay(0,0));
  ok(cart());
  const body={sale_id:1,paid_amount:0,discount:80000,payment_method:'tunai',expected_total:0,request_id:'zero-sale'};
  reject(post('sales','pay',{...body,paid_amount:1000}));
  const saved=ok(post('sales','pay',body));
  assert.deepEqual(ok(post('sales','pay',body)),saved);
  stamp();
  const m=report('2026-11');
  assert.deepEqual([m.revenue,m.received,m.hpp,m.count],[0,0,50000,2]);
  assert.equal(one("SELECT COUNT(*) n FROM stock_transactions WHERE type='keluar'").n,1);
  assert.deepEqual(inspect().issues,[]);
});
