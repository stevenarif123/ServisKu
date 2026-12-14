<?php
// =============================================================================
// ServisKu - Halaman Pelanggan
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$pageTitle  = 'Pelanggan';
$activePage = 'pelanggan';

// Paginasi
$page    = max(1, (int) ($_GET['page'] ?? 1));
$search  = trim($_GET['search'] ?? '');
$perPage = 20;

$where  = '';
$params = [];
if ($search) {
    $where  = "WHERE name LIKE ? OR phone LIKE ? OR email LIKE ? OR phone_key LIKE ?";
    $params = ["%{$search}%", "%{$search}%", "%{$search}%", (customerPhone($search,true) ?: '#').'%'];
}

$total      = db_one("SELECT COUNT(*) as c FROM customer_directory {$where}", $params)['c'];
$pag        = paginate($total, $page, $perPage);
$customers  = db_query(
    "SELECT id, name, phone, email, address, total_services, created_at
     FROM customer_directory {$where}
     ORDER BY total_services DESC, name ASC
     LIMIT ? OFFSET ?",
    [...$params, $perPage, $pag['offset']]
);

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="sk-section p-6 lg:p-8 min-h-[calc(100vh-64px)] space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4 mb-2">
        <div>
            <h1 class="text-3xl font-bold tracking-tight text-on-surface flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-4xl">group</span>
                Pelanggan
            </h1>
            <p class="text-on-surface-variant font-medium text-sm mt-2"><?= number_format($total) ?> pelanggan terdaftar. Buka detail untuk melihat riwayat perangkat dan servis.</p>
        </div>
        <button class="px-5 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all flex items-center gap-2" onclick="openAddModal()">
            <span class="material-symbols-outlined text-[18px]">add</span> Tambah pelanggan
        </button>
    </div>

    <!-- Search Bar -->
    <div class="bg-surface-container-lowest p-5 rounded-2xl border border-outline-variant/20 shadow-sm">
        <form method="GET" class="flex flex-col sm:flex-row gap-3 items-center">
            <div class="relative flex-1 w-full">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant text-[18px]">search</span>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama, nomor HP, atau email..." class="w-full pl-10 pr-4 py-2.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none">
            </div>
            <button type="submit" class="w-full sm:w-auto px-6 py-2.5 bg-surface-container-high border border-outline-variant/30 text-on-surface rounded-xl font-bold text-sm hover:bg-surface-bright transition-colors shadow-sm">Cari</button>
            <?php if ($search): ?>
                <a href="<?= BASE_URL ?>/pelanggan.php" class="w-full sm:w-auto px-6 py-2.5 bg-error/10 text-error rounded-xl font-bold text-sm hover:bg-error/20 transition-colors text-center">Hapus Filter</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-surface-container-lowest rounded-2xl shadow-sm border border-outline-variant/20 overflow-hidden">
        <?php if (empty($customers)): ?>
            <div class="p-12 text-center text-on-surface-variant">
                <span class="material-symbols-outlined text-6xl opacity-30 mb-4">group</span>
                <h3 class="text-xl font-bold text-on-surface mb-2"><?= $search ? 'Tidak ada pelanggan yang cocok' : 'Belum ada pelanggan' ?></h3>
                <?php if (!$search): ?>
                    <button class="mt-4 px-5 py-2 rounded-xl text-primary font-bold hover:underline" onclick="openAddModal()">(+) Tambah pelanggan Pertama</button>
                <?php endif; ?>
            </div>
        <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse whitespace-nowrap" id="customer-table">
                <thead class="bg-surface-container-low/50 text-[10px] uppercase font-bold tracking-widest text-on-surface-variant border-b border-outline-variant/20">
                    <tr>
                        <th class="px-6 py-4">#</th>
                        <th class="px-6 py-4">Nama & Alamat</th>
                        <th class="px-6 py-4">Kontak (WA / Email)</th>
                        <th class="px-6 py-4">Total Servis</th>
                        <th class="px-6 py-4">Terdaftar</th>
                        <th class="px-6 py-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/10 text-sm">
                    <?php foreach ($customers as $i => $c): ?>
                    <tr class="hover:bg-primary/5 transition-colors group">
                        <td class="px-6 py-4 text-on-surface-variant font-medium"><?= $pag['offset'] + $i + 1 ?></td>
                        <td class="px-6 py-4">
                            <div class="font-bold text-on-surface text-[15px]"><?= htmlspecialchars($c['name']) ?></div>
                            <?php if ($c['address']): ?>
                            <div class="text-on-surface-variant text-xs mt-1 truncate max-w-[200px]" title="<?= htmlspecialchars($c['address']) ?>"><?= htmlspecialchars(truncate($c['address'], 40)) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <a href="https://wa.me/<?= formatPhoneWA($c['phone']) ?>" target="_blank" class="flex items-center gap-1.5 font-bold text-primary hover:text-primary-dim transition-colors mb-1">
                                <span class="material-symbols-outlined text-[16px]">phone_iphone</span> <?= htmlspecialchars($c['phone']) ?>
                            </a>
                            <div class="text-on-surface-variant text-xs flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[14px]">mail</span> <?= htmlspecialchars($c['email'] ?: '—') ?>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-widest <?= $c['total_services'] > 0 ? 'bg-primary/20 text-primary' : 'bg-surface-container-highest text-on-surface-variant' ?>">
                                <?= $c['total_services'] ?> servis
                            </span>
                        </td>
                        <td class="px-6 py-4 text-on-surface-variant text-xs font-medium"><?= formatDate($c['created_at'], false) ?></td>
                        <td class="px-6 py-4 w-32 border-l border-outline-variant/10">
                            <div class="flex items-center justify-center gap-1 opacity-50 group-hover:opacity-100 transition-opacity">
                                <button class="w-8 h-8 rounded-lg hover:bg-surface-container flex items-center justify-center text-on-surface-variant hover:text-primary transition-colors" title="Detail & Riwayat" onclick="showDetail(<?= $c['id'] ?>)">
                                    <span class="material-symbols-outlined text-[18px]">visibility</span>
                                </button>
                                <button class="w-8 h-8 rounded-lg hover:bg-surface-container flex items-center justify-center text-on-surface-variant hover:text-tertiary transition-colors" title="Edit" onclick="editCustomer(<?= htmlspecialchars(json_encode($c)) ?>)">
                                    <span class="material-symbols-outlined text-[18px]">edit</span>
                                </button>
                                <?php if (isAdmin()): ?>
                                <button class="w-8 h-8 rounded-lg hover:bg-error/10 flex items-center justify-center text-on-surface-variant hover:text-error transition-colors" title="Hapus" onclick="deleteCustomer(<?= $c['id'] ?>, '<?= htmlspecialchars($c['name']) ?>')">
                                    <span class="material-symbols-outlined text-[18px]">delete</span>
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
        <div class="p-4 border-t border-outline-variant/20 flex justify-center bg-surface-container-low/50">
            <div class="flex items-center gap-1">
                <?php if ($pag['has_prev']): ?>
                    <a href="?page=<?= $pag['current']-1 ?>&search=<?= urlencode($search) ?>" class="w-9 h-9 rounded-lg flex items-center justify-center hover:bg-surface-container text-on-surface-variant transition-colors"><span class="material-symbols-outlined text-[18px]">chevron_left</span></a>
                <?php else: ?>
                    <span class="w-9 h-9 flex items-center justify-center text-outline-variant"><span class="material-symbols-outlined text-[18px]">chevron_left</span></span>
                <?php endif; ?>

                <?php for ($p = max(1,$pag['current']-2); $p <= min($pag['total_pages'], $pag['current']+2); $p++): ?>
                    <a href="?page=<?= $p ?>&search=<?= urlencode($search) ?>" class="w-9 h-9 rounded-lg flex items-center justify-center text-sm font-bold transition-all <?= $p===$pag['current'] ? 'bg-primary text-on-primary' : 'hover:bg-surface-container text-on-surface' ?>"><?= $p ?></a>
                <?php endfor; ?>

                <?php if ($pag['has_next']): ?>
                    <a href="?page=<?= $pag['current']+1 ?>&search=<?= urlencode($search) ?>" class="w-9 h-9 rounded-lg flex items-center justify-center hover:bg-surface-container text-on-surface-variant transition-colors"><span class="material-symbols-outlined text-[18px]">chevron_right</span></a>
                <?php else: ?>
                    <span class="w-9 h-9 flex items-center justify-center text-outline-variant"><span class="material-symbols-outlined text-[18px]">chevron_right</span></span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Tambah/Edit Pelanggan -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-customer">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden flex flex-col transform scale-95 transition-transform duration-300" id="modal-customer-content">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary bg-primary/10 rounded-full p-2" style="font-size:20px;">person_add</span> 
                <span id="modal-customer-title">Tambah pelanggan</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-customer')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
            <input type="hidden" id="form-customer-id" value="">
            
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Nama Lengkap <span class="text-error">*</span></label>
                <input type="text" id="form-name" class="w-full px-4 py-2.5 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="Nama pelanggan">
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Nomor WhatsApp <span class="text-error">*</span></label>
                    <input type="tel" id="form-phone" class="w-full px-4 py-2.5 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="08123456789">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Email</label>
                    <input type="email" id="form-email" class="w-full px-4 py-2.5 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" placeholder="email@contoh.com">
                </div>
            </div>

            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Alamat</label>
                <textarea id="form-address" class="w-full px-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" rows="2" placeholder="Alamat lengkap"></textarea>
            </div>
            
            <div>
                <label class="block text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1.5">Catatan Khusus</label>
                <textarea id="form-notes" class="w-full px-4 py-3 bg-surface-container-low border border-transparent focus:border-primary/30 focus:ring-4 focus:ring-primary/10 rounded-xl text-sm transition-all outline-none" rows="2" placeholder="Detail khusus pelanggan..."></textarea>
            </div>
        </div>
        <div class="p-5 border-t border-outline-variant/20 bg-surface-container flex justify-end gap-3 rounded-b-2xl">
            <button class="px-6 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-lowest hover:bg-surface-container border border-outline-variant/30 transition-colors shadow-sm" onclick="closeModal('modal-customer')">Batal</button>
            <button class="px-6 py-2.5 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all flex items-center gap-2" onclick="saveCustomer()" id="btn-save-customer">Simpan</button>
        </div>
    </div>
