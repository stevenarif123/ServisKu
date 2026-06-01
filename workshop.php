<?php
// =============================================================================
// ServisKu - Workshop Page (Kanban Board)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireAuth();

$pageTitle  = 'Workshop';
$activePage = 'workshop';

$statusGroups = [
    'antrian'       => ['label' => 'Antrian',        'icon' => '📋', 'color' => 'var(--status-warning)'],
    'dicek'         => ['label' => 'Sedang Dicek',   'icon' => '🔍', 'color' => 'var(--status-info)'],
    'menunggu_part' => ['label' => 'Menunggu Part',  'icon' => '⏳', 'color' => 'var(--text-muted)'],
    'dikerjakan'    => ['label' => 'Dikerjakan',     'icon' => '🔧', 'color' => 'var(--accent-primary)'],
    'selesai'       => ['label' => 'Selesai',        'icon' => '✅', 'color' => 'var(--status-success)'],
    'siap_diambil'  => ['label' => 'Siap Diambil',   'icon' => '📦', 'color' => 'var(--status-success)'],
];

// Data servis per status (exclude yang sudah diambil/dibatalkan)
$allServices = db_query(
    "SELECT s.id, s.service_number, s.device_type, s.device_brand, s.device_model,
            s.status, s.priority, s.total_bill, s.created_at, s.complaint,
            s.technician_id, s.photos,
            c.name AS customer_name, c.phone AS customer_phone,
            u.full_name AS technician_name,
            (SELECT COUNT(*) FROM service_details WHERE service_id = s.id) AS parts_count
     FROM services s
     JOIN customers c ON c.id = s.customer_id
     LEFT JOIN users u ON u.id = s.technician_id
     WHERE s.status NOT IN ('diambil','batal')
     ORDER BY
        CASE s.priority WHEN 'urgent' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END,
        s.created_at ASC"
);

// Group berdasarkan status
$grouped = [];
foreach ($statusGroups as $st => $_) {
    $grouped[$st] = [];
}
foreach ($allServices as $svc) {
    if (isset($grouped[$svc['status']])) {
        $grouped[$svc['status']][] = $svc;
    }
}

// Daftar teknisi untuk assign
$technicians = db_query("SELECT id, full_name FROM users WHERE role = 'teknisi' AND is_active = 1 ORDER BY full_name");

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>



