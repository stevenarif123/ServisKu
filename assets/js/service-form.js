// =============================================================================
// ServisKu — Service Form JavaScript (Multi-Step Wizard)
// =============================================================================

// ── State ─────────────────────────────────────────────────────────────────────
const state = {
    currentStep: 1,
    totalSteps:  6,
    customer: {
        id: null, name: '', phone: '', email: '', address: '', isNew: true
    },
    device: {
        type: '', brand: '', model: '', serialNumber: '', password: '', priority: 'normal', technicianId: ''
    },
    checklist: {}, // { item_name: 'baik'|'rusak'|'tidak_ada' }
    photos: [],    // Array of relative paths after upload
    complaint: '',
    initialDiagnosis: '',
    estimatedCost: 0,
    tcAgreed: false,
    signature: null, // Base64 string
    signaturePath: null,
};

let draftId = INTAKE.draft;
let savedTicket = false;
let uploading = false;
let submitting = false;

function saveDraft() {
    if (savedTicket) return;
    intakePages[pageFor(state.currentStep)].forEach(saveStepData);
    const {customer,device,checklist,photos,complaint,initialDiagnosis,estimatedCost,currentStep} = state;
    try {
        sessionStorage.setItem(INTAKE.key,JSON.stringify({draftId,customer,device:{...device,password:''},
            checklist,photos,complaint,initialDiagnosis,estimatedCost,currentStep}));
    } catch {
        document.getElementById('draft-status').textContent='Penyimpanan tab gagal. Tetap di halaman ini dan coba lagi.';
    }
}

function restoreDraft() {
    let saved;
    try { saved=JSON.parse(sessionStorage.getItem(INTAKE.key)); } catch { return; }
    if (!saved?.draftId) return;
    draftId=saved.draftId;
    const {customer:c,device:d,checklist,photos,complaint,initialDiagnosis,estimatedCost}=saved;
    Object.assign(state,{customer:c,device:d,checklist,photos,complaint,initialDiagnosis,estimatedCost});
    if (c.id) selectExistingCustomer(c);
    for (const [id,value] of Object.entries({'customer-name':c.name,'customer-phone':c.phone,'customer-email':c.email,
        'customer-address':c.address,'device-brand':d.brand,'device-model':d.model,'serial-number':d.serialNumber,
        priority:d.priority,'technician-select':d.technicianId,complaint,'initial-diagnosis':initialDiagnosis,
        'estimated-cost':estimatedCost || ''})) document.getElementById(id).value=value || '';
    if (d.type) selectDeviceType(d.type);
    for (const path of photos) addPhotoPreview(path,BASE_URL+'/'+path);
    const step=pageFor(saved.currentStep) < 0 ? 1 : saved.currentStep;
    state.currentStep=step;
    goStep(step);
    document.getElementById('draft-status').textContent='Draf dipulihkan. Periksa PIN perangkat, unggahan, dan tanda tangani ulang sebelum menyimpan.';
}

function showCandidates(list) {
    const box=document.getElementById('matching-customers');
    box.replaceChildren();
    if (!list.length) return;
    box.textContent='Nomor ini sudah terdaftar. Pilih profil yang sesuai atau koreksi nomor.';
    for (const c of list) {
        const pick=document.createElement('button');
        pick.type='button';
        pick.className='text-primary font-bold';
        pick.style.cssText='display:block;margin:8px 0;text-align:left';
        pick.textContent=c.name+' · '+c.phone+' · '+c.total_services+' servis';
        pick.onclick=()=>{ selectExistingCustomer(c); box.replaceChildren(); saveDraft(); };
        box.appendChild(pick);
    }
}

async function checkCustomer() {
    const phone=document.getElementById('customer-phone').value.trim();
    if (state.customer.id || !phone) return true;
    const result=await api(BASE_URL+'/api/customers.php?action=candidates',{params:{phone}});
    if (state.customer.id || phone!==document.getElementById('customer-phone').value.trim()) return false;
    if (!result.success) { toast.error(result.message); return false; }
    showCandidates(result.data);
    if (result.data.length) document.getElementById('matching-customers').scrollIntoView({block:'center'});
    return !result.data.length;
}

const signaturePad = { ctx: null, isDrawing: false, hasSignature: false };
const signaturePadFS = { ctx: null, isDrawing: false, hasSignature: false };

// ── Step Navigation ───────────────────────────────────────────────────────────
// Pertahankan nomor panel lama agar draf yang tersimpan tetap dapat dipulihkan.
const intakePages = [[1,2], [3], [4,5], [6]];
const pageFor = step => intakePages.findIndex(group => group.includes(step));

