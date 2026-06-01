// =============================================================================
// ServisKu — Upload Foto Servis (Mobile First)
// =============================================================================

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

const stateFotoServis = {
    services: [],
    selectedServiceId: Number(window.PREFILL_SERVICE_ID || 0) || null,
    selectedService: null,
    pendingFiles: [],
    previewUrls: [],
    searchTimer: null,
};

function initUploadFotoPage() {
    const searchEl = document.getElementById('photo-search');
    const statusEl = document.getElementById('photo-status');
    const missingOnlyEl = document.getElementById('missing-only');
    const btnRefresh = document.getElementById('btn-refresh');

    const cameraInput = document.getElementById('photo-input-camera');
    const galleryInput = document.getElementById('photo-input-gallery');

    document.getElementById('btn-open-camera')?.addEventListener('click', () => cameraInput?.click());
    document.getElementById('btn-open-gallery')?.addEventListener('click', () => galleryInput?.click());

    cameraInput?.addEventListener('change', (e) => addPendingFiles(e.target.files));
    galleryInput?.addEventListener('change', (e) => addPendingFiles(e.target.files));

    document.getElementById('btn-upload')?.addEventListener('click', submitUploadFiles);

    const triggerReload = () => {
        clearTimeout(stateFotoServis.searchTimer);
        stateFotoServis.searchTimer = setTimeout(() => {
            loadServiceList();
        }, 280);
    };

    searchEl?.addEventListener('input', triggerReload);
    statusEl?.addEventListener('change', triggerReload);
    missingOnlyEl?.addEventListener('change', triggerReload);
    btnRefresh?.addEventListener('click', () => loadServiceList(true));

    loadServiceList(true);
}

async function loadServiceList(force = false) {
    const listEl = document.getElementById('service-list');
    if (!listEl) return;

    if (force) {
        listEl.innerHTML = '<div class="text-sm text-on-surface-variant p-4 text-center">Memuat data...</div>';
    }

    const search = document.getElementById('photo-search')?.value?.trim() || '';
    const status = document.getElementById('photo-status')?.value || '';
    const missingOnly = document.getElementById('missing-only')?.checked ? '1' : '0';

    const res = await api(`${BASE_URL}/api/service-photos.php`, {
        params: {
            search,
            status,
            missing_only: missingOnly,
            limit: 150,
        },
    });

    if (!res.success) {
        listEl.innerHTML = `<div class="text-sm text-status-danger p-4 text-center">${escHtml(res.message || 'Gagal memuat daftar servis')}</div>`;
        return;
    }

    const services = Array.isArray(res.data?.services) ? res.data.services : [];
    const summary = res.data?.summary || {};

    stateFotoServis.services = services;

    renderSummary(summary);
    renderServiceList(services);

    if (stateFotoServis.selectedServiceId) {
        const stillExists = services.some(s => Number(s.id) === Number(stateFotoServis.selectedServiceId));
        if (stillExists || Number(window.PREFILL_SERVICE_ID || 0) === Number(stateFotoServis.selectedServiceId)) {
            await loadServiceDetail(stateFotoServis.selectedServiceId);
        } else {
            clearSelectedService();
        }
    }

    const metaEl = document.getElementById('service-list-meta');
    if (metaEl) {
        metaEl.textContent = `${services.length} item`;
    }
}

function renderSummary(summary) {
    document.getElementById('sum-active').textContent = Number(summary.total_active || 0).toLocaleString('id-ID');
    document.getElementById('sum-missing').textContent = Number(summary.missing_photo || 0).toLocaleString('id-ID');
    document.getElementById('sum-with-photo').textContent = Number(summary.with_photo || 0).toLocaleString('id-ID');
}

