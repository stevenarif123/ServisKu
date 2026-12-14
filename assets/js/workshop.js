// =============================================================================
// ServisKu — Workshop Kanban + Detail Panel JS
// =============================================================================

// ── State ─────────────────────────────────────────────────────────────────────
let currentServiceId = null;
let dragItem = null;

const STATUS_ORDER = ['antrian', 'dicek', 'menunggu_part', 'dikerjakan', 'selesai', 'siap_diambil'];
const STATUS_LABELS = {
    antrian:       '📋 Antrian',
    dicek:         '🔍 Sedang Dicek',
    menunggu_part: '⏳ Menunggu Part',
    dikerjakan:    '🔧 Dikerjakan',
    selesai:       '✅ Selesai',
    siap_diambil:  '📦 Siap Diambil',
};

const STATUS_COLORS = {
    antrian:       'warning',
    dicek:         'info',
    menunggu_part: 'secondary',
    dikerjakan:    'primary',
    selesai:       'success',
    siap_diambil:  'success',
};

// ── Kanban Drag & Drop ────────────────────────────────────────────────────────
function initDragDrop() {
    document.querySelectorAll('.kanban-card').forEach(card => {
        card.setAttribute('draggable', 'true');

        card.addEventListener('dragstart', (e) => {
            dragItem = card;
            card.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.dataset.id);
        });

        card.addEventListener('dragend', () => {
            card.classList.remove('dragging');
            dragItem = null;
            document.querySelectorAll('.kanban-col').forEach(col => col.classList.remove('drag-over'));
        });
    });

    document.querySelectorAll('.kanban-col').forEach(col => {
        col.addEventListener('dragover', (e) => {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            document.querySelectorAll('.kanban-col').forEach(c => c.classList.remove('drag-over'));
            col.classList.add('drag-over');
        });

        col.addEventListener('dragleave', (e) => {
            if (!col.contains(e.relatedTarget)) col.classList.remove('drag-over');
        });

        col.addEventListener('drop', async (e) => {
            e.preventDefault();
            col.classList.remove('drag-over');
            if (!dragItem) return;

            const serviceId = parseInt(dragItem.dataset.id);
            const newStatus  = col.dataset.status;
            const oldStatus  = dragItem.dataset.status;

            if (newStatus === oldStatus) return;

            // Konfirmasi untuk status terminal
            if (newStatus === 'selesai' || newStatus === 'siap_diambil') {
                const confirm = await new Promise(resolve => {
                    confirmAction(
                        `Ubah status ke "${STATUS_LABELS[newStatus]}"?`,
                        () => resolve(true),
                        { title: 'Konfirmasi Status', confirmText: 'Ya, Ubah', danger: false }
                    );
                    // cancel returns false
                    setTimeout(() => resolve(false), 10000);
                });
                if (!confirm) return;
            }

            await updateStatus(serviceId, newStatus, null, dragItem, oldStatus, col);
        });
    });
}

async function updateStatus(serviceId, newStatus, message, cardEl, oldStatus, targetColEl, disposition = null) {
    const res = await api(`${BASE_URL}/api/services.php?action=status&id=${serviceId}`, {
        method: 'PUT',
        body: { status: newStatus, message, disposition }
    });

    if (!res.success) {
        toast.error(res.message || 'Gagal update status');
        return;
    }

    // Auto-find card and target column if not provided (e.g. from detail panel)
    if (!cardEl) {
        cardEl = document.querySelector(`.kanban-card[data-id="${serviceId}"]`);
    }
    if (!targetColEl) {
        targetColEl = document.querySelector(`.kanban-col[data-status="${newStatus}"]`);
    }
    if (cardEl && !oldStatus) {
        oldStatus = cardEl.dataset.status;
    }
    if (newStatus === 'batal') {
        cardEl?.remove();
        if (oldStatus) updateColumnCount(oldStatus, -1);
        if (currentServiceId === serviceId) closeDetailPanel();
    }

    // Pindahkan card ke kolom baru di DOM (tanpa reload)
    if (cardEl && targetColEl) {
        const body = targetColEl.querySelector('.kanban-body');
        if (body) {
            cardEl.dataset.status = newStatus;
            // Update badge di card
            const badge = cardEl.querySelector('.card-status');
            if (badge) {
                badge.textContent   = STATUS_LABELS[newStatus] || newStatus;
                badge.className     = `badge badge-${STATUS_COLORS[newStatus] || 'secondary'} card-status`;
            }

            // Remove empty indicator if exists
            const emptyInd = body.querySelector('.empty-indicator');
            if (emptyInd) emptyInd.remove();
            
            body.prepend(cardEl);
            body.classList.remove('empty');
        }
        if (oldStatus) updateColumnCount(oldStatus, -1);
        updateColumnCount(newStatus, +1);
    }

    toast.success(res.message);

    filterKanban();
    // Tampilkan konfirmasi kirim WA via gateway (bukan auto-send, bukan buka wa.me)
    if (WORKSHOP_USER.waEnabled && res.data?.wa_link) {
        // wa_link berisi pesan yang sudah di-format, kita extract phone dan kirim via gateway
        const phone = res.data?.customer_phone || '';
        const statusLabel = STATUS_LABELS[newStatus] || newStatus;
        if (phone) {
            setTimeout(() => {
                showWASendConfirm(serviceId, newStatus, statusLabel, phone);
            }, 500);
        }
    }

    // Refresh detail panel jika sedang terbuka
    if (currentServiceId === serviceId) {
        loadServiceDetail(serviceId);
    }
}

