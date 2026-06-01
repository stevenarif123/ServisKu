<?php
// =============================================================================
// ServisKu - Form Penerimaan Servis (Multi-Step Wizard)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';

requireRole(['admin', 'kasir']);

$pageTitle  = 'Terima Servis Baru';
$activePage = 'input-servis';

// Data untuk form
$technicians = db_query("SELECT id, full_name FROM users WHERE role = 'teknisi' AND is_active = 1 ORDER BY full_name");
$tcText      = get_setting('tc_text', 'Syarat dan Ketentuan berlaku.');
$shopName    = get_setting('shop_name', APP_NAME);

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<style>
/* ── Wizard Steps ── */
.wizard-steps {
    display: flex;
    align-items: center;
    gap: 0;
    margin-bottom: var(--sp-xl);
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: var(--r-lg);
    padding: var(--sp-md) var(--sp-lg);
    overflow-x: auto;
}

.wizard-step {
    display: flex;
    align-items: center;
    gap: var(--sp-sm);
    flex-shrink: 0;
}

.step-num {
    width: 30px; height: 30px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 0.8rem;
    font-weight: 700;
    background: var(--bg-elevated);
    border: 2px solid var(--border);
    color: var(--text-muted);
    transition: all var(--transition);
    flex-shrink: 0;
}

.step-label {
    font-size: 0.8rem;
    font-weight: 500;
    color: var(--text-muted);
    white-space: nowrap;
    transition: color var(--transition);
}

.wizard-connector {
    flex: 1;
    height: 2px;
    background: var(--border);
    margin: 0 var(--sp-sm);
    min-width: 20px;
    transition: background var(--transition);
}

.wizard-step.done   .step-num { background: var(--status-success); border-color: var(--status-success); color: white; }
.wizard-step.done   .step-label { color: var(--status-success); }
.wizard-step.active .step-num { background: var(--accent-primary); border-color: var(--accent-primary); color: white; box-shadow: 0 0 12px var(--accent-glow); }
.wizard-step.active .step-label { color: var(--accent-primary); font-weight: 600; }
.wizard-connector.done { background: var(--status-success); }

/* ── Panel Steps ── */
.step-panel { display: none; }
.step-panel.active { display: block; animation: fadeSlideIn 0.3s ease; }

@keyframes fadeSlideIn {
    from { opacity: 0; transform: translateX(15px); }
    to   { opacity: 1; transform: translateX(0); }
}

/* ── Autocomplete Customer ── */
.autocomplete-wrapper { position: relative; }
.autocomplete-list {
    position: absolute;
    top: 100%; left: 0; right: 0;
    background: var(--bg-elevated);
    border: 1px solid var(--border);
    border-radius: var(--r-md);
    z-index: 50;
    max-height: 240px;
    overflow-y: auto;
    box-shadow: var(--shadow-md);
    display: none;
    margin-top: 4px;
}

.autocomplete-item {
    padding: 10px var(--sp-md);
    cursor: pointer;
    font-size: 0.875rem;
    border-bottom: 1px solid var(--border-light);
    transition: background var(--transition);
}

.autocomplete-item:hover { background: var(--bg-card); }
.autocomplete-item .item-name { font-weight: 600; }
.autocomplete-item .item-sub { font-size: 0.75rem; color: var(--text-muted); margin-top: 2px; }
.autocomplete-item.create-new { color: var(--accent-primary); font-weight: 600; }
.autocomplete-list.show { display: block; }

/* ── Photo Grid ── */
.photo-upload-zone {
    border: 2px dashed var(--border);
    border-radius: var(--r-lg);
    padding: var(--sp-xl);
    text-align: center;
    cursor: pointer;
    transition: all var(--transition);
    background: var(--bg-input);
}
.photo-upload-zone:hover {
    border-color: var(--accent-primary);
    background: var(--accent-glow);
}
.photo-upload-zone .upload-icon { font-size: 2.5rem; margin-bottom: var(--sp-sm); opacity: 0.5; }
.photo-upload-zone .upload-text { color: var(--text-muted); font-size: 0.875rem; }
.photo-upload-zone .upload-hint { font-size: 0.75rem; color: var(--text-muted); margin-top: 6px; }

#photos-preview {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
    gap: var(--sp-sm);
    margin-top: var(--sp-md);
}

