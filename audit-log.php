<?php
// =============================================================================
// ServisKu - Halaman Riwayat aktivitas
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin']);

$pageTitle  = 'Riwayat aktivitas';
$activePage = 'audit';

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$search  = trim($_GET['search'] ?? '');
$action  = trim($_GET['action_filter'] ?? '');
$dateFrom= trim($_GET['from'] ?? '');
$dateTo  = trim($_GET['to']   ?? '');

$where  = [];
$params = [];

if ($search) {
    $where[]  = "(al.action LIKE ? OR al.table_name LIKE ? OR u.full_name LIKE ? OR u.username LIKE ?)";
    $params   = ["%{$search}%","%{$search}%","%{$search}%","%{$search}%"];
}
if ($action) {
    $where[]  = "al.action = ?";
    $params[] = $action;
}
if ($dateFrom) {
    $where[]  = "date(al.created_at) >= ?";
    $params[] = $dateFrom;
}
if ($dateTo) {
    $where[]  = "date(al.created_at) <= ?";
    $params[] = $dateTo;
}

$whereStr = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$total    = db_one(
    "SELECT COUNT(*) as c FROM audit_logs al JOIN users u ON u.id = al.user_id {$whereStr}",
    $params
)['c'];
$pag = paginate($total, $page, $perPage);

$logs = db_query(
    "SELECT al.*, u.full_name AS user_name, u.username
     FROM audit_logs al JOIN users u ON u.id = al.user_id
     {$whereStr}
     ORDER BY al.created_at DESC
     LIMIT ? OFFSET ?",
    [...$params, $perPage, $pag['offset']]
);

// Distinct actions for filter
$actions = db_query("SELECT DISTINCT action FROM audit_logs ORDER BY action");

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="sk-section p-6 lg:p-8 min-h-[calc(100vh-64px)] space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4 mb-2">
        <div>
            <h1 class="text-3xl font-bold tracking-tight text-on-surface flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-4xl">list_alt</span>
                Riwayat aktivitas
            </h1>
            <p class="text-on-surface-variant font-medium text-sm mt-2"><?= number_format($total) ?> aktivitas tercatat. Gunakan filter untuk menelusuri perubahan.</p>
        </div>
    </div>

    <!-- Search & Filter -->
    <div class="bg-surface-container-lowest p-5 rounded-2xl border border-outline-variant/20 shadow-sm">
        <form method="GET" class="flex flex-col sm:flex-row gap-3 items-center flex-wrap">
            <div class="relative flex-1 min-w-[200px] w-full">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant text-[18px]">search</span>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari aksi, tabel, username..." class="w-full pl-10 pr-4 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none">
            </div>
            
            <div class="relative w-full sm:w-auto">
                <select aria-label="Saring tindakan" name="action_filter" class="w-full appearance-none pl-4 pr-10 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none">
                    <option value="">Semua Aksi</option>
                    <?php foreach ($actions as $a): ?>
                    <option value="<?= htmlspecialchars($a['action']) ?>" <?= $action===$a['action']?'selected':'' ?>>
                        <?= htmlspecialchars(ucfirst($a['action'])) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <span class="material-symbols-outlined absolute right-3 top-1/2 -translate-y-1/2 text-on-surface-variant text-[18px] pointer-events-none">expand_more</span>
            </div>

            <div class="flex items-center gap-2 w-full sm:w-auto">
                <input type="date" name="from" value="<?= htmlspecialchars($dateFrom) ?>" class="flex-1 sm:w-32 px-4 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" title="Dari tanggal">
                <span class="text-on-surface-variant font-bold">—</span>
                <input type="date" name="to" value="<?= htmlspecialchars($dateTo) ?>" class="flex-1 sm:w-32 px-4 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" title="Sampai tanggal">
            </div>

            <button type="submit" class="w-full sm:w-auto px-6 py-2.5 bg-primary text-on-primary rounded-xl font-bold text-sm hover:bg-primary-dim transition-colors shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)]">Filter</button>
            <?php if ($search || $action || $dateFrom || $dateTo): ?>
                <a href="?" class="w-full sm:w-auto px-6 py-2.5 bg-surface-container-highest text-on-surface rounded-xl font-bold text-sm hover:bg-outline-variant/20 transition-colors text-center border border-outline-variant/30">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-surface-container-lowest rounded-2xl shadow-sm border border-outline-variant/20 overflow-hidden">
        <?php if (empty($logs)): ?>
        <div class="p-12 text-center text-on-surface-variant">
            <span class="material-symbols-outlined text-6xl opacity-30 mb-4">gite</span>
            <h3 class="text-xl font-bold text-on-surface mb-2">Tidak ada log yang cocok</h3>
            <p class="text-sm">Silakan ubah filter pencarian Anda.</p>
        </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse whitespace-nowrap">
                <thead class="bg-surface-container-low/50 text-[10px] uppercase font-bold tracking-widest text-on-surface-variant border-b border-outline-variant/20">
                    <tr>
                        <th class="px-6 py-4 w-40">Waktu</th>
                        <th class="px-6 py-4">User</th>
                        <th class="px-6 py-4">Aksi</th>
                        <th class="px-6 py-4">Tabel / Data</th>
                        <th class="px-6 py-4">IP Address</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10 text-sm">
                    <?php foreach ($logs as $log): ?>
                    <?php
                        $actionColor = match($log['action']) {
                            'create'  => 'bg-status-success/20 text-status-success',
                            'update','payment'  => 'bg-primary/20 text-primary',
                            'delete'  => 'bg-status-danger/20 text-status-danger',
                            default   => 'bg-surface-container-highest text-on-surface-variant',
                        };
                    ?>
                    <tr class="hover:bg-primary/5 transition-colors group">
                        <td class="px-6 py-4 text-on-surface-variant text-xs font-medium">
                            <div class="flex items-center gap-1.5"><span class="material-symbols-outlined text-[14px]">schedule</span> <?= htmlspecialchars($log['created_at'] ?? '—') ?></div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="font-bold text-on-surface flex items-center gap-2">
                                <span class="material-symbols-outlined text-outline-variant text-[18px]">account_circle</span>
                                <?= htmlspecialchars($log['full_name'] ?? $log['user_name'] ?? '—') ?>
                            </div>
                            <div class="text-on-surface-variant text-xs mt-1 ml-6.5 opacity-80">@<?= htmlspecialchars($log['username'] ?? '') ?></div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-widest <?= $actionColor ?>">
                                <?= htmlspecialchars($log['action']) ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 font-mono text-xs">
                            <span class="font-bold text-on-surface"><?= htmlspecialchars($log['table_name'] ?? '') ?></span>
                            <span class="text-primary mx-1">#<?= $log['record_id'] ?></span>
                            <?php if ($log['new_data']): ?>
                            <button class="ml-2 w-6 h-6 rounded bg-surface-container-high hover:bg-primary/10 hover:text-primary flex items-center justify-center transition-colors shadow-sm border border-outline-variant/20 inline-flex align-middle" onclick="showDetail(<?= htmlspecialchars(json_encode($log)) ?>)" title="Lihat Data">
                                <span class="material-symbols-outlined text-[14px]">data_object</span>
                            </button>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-on-surface-variant text-xs font-mono opacity-70 flex items-center gap-1">
                             <span class="material-symbols-outlined text-[14px]">router</span> <?= htmlspecialchars($log['ip_address'] ?? '—') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pag['total_pages'] > 1): ?>
        <div class="p-4 border-t border-outline-variant/20 flex justify-center bg-surface-container-low/50">
            <div class="flex items-center gap-1">
                <?php if ($pag['has_prev']): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $pag['current']-1])) ?>" class="w-9 h-9 rounded-lg flex items-center justify-center hover:bg-surface-container text-on-surface-variant transition-colors"><span class="material-symbols-outlined text-[18px]">chevron_left</span></a>
                <?php else: ?>
                <span class="w-9 h-9 flex items-center justify-center text-outline-variant"><span class="material-symbols-outlined text-[18px]">chevron_left</span></span>
                <?php endif; ?>
                
                <?php for ($p=max(1,$pag['current']-2); $p<=min($pag['total_pages'],$pag['current']+2); $p++): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"
                   class="w-9 h-9 rounded-lg flex items-center justify-center text-sm font-bold transition-all <?=$p===$pag['current'] ? 'bg-primary text-on-primary' : 'hover:bg-surface-container text-on-surface'?>"><?=$p?></a>
                <?php endfor; ?>
                
                <?php if ($pag['has_next']): ?>
                <a href="?<?= http_build_query(array_merge($_GET, ['page' => $pag['current']+1])) ?>" class="w-9 h-9 rounded-lg flex items-center justify-center hover:bg-surface-container text-on-surface-variant transition-colors"><span class="material-symbols-outlined text-[18px]">chevron_right</span></a>
                <?php else: ?>
                <span class="w-9 h-9 flex items-center justify-center text-outline-variant"><span class="material-symbols-outlined text-[18px]">chevron_right</span></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Detail -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-detail">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden flex flex-col transform scale-95 transition-transform duration-300">
        <div class="p-5 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary bg-primary/10 rounded-full p-2" style="font-size:20px;">data_object</span> 
                Detail Log
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-detail')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 max-h-[70vh] overflow-y-auto bg-surface-container-lowest" id="modal-detail-body">
        </div>
    </div>