function renderServiceList(services) {
    const listEl = document.getElementById('service-list');
    if (!listEl) return;

    if (!services.length) {
        listEl.innerHTML = '<div class="text-sm text-on-surface-variant p-4 text-center">Tidak ada servis yang cocok dengan filter.</div>';
        return;
    }

    listEl.innerHTML = services.map(s => {
        const isActive = Number(stateFotoServis.selectedServiceId) === Number(s.id);
        const unit = s.unit_name || ((`${s.device_brand || ''} ${s.device_model || ''}`).trim() || s.device_type || '-');
        const photoBadge = Number(s.photo_count || 0) > 0
            ? `<span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-primary/10 text-primary">${Number(s.photo_count)} foto</span>`
            : '<span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-status-warning-bg text-status-warning">Belum ada foto</span>';

        return `
            <button
                type="button"
                class="w-full text-left p-3 rounded-xl border transition-all ${isActive ? 'border-primary bg-primary/5 shadow-sm' : 'border-outline-variant/20 hover:border-primary/40 hover:bg-surface-container-low'}"
                onclick="selectServiceForUpload(${Number(s.id)})"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-black text-primary">${escHtml(s.service_number || '-')}</div>
                        <div class="text-sm font-semibold text-on-surface truncate">${escHtml(s.customer_name || '-')}</div>
                        <div class="text-xs text-on-surface-variant truncate">${escHtml(unit)}</div>
                        <div class="text-[11px] text-on-surface-variant mt-1">${escHtml(STATUS_LABEL[s.status] || s.status || '-')}</div>
                    </div>
                    ${photoBadge}
                </div>
            </button>
        `;
    }).join('');
}

async function selectServiceForUpload(serviceId) {
    stateFotoServis.selectedServiceId = Number(serviceId);
    await loadServiceDetail(serviceId);
    renderServiceList(stateFotoServis.services);
}

async function loadServiceDetail(serviceId) {
    const res = await api(`${BASE_URL}/api/service-photos.php`, {
        params: {
            action: 'detail',
            service_id: serviceId,
        },
    });

    if (!res.success) {
        toast.error(res.message || 'Gagal memuat detail servis');
        return;
    }

    stateFotoServis.selectedService = res.data;
    renderSelectedService();
}

function renderSelectedService() {
    const emptyBox = document.getElementById('selected-service-empty');
    const selectedBox = document.getElementById('selected-service-box');
    const service = stateFotoServis.selectedService;

    if (!service) {
        emptyBox?.classList.remove('hidden');
        selectedBox?.classList.add('hidden');
        return;
    }

    emptyBox?.classList.add('hidden');
    selectedBox?.classList.remove('hidden');

    const unit = (`${service.device_brand || ''} ${service.device_model || ''}`).trim() || service.device_type || '-';

    document.getElementById('sel-service-number').textContent = service.service_number || '-';
    document.getElementById('sel-customer').textContent = service.customer_name || '-';
    document.getElementById('sel-unit').textContent = unit;
    document.getElementById('sel-status').textContent = STATUS_LABEL[service.status] || service.status || '-';

    renderExistingPhotos(Array.isArray(service.photos) ? service.photos : []);
    updateUploadButtonState();
}

function addPendingFiles(fileList) {
    if (!fileList || !fileList.length) return;

    const files = Array.from(fileList);
    for (const file of files) {
        if (!file.type?.startsWith('image/')) {
            toast.warning(`File ${file.name} bukan gambar`);
            continue;
        }
        stateFotoServis.pendingFiles.push(file);
    }

    document.getElementById('photo-input-camera').value = '';
    document.getElementById('photo-input-gallery').value = '';

    renderUploadPreview();
    updateUploadButtonState();
}

function renderUploadPreview() {
    const wrap = document.getElementById('upload-preview-wrap');
    const preview = document.getElementById('upload-preview');
    if (!wrap || !preview) return;

    stateFotoServis.previewUrls.forEach(url => URL.revokeObjectURL(url));
    stateFotoServis.previewUrls = [];

    if (!stateFotoServis.pendingFiles.length) {
        wrap.classList.add('hidden');
        preview.innerHTML = '';
        return;
    }

    wrap.classList.remove('hidden');

    preview.innerHTML = stateFotoServis.pendingFiles.map((file, idx) => {
        const url = URL.createObjectURL(file);
        stateFotoServis.previewUrls.push(url);

        return `
            <div class="relative rounded-lg overflow-hidden border border-outline-variant/20 aspect-square bg-surface-container-low">
                <img src="${url}" alt="preview" class="w-full h-full object-cover">
                <button type="button" class="absolute top-1 right-1 w-6 h-6 rounded-full bg-black/65 text-white text-xs font-bold" onclick="removePendingFile(${idx})">✕</button>
            </div>
        `;
    }).join('');
}

function removePendingFile(index) {
    stateFotoServis.pendingFiles.splice(index, 1);
    renderUploadPreview();
    updateUploadButtonState();
}

function clearPendingFiles() {
    stateFotoServis.pendingFiles = [];
    renderUploadPreview();
    updateUploadButtonState();
}

