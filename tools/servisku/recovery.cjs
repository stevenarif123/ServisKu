'use strict';

// T02. Hanya membaca sumber. SQLite dibuka pada salinan dan hasil latihan.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { DB } = require('./inventory.cjs');
const ROOT = path.resolve(__dirname, '../..');
const MEDIA = ['uploads', 'wa-gateway/media'];
const MANIFEST = 'manifest.json';

function check(ok, code) {
  if (!ok) throw Object.assign(new Error(code), { recoveryCode: code });
}

function stat(file) {
  const s = fs.lstatSync(file);
  check(!s.isSymbolicLink(), 'TAUTAN_DITOLAK');
  return s;
}

function digest(file) {
  const hash = crypto.createHash('sha256');
  const buffer = Buffer.allocUnsafe(1024 * 1024);
  const fd = fs.openSync(file, 'r');
  try {
    let n;
    while ((n = fs.readSync(fd, buffer, 0, buffer.length, null)) > 0)
      hash.update(buffer.subarray(0, n));
    return hash.digest('hex');
  } finally {
    fs.closeSync(fd);
  }
}

function same(a, b) {
  return JSON.stringify(a) === JSON.stringify(b);
}

function within(parent, child) {
  const rel = path.relative(parent, child);
  return rel === '' || (!path.isAbsolute(rel) && rel !== '..' && !rel.startsWith('..' + path.sep));
}

function destination(root, parent) {
  check(typeof parent === 'string' && path.isAbsolute(parent), 'TUJUAN_HARUS_ABSOLUT');
  const real = fs.realpathSync(parent);
  check(stat(real).isDirectory(), 'TUJUAN_BUKAN_FOLDER');
  const source = fs.realpathSync(root);
  const web = path.dirname(source);
  check(!within(source, real), 'TUJUAN_DI_DALAM_SUMBER');
  if (/^(www|htdocs|public_html|wwwroot)$/i.test(path.basename(web)))
    check(!within(web, real), 'TUJUAN_DI_WEB');
  for (let dir = real; ; dir = path.dirname(dir)) {
    check(!fs.existsSync(path.join(dir, '.git')), 'TUJUAN_DI_GIT');
    if (dir === path.dirname(dir)) break;
  }
  return real;
}

// Seluruh jalur penyalinan berasal dari pemindaian direktori, bukan dari manifest.
function scan(root, mediaOnly = false) {
  const files = [];
  function add(rel) {
    const file = path.join(root, rel);
    const s = stat(file);
    check(s.isFile(), 'BUKAN_BERKAS');
    files.push({ path: rel, bytes: s.size, sha256: digest(file) });
  }
  function walk(rel) {
    const dir = path.join(root, rel);
    check(stat(dir).isDirectory(), 'BUKAN_FOLDER');
    for (const name of fs.readdirSync(dir).sort()) {
      check(!/^(?:\.git|\.sessions|\.env(?:\..*)?|sessions|sess_.*)$/i.test(name), 'DATA_PRIVAT_DI_MEDIA');
      const child = rel + '/' + name;
      if (stat(path.join(root, child)).isDirectory()) walk(child);
      else add(child);
    }
  }
  if (!mediaOnly) {
    check(stat(path.join(root, 'database')).isDirectory(), 'FOLDER_DB_TIDAK_VALID');
    add(DB);
    check(files[0].bytes > 0, 'DATABASE_KOSONG');
    const journal = path.join(root, DB + '-journal');
    if (fs.existsSync(journal)) check(stat(journal).size === 0, 'JURNAL_AKTIF');
    const wal = path.join(root, DB + '-wal');
    if (fs.existsSync(wal) && stat(wal).size > 0) add(DB + '-wal');
  }
  walk('uploads');
  if (fs.existsSync(path.join(root, 'wa-gateway'))) {
    check(stat(path.join(root, 'wa-gateway')).isDirectory(), 'FOLDER_WA_TIDAK_VALID');
    if (fs.existsSync(path.join(root, MEDIA[1]))) walk(MEDIA[1]);
  }
  return files;
}

