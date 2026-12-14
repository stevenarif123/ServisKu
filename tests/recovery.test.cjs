'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { DatabaseSync } = require('node:sqlite');
const { drill, verifySaved, references, destination, needsReview } = require('../tools/servisku/recovery.cjs');

const full = require('../tools/servisku/backup.cjs');

// Pada Node 26.4 di Windows, uji snapshot beruntun dapat menunggu tanpa
// aktivitas setelah penulisan SQLite. Bangunkan event loop selama uji saja.
if (process.platform === 'win32') {
  const poll = setInterval(() => {}, 100).unref();
  test.after(() => clearInterval(poll));
}

test('T07 PHP memanggil pembuat dan daftar cadangan pada salinan sintetis', t => {
  const { project, dest } = setup(t);
  const { spawnSync } = require('node:child_process');
  for (const rel of ['includes/backup-runner.php', 'tools/servisku/inventory.cjs',
    'tools/servisku/recovery.cjs', 'tools/servisku/backup.cjs']) {
    const target = path.join(project, rel);
    fs.mkdirSync(path.dirname(target), { recursive: true });
    fs.copyFileSync(path.join(__dirname, '..', rel), target, fs.constants.COPYFILE_EXCL);
  }
  const code = [
    'function set_setting($key, $value) { $GLOBALS["saved"][$key] = $value; }',
    'require "includes/backup-runner.php";',
    '$created = createFullBackup();',
    '$list = runFullBackup("list");',
    'echo json_encode([$created["id"], $list["items"][0]["id"], $GLOBALS["saved"]["last_backup_file"]]);'
  ].join('\n');
  const result = spawnSync('php', ['-r', code], {
    cwd: project, encoding: 'utf8', windowsHide: true, timeout: 45000,
    env: { ...process.env, SERVISKU_BACKUP_DIR: dest,
      SERVISKU_BACKUP_MIRROR: '', SERVISKU_NODE_BINARY: process.execPath }
  });
  assert.equal(result.status, 0, 'Periksa PHP CLI, proc_open, Node dan SQLite.');
  const id = full.list(dest).items[0].id;
  assert.deepEqual(JSON.parse(result.stdout), [id, id, id]);
});

test('T07 salinan lengkap, cermin dan pemulihan ke lokasi baru', async t => {
  const { project, dest, source } = setup(t);
  const mirror = path.join(path.dirname(dest), 'mirror');
  const drillDir = path.join(path.dirname(dest), 'restore');
  fs.mkdirSync(mirror);
  fs.mkdirSync(drillDir);
  const before = fs.readFileSync(source);
  const wal = fs.readFileSync(source + '-wal');
  const created = await full.create(project, dest, mirror);
  assert.equal(created.mirrored, true);
  assert.equal(full.list(dest).items.length, 1);
  assert.equal(full.list(dest).pending, 0);
  const a = full.verifySet(dest, created.id);
  const b = full.verifySet(mirror, created.id);
  assert.deepEqual(a.m, b.m);
  assert.equal(a.m.summary.rows.services, 1);
  assert.equal(a.m.summary.evidence.checked, 2);
  assert.equal(fs.existsSync(path.join(a.folder, 'storage')), false);
  const restored = full.restoreTest(project, dest, created.id, drillDir);
  assert.equal(restored.printCheck, 'BELUM_DIUJI');
  assert.equal(fs.readFileSync(path.join(restored.output, 'uploads/signatures/example.png'), 'utf8'), 'tanda tangan fiktif');
  assert.deepEqual(fs.readFileSync(source), before);
  assert.deepEqual(fs.readFileSync(source + '-wal'), wal);
  fs.unlinkSync(path.join(a.folder, 'uploads/signatures/example.png'));
  assert.throws(() => full.restoreTest(project, dest, created.id, drillDir), /DAFTAR_ATAU_HASH_BERBEDA/);
  assert.equal(fs.readdirSync(drillDir).length, 1);
  assert.equal(full.verifySet(mirror, created.id).m.id, created.id);
});

