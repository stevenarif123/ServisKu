<?php
// =============================================================================
// ServisKu - Pengaturan toko
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

$pageTitle  = 'Pengaturan';
$activePage = 'pengaturan';
$isAdmin    = hasRole('admin');

// Handle POST save settings (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
    $settingKeys = ['shop_name','shop_address','shop_phone','default_warranty_days',
                    'abandoned_days','maintenance_reminder_days','tc_text',
                    'wa_gateway_enabled','wa_gateway_url',
                    'wa_gateway_token','wa_rate_limit_ms','wa_queue_max_size'];
    foreach ($settingKeys as $key) {
        if (isset($_POST[$key])) {
            set_setting($key, trim($_POST[$key]));
        }
    }
    // Handle toggle fields that may not be sent when unchecked
    if (!isset($_POST['wa_gateway_enabled'])) {
        set_setting('wa_gateway_enabled', '0');
    }
    set_setting('wa_auto_send','0');
    $_SESSION['flash_success'] = 'Pengaturan berhasil disimpan';
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

// Load semua settings
$settings = [];
$allSettings = db_query("SELECT key, value FROM settings");
foreach ($allSettings as $s) {
    $settings[$s['key']] = $s['value'];
}
$s = fn($key, $default='') => $settings[$key] ?? $default;

// Users list
$users = db_query("SELECT * FROM users ORDER BY role ASC, full_name ASC");

