<?php
// =============================================================================
// ServisKu - Halaman Persediaan
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/stock-availability.php';

requireRole(['admin', 'kasir', 'teknisi']);

$pageTitle  = 'Inventory';
$activePage = 'inventory';

// Statistik
$totalItems     = db_one("SELECT COUNT(*) as c FROM inventory WHERE is_active = 1")['c'];
$lowStockCount  = db_one("SELECT COUNT(*) as c FROM inventory WHERE stock <= min_stock AND is_active = 1")['c'];
$totalValue     = db_one("SELECT COALESCE(SUM(stock * buy_price), 0) as v FROM inventory WHERE is_active = 1")['v'];
$outOfStock     = db_one("SELECT COUNT(*) as c FROM inventory WHERE stock = 0 AND is_active = 1")['c'];

// Filter aktif
$page       = max(1, (int) ($_GET['page'] ?? 1));
$search     = trim($_GET['search'] ?? '');
$category   = trim($_GET['category'] ?? '');
$filter     = trim($_GET['filter'] ?? '');
$perPage    = 20;

$where  = ['is_active = 1'];
$params = [];

if ($search) {
    $where[]  = "(name LIKE ? OR sku LIKE ? OR category LIKE ? OR location LIKE ? OR EXISTS (SELECT 1 FROM serial_numbers sn WHERE sn.inventory_id=i.id AND sn.serial_number LIKE ?))";
    $params   = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%", "%{$search}%"]);
}
if ($category) {
    $where[]  = "category = ?";
    $params[] = $category;
}
if ($filter === 'low_stock') {
    $where[] = "stock <= min_stock";
} elseif ($filter === 'out_of_stock') {
    $where[] = "stock = 0";
}

$whereStr = 'WHERE ' . implode(' AND ', $where);
$total    = db_one("SELECT COUNT(*) as c FROM inventory i {$whereStr}", $params)['c'];
$pag      = paginate($total, $page, $perPage);

StockAvailability::view(db());
$items = db_query(
    "SELECT i.id, name, category, sku, stock, min_stock, unit, buy_price, sell_price, location, has_serial, f.available, f.workshop, f.retail, f.installed, f.quarantine
     FROM inventory i JOIN servisku_free_stock f ON f.id=i.id {$whereStr}
     ORDER BY category ASC, name ASC
     LIMIT ? OFFSET ?",
    [...$params, $perPage, $pag['offset']]
);

// Kategori unik untuk filter
$categories = db_query(
    "SELECT DISTINCT category FROM inventory WHERE is_active = 1 AND category != '' ORDER BY category"
);

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<style>
.stock-bar {
    width: 100%;
    height: 4px;
    background: var(--border);
    border-radius: 2px;
    overflow: hidden;
    margin-top: 3px;
}
.stock-bar-fill {
    height: 100%;
    border-radius: 2px;
    transition: width 0.4s ease;
}

/* Stock adjustments inline for row */
.stock-adj {
    display: flex;
    gap: 4px;
    align-items: center;
}
.stock-adj .btn { padding: 2px 7px; font-size: 0.75rem; }
</style>

