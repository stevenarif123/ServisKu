<?php
// =============================================================================
// ServisKu - Halaman Garansi & After-Sales (CRM)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-helper.php';

requireRole(['admin', 'kasir', 'teknisi']);

$pageTitle  = 'Garansi & After-Sales';
$activePage = 'garansi';

$tab = $_GET['tab'] ?? 'garansi';

// ── Tab: Garansi ──────────────────────────────────────────────────────────────
if ($tab === 'garansi') {
    $search    = trim($_GET['search'] ?? '');
    $pageNum   = max(1, (int)($_GET['page'] ?? 1));
    $perPage   = 20;

    $where  = ["s.status = 'diambil' AND s.warranty_until IS NOT NULL"];
    $params = [];
    if ($search) {
        $where[]  = "(s.service_number LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)";
        $params   = ["%{$search}%", "%{$search}%", "%{$search}%"];
    }

    $whereStr = 'WHERE ' . implode(' AND ', $where);
    $total    = db_one("SELECT COUNT(*) as c FROM services s JOIN customers c ON c.id = s.customer_id {$whereStr}", $params)['c'];
    $pag      = paginate($total, $pageNum, $perPage);

    $services = db_query(
        "SELECT s.id, s.service_number, s.device_brand, s.device_model, s.device_type,
                s.warranty_until, s.warranty_days, s.warranty_notes, s.picked_up_at,
                c.name AS customer_name, c.phone AS customer_phone
         FROM services s JOIN customers c ON c.id = s.customer_id
         {$whereStr}
         ORDER BY s.warranty_until ASC
         LIMIT ? OFFSET ?",
        [...$params, $perPage, $pag['offset']]
    );
}

// ── Tab: Reminder Maintenance ─────────────────────────────────────────────────
if ($tab === 'maintenance') {
    $maintenanceList = getMaintenanceDueCustomers();
}

