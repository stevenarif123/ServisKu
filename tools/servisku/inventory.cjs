'use strict';

// T01. Baca metadata saja. Jangan memuat konfigurasi atau sesi melalui aplikasi.
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');

const ROOT = path.resolve(__dirname, '../..');
const DB = 'database/servisku.db';
const FOLDERS = ['database', 'uploads', 'backups', 'storage/sessions',
  'wa-gateway/media', 'wa-gateway/.sessions', 'wa-gateway/logs', 'logs'];
const JOBS = ['backup-db.php', 'cleanup-drafts.php', 'maintenance-reminder.php'];

function command(executable, args, cwd) {
  try {
    return execFileSync(executable, args, {
      cwd, encoding: 'utf8', timeout: 15000, maxBuffer: 8 * 1024 * 1024,
      windowsHide: true, stdio: ['ignore', 'pipe', 'ignore']
    }).trim();
  } catch {
    return null; // Jangan cetak stderr atau argumen dari mesin toko.
  }
}

function json(value) {
  try { return JSON.parse(value); } catch { return null; }
}

function fileInfo(name) {
  try {
    const stat = fs.lstatSync(name);
    return stat.isFile() ? { status: 'ada', bytes: stat.size, mtime: stat.mtime.toISOString() }
      : { status: 'bukan berkas biasa' };
  } catch (error) {
    return { status: error.code === 'ENOENT' ? 'tidak ada' : 'gagal diperiksa' };
  }
}

// Tidak mengikuti symlink atau junction dan tidak mengeluarkan nama berkas.
function folderInfo(folder) {
  const info = { status: 'ada', files: 0, bytes: 0, skipped: 0, newest: null };
  function visit(current, top) {
    try {
      const stat = fs.lstatSync(current);
      if (stat.isSymbolicLink() || (top && !stat.isDirectory())) {
        info.skipped++;
      } else if (stat.isDirectory()) {
        for (const entry of fs.readdirSync(current)) visit(path.join(current, entry), false);
      } else if (stat.isFile()) {
        info.files++;
        info.bytes += stat.size;
        const stamp = stat.mtime.toISOString();
        if (!info.newest || stamp > info.newest) info.newest = stamp;
      } else {
        info.skipped++;
      }
    } catch (error) {
      if (top && error.code === 'ENOENT') info.status = 'tidak ada';
      else info.skipped++;
    }
  }
  visit(folder, true);
  if (info.skipped) info.status = 'tidak lengkap';
  return info;
}

function trackedCounts(raw) {
  if (raw === null) return null;
  const files = raw.split('\0').filter(Boolean);
  const result = Object.fromEntries(FOLDERS.map(dir => [
    dir, files.filter(f => f.startsWith(dir + '/') && !/\/(?:\.gitkeep|\.gitignore|\.htaccess)$/.test(f)).length
  ]));
  result['konfigurasi lokal'] = files.filter(f => /(^|\/)\.env$/.test(f)).length;
  return result;
}

function scheduledJobs(run) {
  if (process.platform !== 'win32') return null;
  // Jangan keluarkan nama, pemilik atau argumen tugas Windows.
  const script = [
    "$ErrorActionPreference = 'Stop'",
    '$tasks = @(Get-ScheduledTask | Where-Object { $_.State -ne "Disabled" })',
    '$counts = @{}',
    'foreach ($job in @("backup-db.php","cleanup-drafts.php","maintenance-reminder.php")) {',
    '  $runs = @()',
    '  foreach ($task in $tasks) {',
    '    foreach ($action in $task.Actions) {',
    '      $line = "$($action.Execute) $($action.Arguments) $($action.WorkingDirectory)"',
    '      if ($line -like "*ServisKu*" -and $line -like "*$job*") {',
    '        $info = Get-ScheduledTaskInfo -InputObject $task',
    '        $last = $null; $next = $null',
    '        if ($info.LastRunTime -and $info.LastRunTime.Year -gt 2000) { $last = $info.LastRunTime.ToUniversalTime().ToString("o") }',
    '        if ($info.NextRunTime -and $info.NextRunTime.Year -gt 2000) { $next = $info.NextRunTime.ToUniversalTime().ToString("o") }',
    '        $runs += @{ lastRunUtc = $last; nextRunUtc = $next; result = $info.LastTaskResult }',
    '        break',
    '      }',
    '    }',
    '  }',
    '  $counts[$job] = $runs',
    '}',
    '$counts | ConvertTo-Json -Compress -Depth 4'
  ].join('\n');
  const counts = json(run('powershell.exe', ['-NoProfile', '-NonInteractive', '-Command', script]));
  if (!counts || !JOBS.every(job => Array.isArray(counts[job]))) return null;
  return Object.fromEntries(JOBS.map(job => [job, counts[job]]));
}

