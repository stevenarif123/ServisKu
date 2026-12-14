'use strict';

// T07. Satu jalur untuk pemicu admin dan penjadwal. Tidak menimpa data aktif.
const fs = require('node:fs');
const path = require('node:path');
const { DB } = require('./inventory.cjs');
const { destination, within, scan, copyTree, consolidateCopy, inspectCopy,
  verifySaved, verify, needsReview } = require('./recovery.cjs');

const ROOT = path.resolve(__dirname, '../..');
const ID = /^servisku_set_\d{8}_\d{6}_[A-Za-z0-9]{6}$/;
const KIND = 'servisku-full-v1';
const RETAIN = 7;

function ensure(value, code) {
  if (!value) throw Object.assign(new Error(code), { backupCode: code });
}

function locations(project, primary, mirror) {
  const first = destination(project, primary);
  const second = mirror ? destination(project, mirror) : null;
  if (second) ensure(!within(first, second) && !within(second, first), 'TUJUAN_BERTUMPUK');
  return { first, second };
}

function checkSpace(dir, bytes) {
  const s = fs.statfsSync(dir);
  ensure(s.bavail * s.bsize >= bytes + 16 * 1024 * 1024, 'RUANG_TIDAK_CUKUP');
}

function manifestAt(parent, id) {
  ensure(ID.test(id), 'ID_TIDAK_VALID');
  const folder = path.join(parent, id);
  ensure(fs.lstatSync(folder).isDirectory() && within(parent, fs.realpathSync(folder)), 'FOLDER_TIDAK_VALID');
  const file = path.join(folder, 'manifest.json');
  ensure(fs.lstatSync(file).isFile(), 'MANIFEST_TIDAK_VALID');
  const m = JSON.parse(fs.readFileSync(file, 'utf8'));
  ensure(m.version === 1 && m.kind === KIND && m.id === id && Array.isArray(m.files)
    && Number.isFinite(Date.parse(m.createdAt)), 'MANIFEST_TIDAK_VALID');
  return { folder, m };
}

function totalBytes(files) {
  return files.reduce((n, f) => n + f.bytes, 0);
}

function list(parent) {
  const items = [];
  let invalid = 0;
  let pending = 0;
  for (const id of fs.readdirSync(parent)) {
    if (id.startsWith('.servisku-pending-')) pending++;
    if (!ID.test(id)) continue;
    try {
      const { m } = manifestAt(parent, id);
      items.push({ id, createdAt: m.createdAt, size: totalBytes(m.files),
        files: m.files.length, review: needsReview(m.summary) });
    } catch { invalid++; }
  }
  items.sort((a, b) => b.createdAt.localeCompare(a.createdAt) || b.id.localeCompare(a.id));
  return { items, invalid, pending };
}

function verifySet(parent, id) {
  const { folder, m } = manifestAt(parent, id);
  const summary = verifySaved(folder);
  ensure(!needsReview(summary), 'BUKTI_ATAU_RELASI_BERMASALAH');
  return { folder, m };
}

// Hanya pindahkan set lama yang valid. Arsip tidak dihapus otomatis.
// Verifikasi tujuh pengganti sebelum memindahkan satu pun set lama.
function rotate(parent) {
  const items = list(parent).items.filter(entry => !entry.review);
  if (items.length <= RETAIN) return 0;
  const valid = [];
  for (const item of items) {
    try { valid.push(verifySet(parent, item.id)); } catch { /* Set rusak tetap di tempat. */ }
  }
  let moved = 0;
  for (const { folder, m } of valid.slice(RETAIN)) {
    const archived = path.join(parent, 'arsip-' + m.id);
    if (!fs.existsSync(archived)) {
      fs.renameSync(folder, archived);
      moved++;
    }
  }
  return moved;
}

function saveManifest(folder, manifest) {
  fs.writeFileSync(path.join(folder, 'manifest.json'), JSON.stringify(manifest, null, 2),
    { flag: 'wx', mode: 0o600 });
  const summary = verifySaved(folder);
  ensure(!needsReview(summary), 'BUKTI_ATAU_RELASI_BERMASALAH');
}

function publish(staging, parent, id) {
  const target = path.join(parent, id);
  ensure(ID.test(id) && !fs.existsSync(target), 'ID_SUDAH_ADA');
  fs.renameSync(staging, target);
}