.photo-item {
    position: relative;
    aspect-ratio: 1;
    border-radius: var(--r-md);
    overflow: hidden;
    border: 1px solid var(--border);
    background: var(--bg-input);
}

.photo-item img { width: 100%; height: 100%; object-fit: cover; }
.photo-item .del-photo {
    position: absolute; top: 4px; right: 4px;
    background: rgba(0,0,0,0.7); color: white;
    border: none; border-radius: 50%;
    width: 22px; height: 22px; cursor: pointer;
    font-size: 11px;
    display: flex; align-items: center; justify-content: center;
    opacity: 0; transition: opacity var(--transition);
}
.photo-item:hover .del-photo { opacity: 1; }

/* ── Signature ── */
#signature-canvas {
    border-radius: var(--r-md);
    cursor: crosshair;
    touch-action: none;
    background: white;
}

.sig-controls {
    display: flex; gap: var(--sp-sm);
    margin-top: var(--sp-sm);
    justify-content: flex-end;
}

/* ── TC Modal ── */
.tc-content {
    background: var(--bg-input);
    border: 1px solid var(--border);
    border-radius: var(--r-md);
    padding: var(--sp-md);
    font-size: 0.85rem;
    line-height: 1.7;
    color: var(--text-secondary);
    max-height: 200px;
    overflow-y: auto;
    margin-bottom: var(--sp-md);
    white-space: pre-line;
}

/* ── Navigation Buttons ── */
.wizard-nav {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: var(--sp-lg);
    margin-top: var(--sp-lg);
    border-top: 1px solid var(--border);
}

/* ── Success Panel ── */
.success-panel {
    text-align: center;
    padding: var(--sp-2xl);
}
.success-icon { font-size: 4rem; margin-bottom: var(--sp-md); animation: bounce 0.6s ease; }
.success-num  { font-size: 2rem; font-weight: 800; color: var(--accent-primary); letter-spacing: -0.03em; }

@keyframes bounce {
    0%   { transform: scale(0.5); opacity: 0; }
    70%  { transform: scale(1.1); }
    100% { transform: scale(1); opacity: 1; }
}
</style>