function review(report) {
  const warnings = [];
  if (report.files[DB].status !== 'ada' || !report.files[DB].bytes)
    warnings.push('Database utama tidak ditemukan, kosong atau bukan berkas biasa. Jangan inisialisasi otomatis.');
  if (report.files[DB + '-wal'].bytes || report.files[DB + '-journal'].bytes)
    warnings.push('Ada jurnal SQLite berisi data. Menyalin berkas utama saja dapat menghilangkan perubahan.');
  if (Object.values(report.files).some(f => ['gagal diperiksa', 'bukan berkas biasa'].includes(f.status)))
    warnings.push('Ada jalur database yang perlu diperiksa langsung.');
  if (report.directories.uploads.status !== 'ada')
    warnings.push('Lokasi lampiran belum terverifikasi.');
  if (Object.values(report.directories).some(d => d.skipped))
    warnings.push('Ada berkas yang dilewati. Periksa izin, tautan dan perubahan berkas saat pemindaian.');
  if (report.tracked === null) warnings.push('Pelacakan Git belum terverifikasi.');
  else if (Object.values(report.tracked).some(n => n > 0))
    warnings.push('Git masih melacak isi direktori data atau konfigurasi lokal. Tinjau sebelum distribusi.');
  if (!report.php?.pdo_sqlite || !report.php?.sqlite3)
    warnings.push('Ekstensi SQLite di PHP CLI belum lengkap atau tidak dapat diperiksa.');
  if (!report.appZone || report.appZone !== report.machineZone)
    warnings.push('Cocokkan zona aplikasi, mesin dan waktu toko sebelum migrasi.');
  if (!report.jobs || !report.jobs['backup-db.php'].length)
    warnings.push('Jadwal backup Windows belum terkonfirmasi. Periksa juga penjadwal lain dan hasil tugas terakhir.');
  else if (report.jobs['backup-db.php'].some(job => !job.lastRunUtc || job.result !== 0 || !job.nextRunUtc))
    warnings.push('Periksa waktu dan hasil tugas backup. Riwayat atau jadwal berikutnya belum pasti.');
  if (report.freeBytesOnProjectVolume === null)
    warnings.push('Ruang kosong volume proyek tidak dapat diperiksa.');
  if (report.directories.backups.files === 0)
    warnings.push('Tidak ada berkas cadangan lokal yang terhitung.');
  return warnings;
}

function inventory(root = ROOT, run = (exe, args) => command(exe, args, root)) {
  const config = path.join(root, 'includes', 'config.php');
  let appZone = null;
  try {
    const source = fs.readFileSync(config, 'utf8');
    appZone = source.match(/^\s*date_default_timezone_set\s*\(\s*['"]([\w/+-]+)['"]/m)?.[1] ?? null;
  } catch { /* Nilai null menandai zona yang tidak dapat diverifikasi. */ }
  const php = json(run('php', ['-r', [
    "echo json_encode(['version'=>PHP_VERSION,",
    "'pdo_sqlite'=>extension_loaded('pdo_sqlite'),",
    "'sqlite3'=>extension_loaded('sqlite3'),",
    "'sqlite_version'=>extension_loaded('sqlite3') ? SQLite3::version()['versionString'] : null]);"
  ].join('')]));
  const files = Object.fromEntries(['', '-wal', '-shm', '-journal'].map(suffix => {
    const name = DB + suffix;
    return [name, fileInfo(path.join(root, name))];
  }));
  let freeBytesOnProjectVolume = null;
  try {
    const disk = fs.statfsSync(root);
    freeBytesOnProjectVolume = disk.bavail * disk.bsize;
  } catch { /* Disk tidak dapat dibaca atau versi Node belum mendukung statfs. */ }
  const report = {
    freeBytesOnProjectVolume,
    checkedAt: new Date().toISOString(), root, revision: run('git', ['rev-parse', '--short', 'HEAD']),
    node: process.version, php, appZone, machineZone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    files, directories: Object.fromEntries(FOLDERS.map(dir => [dir, folderInfo(path.join(root, dir))])),
    tracked: trackedCounts(run('git', ['ls-files', '-z', '--', ...FOLDERS, '.env', 'wa-gateway/.env'])),
    jobs: scheduledJobs(run)
  };
  report.warnings = review(report);
  return report;
}

if (require.main === module) {
  const report = inventory();
  console.log(JSON.stringify(report, null, 2));
  if (report.warnings.length) process.exitCode = 2;
}

module.exports = { inventory, trackedCounts, review, FOLDERS, DB, JOBS };
