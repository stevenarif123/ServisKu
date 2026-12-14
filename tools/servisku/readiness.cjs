'use strict';

// T08. Hanya menguji instalasi sintetis. Kode keluar nol belum berarti siap rilis.
const path = require('node:path');
const { spawnSync } = require('node:child_process');

const ROOT = path.resolve(__dirname, '../..');

function suite(node) {
  const phpFiles = [
    'includes/db.php', 'includes/schema-migrations.php', 'includes/request-policy.php',
    'includes/auth.php', 'includes/helpers.php', 'api/users.php', 'tools/servisku/migrate.php',
    'tests/migrations.php', 'tests/request-policy.php', 'api/backup.php',
    'cron/backup-db.php', 'includes/backup-runner.php'
  ];
  const jobs = phpFiles.map(file => ['Sintaks ' + file, 'php', ['-l', file]]);
  for (const file of ['inventory', 'recovery', 'release', 'backup']) {
    jobs.push(['Sintaks ' + file, node, ['--check', 'tools/servisku/' + file + '.cjs']]);
  }
  jobs.push(
    ['Sintaks transaksi', node, ['--check', 'tests/transactions.cjs']],
    ['T01 T02 T03 T07 inventaris, pemulihan, paket dan backup lengkap', node,
      ['--test', 'tests/inventory.test.cjs', 'tests/recovery.test.cjs', 'tests/release.test.cjs']],
    ['T05 migrasi berversi', 'php', ['tests/migrations.php']],
    ['T06 peran, sesi dan audit', 'php', ['tests/request-policy.php']],
    ['T08 transaksi servis dan retail pada instalasi kosong', node, ['tests/transactions.cjs', '--schema']]
  );
  return jobs;
}

function assess(checks, inventoryExit) {
  const failures = checks.filter(c => !c.passed).map(c => c.name);
  if (failures.length || ![0, 2].includes(inventoryExit)) {
    return { code: 1, status: 'PENGUJIAN_GAGAL', failures };
  }
  return inventoryExit === 2
    ? { code: 2, status: 'PERIKSA_PERINGATAN_INVENTARIS', failures }
    : { code: 0, status: 'OTOMATIS_LULUS_MENUNGGU_UJI_TOKO', failures };
}

function main() {
  const checks = [];
  for (const [name, bin, args] of suite(process.execPath)) {
    console.log('\n--- ' + name + ' ---');
    const r = spawnSync(bin, args, { cwd: ROOT, stdio: 'inherit', windowsHide: true, timeout: 180000 });
    if (r.error) console.error(r.error.code);
    checks.push({ name, passed: r.status === 0 && !r.error });
  }
  const inv = spawnSync(process.execPath, ['tools/servisku/inventory.cjs'],
    { cwd: ROOT, encoding: 'utf8', windowsHide: true, timeout: 65000 });
  let status = inv.status;
  try {
    const result = JSON.parse(inv.stdout);
    if (!Array.isArray(result.warnings)) throw new Error('Inventaris tidak lengkap.');
    console.log('\nVersi kode', result.revision, 'Node', result.node, 'PHP', result.php?.version);
    for (const warning of result.warnings) console.log('PERHATIAN', warning);
    if (result.warnings.length && status === 0) status = 2;
  } catch {
    status = 1;
    console.error('Inventaris tidak dapat diverifikasi.');
  }
  const result = assess(checks, status);
  console.log('\n' + result.status);
  console.log('Pemeriksaan otomatis lulus', checks.length - result.failures.length, 'dari', checks.length);
  for (const failure of result.failures) console.error('GAGAL', failure);
  console.log('Bukti terpisah diperlukan untuk pemulihan toko, cetak, akses tiga peran dan persetujuan pemilik.');
  process.exitCode = result.code;
}

if (require.main === module) main();
module.exports = { assess, suite };