<div class="p-6 lg:p-12 w-full max-w-7xl mx-auto min-h-[calc(100vh-64px)] overflow-x-hidden">
    <!-- Header -->
    <header class="mb-10">
        <div class="flex flex-col md:flex-row md:justify-between md:items-end gap-6 mb-8">
            <div>
                <h2 class="text-3xl font-bold tracking-tight text-on-surface flex items-center gap-3">
                    <span class="material-symbols-outlined text-primary text-4xl" data-icon="add_box">add_box</span>
                    Form Penerimaan Servis
                </h2>
                <p class="text-on-surface-variant font-medium text-sm mt-2">Isi langkah demi langkah untuk mendaftarkan perangkat masuk dengan detail awal dan dokumentasi.</p>
            </div>
            <div class="flex items-center gap-3 md:gap-4 md:text-right">
                <a href="<?= BASE_URL ?>/index.php" class="px-5 py-2.5 rounded-xl border border-outline-variant/30 text-on-surface-variant hover:bg-surface-container hover:text-on-surface transition-colors font-semibold text-sm flex items-center gap-2">
                    <span class="material-symbols-outlined text-sm">arrow_back</span> Batal
                </a>
            </div>
        </div>

        <!-- Wizard Steps Indicator -->
        <div class="wizard-steps flex items-center bg-surface-container-low/50 border border-outline-variant/20 rounded-2xl p-4 md:p-6 overflow-x-auto shadow-sm" id="wizard-steps">
            <div class="wizard-step active" data-step="1">
                <div class="step-num">1</div>
                <div class="step-label">Pelanggan</div>
            </div>
            <div class="wizard-connector" id="conn-1"></div>
            <div class="wizard-step" data-step="2">
                <div class="step-num">2</div>
                <div class="step-label">Perangkat</div>
            </div>
            <div class="wizard-connector" id="conn-2"></div>
            <div class="wizard-step" data-step="3">
                <div class="step-num">3</div>
                <div class="step-label">Checklist</div>
            </div>
            <div class="wizard-connector" id="conn-3"></div>
            <div class="wizard-step" data-step="4">
                <div class="step-num">4</div>
                <div class="step-label">Foto</div>
            </div>
            <div class="wizard-connector" id="conn-4"></div>
            <div class="wizard-step" data-step="5">
                <div class="step-num">5</div>
                <div class="step-label">Keluhan</div>
            </div>
            <div class="wizard-connector" id="conn-5"></div>
            <div class="wizard-step" data-step="6">
                <div class="step-num">6</div>
                <div class="step-label">TTD</div>
            </div>
        </div>
    </header>

    <div class="bg-surface-container-lowest rounded-2xl p-6 md:p-10 border border-outline-variant/20 shadow-lg shadow-outline-variant/5">
        <!-- ── STEP 1: Data Pelanggan ────────────────────────────────── -->
        <div class="step-panel active space-y-6" id="step-1">
            <div class="mb-8">
                <h3 class="text-sm font-bold uppercase tracking-widest text-primary flex items-center gap-2"><span class="material-symbols-outlined text-[18px]">person</span> Data Pelanggan</h3>
                <hr class="mt-4 border-surface-container-highest">
            </div>

            <div class="form-group mb-6">
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2">Cari Pelanggan <span class="text-error">*</span></label>
                <div class="autocomplete-wrapper relative">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <span class="material-symbols-outlined text-on-surface-variant/50 text-[18px]">search</span>
                    </div>
                    <input type="text" id="customer-search" class="w-full bg-surface-container-low border border-transparent focus:border-primary/30 rounded-xl text-sm focus:ring-4 focus:ring-primary/10 p-3.5 pl-11 text-on-surface transition-all outline-none"
                           placeholder="Ketik nama atau nomor HP pelanggan..." autocomplete="off">
                    <div class="autocomplete-list" id="autocomplete-list"></div>
                </div>
                <div class="text-xs text-on-surface-variant mt-2">Ketik minimal 2 karakter untuk mencari. Jika pelanggan baru, isi form di bawah.</div>
            </div>

            <!-- Form Pelanggan Baru / Edit -->
            <div id="customer-form-area" class="bg-surface-container-low/30 p-6 rounded-xl border border-outline-variant/10">
                <div class="flex items-center gap-4 mb-6">
                    <span id="customer-form-label" class="text-primary font-bold text-sm tracking-tight">— Isi data pelanggan baru —</span>
                    <hr class="flex-1 border-t border-outline-variant/20">
                </div>

                <input type="hidden" id="customer-id" name="customer_id" value="">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="customer-name">Nama Lengkap <span class="text-error">*</span></label>
                        <input type="text" id="customer-name" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary" placeholder="Contoh: Budi Santoso">
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="customer-phone">Nomor WhatsApp <span class="text-error">*</span></label>
                        <input type="tel" id="customer-phone" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary" placeholder="08123456789">
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="customer-email">Email <span class="font-normal text-on-surface-variant/60 capitalize">(opsional)</span></label>
                        <input type="email" id="customer-email" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary" placeholder="email@contoh.com">
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="customer-address">Alamat <span class="font-normal text-on-surface-variant/60 capitalize">(opsional)</span></label>
                        <input type="text" id="customer-address" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary" placeholder="Jl. Contoh No. 1">
                    </div>
                </div>
            </div>

            <div id="customer-selected-info" class="hidden bg-primary-container/20 border border-primary/20 rounded-xl p-4 md:p-5 mt-4 transition-all">
                <div class="flex justify-between items-center">
                    <div class="flex items-center gap-4">
                        <div class="w-12 h-12 rounded-full bg-primary/10 text-primary flex items-center justify-center">
                            <span class="material-symbols-outlined text-[24px]">verified_user</span>
                        </div>
                        <div>
                            <div class="font-bold text-on-surface text-lg" id="sel-name">—</div>
                            <div class="text-on-surface-variant text-sm mt-0.5" id="sel-phone">—</div>
                            <div class="text-primary text-xs font-bold mt-1 tracking-tight" id="sel-history"></div>
                        </div>
                    </div>
                    <button type="button" class="px-4 py-2 border border-outline-variant/30 text-on-surface-variant rounded-lg font-semibold text-sm hover:bg-surface-container transition-colors shadow-sm" onclick="clearCustomer()">Ganti Pelanggan</button>
                </div>
            </div>

            <div class="flex justify-end pt-8 mt-8 border-t border-outline-variant/20">
                <button type="button" class="px-8 py-3.5 bg-gradient-to-r from-primary to-primary-dim text-on-primary rounded-xl font-bold tracking-wide shadow-lg shadow-primary/20 hover:-translate-y-0.5 active:scale-95 transition-all flex items-center gap-2" onclick="goStep(2)" id="btn-step-1-next">
                    Selanjutnya <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </button>
            </div>
        </div>

        <!-- ── STEP 2: Data Perangkat ────────────────────────────────── -->
        <div class="step-panel space-y-6" id="step-2">
            <div class="mb-8">
                <h3 class="text-sm font-bold uppercase tracking-widest text-primary flex items-center gap-2"><span class="material-symbols-outlined text-[18px]">devices</span> Data Perangkat</h3>
                <hr class="mt-4 border-surface-container-highest">
            </div>

            <div class="form-group mb-8">
                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-3">Kategori Perangkat <span class="text-error">*</span></label>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 bg-surface-container-lowest p-1 rounded-xl border border-outline-variant/20 shadow-sm" id="device-type-btns">
                    <?php foreach (['laptop'=>'💻 Laptop','hp'=>'📱 Smartphone','tablet'=>'📲 Tablet','lainnya'=>'🔌 Lainnya'] as $val=>$label): ?>
                    <button type="button" class="py-3 px-2 rounded-lg border-2 border-transparent text-sm font-semibold text-on-surface-variant hover:bg-surface-container transition-all text-center focus:outline-none device-type-btn" data-value="<?= $val ?>"
                            onclick="selectDeviceType('<?= $val ?>')">
                        <?= $label ?>
                    </button>
                    <?php endforeach; ?>
                </div>
                <!-- Inline style toggle for device-type-btn active state handled in JS: we assume it maps to `.btn-primary` or adds class -->
                <input type="hidden" id="device-type" value="">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <div class="space-y-1">
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="device-brand">Merk <span class="text-error">*</span></label>
                    <input type="text" id="device-brand" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary" placeholder="Contoh: ASUS, iPhone, Samsung">
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="device-model">Model / Tipe Khusus</label>
                    <input type="text" id="device-model" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary" placeholder="Contoh: ROG Strix G15, Galaxy S23">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                <div class="space-y-1">
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="serial-number">Serial Number / IMEI</label>
                    <input type="text" id="serial-number" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary font-mono tracking-tight" placeholder="Opsional namun direkomendasikan">
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="device-password">Password / PIN Layar</label>
                    <input type="text" id="device-password" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary" placeholder="Agar teknisi bisa testing">
                </div>
            </div>

            <div class="bg-surface-container-low/50 border border-outline-variant/20 rounded-xl p-6">
                <h4 class="text-xs font-bold uppercase tracking-widest text-on-surface-variant mb-4">Penugasan & Status</h4>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="priority">Prioritas Pengerjaan</label>
                        <select id="priority" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary">
                            <option value="normal" selected>Normal</option>
                            <option value="urgent">Urgent / Jalur Cepat</option>
                            <option value="low">Rendah / Santai</option>
                        </select>
                    </div>
                    <div class="space-y-1">
                        <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="technician-select">Teknisi (Assign Awal)</label>
                        <select id="technician-select" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-sm focus:ring-2 focus:ring-primary/20 p-3 text-on-surface outline-none transition-all focus:border-primary">
                            <option value="">— Biarkan Kosong (Unassigned) —</option>
                            <?php foreach ($technicians as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center pt-8 mt-8 border-t border-outline-variant/20">
                <button type="button" class="px-6 py-3 border border-outline-variant/30 text-on-surface-variant rounded-xl font-semibold text-sm hover:bg-surface-container transition-colors shadow-sm" onclick="goStep(1)">← Kembali</button>
                <button type="button" class="px-8 py-3.5 bg-gradient-to-r from-primary to-primary-dim text-on-primary rounded-xl font-bold tracking-wide shadow-lg shadow-primary/20 hover:-translate-y-0.5 active:scale-95 transition-all flex items-center gap-2" onclick="goStep(3)" id="btn-step-2-next">
                    Selanjutnya <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </button>
            </div>
        </div>

        <!-- ── STEP 3: Checklist Kondisi ────────────────────────────── -->
        <div class="step-panel space-y-6" id="step-3">
            <div class="mb-4">
                <h3 class="text-sm font-bold uppercase tracking-widest text-primary flex items-center gap-2"><span class="material-symbols-outlined text-[18px]">fact_check</span> Checklist Fisik Dasar</h3>
                <p class="text-on-surface-variant text-sm mt-3 leading-relaxed">Pemeriksaan komponen kunci di depan pelanggan sebelum servis dimulai.</p>
                <hr class="mt-4 border-surface-container-highest">
            </div>

            <div class="bg-surface-container-lowest rounded-xl border border-outline-variant/20 p-6 md:p-8 shadow-sm">
                <div id="checklist-container" class="space-y-4">
                    <div class="flex flex-col items-center justify-center p-12 text-on-surface-variant/40" id="checklist-loading">
                        <span class="material-symbols-outlined text-4xl mb-4 animate-spin">refresh</span>
                        <div class="text-sm font-semibold tracking-wider uppercase">Memuat checklist...</div>
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center pt-8 mt-8 border-t border-outline-variant/20">
                <button type="button" class="px-6 py-3 border border-outline-variant/30 text-on-surface-variant rounded-xl font-semibold text-sm hover:bg-surface-container transition-colors shadow-sm" onclick="goStep(2)">← Kembali</button>
                <button type="button" class="px-8 py-3.5 bg-gradient-to-r from-primary to-primary-dim text-on-primary rounded-xl font-bold tracking-wide shadow-lg shadow-primary/20 hover:-translate-y-0.5 active:scale-95 transition-all flex items-center gap-2" onclick="goStep(4)">
                    Selanjutnya <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </button>
            </div>
        </div>

        <!-- ── STEP 4: Foto Kondisi Fisik ───────────────────────────── -->
        <div class="step-panel space-y-6" id="step-4">
            <div class="mb-8">
                <h3 class="text-sm font-bold uppercase tracking-widest text-primary flex items-center gap-2"><span class="material-symbols-outlined text-[18px]">add_a_photo</span> Bukti Visual (Opsional)</h3>
                <p class="text-on-surface-variant text-sm mt-3 leading-relaxed">Lampirkan foto perangkat dari berbagai sisi sebagai bukti kondisi saat diserahkan.</p>
                <hr class="mt-4 border-surface-container-highest">
            </div>

            <input type="file" id="photo-file-input" accept="image/*" multiple style="display:none;" onchange="handlePhotoFiles(this.files)">

            <div class="border-2 border-dashed border-outline-variant/40 rounded-2xl p-10 md:p-16 text-center cursor-pointer hover:border-primary hover:bg-primary/5 transition-all bg-surface-container-lowest" onclick="document.getElementById('photo-file-input').click()">
                <span class="material-symbols-outlined text-5xl text-outline-variant mb-4">photo_camera</span>
                <h4 class="text-on-surface font-bold text-lg mb-2">Klik atau ambil dari kamera</h4>
                <p class="text-on-surface-variant text-sm">JPG, PNG, WEBP (Max 5MB/foto)</p>
            </div>

            <div id="photos-preview" class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-6"></div>

            <div id="upload-progress" class="hidden mt-6 bg-surface-container-lowest border border-outline-variant/10 p-4 rounded-xl shadow-sm">
                <div class="flex justify-between items-center mb-2">
                    <span class="text-xs font-bold text-on-surface-variant uppercase tracking-wider">Mengunggah...</span>
                </div>
                <div class="h-2 w-full bg-surface-container-high rounded-full overflow-hidden">
                    <div id="upload-bar" class="h-full bg-primary transition-all duration-300 w-0"></div>
                </div>
            </div>

            <div class="flex justify-between items-center pt-8 mt-8 border-t border-outline-variant/20">
                <button type="button" class="px-6 py-3 border border-outline-variant/30 text-on-surface-variant rounded-xl font-semibold text-sm hover:bg-surface-container transition-colors shadow-sm" onclick="goStep(3)">← Kembali</button>
                <button type="button" class="px-8 py-3.5 bg-gradient-to-r from-primary to-primary-dim text-on-primary rounded-xl font-bold tracking-wide shadow-lg shadow-primary/20 hover:-translate-y-0.5 active:scale-95 transition-all flex items-center gap-2" onclick="goStep(5)">
                    Selanjutnya <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </button>
            </div>
        </div>

        <!-- ── STEP 5: Keluhan & Diagnosa ───────────────────────────── -->
        <div class="step-panel space-y-6" id="step-5">
            <div class="mb-8">
                <h3 class="text-sm font-bold uppercase tracking-widest text-primary flex items-center gap-2"><span class="material-symbols-outlined text-[18px]">assignment_add</span> Keluhan & Diagnosa</h3>
                <hr class="mt-4 border-surface-container-highest">
            </div>

            <div class="space-y-6">
                <div class="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/20 shadow-sm relative overflow-hidden">
                    <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-error/80"></div>
                    <label class="block text-xs font-bold text-on-surface flex items-center gap-2 uppercase tracking-wider mb-3" for="complaint">Keluhan Pelanggan <span class="text-error">*</span></label>
                    <textarea id="complaint" class="w-full bg-surface-container-low border border-transparent focus:border-primary/30 rounded-xl text-sm focus:ring-4 focus:ring-primary/10 p-4 text-on-surface outline-none transition-all" rows="4" placeholder="Detail kronologi / keluhan: Layar bergaris setelah jatuh, baterai mati total, dll."></textarea>
                </div>

                <div class="bg-surface-container-lowest p-6 rounded-xl border border-outline-variant/20 shadow-sm relative overflow-hidden">
                    <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-tertiary/60"></div>
                    <label class="block text-xs font-bold text-on-surface flex items-center gap-2 uppercase tracking-wider mb-3" for="initial-diagnosis">Diagnosa Awal <span class="font-normal text-on-surface-variant/60 lowercase capitalize">(Opsional)</span></label>
                    <textarea id="initial-diagnosis" class="w-full bg-surface-container-low border border-transparent focus:border-tertiary/30 rounded-xl text-sm focus:ring-4 focus:ring-tertiary/10 p-4 text-on-surface outline-none transition-all" rows="3" placeholder="Misal: Indikasi LCD pecah dalam, perlu cek arus mb."></textarea>
                </div>
                
                <div class="max-w-md">
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2" for="estimated-cost">Estimasi Biaya Sementara</label>
                    <div class="relative flex items-center">
                        <span class="absolute left-4 font-bold text-on-surface-variant pointer-events-none">Rp</span>
                        <input type="text" id="estimated-cost" class="w-full bg-surface-container-lowest border border-outline-variant/30 rounded-xl text-lg font-bold text-on-surface focus:ring-2 focus:ring-primary/20 p-3 pl-12 outline-none transition-all focus:border-primary" data-rupiah placeholder="0">
                    </div>
                    <p class="text-[11px] text-on-surface-variant mt-2 italic">* Tidak mengikat, diinfokan agar pelanggan siap dana.</p>
                </div>
            </div>

            <div class="flex justify-between items-center pt-8 mt-8 border-t border-outline-variant/20">
                <button type="button" class="px-6 py-3 border border-outline-variant/30 text-on-surface-variant rounded-xl font-semibold text-sm hover:bg-surface-container transition-colors shadow-sm" onclick="goStep(4)">← Kembali</button>
                <button type="button" class="px-8 py-3.5 bg-gradient-to-r from-primary to-primary-dim text-on-primary rounded-xl font-bold tracking-wide shadow-lg shadow-primary/20 hover:-translate-y-0.5 active:scale-95 transition-all flex items-center gap-2" onclick="goStep(6)" id="btn-step-5-next">
                    Selanjutnya <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
                </button>
            </div>
        </div>

        <!-- ── STEP 6: T&C & Tanda Tangan ───────────────────────────── -->
        <div class="step-panel space-y-6" id="step-6">
             <div class="mb-8">
                <h3 class="text-sm font-bold uppercase tracking-widest text-primary flex items-center gap-2"><span class="material-symbols-outlined text-[18px]">draw</span> Persetujuan Akhir</h3>
                <hr class="mt-4 border-surface-container-highest">
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- T&C Box -->
                <div>
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-3">Syarat & Ketentuan Servis</label>
                    <div class="bg-surface-container-low/50 border border-outline-variant/20 rounded-xl p-5 text-sm text-on-surface-variant/90 h-[220px] overflow-y-auto leading-relaxed whitespace-pre-line shadow-inner" id="tc-text-box"><?= htmlspecialchars($tcText) ?></div>
                    <label class="flex items-center gap-4 mt-6 p-4 border border-primary/30 bg-primary/5 rounded-xl cursor-pointer hover:bg-primary/10 transition-colors">
                        <input type="checkbox" id="tc-agreed" onchange="toggleSaveBtn()" class="w-5 h-5 rounded border-outline-variant text-primary focus:ring-primary">
                        <span class="font-bold text-primary text-sm flex-1">Saya dan Pelanggan mengkonfirmasi T&C ini.</span>
                    </label>
                </div>

                <!-- Signature -->
                <div>
                    <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-3">Tanda Tangan Pelanggan <span class="text-error">*</span></label>
                    <div class="bg-surface-container-lowest border-2 border-dashed border-outline-variant/40 rounded-xl w-full relative overflow-hidden group shadow-sm">
                        <canvas id="signature-canvas" class="w-full h-[220px] cursor-crosshair bg-transparent relative z-10" width="600" height="220"></canvas>
                        <div class="absolute inset-0 flex flex-col items-center justify-center text-outline-variant/30 pointer-events-none z-0" id="sig-placeholder">
                            <span class="material-symbols-outlined text-6xl mb-2">stylus</span>
                            <span class="font-bold uppercase tracking-widest text-sm">Tanda Tangan Di Sini</span>
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 mt-4">
                        <button type="button" class="px-4 py-2 border border-error/50 text-error hover:bg-error/10 rounded-lg text-xs font-bold uppercase transition-colors" onclick="clearSignature()">Ulangi TTD</button>
                        <button type="button" class="px-4 py-2 border border-outline-variant text-on-surface hover:bg-surface-container rounded-lg text-xs font-bold uppercase transition-colors flex items-center gap-1" onclick="fullscreenSign()"><span class="material-symbols-outlined text-[14px]">fullscreen</span> Layar Penuh</button>
                    </div>
                </div>
            </div>

            <div class="flex justify-between items-center pt-8 mt-8 border-t border-outline-variant/20">
                <button type="button" class="px-6 py-3 border border-outline-variant/30 text-on-surface-variant rounded-xl font-semibold text-sm hover:bg-surface-container transition-colors shadow-sm" onclick="goStep(5)">← Kembali</button>
                <button type="button" class="px-10 py-4 bg-gradient-to-r from-status-success to-[#1ba160] text-white rounded-xl font-bold tracking-wide shadow-xl shadow-status-success/30 hover:scale-[1.02] active:scale-95 transition-all text-sm uppercase flex items-center gap-3 disabled:opacity-50 disabled:grayscale disabled:pointer-events-none" id="btn-simpan" onclick="submitService()" disabled>
                    <span class="material-symbols-outlined text-lg">save</span> Simpan Form Servis
                </button>
            </div>
        </div>

        <!-- ── STEP 7: Sukses ────────────────────────────────────────── -->
        <div class="step-panel" id="step-success">
            <div class="py-12 md:py-20 flex flex-col items-center justify-center text-center">
                <div class="w-24 h-24 bg-status-success/20 rounded-full flex items-center justify-center mb-6 animate-bounce">
                    <span class="material-symbols-outlined text-status-success text-5xl">check_circle</span>
                </div>
                <h2 class="text-3xl font-extrabold text-on-surface mb-2">Servis Diterima!</h2>
                <div class="text-2xl font-mono text-primary bg-primary/10 px-6 py-2 rounded-xl mb-6 shadow-sm border border-primary/20" id="success-service-num">SRV-XXX</div>
                <p class="text-on-surface-variant font-medium max-w-md mx-auto mb-10 leading-relaxed text-sm">
                    Perangkat berhasil dicatat dalam antrian bengkel. Harap konfirmasi pelanggan dengan mencetak nota atau mengirimkan resi via WhatsApp.
                </p>

                <div class="flex flex-wrap justify-center gap-4">
                    <a id="btn-print-nota" href="#" target="_blank" class="px-6 py-3.5 bg-surface-container text-on-surface rounded-xl font-bold hover:bg-surface-container-high transition-colors shadow-sm flex items-center gap-2 border border-outline-variant/20">
                        <span class="material-symbols-outlined">print</span> Cetak Termal / A4
                    </a>
                    <a id="btn-upload-photo-mobile" href="<?= BASE_URL ?>/upload-foto.php" class="px-6 py-3.5 bg-primary/10 text-primary rounded-xl font-bold hover:bg-primary/20 transition-colors shadow-sm flex items-center gap-2 border border-primary/20">
                        <span class="material-symbols-outlined">add_a_photo</span> Upload Foto dari HP
                    </a>
                    <a id="btn-send-wa" href="#" target="_blank" class="px-6 py-3.5 bg-[#25D366] text-white rounded-xl font-bold hover:bg-[#128C7E] transition-colors shadow-lg flex items-center gap-2 shadow-[#25D366]/20">
                        <span class="material-symbols-outlined">send_to_mobile</span> Konfirmasi WhatsApp
                    </a>
                </div>
                <div class="flex gap-6 mt-10">
                    <a href="<?= BASE_URL ?>/input-servis.php" class="text-primary hover:underline font-bold text-sm tracking-wide">Terima Servis Lagi</a>
                    <span class="text-outline-variant/30">|</span>
                    <a href="<?= BASE_URL ?>/workshop.php" class="text-on-surface-variant hover:text-on-surface font-bold text-sm tracking-wide transition-colors">Buka Workshop Board</a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Fullscreen Signature Modal -->
<div class="fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 md:p-8 transition-opacity duration-300 opacity-0 pointer-events-none" id="fullscreen-sig-modal">
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-4xl max-h-[90vh] flex flex-col transform scale-95 transition-transform duration-300 relative overflow-hidden" id="fullscreen-sig-content">
        <div class="p-5 md:p-6 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
            <h3 class="text-xl font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-primary bg-primary/10 rounded-full p-2" style="font-size:24px;">draw</span> 
                Tanda Tangan Pelanggan (Layar Penuh)
            </h3>
            <button class="w-10 h-10 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors group" onclick="closeModal('fullscreen-sig-modal')">
                <span class="material-symbols-outlined text-[20px] group-hover:rotate-90 transition-transform">close</span>
            </button>
        </div>
        <div class="p-6 md:p-8 bg-surface-container-lowest overflow-hidden flex-1 relative">
            <div class="relative w-full h-[300px] md:h-[400px] border-2 border-dashed border-outline-variant/40 rounded-2xl bg-surface-container-lowest overflow-hidden shadow-sm flex group justify-center items-center" id="sig-wrapper-fs">
                <canvas id="signature-canvas-fs" class="absolute inset-0 w-full h-full cursor-crosshair bg-transparent z-10 touch-none"></canvas>
                <div class="absolute inset-0 flex flex-col items-center justify-center text-outline-variant/30 pointer-events-none z-0 transition-opacity group-hover:opacity-100" id="sig-placeholder-fs">
                    <span class="material-symbols-outlined text-[80px] mb-4">stylus</span>
                    <span class="font-bold uppercase tracking-widest text-lg">Tanda Tangan Di Sini</span>
                </div>
            </div>
        </div>
        <div class="p-5 md:p-6 border-t border-outline-variant/20 bg-surface-container-low/50 flex flex-col sm:flex-row justify-end gap-3 md:gap-4">
            <button class="px-6 py-3.5 border border-error/50 bg-error/5 hover:bg-error/10 text-error rounded-xl font-bold uppercase tracking-wide text-sm transition-all flex items-center justify-center gap-2" onclick="clearSignatureFS()">
                <span class="material-symbols-outlined text-[18px]">delete</span> Hapus
            </button>
            <button class="px-8 py-3.5 bg-gradient-to-r from-primary to-primary-dim text-on-primary rounded-xl font-bold uppercase tracking-wide text-sm shadow-[0_8px_20px_-4px_rgba(60,96,138,0.3)] hover:-translate-y-0.5 active:scale-95 transition-all flex items-center justify-center gap-2" onclick="applySignatureFS()">
                <span class="material-symbols-outlined text-[18px]">check_circle</span> Gunakan Tanda Tangan Ini
            </button>
        </div>
    </div>
</div>

<style>
#fullscreen-sig-modal.open { opacity: 1; pointer-events: auto; }
#fullscreen-sig-modal.open > div { transform: scale(1); }
</style>

<?php
$extraScripts = ['/assets/js/service-form.js'];
$inlineScript = "const TC_TEXT = " . json_encode($tcText) . ";";
include BASE_PATH . '/templates/footer.php';
?>
