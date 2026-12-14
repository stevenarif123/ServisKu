'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { eligible, core, gatewayNames, build, verify } = require('../tools/servisku/release.cjs');

function setup(t) {
  const tmp = fs.realpathSync(os.tmpdir());
  const base = fs.mkdtempSync(path.join(tmp, 'servisku-t03-'));
  t.after(() => {
    const checked = fs.realpathSync(base);
    assert.equal(path.dirname(checked), tmp);
    assert.ok(path.basename(checked).startsWith('servisku-t03-'));
    fs.rmSync(checked, { recursive: true, force: true });
  });
  const project = path.join(base, 'www', 'ServisKu');
  const dest = path.join(base, 'dist');
  fs.mkdirSync(dest);
  const put = (root, name, body) => {
    const file = path.join(root, name);
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, body);
  };
  for (const file of core) put(project, file, 'kode ' + file);
  for (const file of gatewayNames) put(project, 'wa-gateway/src/services/' + file, 'modul');
  for (const file of ['database/servisku.db', 'storage/sessions/sess_uji', 'uploads/bukti.jpg',
    'wa-gateway/.env', 'wa-gateway/media/gambar.jpg', 'backups/salinan.db']) put(project, file, 'privat');
  return { project, dest, put };
}

test('Daftar izin menolak data, file baru yang belum ditinjau dan jalur relatif', () => {
  for (const file of ['.env', 'wa-gateway/.env', 'database/data.sql', 'database/servisku.db-wal',
    'wa-gateway/.sessions/data.json', 'wa-gateway/src/services/unknown.js', 'uploads/a.php',
    'includes/config.php.bak', 'api/../uploads/a.php', 'assets/js/test.js', 'tools/servisku/release.cjs'])
    assert.equal(eligible(file), false);
  for (const file of ['includes/config.php', 'api/services.php', 'wa-gateway/src/routes/send.js',
    'database/migration_promotions.sql', 'assets/js/kasir.js']) assert.equal(eligible(file), true);
});

test('Paket terpisah meninggalkan data toko dan sumber tetap sama', t => {
  const { project, dest } = setup(t);
  const first = build(project, dest);
  assert.equal(first.status, 'PAKET_COCOK');
  for (const name of ['database/servisku.db', 'storage', 'uploads', 'backups', 'wa-gateway/.env', 'wa-gateway/media'])
    assert.equal(fs.existsSync(path.join(first.output, name)), false);
  assert.equal(fs.readFileSync(path.join(project, 'database/servisku.db'), 'utf8'), 'privat');
  assert.notEqual(build(project, dest).output, first.output);
  assert.deepEqual(verify(project, first.output), first);
});

test('Pemeriksaan ulang menolak tambahan data atau perubahan kode', t => {
  const { project, dest, put } = setup(t);
  const a = build(project, dest);
  put(a.output, 'database/servisku.db', 'tambahan');
  assert.throws(() => verify(project, a.output), /ISI_PAKET_TIDAK_DIIZINKAN/);
  const b = build(project, dest);
  put(b.output, 'includes/config.php', 'diubah');
  assert.throws(() => verify(project, b.output), /ISI_KODE_BERBEDA/);
});

test('Berkas wajib hilang atau tujuan tidak aman ditolak', t => {
  const { project, dest } = setup(t);
  assert.throws(() => build(project, project), /TUJUAN_DI_DALAM_SUMBER/);
  fs.unlinkSync(path.join(project, 'api/kasir.php'));
  assert.throws(() => build(project, dest), /KOMPONEN_WAJIB_HILANG/);
  assert.deepEqual(fs.readdirSync(dest), []);
});