function updateColumnCount(status, delta) {
    const col = document.querySelector(`.kanban-col[data-status="${status}"]`);
    if (!col) return;
    const badge = col.querySelector('.col-count') || document.getElementById(`count-${status}`);
    const newCount = Math.max(0, (parseInt(badge?.textContent) || 0) + delta);
    if (badge) badge.textContent = newCount;

    // Tambah indikator Kosong jika sudah 0
    const body = col.querySelector('.kanban-body');
    if (body && newCount === 0) {
        if (!body.querySelector('.empty-indicator')) {
            const emptyDiv = document.createElement('div');
            emptyDiv.className = 'flex items-center justify-center py-8 text-on-surface-variant text-xs font-semibold opacity-60 empty-indicator';
            emptyDiv.textContent = 'Kosong';
            body.appendChild(emptyDiv);
            body.classList.add('empty');
        }
    }
}

// ── Kanban Horizontal Scroll UX ──────────────────────────────────────────────
function initKanbanScrollUX() {
    const board = document.getElementById('kanban-board');
    if (!board) return;
    const track = board.querySelector('.kanban-scroll-track');
    const baseTrackPaddingRight = track
        ? (parseFloat(window.getComputedStyle(track).paddingRight || '0') || 0)
        : 0;

    const syncTrackWidth = () => {
        if (!track) return;
        const cols = Array.from(track.querySelectorAll('.kanban-col'));
        if (!cols.length) return;

        const trackStyle = window.getComputedStyle(track);
        const gap =
            parseFloat(trackStyle.columnGap || '0') ||
            parseFloat(trackStyle.gap || '0') ||
            0;
        const paddingLeft = parseFloat(trackStyle.paddingLeft || '0') || 0;
        const paddingRight = parseFloat(trackStyle.paddingRight || '0') || 0;

        const columnsWidth = cols.reduce((total, col) => {
            return total + col.getBoundingClientRect().width;
        }, 0);

        const totalWidth = columnsWidth + (Math.max(cols.length - 1, 0) * gap) + paddingLeft + paddingRight;
        track.style.width = `${Math.ceil(totalWidth)}px`;
    };

    const ensureLastColumnReachable = () => {
        if (!track) return;
        const lastCol = track.querySelector('.kanban-col:last-of-type');
        if (!lastCol) return;

        const previousLeft = board.scrollLeft;
        board.scrollLeft = board.scrollWidth;

        const boardRect = board.getBoundingClientRect();
        const lastRect = lastCol.getBoundingClientRect();
        const hiddenRight = Math.ceil(lastRect.right - boardRect.right);

        board.scrollLeft = previousLeft;

        if (hiddenRight > 0) {
            const extraPad = baseTrackPaddingRight + hiddenRight + 24;
            track.style.paddingRight = `${Math.ceil(extraPad)}px`;
            syncTrackWidth();
        }
    };

    const hasHorizontalOverflow = () => (board.scrollWidth - board.clientWidth) > 1;

    const clampScroll = () => {
        const maxScrollLeft = Math.max(0, board.scrollWidth - board.clientWidth);
        if (board.scrollLeft < 0) board.scrollLeft = 0;
        if (board.scrollLeft > maxScrollLeft) board.scrollLeft = maxScrollLeft;
    };

    const shouldRouteWheelToBoard = (event) => {
        if (!hasHorizontalOverflow()) return false;
        if (Math.abs(event.deltaX) > Math.abs(event.deltaY)) return false;

        const targetEl = event.target instanceof Element ? event.target : null;
        const innerColumnScroller = targetEl?.closest('.kanban-body');
        if (!innerColumnScroller) return true;

        const atTop = innerColumnScroller.scrollTop <= 0;
        const atBottom =
            innerColumnScroller.scrollTop + innerColumnScroller.clientHeight >=
            innerColumnScroller.scrollHeight - 1;

        // Jika kolom masih bisa di-scroll vertikal, jangan hijack wheel.
        if (event.deltaY < 0 && !atTop) return false;
        if (event.deltaY > 0 && !atBottom) return false;

        return true;
    };

    board.addEventListener('wheel', (event) => {
        if (!shouldRouteWheelToBoard(event)) return;
        event.preventDefault();
        board.scrollLeft += event.deltaY;
    }, { passive: false });

    // Mouse drag-to-pan di area kosong board (tidak mengganggu drag card).
    let isPointerDown = false;
    let isPanning = false;
    let startX = 0;
    let startScrollLeft = 0;

    board.addEventListener('pointerdown', (event) => {
        if (!hasHorizontalOverflow()) return;
        if (event.pointerType === 'touch') return;
        if (event.button !== 0) return;
        const targetEl = event.target instanceof Element ? event.target : null;
        if (targetEl?.closest('.kanban-card, button, a, input, select, textarea, [role="button"]')) return;

        isPointerDown = true;
        isPanning = false;
        startX = event.clientX;
        startScrollLeft = board.scrollLeft;
        board.setPointerCapture?.(event.pointerId);
    });

    board.addEventListener('pointermove', (event) => {
        if (!isPointerDown) return;
        const deltaX = event.clientX - startX;

        if (!isPanning && Math.abs(deltaX) > 6) {
            isPanning = true;
            board.classList.add('is-panning');
        }

        if (!isPanning) return;

        event.preventDefault();
        board.scrollLeft = startScrollLeft - deltaX;
    });

    const finishPan = (event) => {
        if (!isPointerDown) return;
        isPointerDown = false;
        isPanning = false;
        board.classList.remove('is-panning');
        if (typeof event.pointerId === 'number') {
            try {
                board.releasePointerCapture?.(event.pointerId);
            } catch (_) {
                // ignore: pointer might not be captured in some browsers
            }
        }
        clampScroll();
    };

    board.addEventListener('pointerup', finishPan);
    board.addEventListener('pointercancel', finishPan);
    board.addEventListener('pointerleave', finishPan);

    const recalcBoardLayout = () => {
        syncTrackWidth();
        ensureLastColumnReachable();
        clampScroll();
    };

    window.addEventListener('resize', recalcBoardLayout);

    // Reset posisi awal agar kolom pertama (Antrian) selalu terlihat saat load.
    board.scrollLeft = 0;

    recalcBoardLayout();
    requestAnimationFrame(recalcBoardLayout);

    if (document.fonts?.ready) {
        document.fonts.ready.then(recalcBoardLayout).catch(() => {
            /* noop */
        });
    }
}