async function goStep(step) {
    const from = state.currentStep;
    const oldPage = pageFor(from), nextPage = pageFor(step);
    if (nextPage < 0 || submitting && step !== 1) return;
    if (nextPage > oldPage) {
        for (const n of intakePages[oldPage]) if (!await validateStep(n)) return;
    }
    if (state.currentStep !== from) return;
    if (from === 6 && step !== 6) {
        document.getElementById('tc-agreed').checked = false;
        clearSignature();
    }
    intakePages[oldPage].forEach(saveStepData);
    document.querySelectorAll('.step-panel').forEach(p => p.classList.remove('active'));
    for (const n of intakePages[nextPage]) document.getElementById('step-'+n).classList.add('active');
    state.currentStep = step;
    document.querySelectorAll('#wizard-steps li').forEach((el, i) => {
        if (i === nextPage) el.setAttribute('aria-current','step');
        else el.removeAttribute('aria-current');
        el.classList.toggle('done',i < nextPage);
    });
    saveDraft();
    if (step === 3) loadChecklist();
    if (step === 6) {
        renderIntakeReview();
        initSignaturePad();
    }
    if (oldPage !== nextPage) {
        window.scrollTo(0,0);
        const heading=document.querySelector('.step-panel.active h3');
        heading.tabIndex=-1;
        heading.focus({preventScroll:true});
    }
}

function renderIntakeReview() {
    const panel = document.getElementById('intake-review');
    const {customer,device,complaint,checklist,photos,estimatedCost} = state;
    const defects = Object.entries(checklist).filter(([,v])=>v !== 'baik').map(([k,v])=>k+' ('+v+')');
    const amount = estimatedCost ? 'Rp'+estimatedCost.toLocaleString('id-ID') : 'Belum ada estimasi';
    panel.replaceChildren();
    for (const [label,value,step] of [
        ['Pelanggan & unit',[customer.name,customer.phone,device.brand+' '+device.model,device.serialNumber].filter(Boolean).join(' · '),1],
        ['Kondisi',defects.join(', ') || 'Semua komponen baik',3],
        ['Keluhan & estimasi',complaint+' · '+photos.length+' foto · '+amount,4]
    ]) {
        const row=document.createElement('div');
        const title=document.createElement('strong');
        title.textContent=label;
        const note=document.createElement('span');
        note.textContent=value;
        const edit=document.createElement('button');
        edit.type='button';
        edit.className='sk-link';
        edit.textContent='Ubah';
        edit.setAttribute('aria-label','Ubah '+label);
        edit.onclick=()=>goStep(step);
        row.append(title,note,edit);
        panel.append(row);
    }
}

function intakeError(id, message) {
    const el=document.getElementById(id);
    (el.querySelector('button') || el).focus();
    el.scrollIntoView({block:'center'});
    toast.error(message);
    return false;
}

async function validateStep(step) {
    switch (step) {
        case 1:
            if (!state.customer.id && !document.getElementById('customer-name').value.trim()) {
                return intakeError('customer-name','Nama pelanggan wajib diisi');
            }
            if (!state.customer.id && !document.getElementById('customer-phone').value.trim()) {
                return intakeError('customer-phone','Nomor WhatsApp pelanggan wajib diisi');
            }
            return await checkCustomer();

        case 2:
            if (!state.device.type) {
                return intakeError('device-type-btns','Pilih tipe perangkat terlebih dahulu');
            }
            if (!document.getElementById('device-brand').value.trim()) {
                return intakeError('device-brand','Merek perangkat wajib diisi');
            }
            return true;

        case 3:
            if (!Object.keys(state.checklist).length || [...document.querySelectorAll('.checklist-options')].some(row =>
                !state.checklist[row.querySelector('[data-item]').dataset.item])) {
                return intakeError('checklist-container','Lengkapi semua kondisi perangkat.');
            }
            return true;
        case 4:
            if (uploading) { toast.warning('Tunggu hingga unggahan selesai.'); return false; }
            return true;
        case 5:
            if (!document.getElementById('complaint').value.trim()) {
                return intakeError('complaint','Keluhan pelanggan wajib diisi');
            }
            return true;

        default: return true;
    }
}

