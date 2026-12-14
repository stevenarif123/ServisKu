<?php
/**
 * ServisKu - Template Sidebar (Tailwind Redesign)
 */
require_once BASE_PATH . '/includes/auth.php';
$user     = currentUser();
$role     = currentRole();
$initials = implode('', array_map(fn($w) => strtoupper($w[0]), array_slice(explode(' ', $user['full_name'] ?? 'U'), 0, 2)));

// Update icons to use Material Symbols based on the mockups
$navItems = [
    [
        'section' => 'Utama',
        'items'   => [
            ['id'=>'dashboard',    'label'=>'Beranda',     'icon'=>'dashboard',   'href'=>'/index.php',        'roles'=>['admin','kasir','teknisi']],
            ['id'=>'input-servis', 'label'=>'Terima Servis', 'icon'=>'add_box',     'href'=>'/input-servis.php', 'roles'=>['admin','kasir']],
            ['id'=>'upload-foto',  'label'=>'Unggah foto','icon'=>'add_a_photo', 'href'=>'/upload-foto.php',  'roles'=>['admin','kasir','teknisi']],
            ['id'=>'workshop',     'label'=>'Workshop',      'icon'=>'view_kanban', 'href'=>'/workshop.php',     'roles'=>['admin','kasir','teknisi']],
        ],
    ],
    [
        'section' => 'Data',
        'items'   => [
            ['id'=>'pelanggan',  'label'=>'Pelanggan',  'icon'=>'group',       'href'=>'/pelanggan.php',  'roles'=>['admin','kasir']],
            ['id'=>'inventory',  'label'=>'Persediaan',  'icon'=>'inventory_2', 'href'=>'/inventory.php',  'roles'=>['admin','kasir','teknisi'],
             'badge' => $lowStockCount > 0 ? $lowStockCount : null],
            ['id'=>'supplier',   'label'=>'Pemasok &amp; PO', 'icon'=>'local_shipping', 'href'=>'/supplier.php', 'roles'=>['admin','kasir']],
        ],
    ],
    [
        'section' => 'Keuangan',
        'items'   => [
            ['id'=>'kasir',        'label'=>'Kasir Servis',  'icon'=>'payments',            'href'=>'/kasir.php',        'roles'=>['admin','kasir']],
            ['id'=>'kasir-retail', 'label'=>'Kasir eceran',  'icon'=>'point_of_sale',       'href'=>'/kasir-retail.php', 'roles'=>['admin','kasir']],
            ['id'=>'giliran',      'label'=>'Giliran kas', 'icon'=>'point_of_sale', 'href'=>'/giliran.php', 'roles'=>['admin','kasir']],
            ['id'=>'koreksi',      'label'=>'Retur dan DP',  'icon'=>'assignment_return',   'href'=>'/koreksi.php',      'roles'=>['admin','kasir']],
            ['id'=>'upload-bukti-bayar', 'label'=>'Bukti pembayaran', 'icon'=>'add_photo_alternate', 'href'=>'/upload-bukti-bayar.php', 'roles'=>['admin','kasir']],
            ['id'=>'laporan',      'label'=>'Laporan',       'icon'=>'insights',            'href'=>'/laporan.php',      'roles'=>['admin','kasir']],
            ['id'=>'pengaturan-promo', 'label'=>'Promo & Diskon', 'icon'=>'local_offer', 'href'=>'/pengaturan-promo.php', 'roles'=>['admin']],
        ],
    ],
    [
        'section' => 'Purnajual',
        'items'   => [
            ['id'=>'antrean-wa', 'label'=>'Antrean WA', 'icon'=>'forum', 'href'=>'/antrean-wa.php', 'roles'=>['admin','kasir']],
            ['id'=>'garansi', 'label'=>'Garansi & CRM', 'icon'=>'verified',    'href'=>'/garansi.php', 'roles'=>['admin','kasir','teknisi']],
        ],
    ],
    [
        'section' => 'Sistem',
        'items'   => [
            ['id'=>'whatsapp-admin', 'label'=>'WhatsApp Gateway', 'icon'=>'chat', 'href'=>'/whatsapp-admin.php', 'roles'=>['admin']],
            ['id'=>'pengaturan', 'label'=>'Pengaturan', 'icon'=>'settings',    'href'=>'/pengaturan.php', 'roles'=>['admin'],
             'badge' => $abandonedCount > 0 ? $abandonedCount : null],
            ['id'=>'audit-log',  'label'=>'Log aktivitas',  'icon'=>'receipt_long','href'=>'/audit-log.php',  'roles'=>['admin']],
        ],
    ],
];