// ── Detail Panel ──────────────────────────────────────────────────────────────
async function loadServiceDetail(id) {
    currentServiceId = id;
    const panel = document.getElementById('detail-panel');
    const content = document.getElementById('detail-content');

    toggleWorkPanel(true);
    panel?.classList.add('translate-x-0');
    panel?.classList.remove('translate-x-full');
    content.innerHTML = `
        <div class="flex flex-col items-center justify-center p-16 h-full space-y-4">
            <div class="w-12 h-12 border-4 border-primary border-t-transparent rounded-full animate-spin"></div>
            <div class="text-sm font-bold text-on-surface-variant animate-pulse">Memuat data...</div>
        </div>
    `;

    const res = await api(`${BASE_URL}/api/services.php?action=detail&id=${id}`);
    if (id!==currentServiceId) return;
    if (!res.success) {
        content.innerHTML = `
            <div class="p-16 flex flex-col items-center justify-center h-full text-center">
                <div class="w-16 h-16 bg-error/10 text-error rounded-full flex items-center justify-center mb-4">
                    <span class="material-symbols-outlined text-3xl">error</span>
                </div>
                <h3 class="text-lg font-bold text-on-surface mb-1">Gagal memuat detail</h3>
                <p class="text-on-surface-variant text-sm">${escHtml(res.message)}</p>
            </div>
        `;
        return;
    }

    if (currentServiceId!==id) return;
    const s    = res.data;
    const unit = ((s.device_brand || '') + ' ' + (s.device_model || '')).trim() || s.device_type;
    let photos = [];
    if (Array.isArray(s.photos)) {
        photos = s.photos;
    } else if (typeof s.photos === 'string' && s.photos.trim() !== '') {
        try {
            const decoded = JSON.parse(s.photos);
            if (Array.isArray(decoded)) photos = decoded;
        } catch (_) {
            photos = [];
        }
    }
    photos = photos.filter(p => typeof p === 'string' && p.trim() !== '');
    const uploadPhotoUrl = `${BASE_URL}/upload-foto.php?service_id=${s.id}`;

    content.innerHTML = `
    <div class="p-6">
        <div class="flex justify-between items-start mb-6">
            <div>
                <div class="text-2xl font-mono font-bold text-primary tracking-tight">${escHtml(s.service_number)}</div>
                <div class="text-sm font-bold text-on-surface mt-1">${escHtml(unit)}</div>
            </div>
            <span class="px-3 py-1 bg-surface-container border border-outline-variant/30 rounded-xl text-xs font-bold shadow-sm">${STATUS_LABELS[s.status] || s.status}</span>
        </div>

        <div class="bg-surface-container-low border border-outline-variant/20 p-4 rounded-2xl mb-6 shadow-sm">
            <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Pelanggan</div>
            <div class="font-bold text-on-surface text-base">${escHtml(s.customer_name)}</div>
            <div class="text-on-surface-variant text-sm mt-0.5 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">call</span> ${escHtml(s.customer_phone)}</div>
        </div>

        <div class="grid grid-cols-2 gap-4 mb-6">
            <div class="bg-surface-container-lowest border border-outline-variant/10 p-3 rounded-xl shadow-sm">
                <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Masuk</div>
                <div class="text-sm font-bold text-on-surface">${s.created_at?.substring(0,10)}</div>
            </div>
            <div class="bg-surface-container-lowest border border-outline-variant/10 p-3 rounded-xl shadow-sm">
                <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Prioritas</div>
                <div class="text-sm font-bold flex items-center gap-1 ${s.priority === 'urgent' ? 'text-status-danger' : 'text-on-surface'}">${s.priority === 'urgent' ? '<span class="material-symbols-outlined text-[14px]">error</span> Urgent' : s.priority === 'low' ? '<span class="material-symbols-outlined text-[14px]">arrow_downward</span> Rendah' : 'Normal'}</div>
            </div>
            <div class="bg-surface-container-lowest border border-outline-variant/10 p-3 rounded-xl shadow-sm">
                <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Teknisi</div>
                <div class="text-sm font-bold text-on-surface flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">engineering</span> ${s.technician_name || 'Unassigned'}</div>
            </div>
            <div class="bg-surface-container-lowest border border-outline-variant/10 p-3 rounded-xl shadow-sm">
                <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-1">Est. Biaya</div>
                <div class="text-sm font-bold text-status-success">${s.estimated_cost > 0 ? 'Rp ' + Number(s.estimated_cost).toLocaleString('id-ID') : 'Belum dicek'}</div>
            </div>
        </div>

        <div class="mb-6">
            <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">report</span> Keluhan</div>
            <div class="bg-status-warning/10 border border-status-warning/20 p-4 rounded-xl text-sm font-medium text-on-surface leading-relaxed shadow-sm">
                ${escHtml(s.complaint)}
            </div>
        </div>

        ${s.initial_diagnosis ? `
        <div class="mb-6">
            <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">medical_services</span> Diagnosa Awal</div>
            <div class="bg-surface-container border border-outline-variant/20 p-4 rounded-xl text-sm leading-relaxed text-on-surface">
                ${escHtml(s.initial_diagnosis)}
            </div>
        </div>` : ''}

        <!-- Status Changer -->
        <div class="mb-6 bg-surface-container-low p-4 rounded-2xl border border-outline-variant/20 shadow-sm">
            <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-3 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">swap_horiz</span> Ubah Status</div>
            <div class="flex flex-wrap gap-2">
                ${nextActions(s).map(st =>
                    `<button class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all shadow-sm ${s.status === st ? 'bg-primary text-on-primary border border-transparent shadow-[0_4px_10px_-2px_rgba(60,96,138,0.4)]' : 'bg-surface-container-lowest text-on-surface hover:bg-surface-container hover:border-outline-variant/50 border border-outline-variant/20'}"
                        onclick="changeStatus(${s.id}, '${st}')" data-status="${st}">
                        ${STATUS_LABELS[st]}
                    </button>`
                ).join('')}
                ${s.payment_status === 'belum_bayar' && !['batal','diambil'].includes(s.status) ?
                    `<button class="px-3 py-1.5 rounded-lg text-xs font-bold text-status-danger border border-status-danger/30"
                        onclick="changeStatus(${s.id}, 'batal')" data-status="batal">Batalkan servis</button>` : ''}
            </div>
        </div>

        ${workflowHistory(s)}

        <!-- Assign Teknisi -->
        <div class="mb-6" id="assign-section" ${WORKSHOP_USER.role==='teknisi'?'hidden':''}>
            <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-2 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">person_add</span> Assign Teknisi</div>
            <div class="flex gap-2">
                <select id="tech-select" class="flex-1 px-3 py-2 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-2 focus:ring-primary/20 rounded-xl text-sm outline-none transition-all cursor-pointer">
                    <option value="">— Tidak ada —</option>
                    ${(window.TECHNICIANS || []).map(t =>
                        `<option value="${t.id}" ${s.technician_id == t.id ? 'selected' : ''}>${escHtml(t.full_name)}</option>`
                    ).join('')}
                </select>
                <button class="px-4 py-2 bg-surface-container text-on-surface rounded-xl text-xs font-bold shadow-sm hover:bg-surface-container-high border border-outline-variant/20 transition-all" onclick="assignTech(${s.id})">Simpan</button>
            </div>
        </div>

        <!-- Parts -->
        <div class="mb-6 border border-outline-variant/20 rounded-2xl p-4 bg-surface-container-lowest shadow-sm" id="parts-section">
            <div class="flex justify-between items-center mb-4">
                <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">build</span> Spare Part</div>
                <button ${s.payment_status !== 'belum_bayar' || !mayDiagnose(s) || s.workflow.estimates[0]?.decision!=='approved' || !['dicek','menunggu_part','dikerjakan'].includes(s.status) ? 'hidden' : ''} class="w-7 h-7 bg-primary text-on-primary rounded-lg shadow-sm font-bold flex items-center justify-center hover:bg-primary-dim transition-all" onclick="openAddPart(${s.id})" title="Pesan part">
                    <span class="material-symbols-outlined text-[16px]">add</span>
                </button>
            </div>
            <div id="parts-list" class="space-y-3">
                ${renderPartsList(s.parts || [], s)}
            </div>
            <div class="mt-4 pt-3 border-t border-outline-variant/10 text-right flex items-center justify-between">
                <span class="text-xs font-bold text-on-surface-variant">Total Parts:</span>
                <strong id="parts-total" class="font-bold text-primary">Rp ${Number(
                    (s.parts || []).reduce((sum, p) => sum + p.sell_price * p.quantity, 0)
                ).toLocaleString('id-ID')}</strong>
            </div>
        </div>

        <!-- Tagihan & Jasa -->
        <div class="mb-6 bg-surface-container-low border border-outline-variant/20 rounded-2xl p-4 shadow-sm">
            <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-4 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">payments</span> Biaya Jasa & Total Tagihan</div>
            
            <div class="flex justify-between items-center mb-4">
                <label class="text-xs font-medium text-on-surface">Biaya Jasa Servis</label>
                <div class="flex gap-2 items-center">
                    <input type="text" id="service-fee" class="w-32 px-3 py-1.5 bg-surface-container border border-outline-variant/30 focus:border-primary focus:ring-2 focus:ring-primary/20 text-right rounded-lg text-sm font-bold text-primary outline-none transition-all shadow-sm" data-rupiah
                           value="${s.service_fee > 0 ? Number(s.service_fee).toLocaleString('id-ID') : ''}" placeholder="0">
                    <button class="px-3 py-1.5 bg-surface-container-high border border-outline-variant/20 rounded-lg text-xs font-bold hover:bg-outline-variant/10 transition-colors shadow-sm" onclick="saveFee(${s.id})">Set</button>
                </div>
            </div>
            
            <div class="flex justify-between items-center pt-3 border-t border-outline-variant/10">
                <label class="text-xs font-bold text-on-surface">Total Keseluruhan</label>
                <div class="text-xl font-black text-status-success align-right" id="total-bill">
                    Rp ${Number(s.total_bill || 0).toLocaleString('id-ID')}
                </div>
            </div>
        </div>

        <!-- Foto -->
        <div class="mb-6">
            <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-3 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">photo_camera</span> Foto Fisik</div>
            ${photos.length > 0 ? `
            <div class="flex flex-wrap gap-2 mb-3">
                ${photos.map(p => `
                <div class="w-16 h-16 rounded-xl border border-outline-variant/20 overflow-hidden shadow-sm cursor-pointer hover:opacity-80 transition-opacity">
                    <img src="${BASE_URL}/${p}" onclick="window.open('${BASE_URL}/${p}','_blank')" title="Perbesar" class="w-full h-full object-cover">
                </div>`).join('')}
            </div>` : `
            <div class="text-xs text-status-warning bg-status-warning-bg border border-status-warning/30 rounded-xl px-3 py-2 mb-3 flex items-center gap-1">
                <span class="material-symbols-outlined text-[14px]">warning</span>
                Belum ada foto kondisi fisik untuk servis ini.
            </div>`}
            <a href="${uploadPhotoUrl}" class="inline-flex items-center gap-1 px-3 py-2 rounded-lg text-xs font-bold bg-primary/10 text-primary hover:bg-primary/20 transition-colors">
                <span class="material-symbols-outlined text-[14px]">add_a_photo</span>
                Upload Foto dari HP
            </a>
        </div>

        <!-- Logs -->
        <div class="mb-8">
            <div class="text-[10px] font-bold text-on-surface-variant uppercase tracking-widest mb-4 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">history</span> Riwayat Servis</div>
            <div class="relative pl-4 space-y-4 before:absolute before:inset-y-0 before:left-[7px] before:w-px before:bg-outline-variant/20">
                ${(s.logs || []).slice(0, 10).map(l =>
                    `<div class="relative text-sm">
                        <span class="absolute -left-[19.5px] top-1.5 w-2 h-2 rounded-full bg-primary ring-4 ring-surface-container-lowest"></span>
                        <div class="text-xs font-bold text-primary mb-0.5">${l.created_at?.substring(0,16) || ''}</div>
                        <div class="text-on-surface mb-0.5 font-medium leading-tight">${escHtml(l.message || l.type)}</div>
                        <div class="text-xs text-on-surface-variant italic">oleh ${escHtml(l.user_name || '')}</div>
                    </div>`
                ).join('') || '<div class="text-sm text-on-surface-variant italic pl-2">Belum ada riwayat</div>'}
            </div>
        </div>

    </div>

    <!-- Sticky Bottom Actions -->
    <div class="sticky bottom-0 bg-surface-container-low/80 backdrop-blur-md border-t border-outline-variant/20 p-4 flex flex-wrap gap-2 shadow-[0_-4px_15px_-3px_rgba(0,0,0,0.05)]">
        ${['admin','kasir'].includes(WORKSHOP_USER.role) ? `
        <a href="${BASE_URL}/kasir.php?service_id=${s.id}" class="flex-1 py-3 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold flex items-center justify-center gap-2 transition-all shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)]">
            <span class="material-symbols-outlined text-[18px]">point_of_sale</span> Bayar
        </a>` : ''}
        ${(s.wa_chat_link || s.wa_link) ? `
        <a href="${escHtml(s.wa_chat_link || s.wa_link)}" target="_blank" class="flex-1 py-3 bg-[#25D366]/10 text-[#25D366] hover:bg-[#25D366]/20 border border-[#25D366]/20 rounded-xl font-bold flex items-center justify-center gap-2 transition-colors">
            <span class="material-symbols-outlined text-[18px]">chat</span> Chat WA
        </a>` : ''}
        <a href="${uploadPhotoUrl}" class="w-12 py-3 bg-primary/10 hover:bg-primary/20 border border-primary/20 rounded-xl flex items-center justify-center text-primary transition-colors tooltip" title="Upload Foto HP">
            <span class="material-symbols-outlined text-[18px]">add_a_photo</span>
        </a>
        <a href="${BASE_URL}/cetak-nota.php?id=${s.id}" target="_blank" class="w-12 py-3 bg-surface-container hover:bg-surface-container-high border border-outline-variant/20 rounded-xl flex items-center justify-center text-on-surface-variant transition-colors tooltip" title="Cetak Nota">
            <span class="material-symbols-outlined text-[18px]">print</span>
        </a>
    </div>
    `;

    initRupiahInputs();
    bindWorkflow(s,content);
}