// Handle user actions via AJAX (fetch dari api/users.php)
$flash = $_SESSION['flash_success'] ?? null;
unset($_SESSION['flash_success']);

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="sk-section p-6 lg:p-8 min-h-[calc(100vh-64px)] space-y-8">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4">
        <div>
            <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-4xl">settings_suggest</span>
                <h1 class="text-3xl font-bold tracking-tight text-on-surface">Pengaturan toko</h1>
            </div>
            <p class="text-on-surface-variant font-medium text-sm mt-2">Pilih bagian untuk mengubah pengaturan atau memeriksa status toko.</p>
        </div>
    </div>

    <?php if ($isAdmin): ?><nav class="sk-jump" aria-label="Bagian pengaturan"><a href="#atur-toko">Toko</a><a href="#atur-servis">Servis</a><a href="#atur-syarat">Syarat</a><a href="#atur-wa">WhatsApp</a><a href="#atur-akun">Akun</a><a href="#atur-data">Basis data</a><a href="#atur-backup">Cadangan</a></nav>
    <?php endif; ?>
    <?php if ($isAdmin): require_once BASE_PATH.'/includes/health.php'; ?>
    <details class="ops" id="kesehatan" open>
        <summary class="font-bold cursor-pointer">Kesehatan toko</summary>
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 mt-4">
        <?php foreach(ShopHealth::summary() as $label=>$value): ?>
            <div><dt class="text-sm"><?=htmlspecialchars($label)?></dt>
            <dd class="font-bold"><?=htmlspecialchars((string)$value)?></dd></div>
        <?php endforeach; ?>
        </dl>
        <small class="mt-3">Status terakhir yang dicatat aplikasi. Periksa penjadwal sistem bila belum ada hasil atau jadwal terlambat.</small>
    </details>
    <?php endif; ?>
    <?php if ($flash): ?>
    <script>document.addEventListener('DOMContentLoaded', () => toast.success(<?= json_encode($flash) ?>));</script>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        
        <!-- LEFT COLUMN: App Configuration -->
        <div class="lg:col-span-7 space-y-8">
            <form method="POST" class="space-y-8">
                <!-- Info Toko Card -->
                <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                    <div class="bg-surface-container-low/50 p-6 border-b border-outline-variant/10 text-on-surface h-16 flex items-center">
                        <h2 id="atur-toko" tabindex="-1" class="text-title-md font-bold flex items-center gap-2">
                            <span class="material-symbols-outlined text-primary">store</span> Informasi Toko
                        </h2>
                    </div>
                    <div class="p-6 space-y-6">
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Nama Toko <span class="text-error">*</span></label>
                            <input type="text" name="shop_name" class="w-full px-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium" value="<?= htmlspecialchars($s('shop_name','ServisKu')) ?>" required>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">WhatsApp / Telepon</label>
                                <div class="relative">
                                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant/60 font-medium">
                                        <span class="material-symbols-outlined text-[18px]">call</span>
                                    </span>
                                    <input type="text" name="shop_phone" class="w-full pl-11 pr-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium" value="<?= htmlspecialchars($s('shop_phone')) ?>">
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Alamat Toko</label>
                                <div class="relative">
                                    <span class="absolute left-4 top-4 text-on-surface-variant/60 font-medium">
                                        <span class="material-symbols-outlined text-[18px]">location_on</span>
                                    </span>
                                    <textarea name="shop_address" class="w-full pl-11 pr-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium h-full min-h-[50px] resize-none"><?= htmlspecialchars($s('shop_address')) ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Konfigurasi Servis -->
                <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                    <div class="bg-surface-container-low/50 p-6 border-b border-outline-variant/10 text-on-surface h-16 flex items-center">
                        <h2 id="atur-servis" tabindex="-1" class="text-title-md font-bold flex items-center gap-2">
                            <span class="material-symbols-outlined text-primary">handyman</span> Konfigurasi Servis
                        </h2>
                    </div>
                    <div class="p-6 space-y-6">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Garansi Default</label>
                                <div class="relative">
                                    <input type="number" name="default_warranty_days" class="w-full px-4 py-3 pr-16 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold" min="0" value="<?= (int)$s('default_warranty_days','30') ?>">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-xs font-bold">HARI</span>
                                </div>
                                <p class="text-[11px] text-on-surface-variant mt-2 bg-surface-container w-fit px-2 py-0.5 rounded">Masa garansi saat servis lunas</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Barang Terbengkalai</label>
                                <div class="relative">
                                    <input type="number" name="abandoned_days" class="w-full px-4 py-3 pr-16 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold" min="1" value="<?= (int)$s('abandoned_days','90') ?>">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-xs font-bold">HARI</span>
                                </div>
                                <p class="text-[11px] text-on-surface-variant mt-2 bg-surface-container w-fit px-2 py-0.5 rounded">Batas barang belum diambil</p>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Pengingat perawatan</label>
                            <div class="relative sm:w-1/2">
                                <input type="number" name="maintenance_reminder_days" class="w-full px-4 py-3 pr-16 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold" min="1" value="<?= (int)$s('maintenance_reminder_days','180') ?>">
                                <span class="absolute right-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-xs font-bold">HARI</span>
                            </div>
                            <p class="text-[11px] text-on-surface-variant mt-2 bg-surface-container w-fit px-2 py-0.5 rounded">Jeda auto-kirim WA reminder setelah servis terakhir</p>
                        </div>
                    </div>
                </div>

                <!-- Syarat & Ketentuan -->
                <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                    <div class="bg-surface-container-low/50 p-6 border-b border-outline-variant/10 text-on-surface flex flex-col justify-center">
                        <h2 id="atur-syarat" tabindex="-1" class="text-title-md font-bold flex items-center gap-2">
                            <span class="material-symbols-outlined text-primary">gavel</span> Syarat & Ketentuan
                        </h2>
                        <p class="text-xs text-on-surface-variant mt-1">Dicetak di formulir penerimaan & nota kasir</p>
                    </div>
                    <div class="p-6">
                        <textarea name="tc_text" class="w-full px-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium h-48 resize-y" placeholder="Masukkan syarat dan ketentuan..."><?= htmlspecialchars($s('tc_text')) ?></textarea>
                    </div>
                </div>

                <?php if ($isAdmin): ?>
                <!-- WhatsApp Gateway -->
                <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                    <div class="bg-surface-container-low/50 p-6 border-b border-outline-variant/10 text-on-surface flex flex-col justify-center">
                        <h2 id="atur-wa" tabindex="-1" class="text-title-md font-bold flex items-center gap-2">
                            <span class="material-symbols-outlined text-primary">chat</span> WhatsApp Gateway
                        </h2>
                        <p class="text-xs text-on-surface-variant mt-1">Konfigurasi integrasi WhatsApp Web Client aktif</p>
                    </div>
                    <div class="p-6 space-y-6">
                        <!-- Mode WA Aktif Toggle -->
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex-1">
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-1">Mode WA Aktif</label>
                                <p class="text-[11px] text-on-surface-variant leading-relaxed">
                                    <span class="font-semibold text-on-surface">Aktif:</span> Pesan dikirim otomatis via WA Gateway (tanpa klik manual).<br>
                                    <span class="font-semibold text-on-surface">Nonaktif:</span> Menggunakan link wa.me (operator klik manual untuk kirim).
                                </p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer shrink-0 mt-1">
                                <input type="hidden" name="wa_gateway_enabled" value="0">
                                <input type="checkbox" aria-label="Aktifkan koneksi WhatsApp" name="wa_gateway_enabled" value="1" class="sr-only peer" <?= $s('wa_gateway_enabled','0') === '1' ? 'checked' : '' ?>>
                                <div class="w-11 h-6 bg-surface-container-highest rounded-full peer peer-checked:bg-primary peer-focus:ring-4 peer-focus:ring-primary/20 transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
                            </label>
                        </div>

                        <!-- Auto-send Toggle -->
                        <div class="flex items-start justify-between gap-4">
                            <div class="flex-1">
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-1">Pengiriman otomatis</label>
                                <p class="text-[11px] text-on-surface-variant">Kirim pesan otomatis saat event terjadi (status servis berubah, reminder, dll)</p>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer shrink-0 mt-1">
                                <input type="hidden" name="wa_auto_send" value="0">
                                <input type="checkbox" disabled class="sr-only peer"><span>Ditahan sampai keputusan pemilik</span>
                                <div class="w-11 h-6 bg-surface-container-highest rounded-full peer peer-checked:bg-primary peer-focus:ring-4 peer-focus:ring-primary/20 transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:after:translate-x-full"></div>
                            </label>
                        </div>

                        <hr class="border-outline-variant/10">

                        <!-- Gateway URL -->
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Alamat gateway</label>
                            <div class="relative">
                                <span class="absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant/60">
                                    <span class="material-symbols-outlined text-[18px]">link</span>
                                </span>
                                <input type="text" name="wa_gateway_url" class="w-full pl-11 pr-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-mono" value="<?= htmlspecialchars($s('wa_gateway_url','http://127.0.0.1:3001')) ?>" placeholder="http://127.0.0.1:3001">
                            </div>
                            <p class="text-[11px] text-on-surface-variant mt-2 bg-surface-container w-fit px-2 py-0.5 rounded">Base URL service WA Gateway (Node.js)</p>
                        </div>

                        <!-- Token -->
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Token Autentikasi</label>
                            <div class="flex gap-2">
                                <div class="relative flex-1">
                                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant/60">
                                        <span class="material-symbols-outlined text-[18px]">key</span>
                                    </span>
                                    <input type="password" name="wa_gateway_token" id="wa-gateway-token" class="w-full pl-11 pr-12 py-3 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-mono" value="<?= htmlspecialchars($s('wa_gateway_token','')) ?>" placeholder="Token akan di-generate otomatis">
                                    <button type="button" onclick="toggleTokenVisibility()" class="absolute right-3 top-1/2 -translate-y-1/2 text-on-surface-variant/60 hover:text-primary transition-colors" title="Tampilkan/Sembunyikan">
                                        <span class="material-symbols-outlined text-[18px]" id="wa-token-eye-icon">visibility</span>
                                    </button>
                                </div>
                                <button type="button" onclick="generateWaToken()" class="px-4 py-3 bg-primary/10 hover:bg-primary/20 text-primary font-bold text-xs rounded-xl transition-colors flex items-center gap-1.5 shrink-0 border border-primary/20">
                                    <span class="material-symbols-outlined text-[16px]">refresh</span> Generate
                                </button>
                            </div>
                            <p class="text-[11px] text-on-surface-variant mt-2 bg-surface-container w-fit px-2 py-0.5 rounded">Token 64-karakter hex untuk autentikasi antara PHP dan WA Gateway</p>
                        </div>

                        <hr class="border-outline-variant/10">

                        <!-- Rate Limit & Queue -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Rate Limit</label>
                                <div class="relative">
                                    <input type="number" name="wa_rate_limit_ms" class="w-full px-4 py-3 pr-16 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold" min="1000" step="500" value="<?= (int)$s('wa_rate_limit_ms','3000') ?>">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-xs font-bold">MS</span>
                                </div>
                                <p class="text-[11px] text-on-surface-variant mt-2 bg-surface-container w-fit px-2 py-0.5 rounded">Jeda minimum antar pesan</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Maks Antrian</label>
                                <div class="relative">
                                    <input type="number" name="wa_queue_max_size" class="w-full px-4 py-3 pr-20 bg-surface-container-low border border-transparent focus:border-primary/50 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold" min="10" value="<?= (int)$s('wa_queue_max_size','1000') ?>">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-xs font-bold">PESAN</span>
                                </div>
                                <p class="text-[11px] text-on-surface-variant mt-2 bg-surface-container w-fit px-2 py-0.5 rounded">Batas antrian pesan keluar</p>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <button type="submit" class="w-full sm:w-auto px-8 py-4 bg-gradient-to-r from-primary to-primary-dim text-on-primary font-bold rounded-xl shadow-[0_8px_20px_-4px_rgba(60,96,138,0.3)] hover:-translate-y-0.5 active:scale-95 transition-all text-sm uppercase tracking-wider flex items-center justify-center gap-2 group">
                    <span class="material-symbols-outlined transition-transform group-hover:scale-110">save</span>
                    Simpan Semua Pengaturan
                </button>
            </form>
        </div>

        <!-- RIGHT COLUMN -->
        <div class="lg:col-span-5 space-y-8">
            <!-- Manajemen Pengguna -->
            <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10 flex flex-col h-full max-h-[600px]">
                <div class="bg-surface-container-low/50 p-6 border-b border-outline-variant/10 text-on-surface flex justify-between items-center h-16 shrink-0">
                    <h2 id="atur-akun" tabindex="-1" class="text-title-md font-bold flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary">group</span> Manajemen Akun
                    </h2>
                    <button class="px-3 py-1.5 bg-primary/10 hover:bg-primary/20 text-primary font-bold text-xs rounded-lg transition-colors flex items-center gap-1" onclick="openModal('modal-add-user')">
                        <span class="material-symbols-outlined text-[14px]">person_add</span> Tambah
                    </button>
                </div>
                <div class="overflow-auto flex-1 p-0 m-0">
                    <ul class="divide-y divide-outline-variant/10">
                        <?php foreach ($users as $u): ?>
                        <li class="p-4 hover:bg-surface-container transition-colors flex items-center justify-between group">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-primary-container text-on-primary-container flex items-center justify-center font-bold text-sm shrink-0 uppercase">
                                    <?= substr(htmlspecialchars($u['full_name']), 0, 2) ?>
                                </div>
                                <div class="truncate">
                                    <div class="font-bold text-sm text-on-surface truncate flex items-center gap-2">
                                        <?= htmlspecialchars($u['full_name']) ?>
                                        <span class="px-1.5 py-0.5 text-[9px] uppercase tracking-wider font-bold rounded <?= $u['role']==='admin'?'bg-primary-container text-primary':($u['role']==='kasir'?'bg-status-warning-bg text-status-warning':'bg-surface-variant text-on-surface-variant') ?>">
                                            <?= getRoleLabel($u['role']) ?>
                                        </span>
                                    </div>
                                    <div class="text-[0.7rem] text-on-surface-variant truncate font-mono mt-0.5">
                                        @<?= htmlspecialchars($u['username']) ?> <?= $u['phone'] ? ' • '.$u['phone'] : '' ?>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-1 opacity-60 group-hover:opacity-100 transition-opacity">
                                <button class="w-8 h-8 flex items-center justify-center rounded-md hover:bg-white text-on-surface-variant hover:text-primary transition-colors border border-transparent shadow-sm" onclick="editUser(<?= htmlspecialchars(json_encode($u)) ?>)" title="Edit">
                                    <span class="material-symbols-outlined text-[16px]">edit</span>
                                </button>
                                <?php if ($u['id'] != currentUser()['id']): ?>
                                <button class="w-8 h-8 flex items-center justify-center rounded-md hover:bg-white text-on-surface-variant hover:text-error transition-colors border border-transparent shadow-sm" onclick="toggleUser(<?= $u['id'] ?>, <?= $u['is_active'] ?>)" title="<?= $u['is_active']?'Nonaktifkan':'Aktifkan' ?>">
                                    <span class="material-symbols-outlined text-[16px] <?= $u['is_active']?'':'text-error' ?>"><?= $u['is_active'] ? 'lock_open_right' : 'lock' ?></span>
                                </button>
                                <?php endif; ?>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <!-- Database & Backup -->
            <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                <div class="bg-surface-container-low/50 p-6 border-b border-outline-variant/10 text-on-surface h-16 flex items-center">
                    <h2 id="atur-data" tabindex="-1" class="text-title-md font-bold flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary">database</span> Basis Data
                    </h2>
                </div>
                <div class="p-6 text-sm">
                    <?php
                    $formatBackupSize = static function (?string $bytes): string {
                        $size = (int) ($bytes ?? 0);
                        if ($size <= 0) {
                            return '-';
                        }
                        if ($size >= 1024 * 1024) {
                            return round($size / (1024 * 1024), 2) . ' MB';
                        }
                        return round($size / 1024, 1) . ' KB';
                    };
                    $dbSize = file_exists(DB_PATH) ? round(filesize(DB_PATH) / 1024, 1) : 0;
                    $backupsDir = BASE_PATH . '/backups/';
                    $backups = is_dir($backupsDir) ? glob($backupsDir . '*.db') : [];
                    rsort($backups);
                    $lastBackupAt = trim($s('last_backup_at'));
                    $lastBackupFile = trim($s('last_backup_file'));
                    $lastBackupPath = trim($s('last_backup_path'));
                    $lastBackupSize = $formatBackupSize($s('last_backup_size_bytes'));
                    $lastBackupIntegrity = strtolower(trim($s('last_backup_integrity')));
                    $hasVerifiedBackup = $lastBackupAt !== '' && $lastBackupFile !== '' && $lastBackupIntegrity === 'ok';
                    ?>
                    <div class="grid grid-cols-2 gap-4 mb-6">
                        <div class="bg-surface-container-low border border-outline-variant/20 rounded-xl p-4 flex flex-col justify-center">
                            <span class="text-[0.65rem] font-bold uppercase tracking-widest text-on-surface-variant mb-1">Ukuran File</span>
                            <span class="font-extrabold text-lg text-on-surface"><?= $dbSize ?> <span class="text-xs">KB</span></span>
                        </div>
                        <div class="bg-surface-container-low border border-outline-variant/20 rounded-xl p-4 flex flex-col justify-center">
                            <span class="text-[0.65rem] font-bold uppercase tracking-widest text-on-surface-variant mb-1">Total Backup</span>
                            <span class="font-extrabold text-lg text-on-surface"><?= count($backups) ?> <span class="text-xs">File</span></span>
                        </div>
                    </div>

                    <button type="button" id="btn-backup-manual" class="w-full flex items-center justify-center gap-2 py-2.5 bg-surface-container border border-outline-variant/30 text-on-surface font-bold rounded-xl hover:bg-surface-container-highest transition-colors shadow-sm" onclick="runManualBackup()">
                        <span class="material-symbols-outlined text-[18px]">save</span> Cadangkan sekarang
                    </button>
                    <p class="text-[11px] text-on-surface-variant mt-2">Backup dijalankan aman via sesi admin, hasil ditampilkan dalam modal.</p>

                    <div class="mt-6 pt-6 border-t border-outline-variant/10">
                        <h4 class="text-[0.7rem] font-bold uppercase tracking-widest text-on-surface-variant mb-3">Backup Terverifikasi Terakhir</h4>
                        <?php if ($hasVerifiedBackup): ?>
                        <div class="bg-surface-container-low border border-outline-variant/20 rounded-xl p-4 space-y-3">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Waktu</div>
                                    <div class="text-sm font-bold text-on-surface"><?= htmlspecialchars(formatDate($lastBackupAt)) ?></div>
                                </div>
                                <div>
                                    <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Integritas</div>
                                    <div class="text-sm font-bold text-status-success">OK</div>
                                </div>
                                <div>
                                    <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Ukuran</div>
                                    <div class="text-sm font-bold text-on-surface"><?= htmlspecialchars($lastBackupSize) ?></div>
                                </div>
                                <div>
                                    <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">File</div>
                                    <div class="text-sm font-mono font-semibold text-on-surface truncate" title="<?= htmlspecialchars($lastBackupFile) ?>"><?= htmlspecialchars($lastBackupFile) ?></div>
                                </div>
                            </div>
                            <?php if ($lastBackupPath !== ''): ?>
                            <div class="border-t border-outline-variant/10 pt-3">
                                <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Lokasi</div>
                                <div class="text-[11px] font-mono text-on-surface-variant break-all"><?= htmlspecialchars($lastBackupPath) ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php else: ?>
                        <div class="bg-surface-container-low border border-dashed border-outline-variant/30 rounded-xl p-4 text-sm text-on-surface-variant">
                            Belum ada backup terverifikasi
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($backups)): ?>
                    <div class="mt-6 pt-6 border-t border-outline-variant/10">
                        <h4 class="text-[0.7rem] font-bold uppercase tracking-widest text-on-surface-variant mb-3">Backup Terbaru</h4>
                        <ul class="space-y-2">
                            <?php foreach (array_slice($backups, 0, 3) as $bk): ?>
                            <li class="flex justify-between items-center text-xs p-2 bg-surface-container-low rounded-lg border border-transparent hover:border-outline-variant/20 transition-colors">
                                <span class="text-on-surface font-mono truncate mr-2" title="<?= basename($bk) ?>"><?= basename($bk) ?></span>
                                <span class="font-bold text-primary shrink-0"><?= round(filesize($bk)/1024, 1) ?> KB</span>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Sistem Info -->
            <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                <div class="bg-surface-container-low/50 px-6 py-4 border-b border-outline-variant/10 text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary text-[18px]">info</span>
                    <h2 class="text-sm font-bold uppercase tracking-widest">Tentang aplikasi</h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-2 gap-y-4 gap-x-2 text-sm font-mono">
                        <div><div class="text-[10px] uppercase text-on-surface-variant font-sans tracking-wide">Versi</div><div class="font-bold text-primary"><?= APP_VERSION ?></div></div>
                        <div><div class="text-[10px] uppercase text-on-surface-variant font-sans tracking-wide">PHP Env</div><div class="font-semibold text-on-surface"><?= phpversion() ?></div></div>
                        <div><div class="text-[10px] uppercase text-on-surface-variant font-sans tracking-wide">SQLite</div><div class="font-semibold text-on-surface"><?= SQLite3::version()['string'] ?? '—' ?></div></div>
                        <div><div class="text-[10px] uppercase text-on-surface-variant font-sans tracking-wide">Daemon</div><div class="font-semibold text-on-surface truncate" title="<?= $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown' ?>"><?= $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown' ?></div></div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="mt-6 pt-6 border-t border-outline-variant/10 space-y-3">
                        <button onclick="openModal('modal-change-password')" class="w-full flex items-center gap-2 px-4 py-2.5 bg-surface-container border border-outline-variant/30 text-on-surface font-bold rounded-xl hover:bg-surface-container-highest transition-colors shadow-sm text-sm">
                            <span class="material-symbols-outlined text-[18px]">lock_reset</span> Ubah kata sandi saya
                        </button>
                    </div>
                </div>
            </div>

            <!-- Export Data -->
            <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                <div class="bg-surface-container-low/50 px-6 py-4 border-b border-outline-variant/10 text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary text-[18px]">download</span>
                    <h2 class="text-sm font-bold uppercase tracking-widest">Ekspor data (CSV)</h2>
                </div>
                <div class="p-6 space-y-2">
                    <button onclick="exportData('services')" class="w-full flex items-center gap-2 px-4 py-2.5 bg-surface-container border border-outline-variant/30 text-on-surface font-medium rounded-xl hover:bg-surface-container-highest transition-colors text-sm">
                        <span class="material-symbols-outlined text-[16px] text-primary">build</span> Ekspor servis bulan ini
                    </button>
                    <button onclick="exportData('inventory')" class="w-full flex items-center gap-2 px-4 py-2.5 bg-surface-container border border-outline-variant/30 text-on-surface font-medium rounded-xl hover:bg-surface-container-highest transition-colors text-sm">
                        <span class="material-symbols-outlined text-[16px] text-primary">inventory_2</span> Ekspor persediaan
                    </button>
                    <button onclick="exportData('finance', '&period=<?= date('Y-m') ?>')" class="w-full flex items-center gap-2 px-4 py-2.5 bg-surface-container border border-outline-variant/30 text-on-surface font-medium rounded-xl hover:bg-surface-container-highest transition-colors text-sm">
                        <span class="material-symbols-outlined text-[16px] text-primary">account_balance</span> Ekspor keuangan bulan ini
                    </button>
                    <button onclick="exportData('customers')" class="w-full flex items-center gap-2 px-4 py-2.5 bg-surface-container border border-outline-variant/30 text-on-surface font-medium rounded-xl hover:bg-surface-container-highest transition-colors text-sm">
                        <span class="material-symbols-outlined text-[16px] text-primary">group</span> Ekspor pelanggan
                    </button>
                    <button onclick="exportData('sales')" class="w-full flex items-center gap-2 px-4 py-2.5 bg-surface-container border border-outline-variant/30 text-on-surface font-medium rounded-xl hover:bg-surface-container-highest transition-colors text-sm">
                        <span class="material-symbols-outlined text-[16px] text-primary">point_of_sale</span> Ekspor penjualan eceran
                    </button>
                </div>
            </div>

            <!-- Backup Restore -->
            <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                <div class="bg-surface-container-low/50 px-6 py-4 border-b border-outline-variant/10 text-on-surface flex justify-between items-center">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[18px]">restore</span>
                        <h2 id="atur-backup" tabindex="-1" class="text-sm font-bold uppercase tracking-widest">Cadangkan dan pulihkan</h2>
                    </div>
                    <button onclick="createBackupViaAPI()" class="px-3 py-1.5 bg-primary/10 hover:bg-primary/20 text-primary font-bold text-xs rounded-lg transition-colors flex items-center gap-1">
                        <span class="material-symbols-outlined text-[14px]">add</span> Buat Backup
                    </button>
                </div>
                <div id="backup-restore-list" class="max-h-64 overflow-y-auto">
                    <div class="p-4 text-center text-xs text-on-surface-variant">Memuat...</div>
                </div>
            </div>
            <script>document.addEventListener('DOMContentLoaded', () => loadBackupList());</script>

        </div>
    </div>
