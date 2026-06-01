<?php
// =============================================================================
// ServisKu - Halaman Laporan Keuangan
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$pageTitle  = 'Laporan Keuangan';
$activePage = 'laporan';

$period  = $_GET['period'] ?? date('Y-m');
$tab     = $_GET['tab']    ?? 'ringkasan';

// Parse period
[$tahun, $bulan] = explode('-', $period);
$bulanNames = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$bulanLabel = $bulanNames[(int)$bulan] . ' ' . $tahun;

// ── Data Ringkasan ────────────────────────────────────────────────────────────
$pendapatan = db_one(
    "SELECT COALESCE(SUM(paid_amount), 0) AS total, COUNT(*) AS jumlah
     FROM services WHERE payment_status = 'lunas' AND strftime('%Y-%m', paid_at) = ?", [$period]
);

$hpp = db_one(
    "SELECT COALESCE(SUM(sd.buy_price * sd.quantity), 0) AS total
     FROM service_details sd JOIN services s ON s.id = sd.service_id
     WHERE s.payment_status = 'lunas' AND strftime('%Y-%m', s.paid_at) = ?", [$period]
);

$pengeluaran = db_one(
    "SELECT COALESCE(SUM(amount), 0) AS total
     FROM finance_logs WHERE type = 'pengeluaran' AND strftime('%Y-%m', created_at) = ?", [$period]
);

$outstanding = db_one(
    "SELECT COUNT(*) AS c, COALESCE(SUM(total_bill - COALESCE(dp_amount,0)), 0) AS total
     FROM services WHERE payment_status != 'lunas' AND status NOT IN ('batal','diambil')"
);

$labaBersih  = (float)$pendapatan['total'] - (float)$hpp['total'] - (float)$pengeluaran['total'];
$margin      = $pendapatan['total'] > 0 ? round($labaBersih / $pendapatan['total'] * 100, 1) : 0;

// ── Trend 12 Bulan ────────────────────────────────────────────────────────────
$trend = db_query(
    "SELECT strftime('%Y-%m', paid_at) AS month,
            COALESCE(SUM(paid_amount), 0) AS revenue,
            COUNT(*) AS count
     FROM services WHERE payment_status = 'lunas'
       AND paid_at >= date('now', '-12 months')
     GROUP BY month ORDER BY month ASC"
);

// ── Metode Pembayaran ─────────────────────────────────────────────────────────
$payMethods = db_query(
    "SELECT COALESCE(payment_method,'—') AS method, COUNT(*) AS jumlah, SUM(paid_amount) AS total
     FROM services WHERE payment_status = 'lunas' AND strftime('%Y-%m', paid_at) = ?
     GROUP BY payment_method ORDER BY total DESC", [$period]
);

// ── Top Teknisi ───────────────────────────────────────────────────────────────
$topTech = db_query(
    "SELECT u.full_name, COUNT(s.id) AS jumlah, COALESCE(SUM(s.paid_amount), 0) AS revenue
     FROM services s JOIN users u ON u.id = s.technician_id
     WHERE s.payment_status = 'lunas' AND strftime('%Y-%m', s.paid_at) = ?
     GROUP BY s.technician_id ORDER BY revenue DESC LIMIT 5", [$period]
);

// ── Riwayat Transaksi ─────────────────────────────────────────────────────────
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$total   = db_one(
    "SELECT COUNT(*) as c FROM services s JOIN customers c ON c.id = s.customer_id
     WHERE s.payment_status = 'lunas' AND strftime('%Y-%m', s.paid_at) = ?", [$period]
)['c'];
$pag = paginate($total, $page, $perPage);

$transaksi = db_query(
    "SELECT s.id, s.service_number, s.paid_amount, s.payment_method, s.paid_at,
            s.service_fee, s.discount, s.device_brand, s.device_model, s.device_type,
            c.name AS customer_name, u.full_name AS technician_name
     FROM services s JOIN customers c ON c.id = s.customer_id
     LEFT JOIN users u ON u.id = s.technician_id
     WHERE s.payment_status = 'lunas' AND strftime('%Y-%m', s.paid_at) = ?
     ORDER BY s.paid_at DESC LIMIT ? OFFSET ?",
    [$period, $perPage, $pag['offset']]
);

// ── Pengeluaran List ──────────────────────────────────────────────────────────
$pengeluaranList = db_query(
    "SELECT fl.*, u.full_name AS user_name FROM finance_logs fl
     JOIN users u ON u.id = fl.user_id
     WHERE fl.type = 'pengeluaran' AND strftime('%Y-%m', fl.created_at) = ?
     ORDER BY fl.created_at DESC", [$period]
);

