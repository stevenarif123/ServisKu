'use strict';

// T04. Jalankan sebagai CLI, bukan melalui web server. Seluruh uji memakai
// direktori baru, sesi fiktif, PHP lokal dan SQLite sintetis tanpa data toko.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { spawnSync, spawn } = require('node:child_process');
const { DatabaseSync } = require('node:sqlite');
const assert = require('node:assert/strict');
const { randomUUID } = require('node:crypto');
const { core } = require('../tools/servisku/release.cjs');
const PROJECT = fs.realpathSync(path.resolve(__dirname, '..'));

const phpBootstrap = [
  '$root = realpath(getcwd());',
  'if (!$root || !is_file($root."/.synthetic-servisku")) exit(81);',
  'session_save_path($root."/storage/sessions");',
  'session_start();',
  '$_SESSION = ["user_id"=>1, "role"=>"admin", "full_name"=>"Kasir fiktif"];',
  '$_SERVER["HTTP_HOST"] = "localhost";',
  '$_SERVER["REMOTE_ADDR"] = "127.0.0.1";',
  '$_SERVER["SCRIPT_NAME"] = "/".$argv[1];',
  '$_SERVER["REQUEST_URI"] = "/".$argv[1];',
  '$payload = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);',
  '$_SERVER["REQUEST_METHOD"] = $payload["method"] ?? "POST";',
  '$_SESSION["user_id"] = $payload["user"] ?? 1;',
  'if (isset($payload["lane"])) {',
  '  if (!is_file($root."/database/servisku.db")) exit(82);',
  '  $lane=(int)$payload["lane"]; touch($root."/ready-".$lane);',
  '  $until=microtime(true)+8;',
  '  while (!is_file($root."/ready-".(1-$lane))) { if(microtime(true)>$until) exit(83); usleep(1000); }',
  '}',
  '$_GET = $payload["get"]; $_POST = $payload["post"];',
  'if ($argv[1]==="init") {',
  '  require $root."/includes/db.php";',
  '  if (realpath(dirname(DB_PATH)) !== realpath($root."/database")) exit(82);',
  '  db(); echo "READY";',
  '} else { require $root."/".$argv[1]; }'
].join('\n');

function phpJob(root, script) {
  const disabled = ['curl_exec', 'curl_multi_exec', 'fsockopen', 'pfsockopen',
    'stream_socket_client', 'socket_connect', 'socket_sendto', 'mail', 'exec',
    'system', 'shell_exec', 'proc_open', 'popen', 'passthru'];
  const args = ['-d', 'open_basedir=' + root, '-d', 'allow_url_fopen=0',
    '-d', 'disable_functions=' + disabled.join(','), '-d', 'session.use_cookies=0',
    '-d', 'session.save_handler=files', '-d', 'log_errors=0', '-d', 'display_errors=1',
    '-r', phpBootstrap, '--', script];
  const env = {};
  for (const k of ['PATH', 'SystemRoot', 'WINDIR', 'COMSPEC', 'PATHEXT'])
    if (process.env[k]) env[k] = process.env[k];
  return {args, options:{
    cwd: root, encoding: 'utf8',
    env: { ...env, TMP: root, TEMP: root, TMPDIR: root }, timeout: 20000, windowsHide: true
  }};
}

function execute(root, script, get = {}, post = {}, method = 'POST', user = 1) {
  const {args, options} = phpJob(root, script);
  const result = spawnSync('php', args, { ...options, input:JSON.stringify({get,post,method,user}) });
  if (result.error) throw new Error('PHP tidak berjalan: ' + result.error.code);
  const stdout = result.stdout.trim();
  const details = stdout + '\n' + result.stderr;
  if (script === 'init') {
    assert.ok(result.status === 0 && stdout === 'READY', 'Inisialisasi PHP gagal. Periksa ekstensi SQLite, jalur sementara dan pembatasan direktori.');
    return;
  }
  // Jangan menganggap galat lain sebagai reproduksi masalah migrasi.
  if (/no such column:\s*(?:[a-z]+\.)?is_promo_item\b/i.test(details))
    return { success: false, problem: 'missing_promo_column' };
  assert.equal(result.status, 0, script + ' berhenti sebelum memberikan respons.');
  if (script === 'api/export.php' && !stdout.startsWith('{')) return stdout;
  try { return JSON.parse(stdout); }
  catch { throw new Error('Respons bukan JSON dari ' + script + '. Periksa peringatan PHP.'); }
}