function renderPartsList(parts, service) {
    const open = mayDiagnose(service) && ['dicek','menunggu_part','dikerjakan'].includes(service.status);
    const editable = open && service.payment_status === 'belum_bayar';
    const canInstall = open && service.status==='dikerjakan' && ['belum_bayar','dp'].includes(service.payment_status);
    if (!parts.length) return '<div class="text-sm text-on-surface-variant italic font-medium">Belum ada part dimasukkan</div>';
    return parts.map(p => `
    <div class="flex justify-between items-center py-3 border-b border-outline-variant/10 last:border-0 group" data-id="${p.id}">
        <div class="flex-1">
            <div class="text-sm font-bold text-on-surface">${escHtml(p.part_name)}</div>
            <div class="text-xs text-on-surface-variant">${service.payment_status === 'lunas' ? 'Terjual' : p.stock_state === 'terpasang' ? 'Terpasang' : p.stock_state === 'dipesan' ? 'Dipesan' : 'Perlu diperiksa'}</div>
            ${p.used_sn ? `<div class="text-[10px] font-mono text-on-surface-variant bg-surface-container w-fit px-1.5 py-0.5 rounded mt-1">SN: ${escHtml(p.used_sn)}</div>` : ''}
        </div>
        <div class="text-right flex-shrink-0 px-4">
            <div class="text-xs font-bold text-on-surface">x${p.quantity} @ Rp ${Number(p.sell_price).toLocaleString('id-ID')}</div>
            <div class="text-[10px] font-bold text-on-surface-variant mt-0.5">= Rp ${Number(p.sell_price * p.quantity).toLocaleString('id-ID')}</div>
        </div>
        ${canInstall && p.stock_state === 'dipesan' && !Number(p.is_promo_item) ? `<button class="px-2 py-1 mr-2 rounded-lg text-xs bg-primary/10 text-primary font-bold" onclick="installPart(${currentServiceId}, ${p.id})">Pasang</button>` : ''}
        ${editable && p.stock_state ? `<button class="w-8 h-8 rounded-lg flex items-center justify-center text-status-danger bg-status-danger/10 hover:bg-status-danger hover:text-on-error transition-colors" title="Hapus" onclick="removePart(${currentServiceId}, ${p.id}, ${p.stock_state === 'terpasang'})">
            <span class="material-symbols-outlined text-[16px]">delete</span>
        </button>` : ''}
    </div>`
    ).join('');
}