function copyTree(source, target, files) {
  fs.mkdirSync(target, { mode: 0o700 }); // Tolak target yang sudah ada.
  for (const folder of ['database', ...MEDIA])
    fs.mkdirSync(path.join(target, folder), { recursive: true, mode: 0o700 });
  for (const entry of files) {
    const from = path.join(source, entry.path);
    const to = path.join(target, entry.path);
    check(within(target, to) && within(source, from), 'JALUR_TIDAK_VALID');
    check(stat(from).isFile() && within(source, fs.realpathSync(from)), 'SUMBER_BERUBAH');
    fs.mkdirSync(path.dirname(to), { recursive: true, mode: 0o700 });
    fs.copyFileSync(from, to, fs.constants.COPYFILE_EXCL);
    check(digest(to) === entry.sha256, 'SALINAN_BERBEDA');
  }
}

// Data sumber tidak pernah diberikan ke DatabaseSync dalam alur latihan.
function consolidateCopy(root) {
  const { DatabaseSync } = require('node:sqlite');
  const db = new DatabaseSync(path.join(root, DB));
  try {
    db.exec('PRAGMA trusted_schema=OFF');
    const result = db.prepare('PRAGMA wal_checkpoint(TRUNCATE)').get();
    check(result.busy === 0, 'CHECKPOINT_GAGAL');
    const mode = db.prepare('PRAGMA journal_mode=DELETE').get();
    check(mode.journal_mode === 'delete', 'KONSOLIDASI_GAGAL');
  } finally { db.close(); }
}