<div class="sk-section p-6 lg:p-8 space-y-8 min-h-[calc(100vh-64px)]">
    <!-- Header Section -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4">
        <div class="max-w-2xl">
            <h1 class="text-3xl font-bold tracking-tight text-on-surface flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-4xl">inventory_2</span>
                Persediaan
            </h1>
            <p class="text-on-surface-variant font-medium text-sm mt-2">
                <?= number_format($total) ?> item ditampilkan dari <?= number_format($totalItems) ?> barang aktif.
            </p>
        </div>
        <div class="flex gap-3">
            <?php if (isAdmin() || currentRole() === 'kasir'): ?>
            <button class="px-5 py-2.5 bg-gradient-to-r from-primary to-primary-dim text-on-primary rounded-xl font-bold flex items-center gap-2 shadow-lg shadow-primary/20 hover:-translate-y-0.5 active:scale-95 transition-all text-sm uppercase tracking-wide" onclick="openAddItemModal()">
                <span class="material-symbols-outlined text-lg">add</span>
                Tambah barang
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Stats Grid -->
    <div class="sk-stock grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="bg-surface-container-lowest p-6 rounded-2xl border border-outline-variant/10 shadow-sm flex flex-col justify-between group hover:border-primary/30 transition-colors">
            <div>
                <span class="text-xs uppercase tracking-widest text-primary font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]">inventory</span> Jenis barang
                </span>
                <span class="text-3xl font-extrabold text-on-surface"><?= number_format($totalItems) ?></span>
            </div>
            <p class="text-xs text-on-surface-variant font-medium mt-4">Semua barang aktif</p>
        </div>

        <div class="bg-status-warning/10 p-6 rounded-2xl border border-status-warning/20 flex flex-col justify-between">
            <div>
                <span class="text-xs uppercase tracking-widest text-[var(--status-warning)] font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]">warning</span> Stok Menipis
                </span>
                <span class="text-3xl font-extrabold text-[var(--status-warning)]"><?= number_format($lowStockCount) ?></span>
            </div>
            <p class="text-xs text-on-surface-variant font-medium mt-4">Pesan segera sebelum habis.</p>
        </div>

        <div class="bg-error/10 p-6 rounded-2xl border border-error/20 flex flex-col justify-between">
            <div>
                <span class="text-xs uppercase tracking-widest text-error font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]">error</span> Habis
                </span>
                <span class="text-3xl font-extrabold text-error"><?= number_format($outOfStock) ?></span>
            </div>
            <p class="text-xs text-error font-medium mt-4">Tidak tersedia untuk servis.</p>
        </div>

        <div class="bg-surface-container-low p-6 rounded-2xl border border-outline-variant/10 flex flex-col justify-between">
            <div>
                <span class="text-xs uppercase tracking-widest text-on-surface-variant font-bold flex items-center gap-2 mb-4">
                    <span class="material-symbols-outlined text-[18px]">account_balance_wallet</span> Nilai Stok (HPP)
                </span>
                <span class="text-2xl font-extrabold text-on-surface"><?= formatRupiah((float)$totalValue) ?></span>
            </div>
            <p class="text-xs text-on-surface-variant font-medium mt-4">Total modal aset tersimpan</p>
        </div>
    </div>

    <!-- Filter & Search Widget -->
    <div class="bg-surface-container-lowest p-5 rounded-2xl border border-outline-variant/20 shadow-sm shadow-outline-variant/5">
        <form method="GET" class="flex flex-wrap gap-4 items-center">
            <div class="relative flex-1 min-w-0" style="flex-basis: 14rem">
                <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant">search</span>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>"
                       class="w-full pl-11 pr-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none"
                       placeholder="Cari nama, SKU, nomor seri, kategori atau lokasi">
            </div>
            
            <select aria-label="Kategori barang" name="category" class="w-full max-w-full py-3 px-4 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm text-on-surface transition-all outline-none md:w-48">
                <option value="">Semua Kategori</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?= htmlspecialchars($cat['category']) ?>" <?= $category === $cat['category'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($cat['category']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            
            <select aria-label="Ketersediaan stok" name="filter" class="w-full max-w-full py-3 px-4 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm text-on-surface transition-all outline-none md:w-48">
                <option value="">Semua Status</option>
                <option value="low_stock" <?= $filter==='low_stock' ?'selected':'' ?>>⚠️ Stok Menipis</option>
                <option value="out_of_stock" <?= $filter==='out_of_stock'?'selected':'' ?>>🚫 Habis</option>
            </select>
            
            <div class="flex gap-2 w-full md:w-auto">
                <button type="submit" class="flex-1 md:flex-none px-6 py-3 bg-surface-container-high text-on-surface rounded-xl font-bold text-sm hover:bg-surface-container-highest transition-colors flex justify-center items-center gap-2">
                    <span class="material-symbols-outlined text-[18px]">filter_list</span> Filter
                </button>
                <?php if ($search || $category || $filter): ?>
                    <a href="<?= BASE_URL ?>/inventory.php" class="px-4 py-3 border border-error/30 text-error hover:bg-error/5 rounded-xl font-bold text-sm transition-colors text-center">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Main Table -->
    <div class="bg-surface-container-lowest rounded-2xl border border-outline-variant/20 shadow-lg shadow-outline-variant/5 overflow-hidden">
        <?php if (empty($items)): ?>
        <div class="py-20 flex flex-col items-center justify-center text-center">
            <span class="material-symbols-outlined text-outline-variant/40 text-[80px] mb-6">inventory_2</span>
            <div class="text-xl font-bold text-on-surface mb-2"><?= $search || $filter || $category ? 'Pencarian tidak ditemukan' : 'Belum ada barang' ?></div>
            <p class="text-on-surface-variant max-w-md mx-auto mb-8">Data barang tidak ditemukan. Silakan sesuaikan filter atau tambahkan barang baru.</p>
            <?php if (!$search && !$filter && !$category && (isAdmin() || currentRole() === 'kasir')): ?>
                <button class="px-6 py-3 bg-primary text-on-primary rounded-xl font-bold tracking-wide shadow-sm flex items-center gap-2 hover:bg-primary-dim transition-colors" onclick="openAddItemModal()">
                    <span class="material-symbols-outlined">add</span> Tambah barang pertama
                </button>
            <?php endif; ?>
        </div>
        <?php else: ?>

        <div class="overflow-x-auto">
            <table class="w-full text-left" id="inv-table">
                <thead>
                    <tr class="bg-surface-container-low/50 text-xs font-bold uppercase tracking-wider text-on-surface-variant border-b border-outline-variant/20">
                        <th class="px-6 py-4">Barang / SKU</th>
                        <th class="px-6 py-4">Kategori</th>
                        <th class="px-6 py-4 w-40">Stok</th>
                        <th class="px-6 py-4 text-right">Harga Beli</th>
                        <th class="px-6 py-4 text-right">Harga Jual</th>
                        <th class="px-6 py-4 text-center">Lokasi</th>
                        <th class="px-6 py-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10">
                    <?php foreach ($items as $item): ?>
                    <?php
                        $stockPct = $item['min_stock'] > 0 ? min(100, round($item['stock'] / $item['min_stock'] * 100)) : 100;
                        $isLow    = $item['stock'] <= $item['min_stock'];
                        $isOut    = $item['stock'] == 0;
                        $barColor = $isOut ? 'var(--status-danger)' : ($isLow ? 'var(--status-warning)' : 'var(--status-success)');
                        
                        $badgeClass = $isOut ? 'bg-error-container text-error font-bold' : ($isLow ? 'bg-status-warning-bg text-status-warning font-bold' : 'bg-status-success-bg text-status-success font-bold');
                    ?>
                    <tr class="hover:bg-primary/5 transition-colors group" data-id="<?= $item['id'] ?>">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <div class="font-bold text-on-surface text-sm mb-1 flex items-center gap-2">
                                    <?= htmlspecialchars($item['name']) ?>
                                    <?php if ($item['has_serial']): ?>
                                        <span class="px-2 border border-primary/20 text-primary text-[9px] uppercase tracking-widest rounded bg-primary/5">Berseri</span>
                                    <?php endif; ?>
                                </div>
                                <span class="text-xs font-mono text-on-surface-variant flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[14px]">barcode_scanner</span>
                                    <?= htmlspecialchars($item['sku'] ?: '—') ?>
                                </span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-3 py-1 bg-surface-container text-on-surface-variant text-xs font-semibold rounded-lg inline-flex">
                                <?= htmlspecialchars($item['category'] ?: '—') ?>
                            </span>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-2 mb-2">
                                <span class="px-2 py-0.5 rounded text-sm <?= $badgeClass ?>">
                                    <?= $item['stock'] ?>
                                </span>
                                <span class="text-xs text-on-surface-variant italic"><?= htmlspecialchars($item['unit']) ?></span>
                            </div>
                            <div class="h-1.5 w-full bg-surface-container rounded-full overflow-hidden" title="Min: <?= $item['min_stock'] ?>">
                                <div class="h-full rounded-full transition-all" style="width:<?= min(100,$stockPct) ?>%;background:<?= $barColor ?>"></div>
                            </div>
                            <div class="text-xs text-on-surface-variant mt-1">Bebas <?= (int)$item['available'] ?> · Min <?= (int)$item['min_stock'] ?></div>
                            <?php $reserved=(int)$item['workshop']+(int)$item['retail']; ?>
                            <?php if ($reserved || $item['installed'] || $item['quarantine']): ?>
                            <small class="sk-reserved">Reservasi <?= $reserved ?> · Terpasang <?= (int)$item['installed'] ?> · Karantina <?= (int)$item['quarantine'] ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-right text-sm text-on-surface-variant">
                            <?= formatRupiah((float)$item['buy_price']) ?>
                        </td>
                        <td class="px-6 py-4 text-right text-sm font-bold text-primary">
                            <?= formatRupiah((float)$item['sell_price']) ?>
                        </td>
                        <td class="px-6 py-4 text-center">
                            <span class="text-xs font-bold text-on-tertiary-container bg-tertiary-container px-2 py-1 rounded inline-block min-w-10">
                                <?= htmlspecialchars($item['location'] ?: '—') ?>
                            </span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="flex items-center justify-end gap-1 opacity-60 group-hover:opacity-100 transition-opacity">
                                <button class="p-2 text-on-surface-variant hover:text-primary hover:bg-primary/10 rounded-lg transition-colors flex items-center justify-center" title="Detail & Riwayat" onclick="showItemDetail(<?= $item['id'] ?>)">
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </button>
                                <button class="p-2 text-on-surface-variant hover:text-status-success hover:bg-status-success/10 rounded-lg transition-colors flex items-center justify-center" title="Stok Masuk" onclick="openStockModal(<?= $item['id'] ?>, <?= htmlspecialchars(json_encode($item['name']), ENT_QUOTES) ?>, 'in', <?= (int)$item['has_serial'] ?>)">
                                    <span class="material-symbols-outlined text-[18px]">download</span>
                                </button>
                                <button class="p-2 text-on-surface-variant hover:text-[var(--status-warning)] hover:bg-status-warning/10 rounded-lg transition-colors flex items-center justify-center" title="Stok Keluar" onclick="openStockModal(<?= $item['id'] ?>, <?= htmlspecialchars(json_encode($item['name']), ENT_QUOTES) ?>, 'out', <?= (int)$item['has_serial'] ?>)">
                                    <span class="material-symbols-outlined text-[18px]">upload</span>
                                </button>
                                <?php if (isAdmin() || currentRole() === 'kasir'): ?>
                                    <button class="p-2 text-on-surface-variant hover:text-primary hover:bg-primary/10 rounded-lg transition-colors flex items-center justify-center" title="Edit" onclick="editItem(<?= $item['id'] ?>)">
                                        <span class="material-symbols-outlined text-[18px]">edit</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($pag['total_pages'] > 1): ?>
        <div class="px-6 py-4 border-t border-outline-variant/10 flex justify-end">
            <div class="flex gap-1 items-center bg-surface-container-lowest border border-outline-variant/20 rounded-xl p-1 shadow-sm">
                <?php if ($pag['has_prev']): ?>
                    <a href="?page=<?=$pag['current']-1?>&search=<?=urlencode($search)?>&category=<?=urlencode($category)?>&filter=<?=$filter?>" class="w-8 h-8 flex items-center justify-center rounded-lg text-on-surface-variant hover:bg-surface-container transition-colors"><span class="material-symbols-outlined text-sm">chevron_left</span></a>
                <?php else: ?>
                    <span class="w-8 h-8 flex items-center justify-center rounded-lg text-outline-variant/40"><span class="material-symbols-outlined text-sm">chevron_left</span></span>
                <?php endif; ?>

                <div class="flex gap-1 px-2">
                <?php for ($p=max(1,$pag['current']-2); $p<=min($pag['total_pages'],$pag['current']+2); $p++): ?>
                    <a href="?page=<?=$p?>&search=<?=urlencode($search)?>&category=<?=urlencode($category)?>&filter=<?=$filter?>"
                       class="w-8 h-8 flex items-center justify-center rounded-lg font-bold text-xs transition-colors <?= $p===$pag['current'] ? 'bg-primary text-on-primary shadow-sm' : 'text-on-surface hover:bg-surface-container' ?>">
                       <?=$p?>
                    </a>
                <?php endfor; ?>
                </div>

                <?php if ($pag['has_next']): ?>
                    <a href="?page=<?=$pag['current']+1?>&search=<?=urlencode($search)?>&category=<?=urlencode($category)?>&filter=<?=$filter?>" class="w-8 h-8 flex items-center justify-center rounded-lg text-on-surface-variant hover:bg-surface-container transition-colors"><span class="material-symbols-outlined text-sm">chevron_right</span></a>
                <?php else: ?>
                    <span class="w-8 h-8 flex items-center justify-center rounded-lg text-outline-variant/40"><span class="material-symbols-outlined text-sm">chevron_right</span></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Tambah/Edit Item -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-add-item">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-add-item-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50 shrink-0">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary border-2 border-primary/20 rounded-full p-1" style="font-size:18px;">inventory_2</span> 
                <span id="modal-item-title">Tambah Item Inventory</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-add-item')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 overflow-y-auto space-y-5">
            <input type="hidden" id="item-id">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Nama Item <span class="text-error">*</span></label>
                    <input type="text" id="item-name" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium" placeholder="Nama spare part / part">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Kategori</label>
                    <input type="text" id="item-category" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium" placeholder="Misal: LCD, Baterai, Casing" list="category-suggestions">
                    <datalist id="category-suggestions">
                        <?php foreach ($categories as $c): ?>
                        <option value="<?= htmlspecialchars($c['category']) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">SKU <span class="font-normal text-on-surface-variant/60 capitalize">(auto)</span></label>
                    <input type="text" id="item-sku" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-mono" placeholder="SKU otomatis">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Satuan</label>
                    <select id="item-unit" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold cursor-pointer">
                        <option value="pcs">pcs</option>
                        <option value="unit">unit</option>
                        <option value="set">set</option>
                        <option value="meter">meter</option>
                        <option value="liter">liter</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Lokasi Rak</label>
                    <input type="text" id="item-location" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="A1, B2, Laci-3...">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Harga Beli / Modal</label>
                    <input type="text" id="item-buy-price" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium" data-rupiah placeholder="0">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Ongkir / Satuan</label>
                    <input type="text" id="item-shipping-cost" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium" data-rupiah placeholder="0">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Harga Jual</label>
                    <input type="text" id="item-sell-price" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-medium text-primary" data-rupiah placeholder="0">
                </div>
            </div>
            <div class="bg-surface-container-low p-4 rounded-xl border border-outline-variant/20 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-end gap-4">
                    <div class="flex-1">
                        <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Tipe Harga</label>
                        <select id="item-price-mode" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold cursor-pointer">
                            <option value="unit">Normal / Satuan</option>
                            <option value="metered">Eceran / Meteran</option>
                        </select>
                    </div>
                    <div class="flex-1" id="item-unit-divisor-wrap">
                        <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Isi / Panjang</label>
                        <input type="number" id="item-unit-divisor" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold" value="1" min="1" step="0.01">
                    </div>
                    <button type="button" class="px-4 py-2.5 bg-primary text-on-primary rounded-xl font-bold text-sm flex items-center justify-center gap-2 hover:bg-primary-dim transition-colors" onclick="applyPriceSuggestion()">
                        <span class="material-symbols-outlined text-[18px]">price_check</span>
                        Pakai Saran
                    </button>
                </div>
                <div id="item-price-suggestion" class="grid grid-cols-2 lg:grid-cols-5 gap-3 text-sm">
                    <div class="col-span-2 lg:col-span-5 text-on-surface-variant text-xs font-medium">Belum ada saran harga</div>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Stok Awal</label>
                    <input type="number" id="item-stock" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold" value="0" min="0">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Stok Minimum</label>
                    <input type="number" id="item-min-stock" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-bold" value="0" min="0">
                    <p class="text-[10px] text-on-surface-variant mt-1.5">Notifikasi peringatan jika stok ≤ min</p>
                </div>
            </div>
            <div>
                <label class="flex items-center gap-2 cursor-pointer bg-surface-container-low p-3 rounded-xl border border-outline-variant/20 hover:bg-surface-container transition-colors">
                    <input type="checkbox" id="item-has-serial" class="w-4 h-4 text-primary bg-surface-container border-outline-variant focus:ring-primary focus:ring-2 rounded">
                    <span class="text-sm font-medium text-on-surface">Aktifkan pelacakan Serial Number untuk item ini</span>
                </label>
                <div id="initial-sn-group" class="hidden mt-3">
                    <label for="initial-sns" class="text-xs font-bold text-on-surface-variant">Nomor seri stok awal, satu per baris</label>
                    <textarea id="initial-sns" rows="3" class="w-full mt-1 px-3 py-2 bg-surface-container border border-outline-variant/30 rounded-xl text-sm font-mono"></textarea>
                </div>
            </div>
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Catatan</label>
                <textarea id="item-notes" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none resize-none" rows="2" placeholder="Catatan spesifikasi, link supplier, dll"></textarea>
            </div>
        </div>
        <div class="p-5 border-t border-outline-variant/20 bg-surface-container-low shrink-0 flex justify-end gap-3">
            <button class="px-6 py-2.5 rounded-xl text-on-surface shadow-sm bg-surface-container-lowest hover:bg-surface-container font-bold text-sm transition-colors border border-outline-variant/30" onclick="closeModal('modal-add-item')">Batal</button>
            <button class="px-6 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all" onclick="saveItem()" id="btn-save-item">Simpan</button>
        </div>
    </div>