function closeDetailPanel() {
    toggleWorkPanel(false);
    const panel = document.getElementById('detail-panel');
    panel?.classList.remove('translate-x-0');
    panel?.classList.add('translate-x-full');
    currentServiceId = null;
}

// ── Status Change ─────────────────────────────────────────────────────────────
function changeStatus(id, newStatus) {
    // Batal butuh konfirmasi
    if (newStatus === 'batal') {
        confirmAction('Pastikan part terpasang sudah dilepas untuk karantina. Batalkan servis dan bebaskan reservasi yang belum dipasang?', async () => {
            await updateStatus(id, newStatus, 'Servis dibatalkan', null, null, null, 'karantina');
        }, { danger: true, title: 'Batalkan Servis', confirmText: 'Ya, Batalkan' });
        return;
    }
    // Langsung update
    return updateStatus(id, newStatus, null, null, null, null);
}

// ── Assign Teknisi ─────────────────────────────────────────────────────────────
async function assignTech(serviceId) {
    const techId = document.getElementById('tech-select').value;
    const res    = await api(`${BASE_URL}/api/services.php?action=assign&id=${serviceId}`, {
        method: 'PUT', body: { technician_id: techId || null }
    });
    if (res.success) {
        const card=document.querySelector('.kanban-card[data-id="'+serviceId+'"]');
        if (card) {
            card.dataset.tech=techId || '0';
            card.dataset.owner=TECHNICIANS.find(t=>String(t.id)===techId)?.full_name || '';
            filterKanban();
        }
        toast.success('Teknisi ditugaskan');
        await loadServiceDetail(serviceId);
    }
    else toast.error(res.message);
}

