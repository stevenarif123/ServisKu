'use strict';

// T03. Bentuk paket baru tanpa mengubah indeks Git atau direktori instalasi.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { destination, within } = require('./recovery.cjs');
const ROOT = path.resolve(__dirname, '../..');

const php = (dir, names) => names.split(' ').map(name => dir + name + '.php');
const core = new Set([
  'includes/work-queue.php', 'templates/work-queue.php', 'assets/css/desk.css', 'assets/js/desk.js',
  'includes/checkout.php', 'includes/reports.php', 'includes/service-intake.php', 'includes/service-workflow.php',
  'includes/payment-journal.php', 'includes/promo-pricing.php', 'includes/stock-availability.php', 'includes/stock-units.php',
  '.htaccess', 'ServisKu.bat', 'Start ServisKu.vbs', 'start-servisku.ps1',
  ...php('', 'antrean-wa giliran cetak-retail audit-log cetak-nota garansi index input-servis inventory kasir-retail kasir koreksi laporan login pelanggan pengaturan-promo pengaturan router supplier upload-bukti-bayar upload-foto whatsapp-admin whatsapp-inbox workshop'),
  ...php('includes/', 'health messaging shifts auth config db helpers pricing promo-pricing qrcode request-policy schema-migrations wa-gateway-client wa-helper'),
  ...php('templates/', '403 footer header sidebar aftercare po-detail'),
  ...php('cron/', 'backup-db cleanup-drafts maintenance-reminder'),
  ...php('api/', 'operations auth backup checklist communications corrections customers export finance inventory kasir laporan notifications promotions purchase-orders sales service-details service-photos services signature suppliers upload users wa-chats wa-comm-logs wa-messages wa-qr wa-risk-accept wa-send-status wa-send wa-session wa-status wa-webhook'),
  'assets/css/local.css', 'assets/js/chart.umd.min.js', 'assets/css/inter.woff2', 'assets/css/symbols.woff2', 'assets/css/inter-LICENSE.txt', 'assets/css/symbols-LICENSE.txt', 'assets/js/chart-LICENSE.txt', 'assets/css/tailwind-LICENSE.txt', 'assets/css/forms-LICENSE.txt',
  'assets/js/qrcode.js', 'assets/js/operations.js', 'assets/css/operations.css', 'assets/css/style.css', 'assets/css/print.css', 'assets/css/laporan.css', 'assets/css/service-workflow.css',
  ...'app kasir-retail kasir koreksi laporan service-form service-workflow upload-bukti-bayar upload-foto whatsapp-inbox workshop'.split(' ').map(n => 'assets/js/' + n + '.js'),
  'database/migration_promotions.sql', 'database/migration_retail_pos.sql',
  'tools/servisku/backup.cjs', 'tools/servisku/inventory.cjs', 'tools/servisku/recovery.cjs',
  'includes/backup-runner.php',
  'wa-gateway/package.json', 'wa-gateway/package-lock.json',
  'wa-gateway/src/index.js', 'wa-gateway/src/config.js'
]);

const gatewayNames = new Set('auth chats contacts qr send session status message-listener message-sender phone-utils session-manager whatsapp logger queue'.split(' ').map(s => s + '.js'));

function eligible(name) {
  return core.has(name)
    || gatewayNames.has(name.split('/').pop()) && /^wa-gateway\/src\/(?:routes|services|utils|middleware)\/[a-z][a-z0-9-]*\.js$/.test(name)
    || /^vendor\/(?:phpqrcode\/)?(?:qr[a-z0-9_-]*|phpqrcode)\.php$/i.test(name);
}

function ensure(ok, code) {
  if (!ok) throw Object.assign(new Error(code), { releaseCode: code });
}

function hash(file) {
  return crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex');
}

// Rekursi hanya ke direktori kode yang disetujui. Mode verifikasi memeriksa
// juga setiap direktori tambahan, termasuk direktori kosong.
const allowedDirs = new Set(['api', 'assets', 'assets/css', 'assets/js', 'cron', 'database',
  'tools', 'tools/servisku',
  'includes', 'templates', 'vendor', 'vendor/phpqrcode', 'wa-gateway', 'wa-gateway/src',
  ...['routes', 'services', 'utils', 'middleware'].map(d => 'wa-gateway/src/' + d)]);

function list(root, strict = false) {
  const entries = new Map();
  function visit(parent) {
    for (const name of fs.readdirSync(path.join(root, parent)).sort()) {
      const rel = parent ? parent + '/' + name : name;
      const directory = allowedDirs.has(rel);
      if (!directory && !eligible(rel)) {
        ensure(!strict, 'ISI_PAKET_TIDAK_DIIZINKAN');
        continue;
      }
      const file = path.join(root, rel);
      const s = fs.lstatSync(file);
      ensure(!s.isSymbolicLink() && within(root, fs.realpathSync(file)), 'TAUTAN_DITOLAK');
      if (directory) {
        ensure(s.isDirectory(), 'DIREKTORI_KODE_TIDAK_VALID');
        visit(rel);
      } else {
        ensure(s.isFile(), 'BERKAS_KODE_TIDAK_VALID');
        entries.set(rel, hash(file));
      }
    }
  }
  visit('');
  for (const rel of core) ensure(entries.has(rel), 'KOMPONEN_WAJIB_HILANG ' + rel);
  for (const file of gatewayNames) {
    ensure([...entries.keys()].some(p => p.startsWith('wa-gateway/src/') && p.endsWith('/' + file)),
      'KOMPONEN_GATEWAY_HILANG ' + file);
  }
  return entries;
}

function verify(project, candidate) {
  const source = fs.realpathSync(project);
  const output = fs.realpathSync(candidate);
  ensure(!within(source, output) && !within(output, source), 'PAKET_BERTUMPUK');
  const expected = list(source);
  const actual = list(output, true);
  ensure(actual.size === expected.size, 'JUMLAH_BERKAS_BERBEDA');
  for (const [name, sha] of expected) ensure(actual.get(name) === sha, 'ISI_KODE_BERBEDA');
  return { status: 'PAKET_COCOK', files: actual.size, output };
}

function build(project, parent) {
  const source = fs.realpathSync(project);
  const dest = destination(source, parent);
  const files = list(source);
  const output = fs.mkdtempSync(path.join(dest, 'ServisKu-kode-'));
  try {
    for (const rel of files.keys()) {
      const from = path.join(source, rel);
      const to = path.join(output, rel);
      ensure(fs.lstatSync(from).isFile() && within(source, fs.realpathSync(from)), 'SUMBER_BERUBAH');
      fs.mkdirSync(path.dirname(to), { recursive: true });
      fs.copyFileSync(from, to, fs.constants.COPYFILE_EXCL);
      ensure(hash(to) === files.get(rel), 'SUMBER_BERUBAH');
    }
    return verify(source, output);
  } catch (error) {
    error.incomplete = output;
    throw error;
  }
}

if (require.main === module) {
  const [action, dir] = process.argv.slice(2);
  try {
    ensure(dir && path.isAbsolute(dir) && ['build', 'verify'].includes(action),
      'GUNAKAN_build_ATAU_verify_DAN_JALUR_ABSOLUT');
    console.log(JSON.stringify(action === 'build' ? build(ROOT, dir) : verify(ROOT, dir), null, 2));
  } catch (error) {
    console.error(JSON.stringify({ status: 'GAGAL', incomplete: error.incomplete,
      code: error.releaseCode || error.recoveryCode || error.code || 'PERIKSA_PAKET' }));
    process.exitCode = 1;
  }
}

module.exports = { eligible, core, gatewayNames, build, verify };