</div>

<!-- Modal Stock In/Out -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-stock">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-stock-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary border-2 border-primary/20 rounded-full p-1" style="font-size:18px;">swap_vert</span> 
                <span id="modal-stock-title">Stok Masuk</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-stock')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <input type="hidden" id="stock-item-id">
            <input type="hidden" id="stock-action">
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5" id="stock-qty-label">Jumlah Masuk <span class="text-error">*</span></label>
                <input type="number" id="stock-qty" class="w-full px-4 py-3 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-lg transition-all outline-none font-bold text-center" value="1" min="1">
            </div>
            <div id="stock-sn-group" style="display:none;">
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Serial Numbers (satu per baris)</label>
                <textarea id="stock-sns" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none font-mono resize-y" rows="4" placeholder="SN001&#10;SN002&#10;SN003"></textarea>
            </div>
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Keterangan</label>
                <input type="text" id="stock-notes" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="Dari supplier, transfer, dll">
            </div>
        </div>
        <div class="p-5 border-t border-outline-variant/20 bg-surface-container-low flex justify-end gap-3">
            <button class="px-6 py-2.5 rounded-xl text-on-surface shadow-sm bg-surface-container-lowest hover:bg-surface-container font-bold text-sm transition-colors border border-outline-variant/30" onclick="closeModal('modal-stock')">Batal</button>
            <button class="px-6 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all" onclick="submitStock()" id="btn-submit-stock">Simpan</button>
        </div>
    </div>
