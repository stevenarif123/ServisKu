<?php
// =============================================================================
// ServisKu - Upload Foto Servis (Mobile First)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir', 'teknisi']);

$pageTitle = 'Upload Foto Servis';
$activePage = 'upload-foto';

$prefillServiceId = (int) ($_GET['service_id'] ?? 0);

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="p-4 md:p-8 w-full max-w-7xl mx-auto">
    <div class="mb-6 md:mb-8">
        <h2 class="text-2xl md:text-3xl font-bold tracking-tight text-on-surface flex items-center gap-2">
            <span class="material-symbols-outlined text-primary text-3xl">photo_camera</span>
            Upload Foto Kondisi Servis
        </h2>
        <p class="text-on-surface-variant text-sm mt-2">
            Halaman ini dioptimalkan untuk HP: pilih servis yang belum punya foto, ambil dari kamera, lalu upload cepat.
        </p>
    </div>

    <div class="grid grid-cols-3 gap-3 mb-5" id="summary-cards">
        <div class="bg-surface-container-lowest border border-outline-variant/20 rounded-xl p-3 md:p-4">
            <div class="text-[10px] uppercase tracking-wider text-on-surface-variant font-bold">Servis Aktif</div>
            <div class="text-xl md:text-2xl font-black text-on-surface mt-1" id="sum-active">0</div>
        </div>
        <div class="bg-surface-container-lowest border border-warning/20 rounded-xl p-3 md:p-4">
            <div class="text-[10px] uppercase tracking-wider text-on-surface-variant font-bold">Belum Ada Foto</div>
            <div class="text-xl md:text-2xl font-black text-status-warning mt-1" id="sum-missing">0</div>
        </div>
        <div class="bg-surface-container-lowest border border-primary/20 rounded-xl p-3 md:p-4">
            <div class="text-[10px] uppercase tracking-wider text-on-surface-variant font-bold">Sudah Ada Foto</div>
            <div class="text-xl md:text-2xl font-black text-primary mt-1" id="sum-with-photo">0</div>
        </div>
    </div>

    <div class="bg-surface-container-lowest border border-outline-variant/20 rounded-2xl p-4 md:p-5 mb-5 shadow-sm">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="md:col-span-2">
                <label class="block text-[11px] font-bold uppercase tracking-wider text-on-surface-variant mb-1">Cari Servis</label>
                <input type="text" id="photo-search" class="w-full bg-surface-container-low border border-outline-variant/30 rounded-xl px-4 py-2.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none" placeholder="No servis / nama pelanggan / no HP">
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-on-surface-variant mb-1">Status</label>
                <select id="photo-status" class="w-full bg-surface-container-low border border-outline-variant/30 rounded-xl px-3 py-2.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none">
                    <option value="">Semua Status</option>
                    <option value="antrian">Antrian</option>
                    <option value="dicek">Sedang Dicek</option>
                    <option value="menunggu_part">Menunggu Part</option>
                    <option value="dikerjakan">Dikerjakan</option>
                    <option value="selesai">Selesai</option>
                    <option value="siap_diambil">Siap Diambil</option>
                </select>
            </div>
            <div class="flex md:justify-end items-end">
                <button id="btn-refresh" class="w-full md:w-auto px-4 py-2.5 bg-primary text-on-primary rounded-xl text-sm font-bold hover:bg-primary-dim transition-colors">
                    Muat Ulang
                </button>
            </div>
        </div>
        <label class="mt-3 inline-flex items-center gap-2 text-sm text-on-surface-variant select-none">
            <input type="checkbox" id="missing-only" checked class="rounded border-outline-variant text-primary focus:ring-primary/30">
            Tampilkan servis yang belum ada foto saja
        </label>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <section class="bg-surface-container-lowest border border-outline-variant/20 rounded-2xl p-4 shadow-sm min-h-[280px]">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-bold text-on-surface text-sm uppercase tracking-wider flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] text-primary">list_alt</span>
                    Daftar Servis
                </h3>
                <span class="text-xs text-on-surface-variant" id="service-list-meta">0 item</span>
            </div>
            <div id="service-list" class="space-y-2 max-h-[65vh] overflow-y-auto pr-1">
                <div class="text-sm text-on-surface-variant p-4 text-center">Memuat data...</div>
            </div>
        </section>

        <section class="bg-surface-container-lowest border border-outline-variant/20 rounded-2xl p-4 shadow-sm" id="upload-panel">
            <h3 class="font-bold text-on-surface text-sm uppercase tracking-wider flex items-center gap-2 mb-3">
                <span class="material-symbols-outlined text-[18px] text-primary">upload</span>
                Upload Foto
            </h3>

            <div id="selected-service-empty" class="text-sm text-on-surface-variant bg-surface-container-low rounded-xl p-4 border border-outline-variant/10">
                Pilih servis dari daftar di kiri, lalu ambil foto dari kamera HP.
            </div>

            <div id="selected-service-box" class="hidden">
                <div class="bg-surface-container-low rounded-xl p-4 border border-outline-variant/10 mb-4">
                    <div class="text-[11px] uppercase tracking-wider text-on-surface-variant font-bold">Servis Terpilih</div>
                    <div class="text-lg font-black text-primary" id="sel-service-number">-</div>
                    <div class="text-sm font-semibold text-on-surface" id="sel-customer">-</div>
                    <div class="text-xs text-on-surface-variant mt-1" id="sel-unit">-</div>
                    <div class="text-xs text-on-surface-variant mt-1" id="sel-status">-</div>
                </div>

                <input id="photo-input-camera" type="file" accept="image/*" capture="environment" multiple class="hidden">
                <input id="photo-input-gallery" type="file" accept="image/*" multiple class="hidden">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mb-3">
                    <button id="btn-open-camera" class="px-4 py-3 rounded-xl bg-primary text-on-primary text-sm font-bold hover:bg-primary-dim transition-colors flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-[18px]">photo_camera</span>
                        Ambil dari Kamera
                    </button>
                    <button id="btn-open-gallery" class="px-4 py-3 rounded-xl bg-surface-container border border-outline-variant/30 text-on-surface text-sm font-bold hover:bg-surface-container-high transition-colors flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-[18px]">collections</span>
                        Pilih dari Galeri
                    </button>
                </div>

                <div id="upload-preview-wrap" class="hidden mb-3">
                    <div class="text-xs font-bold uppercase tracking-wider text-on-surface-variant mb-2">Preview File Terpilih</div>
                    <div id="upload-preview" class="grid grid-cols-3 sm:grid-cols-4 gap-2"></div>
                </div>

                <div id="upload-progress" class="hidden mb-3">
                    <div class="flex justify-between mb-1 text-xs text-on-surface-variant">
                        <span>Uploading...</span>
                        <span id="upload-progress-text">0%</span>
                    </div>
                    <div class="w-full h-2 bg-surface-container rounded-full overflow-hidden">
                        <div id="upload-progress-bar" class="h-full bg-primary w-0 transition-all duration-200"></div>
                    </div>
                </div>

                <button id="btn-upload" class="w-full px-4 py-3 rounded-xl bg-status-success text-white text-sm font-bold hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed transition-all" disabled>
                    Upload Foto ke Servis
                </button>

                <div class="mt-4">
                    <div class="flex items-center justify-between mb-2">
                        <div class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">Foto Tersimpan</div>
                        <div class="text-xs text-on-surface-variant" id="existing-photo-count">0 foto</div>
                    </div>
                    <div id="existing-photos" class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                        <div class="text-xs text-on-surface-variant col-span-full">Belum ada foto.</div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<?php
$inlineScript = 'window.PREFILL_SERVICE_ID = ' . (int)$prefillServiceId . ';';
$extraScripts = ['/assets/js/upload-foto.js'];
include BASE_PATH . '/templates/footer.php';
?>