// Urutan sidebar disesuaikan per role agar menu utama tiap role lebih cepat diakses.
$sectionOrderByRole = [
    'default' => ['Utama', 'Data', 'Keuangan', 'Purnajual', 'Sistem'],
    'admin'   => ['Utama', 'Data', 'Keuangan', 'Purnajual', 'Sistem'],
    'kasir'   => ['Keuangan', 'Utama', 'Data', 'Purnajual', 'Sistem'],
    'teknisi' => ['Utama', 'Data', 'Purnajual', 'Keuangan', 'Sistem'],
];

$itemOrderByRole = [
    'admin' => [
        'Utama'       => ['dashboard', 'input-servis', 'workshop', 'upload-foto'],
        'Data'        => ['pelanggan', 'inventory'],
        'Keuangan'    => ['kasir', 'upload-bukti-bayar', 'laporan', 'pengaturan-promo'],
        'Purnajual' => ['garansi'],
        'Sistem'      => ['whatsapp-admin', 'pengaturan', 'audit-log'],
    ],
    'kasir' => [
        'Keuangan'    => ['kasir', 'upload-bukti-bayar', 'laporan'],
        'Utama'       => ['input-servis', 'workshop', 'dashboard', 'upload-foto'],
        'Data'        => ['pelanggan', 'inventory'],
        'Purnajual' => ['garansi'],
    ],
    'teknisi' => [
        'Utama'       => ['workshop', 'upload-foto', 'dashboard', 'input-servis'],
        'Data'        => ['inventory', 'pelanggan'],
        'Purnajual' => ['garansi'],
    ],
];

$selectedSectionOrder = $sectionOrderByRole[$role] ?? $sectionOrderByRole['default'];
$selectedItemOrder = $itemOrderByRole[$role] ?? [];

$priorityIndex = static function (array $order, string $value): int {
    $index = array_search($value, $order, true);
    return $index === false ? PHP_INT_MAX : (int) $index;
};

usort($navItems, static function (array $a, array $b) use ($selectedSectionOrder, $priorityIndex): int {
    return $priorityIndex($selectedSectionOrder, (string) $a['section'])
        <=> $priorityIndex($selectedSectionOrder, (string) $b['section']);
});

foreach ($navItems as &$section) {
    $sectionName = (string) ($section['section'] ?? '');
    $itemOrder = $selectedItemOrder[$sectionName] ?? [];
    if (empty($itemOrder)) {
        continue;
    }
    usort($section['items'], static function (array $a, array $b) use ($itemOrder, $priorityIndex): int {
        return $priorityIndex($itemOrder, (string) $a['id'])
            <=> $priorityIndex($itemOrder, (string) $b['id']);
    });
}
unset($section);
$quick = match ($role) {
    'teknisi'=>['dashboard'=>'Tugas saya','workshop'=>'Workshop','upload-foto'=>'Foto','inventory'=>'Stok'],
    'kasir'=>['dashboard'=>'Loket','workshop'=>'Workshop','kasir'=>'Kasir','kasir-retail'=>'Eceran','giliran'=>'Giliran'],
    default=>['dashboard'=>'Tinjauan','workshop'=>'Workshop','kasir'=>'Kasir','inventory'=>'Stok','laporan'=>'Laporan'],
};
$byId = [];
foreach ($navItems as $section) foreach ($section['items'] as $item) {
    if (in_array($role,$item['roles'],true)) $byId[$item['id']] = $item;
}
$shortcuts = match ($role) {
    'teknisi'=>['dashboard'=>'Tugas','upload-foto'=>'Foto','inventory'=>'Stok'],
    'kasir'=>['dashboard'=>'Loket','input-servis'=>'Terima','kasir'=>'Kasir'],
    default=>['dashboard'=>'Tinjauan','giliran'=>'Kas','laporan'=>'Laporan'],
};
$activePage = match (basename($_SERVER['SCRIPT_NAME'])) {
    'kasir-retail.php'=>'kasir-retail', 'audit-log.php'=>'audit-log', 'whatsapp-inbox.php'=>'antrean-wa',
    default=>$activePage,
};
$brand = '<svg viewBox="0 0 36 36" class="sk-mark" aria-hidden="true"><rect width="36" height="36" fill="#184fbc" rx="10"/><path d="M24 9h-8l-5 5 4 4h6l4 4-5 5h-8" stroke="white" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round" fill="none"/><circle cx="25" cy="9" r="2.4" fill="#7ce7cc"/></svg>';
?>
<div class="sk-shade" hidden onclick="closeSidebar()"></div>
<aside id="sidebar" class="sk-drawer" aria-label="Menu aplikasi" inert>
    <div class="sk-top"><b><?=$brand?> ServisKu</b>
        <button id="close-sidebar" aria-label="Tutup menu" onclick="closeSidebar()"><span class="material-symbols-outlined">close</span></button>
    </div>
    <label class="sk-menu-filter"><span class="material-symbols-outlined">search</span><input type="search" placeholder="Cari menu" aria-label="Cari menu"></label>
    <nav aria-label="Semua menu">
        <?php foreach ($navItems as $section):
            $visibleItems = array_filter($section['items'], fn($item)=>isset($byId[$item['id']]));
            if (!$visibleItems) continue; ?>
            <section><h2><?=htmlspecialchars($section['section'])?></h2>
            <?php foreach ($visibleItems as $item): ?>
                <a href="<?= BASE_URL . $item['href'] ?>" <?=$activePage===$item['id']?'aria-current="page"':''?> id="nav-<?= $item['id'] ?>">
                    <span class="material-symbols-outlined"><?= $item['icon'] ?></span>
                    <span><?=$item['label']?></span>
                    <?php if (!empty($item['badge'])): ?><b><?=(int)$item['badge']?></b><?php endif; ?>
                </a>
            <?php endforeach; ?></section>
        <?php endforeach; ?>
        <p id="menu-none" hidden>Tidak ada menu yang cocok.</p>
    </nav>
    <div class="sk-user"><div><b><?=htmlspecialchars($user['full_name']??'Petugas')?></b><small><?=getRoleLabel($role)?></small></div>
        <a href="<?= BASE_URL ?>/api/auth.php?action=logout" onclick="return confirm('Yakin ingin keluar?')"><span class="material-symbols-outlined">logout</span>Keluar</a>
    </div>