// ── Simpan Data dari Step ─────────────────────────────────────────────────────
function saveStepData(step) {
    switch (step) {
        case 1:
            if (!state.customer.id) {
                state.customer.name    = document.getElementById('customer-name').value.trim();
                state.customer.phone   = document.getElementById('customer-phone').value.trim();
                state.customer.email   = document.getElementById('customer-email').value.trim();
                state.customer.address = document.getElementById('customer-address').value.trim();
                state.customer.isNew   = true;
            }
            break;

        case 2:
            state.device.brand       = document.getElementById('device-brand').value.trim();
            state.device.model       = document.getElementById('device-model').value.trim();
            state.device.serialNumber = document.getElementById('serial-number').value.trim();
            state.device.password    = document.getElementById('device-password').value.trim();
            state.device.priority    = document.getElementById('priority').value;
            state.device.technicianId = document.getElementById('technician-select').value;
            break;

        case 5:
            state.complaint         = document.getElementById('complaint').value.trim();
            state.initialDiagnosis  = document.getElementById('initial-diagnosis').value.trim();
            const raw = document.getElementById('estimated-cost').value.replace(/[^0-9]/g, '');
            state.estimatedCost     = parseInt(raw, 10) || 0;
            break;

        case 6:
            state.tcAgreed = document.getElementById('tc-agreed').checked;
            break;
    }
}

// ── Customer Autocomplete ─────────────────────────────────────────────────────
let searchTimeout = null;

document.getElementById('customer-search')?.addEventListener('input', function () {
    clearTimeout(searchTimeout);
    const q = this.value.trim();
    const list = document.getElementById('autocomplete-list');

    if (q.length < 2) { list.classList.remove('show'); return; }

    searchTimeout = setTimeout(async () => {
        const res = await api(`${BASE_URL}/api/customers.php?action=search`, { params: { q } });
        if (!res.success || this.value.trim() !== q || state.customer.id) return;

        list.innerHTML = '';

        if (res.data.length === 0) {
            list.innerHTML = `<div class="autocomplete-item text-muted">Pelanggan tidak ditemukan</div>`;
        } else {
            res.data.forEach(c => {
                const el = document.createElement('button');
                el.type = 'button';
                el.className = 'autocomplete-item';
                el.innerHTML = `
                    <div class="item-name">${escHtml(c.name)}</div>
                    <div class="item-sub">📱 ${escHtml(c.phone)} · ${c.total_services} kali servis</div>
                `;
                el.onclick = () => selectExistingCustomer(c);
                list.appendChild(el);
            });
        }

        // Opsi buat baru
        const newEl = document.createElement('button');
        newEl.type = 'button';
        newEl.className = 'autocomplete-item create-new';
        newEl.innerHTML = `➕ Tambah pelanggan baru: "<strong>${escHtml(q)}</strong>"`;
        newEl.onclick = () => {
            document.getElementById('customer-name').value = q;
            document.getElementById('customer-search').value = '';
            list.classList.remove('show');
        };
        list.appendChild(newEl);
        list.classList.add('show');
    }, 300);
});

// Tutup autocomplete saat klik di luar
document.addEventListener('click', e => {
    if (!e.target.closest('.autocomplete-wrapper')) {
        document.getElementById('autocomplete-list')?.classList.remove('show');
    }
});

async function showPreviousDevices(customer) {
    const box=document.getElementById('previous-devices');
    box.replaceChildren();
    if (!Number(customer.total_services)) return;
    const response=await api(BASE_URL+'/api/customers.php?action=detail',{params:{id:customer.id}});
    if (!response.success || state.customer.id !== customer.id) return;
    const seen=new Set();
    for (const ticket of response.data.services || []) {
        const {device_brand:brand,device_model:model,device_type:type,serial_number:serial}=ticket;
        const label=[brand,model,serial].filter(Boolean).join(' · ');
        if (!label || seen.has(label) || !Array.from(document.querySelectorAll('.device-type-btn')).some(b=>b.dataset.value===type)) continue;
        if (!seen.size) box.textContent='Gunakan data perangkat sebelumnya';
        seen.add(label);
        const pick=document.createElement('button');
        pick.type='button';
        pick.className='sk-link';
        pick.textContent=label;
        pick.onclick=()=>{
            selectDeviceType(type);
            for (const [id,v] of Object.entries({'device-brand':brand,'device-model':model,'serial-number':serial,'device-password':''})) {
                document.getElementById(id).value=v || '';
            }
            state.checklist={};
            document.getElementById('device-brand').focus();
            saveDraft();
        };
        box.append(pick);
        if (seen.size===3) break;
    }
}

function selectExistingCustomer(c) {
    showPreviousDevices(c);
    state.customer.id    = c.id;
    state.customer.name  = c.name;
    state.customer.phone = c.phone;
    state.customer.isNew = false;
    state.customer.total_services = Number(c.total_services || 0);

    document.getElementById('customer-id').value  = c.id;
    document.getElementById('customer-search').value = '';
    document.getElementById('autocomplete-list').classList.remove('show');

    // Tampilkan info pelanggan terpilih
    document.getElementById('sel-name').textContent  = c.name;
    document.getElementById('sel-phone').textContent  = c.phone;
    document.getElementById('sel-history').textContent = `${c.total_services} kali servis sebelumnya`;
    document.getElementById('customer-selected-info').classList.remove('hidden');
    document.getElementById('customer-form-area').classList.add('hidden');
    document.getElementById('customer-form-label').textContent = '— Pelanggan terpilih —';
}