</div>

<!-- Modal Detail Item -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-item-detail">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-item-detail-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50 shrink-0">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary border-2 border-primary/20 rounded-full p-1" style="font-size:18px;">info</span> 
                <span id="detail-item-title">Detail Item</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-item-detail')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 overflow-y-auto" id="detail-item-body">
            <div class="flex items-center justify-center py-10 opacity-50">
                <span class="material-symbols-outlined animate-spin text-[32px]">progress_activity</span>
            </div>
        </div>
    </div>
</div>

<style>
/* Animations for modals utilizing Tailwind dynamically via app.js */
#modal-add-item.open, #modal-stock.open, #modal-item-detail.open { opacity: 1; pointer-events: auto; }
#modal-add-item.open > div, #modal-stock.open > div, #modal-item-detail.open > div { transform: scale(1); }
</style>

<script>
let itemPriceSuggestionTimer = null;
let currentItemPriceSuggestion = null;
let sellPriceEditedManually = false;

function moneyInputValue(id) {
    const el = document.getElementById(id);
    return el ? (parseFloat(String(el.value || '').replace(/[^0-9]/g, '')) || 0) : 0;
}

function numericInputValue(id, fallback = 0) {
    const el = document.getElementById(id);
    if (!el) return fallback;
    const value = parseFloat(String(el.value || '').replace(',', '.'));
    return Number.isFinite(value) ? value : fallback;
}