</aside>
<main class="sk-main">
<header class="sk-bar">
    <div class="sk-wrap">
        <div class="sk-start">
            <button id="open-sidebar" aria-controls="sidebar" aria-label="Buka menu" aria-expanded="false" onclick="toggleSidebar()">
                <span class="material-symbols-outlined">menu</span><span>Menu</span>
            </button>
            <a class="sk-logo" href="<?=BASE_URL?>/index.php"><?=$brand?><span>Servis<em>Ku</em></span></a>
        </div>
        <nav class="sk-quick" aria-label="Menu utama">
            <?php foreach ($quick as $id=>$label): if (!isset($byId[$id])) continue; ?>
            <a href="<?=BASE_URL.$byId[$id]['href']?>" <?=$id===$activePage?'aria-current="page"':''?>><?=$label?></a>
            <?php endforeach; ?>
        </nav>
        <div class="sk-tools">
            <!-- WA Gateway Status Indicator -->
            <?php if ($waGatewayEnabled && isAdmin()): ?>
            <a href="<?= BASE_URL ?>/whatsapp-admin.php" id="wa-status-indicator" class="flex items-center gap-1.5 px-2 py-1 rounded-full hover:bg-surface-container transition-colors" title="WhatsApp: Memeriksa...">
                <span class="wa-dot wa-dot--disconnected" id="wa-status-dot"></span>
                <span class="hidden md:inline text-[0.7rem] text-on-surface-variant" id="wa-status-label">WA</span>
            </a>
            <?php endif; ?>

            <!-- User Internal Notifications Bell -->
            <?php if ($userNotifCount > 0): ?>
            <button onclick="toggleUserNotifications()" class="relative w-10 h-10 rounded-full flex items-center justify-center hover:bg-surface-container transition-colors text-on-surface-variant" title="Notifikasi Anda" aria-label="Notifikasi Anda">
                <span class="material-symbols-outlined">mail</span>
                <span class="absolute top-1.5 right-1.5 min-w-[18px] h-[18px] bg-primary text-on-primary text-[0.6rem] font-bold rounded-full flex items-center justify-center px-1"><?= $userNotifCount > 9 ? '9+' : $userNotifCount ?></span>
            </button>
            <?php else: ?>
            <button onclick="toggleUserNotifications()" class="relative w-10 h-10 rounded-full flex items-center justify-center hover:bg-surface-container transition-colors text-on-surface-variant" title="Notifikasi Anda" aria-label="Notifikasi Anda">
                <span class="material-symbols-outlined">mail</span>
            </button>
            <?php endif; ?>
            <!-- User Notifications Dropdown -->
            <div id="user-notif-menu" class="hidden absolute top-full right-0 mt-2 w-80 bg-surface-container-lowest border border-surface-container shadow-lg rounded-xl overflow-hidden z-50">
                <div class="p-3 border-b border-surface-container bg-surface-container-low/50 flex justify-between items-center">
                    <span class="font-semibold text-sm">Notifikasi</span>
                    <button onclick="markAllNotificationsRead()" class="text-xs text-primary hover:underline">Tandai semua dibaca</button>
                </div>
                <div id="user-notif-list" class="max-h-72 overflow-y-auto">
                    <div class="p-4 text-center text-xs text-on-surface-variant">Memuat...</div>
                </div>
            </div>

            <?php if ($lowStockCount > 0 || (isAdmin() && $abandonedCount > 0)): ?>
            <!-- System Notifications -->
            <button aria-label="Notifikasi toko" onclick="document.getElementById('notif-menu').classList.toggle('hidden')" class="relative w-10 h-10 rounded-full flex items-center justify-center hover:bg-surface-container transition-colors text-on-surface-variant">
                <span class="material-symbols-outlined" data-icon="notifications">notifications</span>
                <span class="absolute top-2 right-2 w-2 h-2 bg-error rounded-full border border-surface"></span>
            </button>
            <!-- Dropdown Menu Notifications -->
            <div id="notif-menu" class="hidden absolute top-full right-0 mt-2 w-72 bg-surface-container-lowest border border-surface-container shadow-lg rounded-xl overflow-hidden z-50">
                <div class="p-3 border-b border-surface-container bg-surface-container-low/50 font-semibold text-sm">
                    Notifikasi
                </div>
                <div class="max-h-64 overflow-y-auto">
                    <?php if ($lowStockCount > 0): ?>
                    <a href="<?= BASE_URL ?>/inventory.php?filter=low_stock" class="block p-3 hover:bg-surface-container-lowest/50 transition-colors border-b border-surface-container-low">
                        <div class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-warning">warning</span>
                            <div>
                                <p class="text-sm font-medium text-on-surface">Stok Menipis</p>
                                <p class="text-xs text-on-surface-variant"><?= $lowStockCount ?> part stoknya kurang dari batas minimal.</p>
                            </div>
                        </div>
                    </a>
                    <?php endif; ?>
                    <?php if (isAdmin() && $abandonedCount > 0): ?>
                    <a href="<?= BASE_URL ?>/pengaturan.php?tab=abandoned" class="block p-3 hover:bg-surface-container-lowest/50 transition-colors">
                        <div class="flex items-start gap-3">
                            <span class="material-symbols-outlined text-error">inventory_2</span>
                            <div>
                                <p class="text-sm font-medium text-on-surface">Barang Tertinggal</p>
                                <p class="text-xs text-on-surface-variant"><?= $abandonedCount ?> barang belum diambil lebih dari 90 hari.</p>
                            </div>
                        </div>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- User Avatar & Info -->
            <div class="sk-identity">
                <span class="text-sm font-bold text-on-surface leading-tight"><?= htmlspecialchars($user['full_name'] ?? 'User') ?></span>
                <span class="text-[0.7rem] font-medium text-on-surface-variant uppercase tracking-wider"><?= getRoleLabel($role) ?></span>
            </div>
            <div class="h-9 w-9 rounded-full bg-primary flex items-center justify-center text-on-primary font-bold shadow-inner flex-shrink-0">
                <?= htmlspecialchars($initials) ?>
            </div>
        </div>
    </div>
