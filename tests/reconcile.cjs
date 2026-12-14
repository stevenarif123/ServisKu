'use strict';
const { reconcile } = require('../tools/servisku/reconcile.cjs');
function check(ok, name) {
  if (!ok) throw new Error(name);
  console.log('OK ' + name);
}

const dp = {
  id:1, service_id:45, sale_id:null, method:'tunai', created_at:'2026-11-30 15:59:00',
  received:100000, finance_amount:100000, tendered:100000, change_amount:0
};
const final = { ...dp, id:2, created_at:'2026-11-30 16:01:00', received:200000, finance_amount:200000,
  tendered:250000, change_amount:50000 };
const retail = { ...dp, id:3, sale_id:54, service_id:null, linked_sale_id:54, retail_amount:100000, method:'QRIS' };
const ok = {
  integrity:true, foreign_key_conflicts:0, stock:[{id:4,physical:1,workshop:1,retail:0,available:0}],
  invalid_reservations:[], serial_conflicts:[], service_gifts_charged:[], retail_gifts_charged:[], retail_overpayments:[],
  service_overpayments:[],service_journal_difference:[],retail_journal_difference:[],unlinked_income:[],
  legacy_po_expense:[],po_stock_difference:[],po_cost_difference:[],
  journal:[dp,final,retail], corrections:[], stock_reconstruction:[], serial_balances:[], serial_ownership:[], unverified_parts:[]
};
const report = reconcile(ok);
for (const [type,field] of Object.entries({service_overpayments:'excess',service_journal_difference:'delta',
  retail_journal_difference:'delta',unlinked_income:'amount',legacy_po_expense:'amount',
  po_stock_difference:'affected',po_cost_difference:'delta'})) {
  const issue = reconcile({...ok,[type]:[{[field]:100}]}).issues[0];
  check(issue.type===type && issue.delta===100,type);
}
const refund = {id:1,kind:'return',sale_id:54,service_id:null,requested_by:1,decided_by:2,method:'tunai',
  amount:45000,finance_amount:45000,finance_type:'pengembalian',returns_count:1,decided_at:'2026-12-02 17:00:00'};
const corrected = reconcile({...ok,corrections:[refund]});
check(!corrected.issues.length && corrected.cash_by_day.some(g=>g.day==='2026-12-03' && g.net===-45000 &&
  g.refunded===45000 && g.method==='tunai' && g.channel==='retail'),'Retur dibukukan pada hari persetujuan');
const bad = reconcile({...ok,corrections:[{...refund,amount:120000,returns_count:2},{...refund,decided_by:1}]});
for (const type of ['refund_balance','return_stock','refund_finance','invalid_correction']) {
  check(bad.issues.some(r=>r.type===type),type);
}
check(!report.issues.length && !report.missing.length, 'Data seimbang');
const stock = [{id:4,physical:4,available:1,workshop:0,retail:1,installed:1,quarantine:1}];
const serial_balances = [{inventory_id:4,available:1,reserved:1,installed:1,quarantine:1,invalid:0}];
check(!reconcile({...ok,stock,serial_balances}).issues.length,'Karantina dan pemasangan dipisahkan dari stok bebas');
const history = reconcile({...ok,stock,serial_balances:[{...serial_balances[0],available:2}],
  unverified_parts:[{service_id:1,affected:1}],
  stock_reconstruction:[{inventory_id:4,opening:2,expected:3,physical:4,movements:2,invalid:1},
    {inventory_id:5,opening:null,expected:null,physical:1,movements:0,invalid:0}]});
for (const type of ['unverified_opening','stock_difference','invalid_movements','no_movements','serial_balance','unverified_parts']) {
  check(history.issues.some(r=>r.type===type),type);
}
check(reconcile({...ok,serial_conflicts:[{inventory_id:4,affected:2}]}).issues[0].delta===2,'SN perlu ditinjau');
check(reconcile({...ok,serial_conflicts:null}).missing.includes('serial_conflicts'),'Skema serial tidak dikenali');
check(report.cash_by_day.length === 3, 'Pemisahan kanal dan metode');
const service = report.cash_by_day.filter(g => g.channel==='service');
check(service[0].day==='2026-11-30' && service[0].received===100000, 'DP pada pukul 23.59 WITA');
check(service[1].day==='2026-12-01' && service[1].received===200000 && service[1].change===50000, 'Pelunasan pukul 00.01 WITA');
const other = reconcile(ok, 'Asia/Jakarta').cash_by_day.find(g => g.channel==='service');
check(other.count===2 && other.received===300000 && other.tendered===350000, 'Batas hari mengikuti zona laporan');
const mixed = reconcile({...ok, journal:[{...dp, finance_amount:120000}, {...final, finance_amount:180000}]});
check(mixed.issues.length===2 && mixed.absolute_finance_difference===40000, 'Selisih berlawanan tidak saling menghapus');
const old = reconcile({...ok, journal:null, retail_gifts_charged:null});
check(old.missing.length===2 && old.absolute_finance_difference===null, 'Tabel lama yang tidak tersedia ditandai');
const broken = reconcile({...ok, stock:[{id:2,physical:1,workshop:1,retail:1,available:-1}],
  journal:[{...retail, linked_sale_id:12}, {...final, method:'transfer'}, {...dp,created_at:'2026-02-30 01:00:00'}],
  service_gifts_charged:[{service_id:1,line_amount:25000}], retail_overpayments:[{sale_id:2,excess:20000}]});
for (const name of ['overbooked','retail_payment','method','unknown_time','service_gifts_charged','retail_overpayments']) {
  check(broken.issues.some(item => item.type===name), name);
}
const invalid = reconcile({...ok, journal:[{...dp, tendered:99999},{...retail, service_id:3}]});
check(invalid.issues.length===2 && !invalid.cash_by_day.length, 'Sumber dan nominal rusak dipisahkan dari rekap');