function setMoneyInputValue(id, value) {
    const el = document.getElementById(id);
    if (!el) return;
    el.value = Number(value || 0).toLocaleString('id-ID');
}

function getInventoryPricePayload() {
    return {
        buy_price: moneyInputValue('item-buy-price'),
        shipping_cost: moneyInputValue('item-shipping-cost'),
        price_mode: document.getElementById('item-price-mode')?.value || 'unit',
        unit_divisor: numericInputValue('item-unit-divisor', 1),
    };
}

function toggleUnitDivisor() {
    const mode = document.getElementById('item-price-mode')?.value || 'unit';
    const wrap = document.getElementById('item-unit-divisor-wrap');
    const input = document.getElementById('item-unit-divisor');
    const isMetered = mode === 'metered';

    if (wrap) wrap.classList.toggle('hidden', !isMetered);
    if (input && !isMetered) input.value = '1';
}

function renderPriceSuggestion(suggestion) {
    const el = document.getElementById('item-price-suggestion');
    if (!el) return;

    if (!suggestion || Number(suggestion.hpp || 0) <= 0) {
        currentItemPriceSuggestion = null;
        el.innerHTML = '<div class="col-span-2 lg:col-span-5 text-on-surface-variant text-xs font-medium">Belum ada saran harga</div>';
        return;
    }

    currentItemPriceSuggestion = suggestion;
    const marginPercent = Math.round(Number(suggestion.persentase_margin || 0) * 100);
    el.innerHTML = `
        <div>
            <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">HPP</div>
            <div class="font-bold text-on-surface">${formatRupiah(suggestion.hpp)}</div>
        </div>
        <div>
            <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Kategori</div>
            <div class="font-bold text-on-surface">${escHtml(suggestion.kategori_barang || '-')}</div>
        </div>
        <div>
            <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Margin</div>
            <div class="font-bold text-on-surface">${marginPercent}%</div>
        </div>
        <div>
            <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Saran Jual</div>
            <div class="font-extrabold text-primary">${formatRupiah(suggestion.harga_jual_saran)}</div>
        </div>
        <div>
            <div class="text-[10px] uppercase tracking-widest font-bold text-on-surface-variant mb-1">Untung</div>
            <div class="font-bold text-status-success">${formatRupiah(suggestion.estimasi_keuntungan)}</div>
        </div>
    `;
}