function clearCustomer() {
    document.getElementById('previous-devices').replaceChildren();
    document.getElementById('customer-form-label').textContent='Pelanggan baru';
    state.customer = { id: null, name: '', phone: '', email: '', address: '', isNew: true };
    document.getElementById('customer-id').value = '';
    document.getElementById('customer-name').value = '';
    document.getElementById('customer-phone').value = '';
    document.getElementById('customer-selected-info').classList.add('hidden');
    document.getElementById('customer-form-area').classList.remove('hidden');
}

// ── Device Type Selection ─────────────────────────────────────────────────────
function selectDeviceType(val) {
    if (state.device.type!==val) state.checklist={};
    state.device.type = val;
    document.getElementById('device-type').value = val;
    document.querySelectorAll('.device-type-btn').forEach(btn => {
        btn.setAttribute('aria-pressed',String(btn.dataset.value===val));
        btn.classList.toggle('btn-primary', btn.dataset.value === val);
        btn.classList.toggle('btn-outline', btn.dataset.value !== val);
    });
}

// ── Checklist ─────────────────────────────────────────────────────────────────
async function loadChecklist() {
    const type = state.device.type;
    if (!type) {
        document.getElementById('checklist-container').innerHTML =
            `<div class="empty-state"><div class="empty-icon">⚠️</div><div class="empty-title">Pilih tipe perangkat di langkah sebelumnya</div></div>`;
        return;
    }

    // Ambil checklist items dari server
    const res = await api(`${BASE_URL}/api/checklist.php`, { params: { type } });
    const items = res.success && res.data.length > 0 ? res.data : getDefaultChecklistItems(type);

    renderChecklist(items);
}

function getDefaultChecklistItems(type) {
    const laptop = ['Layar / LCD','Keyboard','Touchpad','Speaker','Webcam','Wi-Fi','Bluetooth','Port USB','Port Charging','Baterai','Engsel / Hinge','Baut Lengkap','Kondisi Bodi (Lecet/Penyok)'];
    const hp     = ['Layar / LCD','Touchscreen','Speaker','Mikrofon','Kamera Depan','Kamera Belakang','Wi-Fi','Bluetooth','Port Charging','Baterai','Tombol Volume','Tombol Power','Kondisi Bodi (Lecet/Retak)'];
    return (type === 'laptop' ? laptop : hp).map((name, i) => ({ id: i, item_name: name, sort_order: i }));
}

function renderChecklist(items) {
    const container = document.getElementById('checklist-container');
    if (!items.length) {
        container.innerHTML = `<p class="text-on-surface-variant text-sm">Tidak ada item checklist untuk tipe ini.</p>`;
        return;
    }

    let html = `<div class="space-y-2" id="checklist-grid">`;
    items.forEach(item => {
        const name = item.item_name;
        const val  = state.checklist[name] || '';
        
        const baseClass = "px-3 py-1.5 rounded-full text-[10px] sm:text-xs font-bold uppercase transition-colors duration-200";
        const inactiveClass = "text-on-surface-variant/60 hover:bg-surface-container";
        
        const baikClass = val === 'baik' 
            ? "bg-primary text-on-primary shadow-sm" 
            : inactiveClass;
            
        const rusakClass = val === 'rusak' 
            ? "bg-status-danger text-white shadow-sm" 
            : inactiveClass;
            
        const naClass = val === 'tidak_ada' 
            ? "bg-surface-variant text-on-surface shadow-sm" 
            : inactiveClass;

        html += `
        <div class="flex flex-col sm:flex-row sm:items-center justify-between group p-3 rounded-xl hover:bg-surface-container-low transition-colors border border-transparent hover:border-outline-variant/10">
            <div class="flex items-center space-x-3 mb-3 sm:mb-0">
                <span class="material-symbols-outlined text-outline-variant group-hover:text-primary transition-colors text-[20px]">fact_check</span>
                <span class="text-sm font-medium text-on-surface/80">${escHtml(name)}</span>
            </div>
            
            <div class="flex bg-surface-container-lowest p-1 rounded-full border border-outline-variant/20 shadow-sm w-full sm:w-auto checklist-options">
                <button type="button" class="checklist-opt action-baik flex-1 sm:flex-none ${baseClass} ${baikClass}" data-val="baik" data-item="${escHtml(name)}" onclick="setChecklist('${name}','baik',this)">
                    OK
                </button>
                <button type="button" class="checklist-opt action-rusak flex-1 sm:flex-none ${baseClass} ${rusakClass}" data-val="rusak" data-item="${escHtml(name)}" onclick="setChecklist('${name}','rusak',this)">
                    NG (Rusak)
                </button>
                <button type="button" class="checklist-opt action-na flex-1 sm:flex-none ${baseClass} ${naClass}" data-val="tidak_ada" data-item="${escHtml(name)}" onclick="setChecklist('${name}','tidak_ada',this)">
                    N/A
                </button>
            </div>
        </div>`;
    });
    html += '</div>';
    
    html += `<div class="flex gap-3 mt-6 pt-4 border-t border-outline-variant/10 justify-end">
        <button type="button" class="px-4 py-2 bg-surface-container text-on-surface-variant rounded-lg font-bold text-xs uppercase tracking-wider hover:bg-surface-container-high transition-colors" onclick="clearAllChecklist()">
            Reset
        </button>
        <button type="button" class="px-4 py-2 bg-primary/10 text-primary hover:bg-primary/20 rounded-lg font-bold text-xs uppercase tracking-wider transition-colors" onclick="setAllChecklist('baik')">
            Tandai Semua OK
        </button>
    </div>`;
    
    container.innerHTML = html;
}