// ── Parts Management ──────────────────────────────────────────────────────────
function openAddPart(serviceId) {
    document.getElementById('modal-add-part-service-id').value = serviceId;
    document.getElementById('part-search-input').value = '';
    hidePartSearchResults();
    document.getElementById('selected-part-id').value = '';
    document.getElementById('selected-part-name').textContent = '— Belum dipilih —';
    document.getElementById('part-qty').value = '1';
    document.getElementById('part-qty').readOnly = false;
    document.getElementById('part-sell-price').value = '';
    document.getElementById('part-sn').value = '';
    document.getElementById('sn-field').classList.add('hidden');
    openModal('modal-add-part');
    setTimeout(() => document.getElementById('part-search-input').focus(), 300);
}

let partSearchTimeout = null;
let partSearchData = [];

function hidePartSearchResults() {
    const results = document.getElementById('part-search-results');
    if (!results) return;
    results.innerHTML = '';
    results.classList.add('hidden');
}

function searchParts(q) {
    clearTimeout(partSearchTimeout);
    const results = document.getElementById('part-search-results');
    const term = String(q || '').trim();
    if (term.length < 2) {
        hidePartSearchResults();
        return;
    }

    results.classList.remove('hidden');
    results.innerHTML = `
        <div class="px-3 py-2.5 text-xs text-on-surface-variant flex items-center gap-2">
            <span class="material-symbols-outlined text-[16px] animate-spin">refresh</span>
            Mencari spare part...
        </div>
    `;

    partSearchTimeout = setTimeout(async () => {
        const res = await api(`${BASE_URL}/api/inventory.php?action=search`, { params: { q: term } });
        if (!res.success || !res.data.length) {
            results.innerHTML = `
                <div class="px-3 py-2.5 text-xs text-on-surface-variant">
                    Tidak ada part ditemukan
                </div>
            `;
            return;
        }

        partSearchData = Array.isArray(res.data) ? res.data : [];
        results.innerHTML = partSearchData.map((item, idx) => `
            <button
                type="button"
                class="w-full text-left px-3 py-2.5 border-b border-outline-variant/10 last:border-b-0 hover:bg-surface-container-low transition-colors"
                data-part-index="${idx}"
            >
                <div class="text-sm font-semibold text-on-surface">${escHtml(item.name)}</div>
                <div class="text-xs text-on-surface-variant mt-0.5">
                    Stok: ${Number(item.stock)} ${escHtml(item.unit || 'pcs')} ·
                    Harga: Rp ${Number(item.sell_price || 0).toLocaleString('id-ID')} ·
                    ${escHtml(item.category || '-')}
                </div>
            </button>`
        ).join('');

        results.querySelectorAll('[data-part-index]').forEach(btn => {
            btn.addEventListener('click', () => {
                const idx = parseInt(btn.dataset.partIndex, 10);
                const item = partSearchData[idx];
                if (item) selectPart(item);
            });
        });
    }, 250);
}

function selectPart(item) {
    const hasSerial = Number(item?.has_serial || 0) === 1;
    document.getElementById('part-qty').readOnly = hasSerial;
    if (hasSerial) document.getElementById('part-qty').value = '1';
    document.getElementById('part-sn').value = '';
    document.getElementById('selected-part-id').value = item.id;
    document.getElementById('selected-part-name').textContent = `${item.name} (stok: ${item.stock} ${item.unit || 'pcs'})`;
    document.getElementById('part-sell-price').value = Number(item.sell_price || 0).toLocaleString('id-ID');
    document.getElementById('part-search-input').value = item.name;
    document.getElementById('sn-field').classList.toggle('hidden', !hasSerial);
    hidePartSearchResults();
}

async function submitAddPart() {
    const serviceId   = parseInt(document.getElementById('modal-add-part-service-id').value);
    const inventoryId = parseInt(document.getElementById('selected-part-id').value);
    const qty         = Number(document.getElementById('part-qty').value);
    const priceRaw    = document.getElementById('part-sell-price').value.replace(/[^0-9]/g, '');
    const sellPrice   = parseFloat(priceRaw) || 0;
    const usedSN      = document.getElementById('part-sn').value.trim();
    const btn         = document.getElementById('btn-add-part');

    if (!inventoryId) { toast.error('Pilih spare part terlebih dahulu'); return; }
    if (!Number.isInteger(qty) || qty <= 0) { toast.error('Jumlah harus berupa bilangan bulat positif.'); return; }
    if (document.getElementById('part-qty').readOnly && !usedSN) { toast.error('Masukkan nomor seri unit.'); return; }

    btn.disabled = true; btn.textContent = 'Menyimpan...';
    const res = await api(`${BASE_URL}/api/service-details.php?service_id=${serviceId}`, {
        method: 'POST', body: { inventory_id: inventoryId, quantity: qty, sell_price: sellPrice, used_sn: usedSN }
    });
    btn.disabled = false; btn.textContent = 'Tambahkan';

    if (res.success) {
        toast.success(res.message);
        closeModal('modal-add-part');
        loadServiceDetail(serviceId);
    } else {
        toast.error(res.message);
    }
}