</div>

<!-- Modal Tambah/Edit User -->
<div class="fixed inset-0 z-50 bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-add-user">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-md overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-add-user-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary border-2 border-primary/20 rounded-full p-1" style="font-size:18px;">badge</span> 
                <span id="user-modal-title">Tambah Pengguna</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-add-user')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <input type="hidden" id="user-id">
            
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Nama Lengkap <span class="text-error">*</span></label>
                    <input type="text" id="user-fullname" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Username <span class="text-error">*</span></label>
                    <input type="text" id="user-username" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-mono">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Password <span class="text-error">*</span></label>
                    <input type="password" id="user-password" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="Min. 6 char">
                    <p id="pw-hint" class="text-[9px] text-on-surface-variant mt-1" style="display:none;">Biarkan kosong jika tetap</p>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Hak Akses</label>
                    <select id="user-role" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold cursor-pointer">
                        <option value="admin">Admin / Owner</option>
                        <option value="kasir">Kasir</option>
                        <option value="teknisi" selected>Teknisi</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">No WhatsApp</label>
                <input type="text" id="user-phone" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="08...">
            </div>

        </div>
        <div class="p-6 border-t border-outline-variant/20 bg-surface-container-low flex justify-end gap-3">
            <button class="px-6 py-2.5 rounded-xl text-on-surface shadow-sm bg-surface-container-lowest hover:bg-surface-container font-bold text-sm transition-colors border border-outline-variant/30" onclick="closeModal('modal-add-user')">Batal</button>
            <button class="px-6 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all flex items-center gap-2" id="btn-save-user" onclick="saveUser()">
                Simpan
            </button>
        </div>
    </div>