</header>

<script>
// ── User Notifications ────────────────────────────────────────────────────────
let userNotifOpen = false;

function toggleUserNotifications() {
    const menu = document.getElementById('user-notif-menu');
    userNotifOpen = !userNotifOpen;
    menu.classList.toggle('hidden', !userNotifOpen);
    if (userNotifOpen) loadUserNotifications();
}

async function loadUserNotifications() {
    const list = document.getElementById('user-notif-list');
    const res = await api(`${BASE_URL}/api/notifications.php`, { params: { limit: 15 } });
    if (!res.success || !res.data?.length) {
        list.innerHTML = '<div class="p-4 text-center text-xs text-on-surface-variant">Tidak ada notifikasi</div>';
        return;
    }
    list.innerHTML = res.data.map(n => `
        <div class="p-3 border-b border-surface-container-low last:border-0 ${n.is_read ? 'opacity-60' : ''} hover:bg-surface-container-low/50 transition-colors cursor-pointer"
             onclick="handleNotifClick(${n.id}, '${escHtml(n.link || '')}')">
            <div class="flex items-start gap-2">
                <span class="material-symbols-outlined text-[16px] mt-0.5 ${n.is_read ? 'text-outline' : 'text-primary'}">${getNotifIcon(n.type)}</span>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-on-surface truncate">${escHtml(n.title)}</p>
                    ${n.message ? `<p class="text-xs text-on-surface-variant mt-0.5 line-clamp-2">${escHtml(n.message)}</p>` : ''}
                    <p class="text-[0.65rem] text-outline mt-1">${formatRelativeTime(n.created_at)}</p>
                </div>
                ${!n.is_read ? '<span class="w-2 h-2 bg-primary rounded-full flex-shrink-0 mt-1.5"></span>' : ''}
            </div>
        </div>
    `).join('');
}

