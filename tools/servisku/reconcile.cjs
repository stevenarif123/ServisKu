'use strict';

// Semua waktu dalam payment_journal berasal dari CURRENT_TIMESTAMP SQLite (UTC).
// Catatan lama tanpa informasi waktu yang pasti tidak disertakan dalam arus kas.
function reconcile(input, zone = 'Asia/Makassar') {
  const clock = new Intl.DateTimeFormat('en-US', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit' });
  function dayOf(s) {
    if (!/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(s)) return null;
    const utc = s.replace(' ', 'T') + 'Z';
    const d = new Date(utc);
    if (!Number.isFinite(d.valueOf()) || d.toISOString().replace('.000Z', 'Z') !== utc) return null;
    const parts = Object.fromEntries(clock.formatToParts(d).map(p => [p.type, p.value]));
    return [parts.year, parts.month, parts.day].join('-');
  }
  const issues = [], missing = [], totals = new Map();
  const flag = (type, source, id, delta = null) => issues.push({ type, source, id, delta });
  if (!input.integrity) flag('integrity', 'db', null);
  if (input.foreign_key_conflicts) flag('foreign_keys', 'db', null, input.foreign_key_conflicts);
  const stocks = new Map(input.stock.map(row => [row.id,row]));
  for (const row of input.stock) {
    const { installed = 0, quarantine = 0 } = row;
    if (![row.physical, row.workshop, row.retail, row.available, installed, quarantine].every(Number.isSafeInteger)
        || Math.min(row.workshop,row.retail,installed,quarantine) < 0
        || row.available !== row.physical - row.workshop - row.retail - installed - quarantine) {
      flag('invalid_balance', 'inventory', row.id);
    } else if (row.available < 0) flag('overbooked', 'inventory', row.id, row.available);
  }
  if (input.stock_reconstruction == null) missing.push('stock_reconstruction');
  for (const row of input.stock_reconstruction ?? []) {
    const id = row.inventory_id;
    if (!row.movements && row.physical) flag('no_movements','inventory',id,row.physical);
    if (row.opening) flag('unverified_opening','inventory',id,row.opening);
    if (row.invalid) flag('invalid_movements','inventory',id,row.invalid);
    if (row.expected !== null && row.expected !== row.physical) {
      flag('stock_difference','inventory',id,row.physical-row.expected);
    }
  }
  if (input.serial_balances == null) missing.push('serial_balances');
  for (const sn of input.serial_balances ?? []) {
    const row = stocks.get(sn.inventory_id);
    if (!row || sn.invalid || sn.available !== row.available || sn.reserved !== row.workshop + row.retail
        || sn.installed !== row.installed || sn.quarantine !== row.quarantine) {
      flag('serial_balance','inventory',sn.inventory_id);
    }
  }
  for (const row of input.invalid_reservations) flag('invalid_reservation', 'service', row.service_id);
  for (const [key, source, field, amount] of [
    ['serial_conflicts','inventory','inventory_id','affected'],
    ['serial_ownership','inventory','inventory_id','affected'],
    ['unverified_parts','service','service_id','affected'],
    ['service_gifts_charged','service','service_id','line_amount'],
    ['retail_gifts_charged','retail','sale_id','line_amount'],
    ['retail_overpayments','retail','sale_id','excess'],
    ['service_overpayments','service','service_id','excess'],
    ['service_journal_difference','service','service_id','delta'],
    ['retail_journal_difference','retail','sale_id','delta'],
    ['unlinked_income','finance','finance_id','amount'],
    ['legacy_po_expense','finance','finance_id','amount'],
    ['po_stock_difference','purchase_order','po_id','affected'],
    ['po_cost_difference','purchase_order','po_id','delta']
  ]) {
    if (input[key] == null) missing.push(key);
    else for (const row of input[key]) flag(key, source, row[field], row[amount]);
  }
  let absoluteFinanceDifference = 0;
  const balances = new Map();
  function groupFor(day, channel, method) {
    const key = JSON.stringify([day,channel,method]);
    if (!totals.has(key)) totals.set(key, {day,channel,method,count:0,tendered:0,received:0,change:0,refunded:0,net:0});
    return totals.get(key);
  }
  if (input.journal == null) missing.push('journal');
  for (const entry of input.journal ?? []) {
    const { id, service_id, sale_id, received, tendered, change_amount } = entry;
    if ((service_id == null) === (sale_id == null)) {
      flag('invalid_source', 'journal', id);
      continue;
    }
    if (![tendered, received, change_amount].every(v => Number.isSafeInteger(v) && v >= 0)
        || tendered !== received + change_amount) {
      flag('invalid_amount', 'journal', id);
      continue;
    }
    const method = String(entry.method ?? '').trim().toLowerCase();
    if (!method || (!['cash','tunai'].includes(method) && change_amount > 0)) flag('method', 'journal', id);
    const diff = received - (entry.finance_amount ?? 0);
    if (diff !== 0) {
      absoluteFinanceDifference += Math.abs(diff);
      flag('finance_amount', 'journal', id, diff);
    }
    if (sale_id != null && (entry.linked_sale_id !== sale_id || entry.retail_amount !== received)) {
      flag('retail_payment', 'journal', id);
    }
    const day = dayOf(entry.created_at);
    if (!day) {
      flag('unknown_time', 'journal', id);
      continue;
    }
    const channel = sale_id == null ? 'service' : 'retail';
    const key = channel + ':' + (service_id ?? sale_id);
    balances.set(key, (balances.get(key) ?? 0) + received);
    const group = groupFor(day, channel, method);
    group.count++;
    group.tendered += tendered;
    group.received += received;
    group.change += change_amount;
    group.net += received;
  }
  if (input.corrections == null) missing.push('corrections');
  for (const row of input.corrections ?? []) {
    const {id, service_id, sale_id, amount, method} = row;
    const day = dayOf(row.decided_at);
    if (!day || !method || !row.decided_by || row.requested_by === row.decided_by ||
        (service_id == null) === (sale_id == null) || !Number.isSafeInteger(amount) || amount < 0) {
      flag('invalid_correction','correction',id);
      continue;
    }
    if (row.returns_count !== (row.kind === 'return' ? 1 : 0)) flag('return_stock','correction',id);
    const diff = amount - (row.finance_amount ?? 0);
    if (diff !== 0 || (amount > 0 && row.finance_type !== 'pengembalian')) {
      absoluteFinanceDifference += Math.abs(diff);
      flag('refund_finance','correction',id,diff);
    }
    const channel = sale_id == null ? 'service' : 'retail';
    const key = channel + ':' + (service_id ?? sale_id);
    const balance = (balances.get(key) ?? 0) - amount;
    if (balance < 0 || (row.kind === 'refund_dp' && balance !== 0)) flag('refund_balance','correction',id,balance);
    balances.set(key, balance);
    const group = groupFor(day, channel, method);
    group.refunded += amount;
    group.net -= amount;
  }
  return {
    zone, inventory_count: input.stock.length, missing, issues,
    stock_reconstruction: input.stock_reconstruction ?? null,
    absolute_finance_difference: input.journal == null ? null : absoluteFinanceDifference,
    cash_by_day: [...totals.values()].sort((a,b) => a.day.localeCompare(b.day))
  };
}

module.exports = { reconcile };

if (require.main === module) {
  const { execFileSync } = require('node:child_process');
  const path = require('node:path');
  const [flag, file, zone, ...extra] = process.argv.slice(2);
  if (flag !== '--copy' || !file || extra.length) {
    console.error('Gunakan node tools/servisku/reconcile.cjs --copy <salinan.sqlite> [zona-toko]');
    process.exitCode = 2;
  } else {
    try {
      const data = execFileSync('php', [path.join(__dirname,'inspect-copy.php'), '--copy', path.resolve(file)],
        {encoding:'utf8', windowsHide:true, maxBuffer:64 * 1024 * 1024, stdio:['ignore','pipe','inherit']});
      const report = reconcile(JSON.parse(data), zone);
      console.log(JSON.stringify(report, null, 2));
      if (report.missing.length || report.issues.length) process.exitCode = 1;
    } catch (error) {
      console.error('Rekonsiliasi tidak selesai. Periksa salinan, zona, dan konfigurasi PHP.');
      process.exitCode = 2;
    }
  }
}