function setChecklist(name, val, btn) {
    // Memperbarui state secara logic
    state.checklist[name] = val;
    
    // Logic pergantian style
    const parent = btn.closest('.checklist-options');
    const buttons = parent.querySelectorAll('.checklist-opt');
    const inactiveClass = "text-on-surface-variant/60 hover:bg-surface-container".split(" ");
    
    // Reset all buttons in this row
    buttons.forEach(b => {
        b.className = `checklist-opt flex-1 sm:flex-none px-3 py-1.5 rounded-full text-[10px] sm:text-xs font-bold uppercase transition-colors duration-200 text-on-surface-variant/60 hover:bg-surface-container`;
        if (b.dataset.val === 'baik') b.classList.add('action-baik');
        if (b.dataset.val === 'rusak') b.classList.add('action-rusak');
        if (b.dataset.val === 'tidak_ada') b.classList.add('action-na');
    });

    // Apply active style to clicked button
    if (val === 'baik') {
        btn.className = `checklist-opt action-baik flex-1 sm:flex-none px-3 py-1.5 rounded-full text-[10px] sm:text-xs font-bold uppercase transition-colors duration-200 bg-primary text-on-primary shadow-sm`;
    } else if (val === 'rusak') {
        btn.className = `checklist-opt action-rusak flex-1 sm:flex-none px-3 py-1.5 rounded-full text-[10px] sm:text-xs font-bold uppercase transition-colors duration-200 bg-status-danger text-white shadow-sm`;
    } else if (val === 'tidak_ada') {
        btn.className = `checklist-opt action-na flex-1 sm:flex-none px-3 py-1.5 rounded-full text-[10px] sm:text-xs font-bold uppercase transition-colors duration-200 bg-surface-variant text-on-surface shadow-sm`;
    }
}

function setAllChecklist(val) {
    state.checklist = {};
    const items = document.querySelectorAll('.checklist-options');
    
    items.forEach(wrapper => {
        const itemBtn = wrapper.querySelector(`[data-val="${val}"]`);
        if (itemBtn) {
            setChecklist(itemBtn.dataset.item, val, itemBtn);
        }
    });
}

function clearAllChecklist() {
    state.checklist = {};
    const buttons = document.querySelectorAll('.checklist-opt');
    
    buttons.forEach(b => {
        b.className = `checklist-opt flex-1 sm:flex-none px-3 py-1.5 rounded-full text-[10px] sm:text-xs font-bold uppercase transition-colors duration-200 text-on-surface-variant/60 hover:bg-surface-container`;
        if (b.dataset.val === 'baik') b.classList.add('action-baik');
        if (b.dataset.val === 'rusak') b.classList.add('action-rusak');
        if (b.dataset.val === 'tidak_ada') b.classList.add('action-na');
    });
}

// ── Photo Upload ──────────────────────────────────────────────────────────────
// File gagal hanya tersedia selama tab terbuka. Ulangi file itu saja.
function showPhotoFailure(file, reason) {
    const row=document.createElement('div');
    const message=document.createElement('span');
    message.textContent=file.name+' — '+reason;
    const retry=document.createElement('button');
    retry.type='button';
    retry.textContent='Coba lagi';
    retry.onclick=()=>{
        if (uploading) return;
        row.remove();
        handlePhotoFiles([file]);
    };
    const skip=document.createElement('button');
    skip.type='button';
    skip.textContent='Abaikan';
    skip.onclick=()=>row.remove();
    row.append(message,retry,skip);
    document.getElementById('photo-failures').append(row);
}