test('T07 konflik penulis, tujuan bertumpuk dan ID asing ditolak', async t => {
  const { project, dest } = setup(t);
  fs.writeFileSync(path.join(dest, '.servisku-backup.lock'), 'uji');
  await assert.rejects(full.create(project, dest), /BACKUP_SEDANG_BERJALAN/);
  assert.equal(fs.readFileSync(path.join(dest, '.servisku-backup.lock'), 'utf8'), 'uji');
  assert.throws(() => full.locations(project, dest, dest), /TUJUAN_BERTUMPUK/);
  assert.throws(() => full.verifySet(dest, '../folder'), /ID_TIDAK_VALID/);
  assert.equal(full.list(dest).items.length, 0);
});

test('T07 bukti yang hilang menahan publikasi dan kunci dilepas', async t => {
  const { project, dest } = setup(t);
  fs.unlinkSync(path.join(project, 'uploads/signatures/example.png'));
  await assert.rejects(full.create(project, dest), /BUKTI_ATAU_RELASI_BERMASALAH/);
  assert.equal(full.list(dest).items.length, 0);
  assert.equal(full.list(dest).pending, 1);
  assert.equal(fs.existsSync(path.join(dest, '.servisku-backup.lock')), false);
});

test('T07 hanya tujuh set valid aktif, cadangan lama tetap tersedia di arsip', async t => {
  const { project, dest } = setup(t);
  fs.writeFileSync(path.join(dest, 'legacy.db'), 'jangan hapus');
  for (let i = 0; i < 8; i++) await full.create(project, dest);
  assert.equal(full.list(dest).items.length, 7);
  const archives = fs.readdirSync(dest).filter(name => name.startsWith('arsip-servisku_set_'));
  assert.equal(archives.length, 1);
  assert.equal(verifySaved(path.join(dest, archives[0])).rows.services, 1);
  assert.equal(fs.readFileSync(path.join(dest, 'legacy.db'), 'utf8'), 'jangan hapus');
});

function setup(t) {
  const tmp = fs.realpathSync(os.tmpdir());
  const base = fs.mkdtempSync(path.join(tmp, 'servisku-t02-'));
  const project = path.join(base, 'www', 'ServisKu');
  const dest = path.join(base, 'private');
  let db;
  t.after(() => {
    if (db?.isOpen) db.close();
    const target = fs.realpathSync(base);
    assert.equal(path.dirname(target), tmp);
    assert.ok(path.basename(target).startsWith('servisku-t02-'));
    fs.rmSync(target, { recursive: true, force: true });
  });
  for (const dir of ['database', 'uploads/signatures', 'wa-gateway/media', 'wa-gateway/.sessions', 'storage/sessions'])
    fs.mkdirSync(path.join(project, dir), { recursive: true });
  fs.mkdirSync(dest);
  const put = (file, data) => fs.writeFileSync(path.join(project, file), data);
  put('uploads/signatures/example.png', 'tanda tangan fiktif');
  put('wa-gateway/media/test.jpg', 'media uji');
  put('wa-gateway/.sessions/private.txt', 'rahasia');
  put('storage/sessions/test', 'sesi fiktif');
  put('wa-gateway/.env', 'secret');
  const source = path.join(project, 'database', 'servisku.db');
  db = new DatabaseSync(source);
  db.exec([
    'PRAGMA journal_mode=WAL', 'PRAGMA wal_autocheckpoint=0',
    'CREATE TABLE services(id INTEGER PRIMARY KEY, total_bill, paid_amount, dp_amount, photos, signature, payment_receipt_photo, qr_code_path)',
    'CREATE TABLE inventory(stock INTEGER)',
    'CREATE TABLE sales_transactions(grand_total, paid_total)',
    'CREATE TABLE finance_logs(type, amount, receipt_photo)',
    'CREATE TABLE communication_logs(media_path)',
    ...['users','customers','service_details','serial_numbers','stock_transactions','sales_items','sales_payments']
      .map(name => 'CREATE TABLE ' + name + '(id INTEGER PRIMARY KEY)'),
    "INSERT INTO services(id,total_bill,paid_amount,dp_amount,photos,signature) VALUES(1,80000,80000,0,'[]','uploads/signatures/example.png')",
    "INSERT INTO communication_logs VALUES('wa-gateway/media/test.jpg')",
    'INSERT INTO inventory VALUES(3)'
  ].join(';'));
  return { db, project, dest, source, put };
}