// ── Period selector (dropdown 12 bulan terakhir) ─────────────────────────────
$periodOptions = [];
for ($i = 0; $i < 13; $i++) {
    $ts  = strtotime("-{$i} months");
    $val = date('Y-m', $ts);
    $lbl = $bulanNames[(int)date('m', $ts)] . ' ' . date('Y', $ts);
    $periodOptions[] = ['value' => $val, 'label' => $lbl];
}

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="p-6 lg:p-8 min-h-[calc(100vh-64px)] space-y-8">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4">
        <div>
            <div class="flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-4xl">bar_chart</span>
                <h1 class="text-3xl font-bold tracking-tight text-on-surface">Laporan Keuangan</h1>
            </div>
            <p class="text-on-surface-variant font-medium text-sm mt-2">Analitik performa bengkel & riwayat transaksi</p>
        </div>
        <div class="flex flex-col sm:flex-row gap-3 items-stretch md:items-center">
            <div class="relative bg-surface-container-low border border-outline-variant/30 rounded-xl px-4 py-2 flex items-center shadow-sm hover:border-primary/50 transition-colors cursor-pointer group">
                <span class="material-symbols-outlined text-on-surface-variant mr-3 group-hover:text-primary transition-colors">calendar_month</span>
                <form method="GET" class="m-0">
                    <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
                    <select name="period" class="bg-transparent border-none p-0 text-sm font-bold text-on-surface focus:ring-0 outline-none w-32 cursor-pointer" onchange="this.form.submit()">
                        <?php foreach ($periodOptions as $opt): ?>
                        <option value="<?= $opt['value'] ?>" <?= $period===$opt['value']?'selected':'' ?>>
                            <?= htmlspecialchars($opt['label']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <?php if (isAdmin()): ?>
            <button class="px-5 py-2.5 bg-gradient-to-r from-primary to-primary-dim text-on-primary rounded-xl font-bold border border-primary-dim shadow-primary/20 shadow-lg hover:-translate-y-0.5 active:scale-95 transition-all text-sm uppercase tracking-wide flex items-center gap-2" onclick="openModal('modal-expense')">
                <span class="material-symbols-outlined text-lg">receipt_long</span> Pengeluaran
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- TABS -->
    <div class="flex overflow-x-auto gap-2 bg-surface-container/50 border border-outline-variant/20 rounded-2xl p-2 w-fit">
        <?php foreach ([
            'ringkasan'  => ['icon' => 'monitoring', 'label' => 'Ringkasan'],
            'transaksi'  => ['icon' => 'receipt_long', 'label' => 'Transaksi'],
            'pengeluaran'=> ['icon' => 'currency_exchange', 'label' => 'Pengeluaran'],
            'profit'     => ['icon' => 'trending_up', 'label' => 'Profit Margin'],
            'teknisi'    => ['icon' => 'engineering', 'label' => 'Performa Teknisi'],
            'bulanan'    => ['icon' => 'compare_arrows', 'label' => 'Perbandingan'],
        ] as $t => $info): ?>
        <a href="?period=<?= $period ?>&tab=<?= $t ?>"
           class="flex items-center gap-2 px-6 py-2.5 rounded-xl font-bold text-sm transition-all whitespace-nowrap <?= $tab===$t?'bg-primary text-on-primary shadow-sm ring-1 ring-primary-dim':'text-on-surface-variant hover:bg-surface-container hover:text-on-surface' ?>">
           <span class="material-symbols-outlined text-[18px]"><?= $info['icon'] ?></span> <?= $info['label'] ?>
        </a>
        <?php endforeach; ?>
    </div>

    <?php if ($tab === 'ringkasan'): ?>
    <!-- ── TAB: Ringkasan ── -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-6">
        <div class="bg-surface-container-lowest p-6 rounded-2xl border border-outline-variant/20 shadow-sm border-b-4 border-b-primary flex flex-col justify-between group hover:shadow-md transition-all">
            <div>
                <span class="text-xs uppercase tracking-widest text-primary font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]">payments</span> Pendapatan
                </span>
                <span class="text-2xl font-extrabold text-on-surface"><?= formatRupiah((float)$pendapatan['total']) ?></span>
            </div>
            <p class="text-xs text-on-surface-variant font-medium mt-4 bg-surface-container w-fit px-2 py-1 rounded-md"><?= $pendapatan['jumlah'] ?> servis lunas</p>
        </div>

        <div class="bg-surface-container-lowest p-6 rounded-2xl border border-outline-variant/20 shadow-sm border-b-4 border-b-error flex flex-col justify-between group hover:shadow-md transition-all">
            <div>
                <span class="text-xs uppercase tracking-widest text-error font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]">inventory_2</span> HPP Part
                </span>
                <span class="text-2xl font-extrabold text-on-surface"><?= formatRupiah((float)$hpp['total']) ?></span>
            </div>
            <p class="text-xs text-on-surface-variant font-medium mt-4 bg-error/10 text-error w-fit px-2 py-1 rounded-md">Harga pokok penjualan</p>
        </div>

        <div class="bg-surface-container-lowest p-6 rounded-2xl border border-outline-variant/20 shadow-sm border-b-4 border-b-[var(--status-warning)] flex flex-col justify-between group hover:shadow-md transition-all">
            <div>
                <span class="text-xs uppercase tracking-widest text-[var(--status-warning)] font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]">receipt</span> Pengeluaran
                </span>
                <span class="text-2xl font-extrabold text-on-surface"><?= formatRupiah((float)$pengeluaran['total']) ?></span>
            </div>
            <p class="text-xs font-medium mt-4 bg-status-warning-bg text-status-warning w-fit px-2 py-1 rounded-md"><?= count($pengeluaranList) ?> catatan</p>
        </div>

        <div class="bg-surface-container-lowest p-6 rounded-2xl border border-outline-variant/20 shadow-sm border-b-4 <?= $labaBersih >= 0 ? 'border-b-status-success' : 'border-b-error' ?> flex flex-col justify-between group hover:shadow-md transition-all">
            <div>
                <span class="text-xs uppercase tracking-widest <?= $labaBersih >= 0 ? 'text-status-success' : 'text-error' ?> font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]"><?= $labaBersih >= 0 ? 'trending_up' : 'trending_down' ?></span> Laba Bersih
                </span>
                <span class="text-2xl font-extrabold <?= $labaBersih >= 0 ? 'text-status-success' : 'text-error' ?>"><?= formatRupiah($labaBersih) ?></span>
            </div>
            <p class="text-xs font-bold mt-4 <?= $labaBersih >= 0 ? 'bg-status-success-bg text-status-success' : 'bg-error/10 text-error' ?> w-fit px-2 py-1 rounded-md">Margin <?= $margin ?>%</p>
        </div>

        <div class="bg-surface-container-lowest p-6 rounded-2xl border border-outline-variant/20 shadow-sm flex flex-col justify-between group hover:shadow-md transition-all bg-gradient-to-br from-surface-container-lowest to-surface-container">
            <div>
                <span class="text-xs uppercase tracking-widest text-on-surface-variant font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]">pending_actions</span> Outstanding
                </span>
                <span class="text-2xl font-extrabold text-on-surface"><?= formatRupiah((float)$outstanding['total']) ?></span>
            </div>
            <p class="text-xs text-on-surface-variant font-medium mt-4"><?= $outstanding['c'] ?> servis belum lunas</p>
        </div>
    </div>

    <!-- CHARTS & MODULES -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <!-- TREND CHART -->
        <div class="lg:col-span-2 bg-surface-container-lowest rounded-2xl shadow-lg shadow-outline-variant/5 border border-outline-variant/20 overflow-hidden flex flex-col">
            <div class="p-6 border-b border-outline-variant/10 bg-surface-container-low/30">
                <h3 class="text-title-md font-bold text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary text-xl">insert_chart</span>
                    Tren Pendapatan (12 Bulan Terakhir)
                </h3>
            </div>
            <div class="p-6 flex-1 min-h-[300px]">
                <canvas id="chart-trend" class="w-full h-full"></canvas>
            </div>
        </div>

        <!-- PAYMENT METHODS -->
        <div class="bg-surface-container-lowest rounded-2xl shadow-lg shadow-outline-variant/5 border border-outline-variant/20 overflow-hidden flex flex-col">
            <div class="p-6 border-b border-outline-variant/10 bg-surface-container-low/30">
                <h3 class="text-title-md font-bold text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary text-xl">pie_chart</span>
                    Metode Pembayaran
                </h3>
            </div>
            <div class="p-6 flex-1 flex flex-col justify-center space-y-5">
                <?php if (empty($payMethods)): ?>
                <div class="py-12 text-center text-on-surface-variant italic text-sm">Belum ada transaksi di bulan ini.</div>
                <?php else: ?>
                <?php $maxPay = max(array_column($payMethods, 'total')); ?>
                <?php foreach ($payMethods as $pm): ?>
                <?php $pct = $maxPay > 0 ? round($pm['total'] / $maxPay * 100) : 0; ?>
                <div>
                    <div class="flex justify-between text-xs font-bold mb-2">
                        <span class="text-on-surface uppercase tracking-widest"><?= htmlspecialchars(ucfirst($pm['method'])) ?></span>
                        <span class="text-primary"><?= $pm['jumlah'] ?> Trx</span>
                    </div>
                    <div class="h-2 w-full bg-surface-variant rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-primary-dim to-primary rounded-full transition-all" style="width:<?= $pct ?>%"></div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TOP TECHNICIAN -->
    <?php if (!empty($topTech)): ?>
    <div class="bg-surface-container-lowest rounded-2xl shadow-lg shadow-outline-variant/5 border border-outline-variant/20 overflow-hidden">
        <div class="p-6 border-b border-outline-variant/10 bg-surface-container-low/30">
            <h3 class="text-title-md font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-status-warning text-xl">military_tech</span>
                Top Teknisi Bulan Ini
            </h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left font-['Inter']">
                <thead>
                    <tr class="text-[0.65rem] font-bold text-on-surface-variant uppercase tracking-widest border-b border-outline-variant/10">
                        <th class="px-6 py-4 w-16">Rank</th>
                        <th class="px-6 py-4">Teknisi</th>
                        <th class="px-6 py-4 text-center">Jumlah Servis</th>
                        <th class="px-6 py-4 text-right">Revenue</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10 text-sm">
                    <?php foreach ($topTech as $i => $t): ?>
                    <tr class="hover:bg-primary/5 transition-colors">
                        <td class="px-6 py-4 font-bold text-outline-variant">#<?= $i+1 ?></td>
                        <td class="px-6 py-4 font-bold text-on-surface"><?= htmlspecialchars($t['full_name']) ?></td>
                        <td class="px-6 py-4 text-center">
                            <span class="px-3 py-1 bg-primary-container text-on-primary-container rounded-lg font-bold text-xs"><?= $t['jumlah'] ?></span>
                        </td>
                        <td class="px-6 py-4 text-right font-bold text-primary"><?= formatRupiah((float)$t['revenue']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <?php elseif ($tab === 'transaksi'): ?>
    <!-- ── TAB: Transaksi ── -->
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-lg shadow-outline-variant/5 overflow-hidden">
        <?php if (empty($transaksi)): ?>
        <div class="py-20 flex flex-col items-center justify-center text-center">
            <span class="material-symbols-outlined text-outline-variant/40 text-[80px] mb-6">receipt_long</span>
            <div class="text-xl font-bold text-on-surface mb-2">Belum ada transaksi di <?= $bulanLabel ?></div>
            <p class="text-on-surface-variant">Transaksi yang sudah lunas akan masuk ke dalam daftar ini.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left font-['Inter']">
                <thead>
                    <tr class="bg-surface-container-low/50 text-xs font-bold uppercase tracking-widest text-on-surface-variant border-b border-outline-variant/20">
                        <th class="px-6 py-4">Tanggal</th>
                        <th class="px-6 py-4">No. Servis</th>
                        <th class="px-6 py-4">Pelanggan</th>
                        <th class="px-6 py-4">Perangkat</th>
                        <th class="px-6 py-4">Metode</th>
                        <th class="px-6 py-4 text-right">Total</th>
                        <th class="px-6 py-4 w-10"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10 text-sm">
                    <?php foreach ($transaksi as $t): ?>
                    <?php $unit = trim(($t['device_brand']??'').' '.($t['device_model']??'')) ?: $t['device_type']; ?>
                    <tr class="hover:bg-primary/5 transition-colors group">
                        <td class="px-6 py-4 text-xs font-bold text-on-surface-variant"><?= htmlspecialchars($t['paid_at']?substr($t['paid_at'],0,10):'—') ?></td>
                        <td class="px-6 py-4">
                            <a href="<?= BASE_URL ?>/workshop.php?id=<?= $t['id'] ?>" class="font-mono font-bold text-primary hover:underline transition-all">
                                <?= htmlspecialchars($t['service_number']) ?>
                            </a>
                        </td>
                        <td class="px-6 py-4 font-bold text-on-surface"><?= htmlspecialchars($t['customer_name']) ?></td>
                        <td class="px-6 py-4 text-xs text-on-surface-variant"><?= htmlspecialchars(truncate($unit, 20)) ?></td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-1 bg-surface-container text-on-surface-variant text-[10px] uppercase font-bold rounded">
                                <?= htmlspecialchars(ucfirst($t['payment_method'] ?? '—')) ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 text-right font-bold text-on-surface"><?= formatRupiah((float)$t['paid_amount']) ?></td>
                        <td class="px-6 py-4 text-right">
                            <a href="<?= BASE_URL ?>/cetak-nota.php?id=<?= $t['id'] ?>" target="_blank" class="p-2 text-on-surface-variant hover:text-primary hover:bg-primary/10 rounded-lg transition-colors flex items-center justify-center opacity-60 group-hover:opacity-100" title="Cetak Nota">
                                <span class="material-symbols-outlined text-[18px]">print</span>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="bg-surface-container-low/30 border-t-2 border-outline-variant/20">
                        <td colspan="5" class="px-6 py-4 text-right text-sm font-bold text-on-surface uppercase tracking-widest">Total Bulan Ini:</td>
                        <td class="px-6 py-4 text-right text-lg font-extrabold text-primary">
                            <?= formatRupiah((float)$pendapatan['total']) ?>
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Pagination Transaksi -->
        <?php if ($pag['total_pages'] > 1): ?>
        <div class="px-6 py-4 border-t border-outline-variant/10 flex justify-end">
            <div class="flex gap-1 items-center bg-surface-container-lowest border border-outline-variant/20 rounded-xl p-1 shadow-sm">
                <?php if ($pag['has_prev']): ?>
                    <a href="?period=<?=$period?>&tab=transaksi&page=<?=$pag['current']-1?>" class="w-8 h-8 flex items-center justify-center rounded-lg text-on-surface-variant hover:bg-surface-container transition-colors"><span class="material-symbols-outlined text-sm">chevron_left</span></a>
                <?php else: ?>
                    <span class="w-8 h-8 flex items-center justify-center rounded-lg text-outline-variant/40"><span class="material-symbols-outlined text-sm">chevron_left</span></span>
                <?php endif; ?>

                <div class="flex gap-1 px-2">
                <?php for ($p=max(1,$pag['current']-2); $p<=min($pag['total_pages'],$pag['current']+2); $p++): ?>
                    <a href="?period=<?=$period?>&tab=transaksi&page=<?=$p?>"
                       class="w-8 h-8 flex items-center justify-center rounded-lg font-bold text-xs transition-colors <?=$p===$pag['current'] ? 'bg-primary text-on-primary shadow-sm' : 'text-on-surface hover:bg-surface-container' ?>">
                       <?=$p?>
                    </a>
                <?php endfor; ?>
                </div>

                <?php if ($pag['has_next']): ?>
                    <a href="?period=<?=$period?>&tab=transaksi&page=<?=$pag['current']+1?>" class="w-8 h-8 flex items-center justify-center rounded-lg text-on-surface-variant hover:bg-surface-container transition-colors"><span class="material-symbols-outlined text-sm">chevron_right</span></a>
                <?php else: ?>
                    <span class="w-8 h-8 flex items-center justify-center rounded-lg text-outline-variant/40"><span class="material-symbols-outlined text-sm">chevron_right</span></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php elseif ($tab === 'pengeluaran'): ?>
    <!-- ── TAB: Pengeluaran ── -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-2">
        <div class="px-6 py-3 bg-error/10 border border-error/20 rounded-xl flex items-center gap-4 shadow-sm font-bold text-sm">
            <span class="text-on-surface">Total Pengeluaran:</span>
            <span class="text-[1.1rem] text-error"><?= formatRupiah((float)$pengeluaran['total']) ?></span>
            <span class="px-2 py-0.5 bg-error text-white text-[10px] rounded-md font-bold">(<?= count($pengeluaranList) ?> item)</span>
        </div>
    </div>

    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-lg shadow-outline-variant/5 overflow-hidden">
        <?php if (empty($pengeluaranList)): ?>
        <div class="py-20 flex flex-col items-center justify-center text-center">
            <span class="material-symbols-outlined text-outline-variant/40 text-[80px] mb-6">currency_exchange</span>
            <div class="text-xl font-bold text-on-surface mb-2">Belum ada catatan pengeluaran bulan ini</div>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left font-['Inter']">
                <thead>
                    <tr class="bg-surface-container-low/50 text-[0.65rem] font-bold uppercase tracking-widest text-on-surface-variant border-b border-outline-variant/20">
                        <th class="px-6 py-4">Tanggal</th>
                        <th class="px-6 py-4 text-left">Keterangan</th>
                        <th class="px-6 py-4">Dicatat oleh</th>
                        <th class="px-6 py-4 text-right">Jumlah (Rp)</th>
                        <?php if(isAdmin()):?><th class="px-6 py-4 w-10"></th><?php endif;?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10 text-sm">
                    <?php foreach ($pengeluaranList as $e): ?>
                    <tr class="hover:bg-error/5 transition-colors group">
                        <td class="px-6 py-4 text-xs font-bold text-on-surface-variant"><?= htmlspecialchars($e['created_at']?substr($e['created_at'],0,10):'—') ?></td>
                        <td class="px-6 py-4 font-bold text-on-surface"><?= htmlspecialchars($e['description']) ?></td>
                        <td class="px-6 py-4 text-xs font-medium text-on-surface-variant"><?= htmlspecialchars($e['user_name']) ?></td>
                        <td class="px-6 py-4 text-right font-bold text-error"><?= formatRupiah((float)$e['amount']) ?></td>
                        <?php if (isAdmin()): ?>
                        <td class="px-6 py-4 text-right">
                            <button class="p-2 text-on-surface-variant hover:text-error hover:bg-error/20 rounded-lg transition-colors flex items-center justify-center opacity-60 group-hover:opacity-100" title="Hapus" onclick="deleteExpense(<?= $e['id'] ?>)">
                                <span class="material-symbols-outlined text-[18px]">delete</span>
                            </button>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php endif; ?>

    <?php if ($tab === 'profit'): ?>
    <!-- ── TAB: Profit Margin ── -->
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-outline-variant/10 bg-surface-container-low/30 flex justify-between items-center">
            <h3 class="text-title-md font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-status-success">trending_up</span> Analisis Profit Margin — <?= $bulanLabel ?>
            </h3>
            <button onclick="exportData('services', '&from=<?= $tahun ?>-<?= $bulan ?>-01&to=<?= $tahun ?>-<?= $bulan ?>-31')" class="px-3 py-1.5 bg-primary/10 text-primary font-bold text-xs rounded-lg hover:bg-primary/20 flex items-center gap-1">
                <span class="material-symbols-outlined text-[14px]">download</span> Export
            </button>
        </div>
        <div id="profit-content" class="p-6">
            <div class="text-center py-8 text-on-surface-variant text-sm">Memuat data profit margin...</div>
        </div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', async () => {
        const res = await api(`${BASE_URL}/api/laporan.php?action=profit_margin&period=<?= $period ?>`);
        const el = document.getElementById('profit-content');
        if (!res.success) { el.innerHTML = '<p class="text-center text-error py-8">Gagal memuat data</p>'; return; }
        const d = res.data;

        let html = `
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
            <div class="bg-surface-container-low rounded-xl p-4 border border-outline-variant/10">
                <div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Revenue Servis</div>
                <div class="text-lg font-extrabold text-on-surface">${formatRupiah(d.summary.total_revenue)}</div>
            </div>
            <div class="bg-surface-container-low rounded-xl p-4 border border-outline-variant/10">
                <div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">HPP (Modal)</div>
                <div class="text-lg font-extrabold text-error">${formatRupiah(d.summary.total_hpp)}</div>
            </div>
            <div class="bg-surface-container-low rounded-xl p-4 border border-outline-variant/10">
                <div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Profit Servis</div>
                <div class="text-lg font-extrabold text-status-success">${formatRupiah(d.summary.total_profit)}</div>
            </div>
            <div class="bg-surface-container-low rounded-xl p-4 border border-outline-variant/10">
                <div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Margin Keseluruhan</div>
                <div class="text-lg font-extrabold text-primary">${d.overall_margin_pct}%</div>
            </div>
        </div>`;

        if (d.services.length) {
            html += `<div class="overflow-x-auto rounded-xl border border-outline-variant/20"><table class="w-full text-left text-sm">
            <thead class="bg-surface-container-low/50 text-[10px] uppercase font-bold tracking-widest text-on-surface-variant border-b border-outline-variant/20">
                <tr><th class="px-4 py-3">No Servis</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3 text-right">Revenue</th><th class="px-4 py-3 text-right">HPP</th><th class="px-4 py-3 text-right">Profit</th><th class="px-4 py-3 text-right">Margin</th></tr>
            </thead><tbody class="divide-y divide-outline-variant/10">`;
            d.services.forEach(s => {
                const marginColor = s.margin_pct >= 30 ? 'text-status-success' : s.margin_pct >= 15 ? 'text-status-warning' : 'text-error';
                html += `<tr class="hover:bg-primary/5">
                    <td class="px-4 py-3 font-mono font-bold text-primary">${escHtml(s.service_number)}</td>
                    <td class="px-4 py-3">${escHtml(s.customer_name)}</td>
                    <td class="px-4 py-3 text-right font-bold">${formatRupiah(s.revenue)}</td>
                    <td class="px-4 py-3 text-right text-error">${formatRupiah(s.hpp)}</td>
                    <td class="px-4 py-3 text-right font-bold text-status-success">${formatRupiah(s.profit)}</td>
                    <td class="px-4 py-3 text-right font-bold ${marginColor}">${s.margin_pct}%</td>
                </tr>`;
            });
            html += '</tbody></table></div>';
        } else {
            html += '<p class="text-center text-on-surface-variant py-8">Belum ada transaksi lunas di periode ini</p>';
        }
        el.innerHTML = html;
    });
    function exportData(type, extra) { window.open(`${BASE_URL}/api/export.php?type=${type}${extra||''}`, '_blank'); }
    </script>
    <?php endif; ?>

    <?php if ($tab === 'teknisi'): ?>
    <!-- ── TAB: Performa Teknisi ── -->
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-outline-variant/10 bg-surface-container-low/30">
            <h3 class="text-title-md font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">engineering</span> Performa Teknisi — <?= $bulanLabel ?>
            </h3>
        </div>
        <div id="tech-content" class="p-6">
            <div class="text-center py-8 text-on-surface-variant text-sm">Memuat data performa...</div>
        </div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', async () => {
        const res = await api(`${BASE_URL}/api/laporan.php?action=technician_performance&period=<?= $period ?>`);
        const el = document.getElementById('tech-content');
        if (!res.success) { el.innerHTML = '<p class="text-center text-error py-8">Gagal memuat data</p>'; return; }
        const techs = res.data.technicians || [];

        if (!techs.length) { el.innerHTML = '<p class="text-center text-on-surface-variant py-8">Belum ada data teknisi di periode ini</p>'; return; }

        let html = `<div class="overflow-x-auto rounded-xl border border-outline-variant/20"><table class="w-full text-left text-sm">
        <thead class="bg-surface-container-low/50 text-[10px] uppercase font-bold tracking-widest text-on-surface-variant border-b border-outline-variant/20">
            <tr><th class="px-4 py-3">#</th><th class="px-4 py-3">Teknisi</th><th class="px-4 py-3 text-center">Total Servis</th><th class="px-4 py-3 text-center">Selesai</th><th class="px-4 py-3 text-right">Revenue</th><th class="px-4 py-3 text-right">Profit</th><th class="px-4 py-3 text-right">Avg Hari</th></tr>
        </thead><tbody class="divide-y divide-outline-variant/10">`;

        techs.forEach((t, i) => {
            html += `<tr class="hover:bg-primary/5">
                <td class="px-4 py-3 font-bold text-outline-variant">#${i+1}</td>
                <td class="px-4 py-3 font-bold text-on-surface">${escHtml(t.full_name)}</td>
                <td class="px-4 py-3 text-center"><span class="px-2 py-0.5 bg-surface-container rounded text-xs font-bold">${t.total_services}</span></td>
                <td class="px-4 py-3 text-center"><span class="px-2 py-0.5 bg-status-success-bg text-status-success rounded text-xs font-bold">${t.completed}</span></td>
                <td class="px-4 py-3 text-right font-bold text-primary">${formatRupiah(t.revenue)}</td>
                <td class="px-4 py-3 text-right font-bold text-status-success">${formatRupiah(t.profit)}</td>
                <td class="px-4 py-3 text-right text-on-surface-variant">${t.avg_days_to_complete} hari</td>
            </tr>`;
        });
        html += '</tbody></table></div>';
        el.innerHTML = html;
    });
    </script>
    <?php endif; ?>

    <?php if ($tab === 'bulanan'): ?>
    <!-- ── TAB: Perbandingan Bulanan ── -->
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-outline-variant/10 bg-surface-container-low/30">
            <h3 class="text-title-md font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">compare_arrows</span> Perbandingan 6 Bulan Terakhir
            </h3>
        </div>
        <div id="monthly-content" class="p-6">
            <div class="text-center py-8 text-on-surface-variant text-sm">Memuat data perbandingan...</div>
        </div>
    </div>
    <script>
    document.addEventListener('DOMContentLoaded', async () => {
        const res = await api(`${BASE_URL}/api/laporan.php?action=monthly_comparison&months=6`);
        const el = document.getElementById('monthly-content');
        if (!res.success) { el.innerHTML = '<p class="text-center text-error py-8">Gagal memuat data</p>'; return; }
        const data = res.data.data || [];

        if (!data.length) { el.innerHTML = '<p class="text-center text-on-surface-variant py-8">Belum ada data</p>'; return; }

        let html = `<div class="overflow-x-auto rounded-xl border border-outline-variant/20"><table class="w-full text-left text-sm">
        <thead class="bg-surface-container-low/50 text-[10px] uppercase font-bold tracking-widest text-on-surface-variant border-b border-outline-variant/20">
            <tr><th class="px-4 py-3">Bulan</th><th class="px-4 py-3 text-center">Servis</th><th class="px-4 py-3 text-center">Retail</th><th class="px-4 py-3 text-right">Pendapatan</th><th class="px-4 py-3 text-right">HPP</th><th class="px-4 py-3 text-right">Pengeluaran</th><th class="px-4 py-3 text-right">Laba</th><th class="px-4 py-3 text-right">Margin</th></tr>
        </thead><tbody class="divide-y divide-outline-variant/10">`;

        data.forEach(d => {
            const labaColor = d.laba_bersih >= 0 ? 'text-status-success' : 'text-error';
            const marginColor = d.margin_pct >= 20 ? 'text-status-success' : d.margin_pct >= 10 ? 'text-status-warning' : 'text-error';
            html += `<tr class="hover:bg-primary/5">
                <td class="px-4 py-3 font-bold text-on-surface">${escHtml(d.month)}</td>
                <td class="px-4 py-3 text-center">${d.jumlah_servis}</td>
                <td class="px-4 py-3 text-center">${d.jumlah_retail}</td>
                <td class="px-4 py-3 text-right font-bold text-primary">${formatRupiah(d.total_pendapatan)}</td>
                <td class="px-4 py-3 text-right text-error">${formatRupiah(d.hpp)}</td>
                <td class="px-4 py-3 text-right text-status-warning">${formatRupiah(d.pengeluaran)}</td>
                <td class="px-4 py-3 text-right font-bold ${labaColor}">${formatRupiah(d.laba_bersih)}</td>
                <td class="px-4 py-3 text-right font-bold ${marginColor}">${d.margin_pct}%</td>
            </tr>`;
        });
        html += '</tbody></table></div>';
        el.innerHTML = html;
    });
    </script>
    <?php endif; ?>