<div class="flex flex-col h-[calc(100vh-64px)] w-full max-w-full overflow-hidden">
    <!-- Page Header -->
    <div class="px-4 md:px-8 py-6 flex-shrink-0 border-b border-surface-container-low mb-2 md:mb-4 bg-surface-container-lowest">
        <div class="flex flex-col md:flex-row md:justify-between md:items-end gap-4">
            <div>
                <h2 class="text-2xl font-bold tracking-tight text-on-surface flex items-center gap-2"><span class="material-symbols-outlined text-primary text-3xl">view_kanban</span> Workshop Kanban</h2>
                <p class="text-on-surface-variant text-sm mt-1">
                    <?= count($allServices) ?> servis aktif
                    <?php $urgentCount = count(array_filter($allServices, fn($s) => $s['priority'] === 'urgent')); ?>
                    <?php if ($urgentCount): ?>
                        · <span class="text-error font-semibold">🔴 <?= $urgentCount ?> urgent</span>
                    <?php endif; ?>
                </p>
            </div>
            <div class="flex gap-3 items-center">
                <div class="bg-surface-container-low px-4 py-2 rounded-xl flex items-center gap-3 border border-outline-variant/20 shadow-sm hidden md:flex min-w-[250px]">
                    <span class="material-symbols-outlined text-on-surface-variant text-sm">search</span>
                    <input type="text" id="kanban-search" placeholder="Cari tugas..." onkeyup="if(typeof filterKanban === 'function') filterKanban(this.value);" oninput="if(typeof filterKanban === 'function') filterKanban(this.value);" class="bg-transparent border-none focus:ring-0 text-sm w-full placeholder-on-surface-variant/50 p-0 text-on-surface outline-none">
                </div>
                <a href="<?= BASE_URL ?>/input-servis.php" class="px-6 py-2 rounded-xl text-sm font-semibold bg-primary text-on-primary shadow-sm hover:opacity-90 transition-all text-center flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-[18px]">add</span> Entri Baru
                </a>
            </div>
        </div>
        <!-- Mobile Search -->
        <div class="mt-4 bg-surface-container-low px-4 py-2 rounded-xl flex items-center gap-3 border border-outline-variant/20 shadow-sm md:hidden">
            <span class="material-symbols-outlined text-on-surface-variant text-sm">search</span>
            <input type="text" placeholder="Cari tugas..." onkeyup="if(typeof filterKanban === 'function') filterKanban(this.value);" oninput="if(typeof filterKanban === 'function') filterKanban(this.value);" class="bg-transparent border-none focus:ring-0 text-sm w-full placeholder-on-surface-variant/50 p-0 outline-none" id="kanban-search-mobile">
        </div>
    </div>

    <!-- Kanban Board Surface -->
    <div class="flex-1 pb-6 min-h-0 select-none overflow-x-auto overflow-y-hidden kanban-scroll-container" id="kanban-board">
        <div class="flex gap-4 md:gap-6 h-full w-max min-w-max pb-4 items-stretch kanban-scroll-track">
            <?php foreach ($statusGroups as $status => $info): ?>
            <?php $col_svcs = $grouped[$status] ?? []; ?>
            
            <!-- Column -->
            <div class="w-[280px] md:w-80 shrink-0 flex flex-col gap-3 h-full bg-surface-container-low/50 rounded-2xl border border-transparent transition-all kanban-col" id="col-<?= $status ?>" data-status="<?= $status ?>">
                <div class="flex items-center justify-between px-3 pt-3">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-on-surface-variant"><?= $info['label'] ?></span>
                        <span class="bg-surface-container-highest text-on-surface px-2 py-0.5 rounded-full text-[10px] font-bold col-count" id="count-<?= $status ?>"><?= count($col_svcs) ?></span>
                    </div>
                </div>
                
                <div class="bg-surface-container-low/80 rounded-xl p-3 flex-1 overflow-y-auto space-y-3 kanban-body items-start text-left <?= empty($col_svcs) ? 'empty' : '' ?>" id="body-<?= $status ?>" style="border-top:3px solid <?= $info['color'] ?>; box-shadow: inset 0 2px 4px 0 rgba(0,0,0,0.02)">
                    <?php if (empty($col_svcs)): ?>
                        <div class="flex items-center justify-center py-8 text-on-surface-variant text-xs font-semibold opacity-60 empty-indicator">Kosong</div>
                    <?php else: ?>
                        <?php foreach ($col_svcs as $svc): ?>
                        <?php
                            $unit = trim(($svc['device_brand'] ?? '') . ' ' . ($svc['device_model'] ?? ''));
                            if (empty($unit)) $unit = ucfirst($svc['device_type']);
                            $daysOld  = daysDiff($svc['created_at']);
                            $isUrgent = $svc['priority'] === 'urgent';
                            $isOld    = $daysOld > 7;

                            $photoList = [];
                            if (!empty($svc['photos'])) {
                                $decodedPhotos = json_decode($svc['photos'], true);
                                if (is_array($decodedPhotos)) {
                                    $photoList = array_values(array_filter($decodedPhotos, fn($p) => is_string($p) && trim($p) !== ''));
                                }
                            }
                            $hasPhoto = count($photoList) > 0;
                            
                            $priorityClass = $isUrgent ? 'bg-error-container text-on-error-container' : 'bg-tertiary-container text-on-tertiary-container text-opacity-80';
                            $priorityLabel = strtoupper($svc['priority']);
                            $borderStyle = $isUrgent ? 'border-l-4 border-error/80' : ($status == 'menunggu_part' ? 'border-l-4 border-warning/80' : ($status == 'dikerjakan' ? 'border-2 border-primary/50' : 'border border-outline-variant/10'));
                        ?>
                        
                        <!-- Card -->
                        <div class="bg-surface-container-lowest p-3.5 rounded-xl shadow-sm hover:shadow-md transition-all cursor-grab kanban-card active:cursor-grabbing <?= $borderStyle ?>"
                             data-id="<?= $svc['id'] ?>"
                             data-status="<?= $svc['status'] ?>"
                             onclick="loadServiceDetail(<?= $svc['id'] ?>)">
                            
                            <div class="flex justify-between items-start mb-2">
                                <span class="<?= $priorityClass ?> text-[9px] px-2 py-0.5 rounded font-bold tracking-wider"><?= $priorityLabel ?></span>
                                <span class="text-[10px] text-on-surface-variant font-mono font-bold tracking-tight">#<?= htmlspecialchars($svc['service_number']) ?></span>
                            </div>
                            
                            <h4 class="font-bold text-on-surface text-sm truncate" title="<?= htmlspecialchars($unit) ?>"><?= htmlspecialchars(truncate($unit, 28)) ?></h4>
                            <p class="text-xs text-on-surface-variant font-medium mt-0.5 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">person</span> <?= htmlspecialchars(truncate($svc['customer_name'], 20)) ?></p>
                            <p class="text-[11px] text-on-surface-variant mt-2 line-clamp-2 leading-relaxed opacity-90"><?= htmlspecialchars($svc['complaint']) ?></p>

                            <div class="mt-3 flex items-center justify-between pt-3 border-t border-surface-container-highest/60">
                                <div class="flex items-center gap-1.5">
                                    <?php if ($svc['technician_name']): ?>
                                        <div class="w-5 h-5 rounded bg-primary-container flex items-center justify-center text-on-primary-container text-[10px] font-bold">
                                            <?= substr(htmlspecialchars($svc['technician_name']), 0, 1) ?>
                                        </div>
                                        <span class="text-[10px] font-bold text-on-surface"><?= htmlspecialchars(explode(' ', $svc['technician_name'])[0]) ?></span>
                                    <?php else: ?>
                                        <div class="w-5 h-5 rounded bg-surface-container-high flex items-center justify-center border border-outline-variant/20">
                                            <span class="material-symbols-outlined text-[12px] text-on-surface-variant">person_off</span>
                                        </div>
                                        <span class="text-[10px] text-on-surface-variant font-medium">Unassigned</span>
                                    <?php endif; ?>
                                </div>
                                <div class="flex items-center gap-2">
                                    <?php if (!$hasPhoto): ?>
                                        <span class="text-[10px] font-bold text-status-warning flex items-center gap-0.5 bg-status-warning-bg px-1 py-0.5 rounded" title="Belum ada foto kondisi fisik">
                                            <span class="material-symbols-outlined text-[10px]">photo_camera</span>Belum Foto
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($svc['parts_count'] > 0): ?>
                                        <span class="text-[10px] font-bold text-primary flex items-center gap-0.5 bg-primary/10 px-1 py-0.5 rounded"><span class="material-symbols-outlined text-[10px]">inventory_2</span><?= $svc['parts_count'] ?></span>
                                    <?php endif; ?>
                                    <span class="text-[10px] text-on-surface-variant font-medium flex items-center gap-0.5" title="Hari Pengerjaan"><span class="material-symbols-outlined text-[12px] <?= $isOld ? 'text-error' : '' ?>">schedule</span><?= $daysOld === 0 ? 'Hari ini' : $daysOld . 'h' ?></span>
                                </div>
                            </div>
                        </div>

                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Detail Panel (Right Sidebar) -->