test('Latihan mencakup transaksi WAL, tidak mengubah sumber dan tidak menyalin sesi', t => {
  const { project, dest, source, db } = setup(t);
  const main = fs.readFileSync(source);
  const wal = fs.readFileSync(source + '-wal');
  assert.ok(wal.length > 0);
  const result = drill(project, dest);
  assert.equal(result.result, 'SALINAN_COCOK');
  assert.equal(result.printCheck, 'BELUM_DIUJI');
  assert.equal(result.summary.rows.services, 1);
  assert.equal(result.summary.evidence.checked, 2);
  assert.deepEqual(fs.readFileSync(source), main);
  assert.deepEqual(fs.readFileSync(source + '-wal'), wal);
  assert.equal(db.prepare('SELECT count(*) AS n FROM services').get().n, 1);
  for (const dir of ['cadangan', 'latihan']) {
    const root = path.join(result.run, dir);
    for (const skip of ['wa-gateway/.sessions', 'storage/sessions', 'wa-gateway/.env'])
      assert.equal(fs.existsSync(path.join(root, skip)), false);
    assert.equal(fs.readFileSync(path.join(root, 'uploads/signatures/example.png'), 'utf8'), 'tanda tangan fiktif');
    assert.equal(fs.readFileSync(path.join(root, 'wa-gateway/media/test.jpg'), 'utf8'), 'media uji');
  }
  const second = drill(project, dest);
  assert.notEqual(result.run, second.run);
  assert.deepEqual(verifySaved(path.join(result.run, 'cadangan')), result.summary);
});

test('Perubahan dan kehilangan lampiran sesudah backup terdeteksi', t => {
  const { project, dest } = setup(t);
  const folder = path.join(drill(project, dest).run, 'cadangan');
  const file = path.join(folder, 'uploads/signatures/example.png');
  fs.writeFileSync(file, 'tanda tangan diganti');
  assert.throws(() => verifySaved(folder), /DAFTAR_ATAU_HASH_BERBEDA/);
  fs.unlinkSync(file);
  assert.throws(() => verifySaved(folder), /DAFTAR_ATAU_HASH_BERBEDA/);
});

test('Lampiran yang sudah hilang pada sumber perlu ditinjau', t => {
  const { project, dest } = setup(t);
  fs.unlinkSync(path.join(project, 'uploads/signatures/example.png'));
  const result = drill(project, dest);
  assert.equal(result.result, 'PERLU_TINJAUAN');
  assert.equal(result.summary.evidence.missing, 1);
});

test('Tujuan di dalam proyek, webroot, dan repositori ditolak', t => {
  const { project, dest } = setup(t);
  assert.throws(() => destination(project, project), /TUJUAN_DI_DALAM_SUMBER/);
  assert.throws(() => destination(project, path.dirname(project)), /TUJUAN_DI_WEB/);
  fs.mkdirSync(path.join(dest, '.git'));
  assert.throws(() => destination(project, dest), /TUJUAN_DI_GIT/);
});

test('Jurnal aktif atau database hilang tidak menghasilkan cadangan', t => {
  const { project, dest, source, db, put } = setup(t);
  db.close();
  put('database/servisku.db-journal', 'uji');
  assert.throws(() => drill(project, dest), /JURNAL_AKTIF/);
  fs.unlinkSync(source);
  assert.throws(() => drill(project, dest), /ENOENT/);
  assert.equal(fs.existsSync(source), false);
  assert.deepEqual(fs.readdirSync(dest), []);
});

test('Referensi foto hanya dibandingkan dengan nama lokal, tanpa membuka URL', () => {
  const list = JSON.stringify(['uploads/a.png', { path: '/ServisKu/uploads/b.png' },
    { url: 'https://example.invalid/uploads/c.png?q=2' }, { other: 'unknown' }]);
  assert.deepEqual(references(list, true), ['uploads/a.png','uploads/b.png','uploads/c.png',null]);
  assert.deepEqual(references('uploads/../bad'), [null]);
  assert.deepEqual(references('C:\\data\\uploads\\berkas.png'), ['uploads/berkas.png']);
  assert.ok(needsReview({ foreignKeyIssues: 1, evidence: { missing: 0, unknown: 0 } }));
});