</div>

<!-- Modal Sukses Backup -->
<div class="fixed inset-0 z-50 bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-backup-success">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-backup-success-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-status-success border-2 border-status-success/20 rounded-full p-1" style="font-size:18px;">check_circle</span>
                <span>Backup Berhasil Dibuat</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-backup-success')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <div class="bg-surface-container-low border border-outline-variant/20 rounded-xl p-4">
                <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">File Backup</div>
                <div id="backup-success-file" class="text-sm font-mono font-semibold text-on-surface break-all">-</div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="bg-surface-container-low border border-outline-variant/20 rounded-xl p-3">
                    <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Ukuran</div>
                    <div id="backup-success-size" class="text-sm font-bold text-on-surface">-</div>
                </div>
                <div class="bg-surface-container-low border border-outline-variant/20 rounded-xl p-3">
                    <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Total Backup</div>
                    <div id="backup-success-total" class="text-sm font-bold text-on-surface">-</div>
                </div>
            </div>
            <div class="bg-surface-container-low border border-outline-variant/20 rounded-xl p-3">
                <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Integritas</div>
                <div id="backup-success-integrity" class="text-sm font-bold text-on-surface">-</div>
            </div>
            <details class="bg-surface-container-low border border-outline-variant/20 rounded-xl p-3">
                <summary class="cursor-pointer text-xs font-bold uppercase tracking-widest text-on-surface-variant">Lihat Output</summary>
                <pre id="backup-success-raw" class="mt-3 text-[11px] whitespace-pre-wrap font-mono text-on-surface"></pre>
            </details>
        </div>
        <div class="p-6 border-t border-outline-variant/20 bg-surface-container-low flex justify-end gap-3">
            <button class="px-6 py-2.5 rounded-xl text-on-surface shadow-sm bg-surface-container-lowest hover:bg-surface-container font-bold text-sm transition-colors border border-outline-variant/30" onclick="location.reload()">Refresh List</button>
            <button class="px-6 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all" onclick="closeModal('modal-backup-success')">Tutup</button>
        </div>
    </div>