function updateUploadButtonState() {
    const btn = document.getElementById('btn-upload');
    if (!btn) return;

    const hasService = !!stateFotoServis.selectedService?.id;
    const hasFiles = stateFotoServis.pendingFiles.length > 0;
    btn.disabled = !(hasService && hasFiles);

    if (!hasService) {
        btn.textContent = 'Pilih Servis Terlebih Dahulu';
    } else if (!hasFiles) {
        btn.textContent = 'Pilih Foto untuk Diupload';
    } else {
        btn.textContent = `Upload ${stateFotoServis.pendingFiles.length} Foto ke Servis`;
    }
}

async function submitUploadFiles() {
    const serviceId = Number(stateFotoServis.selectedService?.id || 0);
    if (!serviceId) {
        toast.error('Pilih servis terlebih dahulu');
        return;
    }

    if (!stateFotoServis.pendingFiles.length) {
        toast.warning('Belum ada file yang dipilih');
        return;
    }

    const progressWrap = document.getElementById('upload-progress');
    const progressBar = document.getElementById('upload-progress-bar');
    const progressText = document.getElementById('upload-progress-text');
    const btn = document.getElementById('btn-upload');

    btn.disabled = true;
    progressWrap?.classList.remove('hidden');
    setProgress(0);

    let successCount = 0;
    for (let i = 0; i < stateFotoServis.pendingFiles.length; i++) {
        const file = stateFotoServis.pendingFiles[i];
        const fd = new FormData();
        fd.append('service_id', String(serviceId));
        fd.append('photo', file);

        const res = await api(`${BASE_URL}/api/service-photos.php`, {
            method: 'POST',
            body: fd,
        });

        if (res.success) {
            successCount += 1;
        } else {
            toast.warning(`Upload ${file.name} gagal: ${res.message || 'error'}`);
        }

        const pct = Math.round(((i + 1) / stateFotoServis.pendingFiles.length) * 100);
        setProgress(pct);
    }

    if (successCount > 0) {
        toast.success(`${successCount} foto berhasil diupload`);
    }

    clearPendingFiles();
    await loadServiceDetail(serviceId);
    await loadServiceList();

    setTimeout(() => {
        progressWrap?.classList.add('hidden');
        setProgress(0);
        updateUploadButtonState();
    }, 450);

    function setProgress(value) {
        if (progressBar) progressBar.style.width = `${value}%`;
        if (progressText) progressText.textContent = `${value}%`;
    }
}

function renderExistingPhotos(photos) {
    const wrap = document.getElementById('existing-photos');
    const countEl = document.getElementById('existing-photo-count');
    if (!wrap || !countEl) return;

    const photoList = Array.isArray(photos) ? photos : [];
    countEl.textContent = `${photoList.length} foto`;

    if (!photoList.length) {
        wrap.innerHTML = '<div class="text-xs text-on-surface-variant col-span-full">Belum ada foto.</div>';
        return;
    }

    wrap.innerHTML = photoList.map(path => `
        <div class="relative rounded-lg overflow-hidden border border-outline-variant/20 aspect-square group bg-surface-container-low">
            <img src="${BASE_URL}/${path}" alt="foto servis" class="w-full h-full object-cover cursor-pointer" onclick="window.open('${BASE_URL}/${path}', '_blank')">
            <button
                type="button"
                class="absolute top-1 right-1 w-6 h-6 rounded-full bg-black/65 text-white text-xs font-bold opacity-0 group-hover:opacity-100 transition-opacity"
                onclick="removeServicePhoto('${encodeURIComponent(path)}')"
            >✕</button>
        </div>
    `).join('');
}

function removeServicePhoto(encodedPath) {
    const serviceId = Number(stateFotoServis.selectedService?.id || 0);
    if (!serviceId) return;

    const path = decodeURIComponent(encodedPath);

    confirmAction('Hapus foto ini dari servis?', async () => {
        const res = await api(`${BASE_URL}/api/service-photos.php?service_id=${serviceId}`, {
            method: 'DELETE',
            body: { path },
        });

        if (!res.success) {
            toast.error(res.message || 'Gagal menghapus foto');
            return;
        }

        toast.success('Foto berhasil dihapus');
        await loadServiceDetail(serviceId);
        await loadServiceList();
    }, {
        title: 'Hapus Foto',
        confirmText: 'Ya, Hapus',
        danger: true,
    });
}

function clearSelectedService() {
    stateFotoServis.selectedServiceId = null;
    stateFotoServis.selectedService = null;
    clearPendingFiles();
    renderSelectedService();
    renderServiceList(stateFotoServis.services);
}

document.addEventListener('DOMContentLoaded', initUploadFotoPage);
