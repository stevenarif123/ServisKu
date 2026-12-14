'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { inventory, trackedCounts, DB, FOLDERS } = require('../tools/servisku/inventory.cjs');

function fixture(t) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), 'servisku-t01-'));
  t.after(() => fs.rmSync(root, { recursive: true, force: true }));
  for (const dir of [...FOLDERS, 'includes']) fs.mkdirSync(path.join(root, dir), { recursive: true });
  const put = (name, contents) => fs.writeFileSync(path.join(root, name), contents);
  put('includes/config.php', "<?php\ndate_default_timezone_set('Asia/Jakarta');\n");
  put(DB, 'DB-UJI');
  put('uploads/contoh-rahasia.jpg', 'bukti-fiktif');
  put('storage/sessions/sess_rahasia', 'sesi-fiktif');
  put('backups/cadangan.db', 'salinan');
  return { root, put };
}

function simulatedCommand(exe, args) {
  if (exe === 'git' && args[0] === 'rev-parse') return '123abcd';
  if (exe === 'git' && args[0] === 'ls-files') return 'uploads/.gitkeep\0storage/sessions/sess_rahasia\0';
  if (exe === 'php') return JSON.stringify({ version: '8.2.4', pdo_sqlite: true, sqlite3: true });
  if (exe === 'powershell.exe') return JSON.stringify({
    'backup-db.php': [{ lastRunUtc: '2026-12-11T17:00:00Z', nextRunUtc: '2026-12-12T17:00:00Z', result: 0 }],
    'cleanup-drafts.php': [], 'maintenance-reminder.php': []
  });
  throw new Error('Perintah di luar inventaris');
}

test('Hitung berkas Git tanpa memaparkan nama privat', () => {
  const counts = trackedCounts('database/servisku.db\0uploads/.gitkeep\0uploads/.htaccess\0wa-gateway/.env\0');
  assert.equal(counts.database, 1);
  assert.equal(counts.uploads, 0);
  assert.equal(counts['konfigurasi lokal'], 1);
  assert.equal(trackedCounts(null), null);
  assert.equal(trackedCounts('').database, 0);
});

test('Inventaris agregat tidak mengubah database dan menyamarkan bukti', t => {
  const { root, put } = fixture(t);
  put(DB + '-wal', 'WAL-UJI');
  const r = inventory(root, simulatedCommand);
  assert.equal(r.appZone, 'Asia/Jakarta');
  assert.equal(r.php.version, '8.2.4');
  assert.equal(r.directories.uploads.files, 1);
  assert.equal(r.directories.uploads.bytes, 12);
  assert.equal(r.tracked['storage/sessions'], 1);
  assert.ok(r.warnings.some(w => w.includes('jurnal SQLite')));
  assert.ok(r.warnings.some(w => w.includes('Git masih')));
  assert.doesNotMatch(JSON.stringify(r), /contoh-rahasia|sess_rahasia|sesi-fiktif|bukti-fiktif|DB-UJI/);
  assert.equal(fs.readFileSync(path.join(root, DB), 'utf8'), 'DB-UJI');
  assert.equal(fs.readFileSync(path.join(root, DB + '-wal'), 'utf8'), 'WAL-UJI');
  if (process.platform === 'win32') assert.equal(r.jobs['backup-db.php'][0].result, 0);
});

test('Tidak membuat database baru ketika berkas hilang', t => {
  const { root } = fixture(t);
  fs.unlinkSync(path.join(root, DB));
  const r = inventory(root, () => null);
  assert.equal(r.files[DB].status, 'tidak ada');
  assert.equal(fs.existsSync(path.join(root, DB)), false);
  assert.ok(r.warnings.some(w => w.includes('Database utama')));
  assert.ok(r.warnings.some(w => w.includes('PHP CLI')));
  assert.ok(r.warnings.some(w => w.includes('Jadwal backup')));
  assert.equal(r.tracked, null);
});

test('WAL kosong tidak dihitung sebagai transaksi tertunda', t => {
  const { root, put } = fixture(t);
  put(DB + '-wal', '');
  const r = inventory(root, simulatedCommand);
  assert.equal(r.files[DB + '-wal'].bytes, 0);
  assert.ok(!r.warnings.some(w => w.includes('jurnal SQLite')));
});