</div>
<style>
#modal-detail.open { opacity: 1; pointer-events: auto; }
#modal-detail.open > div { transform: scale(1); }
</style>

<script>
function showDetail(log) {
    const body = document.getElementById('modal-detail-body');
    let html = '<div class="space-y-4">';

    if (log.old_data) {
        let old;
        try { old = JSON.parse(log.old_data); } catch { old = log.old_data; }
        html += `<div>
            <div class="text-[10px] uppercase font-bold tracking-widest text-status-danger mb-2 flex items-center gap-1.5"><span class="material-symbols-outlined text-[16px]">history</span> Data Sebelum</div>
            <pre class="bg-surface-container p-4 rounded-xl overflow-x-auto text-xs font-mono border border-outline-variant/20 shadow-inner text-on-surface">${escHtml(JSON.stringify(old, null, 2))}</pre>
        </div>`;
    }

    if (log.new_data) {
        let nd;
        try { nd = JSON.parse(log.new_data); } catch { nd = log.new_data; }
        html += `<div>
            <div class="text-[10px] uppercase font-bold tracking-widest text-status-success mb-2 flex items-center gap-1.5 mt-2"><span class="material-symbols-outlined text-[16px]">update</span> Data Sesudah</div>
            <pre class="bg-surface-container p-4 rounded-xl overflow-x-auto text-xs font-mono border border-outline-variant/20 shadow-inner text-on-surface">${escHtml(JSON.stringify(nd, null, 2))}</pre>
        </div>`;
    }

    html += '</div>';
    body.innerHTML = html;
    openModal('modal-detail');
}
</script>

<?php include BASE_PATH . '/templates/footer.php'; ?>