async function updatePriceSuggestion() {
    toggleUnitDivisor();
    const payload = getInventoryPricePayload();
    if (payload.buy_price <= 0) {
        renderPriceSuggestion(null);
        return;
    }

    const res = await api(`${BASE_URL}/api/inventory.php`, {
        params: {
            action: 'price_suggestion',
            buy_price: payload.buy_price,
            shipping_cost: payload.shipping_cost,
            price_mode: payload.price_mode,
            unit_divisor: payload.unit_divisor,
        }
    });

    if (!res.success) {
        renderPriceSuggestion(null);
        return;
    }

    renderPriceSuggestion(res.data);

    if (!sellPriceEditedManually || moneyInputValue('item-sell-price') <= 0) {
        setMoneyInputValue('item-sell-price', res.data.harga_jual_saran);
        sellPriceEditedManually = false;
    }
}

function schedulePriceSuggestion() {
    clearTimeout(itemPriceSuggestionTimer);
    itemPriceSuggestionTimer = setTimeout(updatePriceSuggestion, 250);
}

async function applyPriceSuggestion() {
    if (!currentItemPriceSuggestion) {
        await updatePriceSuggestion();
    }
    if (!currentItemPriceSuggestion) {
        toast.warning('Isi modal barang terlebih dahulu');
        return;
    }
    setMoneyInputValue('item-sell-price', currentItemPriceSuggestion.harga_jual_saran);
    sellPriceEditedManually = false;
    toast.success('Harga jual saran dipakai');
}

function resetInventoryItemForm() {
    document.getElementById('item-id').value = '';
    document.getElementById('item-name').value = '';
    document.getElementById('item-category').value = '';
    document.getElementById('item-sku').value = '';
    document.getElementById('item-unit').value = 'pcs';
    document.getElementById('item-location').value = '';
    document.getElementById('item-buy-price').value = '';
    document.getElementById('item-shipping-cost').value = '';
    document.getElementById('item-sell-price').value = '';
    document.getElementById('item-price-mode').value = 'unit';
    document.getElementById('item-unit-divisor').value = '1';
    document.getElementById('item-stock').value = '0';
    document.getElementById('item-min-stock').value = '0';
    document.getElementById('item-has-serial').checked = false;
    document.getElementById('item-has-serial').disabled = false;
    document.getElementById('item-stock').readOnly = false;
    document.getElementById('initial-sns').value = '';
    document.getElementById('initial-sn-group').classList.add('hidden');
    document.getElementById('item-notes').value = '';
    document.getElementById('modal-item-title').textContent = 'Tambah Item Inventory';
    sellPriceEditedManually = false;
    renderPriceSuggestion(null);
    toggleUnitDivisor();
}

function openAddItemModal() {
    resetInventoryItemForm();
    openModal('modal-add-item');
}

document.getElementById('item-has-serial').addEventListener('change', event => {
    document.getElementById('initial-sn-group').classList.toggle('hidden',
        !event.target.checked || Boolean(document.getElementById('item-id').value));
});

function openStockModal(id, name, direction, tracked) {
    document.getElementById('stock-sn-group').style.display = tracked ? 'block' : 'none';
    document.getElementById('stock-item-id').value = id;
    document.getElementById('stock-action').value  = 'stock_' + direction;
    document.getElementById('modal-stock-title').textContent = (direction === 'in' ? '📥 Stok Masuk' : '📤 Stok Keluar') + ': ' + name;
    document.getElementById('stock-qty-label').textContent  = 'Jumlah ' + (direction === 'in' ? 'Masuk' : 'Keluar');
    document.getElementById('stock-sns').value = '';
    document.getElementById('stock-notes').value = '';
    document.getElementById('stock-qty').value = 1;
    openModal('modal-stock');
}