</div>

<!-- Modal Pengeluaran -->
<div class="fixed inset-0 z-50 bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-expense">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-md overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-expense-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">receipt_long</span> Tambah Pengeluaran
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-expense')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Keterangan <span class="text-error">*</span></label>
                <input type="text" id="expense-desc" class="w-full pl-4 pr-4 py-3 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="Misal: Beli sparepart, biaya listrik, dll">
            </div>
            <div>
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-widest mb-2">Jumlah Nominal (Rp) <span class="text-error">*</span></label>
                <div class="relative">
                    <span class="absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-sm font-bold">Rp</span>
                    <input type="text" id="expense-amount" class="w-full pl-12 pr-4 py-3 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm font-bold transition-all outline-none" data-rupiah placeholder="0">
                </div>
            </div>
        </div>
        <div class="p-6 border-t border-outline-variant/20 bg-surface-container-low flex justify-end gap-3">
            <button class="px-6 py-2.5 rounded-xl text-on-surface hover:bg-surface-container font-bold text-sm transition-colors border border-outline-variant/30" onclick="closeModal('modal-expense')">Batal</button>
            <button class="px-6 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all" id="btn-expense" onclick="addExpense()">Simpan</button>
        </div>
    </div>
</div>

<style>
/* Utilities for animating modal open correctly if replacing custom modal styling */
#modal-expense.show {
    opacity: 1;
    pointer-events: auto;
}
#modal-expense.show #modal-expense-content {
    transform: scale(1);
}
</style>