// Snapshot SQLite daring menyertakan transaksi WAL yang sudah commit.
// Tolak generasi jika SQLite atau berkas media berubah selama proses.
async function create(project, primary, mirror) {
  const root = fs.realpathSync(project);
  const { first, second } = locations(root, primary, mirror);
  const dbFile = path.join(root, DB);
  ensure(fs.lstatSync(path.dirname(dbFile)).isDirectory() && fs.lstatSync(dbFile).isFile()
    && within(root, fs.realpathSync(dbFile)), 'SUMBER_DB_TIDAK_VALID');
  const lock = path.join(first, '.servisku-backup.lock');
  let fd;
  try { fd = fs.openSync(lock, 'wx', 0o600); }
  catch (error) {
    if (error.code === 'EEXIST') ensure(false, 'BACKUP_SEDANG_BERJALAN');
    throw error;
  }
  try {
    const { DatabaseSync, backup } = require('node:sqlite');
    const source = new DatabaseSync(dbFile, { readOnly: true });
    let batch;
    try {
      source.exec('PRAGMA query_only=ON; PRAGMA trusted_schema=OFF');
      const version = () => source.prepare('PRAGMA data_version').get().data_version;
      const start = version();
      const media = scan(root, true);
      const dbSize = source.prepare('PRAGMA page_size').get().page_size
        * source.prepare('PRAGMA page_count').get().page_count;
      ensure(dbSize > 0, 'DATABASE_KOSONG');
      const size = dbSize + totalBytes(media);
      checkSpace(first, size + dbSize);
      if (second) checkSpace(second, size);
      batch = fs.mkdtempSync(path.join(first, '.servisku-pending-'));
      const staging = path.join(batch, 'set');
      copyTree(root, staging, media);
      const deadline = Date.now() + 120000;
      await backup(source, path.join(staging, DB), { rate: 256, progress() {
        ensure(Date.now() < deadline, 'WAKTU_SNAPSHOT_HABIS');
      } });
      ensure(JSON.stringify(scan(root, true)) === JSON.stringify(media)
        && start === version(), 'SUMBER_BERUBAH');
    } finally { source.close(); }

    const staging = path.join(batch, 'set');
    consolidateCopy(staging);
    const files = scan(staging);
    ensure(!files.some(f => f.path === DB + '-wal'), 'WAL_BELUM_TERGABUNG');
    const summary = inspectCopy(staging, files);
    const createdAt = new Date().toISOString();
    const stamp = createdAt.slice(0, 19).replace(/[-:]/g, '').replace('T', '_');
    const id = 'servisku_set_' + stamp + '_' + batch.slice(-6);
    const manifest = { version: 1, kind: KIND, id, createdAt, files, summary };
    saveManifest(staging, manifest);

    if (second) {
      const other = fs.mkdtempSync(path.join(second, '.servisku-pending-'));
      const copy = path.join(other, 'set');
      copyTree(staging, copy, files);
      saveManifest(copy, manifest);
      publish(copy, second, id);
      fs.rmdirSync(other); // Hanya direktori sementara yang sudah kosong.
    }
    publish(staging, first, id);
    fs.rmdirSync(batch);
    let archived = 0;
    let rotationWarning = false;
    try {
      archived = rotate(first);
      if (second) rotate(second);
    } catch { rotationWarning = true; }
    return { id, createdAt, size: totalBytes(files), files: files.length,
      mirrored: Boolean(second), archived, rotationWarning };
  } finally {
    fs.closeSync(fd);
    fs.unlinkSync(lock);
  }
}

function restoreTest(project, parent, id, target) {
  const dir = destination(project, target);
  const { folder, m } = verifySet(parent, id);
  ensure(!within(parent, dir) && !within(dir, parent), 'TUJUAN_BERTUMPUK');
  checkSpace(dir, totalBytes(m.files));
  const output = fs.mkdtempSync(path.join(dir, 'ServisKu-latihan-'));
  const copy = path.join(output, 'data');
  // Jalur berkas diambil dari pemindaian ulang, bukan dari isi manifest.
  copyTree(folder, copy, scan(folder));
  verify(copy, m);
  return { id, output: copy, printCheck: 'BELUM_DIUJI' };
}

async function main() {
  const [action, id, target] = process.argv.slice(2);
  const primary = process.env.SERVISKU_BACKUP_DIR;
  const mirror = process.env.SERVISKU_BACKUP_MIRROR;
  const { first, second } = locations(ROOT, primary, mirror);
  if (action === 'create') return create(ROOT, first, second);
  if (action === 'list') return list(first);
  if (action === 'verify') {
    verifySet(first, id);
    if (second) {
      const a = manifestAt(first, id).m;
      const b = verifySet(second, id).m;
      ensure(JSON.stringify(a) === JSON.stringify(b), 'SALINAN_BERBEDA');
    }
    return { id, mirrored: Boolean(second) };
  }
  if (action === 'restore-test') {
    if (second) {
      const dir = destination(ROOT, target);
      ensure(!within(second, dir) && !within(dir, second), 'TUJUAN_BERTUMPUK');
    }
    return restoreTest(ROOT, first, id, target);
  }
  throw new Error('PERINTAH_TIDAK_VALID');
}

if (require.main === module) {
  main().then(data => console.log(JSON.stringify({ success: true, data }))).catch(error => {
    console.log(JSON.stringify({ success: false, code: error.backupCode || error.recoveryCode || error.code || 'BACKUP_GAGAL' }));
    process.exitCode = 1;
  });
}

module.exports = { create, list, verifySet, restoreTest, rotate, locations };
