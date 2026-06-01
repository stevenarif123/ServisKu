<?php
// =============================================================================
// ServisKu - Upload Bukti Pembayaran (Mobile First)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$pageTitle = 'Upload Bukti Bayar';
$activePage = 'upload-bukti-bayar';

$prefillServiceId = (int)($_GET['service_id'] ?? 0);
$prefillMethod = trim((string)($_GET['method'] ?? ''));

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="p-4 md:p-8 w-full max-w-7xl mx-auto space-y-5">
    <div>
        <h2 class="text-2xl md:text-3xl font-bold tracking-tight text-on-surface flex items-center gap-2">
            <span class="material-symbols-outlined text-primary text-3xl">add_photo_alternate</span>
            Upload Bukti Pembayaran
        </h2>
        <p class="text-on-surface-variant text-sm mt-2">
            Khusus untuk metode non-tunai (QRIS, transfer, debit, kredit, lainnya). Bisa upload langsung dari HP.
        </p>
    </div>

    <div class="grid grid-cols-3 gap-3">
        <div class="bg-surface-container-lowest border border-outline-variant/20 rounded-xl p-3 md:p-4">
            <div class="text-[10px] uppercase tracking-wider text-on-surface-variant font-bold">Belum Lunas</div>
            <div class="text-xl md:text-2xl font-black text-on-surface mt-1" id="sum-unpaid">0</div>
        </div>
        <div class="bg-surface-container-lowest border border-primary/20 rounded-xl p-3 md:p-4">
            <div class="text-[10px] uppercase tracking-wider text-on-surface-variant font-bold">Sudah Ada Bukti</div>
            <div class="text-xl md:text-2xl font-black text-primary mt-1" id="sum-proof">0</div>
        </div>
        <div class="bg-surface-container-lowest border border-warning/20 rounded-xl p-3 md:p-4">
            <div class="text-[10px] uppercase tracking-wider text-on-surface-variant font-bold">Belum Ada Bukti</div>
            <div class="text-xl md:text-2xl font-black text-status-warning mt-1" id="sum-no-proof">0</div>
        </div>
    </div>

    <div class="bg-surface-container-lowest border border-outline-variant/20 rounded-2xl p-4 md:p-5 shadow-sm">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="md:col-span-2">
                <label class="block text-[11px] font-bold uppercase tracking-wider text-on-surface-variant mb-1">Cari Servis</label>
                <input type="text" id="proof-search" class="w-full bg-surface-container-low border border-outline-variant/30 rounded-xl px-4 py-2.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none" placeholder="No servis / pelanggan / no HP">
            </div>
            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-on-surface-variant mb-1">Status Servis</label>
                <select id="proof-status" class="w-full bg-surface-container-low border border-outline-variant/30 rounded-xl px-3 py-2.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none">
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
                <button id="btn-proof-refresh" class="w-full md:w-auto px-4 py-2.5 bg-primary text-on-primary rounded-xl text-sm font-bold hover:bg-primary-dim transition-colors">Muat Ulang</button>
            </div>
        </div>

        <label class="mt-3 inline-flex items-center gap-2 text-sm text-on-surface-variant select-none">
            <input type="checkbox" id="proof-only-missing" checked class="rounded border-outline-variant text-primary focus:ring-primary/30">
            Tampilkan servis yang belum ada bukti bayar saja
        </label>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <section class="bg-surface-container-lowest border border-outline-variant/20 rounded-2xl p-4 shadow-sm min-h-[280px]">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-bold text-on-surface text-sm uppercase tracking-wider flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px] text-primary">receipt_long</span>
                    Daftar Servis Belum Lunas
                </h3>
                <span class="text-xs text-on-surface-variant" id="proof-list-meta">0 item</span>
            </div>
            <div id="proof-service-list" class="space-y-2 max-h-[65vh] overflow-y-auto pr-1">
                <div class="text-sm text-on-surface-variant p-4 text-center">Memuat data...</div>
            </div>
        </section>

        <section class="bg-surface-container-lowest border border-outline-variant/20 rounded-2xl p-4 shadow-sm">
            <h3 class="font-bold text-on-surface text-sm uppercase tracking-wider flex items-center gap-2 mb-3">
                <span class="material-symbols-outlined text-[18px] text-primary">upload</span>
                Upload Bukti Bayar
            </h3>

            <div id="proof-selected-empty" class="text-sm text-on-surface-variant bg-surface-container-low rounded-xl p-4 border border-outline-variant/10">
                Pilih servis dari daftar di kiri untuk upload bukti pembayaran.
            </div>

            <div id="proof-selected-box" class="hidden space-y-4">
                <div class="bg-surface-container-low rounded-xl p-4 border border-outline-variant/10">
                    <div class="text-[11px] uppercase tracking-wider text-on-surface-variant font-bold">Servis Terpilih</div>
                    <div class="text-lg font-black text-primary" id="proof-sel-number">-</div>
                    <div class="text-sm font-semibold text-on-surface" id="proof-sel-customer">-</div>
                    <div class="text-xs text-on-surface-variant mt-1" id="proof-sel-unit">-</div>
                    <div class="text-xs text-on-surface-variant mt-1" id="proof-sel-sisa">-</div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-on-surface-variant mb-1">Metode Pembayaran</label>
                    <select id="proof-method" class="w-full bg-surface-container-low border border-outline-variant/30 rounded-xl px-3 py-2.5 text-sm focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none">
                        <option value="qris">QRIS</option>
                        <option value="transfer">Transfer</option>
                        <option value="debit">Debit</option>
                        <option value="kredit">Kredit</option>
                        <option value="lainnya">Lainnya</option>
                    </select>
                </div>

                <input id="proof-file-camera" type="file" accept="image/*" capture="environment" class="hidden">
                <input id="proof-file-gallery" type="file" accept="image/*" class="hidden">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <button id="btn-proof-camera" class="px-4 py-3 rounded-xl bg-primary text-on-primary text-sm font-bold hover:bg-primary-dim transition-colors flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-[18px]">photo_camera</span>
                        Ambil dari Kamera
                    </button>
                    <button id="btn-proof-gallery" class="px-4 py-3 rounded-xl bg-surface-container border border-outline-variant/30 text-on-surface text-sm font-bold hover:bg-surface-container-high transition-colors flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-[18px]">collections</span>
                        Pilih dari Galeri
                    </button>
                </div>

                <div id="proof-upload-preview-wrap" class="hidden rounded-xl border border-outline-variant/20 bg-surface-container-low p-3">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-on-surface-variant">Preview Bukti</span>
                        <button type="button" id="btn-proof-clear-file" class="text-[11px] font-bold text-error hover:underline">Hapus</button>
                    </div>
                    <img id="proof-upload-preview" src="" alt="Preview bukti bayar" class="w-full max-h-60 object-contain rounded-lg border border-outline-variant/20 bg-surface-container-lowest">
                </div>

                <button id="btn-proof-upload" class="w-full px-4 py-3 rounded-xl bg-status-success text-white text-sm font-bold hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed transition-all" disabled>
                    Upload Bukti Pembayaran
                </button>

                <a id="btn-proof-open-kasir" href="#" class="w-full px-4 py-3 rounded-xl bg-primary/10 text-primary text-sm font-bold hover:bg-primary/20 transition-colors flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-[18px]">point_of_sale</span>
                    Buka Servis di Kasir
                </a>

                <div class="rounded-xl border border-outline-variant/20 bg-surface-container-low p-3">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-on-surface-variant mb-2">Bukti Tersimpan</div>
                    <div id="proof-existing-wrap" class="text-xs text-on-surface-variant">Belum ada bukti pembayaran.</div>
                </div>
            </div>
        </section>
    </div>
</div>

<?php
$inlineScript = 'window.PREFILL_PAYMENT_PROOF_SERVICE_ID = ' . (int)$prefillServiceId . '; window.PREFILL_PAYMENT_METHOD = ' . json_encode($prefillMethod) . ';';
$extraScripts = ['/assets/js/upload-bukti-bayar.js'];
include BASE_PATH . '/templates/footer.php';
?>