</div>

<!-- Modal Detail Pelanggan -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none" id="modal-detail">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-3xl overflow-hidden flex flex-col transform scale-95 transition-transform duration-300 max-h-[90vh]">
        <div class="p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary bg-primary/10 rounded-full p-2" style="font-size:20px;">account_circle</span> 
                <span id="detail-title">Detail Pelanggan</span>
            </h3>
            <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('modal-detail')">
                <span class="material-symbols-outlined text-lg">close</span>
            </button>
        </div>
        <div class="p-0 overflow-y-auto" id="detail-body">
            <div class="p-12 flex justify-center"><span class="material-symbols-outlined animate-spin text-4xl text-primary/30">autorenew</span></div>
        </div>
        <div class="p-4 border-t border-outline-variant/20 bg-surface-container flex justify-end">
             <button class="px-6 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-lowest hover:bg-surface-container border border-outline-variant/30 transition-colors shadow-sm" onclick="closeModal('modal-detail')">Tutup</button>
        </div>
    </div>
</div>

<style>
#modal-customer.open, #modal-detail.open { opacity: 1; pointer-events: auto; }
#modal-customer.open > div, #modal-detail.open > div { transform: scale(1); }
</style>

<script>
function editCustomer(data) {
    document.getElementById('form-customer-id').value = data.id;
    document.getElementById('form-name').value    = data.name;
    document.getElementById('form-phone').value   = data.phone;
    document.getElementById('form-email').value   = data.email || '';
    document.getElementById('form-address').value = data.address || '';
    document.getElementById('form-notes').value   = data.notes || '';
    document.getElementById('modal-customer-title').textContent = 'Edit Pelanggan';
    openModal('modal-customer');
}