</div>

<style>
/* Utilities for animating modals */
#modal-add-user.open { opacity: 1; pointer-events: auto; }
#modal-add-user.open #modal-add-user-content { transform: scale(1); }

#modal-backup-success.open { opacity: 1; pointer-events: auto; }
#modal-backup-success.open #modal-backup-success-content { transform: scale(1); }
</style>

<script>
function parseBackupOutput(output) {
    const lines = String(output || '').split(/\r?\n/).filter(Boolean);
    const okLine = lines.find(l => l.includes('[OK]')) || '';
    const doneLine = lines.find(l => l.includes('[DONE]')) || '';
    const integrityLine = lines.find(l => /integrity check:/i.test(l)) || '';

    let filePath = '-';
    let fileName = '-';
    let size = '-';
    const okMatch = okLine.match(/Backup dibuat:\s*(.+?)\s*\(([^)]+)\)/i);
    if (okMatch) {
        filePath = okMatch[1]?.trim() || '-';
        fileName = filePath.split(/[\\/]/).pop() || filePath;
        size = okMatch[2]?.trim() || '-';
    }

    let total = '-';
    const doneMatch = doneLine.match(/Total backup tersimpan:\s*(\d+)/i);
    if (doneMatch) {
        total = doneMatch[1] + ' file';
    }

    let integrity = '-';
    const integrityMatch = integrityLine.match(/Integrity check:\s*(.+)$/i);
    if (integrityMatch) {
        integrity = integrityMatch[1]?.trim().toUpperCase() || '-';
    }

    return { filePath, fileName, size, total, integrity };
}