<div class="fixed inset-y-0 right-0 z-40 w-full sm:w-[400px] md:w-[480px] bg-surface-container-lowest border-l border-outline-variant/20 shadow-2xl transform translate-x-full transition-transform duration-300 flex flex-col pt-16 md:pt-0" id="detail-panel">
    
    <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/30 backdrop-blur-md sticky top-0 z-10">
        <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
            <span class="material-symbols-outlined text-primary bg-primary/10 rounded-lg p-1.5" style="font-size:20px;">info</span> 
            Detail Servis
        </h3>
        <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeDetailPanel()">
            <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
    </div>

    <div class="flex-1 overflow-y-auto p-0" id="detail-content">
        <div class="p-16 flex flex-col items-center justify-center h-full text-center">
            <div class="w-20 h-20 bg-surface-container-high text-on-surface-variant rounded-full flex items-center justify-center mb-6">
                <span class="material-symbols-outlined text-4xl">touch_app</span>
            </div>
            <h3 class="text-xl font-bold text-on-surface mb-2">Pilih Kartu Servis</h3>
            <p class="text-on-surface-variant text-sm">Klik salah satu kartu servis di papan kanban untuk melihat detailnya di sini.</p>
        </div>
    </div>
</div>

<!-- Modal Tambah Part -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none modal-backdrop" id="modal-add-part">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-md overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-add-part-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary border-2 border-primary/20 rounded-full p-1" style="font-size:18px;">extension</span> 
                <span>Tambah Spare Part</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-add-part')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-5">
            <input type="hidden" id="modal-add-part-service-id">
            <input type="hidden" id="selected-part-id">

            <div class="relative">
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Cari Spare Part <span class="text-error">*</span></label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant text-[18px]">search</span>
                    <input type="text" id="part-search-input" class="w-full pl-10 pr-4 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none"
                           placeholder="Ketik nama part..." autocomplete="off"
                           oninput="searchParts(this.value)">
                </div>
                <!-- Dropdown rendered by JS: #part-search-results -->
                <div id="part-search-results" class="hidden absolute top-full left-0 right-0 max-h-48 overflow-y-auto mt-1 bg-surface-container-lowest border border-outline-variant/30 rounded-xl shadow-lg z-50"></div>
                
                <div class="text-[11px] font-bold text-primary mt-2 flex items-center gap-1" id="selected-part-name">
                    <span class="material-symbols-outlined text-[14px]">info</span> — Belum dipilih —
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Jumlah <span class="text-error">*</span></label>
                    <input type="number" id="part-qty" class="w-full px-4 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm font-bold transition-all outline-none" value="1" min="1">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Harga Jual (Rp)</label>
                    <input type="text" id="part-sell-price" class="w-full px-4 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold text-right text-primary" data-rupiah placeholder="0">
                </div>
            </div>

            <div class="hidden" id="sn-field">
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Serial Number Part</label>
                <input type="text" id="part-sn" class="w-full px-4 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm font-mono transition-all outline-none" placeholder="SN part yang dipasang">
            </div>
        </div>
        <div class="p-5 border-t border-outline-variant/20 bg-surface-container-low flex justify-end gap-3">
            <button class="px-6 py-2.5 rounded-xl text-on-surface shadow-sm bg-surface-container-lowest hover:bg-surface-container font-bold text-sm transition-colors border border-outline-variant/30" onclick="closeModal('modal-add-part')">Batal</button>
            <button class="px-6 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all" onclick="submitAddPart()" id="btn-add-part">Tambahkan</button>
        </div>
    </div>
</div>



<?php
$inlineScript = "const TECHNICIANS = " . json_encode($technicians) . ";";
$extraScripts = ['/assets/js/workshop.js'];
include BASE_PATH . '/templates/footer.php';
?>