function openAddModal() {
    document.getElementById('form-customer-id').value = '';
    document.getElementById('form-name').value = '';
    document.getElementById('form-phone').value = '';
    document.getElementById('form-email').value = '';
    document.getElementById('form-address').value = '';
    document.getElementById('form-notes').value = '';
    document.getElementById('modal-customer-title').textContent = 'Tambah pelanggan';
    openModal('modal-customer');
}

async function saveCustomer() {
    const id      = document.getElementById('form-customer-id').value;
    const btn     = document.getElementById('btn-save-customer');
    const payload = {
        name:    document.getElementById('form-name').value.trim(),
        phone:   document.getElementById('form-phone').value.trim(),
        email:   document.getElementById('form-email').value.trim(),
        address: document.getElementById('form-address').value.trim(),
        notes:   document.getElementById('form-notes').value.trim(),
    };

    if (!payload.name)  { toast.error('Nama wajib diisi'); return; }
    if (!payload.phone) { toast.error('Nomor HP wajib diisi'); return; }

    btn.disabled = true; btn.innerHTML = '<span class="material-symbols-outlined animate-spin text-[16px]">sync</span> Menyimpan...';

    const url    = id ? `<?= BASE_URL ?>/api/customers.php?id=${id}` : `<?= BASE_URL ?>/api/customers.php`;
    const method = id ? 'PUT' : 'POST';
    const res    = await api(url, { method, body: payload });

    btn.disabled = false; btn.innerHTML = 'Simpan';

    if (res.success) {
        toast.success(res.message);
        closeModal('modal-customer');
        setTimeout(() => location.reload(), 800);
    } else {
        toast.error(res.message || 'Gagal menyimpan data');
    }
}