async function runManualBackup() {
    confirmAction('Buat backup database sekarang?', async () => {
        const btn = document.getElementById('btn-backup-manual');
        const original = btn.innerHTML;

        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span> Memproses...';

        try {
            const res = await fetch(`${BASE_URL}/cron/backup-db.php?manual=1`, {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });

            const text = await res.text();

            if (!res.ok || !text.includes('[OK]')) {
                throw new Error(text || 'Backup gagal dijalankan');
            }

            const parsed = parseBackupOutput(text);
            document.getElementById('backup-success-file').textContent = parsed.fileName;
            document.getElementById('backup-success-size').textContent = parsed.size;
            document.getElementById('backup-success-total').textContent = parsed.total;
            document.getElementById('backup-success-integrity').textContent = parsed.integrity;
            document.getElementById('backup-success-raw').textContent = text.trim();

            toast.success('Backup berhasil dibuat');
            openModal('modal-backup-success');
        } catch (err) {
            console.error(err);
            toast.error('Backup gagal: ' + (err?.message || 'Unknown error'));
        } finally {
            btn.disabled = false;
            btn.innerHTML = original;
        }
    }, {
        title: 'Backup Manual Database',
        confirmText: 'Ya, Backup',
        cancelText: 'Batal'
    });
}

function editUser(u) {
    document.getElementById('user-id').value       = u.id;
    document.getElementById('user-fullname').value = u.full_name;
    document.getElementById('user-username').value = u.username;
    document.getElementById('user-role').value     = u.role;
    document.getElementById('user-phone').value    = u.phone || '';
    document.getElementById('user-password').value = '';
    document.getElementById('user-modal-title').textContent = 'Edit Pengguna: ' + u.full_name;
    document.getElementById('pw-hint').style.display = '';
    openModal('modal-add-user');
}