document.addEventListener('click', (e) => {
    if (!e.target.closest('#part-search-input') && !e.target.closest('#part-search-results')) {
        hidePartSearchResults();
    }
});

function installPart(serviceId, detailId) {
    confirmAction('Tandai part sudah dipasang? Jika dibatalkan, part akan masuk karantina.', async () => {
        const res = await api(`${BASE_URL}/api/service-details.php?action=install&service_id=${serviceId}&detail_id=${detailId}`, { method: 'POST' });
        if (!res.success) return toast.error(res.message);
        toast.success(res.message);
        loadServiceDetail(serviceId);
    });
}

async function removePart(serviceId, detailId, installed) {
    confirmAction(installed ? 'Lepas part dan pindahkan ke karantina?' : 'Lepaskan reservasi part ini?', async () => {
        const res = await api(`${BASE_URL}/api/service-details.php?service_id=${serviceId}&detail_id=${detailId}`, {
            method: 'DELETE'
        });
        if (res.success) {
            toast.success(res.message);
            loadServiceDetail(serviceId);
        } else {
            toast.error(res.message);
        }
    }, { danger: true });
}

// ── Service Fee ───────────────────────────────────────────────────────────────
async function saveFee(serviceId) {
    const raw = document.getElementById('service-fee').value.replace(/[^0-9]/g, '');
    const fee = parseFloat(raw) || 0;
    const res = await api(`${BASE_URL}/api/services.php?id=${serviceId}`, {
        method: 'PUT', body: { service_fee: fee }
    });
    if (res.success) {
        toast.success('Biaya jasa disimpan');
        loadServiceDetail(serviceId);
    } else toast.error(res.message);
}

// ── WA Prompt ─────────────────────────────────────────────────────────────────
function showWAPrompt(waLink, title) {
    const id = 'wa-prompt-' + Date.now();
    const el = document.createElement('div');
    el.className = 'hidden fixed inset-0 z-[1000] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none';
    el.id = id;
    el.innerHTML = `
        <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col transform scale-95 transition-transform duration-300">
            <div class="p-5 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
                <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#25D366] bg-[#25D366]/10 rounded-full p-1.5" style="font-size:18px;">chat</span> 
                    Kirim Notifikasi WA?
                </h3>
                <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('${id}')">
                    <span class="material-symbols-outlined text-lg">close</span>
                </button>
            </div>
            <div class="p-6">
                <p class="font-semibold text-on-surface">${escHtml(title)}</p>
                <p class="text-on-surface-variant text-sm mt-2 leading-relaxed">Klik tombol di bawah untuk membuka WhatsApp dan kirim pesan otomatis ke pelanggan.</p>
            </div>
            <div class="p-4 border-t border-outline-variant/20 bg-surface-container flex justify-end gap-3 rounded-b-2xl">
                <button class="px-5 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-lowest hover:bg-surface-container border border-outline-variant/30 transition-colors shadow-sm" onclick="closeModal('${id}')">Nanti Saja</button>
                <a href="${escHtml(waLink)}" target="_blank" class="px-5 py-2.5 bg-[#25D366] hover:bg-[#20BE5C] text-white rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(37,211,102,0.4)] transition-all flex items-center gap-2" onclick="closeModal('${id}')">
                    <span class="material-symbols-outlined text-[18px]">send</span> Buka WhatsApp
                </a>
            </div>
        </div>
        <style>
            #${id}.open { opacity: 1; pointer-events: auto; }
            #${id}.open > div { transform: scale(1); }
        </style>`;
    document.body.appendChild(el);
    openModal(id);
}

// ── WA Send via Gateway (konfirmasi dulu, kirim otomatis via backend) ─────────
function showWASendConfirm(serviceId, newStatus, statusLabel, phone) {
    const id = 'wa-send-' + Date.now();
    const el = document.createElement('div');
    el.className = 'hidden fixed inset-0 z-[1000] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none';
    el.id = id;
    el.innerHTML = `
        <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col transform scale-95 transition-transform duration-300">
            <div class="p-5 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
                <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#25D366] bg-[#25D366]/10 rounded-full p-1.5" style="font-size:18px;">chat</span> 
                    Kirim Notifikasi WA?
                </h3>
                <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('${id}')">
                    <span class="material-symbols-outlined text-lg">close</span>
                </button>
            </div>
            <div class="p-6">
                <p class="font-semibold text-on-surface">Status: ${escHtml(statusLabel)}</p>
                <p class="text-on-surface-variant text-sm mt-2">Kirim pesan notifikasi ke pelanggan via WhatsApp Gateway?</p>
                <p class="text-xs text-on-surface-variant mt-1 font-mono">+${escHtml(phone)}</p>
            </div>
            <div class="p-4 border-t border-outline-variant/20 bg-surface-container flex justify-end gap-3 rounded-b-2xl">
                <button class="px-5 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-lowest hover:bg-surface-container border border-outline-variant/30 transition-colors shadow-sm" onclick="closeModal('${id}')">Nanti Saja</button>
                <button id="btn-wa-send-${id}" class="px-5 py-2.5 bg-[#25D366] hover:bg-[#20BE5C] text-white rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(37,211,102,0.4)] transition-all flex items-center gap-2" onclick="doSendWA('${id}', ${serviceId}, '${newStatus}')">
                    <span class="material-symbols-outlined text-[18px]">send</span> Kirim WA
                </button>
            </div>
        </div>
        <style>
            #${id}.open { opacity: 1; pointer-events: auto; }
            #${id}.open > div { transform: scale(1); }
        </style>`;
    document.body.appendChild(el);
    openModal(id);
}

