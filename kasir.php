<?php
// =============================================================================
// ServisKu - Halaman Kasir & Pembayaran
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$pageTitle  = 'Kasir & Bayar';
$activePage = 'kasir';

// Cek apakah ada servis yang di-preset dari URL
$presetId = (int) ($_GET['service_id'] ?? 0);

// Slip cetak
$printReceipt = !empty($_GET['print_receipt']);

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="sk-section p-6 lg:p-8 min-h-[calc(100vh-64px)] space-y-8">
    <div class="flex flex-wrap justify-between items-start gap-4">
        <div>
            <h1 class="text-3xl font-bold tracking-tight text-on-surface flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-4xl">payments</span>
                Pembayaran servis
            </h1>
            <p class="text-on-surface-variant mt-2">Pilih tiket untuk mencatat DP atau pelunasan.</p>
        </div>
        <div class="cashier-actions flex flex-wrap gap-3">
            <a href="<?= BASE_URL ?>/kasir-retail.php" class="px-4 py-2.5 bg-primary text-on-primary rounded-xl font-medium hover:opacity-90 transition-all flex items-center gap-2 text-sm shadow-sm">
                <span class="material-symbols-outlined text-lg">point_of_sale</span> Eceran
            </a>
            <button class="px-4 py-2.5 bg-surface-container-low border border-outline-variant/30 text-on-surface rounded-xl font-medium hover:bg-surface-container-highest transition-colors flex items-center gap-2 text-sm shadow-sm" onclick="openModal('modal-expense')">
                <span class="material-symbols-outlined text-lg">receipt_long</span> Catat Pengeluaran
            </button>
            <a href="<?= BASE_URL ?>/laporan.php" class="px-4 py-2.5 bg-surface-container-low border border-outline-variant/30 text-on-surface rounded-xl font-medium hover:bg-surface-container-highest transition-colors flex items-center gap-2 text-sm shadow-sm">
                <span class="material-symbols-outlined text-lg">bar_chart</span> Laporan
            </a>
        </div>
    </div>

    <!-- MAIN GRID CONTAINER -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start relative">
        
        <!-- SEARCH AREA (Takes full width if no service selected, or hidden) -->
        <p id="bill-loading" role="status" class="sk-panel col-span-1 lg:col-span-12 p-6" <?= $presetId ? '' : 'hidden' ?>>Memuat tagihan…</p>
        <div id="search-area" class="col-span-1 lg:col-span-12 <?= $presetId ? 'hidden' : '' ?>">
            <div class="bg-surface-container-lowest rounded-2xl p-10 border border-outline-variant/20 shadow-lg shadow-outline-variant/5 text-center max-w-6xl mx-auto">
                <label class="sk-find-label" for="service-search-input">Cari tiket</label>
                <div class="relative sk-find-box">
                    <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant">search</span>
                    <input type="text" id="service-search-input"
                           class="w-full pl-12 pr-4 py-4 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-base transition-all outline-none shadow-inner"
                           placeholder="Nomor servis atau nama" aria-label="Cari nomor servis atau nama pelanggan"
                           oninput="searchService(this.value)"
                           aria-controls="service-search-results"
                           autocomplete="off">
                    <div id="service-search-results" class="autocomplete-list absolute top-full mt-1 left-0 right-0 z-50 bg-surface-container-lowest border border-outline-variant/20 rounded-xl shadow-xl overflow-hidden max-h-64 overflow-y-auto"></div>
                </div>

                <!-- QUICK SELECT QUEUE -->
                <?php
                $pendingPayments = db_query(
                    "SELECT s.id, s.service_number, s.total_bill, s.status,
                            c.name AS customer_name,
                            s.device_brand, s.device_model, s.device_type
                     FROM services s JOIN customers c ON c.id = s.customer_id
                     WHERE s.deleted_at IS NULL AND s.payment_status != 'lunas' AND s.status IN ('selesai','siap_diambil','dikerjakan')
                      ORDER BY CASE s.status WHEN 'siap_diambil' THEN 0 WHEN 'selesai' THEN 1 ELSE 2 END, s.created_at ASC
                      LIMIT 6"
                );

                $recentServices = db_query(
                    "SELECT s.id, s.service_number, s.status, s.payment_status, s.paid_at, s.total_bill, s.created_at,
                            c.name AS customer_name, c.phone AS customer_phone,
                            s.device_brand, s.device_model, s.device_type
                     FROM services s
                     JOIN customers c ON c.id = s.customer_id
                     WHERE s.deleted_at IS NULL ORDER BY s.created_at DESC
                     LIMIT 20"
                );

                $recentCustomers = db_query(
                    "SELECT id, name, phone, total_services
                     FROM customer_directory
                     ORDER BY total_services DESC, name ASC
                     LIMIT 12"
                );
                ?>
                <?php if (!empty($pendingPayments)): ?>
                <div class="text-left">
                    <div class="text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-4">Antrean Pembayaran</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                        <?php foreach ($pendingPayments as $p): ?>
                        <?php $unit = trim(($p['device_brand']??'').' '.($p['device_model']??'')) ?: $p['device_type']; ?>
                        <div class="bg-surface-container-low border border-outline-variant/20 p-4 rounded-xl hover:bg-white hover:border-primary/50 hover:shadow-md cursor-pointer transition-all text-left flex flex-col justify-between group" onclick="selectServiceId(<?= $p['id'] ?>)">
                            <div>
                                <div class="font-mono font-bold text-sm text-primary mb-1 group-hover:text-primary-dim transition-colors"><?= htmlspecialchars($p['service_number']) ?></div>
                                <div class="font-bold text-on-surface text-sm mb-1"><?= htmlspecialchars($p['customer_name']) ?></div>
                                <div class="text-xs text-on-surface-variant mb-2"><?= htmlspecialchars(truncate($unit, 25)) ?></div>
                            </div>
                            <?php if ($p['total_bill'] > 0): ?>
                                <div class="font-bold text-sm text-primary mt-auto"><?= formatRupiah((float)$p['total_bill']) ?></div>
                            <?php else: ?>
                                <div class="font-medium text-xs text-on-surface-variant mt-auto">Belum ada tagihan</div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="mt-10 text-left space-y-8">
                    <div>
                        <div class="text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-3">Daftar Servis & Pelanggan Terbaru</div>
                        <?php if (!empty($recentServices)): ?>
                            <div class="overflow-x-auto border border-outline-variant/20 rounded-xl">
                                <table class="w-full text-sm">
                                    <thead class="bg-surface-container-low text-on-surface-variant text-[0.65rem] uppercase tracking-widest">
                                        <tr>
                                            <th class="px-4 py-3 text-left">Nomor Servis</th>
                                            <th class="px-4 py-3 text-left">Pelanggan</th>
                                            <th class="px-4 py-3 text-left">Perangkat</th>
                                            <th class="px-4 py-3 text-left">Status</th>
                                            <th class="px-4 py-3 text-left">Pembayaran</th>
                                            <th class="px-4 py-3 text-right">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentServices as $srv): ?>
                                            <?php
                                            $unit = trim(($srv['device_brand'] ?? '') . ' ' . ($srv['device_model'] ?? '')) ?: ($srv['device_type'] ?? '-');
                                            ?>
                                            <tr class="border-t border-outline-variant/15 hover:bg-surface-container-low/50 cursor-pointer transition-colors" onclick="selectServiceId(<?= (int) $srv['id'] ?>)">
                                                <td class="px-4 py-3">
                                                    <div class="font-mono font-bold text-primary"><?= htmlspecialchars($srv['service_number']) ?></div>
                                                    <div class="text-[11px] text-on-surface-variant"><?= htmlspecialchars(formatDate((string) $srv['created_at'], false)) ?></div>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <div class="font-semibold text-on-surface"><?= htmlspecialchars($srv['customer_name']) ?></div>
                                                    <div class="text-[11px] text-on-surface-variant"><?= htmlspecialchars($srv['customer_phone'] ?: '-') ?></div>
                                                </td>
                                                <td class="px-4 py-3 text-on-surface-variant"><?= htmlspecialchars(truncate((string) $unit, 28)) ?></td>
                                                <td class="px-4 py-3">
                                                    <span class="text-xs font-semibold text-on-surface"><?= htmlspecialchars(getStatusLabel((string) $srv['status'])) ?></span>
                                                </td>
                                                <td class="px-4 py-3">
                                                    <span class="text-xs font-semibold text-on-surface"><?= htmlspecialchars(getPaymentStatusLabel((string) $srv['payment_status'])) ?></span>
                                                    <?php if (!empty($srv['paid_at'])): ?>
                                                        <div class="text-[11px] text-on-surface-variant mt-1"><?= htmlspecialchars(formatDate((string) $srv['paid_at'])) ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="px-4 py-3 text-right font-bold text-primary">
                                                    <?= (float) $srv['total_bill'] > 0 ? htmlspecialchars(formatRupiah((float) $srv['total_bill'])) : '<span class="text-on-surface-variant font-medium">-</span>' ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="rounded-xl border border-dashed border-outline-variant/30 bg-surface-container-low p-6 text-sm text-on-surface-variant text-center">
                                Belum ada data servis.
                            </div>
                        <?php endif; ?>
                    </div>

                    <div>
                        <div class="text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-3">Daftar Pelanggan</div>
                        <?php if (!empty($recentCustomers)): ?>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                <?php foreach ($recentCustomers as $cust): ?>
                                    <div class="rounded-xl border border-outline-variant/20 bg-surface-container-low p-4 flex items-center justify-between gap-3">
                                        <div>
                                            <div class="font-semibold text-on-surface"><?= htmlspecialchars($cust['name']) ?></div>
                                            <div class="text-xs text-on-surface-variant"><?= htmlspecialchars($cust['phone'] ?: '-') ?></div>
                                            <div class="text-[11px] text-on-surface-variant mt-1"><?= (int) $cust['total_services'] ?> riwayat servis</div>
                                        </div>
                                        <button
                                            type="button"
                                            class="px-3 py-2 rounded-lg border border-outline-variant/20 bg-surface-container-lowest text-xs font-bold text-primary hover:bg-primary/5 transition-colors"
                                            onclick='applyCustomerSearch(<?= json_encode((string) $cust['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>)'>
                                            Cari
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="rounded-xl border border-dashed border-outline-variant/30 bg-surface-container-low p-6 text-sm text-on-surface-variant text-center">
                                Belum ada data pelanggan.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- BILL INVOICE AREA -->
        <div id="bill-area" class="col-span-1 lg:col-span-7 xl:col-span-8 hidden">
            <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10">
                <!-- Header -->
                <div class="bg-surface-container p-6 md:p-8 border-b border-outline-variant/10 flex flex-col md:flex-row md:justify-between md:items-start gap-4">
                    <div>
                        <div class="flex items-center gap-3 mb-2">
                            <span class="px-3 py-1 bg-primary-container text-on-primary-container text-[0.65rem] font-bold rounded-full uppercase tracking-tighter inline-block shadow-sm">Tagihan Servis</span>
                            <div id="bill-status" class="scale-90 origin-left"></div>
                            <div id="bill-payment-status" class="scale-90 origin-left"></div>
                        </div>
                        <h2 class="text-2xl font-bold font-mono text-on-surface tracking-tight" id="bill-service-num">—</h2>
                        <p class="text-sm font-medium text-primary mt-1" id="bill-unit">—</p>
                    </div>
                    <div class="flex flex-col items-start md:items-end gap-2">
                        <button class="px-3 py-1.5 bg-surface-container-lowest border border-outline-variant/30 text-xs font-bold rounded-lg hover:bg-surface-bright transition-colors text-on-surface-variant flex items-center gap-2" onclick="resetKasir()">
                            <span class="material-symbols-outlined text-[14px]">change_circle</span> Ganti Servis
                        </button>
                    </div>
                </div>

                <!-- Customer & Payment Info -->
                <div class="p-6 md:p-8 border-b border-outline-variant/10 bg-surface-container-lowest">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <p class="text-[0.65rem] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Pelanggan</p>
                            <p class="text-sm font-semibold text-on-surface" id="bill-customer">—</p>
                        </div>
                        <div>
                            <p class="text-[0.65rem] font-bold text-on-surface-variant uppercase tracking-widest mb-1">No. WhatsApp</p>
                            <p class="text-sm font-semibold text-on-surface" id="bill-phone">—</p>
                        </div>
                        <div>
                            <p class="text-[0.65rem] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Nominal Dibayar</p>
                            <p class="text-sm font-semibold text-on-surface" id="bill-paid-amount">Rp 0</p>
                        </div>
                        <div>
                            <p class="text-[0.65rem] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Metode / Waktu Bayar</p>
                            <p class="text-sm font-semibold text-on-surface" id="bill-paid-method">—</p>
                            <p class="text-xs text-on-surface-variant mt-1" id="bill-paid-at">—</p>
                        </div>
                    </div>
                    <div class="mt-4 rounded-lg border border-outline-variant/15 bg-surface-container-low px-4 py-3 text-xs text-on-surface-variant" id="bill-payment-note">
                        Belum ada pembayaran tercatat untuk servis ini.
                    </div>
                </div>

                <!-- Parts Table -->
                <div class="p-6 md:p-8 bg-surface-container-lowest">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead>
                                <tr class="text-[0.65rem] font-bold text-on-surface-variant uppercase tracking-widest border-b border-outline-variant/20">
                                    <th class="pb-3 w-1/2">Part / Komponen</th>
                                    <th class="pb-3 text-center">Qty</th>
                                    <th class="pb-3 text-right">Harga</th>
                                    <th class="pb-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="text-sm" id="parts-tbody">
                                <tr><td colspan="4" class="py-6 text-center text-on-surface-variant italic">— Tidak ada spare part —</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Totals Math -->
                    <div class="mt-8 pt-8 border-t border-outline-variant/20">
                        <div class="flex flex-col lg:flex-row gap-6 mb-6">
                            <div class="flex-1 space-y-2">
                                <label class="text-xs font-bold text-on-surface flex items-center gap-2">
                                    <span class="material-symbols-outlined text-[16px] text-primary">engineering</span> Biaya Jasa
                                </label>
                                <div class="relative">
                                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant text-sm font-bold">Rp</span>
                                    <input type="text" id="fee-input" class="w-full pl-10 pr-4 py-2.5 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm font-bold transition-all outline-none" data-rupiah placeholder="0" onblur="recalcTotal()">
                                </div>
                            </div>
                            <div class="flex-1 space-y-2">
                                <label class="text-xs font-bold text-on-surface flex items-center gap-2">
                                    <span class="material-symbols-outlined text-[16px] text-[var(--status-success)]">sell</span> Diskon
                                </label>
                                <div class="relative">
                                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant text-sm font-bold">Rp</span>
                                    <input type="text" id="disc-input" class="w-full pl-10 pr-4 py-2.5 bg-surface-container-low border border-transparent focus:border-status-success/30 focus:ring-4 focus:ring-status-success/10 rounded-xl text-sm font-bold transition-all outline-none" data-rupiah placeholder="0" onblur="recalcTotal()">
                                </div>
                            </div>
                        </div>
                        
                        <div id="promo-label" class="mb-6 text-sm font-semibold text-green-700 bg-green-50 px-3 py-2 rounded-lg border border-green-200" style="display: none;"></div>

                        <div class="flex flex-col items-end space-y-3 pt-6 border-t border-outline-variant/10">
                            <div class="flex justify-between w-full sm:w-64 text-sm">
                                <span class="text-on-surface-variant">Subtotal Part</span>
                                <span class="font-semibold" id="total-parts">Rp 0</span>
                            </div>
                            <div class="flex justify-between w-full sm:w-64 text-sm">
                                <span class="text-on-surface-variant">Biaya Jasa</span>
                                <span class="font-semibold" id="total-fee">Rp 0</span>
                            </div>
                            <div class="flex justify-between w-full sm:w-64 text-sm">
                                <span class="text-on-surface-variant">Diskon</span>
                                <span class="font-bold text-[var(--status-success)]" id="total-disc">- Rp 0</span>
                            </div>
                            <div class="flex justify-between w-full sm:w-64 text-sm">
                                <span class="text-on-surface-variant">DP / Cicilan</span>
                                <span class="font-semibold" id="total-dp">Rp 0</span>
                            </div>
                            <div class="flex justify-between w-full sm:w-72 pt-4 mt-2 border-t border-outline-variant/30 bg-surface-container-low -mx-6 px-6 py-4 sm:mx-0 sm:px-4 sm:rounded-xl">
                                <span class="text-base font-bold text-on-surface uppercase tracking-wider">SISA TAGIHAN</span>
                                <span class="text-xl font-bold text-primary" id="sisa-tagihan">Rp 0</span>
                            </div>
                            <input type="hidden" id="total-bill">
                        </div>
                    </div>
                </div>

                <!-- Paid Notice Overlay -->
                <div id="paid-notice" class="hidden m-6 p-8 bg-[radial-gradient(ellipse_at_top,_rgba(34,197,94,0.15)_0%,_transparent_70%)] border border-status-success/40 rounded-2xl text-center">
                    <span class="material-symbols-outlined text-[64px] text-status-success mb-4 drop-shadow-md">check_circle</span>
                    <h3 class="text-2xl font-bold text-status-success mb-2 tracking-tight">Pembayaran lunas</h3>
                    <p class="text-on-surface-variant text-sm mb-6" id="paid-notice-detail"></p>
                    <div class="flex flex-col sm:flex-row gap-3 justify-center">
                        <button class="px-6 py-3 bg-surface-container-lowest border-2 border-outline-variant/20 hover:border-primary text-on-surface font-bold rounded-xl shadow-sm hover:shadow transition-all flex items-center justify-center gap-2" onclick="printReceipt()">
                            <span class="material-symbols-outlined text-lg">print</span> Cetak Nota
                        </button>
                        <button class="px-6 py-3 bg-primary text-on-primary font-bold rounded-xl shadow-[0_8px_20px_-4px_rgba(60,96,138,0.3)] hover:scale-105 active:scale-95 transition-all" onclick="resetKasir()">
                            Tiket lain
                        </button>
                        <a hidden class="sk-button" id="paid-handoff">Serahkan unit</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- PAYMENT PANEL AREA -->
        <div id="payment-form-area" class="col-span-1 lg:col-span-5 xl:col-span-4 hidden">
            <div class="bg-surface-container-lowest rounded-2xl shadow-[0_12px_32px_-4px_rgba(42,52,57,0.06)] overflow-hidden border border-outline-variant/10 sticky top-24">
                <div class="p-6 bg-surface-container-low/50 border-b border-outline-variant/10 font-bold text-on-surfaceflex items-center gap-2 uppercase tracking-widest text-xs">
                    <span class="material-symbols-outlined text-[16px]">account_balance_wallet</span> Pembayaran
                </div>

                <div class="px-6 py-8 text-center bg-gradient-to-b from-surface-container-low/50 to-transparent border-b border-outline-variant/10">
                    <p class="text-[0.65rem] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Sisa tagihan</p>
                    <p class="text-4xl font-extrabold text-primary tracking-tighter" id="total-bill-big">Rp 0</p>
                </div>

                <div class="p-6 space-y-6">
                    <!-- Metode Bayar Grid -->
                    <div>
                        <p class="text-xs font-bold text-on-surface-variant mb-3 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">account_balance</span> Metode Pembayaran</p>
                        <div class="grid grid-cols-3 gap-2">
                            <button class="pay-method-btn flex flex-col items-center justify-center py-3 px-2 border-2 border-outline-variant/20 rounded-xl hover:border-primary/50 hover:bg-primary/5 transition-all text-xs font-bold text-on-surface-variant gap-1" data-method="tunai" onclick="selectPayMethod('tunai')">
                                <span class="material-symbols-outlined text-[20px]">payments</span> Tunai
                            </button>
                            <button class="pay-method-btn flex flex-col items-center justify-center py-3 px-2 border-2 border-outline-variant/20 rounded-xl hover:border-primary/50 hover:bg-primary/5 transition-all text-xs font-bold text-on-surface-variant gap-1" data-method="qris" onclick="selectPayMethod('qris')">
                                <span class="material-symbols-outlined text-[20px]">qr_code_scanner</span> QRIS
                            </button>
                            <button class="pay-method-btn flex flex-col items-center justify-center py-3 px-2 border-2 border-outline-variant/20 rounded-xl hover:border-primary/50 hover:bg-primary/5 transition-all text-xs font-bold text-on-surface-variant gap-1" data-method="transfer" onclick="selectPayMethod('transfer')">
                                <span class="material-symbols-outlined text-[20px]">account_balance</span> Transfer
                            </button>
                            <button class="pay-method-btn flex flex-col items-center justify-center py-3 px-2 border-2 border-outline-variant/20 rounded-xl hover:border-primary/50 hover:bg-primary/5 transition-all text-xs font-bold text-on-surface-variant gap-1" data-method="debit" onclick="selectPayMethod('debit')">
                                <span class="material-symbols-outlined text-[20px]">credit_card</span> Debit
                            </button>
                            <button class="pay-method-btn flex flex-col items-center justify-center py-3 px-2 border-2 border-outline-variant/20 rounded-xl hover:border-primary/50 hover:bg-primary/5 transition-all text-xs font-bold text-on-surface-variant gap-1" data-method="kredit" onclick="selectPayMethod('kredit')">
                                <span class="material-symbols-outlined text-[20px]">credit_score</span> Kredit
                            </button>
                            <button class="pay-method-btn flex flex-col items-center justify-center py-3 px-2 border-2 border-outline-variant/20 rounded-xl hover:border-primary/50 hover:bg-primary/5 transition-all text-xs font-bold text-on-surface-variant gap-1" data-method="lainnya" onclick="selectPayMethod('lainnya')">
                                <span class="material-symbols-outlined text-[20px]">more_horiz</span> Lainnya
                            </button>
                        </div>
                        <input type="hidden" id="pay-method-val">
                    </div>

                    <div id="transfer-proof-wrap" class="hidden">
                        <p class="text-xs font-bold text-on-surface-variant mb-3 flex items-center gap-1">
                            <span class="material-symbols-outlined text-[14px]">attach_file</span>
                            Bukti Pembayaran Non-Tunai <span class="text-error">*</span>
                        </p>

                        <p class="text-[11px] text-on-surface-variant mb-3">
                            Berlaku untuk QRIS, Transfer, Debit, Kredit, dan metode lainnya.
                        </p>

                        <input type="hidden" id="transfer-proof-path">
                        <input type="file" id="transfer-proof-input" accept="image/*" capture="environment" class="hidden">

                        <div class="space-y-3">
                            <button type="button" id="btn-transfer-proof" class="w-full px-4 py-3 rounded-xl bg-surface-container border border-outline-variant/30 text-on-surface text-sm font-bold hover:bg-surface-container-highest transition-all flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined text-[18px]">upload_file</span>
                                Upload Bukti dari Perangkat Ini
                            </button>

                            <a href="#" id="btn-transfer-proof-hp" target="_blank" rel="noopener noreferrer" class="w-full px-4 py-3 rounded-xl bg-primary/10 border border-primary/20 text-primary text-sm font-bold hover:bg-primary/20 transition-all flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined text-[18px]">smartphone</span>
                                Upload Langsung via HP
                            </a>

                            <div id="transfer-proof-qr-wrap" class="hidden rounded-xl border border-outline-variant/20 bg-surface-container-low p-3 text-center">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-on-surface-variant mb-2">Scan QR dari HP</div>
                                <img id="transfer-proof-qr" src="" alt="QR Upload Bukti Bayar" class="w-36 h-36 object-contain mx-auto rounded-lg border border-outline-variant/20 bg-surface-container-lowest p-1">
                                <div class="text-[10px] text-on-surface-variant mt-2">Buka halaman upload bukti bayar khusus servis ini</div>
                            </div>

                            <div id="transfer-proof-preview-wrap" class="hidden rounded-xl border border-outline-variant/20 bg-surface-container-low p-3">
                                <div class="flex items-center justify-between gap-3 mb-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-on-surface-variant">Preview Bukti</span>
                                    <button type="button" id="btn-transfer-proof-remove" class="text-[11px] font-bold text-error hover:underline">Hapus</button>
                                </div>
                                <img id="transfer-proof-preview" src="" alt="Bukti pembayaran" class="w-full max-h-52 object-contain rounded-lg border border-outline-variant/20 bg-surface-container-lowest">
                                <div id="transfer-proof-status" class="mt-2 text-[11px] text-on-surface-variant"></div>
                            </div>
                        </div>
                    </div>

                    <style>
                        /* Internal styling untuk active state payment method yang sulit dgn inline class toggle via JS lawas */
                        .pay-method-btn.active {
                            border-color: var(--primary) !important;
                            background-color: var(--primary-container) !important;
                            color: var(--on-primary-container) !important;
                            box-shadow: 0 0 0 3px var(--primary-fixed) !important;
                        }
                        .pay-method-btn.active .material-symbols-outlined { color: var(--primary); font-variation-settings: 'FILL' 1; }
                    </style>

                    <!-- Input Nominal -->
                    <div>
                        <p class="text-xs font-bold text-on-surface-variant mb-3 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">price_check</span> Uang diterima</p>
                        <div class="relative">
                            <span class="absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-lg font-bold">Rp</span>
                            <input type="text" id="bayar-input" class="w-full pl-12 pr-4 py-4 bg-surface-container-low border-2 border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-2xl tracking-tighter font-bold text-right transition-all outline-none" data-rupiah placeholder="0" oninput="calcKembalian()">
                        </div>

                        <div class="grid grid-cols-3 gap-2 mt-3 sk-cash-options">
                            <button class="px-2 py-2 bg-surface-container hover:bg-surface-container-highest border border-outline-variant/20 rounded-lg text-[0.7rem] font-bold text-on-surface transition-colors" onclick="setExactPay()">Uang Pas</button>
                            <button class="px-2 py-2 bg-surface-container hover:bg-surface-container-highest border border-outline-variant/20 rounded-lg text-[0.7rem] font-bold text-on-surface transition-colors" onclick="setQuickPay(50000)">Rp50.000</button>
                            <button class="px-2 py-2 bg-surface-container hover:bg-surface-container-highest border border-outline-variant/20 rounded-lg text-[0.7rem] font-bold text-on-surface transition-colors" onclick="setQuickPay(100000)">Rp100.000</button>
                            <button class="px-2 py-2 bg-surface-container hover:bg-surface-container-highest border border-outline-variant/20 rounded-lg text-[0.7rem] font-bold text-on-surface transition-colors" onclick="setQuickPay(150000)">Rp150.000</button>
                            <button class="px-2 py-2 bg-surface-container hover:bg-surface-container-highest border border-outline-variant/20 rounded-lg text-[0.7rem] font-bold text-on-surface transition-colors" onclick="setQuickPay(200000)">Rp200.000</button>
                            <button class="px-2 py-2 bg-surface-container hover:bg-surface-container-highest border border-outline-variant/20 rounded-lg text-[0.7rem] font-bold text-on-surface transition-colors" onclick="setQuickPay(500000)">Rp500.000</button>
                        </div>
                    </div>

                    <div id="service-review" role="status" class="sk-payment-note" hidden></div>
                    <div class="flex justify-between items-center px-4 py-3 bg-surface-container border border-outline-variant/20 rounded-xl" id="kembalian-row">
                        <span class="text-xs font-bold text-on-surface-variant uppercase tracking-widest">Kembalian</span>
                        <span id="kembalian-display" class="font-bold text-lg text-on-surface">Rp 0</span>
                    </div>
                </div>

                <div class="p-6 pt-0 space-y-3">
                    <button class="w-full py-4 px-6 bg-gradient-to-r from-primary to-primary-dim text-on-primary font-bold rounded-xl shadow-[0_8px_20px_-4px_rgba(60,96,138,0.3)] hover:-translate-y-0.5 active:scale-95 transition-all flex items-center justify-center gap-2" id="btn-bayar" onclick="submitPayment(false)">
                        <span class="material-symbols-outlined">paid</span> Lunasi tagihan
                    </button>
                    <button class="w-full py-3 px-6 bg-surface-container border border-outline-variant/30 text-on-surface font-bold rounded-xl hover:bg-surface-container-highest transition-all flex items-center justify-center gap-2" id="btn-dp" onclick="submitPayment(true)">
                        <span class="material-symbols-outlined text-[18px]">save</span> Simpan sebagai DP
                    </button>
                    <div class="flex gap-2">
                        <button class="flex-1 py-3 px-4 bg-transparent border border-outline-variant/20 text-on-surface text-sm font-bold rounded-xl hover:bg-surface-container transition-all flex items-center justify-center gap-2" onclick="printReceipt()">
                            <span class="material-symbols-outlined text-[16px]">print</span> Nota
                        </button>
                        <button class="flex-1 py-3 px-4 bg-transparent border border-error/20 text-error text-sm font-bold rounded-xl hover:bg-error/5 transition-all flex items-center justify-center gap-2" onclick="resetKasir()">
                            <span class="material-symbols-outlined text-[16px]">restart_alt</span> Batal
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<input type="hidden" id="kasir-service-id" value="<?= $presetId ?>">