async function saveUser() {
    const id  = document.getElementById('user-id').value;
    const btn = document.getElementById('btn-save-user');
    const payload = {
        full_name: document.getElementById('user-fullname').value.trim(),
        username:  document.getElementById('user-username').value.trim(),
        password:  document.getElementById('user-password').value,
        role:      document.getElementById('user-role').value,
        phone:     document.getElementById('user-phone').value.trim(),
    };

    if (!payload.full_name) { toast.error('Nama wajib diisi'); return; }
    if (!payload.username)  { toast.error('Username wajib diisi'); return; }
    if (!id && !payload.password) { toast.error('Password wajib diisi untuk user baru'); return; }
    if (payload.password && payload.password.length < 6) { toast.error('Password minimal 6 karakter'); return; }

    btn.disabled = true; btn.textContent = 'Menyimpan...';
    const url    = id ? `${BASE_URL}/api/users.php?id=${id}` : `${BASE_URL}/api/users.php`;
    const method = id ? 'PUT' : 'POST';
    const res    = await api(url, { method, body: payload });
    btn.disabled = false; btn.textContent = 'Simpan';

    if (res.success) {
        toast.success(res.message);
        closeModal('modal-add-user');
        setTimeout(() => location.reload(), 800);
    } else {
        toast.error(res.message);
    }
}

async function toggleUser(id, isActive) {
    const action = isActive ? 'nonaktifkan' : 'aktifkan';
    confirmAction(`${action.charAt(0).toUpperCase() + action.slice(1)} pengguna ini?`, async () => {
        const res = await api(`${BASE_URL}/api/users.php?id=${id}`, {
            method: 'PUT', body: { is_active: isActive ? 0 : 1 }
        });
        if (res.success) { toast.success(res.message); setTimeout(() => location.reload(), 700); }
        else toast.error(res.message);
    });
}

// ── Password Change ───────────────────────────────────────────────────────────
async function changeMyPassword() {
    const currentPw = document.getElementById('pw-current').value;
    const newPw     = document.getElementById('pw-new').value;
    const confirmPw = document.getElementById('pw-confirm').value;

    if (!currentPw) { toast.error('Password lama wajib diisi'); return; }
    if (newPw.length < 6) { toast.error('Password baru minimal 6 karakter'); return; }
    if (newPw !== confirmPw) { toast.error('Konfirmasi password tidak cocok'); return; }

    const res = await api(`${BASE_URL}/api/users.php?action=change_password`, {
        method: 'POST',
        body: { current_password: currentPw, new_password: newPw, confirm_password: confirmPw }
    });

    if (res.success) {
        toast.success(res.message);
        document.getElementById('pw-current').value = '';
        document.getElementById('pw-new').value = '';
        document.getElementById('pw-confirm').value = '';
        closeModal('modal-change-password');
    } else {
        toast.error(res.message);
    }
}

