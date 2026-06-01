// =============================================================================
// ServisKu — Upload Bukti Pembayaran (Mobile First)
// =============================================================================

const paymentProofState = {
    services: [],
    selectedServiceId: Number(window.PREFILL_PAYMENT_PROOF_SERVICE_ID || 0) || null,
    selectedSummary: null,
    selectedFile: null,
    previewUrl: '',
    searchTimer: null,
};

const NON_CASH_METHODS = ['qris', 'transfer', 'debit', 'kredit', 'lainnya'];
const STATUS_LABEL = {
    antrian: 'Antrian',
    dicek: 'Sedang Dicek',
    menunggu_part: 'Menunggu Part',
    dikerjakan: 'Dikerjakan',
    selesai: 'Selesai',
    siap_diambil: 'Siap Diambil',
    diambil: 'Diambil',
    batal: 'Batal',
};

function initUploadBuktiBayarPage() {
    const searchEl = document.getElementById('proof-search');
    const statusEl = document.getElementById('proof-status');
    const onlyMissingEl = document.getElementById('proof-only-missing');
    const btnRefresh = document.getElementById('btn-proof-refresh');

    searchEl?.addEventListener('input', queueReload);
    statusEl?.addEventListener('change', queueReload);
    onlyMissingEl?.addEventListener('change', queueReload);
    btnRefresh?.addEventListener('click', () => loadPaymentProofServices(true));

    document.getElementById('btn-proof-camera')?.addEventListener('click', () => {
        document.getElementById('proof-file-camera')?.click();
    });

    document.getElementById('btn-proof-gallery')?.addEventListener('click', () => {
        document.getElementById('proof-file-gallery')?.click();
    });

    document.getElementById('proof-file-camera')?.addEventListener('change', (e) => {
        pickProofFile(e.target.files?.[0] || null);
    });

    document.getElementById('proof-file-gallery')?.addEventListener('change', (e) => {
        pickProofFile(e.target.files?.[0] || null);
    });

    document.getElementById('btn-proof-clear-file')?.addEventListener('click', () => {
        pickProofFile(null);
    });

    document.getElementById('btn-proof-upload')?.addEventListener('click', uploadPaymentProofNow);

    document.getElementById('proof-method')?.addEventListener('change', () => {
        normalizeMethodSelect();
    });

    loadPaymentProofServices(true);
}

function queueReload() {
    clearTimeout(paymentProofState.searchTimer);
    paymentProofState.searchTimer = setTimeout(() => loadPaymentProofServices(), 260);
}

async function loadPaymentProofServices(force = false) {
    const listEl = document.getElementById('proof-service-list');
    if (!listEl) return;

    if (force) {
        listEl.innerHTML = '<div class="text-sm text-on-surface-variant p-4 text-center">Memuat data...</div>';
    }

    const search = document.getElementById('proof-search')?.value?.trim() || '';
    const status = document.getElementById('proof-status')?.value || '';
    const onlyMissing = document.getElementById('proof-only-missing')?.checked;

    const res = await api(`${BASE_URL}/api/kasir.php`, {
        params: {
            action: 'list-unpaid',
            search,
            status,
            limit: 150,
        },
    });

    if (!res.success) {
        listEl.innerHTML = `<div class="text-sm text-status-danger p-4 text-center">${escHtml(res.message || 'Gagal memuat data')}</div>`;
        return;
    }

    const rows = Array.isArray(res.data?.services) ? res.data.services : [];
    const proofCount = rows.filter(r => !!r.payment_receipt_photo).length;
    const noProofCount = rows.length - proofCount;

    let filtered = rows;
    if (onlyMissing) {
        filtered = rows.filter(r => !r.payment_receipt_photo);
    }

    paymentProofState.services = filtered;

    document.getElementById('sum-unpaid').textContent = Number(rows.length).toLocaleString('id-ID');
    document.getElementById('sum-proof').textContent = Number(proofCount).toLocaleString('id-ID');
    document.getElementById('sum-no-proof').textContent = Number(noProofCount).toLocaleString('id-ID');

    renderPaymentProofList(filtered);

    if (paymentProofState.selectedServiceId) {
        const stillExists = rows.some(s => Number(s.id) === Number(paymentProofState.selectedServiceId));
        if (stillExists) {
            await selectPaymentProofService(paymentProofState.selectedServiceId, false);
        } else {
            clearSelectedPaymentProofService();
        }
    }

    const metaEl = document.getElementById('proof-list-meta');
    if (metaEl) metaEl.textContent = `${filtered.length} item`;
}