<script>
// ── Chart Trend ────────────────────────────────────────────────────────────────
<?php if ($tab === 'ringkasan' && !empty($trend)): ?>
document.addEventListener('DOMContentLoaded', () => {
    const ctx = document.getElementById('chart-trend')?.getContext('2d');
    if (!ctx) return;

    const labels  = <?= json_encode(array_map(fn($t) => $t['month'], $trend)) ?>;
    const data    = <?= json_encode(array_map(fn($t) => (float)$t['revenue'], $trend)) ?>;
    const counts  = <?= json_encode(array_map(fn($t) => (int)$t['count'], $trend)) ?>;

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Pendapatan',
                data,
                backgroundColor: 'rgba(99,102,241,0.7)',
                borderColor: '#6366f1',
                borderWidth: 1,
                borderRadius: 4,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (ctx) => 'Rp ' + ctx.raw.toLocaleString('id-ID'),
                        afterLabel: (ctx) => `${counts[ctx.dataIndex]} servis`
                    }
                }
            },
            scales: {
                x: { grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#888', font: { size: 10 } } },
                y: {
                    grid: { color: 'rgba(255,255,255,0.05)' },
                    ticks: { color: '#888', font: { size: 10 }, callback: v => 'Rp ' + (v/1000).toLocaleString('id-ID') + 'k' }
                }
            }
        }
    });
});
<?php endif; ?>

