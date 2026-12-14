<?php
// =============================================================================
// ServisKu - Halaman Pemasok dan pesanan
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$pageTitle  = 'Pemasok dan pesanan';
$activePage = 'supplier';

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
if (!empty($_GET['po_id'])) include BASE_PATH.'/templates/po-detail.php';
?>

<div class="sk-section p-6 lg:p-8 min-h-[calc(100vh-64px)] space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">local_shipping</span>
                Pemasok dan pesanan
            </h1>
            <p class="text-sm text-on-surface-variant mt-1">Buat pesanan pembelian (PO), minta persetujuan, lalu catat barang yang diterima.</p>
        </div>
        <div class="flex gap-2">
            <button onclick="openModal('modal-add-supplier')" class="px-4 py-2.5 bg-primary text-on-primary rounded-xl font-bold text-sm shadow-sm hover:bg-primary-dim transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-[18px]">person_add</span> Tambah pemasok
            </button>
            <button onclick="openModal('modal-create-po')" class="px-4 py-2.5 bg-surface-container border border-outline-variant/30 text-on-surface rounded-xl font-bold text-sm shadow-sm hover:bg-surface-container-highest transition-all flex items-center gap-2">
                <span class="material-symbols-outlined text-[18px]">add_shopping_cart</span> Buat PO
            </button>
        </div>
    </div>

    <!-- Tabs -->
    <div class="tab-nav flex gap-1 bg-surface-container rounded-xl p-1">
        <button class="tab-btn active flex-1 px-4 py-2.5 rounded-lg text-sm font-bold transition-all" data-tab="tab-suppliers">Pemasok</button>
        <button class="tab-btn flex-1 px-4 py-2.5 rounded-lg text-sm font-bold transition-all" data-tab="tab-po">Pesanan pembelian</button>
    </div>

    <!-- Tab: Suppliers -->
    <div class="tab-content active" id="tab-suppliers">
        <div class="bg-surface-container-lowest rounded-2xl shadow-sm border border-outline-variant/10 overflow-hidden">
            <div class="p-4 border-b border-outline-variant/10 flex items-center gap-3">
                <div class="relative flex-1 max-w-sm">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[18px]">search</span>
                    <input type="text" id="supplier-search" placeholder="Cari pemasok…" class="w-full pl-10 pr-4 py-2 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none" oninput="loadSuppliers()">
                </div>
            </div>
            <div id="supplier-list" class="divide-y divide-outline-variant/10">
                <div class="p-8 text-center text-on-surface-variant text-sm">Memuat pemasok…</div>
            </div>
        </div>
    </div>

    <!-- Tab: Purchase Orders -->
    <div class="tab-content" id="tab-po">
        <div class="bg-surface-container-lowest rounded-2xl shadow-sm border border-outline-variant/10 overflow-hidden">
            <div class="p-4 border-b border-outline-variant/10 flex items-center gap-3 flex-wrap">
                <select id="po-filter-status" class="px-3 py-2 bg-surface-container border border-outline-variant/30 rounded-xl text-sm font-medium focus:border-primary outline-none" onchange="loadPurchaseOrders()">
                    <option value="">Semua Status</option>
                    <option value="draft">Draf</option>
                    <option value="ordered">Dipesan</option>
                    <option value="partial">Diterima sebagian</option>
                    <option value="received">Diterima</option>
                    <option value="cancelled">Dibatalkan</option>
                </select>
            </div>
            <div id="po-list" class="divide-y divide-outline-variant/10">
                <div class="p-8 text-center text-on-surface-variant text-sm">Memuat data PO...</div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tambah pemasok -->
<div class="fixed inset-0 z-50 bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-add-supplier">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-md overflow-hidden flex flex-col transform scale-95 transition-transform duration-300">
        <div class="p-5 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">person_add</span>
                <span id="supplier-modal-title">Tambah pemasok</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant" onclick="closeModal('modal-add-supplier')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <input type="hidden" id="supplier-id">
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Nama pemasok *</label>
                <input type="text" id="supplier-name" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none font-medium">
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Narahubung</label>
                    <input type="text" id="supplier-contact" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Telepon</label>
                    <input type="text" id="supplier-phone" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none">
                </div>
            </div>
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Alamat</label>
                <textarea id="supplier-address" rows="2" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none resize-none"></textarea>
            </div>
        </div>
        <div class="p-5 border-t border-outline-variant/20 bg-surface-container flex justify-end gap-3">
            <button class="px-5 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-lowest hover:bg-surface-container border border-outline-variant/30" onclick="closeModal('modal-add-supplier')">Batal</button>
            <button class="px-5 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-sm" onclick="saveSupplier()">Simpan</button>
        </div>
    </div>