async function handlePhotoFiles(files) {
    if (!files.length || uploading) return;
    files=Array.from(files);
    uploading=true;
    saveDraft();
    let count=0;

    const progress = document.getElementById('upload-progress');
    const bar      = document.getElementById('upload-bar');
    progress.classList.remove('hidden');
    bar.style.width = '0%';

    for (let i = 0; i < files.length; i++) {
        const file = files[i];
        document.getElementById('upload-result').textContent='Mengunggah '+(i+1)+' dari '+files.length+' · '+file.name;
        const fd   = new FormData();
        fd.append('photo', file);
        fd.append('draft_id',draftId);

        const pct = Math.round(((i + 1) / files.length) * 100);
        bar.style.width = pct + '%';

        try {
            const res = await api(`${BASE_URL}/api/upload.php`, { method: 'POST', body: fd });
            if (res.success && res.data) {
                const path = res.data.path || res.data.paths?.[0];
                if (path) {
                    if (!state.photos.includes(path)) state.photos.push(path);
                    count++;
                    saveDraft();
                    if (![...document.querySelectorAll('#photos-preview [data-path]')].some(el=>el.dataset.path===path)) {
                        addPhotoPreview(path, res.data.url || BASE_URL+'/'+path);
                    }
                } else {
                    showPhotoFailure(file, 'Bukti unggahan tidak ditemukan.');
                }
            } else {
                showPhotoFailure(file, res.message || 'Unggahan gagal.');
            }
        } catch (e) {
            showPhotoFailure(file,'Koneksi terputus saat mengunggah foto.');
        }
    }

    progress.classList.add('hidden');
    document.getElementById('camera-input').value='';
    uploading=false;
    document.getElementById('photo-file-input').value='';
    document.getElementById('upload-result').textContent=count+' dari '+files.length+' foto tersimpan.'+
        (count<files.length?' Ulangi foto yang gagal sebelum menutup tab.':'');
    if (count===files.length) toast.success(count+' foto tersimpan');
}

function addPhotoPreview(path, url) {
    const preview = document.getElementById('photos-preview');
    const div = document.createElement('div');
    div.className = 'photo-item';
    div.dataset.path = path;
    const image=document.createElement('img');
    image.src=url; image.alt='Foto perangkat';
    const remove=document.createElement('button');
    remove.type='button'; remove.className='del-photo'; remove.textContent='✕';
    remove.setAttribute('aria-label','Hapus foto perangkat');
    remove.onclick=()=>removePhoto(path,div);
    div.append(image,remove);
    preview.appendChild(div);
}

function removePhoto(path, el) {
    state.photos = state.photos.filter(p => p !== path);
    el.remove();
    saveDraft();
}

// ── Signature Pad ─────────────────────────────────────────────────────────────
function initSignaturePad() {
    const canvas = document.getElementById('signature-canvas');
    if (!canvas || signaturePad.ctx) return;

    // Responsive canvas size
    const wrapper = canvas.parentElement;
    canvas.width  = wrapper.offsetWidth - 4;
    canvas.height = 200;

    signaturePad.ctx = canvas.getContext('2d');
    setupCanvas(signaturePad.ctx, canvas, signaturePad, document.getElementById('sig-wrapper'), document.getElementById('sig-placeholder'));
}

function initSignaturePadFS() {
    const canvas = document.getElementById('signature-canvas-fs');
    if (!canvas) return;
    if (signaturePadFS.ctx) {
        clearSignatureFS();
        return;
    }
    canvas.width  = canvas.parentElement.offsetWidth - 4;
    canvas.height = 300;
    signaturePadFS.ctx = canvas.getContext('2d');
    setupCanvas(signaturePadFS.ctx, canvas, signaturePadFS, document.getElementById('sig-wrapper-fs'), document.getElementById('sig-placeholder-fs'));
}

function setupCanvas(ctx, canvas, padState, wrapper, placeholder) {
    ctx.strokeStyle = '#1a1a2e';
    ctx.lineWidth   = 2.5;
    ctx.lineCap     = 'round';
    ctx.lineJoin    = 'round';

    const getPos = (e) => {
        const rect  = canvas.getBoundingClientRect();
        const scaleX = canvas.width / rect.width;
        const scaleY = canvas.height / rect.height;
        const src   = e.touches ? e.touches[0] : e;
        return { x: (src.clientX - rect.left) * scaleX, y: (src.clientY - rect.top) * scaleY };
    };

    const start = (e) => {
        e.preventDefault();
        padState.isDrawing = true;
        const p = getPos(e);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
        if (!padState.hasSignature) {
            padState.hasSignature = true;
            wrapper?.classList.add('has-signature');
            if (placeholder) placeholder.style.opacity = '0';
        }
    };

    const draw = (e) => {
        e.preventDefault();
        if (!padState.isDrawing) return;
        const p = getPos(e);
        ctx.lineTo(p.x, p.y);
        ctx.stroke();
    };

    const stop = (e) => { e.preventDefault(); padState.isDrawing = false; toggleSaveBtn(); };

    canvas.addEventListener('mousedown',  start);
    canvas.addEventListener('mousemove',  draw);
    canvas.addEventListener('mouseup',    stop);
    canvas.addEventListener('mouseleave', stop);
    canvas.addEventListener('touchstart', start, { passive: false });
    canvas.addEventListener('touchmove',  draw,  { passive: false });
    canvas.addEventListener('touchend',   stop,  { passive: false });
}