function references(value, photos = false) {
  if (!value) return [];
  if (photos && typeof value === 'string') {
    try { value = JSON.parse(value); } catch { /* Versi lama dapat menyimpan satu jalur. */ }
  }
  if (!value) return [];
  if (Array.isArray(value)) return value.flatMap(v => references(v));
  if (typeof value === 'object') {
    const file = value.path || value.file_path || value.photo_path || value.url || value.src;
    return file ? references(file) : [null];
  }
  const raw = String(value).trim().replace(/\\/g, '/').split(/[?#]/)[0];
  const result = raw.match(/(?:^|\/)((?:uploads|wa-gateway\/media)\/.+)$/);
  if (!result || result[1].split('/').some(p => p === '.' || p === '..')) return [null];
  return [result[1]];
}

function inspectCopy(root, files) {
  const { DatabaseSync } = require('node:sqlite');
  const db = new DatabaseSync(path.join(root, DB), { readOnly: true });
  try {
    db.exec('PRAGMA trusted_schema=OFF; PRAGMA query_only=ON');
    const integrity = db.prepare('PRAGMA integrity_check').all();
    check(integrity.length === 1 && integrity[0].integrity_check === 'ok', 'INTEGRITAS_GAGAL');
    const tables = new Set(db.prepare("SELECT name FROM sqlite_master WHERE type='table'").all().map(t => t.name));
    const rows = {};
    for (const table of ['users', 'customers', 'services', 'service_details', 'inventory',
      'serial_numbers', 'stock_transactions', 'sales_transactions', 'sales_items',
      'sales_payments', 'finance_logs', 'communication_logs']) {
      check(tables.has(table), 'TABEL_WAJIB_HILANG');
      rows[table] = db.prepare('SELECT count(*) AS n FROM ' + table).get().n;
    }
    const paths = new Set(files.map(f => f.path));
    const evidence = { checked: 0, missing: 0, unknown: 0 };
    for (const [table, cols] of [
      ['services', ['photos', 'signature', 'payment_receipt_photo', 'qr_code_path']],
      ['finance_logs', ['receipt_photo']], ['communication_logs', ['media_path']]
    ]) {
      const available = new Set(db.prepare('PRAGMA table_info(' + table + ')').all().map(c => c.name));
      for (const field of cols) {
        check(available.has(field), 'KOLOM_BUKTI_HILANG');
        const sql = 'SELECT ' + field + ' AS ref FROM ' + table + ' WHERE ' + field + ' IS NOT NULL';
        for (const item of db.prepare(sql).iterate()) {
          for (const ref of references(item.ref, field === 'photos')) {
            if (!ref) evidence.unknown++;
            else {
              evidence.checked++;
              if (!paths.has(ref)) evidence.missing++;
            }
          }
        }
      }
    }
    const totals = [
      'SELECT sum(total_bill), sum(paid_amount), sum(dp_amount) FROM services',
      'SELECT sum(grand_total), sum(paid_total) FROM sales_transactions',
      'SELECT sum(stock) FROM inventory',
      'SELECT type, sum(amount) FROM finance_logs GROUP BY type ORDER BY type'
    ].map(sql => db.prepare(sql).all());
    return {
      rows, evidence, foreignKeyIssues: db.prepare('PRAGMA foreign_key_check').all().length,
      totalsHash: crypto.createHash('sha256').update(JSON.stringify(totals)).digest('hex')
    };
  } finally { db.close(); }
}

function verify(root, expected) {
  const files = scan(root);
  check(same(files, expected.files), 'DAFTAR_ATAU_HASH_BERBEDA');
  const summary = inspectCopy(root, files);
  check(same(summary, expected.summary), 'REKONSILIASI_GAGAL');
  return summary;
}

function verifySaved(folder) {
  const root = fs.realpathSync(folder);
  const manifest = path.join(root, MANIFEST);
  check(stat(manifest).isFile(), 'MANIFEST_TIDAK_VALID');
  const saved = JSON.parse(fs.readFileSync(manifest, 'utf8'));
  check(saved.version === 1 && Array.isArray(saved.files), 'MANIFEST_TIDAK_VALID');
  return verify(root, saved);
}

function drill(project, parent) {
  const started = Date.now();
  const source = fs.realpathSync(project);
  const dest = destination(source, parent);
  const original = scan(source);
  const bytes = original.reduce((sum, f) => sum + f.bytes, 0);
  const disk = fs.statfsSync(dest);
  check(disk.bavail * disk.bsize >= bytes * 3, 'RUANG_TIDAK_CUKUP');
  const run = fs.mkdtempSync(path.join(dest, 'ServisKu-' + new Date().toISOString().slice(0, 10) + '-'));
  const backup = path.join(run, 'cadangan');
  const restored = path.join(run, 'latihan');
  try {
    copyTree(source, backup, original);
    check(same(scan(source), original), 'SUMBER_BERUBAH');
    consolidateCopy(backup);
    const files = scan(backup);
    check(!files.some(f => f.path === DB + '-wal'), 'WAL_BELUM_TERGABUNG');
    const summary = inspectCopy(backup, files);
    const manifest = { version: 1, createdAt: new Date().toISOString(), files, summary };
    fs.writeFileSync(path.join(backup, MANIFEST), JSON.stringify(manifest, null, 2), { flag: 'wx', mode: 0o600 });
    const restoreStart = Date.now();
    copyTree(backup, restored, files);
    verify(restored, manifest);
    verifySaved(backup);
    const report = {
      result: needsReview(summary) ? 'PERLU_TINJAUAN' : 'SALINAN_COCOK',
      printCheck: 'BELUM_DIUJI', files: files.length, summary,
      restoreMs: Date.now() - restoreStart, totalMs: Date.now() - started
    };
    fs.writeFileSync(path.join(run, 'hasil.json'), JSON.stringify(report, null, 2), { flag: 'wx', mode: 0o600 });
    return { run, ...report };
  } catch (error) {
    error.incomplete = run;
    throw error;
  }
}

function needsReview(s) {
  return Boolean(s.foreignKeyIssues || s.evidence.missing || s.evidence.unknown);
}

if (require.main === module) {
  try {
    const [action, dir] = process.argv.slice(2);
    check(dir && ['drill', 'verify'].includes(action), 'GUNAKAN_drill_ATAU_verify_DAN_FOLDER');
    if (action === 'drill') {
      const result = drill(ROOT, dir);
      console.log(JSON.stringify(result, null, 2));
      if (result.result !== 'SALINAN_COCOK') process.exitCode = 2;
    } else {
      const summary = verifySaved(dir);
      console.log(JSON.stringify(summary, null, 2));
      if (needsReview(summary)) process.exitCode = 2;
    }
  } catch (error) {
    // Hindari menampilkan jalur lampiran maupun isi data dalam pesan galat.
    console.error(JSON.stringify({ result: 'GAGAL', code: error.recoveryCode || error.code || 'PERIKSA_SALINAN',
      incomplete: error.incomplete }));
    process.exitCode = 1;
  }
}

module.exports = { drill, verifySaved, references, destination, needsReview, within,
  scan, copyTree, consolidateCopy, inspectCopy, verify };