</div>

<!-- Modal Buat PO -->
<div class="fixed inset-0 z-50 bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-create-po">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-md overflow-hidden flex flex-col transform scale-95 transition-transform duration-300">
        <div class="p-5 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary">add_shopping_cart</span> Buat pesanan pembelian
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant" onclick="closeModal('modal-create-po')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Supplier *</label>
                <input type="text" id="po-supplier-search" placeholder="Cari pemasok…" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none" oninput="searchPOSupplier(this.value)">
                <input type="hidden" id="po-supplier-id">
                <div id="po-supplier-results" class="hidden mt-1 bg-surface-container-lowest border border-outline-variant/30 rounded-xl shadow-lg max-h-40 overflow-y-auto"></div>
            </div>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Tanggal Diharapkan</label>
                    <input type="date" id="po-expected-date" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Ongkir</label>
                    <input type="text" id="po-shipping" data-rupiah class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none" placeholder="0">
                </div>
            </div>
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Catatan</label>
                <textarea id="po-notes" rows="2" class="w-full px-3 py-2.5 bg-surface-container border border-outline-variant/30 rounded-xl text-sm focus:border-primary focus:ring-2 focus:ring-primary/10 outline-none resize-none"></textarea>
            </div>
        </div>
        <div class="p-5 border-t border-outline-variant/20 bg-surface-container flex justify-end gap-3">
            <button class="px-5 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-lowest hover:bg-surface-container border border-outline-variant/30" onclick="closeModal('modal-create-po')">Batal</button>
            <button class="px-5 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-sm" onclick="createPO(this)">Buat PO</button>
        </div>
    </div>
</div>