async function parallelPayments(root, requests) {
  const {args, options} = phpJob(root, 'api/sales.php');
  const jobs = requests.map(({user, post},lane) => new Promise((resolve, reject) => {
    const child = spawn('php', args, options);
    let output = '';
    child.stdout.setEncoding('utf8').on('data', data => { output += data; });
    child.stderr.resume();
    child.on('error', reject);
    child.on('close', code => {
      try {
        assert.equal(code, 0, 'Proses pembayaran ' + lane);
        resolve(JSON.parse(output));
      } catch (error) { reject(error); }
    });
    child.stdin.end(JSON.stringify({user,post:{request_id:randomUUID(),...post},lane,get:{action:'pay'}}));
  }));
  const results = await Promise.allSettled(jobs);
  for (const result of results) if (result.status === 'rejected') throw result.reason;
  return results.map(result => result.value);
}

async function sandbox(legacy, run) {
  const tmp = fs.realpathSync(os.tmpdir());
  const root = fs.mkdtempSync(path.join(tmp, 'servisku-t04-'));
  let db;
  try {
    for (const dir of ['api', 'includes', 'database', 'storage/sessions', 'uploads', 'backups', 'logs'])
      fs.mkdirSync(path.join(root, dir), { recursive: true });
    fs.writeFileSync(path.join(root, '.synthetic-servisku'), 'test', { flag: 'wx' });
    for (const rel of core) {
      if (!/^(?:includes\/[^/]+\.php|api\/(?:wa-comm-logs|wa-chats|wa-messages|operations|services|service-details|customers|signature|service-photos|sales|kasir|inventory|purchase-orders|finance|corrections|laporan|export)\.php|database\/migration_promotions\.sql)$/.test(rel))
        continue;
      const file = path.join(PROJECT, rel);
      assert.ok(fs.lstatSync(file).isFile(), 'Berkas pengujian tidak valid.');
      fs.copyFileSync(file, path.join(root, rel), fs.constants.COPYFILE_EXCL);
    }
    execute(root, 'init');
    const file = path.join(root, 'database', 'servisku.db');
    assert.ok(fs.lstatSync(file).isFile(), 'Database sementara tidak terbentuk.');
    db = new DatabaseSync(file);
    db.exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    const hasColumn = (table, field) => db.prepare('PRAGMA table_info(' + table + ')').all().some(row => row.name === field);
    if (legacy) {
      // Rekonstruksi struktur instalasi yang sudah mempunyai kolom promo.
      // Tidak pernah dijalankan pada uji instalasi bersih atau mode target.
      if (!hasColumn('services','promo_id') && !hasColumn('sales_transactions','promo_id'))
        db.exec(fs.readFileSync(path.join(root, 'database', 'migration_promotions.sql'), 'utf8'));
      for (const table of ['sales_items','service_details']) {
        if (!hasColumn(table, 'is_promo_item'))
          db.exec('ALTER TABLE ' + table + ' ADD COLUMN is_promo_item INTEGER NOT NULL DEFAULT 0');
      }
    }
    db.exec([
      "UPDATE settings SET value='0' WHERE key IN ('wa_auto_send','wa_gateway_enabled')",
      "INSERT INTO customers(id,name,phone) VALUES(1,'Pelanggan simulasi','000')",
      "INSERT INTO inventory(id,sku,name,category,stock,buy_price,sell_price) VALUES(1,'T04-1','Barang','Uji',1,50000,80000),(2,'T04-2','Bonus','Uji',1,12000,25000)",
      "INSERT INTO services(id,service_number,customer_id,device_type,complaint,status) VALUES(1,'SRV-T04-001',1,'Laptop','Uji','dikerjakan')"
    ].join(';'));
    // Prasyarat uji kasir dan stok. U04 menguji pembuatan versi serta keputusan lewat API tanpa data ini.
    if (hasColumn('cash_shifts','opening')) db.exec("INSERT INTO cash_shifts(opening,opened_by,journal_start,finance_start) VALUES(0,1,0,0)");
    if (hasColumn('service_estimates','revision')) {
      db.prepare("INSERT INTO service_estimates(service_id,revision,diagnosis,fee,parts,total,schedule,created_by,decision,decided_by,decided_at,channel,evidence) " +
        "VALUES(1,1,'Simulasi',300000,?,530000,'2026-12-14',1,'approved',1,CURRENT_TIMESTAMP,'loket','Uji')").run(
        JSON.stringify([{inventory_id:1,quantity:1,price:150000},{inventory_id:3,quantity:1,price:80000}]));
    }
    assert.equal(db.prepare("SELECT COUNT(*) AS n FROM settings WHERE key='wa_gateway_enabled' AND value='0'").get().n, 1);
    const post = (api, action, data = {}, query = {}, method = 'POST', user = 1) =>
      execute(root, 'api/' + api + '.php', { action, ...query },
        action === 'pay' ? {request_id:randomUUID(),...data} : data, method, user);
    const one = sql => db.prepare(sql).get();
    const pay = (amount, fee) => post('kasir','pay',{
      service_id: 1, payment_method: 'tunai', paid_amount: amount, service_fee: fee
    });
    const cart = () => {
      const draft = post('sales', 'create');
      assert.equal(draft.success, true, 'Gagal membuat draf retail.');
      assert.equal(draft.data.id, 1);
      return post('sales','add_item',{ sale_id: 1, inventory_id: 1, quantity: 1 });
    };
    const retail = amount => post('sales','pay',{ sale_id: 1, payment_method: 'tunai', paid_amount: amount });
    const timed = (api,get,post,user,method) => new Promise((resolve,reject) => {
      assert.ok(['kasir','inventory'].includes(api));
      const {args, options} = phpJob(root, 'api/'+api+'.php');
      const start = performance.now();
      const child = spawn('php',args,options);
      let output = '';
      child.stdout.setEncoding('utf8').on('data',data=>{ output+=data; });
      child.stderr.resume();
      child.on('error',reject);
      child.on('close',code=>{
        try {
          assert.equal(code,0);
          const response = JSON.parse(output);
          assert.equal(response.success,true,response.message);
          resolve({ms:performance.now()-start,data:response.data});
        } catch (error) { reject(error); }
      });
      child.stdin.end(JSON.stringify({user,method,get,post}));
    });
    return await run({ db, post, one, pay, cart, retail, file, timed, race: requests => parallelPayments(root, requests) });
  } finally {
    if (db) db.close();
    const checked = fs.realpathSync(root);
    assert.equal(path.dirname(checked), tmp);
    assert.ok(path.basename(checked).startsWith('servisku-t04-'));
    fs.rmSync(checked, { recursive: true, force: true });
  }
}