function renderPaymentProofList(services) {
    const listEl = document.getElementById('proof-service-list');
    if (!listEl) return;

    if (!services.length) {
        listEl.innerHTML = '<div class="text-sm text-on-surface-variant p-4 text-center">Tidak ada servis yang cocok dengan filter.</div>';
        return;
    }

    listEl.innerHTML = services.map(s => {
        const isActive = Number(paymentProofState.selectedServiceId) === Number(s.id);
        const unit = (`${s.device_brand || ''} ${s.device_model || ''}`).trim() || s.device_type || '-';
        const badge = s.payment_receipt_photo
            ? '<span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-primary/10 text-primary">Ada bukti</span>'
            : '<span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-status-warning-bg text-status-warning">Belum bukti</span>';

        return `
            <button type="button"
                class="w-full text-left p-3 rounded-xl border transition-all ${isActive ? 'border-primary bg-primary/5 shadow-sm' : 'border-outline-variant/20 hover:border-primary/40 hover:bg-surface-container-low'}"
                onclick="selectPaymentProofService(${Number(s.id)})">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-black text-primary">${escHtml(s.service_number || '-')}</div>
                        <div class="text-sm font-semibold text-on-surface truncate">${escHtml(s.customer_name || '-')}</div>
                        <div class="text-xs text-on-surface-variant truncate">${escHtml(unit)}</div>
                        <div class="text-[11px] text-on-surface-variant mt-1">${escHtml(STATUS_LABEL[s.status] || s.status || '-')}</div>
                    </div>
                    ${badge}
                </div>
            </button>
        `;
    }).join('');
}

async function selectPaymentProofService(serviceId, rerenderList = true) {
    paymentProofState.selectedServiceId = Number(serviceId);

    const res = await api(`${BASE_URL}/api/kasir.php`, {
        params: {
            action: 'summary',
            id: serviceId,
        },
    });

    if (!res.success) {
        toast.error(res.message || 'Gagal memuat ringkasan servis');
        return;
    }

    paymentProofState.selectedSummary = res.data;
    renderSelectedPaymentProofSummary();

    if (rerenderList) {
        renderPaymentProofList(paymentProofState.services);
    }
}

function renderSelectedPaymentProofSummary() {
    const emptyBox = document.getElementById('proof-selected-empty');
    const selectedBox = document.getElementById('proof-selected-box');
    const summary = paymentProofState.selectedSummary;

    if (!summary?.service) {
        emptyBox?.classList.remove('hidden');
        selectedBox?.classList.add('hidden');
        return;
    }

    emptyBox?.classList.add('hidden');
    selectedBox?.classList.remove('hidden');

    const s = summary.service;
    const unit = (`${s.device_brand || ''} ${s.device_model || ''}`).trim() || s.device_type || '-';
    const sisa = Number(summary.sisa_tagihan || 0);

    document.getElementById('proof-sel-number').textContent = s.service_number || '-';
    document.getElementById('proof-sel-customer').textContent = s.customer_name || '-';
    document.getElementById('proof-sel-unit').textContent = unit;
    document.getElementById('proof-sel-sisa').textContent = `Sisa tagihan: Rp ${sisa.toLocaleString('id-ID')}`;

    const methodSelect = document.getElementById('proof-method');
    if (methodSelect) {
        const prefill = String(window.PREFILL_PAYMENT_METHOD || '').toLowerCase();
        const fromService = String(s.payment_receipt_method || s.payment_method || '').toLowerCase();
        const selectedMethod = NON_CASH_METHODS.includes(prefill)
            ? prefill
            : (NON_CASH_METHODS.includes(fromService) ? fromService : 'qris');

        methodSelect.value = selectedMethod;
        normalizeMethodSelect();
    }

    const receiptPath = summary.receipt_photo || '';
    const receiptUrl = summary.receipt_photo_url || (receiptPath ? `${BASE_URL}/${receiptPath}` : '');
    renderExistingPaymentProof(receiptPath, receiptUrl);

    document.getElementById('btn-proof-open-kasir').href = `${BASE_URL}/kasir.php?service_id=${s.id}`;

    refreshUploadButtonState();
}

function normalizeMethodSelect() {
    const methodSelect = document.getElementById('proof-method');
    if (!methodSelect) return;

    const method = String(methodSelect.value || '').toLowerCase();
    if (!NON_CASH_METHODS.includes(method)) {
        methodSelect.value = 'qris';
    }
}