async function deleteCustomer(id, name) {
    confirmAction(`Hapus pelanggan "${name}"? Tindakan ini tidak bisa dibatalkan.`, async () => {
        const res = await api(`<?= BASE_URL ?>/api/customers.php?id=${id}`, { method: 'DELETE' });
        if (res.success) {
            toast.success('Pelanggan berhasil dihapus');
            setTimeout(() => location.reload(), 800);
        } else {
            toast.error(res.message || 'Gagal menghapus');
        }
    }, { danger: true, title: 'Hapus Pelanggan', confirmText: 'Ya, Hapus' });
}

async function mergeProfile(source,target,phone) {
    if (!confirm('Gabungkan riwayat pelanggan #'+source+' ke profil #'+target+'? Nama dan kontak profil tujuan dipertahankan.')) return;
    const res=await api(BASE_URL+'/api/customers.php?action=merge',{method:'POST',body:{
        source_id:source,target_id:target,phone_key:phone,confirmed:true
    }});
    if (!res.success) return toast.error(res.message);
    location.reload();
}
async function showDetail(id) {
    openModal('modal-detail');
    document.getElementById('detail-body').innerHTML = '<div class="p-12 flex justify-center"><span class="material-symbols-outlined animate-spin text-4xl text-primary/30">autorenew</span></div>';
    const res = await api(`<?= BASE_URL ?>/api/customers.php?action=detail&id=${id}`);
    if (!res.success) { document.getElementById('detail-body').innerHTML = '<p class="text-on-surface-variant text-center p-8">Gagal memuat detail</p>'; return; }
    const c = res.data;
    document.getElementById('detail-title').textContent = c.name;
    let html = `
        <div class="px-6 py-6 border-b border-outline-variant/10">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-6">
                <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Nomor WA</div><a href="https://wa.me/${formatPhoneWAJS(c.phone)}" target="_blank" class="font-bold text-primary hover:text-primary-dim flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">phone_iphone</span>${c.phone}</a></div>
                <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Email</div><div class="text-sm font-medium">${c.email || '—'}</div></div>
                <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Total Servis</div><div class="text-sm font-bold text-on-surface"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-widest bg-primary/20 text-primary">${c.total_services}</span></div></div>
                <div><div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-1">Alamat</div><div class="text-sm text-on-surface-variant max-h-16 overflow-y-auto">${c.address || '—'}</div></div>
            </div>
            ${c.notes ? `<div class="mt-4 p-3 bg-tertiary-container/20 rounded-xl border border-tertiary/20 text-sm text-on-surface-variant"><strong class="text-tertiary block text-xs uppercase tracking-wider mb-1">Catatan Internal</strong> ${c.notes}</div>` : ''}
        </div>
    `;
    if (c.duplicates?.length) {
        html+='<section class="p-6"><h3 class="font-bold">Profil dengan nomor yang sama</h3>';
        for (const d of c.duplicates) {
            html+='<p>#'+d.id+' · '+escHtml(d.name)+' · '+escHtml(d.phone)+' · '+d.total_services+' servis ';
            <?php if (isAdmin()): ?>
            html+=`<button class="text-primary font-bold" onclick="mergeProfile(${d.id},${c.id},'${c.phone_key}')">Gabung ke profil ini</button>`;
            <?php endif; ?>
            html+='</p>';
        }
        html+='</section>';
    }
    if (c.devices?.length) {
        html+='<section class="p-6"><h3 class="font-bold">Riwayat per perangkat</h3>';
        for (const unit of c.devices) {
            html+='<details style="padding:8px 0"><summary style="cursor:pointer">'+escHtml(unit.model)+' · '+escHtml(unit.serial_number || 'SN belum tercatat')+' · '+unit.tickets.length+' tiket</summary>';
            for (const t of unit.tickets) html+=`<div><a class="text-primary" href="${BASE_URL}/cetak-nota.php?id=${t.id}" target="_blank">${escHtml(t.number)}</a> · ${escHtml(t.date.slice(0,10))}</div>`;
            html+='</details>';
        }
        html+='</section>';
    }
    if (c.services && c.services.length > 0) {
        html += `<div class="p-6">
        <div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-3 flex items-center gap-2"><span class="material-symbols-outlined text-[16px]">manage_history</span> Riwayat Servis Pelanggan</div>
        <div class="overflow-x-auto rounded-xl border border-outline-variant/20 shadow-sm"><table class="w-full text-left whitespace-nowrap">
        <thead class="bg-surface-container-low/50 text-[10px] uppercase font-bold tracking-widest text-on-surface-variant border-b border-outline-variant/20">
            <tr><th class="px-4 py-3">No. Servis</th><th class="px-4 py-3">Unit</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3">Tanggal</th></tr>
        </thead><tbody class="divide-y divide-outline-variant/10 text-sm">`;
        c.services.forEach(s => {
            const unit = ((s.device_brand || '') + ' ' + (s.device_model || '')).trim() || s.device_type || '—';
            
            // Tailwind status colors
            const statusMap = {
                'antrian': 'bg-status-warning/20 text-status-warning',
                'dicek': 'bg-primary/20 text-primary',
                'menunggu_part': 'bg-surface-container-highest text-on-surface-variant',
                'dikerjakan': 'bg-tertiary/20 text-tertiary',
                'selesai': 'bg-status-success/20 text-status-success',
                'siap_diambil': 'bg-status-success/20 text-status-success',
                'diambil': 'bg-surface-container-highest text-on-surface-variant',
                'batal': 'bg-status-danger/20 text-status-danger'
            };
            const stClass = statusMap[s.status] || 'bg-surface-container-highest text-on-surface-variant';
            
            html += `<tr class="hover:bg-primary/5 transition-colors">
                <td class="px-4 py-3"><a href="<?= BASE_URL ?>/workshop.php?id=${s.id}" class="font-mono font-bold text-primary hover:underline">${s.service_number}</a></td>
                <td class="px-4 py-3 max-w-[200px] truncate" title="${escHtml(unit)}">${escHtml(unit)}</td>
                <td class="px-4 py-3"><span class="px-2 py-1 rounded text-[10px] font-bold uppercase tracking-widest ${stClass}">${getStatusLabelJS(s.status)}</span></td>
                <td class="px-4 py-3 text-right font-bold text-on-surface">${s.total_bill > 0 ? 'Rp ' + Number(s.total_bill).toLocaleString('id-ID') : 'Rp 0'}</td>
                <td class="px-4 py-3 text-on-surface-variant text-xs">${s.created_at?.substring(0,10) || ''}</td>
            </tr>`;
        });
        html += '</tbody></table></div></div>';
    } else {
        html += `<div class="p-10 text-center text-on-surface-variant"><span class="material-symbols-outlined text-4xl opacity-30 mb-2">history</span><p class="text-sm">Belum ada riwayat servis</p></div>`;
    }

    // Communication history section
    html += `<div class="p-6 border-t border-outline-variant/10">
        <div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-3 flex items-center gap-2"><span class="material-symbols-outlined text-[16px]">chat</span> Riwayat Komunikasi</div>
        <div id="comm-log-list-${id}" class="space-y-2"><div class="text-xs text-on-surface-variant text-center py-4">Memuat...</div></div>
    </div>`;

    document.getElementById('detail-body').innerHTML = html;

    // Load communication logs
    loadCommLogs(id);
}