const cases = [
  ['A01 Instalasi tanpa SQL manual', ({ cart, pay, retail, one }, baseline) => {
    const add = cart();
    const paid = pay(80000, 80000);
    if (baseline) {
      assert.equal(add.problem, 'missing_promo_column');
      assert.equal(paid.problem, 'missing_promo_column');
    } else {
      assert.equal(add.success, true, 'Item retail harus dapat ditambahkan.');
      assert.equal(paid.success, true, 'Pembayaran servis harus berhasil.');
      const settled = retail(80000);
      assert.equal(settled.success, true, 'Pembayaran retail harus berhasil.');
      assert.equal(one('SELECT payment_status FROM services WHERE id=1').payment_status, 'lunas');
      assert.equal(one('SELECT payment_status FROM sales_transactions WHERE id=1').payment_status, 'lunas');
      assert.equal(one('SELECT stock FROM inventory WHERE id=1').stock, 0);
      assert.equal(one("SELECT SUM(amount) AS n FROM finance_logs WHERE type='pendapatan'").n, 160000);
    }
  }],
  ['A03 Bonus servis', ({ db, one, pay }, baseline) => {
    db.exec("INSERT INTO promotions(name,type,min_spend,reward_item_id) VALUES('Hadiah uji','free_item',75000,2)");
    assert.equal(pay(80000, 80000).success, true);
    const s = one('SELECT total_bill,payment_status,total_parts_modal FROM services WHERE id=1');
    assert.equal(s.total_bill, baseline ? 105000 : 80000);
    assert.equal(s.payment_status, baseline ? 'dp' : 'lunas');
    assert.equal(s.total_parts_modal, baseline ? 0 : 12000);
    if (!baseline) assert.equal(one('SELECT stock FROM inventory WHERE id=2').stock, 0);
  }],
  ['A04 Kembalian servis dan retail', ({ one, pay, cart, retail }, baseline) => {
    const service = pay(100000, 80000);
    assert.equal(service.success, true);
    assert.equal(service.data.kembalian, 20000);
    assert.equal(one('SELECT paid_amount FROM services WHERE id=1').paid_amount, 80000);
    const log = one("SELECT SUM(amount) AS n FROM finance_logs WHERE type='pendapatan'").n;
    assert.equal(cart().success, true);
    const sale = retail(100000);
    assert.equal(sale.success, true);
    assert.equal(sale.data.change_amount, 20000);
    assert.equal(one('SELECT paid_total FROM sales_transactions WHERE id=1').paid_total, 80000);
    assert.equal(log, baseline ? 100000 : 80000);
    assert.equal(one('SELECT SUM(amount) AS n FROM sales_payments WHERE sale_id=1').n, baseline ? 100000 : 80000);
    if (!baseline) {
      const journal = one('SELECT SUM(tendered) AS paid, SUM(received) AS net, SUM(change_amount) AS returned FROM payment_journal WHERE sale_id=1');
      assert.equal(journal.paid, 100000);
      assert.equal(journal.net, 80000);
      assert.equal(journal.returned, 20000);
      assert.equal(one('SELECT COUNT(*) AS n FROM payment_journal j JOIN finance_logs f ON f.id=j.finance_log_id JOIN sales_payments p ON p.id=j.sales_payment_id WHERE j.sale_id=1 AND j.received=f.amount AND p.amount=f.amount').n, 1);
    }
  }],
  ['A05 Stok terakhir yang telah dipesan', ({ post, cart, retail, pay, one }, baseline) => {
    const reserved = post('service-details', '', { inventory_id: 1, quantity: 1 }, { service_id: 1 });
    assert.equal(reserved.success, true);
    const add = cart();
    assert.equal(add.success, true);
    const sale = retail(80000);
    assert.equal(sale.success, baseline);
    if (!baseline) {
      assert.match(sale.message || '', /stok|reservasi|tersedia/i);
      assert.equal(one('SELECT COUNT(*) AS n FROM sales_payments').n, 0);
      assert.equal(one('SELECT COUNT(*) AS n FROM payment_journal').n, 0);
      assert.equal(one('SELECT COUNT(*) AS n FROM finance_logs').n, 0);
      assert.equal(one('SELECT COUNT(*) AS n FROM stock_transactions').n, 0);
      assert.equal(one('SELECT stock FROM inventory WHERE id=1').stock, 1);
      assert.equal(one("SELECT COUNT(*) AS n FROM sales_transactions WHERE paid_total=0 AND payment_status='belum_bayar'").n, 1);
    }
    const service = pay(80000, 0);
    assert.equal(service.success, !baseline);
    if (baseline) assert.match(service.message || '', /stok/i);
    assert.equal(one('SELECT stock FROM inventory WHERE id=1').stock, 0);
    if (!baseline) {
      assert.equal(pay(80000, 0).success, false);
      assert.equal(one('SELECT count(*) AS n FROM stock_transactions').n, 1);
      assert.equal(one('SELECT count(*) AS n FROM payment_journal WHERE service_id=1 AND received=80000').n, 1);
    }
  }]
];

