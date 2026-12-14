<?php
// =============================================================================
// ServisKu - Dashboard (index.php)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

$view = $_GET['view'] ?? '';
$deskMode = isAdmin() && $view!=='counter' ? 'review' : (isKasir() ? 'counter' : 'mine');
$pageTitle = match ($deskMode) {
    'review'=>'Tinjauan pemilik', 'counter'=>'Antrean loket', default=>'Tugas saya'
};
$activePage = 'dashboard';

if ($view!=='stats' || !isKasir()) {
    require_once BASE_PATH.'/includes/work-queue.php';
    include BASE_PATH.'/templates/header.php';
    include BASE_PATH.'/templates/sidebar.php';
    include BASE_PATH.'/templates/work-queue.php';
    $extraScripts = ['/assets/js/chart.umd.min.js'];
    include BASE_PATH.'/templates/footer.php';
    exit;
}
$pageTitle = 'Ringkasan toko';
// ── Statistik ─────────────────────────────────────────────────────────────────
$today      = date('Y-m-d');
$thisMonth  = date('Y-m');

// Servis aktif (belum diambil / dibatalkan)
$activeServices = db_one("SELECT COUNT(*) as total FROM services WHERE deleted_at IS NULL AND status NOT IN ('diambil','batal')")['total'] ?? 0;

// Selesai hari ini
$doneToday = db_one(
    "SELECT COUNT(*) as total FROM services WHERE deleted_at IS NULL AND status IN ('selesai','siap_diambil','diambil')
     AND date(updated_at) = ?", [$today]
)['total'] ?? 0;

// Menunggu part
$waitingPart = db_one("SELECT COUNT(*) as total FROM services WHERE deleted_at IS NULL AND status = 'menunggu_part'")['total'] ?? 0;

require_once BASE_PATH . '/includes/reports.php';
$report = new ShopReport($thisMonth, 1, null, null, false);
$monthRevenue = $report->summary['revenue'];

$totalCustomers = db_one("SELECT COUNT(*) as total FROM customers")['total'] ?? 0;

// Low stock
$lowStockItems = db_query(
    "SELECT name, stock, min_stock FROM inventory WHERE stock <= min_stock AND is_active = 1 ORDER BY stock ASC LIMIT 5"
);

// Barang belum diambil >90 hari
$abandonedDays   = (int) get_setting('abandoned_days', '90');
require_once BASE_PATH.'/includes/service-workflow.php';
$abandonedItems=ServiceWorkflow::waiting($abandonedDays);

// Servis terbaru
$recentServices = db_query(
    "SELECT s.*, c.name AS customer_name, c.phone AS customer_phone
     FROM services s
     JOIN customers c ON c.id = s.customer_id
     WHERE s.deleted_at IS NULL ORDER BY s.created_at DESC LIMIT 10"
);