// ── Pengeluaran ────────────────────────────────────────────────────────────────
async function addExpense() {
    const desc = document.getElementById('expense-desc').value.trim();
    const amt  = parseFloat(document.getElementById('expense-amount').value.replace(/[^0-9]/g,'')) || 0;
    const btn  = document.getElementById('btn-expense');

    if (!desc)  { toast.error('Keterangan pengeluaran wajib diisi'); return; }
    if (amt<=0) { toast.error('Jumlah harus lebih dari 0'); return; }

    btn.disabled = true; btn.textContent = 'Menyimpan...';
    const res = await api(`${BASE_URL}/api/finance.php`, {
        method: 'POST', body: { type: 'pengeluaran', description: desc, amount: amt }
    });
    btn.disabled = false; btn.textContent = 'Simpan';

    if (res.success) {
        toast.success('Pengeluaran disimpan');
        closeModal('modal-expense');
        setTimeout(() => location.reload(), 700);
    } else {
        toast.error(res.message);
    }
}

async function deleteExpense(id) {
    confirmAction('Hapus catatan pengeluaran ini?', async () => {
        const res = await api(`${BASE_URL}/api/finance.php?id=${id}`, { method: 'DELETE' });
        if (res.success) { toast.success('Dihapus'); setTimeout(() => location.reload(), 700); }
        else toast.error(res.message);
    }, { danger: true });
}
</script>

<?php
$extraScripts = ['https://cdn.jsdelivr.net/npm/chart.js@4'];
include BASE_PATH . '/templates/footer.php';
?>