function clearSignature() {
    const canvas = document.getElementById('signature-canvas');
    if (!canvas || !signaturePad.ctx) return;
    signaturePad.ctx.clearRect(0, 0, canvas.width, canvas.height);
    signaturePad.hasSignature = false;
    state.signature = null;
    state.signaturePath = null;
    clearSignatureFS();
    document.getElementById('sig-wrapper').classList.remove('has-signature');
    document.getElementById('sig-placeholder').style.opacity = '1';
    toggleSaveBtn();
}

function clearSignatureFS() {
    const canvas = document.getElementById('signature-canvas-fs');
    if (!canvas || !signaturePadFS.ctx) return;
    signaturePadFS.ctx.clearRect(0, 0, canvas.width, canvas.height);
    signaturePadFS.hasSignature = false;
    document.getElementById('sig-wrapper-fs').classList.remove('has-signature');
    document.getElementById('sig-placeholder-fs').style.opacity = '1';
}

function fullscreenSign() {
    openModal('fullscreen-sig-modal');
    initSignaturePadFS();
}

function applySignatureFS() {
    if (!signaturePadFS.hasSignature) {
        toast.warning('Belum ada tanda tangan');
        return;
    }
    // Salin ke canvas utama
    const srcCanvas  = document.getElementById('signature-canvas-fs');
    const destCanvas = document.getElementById('signature-canvas');
    if (!destCanvas || !signaturePad.ctx) {
        initSignaturePad();
    }
    signaturePad.ctx.clearRect(0, 0, destCanvas.width, destCanvas.height);
    signaturePad.ctx.drawImage(srcCanvas, 0, 0, destCanvas.width, destCanvas.height);
    signaturePad.hasSignature = true;
    document.getElementById('sig-wrapper').classList.add('has-signature');
    document.getElementById('sig-placeholder').style.opacity = '0';
    closeModal('fullscreen-sig-modal');
    toggleSaveBtn();
    toast.success('Tanda tangan berhasil diterapkan');
}

function toggleSaveBtn() {
    const tcOk  = document.getElementById('tc-agreed')?.checked;
    const sigOk = signaturePad.hasSignature;
    const btn   = document.getElementById('btn-simpan');
    if (btn) btn.disabled = submitting || !(tcOk && sigOk);
}