async function submitStock() {
    const id       = parseInt(document.getElementById('stock-item-id').value);
    const action   = document.getElementById('stock-action').value;
    const qty      = Number(document.getElementById('stock-qty').value);
    const notes    = document.getElementById('stock-notes').value.trim();
    const sns      = document.getElementById('stock-sns').value.trim();
    const btn      = document.getElementById('btn-submit-stock');

    if (!Number.isInteger(qty) || qty <= 0) { toast.error('Jumlah harus berupa bilangan bulat positif.'); return; }

    btn.disabled = true; btn.textContent = 'Menyimpan...';
    const res = await api(`${BASE_URL}/api/inventory.php?action=${action}&id=${id}`, {
        method: 'POST',
        body: { quantity: qty, notes, serial_numbers: sns ? sns.split('\n') : [] }
    });
    btn.disabled = false; btn.textContent = 'Simpan';

    if (res.success) {
        toast.success(res.message);
        closeModal('modal-stock');
        setTimeout(() => location.reload(), 800);
    } else {
        toast.error(res.message);
    }
}

async function saveItem() {
    const id  = document.getElementById('item-id').value;
    const btn = document.getElementById('btn-save-item');
    const pricePayload = getInventoryPricePayload();
    const payload = {
        name:       document.getElementById('item-name').value.trim(),
        category:   document.getElementById('item-category').value.trim(),
        sku:        document.getElementById('item-sku').value.trim(),
        unit:       document.getElementById('item-unit').value,
        location:   document.getElementById('item-location').value.trim(),
        buy_price:  pricePayload.buy_price,
        shipping_cost: pricePayload.shipping_cost,
        price_mode: pricePayload.price_mode,
        unit_divisor: pricePayload.unit_divisor,
        sell_price: document.getElementById('item-sell-price').value.replace(/[^0-9]/g,''),
        stock:      document.getElementById('item-stock').value,
        min_stock:  document.getElementById('item-min-stock').value,
        has_serial: document.getElementById('item-has-serial').checked ? 1 : 0,
        serial_numbers: !id && document.getElementById('item-has-serial').checked ? document.getElementById('initial-sns').value.trim() : [],
        notes:      document.getElementById('item-notes').value.trim(),
    };
    if (!payload.name) { toast.error('Nama item wajib diisi'); return; }

    btn.disabled = true; btn.textContent = 'Menyimpan...';
    const url    = id ? `${BASE_URL}/api/inventory.php?id=${id}` : `${BASE_URL}/api/inventory.php`;
    const method = id ? 'PUT' : 'POST';
    const res    = await api(url, { method, body: payload });
    btn.disabled = false; btn.textContent = 'Simpan';

    if (res.success) {
        toast.success(res.message);
        closeModal('modal-add-item');
        setTimeout(() => location.reload(), 800);
    } else {
        toast.error(res.message);
    }
}

async function editItem(id) {
    const res = await api(`${BASE_URL}/api/inventory.php?action=detail&id=${id}`);
    if (!res.success) { toast.error('Gagal memuat data item'); return; }
    const i = res.data;
    document.getElementById('item-id').value          = i.id;
    document.getElementById('item-name').value        = i.name;
    document.getElementById('item-category').value    = i.category || '';
    document.getElementById('item-sku').value         = i.sku || '';
    document.getElementById('item-unit').value        = i.unit || 'pcs';
    document.getElementById('item-location').value    = i.location || '';
    document.getElementById('item-buy-price').value   = Number(i.buy_price).toLocaleString('id-ID');
    document.getElementById('item-shipping-cost').value = '';
    document.getElementById('item-sell-price').value  = Number(i.sell_price).toLocaleString('id-ID');
    document.getElementById('item-price-mode').value   = 'unit';
    document.getElementById('item-unit-divisor').value = '1';
    document.getElementById('item-stock').value       = i.stock;
    document.getElementById('item-min-stock').value   = i.min_stock;
    document.getElementById('item-has-serial').checked = Number(i.has_serial) === 1;
    document.getElementById('item-has-serial').disabled = i.stock > 0 || Boolean(i.serial_numbers?.length);
    document.getElementById('item-stock').readOnly = Number(i.has_serial) === 1;
    document.getElementById('initial-sn-group').classList.add('hidden');
    document.getElementById('item-notes').value       = i.notes || '';
    document.getElementById('modal-item-title').textContent = 'Edit Item: ' + i.name;
    sellPriceEditedManually = true;
    toggleUnitDivisor();
    updatePriceSuggestion();
    openModal('modal-add-item');
}

async function showUnitHistory(details, itemId, serialId) {
    if (!details.open) return;
    const target = details.querySelector('ol');
    target.textContent = 'Memuat riwayat…';
    const response = await api(`${BASE_URL}/api/inventory.php`, {
        params: { action: 'serial_history', id: itemId, serial_id: serialId }
    });
    if (!response.success) { target.textContent = response.message; return; }
    target.textContent = response.data.length ? '' : 'Belum ada riwayat untuk unit ini.';
    for (const event of response.data) {
        const entry = document.createElement('li');
        const ref = event.document_number || 'Mutasi #' + event.reference_id;
        entry.textContent = `${event.created_at} UTC · ${event.kind} · ${ref}`;
        target.appendChild(entry);
    }
}