function pickProofFile(file) {
    paymentProofState.selectedFile = null;

    const cameraInput = document.getElementById('proof-file-camera');
    const galleryInput = document.getElementById('proof-file-gallery');
    if (cameraInput) cameraInput.value = '';
    if (galleryInput) galleryInput.value = '';

    if (paymentProofState.previewUrl) {
        URL.revokeObjectURL(paymentProofState.previewUrl);
        paymentProofState.previewUrl = '';
    }

    const previewWrap = document.getElementById('proof-upload-preview-wrap');
    const previewImg = document.getElementById('proof-upload-preview');

    if (!file) {
        previewWrap?.classList.add('hidden');
        if (previewImg) previewImg.src = '';
        refreshUploadButtonState();
        return;
    }

    if (!file.type?.startsWith('image/')) {
        toast.error('File bukti harus berupa gambar');
        previewWrap?.classList.add('hidden');
        if (previewImg) previewImg.src = '';
        refreshUploadButtonState();
        return;
    }

    paymentProofState.selectedFile = file;
    paymentProofState.previewUrl = URL.createObjectURL(file);

    if (previewImg) previewImg.src = paymentProofState.previewUrl;
    previewWrap?.classList.remove('hidden');

    refreshUploadButtonState();
}

function refreshUploadButtonState() {
    const btn = document.getElementById('btn-proof-upload');
    if (!btn) return;

    const hasService = !!paymentProofState.selectedSummary?.service?.id;
    const hasFile = !!paymentProofState.selectedFile;

    btn.disabled = !(hasService && hasFile);

    if (!hasService) {
        btn.textContent = 'Pilih Servis Terlebih Dahulu';
    } else if (!hasFile) {
        btn.textContent = 'Pilih Foto Bukti Pembayaran';
    } else {
        btn.textContent = 'Upload Bukti Pembayaran';
    }
}

async function uploadPaymentProofNow() {
    const serviceId = Number(paymentProofState.selectedSummary?.service?.id || 0);
    const method = String(document.getElementById('proof-method')?.value || '').toLowerCase();
    const file = paymentProofState.selectedFile;

    if (!serviceId) {
        toast.error('Pilih servis terlebih dahulu');
        return;
    }
    if (!NON_CASH_METHODS.includes(method)) {
        toast.error('Pilih metode non-tunai yang valid');
        return;
    }
    if (!file) {
        toast.warning('Foto bukti pembayaran belum dipilih');
        return;
    }

    const fd = new FormData();
    fd.append('service_id', String(serviceId));
    fd.append('payment_method', method);
    fd.append('proof', file);

    const btn = document.getElementById('btn-proof-upload');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Mengupload...';
    }

    const res = await api(`${BASE_URL}/api/kasir.php?action=upload-proof`, {
        method: 'POST',
        body: fd,
    });

    if (btn) {
        btn.disabled = false;
        btn.textContent = 'Upload Bukti Pembayaran';
    }

    if (!res.success) {
        toast.error(res.message || 'Gagal upload bukti pembayaran');
        refreshUploadButtonState();
        return;
    }

    toast.success('Bukti pembayaran berhasil diupload');

    const newPath = res.data?.receipt_photo || '';
    const newUrl = res.data?.receipt_photo_url || (newPath ? `${BASE_URL}/${newPath}` : '');
    renderExistingPaymentProof(newPath, newUrl);

    pickProofFile(null);

    // Refresh data list + summary agar panel kasir sinkron
    await loadPaymentProofServices();
    await selectPaymentProofService(serviceId, false);
}

function renderExistingPaymentProof(path, url) {
    const wrap = document.getElementById('proof-existing-wrap');
    if (!wrap) return;

    if (!path || !url) {
        wrap.innerHTML = '<span class="text-xs text-on-surface-variant">Belum ada bukti pembayaran.</span>';
        return;
    }

    wrap.innerHTML = `
        <div class="space-y-2">
            <img src="${url}" alt="Bukti pembayaran" class="w-full max-h-60 object-contain rounded-lg border border-outline-variant/20 bg-surface-container-lowest">
            <a href="${url}" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-primary hover:underline">
                <span class="material-symbols-outlined text-[14px]">open_in_new</span>
                Buka ukuran penuh
            </a>
        </div>
    `;
}

function clearSelectedPaymentProofService() {
    paymentProofState.selectedServiceId = null;
    paymentProofState.selectedSummary = null;
    pickProofFile(null);
    renderSelectedPaymentProofSummary();
    renderPaymentProofList(paymentProofState.services);
}

document.addEventListener('DOMContentLoaded', initUploadBuktiBayarPage);