// ── Submit Service ─────────────────────────────────────────────────────────────
async function submitService() {
    const btn = document.getElementById('btn-simpan');
    if (!signaturePad.hasSignature) { toast.error('Tanda tangan pelanggan wajib ada'); return; }
    if (!document.getElementById('tc-agreed').checked) { toast.error('Pelanggan harus setuju T&C'); return; }

    if (savedTicket || submitting || uploading) return;
    submitting=true;
    saveDraft();
    btn.disabled = true;
    btn.textContent = 'Menyimpan...';

    try {
        // 1. Simpan tanda tangan ke server
        let sigPath=state.signaturePath;
        const canvas = document.getElementById('signature-canvas');
        const sigBase64 = canvas.toDataURL('image/png');

        if (!sigPath || state.signature!==sigBase64) {
            const sigRes = await api(`${BASE_URL}/api/signature.php`, {
                method: 'POST',
                body: { signature: sigBase64, draft_id:draftId }
            });
            if (!sigRes.success || !sigRes.data?.path) {
                toast.error(sigRes.message || 'Tanda tangan gagal disimpan. Coba lagi.');
                return;
            }
            sigPath=sigRes.data.path;
            state.signature=sigBase64;
            state.signaturePath=sigPath;
        }

        // 2. Buat / simpan pelanggan baru jika perlu
        let customerId = state.customer.id;
        if (!customerId && state.customer.name) {
            const custRes = await api(`${BASE_URL}/api/customers.php`, {
                method: 'POST',
                body: {
                    name: state.customer.name,
                    phone: state.customer.phone,
                    email: state.customer.email,
                    address: state.customer.address,
                }
            });
            if (!custRes.success) {
                toast.error(custRes.message || 'Pelanggan gagal disimpan.');
                if (custRes.data?.candidates) {
                    await goStep(1);
                    showCandidates(custRes.data.candidates);
                }
                return;
            } else {
                customerId=custRes.data.id;
                selectExistingCustomer(custRes.data);
                saveDraft();
            }
        }

        if (!customerId) {
            toast.error('Data pelanggan tidak valid');
            btn.disabled = false;
            btn.textContent = 'Terbitkan tiket';
            return;
        }

        // 3. Simpan data servis
        const payload = {
            customer_id:      customerId,
            device_type:      state.device.type,
            device_brand:     state.device.brand,
            device_model:     state.device.model,
            serial_number:    state.device.serialNumber,
            device_password:  state.device.password,
            priority:         state.device.priority,
            technician_id:    state.device.technicianId || null,
            complaint:        state.complaint,
            initial_diagnosis: state.initialDiagnosis,
            estimated_cost:   state.estimatedCost,
            checklist:        state.checklist,
            photos:           state.photos,
            signature:        sigPath,
            tc_agreed:        1,
            draft_id:draftId,
            terms_version:INTAKE.terms,
        };

        const svcRes = await api(`${BASE_URL}/api/services.php`, { method: 'POST', body: payload });

        if (!svcRes.success) {
            if (svcRes.message?.includes('Tanda tangan')) state.signaturePath=null;
            toast.error(svcRes.message || 'Gagal menyimpan data servis');
            btn.disabled = false;
            btn.textContent = 'Terbitkan tiket';
            return;
        }

        savedTicket=true;
        try { sessionStorage.removeItem(INTAKE.key); } catch {}
        document.getElementById('draft-strip').style.display='none';
        // 4. Tampilkan success
        const { id: createdServiceId, service_number, wa_link, wa_sent, print_url } = svcRes.data;
        document.getElementById('success-service-num').textContent = service_number;
        document.getElementById('btn-print-nota').href = print_url;
        if (createdServiceId) document.getElementById('btn-open-ticket').href=BASE_URL+'/workshop.php?id='+createdServiceId;

        const btnSendWa = document.getElementById('btn-send-wa');
        if (wa_sent) {
            // Pesan sudah terkirim otomatis via gateway
            btnSendWa.href = '#';
            btnSendWa.innerHTML = '<span class="material-symbols-outlined text-[18px]">check_circle</span> Pesan WA Terkirim Otomatis';
            btnSendWa.classList.remove('bg-[#25D366]', 'hover:bg-[#20BE5C]');
            btnSendWa.classList.add('bg-[#25D366]/20', 'text-[#25D366]', 'cursor-default');
            btnSendWa.removeAttribute('target');
        } else if (wa_link) {
            btnSendWa.href = wa_link;
        } else {
            btnSendWa.style.display = 'none';
        }
        const btnUploadPhoto = document.getElementById('btn-upload-photo-mobile');
        if (btnUploadPhoto) {
            btnUploadPhoto.href = createdServiceId
                ? `${BASE_URL}/upload-foto.php?service_id=${createdServiceId}`
                : `${BASE_URL}/upload-foto.php`;
        }

        // Sembunyikan semua panel
        document.querySelectorAll('.step-panel').forEach(p => p.classList.remove('active'));
        document.getElementById('step-success').classList.add('active');

        // Sembunyikan step indicator
        document.getElementById('wizard-steps').style.display = 'none';
        window.scrollTo(0,0);
        document.getElementById('btn-print-nota').focus({preventScroll:true});

        toast.success(`Servis ${service_number} berhasil disimpan!`);

    } catch (err) {
        console.error(err);
        toast.error('Terjadi kesalahan. Silakan coba lagi.');
        btn.disabled = false;
        btn.textContent = 'Terbitkan tiket';
    } finally {
        submitting=false;
        if (!savedTicket) {
            btn.textContent='Terbitkan tiket';
            toggleSaveBtn();
        }
    }
}

// ── Checklist API helper (fallback ke hardcoded) ───────────────────────────────
// Checklist items dimuat dari hardcoded jika API belum ada

// ── Init ──────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    restoreDraft();
    document.addEventListener('input',saveDraft);
    document.addEventListener('change',saveDraft);
    document.addEventListener('click',()=>queueMicrotask(saveDraft));
    window.addEventListener('pagehide',saveDraft);
    document.getElementById('customer-phone').addEventListener('blur',checkCustomer);
    document.getElementById('discard-draft').onclick=()=>{
        if (submitting || !confirm('Kosongkan draf penerimaan di tab ini?')) return;
        savedTicket=true;
        sessionStorage.removeItem(INTAKE.key);
        location.reload();
    };
    document.getElementById('tc-agreed')?.addEventListener('change', toggleSaveBtn);
});