async function loadCommLogs(customerId) {
    const res = await api(`<?= BASE_URL ?>/api/communications.php`, { params: { action: 'by_customer', customer_id: customerId } });
    const container = document.getElementById('comm-log-list-' + customerId);
    if (!container) return;

    if (!res.success || !res.data?.length) {
        container.innerHTML = '<div class="text-xs text-on-surface-variant text-center py-4 bg-surface-container-low rounded-xl">Belum ada riwayat komunikasi tercatat</div>';
        return;
    }

    const channelIcons = { whatsapp: 'chat', sms: 'sms', phone: 'call', email: 'mail', in_person: 'person' };
    const dirColors = { outgoing: 'text-primary', incoming: 'text-status-success' };

    container.innerHTML = res.data.slice(0, 10).map(log => `
        <div class="flex items-start gap-3 p-3 bg-surface-container-low rounded-xl border border-outline-variant/10">
            <span class="material-symbols-outlined text-[16px] mt-0.5 ${dirColors[log.direction] || 'text-on-surface-variant'}">${channelIcons[log.channel] || 'chat'}</span>
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2 text-xs">
                    <span class="font-bold text-on-surface">${escHtml(log.type.replace(/_/g, ' '))}</span>
                    <span class="text-on-surface-variant">·</span>
                    <span class="text-on-surface-variant">${escHtml(log.channel)}</span>
                    <span class="text-on-surface-variant">·</span>
                    <span class="text-on-surface-variant">${log.created_at?.substring(0, 16) || ''}</span>
                </div>
                ${log.message ? `<div class="text-xs text-on-surface-variant mt-1 line-clamp-2">${escHtml(log.message.substring(0, 120))}${log.message.length > 120 ? '...' : ''}</div>` : ''}
                <div class="text-[10px] text-outline mt-1">oleh ${escHtml(log.user_name)} ${log.service_number ? '· Servis ' + escHtml(log.service_number) : ''}</div>
            </div>
        </div>
    `).join('');

    if (res.data.length > 10) {
        container.innerHTML += `<div class="text-xs text-center text-on-surface-variant py-2">+ ${res.data.length - 10} komunikasi lainnya</div>`;
    }
}

function formatPhoneWAJS(phone) {
    return phone.replace(/[^0-9]/g, '').replace(/^0/, '62');
}

function getStatusLabelJS(s) {
    const map = {antrian:'Antrian',dicek:'Sedang Dicek',menunggu_part:'Menunggu Part',dikerjakan:'Dikerjakan',selesai:'Selesai',siap_diambil:'Siap Diambil',diambil:'Sudah Diambil',batal:'Dibatalkan'};
    return map[s] || s;
}
</script>

<?php include BASE_PATH . '/templates/footer.php'; ?>