async function main(option) {
  assert.ok(['--baseline', '--target', '--schema', '--pricing'].includes(option), 'Pilih --baseline, --target, --schema atau --pricing.');
  const baseline = option === '--baseline';
  const selected = option === '--schema' ? cases.filter(([name]) => name.startsWith('A01 '))
    : option === '--pricing' ? cases.filter(([name]) => /^A0[134] /.test(name)) : cases;
  if (option === '--pricing') assert.equal(selected.length, 3, 'Cakupan uji harga tidak lengkap.');
  assert.ok(selected.length > 0, 'Tidak ada skenario yang cocok.');
  let failures = 0;
  for (const [index, [name, run]] of selected.entries()) {
    try {
      await sandbox(baseline && index > 0, context => run(context, baseline));
      console.log((baseline ? 'MASALAH TERULANG  ' : 'LULUS TARGET  ') + name);
    } catch (error) {
      failures++;
      console.error('TIDAK SESUAI  ' + name + ' | ' + error.message.slice(0, 220));
    }
  }
  console.log('Mode ' + option + '. Sesuai ekspektasi ' + (selected.length - failures) + '/' + selected.length + '.');
  if (failures) process.exitCode = 1;
}

if (require.main === module) main(process.argv[2]);
module.exports = { cases, sandbox };