async function doSendWA(modalId, serviceId, status) {
    const btn = document.getElementById(`btn-wa-send-${modalId}`);
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span> Mengirim...'; }

    try {
        const res = await api(`${BASE_URL}/api/wa-send-status.php`, {
            method: 'POST',
            body: { service_id: serviceId, status: status }
        });

        if (res.success) {
            toast.success('Permintaan tercatat. Periksa status di Antrean WA.');
        } else {
            toast.error(res.message || 'Gagal kirim WA');
        }
    } catch (e) {
        toast.error('Error: ' + e.message);
    }

    closeModal(modalId);
}

// ── Filter & Search Kanban ────────────────────────────────────────────────────
function filterKanban() {
    const q = document.getElementById('kanban-search').value.toLowerCase().trim();
    const status = document.getElementById('work-status');
    const tech = document.getElementById('work-tech').value;
    const list = document.getElementById('work-list');
    const visible = [];
    for (const col of document.querySelectorAll('.kanban-col')) {
        let count=0;
        for (const card of col.querySelectorAll('.kanban-card')) {
            const d=card.dataset;
            const text=[d.ticket,d.customer,d.unit,d.owner,d.issue].join(' ').toLowerCase();
            card.hidden=!!((q && !text.includes(q)) || (tech && tech!==d.tech) || (status.value && status.value!==d.status));
            if (card.hidden) continue;
            visible.push(d);
            count++;
        }
        col.querySelector('.col-count').textContent=count;
    }
    visible.sort((a,b)=>b.urgent-a.urgent || a.created.localeCompare(b.created));
    document.getElementById('work-count').textContent=visible.length+' tiket · Prioritas mendesak dan paling lama di atas';
    list.replaceChildren();
    function field(parent,tag,value,cls='') {
        const item=document.createElement(tag);
        item.className=cls;
        item.textContent=value;
        parent.append(item);
        return item;
    }
    if (!visible.length) {
        const empty=field(list,'div','','sk-clear');
        field(empty,'h2',q||tech||status.value?'Tiket tidak ditemukan':'Belum ada tiket aktif');
        if (q||tech||status.value) field(empty,'button','Hapus filter','sk-link').onclick=()=>{
            for (const el of document.querySelectorAll('.sk-work-tools input,.sk-work-tools select')) el.value='';
            filterKanban();
        };
    }
    for (const d of visible) {
        const row=field(list,'button','','sk-task');
        row.type='button';
        row.dataset.workId=d.id;
        const unit=field(row,'span','');
        field(unit,'strong',d.unit);
        field(unit,'small',d.ticket+' · '+d.customer);
        const info=field(row,'span','');
        field(info,'span',d.issue || 'Tanpa catatan','sk-issue');
        field(info,'small',d.owner || 'Belum ditugaskan');
        const meta=field(row,'span','');
        field(meta,'span',Array.from(status.options).find(opt=>opt.value===d.status)?.text || d.status,'sk-tag');
        field(meta,'small',(d.urgent==='1'?'Mendesak · ':'')+(Number(d.days)>0?d.days+' hari':'Hari ini'),d.urgent==='1'?'text-error':'');
        field(row,'span','chevron_right','material-symbols-outlined').setAttribute('aria-hidden','true');
        row.onclick=()=>loadServiceDetail(Number(d.id));
    }
}

function initWorkList() {
    const board=document.getElementById('kanban-board');
    const list=document.getElementById('work-list');
    const layout=Array.from(document.querySelectorAll('[data-layout]'));
    const key='servisku.work.'+WORKSHOP_USER.id;
    function show(mode) {
        board.hidden=mode!=='board';
        list.hidden=!board.hidden;
        layout.forEach(btn=>btn.setAttribute('aria-pressed',String(btn.dataset.layout===mode)));
        if (!board.hidden) window.dispatchEvent(new Event('resize'));
    }
    layout.forEach(btn=>btn.onclick=()=>{
        show(btn.dataset.layout);
        try { localStorage.setItem(key,btn.dataset.layout); } catch {}
    });
    let initial='list';
    try { if (localStorage.getItem(key)==='board' && innerWidth>=820) initial='board'; } catch {}
    for (const el of document.querySelectorAll('.sk-work-tools input,.sk-work-tools select')) el.addEventListener('input',filterKanban);
    board.addEventListener('keydown',e=>{
        if (e.target.matches('.kanban-card') && ['Enter',' '].includes(e.key)) {
            e.preventDefault();
            e.target.click();
        }
    });
    document.addEventListener('keydown',e=>{
        if (e.key==='Escape' && currentServiceId && !document.querySelector('.modal-backdrop.open,dialog[open]')) closeDetailPanel();
    },true);
    filterKanban();
    show(initial);
}

let workOrigin;
function toggleWorkPanel(open) {
    const panel=document.getElementById('detail-panel');
    if (open!==panel.inert) return;
    if (open) workOrigin=document.activeElement;
    panel.inert=!open;
    document.getElementById('work-shade').hidden=!open;
    for (const el of document.querySelectorAll('.sk-work,.sk-bar,.sk-mobile')) el.inert=open;
    if (open) panel.querySelector('button').focus();
    else {
        const row=workOrigin?.isConnected && workOrigin!==document.body ? workOrigin :
            document.querySelector('[data-work-id="'+currentServiceId+'"]');
        (row || document.getElementById('kanban-search')).focus({preventScroll:true});
    }
}

// ── Init ──────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    initDragDrop();
    initKanbanScrollUX();
    initWorkList();
    // Buka detail jika ada ?id= di URL
    const urlParams = new URLSearchParams(window.location.search);
    const sid = parseInt(urlParams.get('id'));
    if (sid) loadServiceDetail(sid);
});