<!-- Modal Pengeluaran -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-expense">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-expense-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary border-2 border-primary/20 rounded-full p-1" style="font-size:18px;">receipt_long</span> 
                <span>Catat Pengeluaran</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-expense')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Keterangan <span class="text-error">*</span></label>
                <input type="text" id="expense-desc" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="Beli sparepart, listrik, dll">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Jumlah (Rp) <span class="text-error">*</span></label>
                <input type="text" id="expense-amount" class="w-full px-4 py-3 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-lg transition-all outline-none font-bold text-right text-primary" data-rupiah placeholder="0">
            </div>
        </div>
        <div class="p-5 border-t border-outline-variant/20 bg-surface-container-low flex justify-end gap-3">
            <button class="px-6 py-2.5 rounded-xl text-on-surface shadow-sm bg-surface-container-lowest hover:bg-surface-container font-bold text-sm transition-colors border border-outline-variant/30" onclick="closeModal('modal-expense')">Batal</button>
            <button class="px-6 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all" onclick="submitPengeluaran()" id="btn-expense">Simpan</button>
        </div>
    </div>
</div>

<style>
#modal-expense.open { opacity: 1; pointer-events: auto; }
#modal-expense.open > div { transform: scale(1); }
</style>

<?php
$extraScripts = ['/assets/js/qrcode.js','/assets/js/kasir.js?v=' . filemtime(BASE_PATH . '/assets/js/kasir.js')];
include BASE_PATH . '/templates/footer.php';
?>