// ── Tab: Barang Diambil (Pengambilan) ─────────────────────────────────────────
if ($tab === 'pengambilan') {
    // Servis yang sudah selesai/siap diambil, belum dicatat diambil
    $pending = db_query(
        "SELECT s.id, s.service_number, s.device_brand, s.device_model, s.device_type,
                s.status, s.total_bill, s.payment_status, s.completed_at,
                c.name AS customer_name, c.phone AS customer_phone
         FROM services s JOIN customers c ON c.id = s.customer_id
         WHERE s.status IN ('selesai','siap_diambil') AND s.payment_status = 'lunas'
         ORDER BY s.completed_at ASC"
    );
}

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="px-6 py-8 w-full max-w-7xl mx-auto">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary bg-primary/10 rounded-xl p-2">verified_user</span>
                Garansi & After-Sales
            </h1>
            <p class="text-sm text-on-surface-variant mt-1.5">Kelola garansi, reminder, dan pengambilan barang</p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap items-center gap-2 mb-6 bg-surface-container-low p-1.5 rounded-2xl w-fit border border-outline-variant/20 shadow-sm">
        <?php foreach ([
            'garansi'      => ['icon' => 'verified_user', 'label' => 'Garansi'],
            'maintenance'  => ['icon' => 'notifications_active', 'label' => 'Reminder'],
            'pengambilan'  => ['icon' => 'package_2', 'label' => 'Pengambilan'],
        ] as $t => $item): ?>
        <a href="?tab=<?= $t ?>" class="flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold transition-all shadow-sm
            <?= $tab === $t ? 'bg-primary text-on-primary shadow-md' : 'text-on-surface-variant hover:bg-surface-container-highest hover:text-on-surface' ?>">
            <span class="material-symbols-outlined text-[18px]"><?= $item['icon'] ?></span>
            <?= $item['label'] ?>
        </a>
        <?php endforeach; ?>
    </div>

    <?php if ($tab === 'garansi'): ?>
    <!-- ── Garansi ── -->
    <div class="bg-surface-container-lowest rounded-3xl shadow-sm border border-outline-variant/20 p-6 mb-6">
        <form method="GET" class="flex flex-col sm:flex-row gap-4">
            <input type="hidden" name="tab" value="garansi">
            <div class="relative flex-1">
                <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant">search</span>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari no. servis, nama pelanggan..." class="w-full pl-12 pr-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none text-on-surface">
            </div>
            <button type="submit" class="px-6 py-3 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold shadow-sm transition-all focus:ring-4 focus:ring-primary/20">Cari</button>
        </form>
    </div>

    <div class="bg-surface-container-lowest rounded-3xl shadow-sm border border-outline-variant/20 overflow-hidden">
        <?php if (empty($services)): ?>
        <div class="p-16 flex flex-col items-center justify-center text-center">
            <div class="w-20 h-20 bg-primary/10 text-primary rounded-full flex items-center justify-center mb-6">
                <span class="material-symbols-outlined text-4xl">verified_user</span>
            </div>
            <h3 class="text-xl font-bold text-on-surface mb-2">Belum Ada Data Garansi</h3>
            <p class="text-on-surface-variant">Data garansi akan muncul setelah servis selesai dan barang diambil.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-container-low/50 text-on-surface-variant text-xs uppercase tracking-widest border-b border-outline-variant/20">
                        <th class="px-6 py-4 font-bold">No. Servis</th>
                        <th class="px-6 py-4 font-bold">Pelanggan</th>
                        <th class="px-6 py-4 font-bold">Perangkat</th>
                        <th class="px-6 py-4 font-bold">Garansi Hingga</th>
                        <th class="px-6 py-4 font-bold">Status</th>
                        <th class="px-6 py-4 font-bold text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10">
                    <?php foreach ($services as $svc): ?>
                    <?php
                        $unit = trim(($svc['device_brand']??'').' '.($svc['device_model']??'')) ?: $svc['device_type'];
                        $warrantyValid = isWarrantyValid($svc['warranty_until'] ?? '');
                        $daysLeft = $svc['warranty_until'] ? daysDiff(date('Y-m-d'), $svc['warranty_until']) : 0;
                    ?>
                    <tr class="hover:bg-surface-container-low/30 transition-colors group">
                        <td class="px-6 py-4"><a href="<?= BASE_URL ?>/workshop.php?id=<?= $svc['id'] ?>" class="font-mono font-bold text-primary hover:underline"><?= htmlspecialchars($svc['service_number']) ?></a></td>
                        <td class="px-6 py-4">
                            <div class="font-bold text-on-surface"><?= htmlspecialchars($svc['customer_name']) ?></div>
                            <div class="text-xs text-on-surface-variant"><?= htmlspecialchars($svc['customer_phone']) ?></div>
                        </td>
                        <td class="px-6 py-4 text-sm font-medium text-on-surface"><?= htmlspecialchars(truncate($unit, 25)) ?></td>
                        <td class="px-6 py-4">
                            <div class="text-sm font-bold text-on-surface"><?= formatDate($svc['warranty_until'], false) ?></div>
                            <div class="text-[10px] uppercase tracking-wider font-bold text-on-surface-variant"><?= $svc['warranty_days'] ?> hari</div>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($warrantyValid): ?>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-status-success/15 text-status-success rounded-full text-xs font-bold shadow-sm">
                                <span class="material-symbols-outlined text-[14px]">check_circle</span> Aktif <?= $daysLeft ?> hari
                            </span>
                            <?php else: ?>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-status-danger/10 text-status-danger rounded-full text-xs font-bold shadow-sm">
                                <span class="material-symbols-outlined text-[14px]">cancel</span> Expired
                            </span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex items-center justify-center gap-2 opacity-100 sm:opacity-0 group-hover:opacity-100 transition-opacity">
                                <a href="https://wa.me/<?= formatPhoneWA($svc['customer_phone']) ?>" target="_blank" class="w-9 h-9 rounded-xl flex items-center justify-center text-[#25D366] bg-[#25D366]/10 hover:bg-[#25D366]/20 transition-colors tooltip" title="Chat WhatsApp">
                                    <span class="material-symbols-outlined text-[18px]">chat</span>
                                </a>
                                <a href="<?= BASE_URL ?>/cetak-nota.php?id=<?= $svc['id'] ?>" target="_blank" class="w-9 h-9 rounded-xl flex items-center justify-center text-on-surface-variant bg-surface-container hover:bg-surface-container-high transition-colors tooltip" title="Cetak Nota">
                                    <span class="material-symbols-outlined text-[18px]">print</span>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pag['total_pages'] > 1): ?>
        <div class="p-6 border-t border-outline-variant/10 flex justify-center">
            <div class="flex gap-1 bg-surface-container-low p-1 rounded-xl shadow-sm">
                <?php for ($p=max(1,$pag['current']-2); $p<=min($pag['total_pages'],$pag['current']+2); $p++): ?>
                <a href="?tab=garansi&search=<?=urlencode($search)?>&page=<?=$p?>" class="w-10 h-10 flex items-center justify-center rounded-lg text-sm font-bold transition-colors <?= $p===$pag['current']?'bg-primary text-on-primary shadow-sm':'text-on-surface-variant hover:bg-surface-container-highest hover:text-on-surface' ?>"><?=$p?></a>
                <?php endfor; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php elseif ($tab === 'maintenance'): ?>
    <!-- ── Reminder Maintenance ── -->
    <div class="bg-surface-container-lowest rounded-3xl shadow-sm border border-outline-variant/20 overflow-hidden">
        <?php if (empty($maintenanceList)): ?>
        <div class="p-16 flex flex-col items-center justify-center text-center">
            <div class="w-20 h-20 bg-status-warning/10 text-status-warning rounded-full flex items-center justify-center mb-6">
                <span class="material-symbols-outlined text-4xl">notifications_active</span>
            </div>
            <h3 class="text-xl font-bold text-on-surface mb-2">Tidak Ada Reminder Maintenance</h3>
            <p class="text-on-surface-variant">Reminder otomatis muncul setelah <?= get_setting('maintenance_reminder_days','180') ?> hari dari batas servis.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-container-low/50 text-on-surface-variant text-xs uppercase tracking-widest border-b border-outline-variant/20">
                        <th class="px-6 py-4 font-bold">Pelanggan</th>
                        <th class="px-6 py-4 font-bold">Perangkat Terakhir</th>
                        <th class="px-6 py-4 font-bold">Servis Terakhir</th>
                        <th class="px-6 py-4 font-bold">Sudah Lewat</th>
                        <th class="px-6 py-4 font-bold text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10">
                    <?php foreach ($maintenanceList as $m): ?>
                    <?php $unit = trim(($m['device_brand']??'').' '.($m['device_model']??'')) ?: $m['device_type']; ?>
                    <tr class="hover:bg-surface-container-low/30 transition-colors">
                        <td class="px-6 py-4">
                            <div class="font-bold text-on-surface"><?= htmlspecialchars($m['name']) ?></div>
                            <div class="text-xs text-on-surface-variant"><?= htmlspecialchars($m['phone']) ?></div>
                        </td>
                        <td class="px-6 py-4 text-sm font-medium text-on-surface"><?= htmlspecialchars(truncate($unit, 25)) ?></td>
                        <td class="px-6 py-4 text-sm font-bold text-on-surface-variant"><?= formatDate($m['last_completed'] ?? '', false) ?></td>
                        <td class="px-6 py-4">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-status-warning/15 text-status-warning rounded-full text-xs font-bold shadow-sm">
                                <span class="material-symbols-outlined text-[14px]">schedule</span> <?= $m['days_ago'] ?> hari
                            </span>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex justify-center">
                            <?php if ($m['wa_link']): ?>
                                <a href="<?= htmlspecialchars($m['wa_link']) ?>" target="_blank" class="px-4 py-2 bg-[#25D366]/10 text-[#25D366] hover:bg-[#25D366]/20 rounded-xl font-bold text-xs flex items-center justify-center gap-2 transition-colors shadow-sm">
                                    <span class="material-symbols-outlined text-[16px]">chat</span>Kirim WA
                                </a>
                            <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <?php elseif ($tab === 'pengambilan'): ?>
    <!-- ── Pengambilan ── -->
    <div class="bg-surface-container-lowest rounded-3xl shadow-sm border border-outline-variant/20 overflow-hidden">
        <?php if (empty($pending)): ?>
        <div class="p-16 flex flex-col items-center justify-center text-center">
            <div class="w-20 h-20 bg-primary/10 text-primary rounded-full flex items-center justify-center mb-6">
                <span class="material-symbols-outlined text-4xl">package_2</span>
            </div>
            <h3 class="text-xl font-bold text-on-surface mb-2">Tidak Ada Barang Menunggu</h3>
            <p class="text-on-surface-variant">Belum ada barang servis selesai yang menunggu diambil pelanggan.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface-container-low/50 text-on-surface-variant text-xs uppercase tracking-widest border-b border-outline-variant/20">
                        <th class="px-6 py-4 font-bold">No. Servis</th>
                        <th class="px-6 py-4 font-bold">Pelanggan</th>
                        <th class="px-6 py-4 font-bold">Perangkat</th>
                        <th class="px-6 py-4 font-bold">Selesai</th>
                        <th class="px-6 py-4 font-bold">Total Bill</th>
                        <th class="px-6 py-4 font-bold text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10">
                    <?php foreach ($pending as $svc): ?>
                    <?php $unit = trim(($svc['device_brand']??'').' '.($svc['device_model']??'')) ?: $svc['device_type']; ?>
                    <tr class="hover:bg-surface-container-low/30 transition-colors">
                        <td class="px-6 py-4"><a href="<?= BASE_URL ?>/workshop.php?id=<?= $svc['id'] ?>" class="font-mono font-bold text-primary hover:underline"><?= htmlspecialchars($svc['service_number']) ?></a></td>
                        <td class="px-6 py-4">
                            <div class="font-bold text-on-surface"><?= htmlspecialchars($svc['customer_name']) ?></div>
                            <div class="text-xs text-on-surface-variant"><?= htmlspecialchars($svc['customer_phone']) ?></div>
                        </td>
                        <td class="px-6 py-4 text-sm font-medium text-on-surface"><?= htmlspecialchars(truncate($unit,22)) ?></td>
                        <td class="px-6 py-4 text-sm font-bold text-on-surface-variant"><?= $svc['completed_at'] ? formatDate($svc['completed_at'], false) : '—' ?></td>
                        <td class="px-6 py-4 text-sm font-black text-on-surface"><?= formatRupiah((float)$svc['total_bill']) ?></td>
                        <td class="px-6 py-4">
                            <div class="flex items-center justify-center gap-2">
                                <a href="https://wa.me/<?= formatPhoneWA($svc['customer_phone']) ?>" target="_blank" class="w-9 h-9 rounded-xl flex items-center justify-center text-[#25D366] bg-[#25D366]/10 hover:bg-[#25D366]/20 transition-colors tooltip" title="Chat WhatsApp">
                                    <span class="material-symbols-outlined text-[18px]">chat</span>
                                </a>
                                <button class="px-4 py-2 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-xs flex items-center justify-center gap-2 shadow-sm transition-all focus:ring-4 focus:ring-primary/20" onclick="markPickedUp(<?= $svc['id'] ?>, '<?= htmlspecialchars($svc['service_number']) ?>')">
                                    <span class="material-symbols-outlined text-[16px]">check_circle</span> Diambil
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<script>
const BASE_URL = '<?= BASE_URL ?>';

async function markPickedUp(id, svcNum) {
    confirmAction(`Tandai servis ${svcNum} sudah diambil oleh pelanggan?`, async () => {
        const res = await api(`${BASE_URL}/api/services.php?action=status&id=${id}`, {
            method: 'PUT',
            body: { status: 'diambil', message: 'Barang diambil oleh pelanggan' }
        });
        if (res.success) {
            toast.success('Servis ditandai sudah diambil');
            if (res.data?.wa_link) {
                setTimeout(() => {
                    if (confirm('Kirim notifikasi WA ke pelanggan?')) {
                        window.open(res.data.wa_link, '_blank');
                    }
                }, 800);
            }
            setTimeout(() => location.reload(), 1200);
        } else {
            toast.error(res.message);
        }
    }, { title: 'Konfirmasi Pengambilan', confirmText: 'Ya, Sudah Diambil' });
}
</script>

<?php include BASE_PATH . '/templates/footer.php'; ?>