// Grafik tren servis 7 hari terakhir
$chartLabels = [];
$chartData   = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $chartLabels[] = date('d M', strtotime($d));
    $count = db_one("SELECT COUNT(*) as c FROM services WHERE deleted_at IS NULL AND date(created_at) = ?", [$d])['c'] ?? 0;
    $chartData[] = (int) $count;
}

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="sk-section p-4 md:p-8 space-y-8 w-full max-w-full overflow-x-hidden">

    <!-- Header / Greeting -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-on-surface">Ringkasan toko</h1>
            <p class="text-sm text-on-surface-variant mt-1">Selamat datang, <?= htmlspecialchars(currentUser()['full_name'] ?? '') ?>! Hari ini <?= formatDate(date('Y-m-d H:i:s'), true) ?></p>
        </div>
        <?php if (isKasir()): ?>
        <div class="flex gap-3">
            <a href="<?= BASE_URL ?>/input-servis.php" class="px-4 py-2 bg-primary text-on-primary rounded-lg font-semibold text-sm hover:opacity-90 transition-opacity shadow-sm flex items-center gap-2">
                <span class="material-symbols-outlined text-sm">add</span> Terima Servis
            </a>
            <a href="<?= BASE_URL ?>/kasir.php" class="px-4 py-2 border border-outline-variant bg-surface-container-lowest text-on-surface-variant rounded-lg font-semibold text-sm hover:bg-surface-container-low transition-colors shadow-sm flex items-center gap-2">
                <span class="material-symbols-outlined text-sm">payments</span> Kasir
            </a>
        </div>
        <?php else: ?>
        <a href="<?= BASE_URL ?>/workshop.php" class="px-4 py-2 bg-primary text-on-primary rounded-lg font-semibold text-sm flex items-center gap-2">
            <span class="material-symbols-outlined text-sm">view_kanban</span> Buka Workshop
        </a>
        <?php endif; ?>
    </div>

    <!-- Alert Banners -->
    <?php if (!empty($lowStockItems)): ?>
    <div class="p-4 bg-warning/10 border-l-4 border-warning rounded-r-lg flex items-start gap-3 border shadow-sm border-outline-variant/10">
        <span class="material-symbols-outlined mt-0.5 text-warning-dark">warning</span>
        <div class="text-sm text-warning-dark">
            <strong><?= count($lowStockItems) ?> spare part</strong> stok menipis!
            <a href="<?= BASE_URL ?>/inventory.php?filter=low_stock" class="ml-2 font-semibold hover:underline text-on-surface">Lihat persediaan &rarr;</a>
        </div>
    </div>
    <?php endif; ?>
    <?php if (!empty($abandonedItems)): ?>
    <div class="p-4 bg-error/10 border-l-4 border-error rounded-r-lg flex items-start gap-3 border shadow-sm border-outline-variant/10">
        <span class="material-symbols-outlined mt-0.5 text-error">error</span>
        <div class="text-sm">
            <strong class="text-error font-bold"><?= count($abandonedItems) ?> perangkat</strong> belum diambil lebih dari <?= $abandonedDays ?> hari!
        </div>
    </div>
    <?php endif; ?>

    <!-- Kinerja toko: Bento Style -->
    <section>
        <div class="mb-4">
            <h3 class="text-sm font-bold uppercase tracking-widest text-on-surface-variant">Ringkasan hari ini</h3>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 md:gap-6">
            <!-- Stat 1 -->
            <div class="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/30 transition-all hover:border-primary/30 hover:shadow-md">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-on-surface-variant text-sm font-medium">Servis Aktif</span>
                    <div class="p-2 rounded-lg bg-primary-container/30 text-primary">
                        <span class="material-symbols-outlined text-lg" data-icon="build">build</span>
                    </div>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="text-3xl font-semibold tracking-tight"><?= $activeServices ?></span>
                </div>
            </div>

            <!-- Stat 2 -->
            <div class="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/30 transition-all hover:border-primary/30 hover:shadow-md">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-on-surface-variant text-sm font-medium">Selesai Hari Ini</span>
                    <div class="p-2 rounded-lg bg-tertiary-container text-tertiary">
                        <span class="material-symbols-outlined text-lg" data-icon="task_alt">task_alt</span>
                    </div>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="text-3xl font-semibold tracking-tight"><?= $doneToday ?></span>
                </div>
            </div>

            <!-- Stat 3 -->
            <div class="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/30 transition-all hover:border-primary/30 hover:shadow-md">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-on-surface-variant text-sm font-medium">Menunggu Part</span>
                    <div class="p-2 rounded-lg bg-error-container/20 text-error">
                        <span class="material-symbols-outlined text-lg">hourglass_empty</span>
                    </div>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="text-3xl font-semibold tracking-tight"><?= $waitingPart ?></span>
                </div>
            </div>

            <!-- Stat 4 -->
            <div class="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/30 transition-all hover:border-primary/30 hover:shadow-md">
                <div class="flex items-center justify-between mb-4">
                    <span class="text-on-surface-variant text-sm font-medium">Penjualan bulan ini</span>
                    <div class="p-2 rounded-lg bg-primary-container text-on-primary-container">
                        <span class="material-symbols-outlined text-lg" data-icon="payments">payments</span>
                    </div>
                </div>
                <div class="flex items-baseline gap-1 mt-1">
                    <span class="text-2xl font-semibold tracking-tight" id="dashboard-sales"><?= formatRupiah((float) $monthRevenue) ?></span>
                </div>
                <p class="text-xs mt-2 text-on-surface-variant">Servis dan retail · setelah retur</p>
                <?php if (isKasir()): ?>
                <a href="<?= BASE_URL ?>/laporan.php" class="block text-xs mt-2 text-primary font-semibold">Penerimaan bersih <?= formatRupiah($report->summary['net']) ?> · Lihat laporan</a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Main Layout: Asymmetric -->
    <div class="flex flex-col lg:flex-row gap-6 md:gap-8">
        
        <!-- Left: Service Trends & Recent Table -->
        <div class="flex-1 w-full min-w-0 space-y-6 md:space-y-8">
            
            <!-- Service Trends Chart -->
            <div class="bg-surface-container-lowest p-6 md:p-8 rounded-xl border border-outline-variant/20 shadow-sm relative z-0 w-full">
                <div class="flex items-center justify-between mb-8">
                    <div>
                        <h3 class="text-lg font-semibold text-on-surface">Tren Servis Masuk</h3>
                        <p class="text-sm text-on-surface-variant">7 hari terakhir</p>
                    </div>
                </div>
                <div class="w-full relative h-[300px]">
                    <canvas id="chart-services" class="w-full h-full"></canvas>
                    <dl id="chart-fallback" hidden>
                        <?php foreach ($chartLabels as $i=>$day): ?>
                            <div style="display:flex;gap:12px;align-items:center;margin:9px 0">
                                <dt style="min-width:60px"><?= htmlspecialchars($day) ?></dt>
                                <dd style="display:flex;align-items:center;gap:8px;flex:1">
                                    <span style="height:12px;border-radius:3px;background:#5594bf;width:<?= 85*$chartData[$i]/max(1,max($chartData)) ?>%"></span>
                                    <?= (int)$chartData[$i] ?>
                                </dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>

            <!-- Recent Services Table -->
            <div class="bg-surface-container-lowest rounded-xl overflow-hidden border border-outline-variant/20 shadow-sm w-full">
                <div class="p-6 border-b border-surface-container-low flex justify-between items-center bg-surface-container-lowest">
                    <h3 class="text-lg font-semibold text-on-surface">Servis Terbaru</h3>
                    <a href="<?= BASE_URL ?>/workshop.php" class="text-primary text-sm font-semibold hover:underline">Lihat Semua</a>
                </div>
                
                <?php if (empty($recentServices)): ?>
                    <div class="p-12 flex flex-col items-center justify-center text-on-surface-variant">
                        <span class="material-symbols-outlined text-4xl mb-2">assignment</span>
                        <p>Belum ada servis.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="bg-surface-container-low/50 border-y border-surface-container-low">
                                <tr>
                                    <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant whitespace-nowrap">No. Servis</th>
                                    <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant whitespace-nowrap">Unit</th>
                                    <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant whitespace-nowrap">Pelanggan</th>
                                    <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant whitespace-nowrap">Status</th>
                                    <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant text-right whitespace-nowrap">Tagihan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-surface-container-low">
                                <?php foreach ($recentServices as $s): ?>
                                <?php
                                    $unit = trim(($s['device_brand'] ?? '') . ' ' . ($s['device_model'] ?? ''));
                                    if (empty($unit)) $unit = $s['device_type'];
                                ?>
                                <tr class="hover:bg-surface-container-low/30 transition-colors cursor-pointer" onclick="window.location.href='<?= BASE_URL ?>/workshop.php?id=<?= $s['id'] ?>'">
                                    <td class="px-6 py-4 text-sm font-medium text-primary whitespace-nowrap">#<?= htmlspecialchars($s['service_number']) ?></td>
                                    <td class="px-6 py-4 min-w-[200px]">
                                        <div class="flex flex-col">
                                            <span class="text-sm font-semibold text-on-surface"><?= htmlspecialchars(truncate($unit, 30)) ?></span>
                                            <span class="text-xs text-on-surface-variant"><?= formatRelativeDate($s['created_at']) ?></span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-on-surface-variant min-w-[150px]">
                                        <div class="font-medium text-on-surface"><?= htmlspecialchars($s['customer_name']) ?></div>
                                        <div class="text-xs"><?= htmlspecialchars($s['customer_phone']) ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <?php
                                            $badgeClasses = "inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-tight ";
                                            $status = $s['status'];
                                            if (in_array($status, ['selesai', 'siap_diambil'])) {
                                                $badgeClasses .= "bg-primary-container text-on-primary-container";
                                            } else if ($status == 'batal') {
                                                $badgeClasses .= "bg-error-container/20 text-error";
                                            } else if ($status == 'menunggu_part') {
                                                $badgeClasses .= "bg-warning/20 text-warning-dark";
                                            } else {
                                                $badgeClasses .= "bg-surface-container-high text-on-surface-variant";
                                            }
                                        ?>
                                        <span class="<?= $badgeClasses ?>">
                                            <?= getStatusLabel($s['status']) ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-right font-semibold text-on-surface whitespace-nowrap">
                                        <?= $s['total_bill'] > 0 ? formatRupiah((float)$s['total_bill']) : '<span class="text-on-surface-variant/50">—</span>' ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Barang Belum Diambil Table -->
            <?php if (!empty($abandonedItems)): ?>
            <div class="bg-surface-container-lowest rounded-xl overflow-hidden border border-outline-variant/20 shadow-sm mt-8 w-full">
                <div class="p-6 border-b border-surface-container-low">
                    <h3 class="text-lg font-semibold text-on-surface flex items-center gap-2"><span class="material-symbols-outlined text-error">warning</span> Belum Diambil &gt;<?= $abandonedDays ?> Hari</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-surface-container-low/50 border-b border-surface-container-low">
                            <tr>
                                <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant whitespace-nowrap">Unit & Servis</th>
                                <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant whitespace-nowrap">Pelanggan</th>
                                <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant whitespace-nowrap">Hari ke</th>
                                <th class="px-6 py-4 text-xs font-bold uppercase tracking-wider text-on-surface-variant whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-surface-container-low">
                            <?php foreach ($abandonedItems as $a): ?>
                            <?php
                                $unit    = trim(($a['device_brand'] ?? '') . ' ' . ($a['device_model'] ?? ''));
                                $daysOld = (int)$a['age'];
                                require_once BASE_PATH . '/includes/wa-helper.php';
                                $waMsg   = "Halo *{$a['name']}*, perangkat *{$unit}* (No: *{$a['service_number']}*) Anda belum diambil. Dimohon segera menghubungi kami.";
                                $waLink  = generateWALink($a['phone'], $waMsg);
                            ?>
                            <tr class="hover:bg-surface-container-low/30 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="text-sm font-semibold text-on-surface"><?= htmlspecialchars($unit ?: '—') ?></div>
                                    <div class="text-xs font-medium text-primary mt-0.5">#<?= htmlspecialchars($a['service_number']) ?></div>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-sm font-medium text-on-surface whitespace-nowrap"><?= htmlspecialchars($a['name']) ?></div>
                                    <div class="text-xs text-on-surface-variant mt-0.5"><?= htmlspecialchars($a['phone']) ?></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-tight bg-error-container/20 text-error">
                                        <?= $daysOld ?> Hari
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <a href="<?= $waLink ?>" target="_blank" class="inline-flex items-center px-3 py-1.5 bg-[#25D366] text-white rounded text-xs font-bold hover:bg-[#128C7E] transition-colors gap-1 shadow-sm">
                                        <span class="material-symbols-outlined text-[14px]">chat</span> WA
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        </div>

        <!-- Right: Peringatan stok -->
        <div class="w-full lg:w-[350px] flex-shrink-0 space-y-6 md:space-y-8">
            
            <!-- Inventory Alerts Card -->
            <div class="bg-surface-container-low p-6 rounded-xl relative overflow-hidden border border-outline-variant/20 shadow-sm w-full">
                <div class="absolute top-0 right-0 w-32 h-32 bg-primary/5 rounded-full -mr-16 -mt-16 pointer-events-none"></div>
                <h3 class="text-lg font-semibold text-on-surface mb-6 relative z-10 flex items-center gap-2">
                    <span class="material-symbols-outlined text-warning" data-icon="warning">warning</span>
                    Inventory Alerts
                </h3>
                
                <div class="space-y-4 relative z-10">
                    <?php if (empty($lowStockItems)): ?>
                        <div class="p-6 bg-surface-container-lowest/50 rounded-lg flex flex-col items-center justify-center text-on-surface-variant border border-outline-variant/10">
                            <span class="material-symbols-outlined text-3xl mb-2 text-primary/40">check_circle</span>
                            <p class="text-sm font-medium">Stok part aman.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($lowStockItems as $item): ?>
                            <!-- Alert Item -->
                            <div class="p-4 bg-surface-container-lowest rounded-lg flex items-center gap-4 border border-outline-variant/10 shadow-sm transition-all hover:border-primary/20 hover:shadow-md">
                                <div class="w-10 h-10 rounded bg-surface-container flex items-center justify-center shrink-0">
                                    <span class="material-symbols-outlined text-on-surface-variant text-[20px]">inventory_2</span>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <h4 class="text-sm font-bold text-on-surface truncate"><?= htmlspecialchars($item['name']) ?></h4>
                                    <?php if ($item['stock'] == 0): ?>
                                        <p class="text-[0.7rem] uppercase tracking-wider text-error font-bold mt-0.5">HABIS TOTAL</p>
                                    <?php else: ?>
                                        <p class="text-[0.7rem] uppercase tracking-wider text-warning-dark font-bold mt-0.5">SISA <?= $item['stock'] ?> UNIT (Min: <?= $item['min_stock'] ?>)</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <a href="<?= BASE_URL ?>/inventory.php?filter=low_stock" class="block w-full text-center mt-6 py-2.5 bg-surface-container-lowest text-primary rounded-lg text-sm font-bold hover:bg-primary hover:text-on-primary border border-primary/20 hover:border-transparent transition-all shadow-sm">
                            Manage Inventory
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Total Pelanggan Card -->
            <div class="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/20 shadow-sm flex items-center justify-between w-full">
                <div>
                    <p class="text-sm text-on-surface-variant font-medium">Total Pelanggan</p>
                    <p class="text-3xl font-bold tracking-tight text-on-surface mt-1"><?= $totalCustomers ?></p>
                </div>
                <div class="w-14 h-14 rounded-full bg-tertiary-container/50 text-tertiary flex items-center justify-center">
                    <span class="material-symbols-outlined text-2xl">group</span>
                </div>
            </div>

        </div>

    </div>

</div><!-- /page-content -->

<?php
$extraScripts = ['/assets/js/chart.umd.min.js'];
$inlineScript = '
document.addEventListener("DOMContentLoaded", function() {
    const ctx = document.getElementById("chart-services");
    if (!ctx) return;
    if (typeof Chart === "undefined") {
        ctx.style.display = "none";
        document.getElementById("chart-fallback").hidden = false;
        return;
    }
    new Chart(ctx, {
        type: "bar",
        data: {
            labels: ' . json_encode($chartLabels) . ',
            datasets: [{
                label: "Servis Masuk",
                data: ' . json_encode($chartData) . ',
                backgroundColor: "rgba(59, 130, 246, 0.5)",
                borderColor: "rgba(59, 130, 246, 1)",
                borderWidth: 1,
                borderRadius: 4,
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: (c) => c.raw + " servis" } }
            },
            scales: {
                x: {
                    grid: { color: "rgba(42,53,80,0.6)" },
                    ticks: { color: "#526578" }
                },
                y: {
                    grid: { color: "rgba(42,53,80,0.6)" },
                    ticks: { color: "#526578", stepSize: 1 },
                    beginAtZero: true
                }
            }
        }
    });
});
';

include BASE_PATH . '/templates/footer.php';
?>
