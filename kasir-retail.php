<?php
// =============================================================================
// ServisKu - Halaman Kasir Retail / Penjualan Aksesoris
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$pageTitle  = 'Kasir eceran';
$activePage = 'kasir';

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="sk-section p-6 lg:p-8 min-h-[calc(100vh-64px)] space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4">
        <div>
            <h1 class="text-3xl font-bold tracking-tight text-on-surface flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-4xl">point_of_sale</span>
                Penjualan eceran
            </h1>
            <p class="text-on-surface-variant font-medium text-sm mt-2">Pilih barang, lalu periksa keranjang sebelum menerima uang.</p>
        </div>
        <div class="flex gap-3">
            <a href="<?= BASE_URL ?>/kasir.php" class="px-4 py-2.5 bg-surface-container-low border border-outline-variant/30 text-on-surface rounded-xl font-medium hover:bg-surface-container-highest transition-colors flex items-center gap-2 text-sm shadow-sm">
                <span class="material-symbols-outlined text-lg">build_circle</span>
                Kasir Servis
            </a>
            <button class="px-4 py-2.5 bg-primary text-on-primary rounded-xl font-medium hover:opacity-90 transition-all flex items-center gap-2 text-sm shadow-sm" onclick="startNewRetailSale()">
                <span class="material-symbols-outlined text-lg">add_shopping_cart</span>
                Transaksi Baru
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <div class="xl:col-span-8 space-y-6">
            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-sm p-5 md:p-6 space-y-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold text-on-surface flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary">person_search</span>
                        Pelanggan (Opsional)
                    </h2>
                    <span class="text-xs text-on-surface-variant font-semibold" id="retail-sale-number">Draft belum dibuat</span>
                </div>

                <div class="relative">
                    <input type="text" id="retail-customer-search" class="w-full px-4 py-3 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm outline-none" placeholder="Cari pelanggan: nama / no WA..." autocomplete="off">
                    <div id="retail-customer-results" class="hidden absolute top-full left-0 right-0 mt-1 bg-surface-container-lowest border border-outline-variant/30 rounded-xl shadow-xl max-h-56 overflow-y-auto z-30"></div>
                </div>

                <div class="flex items-center justify-between bg-surface-container rounded-xl p-3 border border-outline-variant/20">
                    <div>
                        <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant">Pelanggan terpilih</div>
                        <div class="text-sm font-semibold text-on-surface" id="retail-customer-selected">Pelanggan Umum (Walk-in)</div>
                    </div>
                    <button class="px-3 py-1.5 rounded-lg border border-outline-variant/30 text-xs font-bold hover:bg-surface-container-highest" onclick="clearRetailCustomer()">Reset</button>
                </div>
            </div>

            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-sm p-5 md:p-6 space-y-5">
                <h2 class="text-lg font-bold text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">inventory_2</span>
                    Tambah barang
                </h2>

                <div class="relative">
                    <input type="text" id="retail-item-search" class="w-full px-4 py-3 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm outline-none" placeholder="Cari nama, SKU, atau kategori" autocomplete="off">
                    <div id="retail-item-results" class="hidden absolute top-full left-0 right-0 mt-1 bg-surface-container-lowest border border-outline-variant/30 rounded-xl shadow-xl max-h-56 overflow-y-auto z-20"></div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div class="md:col-span-2">
                        <label class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant">Barang terpilih</label>
                        <input type="text" id="retail-item-selected" class="w-full mt-1 px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm" readonly placeholder="Belum ada item dipilih">
                    </div>
                    <div>
                        <label class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant">Qty</label>
                        <input type="number" id="retail-item-qty" class="w-full mt-1 px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm" min="1" value="1">
                    </div>
                    <div>
                        <label class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant">Harga Jual (Rp)</label>
                        <input type="text" id="retail-item-price" class="w-full mt-1 px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm" data-rupiah placeholder="0">
                    </div>
                </div>

                <label id="retail-sn-field" class="hidden block text-xs font-bold text-on-surface-variant">
                    Nomor seri unit
                    <input type="text" id="retail-sn" autocomplete="off" class="w-full mt-1 px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl font-mono text-sm" placeholder="Pindai atau ketik satu nomor seri">
                </label>
                <div class="flex justify-end">
                    <button class="px-5 py-2.5 bg-primary text-on-primary rounded-xl font-bold text-sm shadow-sm hover:opacity-90" onclick="addRetailItem()">
                        + Tambah ke Keranjang
                    </button>
                </div>
            </div>

            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-sm p-5 md:p-6">
                <h2 class="text-lg font-bold text-on-surface mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">shopping_cart</span>
                    Keranjang Transaksi
                </h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant border-b border-outline-variant/20">
                                <th class="text-left py-2">Item</th>
                                <th class="text-center py-2">Qty</th>
                                <th class="text-right py-2">Harga</th>
                                <th class="text-right py-2">Total</th>
                                <th class="text-right py-2">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="retail-cart-body">
                            <tr><td colspan="5" class="py-6 text-center text-on-surface-variant italic">Belum ada item</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="xl:col-span-4 space-y-6">
            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-sm p-5 md:p-6 sticky top-24">
                <h2 class="text-lg font-bold text-on-surface mb-5 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary">payments</span>
                    Pembayaran
                </h2>

                <div class="space-y-3 text-sm mb-5">
                    <div class="flex justify-between"><span class="text-on-surface-variant">Subtotal</span><strong id="retail-subtotal">Rp 0</strong></div>
                    <div class="flex justify-between"><span class="text-on-surface-variant">Diskon Item</span><strong id="retail-item-discount">Rp 0</strong></div>
                    <div>
                        <label class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant">Diskon Transaksi</label>
                        <input type="text" id="retail-trx-discount" class="w-full mt-1 px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm" data-rupiah placeholder="0" oninput="recalcRetailPreview()">
                    </div>
                    <div>
                        <label class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant">Pajak</label>
                        <input type="text" id="retail-tax" class="w-full mt-1 px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm" data-rupiah placeholder="0" oninput="recalcRetailPreview()">
                    </div>
                    <div class="flex justify-between pt-3 border-t border-outline-variant/20 text-base">
                        <span class="font-bold">Total tagihan</span>
                        <span class="font-black text-primary" id="retail-grand-total">Rp 0</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-on-surface-variant">Sudah Dibayar</span>
                        <strong id="retail-paid-total">Rp 0</strong>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-on-surface-variant">Sisa Tagihan</span>
                        <strong id="retail-remaining" class="text-status-danger">Rp 0</strong>
                    </div>
                </div>

                <p id="retail-refund-info" class="text-sm mb-2 font-semibold text-primary" hidden></p>
                <section id="retail-checkout" aria-label="Pembayaran eceran">
                <div class="mb-4">
                    <label class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant">Metode Bayar</label>
                    <div class="grid grid-cols-3 gap-2 mt-2">
                        <button class="retail-pay-method px-2 py-2 rounded-lg border border-outline-variant/30 text-xs font-bold" data-method="tunai" onclick="selectRetailMethod('tunai')">Tunai</button>
                        <button class="retail-pay-method px-2 py-2 rounded-lg border border-outline-variant/30 text-xs font-bold" data-method="qris" onclick="selectRetailMethod('qris')">QRIS</button>
                        <button class="retail-pay-method px-2 py-2 rounded-lg border border-outline-variant/30 text-xs font-bold" data-method="transfer" onclick="selectRetailMethod('transfer')">Transfer</button>
                    </div>
                    <input type="hidden" id="retail-method" value="">
                    <label id="retail-proof-field" hidden class="text-sm font-semibold">
                        Bukti pembayaran ini
                        <input id="retail-proof" type="file" accept="image/jpeg,image/png,image/webp" class="block w-full text-xs my-2">
                        <span class="text-xs font-normal text-on-surface-variant">JPG, PNG atau WEBP hingga 5 MB</span>
                    </label>
                </div>

                <div class="mb-4">
                    <div class="flex items-center justify-between gap-2">
                        <label for="retail-pay-amount" class="font-bold">Uang diterima</label>
                        <button type="button" id="retail-exact-payment-btn" class="px-2.5 py-1 rounded-lg bg-primary-container text-on-primary-container text-[10px] font-black uppercase tracking-wider hover:bg-primary/15 transition-colors">
                            Uang Pas
                        </button>
                    </div>
                    <input type="text" id="retail-pay-amount" class="w-full mt-1 px-3 py-3 bg-surface-container border border-outline-variant/30 rounded-xl text-lg font-bold text-right" data-rupiah placeholder="0" oninput="recalcRetailPreview()">
                    <div class="mt-2 text-xs text-on-surface-variant">Kembalian <strong id="retail-change">Rp 0</strong></div>
                </div>

                <div id="retail-review" class="sk-payment-note" role="status" hidden></div>
                <div id="retail-pay-actions" class="grid grid-cols-2 gap-2">
                    <button class="py-2.5 rounded-xl border border-outline-variant/30 font-bold text-sm" onclick="submitRetailPayment(true)">Simpan DP</button>
                    <button class="py-2.5 rounded-xl bg-primary text-on-primary font-bold text-sm" onclick="submitRetailPayment(false)">Lunasi tagihan</button>
                </div>
                </section>
                <p role="status" id="retail-result" class="sk-payment-note" hidden></p>
                <a id="retail-receipt" hidden target="_blank" class="sk-button w-full" rel="noopener">Cetak struk</a>
            </div>

            <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-sm p-5 md:p-6">
                <h3 class="font-bold text-on-surface mb-3">Transaksi hari ini dan DP aktif</h3>
                <div class="text-xs text-on-surface-variant mb-3">Penerimaan sebelum retur <strong id="retail-income-today">Rp 0</strong></div>
                <div class="overflow-y-auto max-h-72">
                    <table class="w-full text-xs">
                        <tbody id="retail-today-body">
                            <tr><td class="py-3 text-on-surface-variant italic">Belum ada transaksi</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<input type="hidden" id="retail-sale-id" value="">

<style>
.retail-pay-method.active {
    border-color: var(--primary) !important;
    background: var(--primary-container) !important;
    color: var(--on-primary-container) !important;
}
</style>

<?php
$extraScripts = ['/assets/js/kasir-retail.js?v=' . filemtime(BASE_PATH . '/assets/js/kasir-retail.js')];
include BASE_PATH . '/templates/footer.php';
?>