async function showItemDetail(id) {
    openModal('modal-item-detail');
    document.getElementById('detail-item-body').innerHTML = '<div class="empty-state"><div class="spinner"></div></div>';
    const res = await api(`${BASE_URL}/api/inventory.php?action=detail&id=${id}`);
    if (!res.success) { document.getElementById('detail-item-body').innerHTML = '<p>Gagal memuat</p>'; return; }
    const i = res.data;
    document.getElementById('detail-item-title').textContent = i.name;

    let html = `
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6 bg-surface-container-low p-4 rounded-xl border border-outline-variant/20">
        <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">SKU</div><div class="font-mono text-sm">${i.sku || '—'}</div></div>
        <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Kategori</div><div class="font-medium text-sm">${i.category || '—'}</div></div>
        <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Stok</div><div class="text-sm"><strong>${i.stock} ${i.unit}</strong> <span class="text-xs text-on-surface-variant">(Min: ${i.min_stock})</span></div></div>
        <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Lokasi</div><div class="font-medium text-sm">${i.location || '—'}</div></div>
        <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Harga Beli</div><div class="font-medium text-sm">Rp ${Number(i.buy_price).toLocaleString('id-ID')}</div></div>
        <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Harga Jual</div><div class="font-bold text-primary text-sm">Rp ${Number(i.sell_price).toLocaleString('id-ID')}</div></div>
    </div>`;

    if (i.balance) {
        const b = i.balance;
        html += `<div class="text-sm mb-4 leading-relaxed"><strong>Bebas ${b.available}</strong>
            · Pesanan servis ${b.workshop} · DP retail ${b.retail}
            · Terpasang ${b.installed} · Karantina ${b.quarantine}</div>`;
    }
    if (i.serial_numbers?.length) {
        html += `<div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-2">Riwayat nomor seri (${i.serial_numbers.length})</div>
        <div class="max-h-40 overflow-y-auto bg-surface-container border border-outline-variant/30 rounded-xl p-3 font-mono text-[13px] mb-6">
        ${i.serial_numbers.map(sn =>
            `<details ontoggle="showUnitHistory(this, ${Number(i.id)}, ${Number(sn.id)})">
                <summary class="cursor-pointer py-1 border-b border-outline-variant/10 hover:bg-surface-container-high px-2 rounded">
                <span class="mr-2">${escHtml(sn.serial_number)}</span>
                <span class="px-2 py-0.5 rounded text-[10px] uppercase font-bold tracking-widest ${sn.status==='tersedia'?'bg-status-success/20 text-status-success':'bg-surface-container-highest text-on-surface-variant'}">${escHtml(sn.status)}</span>
                </summary>
                <ol class="text-xs font-sans space-y-1 p-2"></ol>
            </details>`
        ).join('')}
        </div>`;
    }

    if (i.transactions?.length) {
        html += `<div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-2 mt-2">Riwayat Stok Terakhir</div>
        <div class="overflow-x-auto rounded-xl border border-outline-variant/20 bg-surface-container-lowest shadow-sm"><table class="w-full text-left whitespace-nowrap">
        <thead class="bg-surface-container-low/50 text-[10px] uppercase font-bold tracking-widest text-on-surface-variant border-b border-outline-variant/20">
            <tr><th class="px-4 py-3">Tipe</th><th class="px-4 py-3">Qty</th><th class="px-4 py-3">Sblm</th><th class="px-4 py-3">Ssdh</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3">Tanggal</th></tr>
        </thead><tbody class="divide-y divide-outline-variant/10 text-sm">
        ${i.transactions.slice(0,10).map(t => `
        <tr class="hover:bg-primary/5 transition-colors">
            <td class="px-4 py-2"><span class="px-2 py-0.5 rounded text-[10px] uppercase font-bold tracking-widest ${t.type==='masuk'?'bg-status-success/20 text-status-success':t.type==='keluar'?'bg-status-warning/20 text-status-warning':'bg-surface-container-highest text-on-surface-variant'}">${t.type}</span></td>
            <td class="px-4 py-2 font-bold">${t.quantity}</td>
            <td class="px-4 py-2 text-on-surface-variant">${t.stock_before}</td>
            <td class="px-4 py-2 font-medium">${t.stock_after}</td>
            <td class="px-4 py-2 text-on-surface-variant text-xs truncate max-w-[150px]" title="${t.notes||'—'}">${t.notes||'—'}</td>
            <td class="px-4 py-2 text-on-surface-variant text-xs">${t.created_at?.substring(0,16)||''}</td>
        </tr>`).join('')}
        </tbody></table></div>`;
    }

    document.getElementById('detail-item-body').innerHTML = html;
}

function initInventoryPriceAdvisor() {
    ['item-buy-price', 'item-shipping-cost', 'item-unit-divisor'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', schedulePriceSuggestion);
    });

    document.getElementById('item-price-mode')?.addEventListener('change', () => {
        toggleUnitDivisor();
        schedulePriceSuggestion();
    });

    document.getElementById('item-unit')?.addEventListener('change', () => {
        const unit = document.getElementById('item-unit').value;
        const mode = document.getElementById('item-price-mode');
        if (unit === 'meter' && mode?.value === 'unit') {
            mode.value = 'metered';
        }
        toggleUnitDivisor();
        schedulePriceSuggestion();
    });

    document.getElementById('item-sell-price')?.addEventListener('input', () => {
        sellPriceEditedManually = true;
    });

    toggleUnitDivisor();
}

document.addEventListener('DOMContentLoaded', () => {
    initRupiahInputs();
    initInventoryPriceAdvisor();
});
</script>

<?php include BASE_PATH . '/templates/footer.php'; ?>