<style>
#modal-add-supplier.open, #modal-create-po.open { opacity: 1; pointer-events: auto; }
#modal-add-supplier.open > div, #modal-create-po.open > div { transform: scale(1); }
.tab-btn.active { background: var(--surface-container-lowest, #fff); box-shadow: 0 1px 3px rgba(0,0,0,0.08); color: var(--primary); }
.tab-content { display: none; }
.tab-content.active { display: block; }
</style>

<script>
// ── Suppliers ─────────────────────────────────────────────────────────────────
async function loadSuppliers() {
    const search = document.getElementById('supplier-search').value.trim();
    const res = await api(`${BASE_URL}/api/suppliers.php`, { params: { search } });
    const list = document.getElementById('supplier-list');

    if (!res.success || !res.data?.length) {
        list.innerHTML = '<div class="p-8 text-center text-on-surface-variant text-sm">Tidak ada pemasok yang cocok</div>';
        return;
    }

    list.innerHTML = res.data.map(s => `
        <div class="p-4 hover:bg-surface-container-low transition-colors flex justify-between items-center">
            <div>
                <div class="font-bold text-on-surface">${escHtml(s.name)}</div>
                <div class="text-xs text-on-surface-variant mt-0.5">${escHtml(s.contact_person || '-')} · ${escHtml(s.phone || '-')}</div>
                <div class="text-xs text-on-surface-variant">${s.total_po || 0} PO · Total: ${formatRupiah(s.total_spent || 0)}</div>
            </div>
            <div class="flex gap-1">
                <button class="px-2 py-1 text-xs font-bold bg-primary/10 text-primary rounded-lg hover:bg-primary/20" onclick='editSupplier(${JSON.stringify(s)})'>Edit</button>
            </div>
        </div>
    `).join('');
}

function editSupplier(s) {
    document.getElementById('supplier-id').value = s.id;
    document.getElementById('supplier-name').value = s.name;
    document.getElementById('supplier-contact').value = s.contact_person || '';
    document.getElementById('supplier-phone').value = s.phone || '';
    document.getElementById('supplier-address').value = s.address || '';
    document.getElementById('supplier-modal-title').textContent = 'Edit Supplier';
    openModal('modal-add-supplier');
}

async function saveSupplier() {
    const id = document.getElementById('supplier-id').value;
    const payload = {
        name: document.getElementById('supplier-name').value.trim(),
        contact_person: document.getElementById('supplier-contact').value.trim(),
        phone: document.getElementById('supplier-phone').value.trim(),
        address: document.getElementById('supplier-address').value.trim(),
    };
    if (!payload.name) { toast.error('Nama supplier wajib diisi'); return; }

    const url = id ? `${BASE_URL}/api/suppliers.php?id=${id}` : `${BASE_URL}/api/suppliers.php`;
    const method = id ? 'PUT' : 'POST';
    const res = await api(url, { method, body: payload });

    if (res.success) {
        toast.success(res.message);
        closeModal('modal-add-supplier');
        document.getElementById('supplier-id').value = '';
        document.getElementById('supplier-name').value = '';
        document.getElementById('supplier-contact').value = '';
        document.getElementById('supplier-phone').value = '';
        document.getElementById('supplier-address').value = '';
        loadSuppliers();
    } else {
        toast.error(res.message);
    }
}

// ── Purchase Orders ───────────────────────────────────────────────────────────
async function loadPurchaseOrders() {
    const status = document.getElementById('po-filter-status').value;
    const res = await api(`${BASE_URL}/api/purchase-orders.php`, { params: { status } });
    const list = document.getElementById('po-list');

    if (!res.success || !res.data?.orders?.length) {
        list.innerHTML = '<div class="p-8 text-center text-on-surface-variant text-sm">Belum ada pesanan yang sesuai</div>';
        return;
    }

    const statusColors = { draft: 'bg-surface-variant text-on-surface-variant', ordered: 'bg-status-info-bg text-status-info', partial: 'bg-status-warning-bg text-status-warning', received: 'bg-status-success-bg text-status-success', cancelled: 'bg-status-danger-bg text-status-danger' };

    list.innerHTML = res.data.orders.map(po => `
        <div class="p-4 hover:bg-surface-container-low transition-colors flex justify-between items-center">
            <div>
                <div class="font-bold text-on-surface flex items-center gap-2">
                    ${escHtml(po.po_number)}
                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-full ${statusColors[po.status] || ''}">${escHtml(({draft:'Draf',ordered:'Dipesan',partial:'Diterima sebagian',received:'Diterima',cancelled:'Dibatalkan'})[po.status] || po.status)}</span>
                </div>
                <div class="text-xs text-on-surface-variant mt-0.5">${escHtml(po.supplier_name)} · ${escHtml(po.order_date?.split(' ')[0] || '-')}</div>
                <div class="text-sm font-bold text-primary mt-1">${formatRupiah(po.total || 0)}</div>
            </div>
            <div class="flex gap-1">
                <button class="px-3 py-1.5 text-xs font-bold bg-primary/10 text-primary rounded-lg hover:bg-primary/20" onclick="viewPO(${po.id})">Buka PO</button>
            </div>
        </div>
    `).join('');
}

let poSupplierTimer = null;
async function searchPOSupplier(q) {
    document.getElementById('po-supplier-id').value = '';
    clearTimeout(poSupplierTimer);
    const results = document.getElementById('po-supplier-results');
    if (!q || q.length < 2) { results.classList.add('hidden'); return; }

    poSupplierTimer = setTimeout(async () => {
        const res = await api(`${BASE_URL}/api/suppliers.php`, { params: { action: 'search', q, limit: 5 } });
        if (q !== document.getElementById('po-supplier-search').value) return;
        if (!res.success || !res.data?.length) { results.classList.add('hidden'); return; }

        results.replaceChildren(...res.data.map(s => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'w-full text-left px-3 py-2 hover:bg-surface-container text-sm border-b last:border-0';
            item.innerHTML = `<div class="font-semibold">${escHtml(s.name)}</div>
                <div class="text-xs text-on-surface-variant">${escHtml(s.phone || '')}</div>`;
            item.addEventListener('click', () => selectPOSupplier(s.id, s.name));
            return item;
        }));
        results.classList.remove('hidden');
    }, 250);
}

function selectPOSupplier(id, name) {
    document.getElementById('po-supplier-id').value = id;
    document.getElementById('po-supplier-search').value = name;
    document.getElementById('po-supplier-results').classList.add('hidden');
}

async function createPO(button) {
    const supplierId = document.getElementById('po-supplier-id').value;
    if (!supplierId) { toast.error('Pilih supplier terlebih dahulu'); return; }

    const shipping = parseFloat(document.getElementById('po-shipping').value.replace(/[^0-9]/g, '')) || 0;
    return submitTransaction('po.create', `${BASE_URL}/api/purchase-orders.php?action=create`, {
        supplier_id: Number(supplierId),
        expected_date: document.getElementById('po-expected-date').value || null,
        shipping_cost: shipping,
        notes: document.getElementById('po-notes').value.trim(),
    }, [button], data => viewPO(data.id));
}

function viewPO(id) {
    // Navigate to PO detail (could be a modal or separate page)
    window.location.href = `${BASE_URL}/supplier.php?po_id=${id}`;
}

// ── Init ──────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    initTabs();
    initRupiahInputs();
    loadSuppliers();
    loadPurchaseOrders();
});
</script>

<?php include BASE_PATH . '/templates/footer.php'; ?>