// ── Export Data ───────────────────────────────────────────────────────────────
function exportData(type, extraParams = '') {
    const url = `${BASE_URL}/api/export.php?type=${type}${extraParams}`;
    window.open(url, '_blank');
}

// ── Backup Restore ────────────────────────────────────────────────────────────
async function loadBackupList() {
    const res = await api(`${BASE_URL}/api/backup.php?action=list`);
    const list = document.getElementById('backup-restore-list');
    if (!res.success || !res.data?.length) {
        list.innerHTML = '<p class="text-xs text-on-surface-variant p-3">Tidak ada backup tersedia</p>';
        return;
    }
    list.innerHTML = res.data.map(b => `
        <div class="flex justify-between items-center p-3 border-b border-outline-variant/10 last:border-0 hover:bg-surface-container-low transition-colors">
            <div>
                <div class="text-xs font-mono font-semibold text-on-surface">${escHtml(b.filename)}</div>
                <div class="text-[10px] text-on-surface-variant">${escHtml(b.date)} · ${b.size_mb} MB</div>
            </div>
            <div class="flex gap-1">
                <button class="px-2 py-1 text-[10px] font-bold bg-primary/10 text-primary rounded-lg hover:bg-primary/20 transition-colors" onclick="restoreBackup('${escHtml(b.filename)}')">Restore</button>
                <button class="px-2 py-1 text-[10px] font-bold bg-error/10 text-error rounded-lg hover:bg-error/20 transition-colors" onclick="deleteBackup('${escHtml(b.filename)}')">Hapus</button>
            </div>
        </div>
    `).join('');
}

async function createBackupViaAPI() {
    const res = await api(`${BASE_URL}/api/backup.php?action=create`, { method: 'POST', body: {} });
    if (res.success) {
        toast.success(res.message);
        loadBackupList();
    } else {
        toast.error(res.message);
    }
}

function restoreBackup(filename) {
    confirmAction(
        `PERHATIAN: Restore akan mengganti database saat ini dengan backup "${filename}". Backup otomatis akan dibuat sebelum restore. Lanjutkan?`,
        async () => {
            const res = await api(`${BASE_URL}/api/backup.php?action=restore`, {
                method: 'POST', body: { filename }
            });
            if (res.success) {
                toast.success(res.message);
                setTimeout(() => location.reload(), 2000);
            } else {
                toast.error(res.message);
            }
        },
        { title: 'Restore Database', confirmText: 'Ya, Restore', danger: true }
    );
}

function deleteBackup(filename) {
    confirmAction(`Hapus backup "${filename}"?`, async () => {
        const res = await api(`${BASE_URL}/api/backup.php?filename=${encodeURIComponent(filename)}`, { method: 'DELETE' });
        if (res.success) { toast.success(res.message); loadBackupList(); }
        else toast.error(res.message);
    }, { title: 'Hapus Backup', confirmText: 'Ya, Hapus', danger: true });
}

// Force change password check
document.addEventListener('DOMContentLoaded', () => {
    const params = new URLSearchParams(window.location.search);
    if (params.get('force_change_password') === '1') {
        toast.warning('Anda harus mengganti password sebelum melanjutkan');
        openModal('modal-change-password');
    }
});

// ── WhatsApp Gateway Token ────────────────────────────────────────────────────
function generateWaToken() {
    const array = new Uint8Array(32);
    crypto.getRandomValues(array);
    const token = Array.from(array, b => b.toString(16).padStart(2, '0')).join('');
    const input = document.getElementById('wa-gateway-token');
    input.value = token;
    input.type = 'text';
    document.getElementById('wa-token-eye-icon').textContent = 'visibility_off';
    toast.success('Token baru di-generate. Jangan lupa simpan pengaturan.');
}

function toggleTokenVisibility() {
    const input = document.getElementById('wa-gateway-token');
    const icon = document.getElementById('wa-token-eye-icon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.textContent = 'visibility_off';
    } else {
        input.type = 'password';
        icon.textContent = 'visibility';
    }
}
</script>

<!-- Modal Ganti Password -->
<div class="fixed inset-0 z-50 bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-change-password">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col transform scale-95 transition-transform duration-300">
        <div class="p-5 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">lock_reset</span> Ganti Password
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-change-password')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Password Lama</label>
                <input type="password" id="pw-current" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" autocomplete="current-password">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Password Baru</label>
                <input type="password" id="pw-new" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="Min. 6 karakter" autocomplete="new-password">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Konfirmasi Password Baru</label>
                <input type="password" id="pw-confirm" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" autocomplete="new-password">
            </div>
        </div>
        <div class="p-5 border-t border-outline-variant/20 bg-surface-container flex justify-end gap-3">
            <button class="px-5 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-lowest hover:bg-surface-container border border-outline-variant/30 transition-all" onclick="closeModal('modal-change-password')">Batal</button>
            <button class="px-5 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all" onclick="changeMyPassword()">Simpan</button>
        </div>
    </div>
</div>
<style>
#modal-change-password.open { opacity: 1; pointer-events: auto; }
#modal-change-password.open > div { transform: scale(1); }
</style>

<?php include BASE_PATH . '/templates/footer.php'; ?>