async function handleNotifClick(id, link) {
    await api(`${BASE_URL}/api/notifications.php?action=read&id=${id}`, { method: 'POST' });
    if (link) window.location.href = link;
    else loadUserNotifications();
}

async function markAllNotificationsRead() {
    await api(`${BASE_URL}/api/notifications.php?action=read_all`, { method: 'POST' });
    loadUserNotifications();
    // Update badge
    const badge = document.querySelector('[title="Notifikasi Anda"] span.absolute');
    if (badge) badge.remove();
}

function getNotifIcon(type) {
    const map = {
        service_assigned: 'assignment_ind',
        service_completed: 'check_circle',
        low_stock: 'warning',
        info: 'info',
        payment: 'payments',
    };
    return map[type] || 'notifications';
}

function formatRelativeTime(dateStr) {
    if (!dateStr) return '';
    const diff = (Date.now() - new Date(dateStr.replace(' ', 'T')).getTime()) / 1000;
    if (diff < 60) return 'Baru saja';
    if (diff < 3600) return Math.floor(diff / 60) + ' menit lalu';
    if (diff < 86400) return Math.floor(diff / 3600) + ' jam lalu';
    if (diff < 604800) return Math.floor(diff / 86400) + ' hari lalu';
    return dateStr.split(' ')[0];
}

// Close dropdowns on outside click
document.addEventListener('click', (e) => {
    if (!e.target.closest('#user-notif-menu') && !e.target.closest('[title="Notifikasi Anda"]')) {
        document.getElementById('user-notif-menu')?.classList.add('hidden');
        userNotifOpen = false;
    }
    if (!e.target.closest('#notif-menu') && !e.target.closest('[data-icon="notifications"]')) {
        document.getElementById('notif-menu')?.classList.add('hidden');
    }
});

// ── WA Gateway Status Polling ─────────────────────────────────────────────────
if (document.getElementById('wa-status-indicator')) {
    const waStatusMap = {
        connected:     { dotClass: 'wa-dot--connected',     label: 'WA', title: 'WhatsApp: Terhubung' },
        reconnecting:  { dotClass: 'wa-dot--reconnecting',  label: 'WA', title: 'WhatsApp: Menghubungkan ulang...' },
        authenticating:{ dotClass: 'wa-dot--reconnecting',  label: 'WA', title: 'WhatsApp: Autentikasi...' },
        qr_pending:    { dotClass: 'wa-dot--disconnected',  label: 'WA', title: 'WhatsApp: Menunggu scan QR' },
        disconnected:  { dotClass: 'wa-dot--disconnected',  label: 'WA', title: 'WhatsApp: Terputus' },
        banned:        { dotClass: 'wa-dot--banned',        label: 'WA', title: 'WhatsApp: Akun dibanned' },
    };

    async function pollWaStatus() {
        try {
            const res = await fetch(`${BASE_URL}/api/wa-status.php`, { credentials: 'same-origin' });
            if (!res.ok) return;
            const json = await res.json();
            const state = json?.data?.state || 'disconnected';
            const info = waStatusMap[state] || waStatusMap.disconnected;

            const dot = document.getElementById('wa-status-dot');
            const label = document.getElementById('wa-status-label');
            const indicator = document.getElementById('wa-status-indicator');

            if (dot) {
                dot.className = 'wa-dot ' + info.dotClass;
            }
            if (label) {
                label.textContent = info.label;
            }
            if (indicator) {
                indicator.title = info.title;
            }
        } catch (e) {
            // Silently ignore network errors
        }
    }

    // Initial poll and then every 10 seconds
    pollWaStatus();
    setInterval(pollWaStatus, 10000);
}
</script>
