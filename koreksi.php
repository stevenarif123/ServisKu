<?php
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
requireRole(['admin','kasir']);
$pageTitle = 'Retur dan Pengembalian DP';
$activePage = 'koreksi';
include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>
<div class="sk-section p-5 lg:p-8 space-y-6 text-on-surface" id="corrections">
    <header>
        <h1 class="text-2xl lg:text-3xl font-bold tracking-tight">Retur dan pengembalian DP</h1>
        <p class="text-sm text-on-surface-variant mt-2">Admin lain harus memeriksa bukti dan menyetujui pengajuan. Aplikasi hanya mencatat pengembalian dana. Transfer atau penyerahan tunai dilakukan terpisah.</p>
    </header>
    <div class="grid grid-cols-1 xl:grid-cols-5 gap-6 items-start">
        <section class="xl:col-span-2 rounded-2xl border border-outline-variant/30 bg-surface-container-lowest p-5 space-y-5">
            <h2 class="text-lg font-bold">Cari nota asal</h2>
            <form id="lookup-form" class="space-y-3">
                <label>Jenis nota<select id="source"><option value="service">Servis</option><option value="sale">Retail</option></select></label>
                <label>Nomor nota<input id="number" required maxlength="90" autocomplete="off" placeholder="Masukkan nomor lengkap"></label>
                <button class="bg-primary text-on-primary">Cari nota</button>
            </form>
            <p id="lookup-result" class="text-sm text-on-surface-variant" role="status"></p>
            <form id="request-form" hidden class="space-y-4">
                <h3 id="origin" class="font-bold"></h3>
                <div id="return-fields" class="space-y-3">
                    <label>Barang yang dikembalikan<select id="line"></select></label>
                    <label>Jumlah unit<input type="number" min="1" id="quantity" required value="1"></label>
                    <label>Tujuan barang<select id="disposition"><option value="karantina">Karantina untuk diperiksa</option><option value="tersedia">Layak dijual kembali</option></select></label>
                </div>
                <label>Nominal pengembalian (Rp)<input id="amount" type="number" min="0" required></label>
                <p class="text-sm text-on-surface-variant" id="limit"></p>
                <label>Metode pengembalian<select id="refund-method">
                    <option value="tunai">Tunai</option><option value="transfer">Transfer</option><option value="qris">QRIS</option>
                    <option value="debit">Debit</option><option value="kredit">Kredit</option><option value="lainnya">Lainnya</option>
                </select></label>
                <label>Alasan<textarea id="reason" required maxlength="300" rows="2"></textarea></label>
                <label>Rujukan bukti<input id="evidence" required maxlength="200" placeholder="Nomor bukti atau berita acara"></label>
                <button class="bg-primary text-on-primary">Ajukan koreksi</button>
            </form>
        </section>
        <section class="xl:col-span-3 min-w-0">
            <div class="flex items-center justify-between gap-2 mb-4">
                <h2 class="text-lg font-bold">Pengajuan dan keputusan</h2>
                <button id="reload" class="bg-surface-container-high">Muat ulang</button>
            </div>
            <div class="space-y-3" id="queue" aria-live="polite"></div>
        </section>
    </div>
</div>
<style>
#corrections [hidden]{display:none}
#corrections label{display:block;font-weight:600;font-size:.875rem}
#corrections :is(input,select,textarea){display:block;margin-top:.35rem;width:100%;padding:.65rem .8rem;border:1px solid var(--outline-variant,#b8bfcc);border-radius:.7rem;font-weight:400;background:var(--surface-container,#f4f6fa);color:var(--on-surface,#202634)}
#corrections button{font-size:.875rem;border-radius:.7rem;font-weight:600;padding:.65rem 1rem;cursor:pointer}
#corrections button:disabled{opacity:.5;cursor:wait}
#corrections article{overflow-wrap:anywhere}
</style>
<?php
$extraScripts = ['/assets/js/koreksi.js?v=' . filemtime(BASE_PATH . '/assets/js/koreksi.js')];
include BASE_PATH . '/templates/footer.php';
