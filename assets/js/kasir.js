// =============================================================================
// ServisKu — Kasir JS (Calculator + Receipt + Payment Flow)
// =============================================================================

let currentServiceId = null;
let currentBill       = {};
const PROOF_REQUIRED_METHODS = ['qris', 'transfer', 'debit', 'kredit', 'lainnya'];

// ── Init ──────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    initRupiahInputs();
    initTransferProofUploader();
    const searchBox = document.querySelector('.sk-find-box');
    const results = document.getElementById('service-search-results');
    const input = document.getElementById('service-search-input');
    searchBox.addEventListener('focusout', e => {
        if (!searchBox.contains(e.relatedTarget)) results.classList.remove('show');
    });
    searchBox.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            results.classList.remove('show');
            input.focus();
        }
        if (e.key === 'ArrowDown' && e.target === input) {
            e.preventDefault();
            results.querySelector('[tabindex="0"]')?.focus();
        }
    });

    // Preload dari URL ?service_id=
    const sid = parseInt(new URLSearchParams(window.location.search).get('service_id'));
    if (sid) {
        selectServiceId(sid);
    }

    // Kalkulator: bayar → kembalian realtime
    const bayarInput = document.getElementById('bayar-input');
    if (bayarInput) {
        bayarInput.addEventListener('input', calcKembalian);
    }

    // Diskon & service_fee → recalc total
    document.getElementById('fee-input')?.addEventListener('input', recalcTotal);
    document.getElementById('disc-input')?.addEventListener('input', recalcTotal);
});

// ── Search Servis ─────────────────────────────────────────────────────────────
let searchTimeout = null;

function searchService(q) {
    clearTimeout(searchTimeout);
    const results = document.getElementById('service-search-results');
    const keyword = String(q || '').trim();
    if (!keyword || keyword.length < 2) { results.innerHTML = ''; results.classList.remove('show'); return; }

    searchTimeout = setTimeout(async () => {
        const [serviceRes, customerRes] = await Promise.all([
            api(`${BASE_URL}/api/services.php`, { params: { search: keyword, per_page: 8 } }),
            api(`${BASE_URL}/api/customers.php`, { params: { action: 'search', q: keyword, limit: 6 } }),
        ]);

        const currentValue = document.getElementById('service-search-input')?.value?.trim() || '';
        if (currentValue !== keyword) return;

        const services = serviceRes.success ? (serviceRes.data?.services || []) : [];
        const customers = customerRes.success ? (customerRes.data || []) : [];

        if (!serviceRes.success && !customerRes.success) {
            results.textContent='Pencarian gagal. Periksa koneksi ke server toko lalu coba lagi.';
            results.classList.add('show');
            return;
        }
        if (!services.length && !customers.length) {
            results.innerHTML = `<div class="autocomplete-item text-muted">
                <span class="material-symbols-outlined" style="display:inline-block;font-size:20px;vertical-align:middle;margin-right:8px">search_off</span>
                Tidak ada servis atau pelanggan yang cocok
            </div>`;
            results.classList.add('show');
            return;
        }

        const html = [];
        if (services.length) {
            html.push(`<div class="autocomplete-section-title">Servis (${services.length})</div>`);
            html.push(services.map(s => {
                const unit = ((s.device_brand || '') + ' ' + (s.device_model || '')).trim() || s.device_type;
                const billDisplay = s.total_bill > 0 ? formatRupiah(s.total_bill) : 'Belum ada tagihan';
                const payLabel = getPayStatusLabelJS(s.payment_status);
                return `<div class="autocomplete-item" onclick="loadService(${s.id})" style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
                    <div style="flex:1">
                        <div style="font-weight:700;color:var(--primary);font-size:0.875rem;margin-bottom:4px">${escHtml(s.service_number)}</div>
                        <div style="font-weight:600;color:var(--on-surface);margin-bottom:4px">${escHtml(s.customer_name)}</div>
                        <div style="font-size:0.75rem;color:var(--on-surface-variant);margin-bottom:4px">${escHtml(unit)}</div>
                        <div style="font-size:0.72rem;color:var(--on-surface-variant)">
                            ${escHtml(getStatusLabelJS(s.status))} · ${escHtml(payLabel)}
                        </div>
                    </div>
                    <div style="text-align:right;min-width:110px;color:var(--primary);font-weight:700;font-size:0.82rem">${escHtml(billDisplay)}</div>
                </div>`;
            }).join(''));
        }

        if (customers.length) {
            html.push(`<div class="autocomplete-section-title">Pelanggan (${customers.length})</div>`);
            html.push(customers.map(c => {
                const svcCount = Number(c.total_services || 0);
                const actionText = svcCount > 0 ? `Cari servis aktif (${svcCount} riwayat)` : 'Belum ada riwayat servis';
                return `<div class="autocomplete-item" onclick="loadLatestServiceByCustomer(${c.id})" style="display:flex;justify-content:space-between;align-items:center;gap:12px">
                    <div>
                        <div style="font-weight:600;color:var(--on-surface);margin-bottom:2px">${escHtml(c.name)}</div>
                        <div style="font-size:0.75rem;color:var(--on-surface-variant)">${escHtml(c.phone || '-')}</div>
                    </div>
                    <div style="font-size:0.72rem;color:var(--on-surface-variant);text-align:right">${escHtml(actionText)}</div>
                </div>`;
            }).join(''));
        }

        results.innerHTML = html.join('');
        results.classList.add('show');
    }, 250);
}

function applyCustomerSearch(name) {
    const input = document.getElementById('service-search-input');
    if (!input) return;
    input.value = name || '';
    input.focus();
    searchService(input.value);
}

async function loadLatestServiceByCustomer(customerId) {
    const res = await api(`${BASE_URL}/api/customers.php`, { params: { action: 'detail', id: customerId } });
    if (!res.success) {
        toast.error(res.message || 'Gagal mengambil data pelanggan');
        return;
    }

    const services = res.data?.services || [];
    if (!services.length) {
        toast.info(`Pelanggan ${res.data?.name || ''} belum punya riwayat servis`);
        return;
    }

    // Prioritaskan servis yang belum lunas agar kasir langsung diarahkan ke transaksi aktif.
    const targetService = services.find(s => s.payment_status !== 'lunas') || services[0];

    document.getElementById('service-search-results')?.classList.remove('show');
    await selectServiceId(targetService.id);
}

async function loadService(id) {
    document.getElementById('service-search-results').classList.remove('show');
    selectServiceId(id);
}

let billRequest = 0;
async function selectServiceId(id) {
    const request = ++billRequest;
    const loading = document.getElementById('bill-loading');
    // Jangan terima input pada tagihan Rp0 sementara ringkasan belum dimuat.
    for (const area of ['search-area', 'bill-area', 'payment-form-area']) {
        document.getElementById(area).classList.add('hidden');
    }
    loading.hidden = false;
    const res = await api(BASE_URL + '/api/kasir.php?action=summary&id=' + encodeURIComponent(id));
    if (request !== billRequest) return;
    loading.hidden = true;
    if (!res.success) {
        resetKasir();
        toast.error(res.message || 'Tagihan gagal dimuat. Coba pilih tiket lagi.');
        return;
    }
    renderBill(res.data);
    document.getElementById('bill-area').classList.remove('hidden');
    window.history.replaceState({}, '', '?service_id=' + currentServiceId);
}

// ── Render Tagihan ────────────────────────────────────────────────────────────
function renderBill(data) {
    currentBill = data;
    currentServiceId = Number(data.service.id);

    const s      = data.service;
    const parts  = data.parts || [];
    const unit   = ((s.device_brand || '') + ' ' + (s.device_model || '')).trim() || s.device_type;

    // Header info
    document.getElementById('bill-service-num').textContent   = s.service_number;
    document.getElementById('bill-customer').textContent      = s.customer_name;
    document.getElementById('bill-unit').textContent          = unit;
    document.getElementById('bill-phone').textContent         = s.customer_phone;
    document.getElementById('bill-status').innerHTML          =
        `<span class="badge badge-${getStatusColorJS(s.status)}">${getStatusLabelJS(s.status)}</span>`;
    document.getElementById('bill-payment-status').innerHTML  =
        `<span class="badge badge-${s.payment_status === 'lunas' ? 'success' : s.payment_status === 'dp' ? 'warning' : 'secondary'}">${getPayStatusLabelJS(s.payment_status)}</span>`;
    document.getElementById('bill-paid-amount').textContent   = formatRupiah(Number(s.paid_amount || 0));
    document.getElementById('bill-paid-method').textContent   = getPayMethodLabelJS(s.payment_method);
    document.getElementById('bill-paid-at').textContent       = formatDateTimeLocal(s.paid_at);

    // Parts table
    const tbody = document.getElementById('parts-tbody');
    tbody.innerHTML = parts.length ? parts.map(p => `
        <tr>
            <td>${escHtml(p.part_name)}</td>
            <td class="text-center">${p.quantity}</td>
            <td class="text-right">Rp ${Number(p.sell_price).toLocaleString('id-ID')}</td>
            <td class="text-right font-600">Rp ${Number(p.sell_price * p.quantity).toLocaleString('id-ID')}</td>
        </tr>`) .join('') :
        '<tr><td colspan="4" class="text-center text-muted">— Tidak ada spare part —</td></tr>';

    // Fee & Discount inputs
    document.getElementById('fee-input').value  = data.service_fee > 0 ? Number(data.service_fee).toLocaleString('id-ID') : '';
    document.getElementById('disc-input').value = data.discount > 0    ? Number(data.discount).toLocaleString('id-ID')    : '';

    // Totals
    updateTotals(data.total_parts, data.service_fee, data.discount, data.dp_amount);
    if (s.status === 'batal') {
        document.getElementById('sisa-tagihan').textContent = 'Rp 0';
        document.getElementById('total-bill-big').textContent = 'Rp 0';
    }

    // Payment
    document.getElementById('bayar-input').value = '';
    document.getElementById('kembalian-display').textContent = 'Rp 0';
    document.getElementById('kasir-service-id').value = s.id;

    // Bukti pembayaran (jika sudah pernah diupload)
    const proofPath = data.receipt_photo || '';
    const proofUrl  = data.receipt_photo_url || (proofPath ? `${BASE_URL}/${proofPath}` : '');
    if (proofPath && proofUrl) {
        setTransferProof(proofPath, proofUrl, 'Bukti pembayaran tersimpan');
    } else {
        clearTransferProof(false);
    }

    updateProofHPActions(getCurrentPaymentMethod());

    // Lunas indicator
    const isPaid = s.payment_status === 'lunas';
    const handoff = document.getElementById('paid-handoff');
    handoff.hidden = !isPaid || s.status !== 'siap_diambil';
    if (!handoff.hidden) handoff.href = BASE_URL+'/garansi.php?tab=pengambilan&handoff='+s.id;
    document.getElementById('service-review').hidden = true;
    const locked = s.payment_status !== 'belum_bayar';
    if (!locked && s.status !== 'batal') recalcTotal();
    else if (document.getElementById('promo-label')) document.getElementById('promo-label').style.display = 'none';
    document.getElementById('fee-input').readOnly = locked;
    document.getElementById('disc-input').readOnly = locked;
    document.getElementById('payment-form-area').classList.toggle('hidden', isPaid || s.status === 'batal');
    document.getElementById('paid-notice').classList.toggle('hidden', !isPaid);

    if (s.status === 'batal') {
        document.getElementById('bill-payment-note').textContent = s.payment_status === 'dikembalikan' ? 'DP sudah dikembalikan.' : 'Servis dibatalkan.';
    } else if (isPaid) {
        document.getElementById('bill-payment-note').textContent =
            `Servis ini sudah lunas. Pembayaran terakhir tercatat ${formatDateTimeLocal(s.paid_at)}.`;
        document.getElementById('paid-notice-detail').innerHTML =
            `Lunas <strong>${escHtml(getPayMethodLabelJS(s.payment_method))}</strong> — ${escHtml(formatDateTimeLocal(s.paid_at))} — ${escHtml(formatRupiah(Number(s.paid_amount || data.total_bill || 0)))}`;
        if (data.refunded > 0) {
            document.getElementById('bill-payment-note').textContent +=
                ' Dana kembali ' + formatRupiah(data.refunded) + ' · Bersih ' + formatRupiah(s.paid_amount-data.refunded);
        }
    } else if (s.payment_status === 'dp') {
        const sisa = Math.max(0, Number(data.total_bill || 0) - Number(s.paid_amount || 0));
        document.getElementById('bill-payment-note').textContent =
            `Servis ini status DP. Sisa tagihan ${formatRupiah(sisa)}.`;
    } else {
        document.getElementById('bill-payment-note').textContent =
            'Belum ada pembayaran tercatat untuk servis ini.';
    }
}

function updateTotals(parts, fee, disc, dp) {
    const total   = Math.max(0, parts + fee - disc);
    const sisa    = Math.max(0, total - (dp || 0));

    document.getElementById('total-parts').textContent   = 'Rp ' + Number(parts).toLocaleString('id-ID');
    document.getElementById('total-fee').textContent     = 'Rp ' + Number(fee).toLocaleString('id-ID');
    document.getElementById('total-disc').textContent    = '- Rp ' + Number(disc).toLocaleString('id-ID');
    document.getElementById('total-bill').textContent    = 'Rp ' + Number(total).toLocaleString('id-ID');
    document.getElementById('total-dp').textContent      = 'Rp ' + Number(dp || 0).toLocaleString('id-ID');
    document.getElementById('sisa-tagihan').textContent  = 'Rp ' + Number(sisa).toLocaleString('id-ID');
    document.getElementById('total-bill-big').textContent = 'Rp ' + Number(sisa).toLocaleString('id-ID');
}

async function recalcTotal() {
    if (!currentBill) return;
    const fee  = parseFloat(document.getElementById('fee-input').value.replace(/[^0-9]/g,'')) || 0;
    let disc = parseFloat(document.getElementById('disc-input').value.replace(/[^0-9]/g,'')) || 0;
    
    // Evaluate promo
    const currentNet = Number(currentBill.total_parts || 0) + Number(fee || 0);
    const activeBill = currentBill;
    const revision = (activeBill.promoRevision || 0) + 1;
    activeBill.promoRevision = revision;
    activeBill.quotedTotal = null;
    try {
        const formData = new FormData();
        formData.append('total', currentNet);
        const manualValue = activeBill.autoDiscount === Number(disc) ? 0 : Number(disc || 0);
        formData.append('discount', String(manualValue));
        formData.append('service_fee', String(fee || 0));
        formData.append('service_id', String(activeBill.service?.id || activeBill.service_id || 0));
        const res = await api(`${BASE_URL}/api/promotions.php?action=evaluate`, {
            method: 'POST',
            body: formData
        });
        
        if (activeBill !== currentBill || activeBill.promoRevision !== revision) return;
        let promoText = '';
        if (res.success && res.data) {
            disc = Number(res.data.discount);
            activeBill.quotedTotal = Number(res.data.total);
            activeBill.autoDiscount = res.promo && res.promo.type !== 'free_item' ? disc : null;
            document.getElementById('disc-input').value = disc ? disc.toLocaleString('id-ID') : '';
        } else {
            promoText = res.message || 'Promo tidak dapat diverifikasi. Periksa kembali sebelum membayar.';
        }
        if (res.success && res.promo) {
            if (res.promo.type === 'free_item' && res.promo.reward_item_details) {
                promoText = `Promo Aktif: Gratis ${res.promo.reward_item_details.name} (Bonus diproses setelah kasir)`;
            } else if (res.promo.type === 'discount_nominal') {
                disc = Number(res.data.discount);
                document.getElementById('disc-input').value = disc.toLocaleString('id-ID');
                promoText = `Promo Aktif: Diskon Rp${disc.toLocaleString('id-ID')}`;
            } else if (res.promo.type === 'discount_percent') {
                disc = Number(res.data.discount);
                document.getElementById('disc-input').value = disc.toLocaleString('id-ID');
                promoText = `Promo Aktif: Diskon ${res.promo.reward_value}%`;
            }
        }
        
        const promoLabel = document.getElementById('promo-label');
        if (promoLabel) {
            promoLabel.textContent = promoText;
            promoLabel.style.display = promoText ? 'block' : 'none';
        }
    } catch(e) {}

    updateTotals(currentBill.total_parts, fee, disc, currentBill.dp_amount);
    calcKembalian();
}

function calcKembalian() {
    const sisa   = getSisaTagihan();
    const bayar  = parseFloat(document.getElementById('bayar-input').value.replace(/[^0-9]/g,'')) || 0;
    const kembal = Math.max(0, bayar - sisa);
    paymentPreview('service-review', getCurrentPaymentMethod(), sisa, bayar);
    document.getElementById('kembalian-display').textContent = 'Rp ' + Number(kembal).toLocaleString('id-ID');
    document.getElementById('kembalian-display').style.color = kembal > 0 ? 'var(--status-success)' : 'var(--text-muted)';
}

function getSisaTagihan() {
    const fee  = parseFloat(document.getElementById('fee-input').value.replace(/[^0-9]/g,'')) || 0;
    const disc = parseFloat(document.getElementById('disc-input').value.replace(/[^0-9]/g,'')) || 0;
    const dp   = currentBill?.dp_amount || 0;
    return Math.max(0, currentBill.total_parts + fee - disc - dp);
}

function setQuickPay(amount) {
    document.getElementById('bayar-input').value = Number(amount).toLocaleString('id-ID');
    calcKembalian();
    document.getElementById('bayar-input').focus();
}

function setExactPay() {
    const sisa = getSisaTagihan();
    setQuickPay(sisa);
}

// ── Payment Method ─────────────────────────────────────────────────────────────
function selectPayMethod(method) {
    document.getElementById('pay-method-val').value = method;
    document.querySelectorAll('.pay-method-btn').forEach(b => {
        b.classList.toggle('active', b.dataset.method === method);
        b.setAttribute('aria-pressed', String(b.dataset.method === method));
    });

    const proofWrap = document.getElementById('transfer-proof-wrap');
    if (proofWrap) {
        proofWrap.classList.toggle('hidden', !methodNeedsProof(method));
    }

    updateProofHPActions(method);

    // QRIS / Transfer: tidak perlu hitung kembalian
    const noChange = ['qris', 'transfer', 'debit', 'kredit', 'lainnya'];
    document.getElementById('kembalian-row').classList.toggle('hidden', noChange.includes(method));
    document.querySelector('.sk-cash-options').classList.toggle('exact-only', noChange.includes(method));
    calcKembalian();
}

// ── Submit Pembayaran ─────────────────────────────────────────────────────────
async function submitPayment(isDP = false) {
    const serviceId = parseInt(document.getElementById('kasir-service-id').value);
    const method_   = document.getElementById('pay-method-val').value;
    const receiptPhoto = document.getElementById('transfer-proof-path')?.value?.trim() || '';
    const bayarStr  = document.getElementById('bayar-input').value.replace(/[^0-9]/g,'');
    const bayar     = parseFloat(bayarStr) || 0;
    const fee       = parseFloat(document.getElementById('fee-input').value.replace(/[^0-9]/g,'')) || 0;
    const disc      = parseFloat(document.getElementById('disc-input').value.replace(/[^0-9]/g,'')) || 0;
    const sisa      = getSisaTagihan();
    if (!serviceId || serviceId !== Number(currentBill.service?.id)) { toast.error('Pilih servis terlebih dahulu'); return; }
    if (currentBill.quotedTotal === null) { toast.error('Tunggu pengecekan harga dan promo.'); return; }
    if (currentBill.uploading) { toast.error('Tunggu unggahan bukti selesai.'); return; }
    if (!method_)     { toast.error('Pilih metode pembayaran'); return; }
    if (methodNeedsProof(method_) && !receiptPhoto) {
        toast.error('Upload bukti pembayaran untuk metode non-tunai terlebih dahulu');
        return;
    }
    if (bayar <= 0 && sisa > 0) { toast.error('Masukkan jumlah pembayaran'); return; }
    if (sisa === 0 && !isDP && !bayar && method_ === 'tunai'
        && !confirm('Selesaikan nota Rp0 tanpa menerima uang?')) return;
    if (!isDP && bayar < sisa) {
        toast.error(`Pembayaran kurang. Sisa tagihan: Rp ${Number(sisa).toLocaleString('id-ID')}`);
        return;
    }

    const bill = currentBill;

    const payload = {
        service_id:     serviceId,
        payment_method: method_,
        paid_amount:    bayar,
        expected_total: sisa + Number(bill.dp_amount || 0),
        expected_paid: Number(bill.dp_amount || 0),
        expected_version: bill.service.version,
        service_fee:    fee,
        discount:       bill.autoDiscount === disc ? 0 : disc,
        receipt_photo:  methodNeedsProof(method_) ? (receiptPhoto || null) : null,
        is_dp:          isDP ? 1 : 0,
    };

    return submitTransaction('service:' + serviceId, `${BASE_URL}/api/kasir.php?action=pay`, payload,
        document.querySelectorAll('#btn-bayar, #btn-dp'), async result => {
            if (bill !== currentBill) return;
            document.getElementById('bayar-input').value = '';
            await selectServiceId(serviceId);
            if (result.kembalian > 0) showKembalianModal(result.kembalian);
            if (result.wa_link) setTimeout(() => showWAReceiptPrompt(result.wa_link), 1500);
        });
}

function showKembalianModal(kembalian) {
    const id = 'modal-kembalian-' + Date.now();
    let el = document.getElementById(id);
    if (!el) {
        el = document.createElement('div');
        el.className = 'hidden fixed inset-0 z-[1000] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none';
        el.id = id;
        document.body.appendChild(el);
    }
    el.innerHTML = `
        <div class="bg-surface-container-lowest rounded-3xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col transform scale-95 transition-transform duration-300 text-center">
            <div class="p-8">
                <div class="text-[3rem] mb-2 leading-none">💵</div>
                <div class="text-[10px] uppercase font-bold tracking-widest text-on-surface-variant mb-2">KEMBALIAN</div>
                <div class="text-4xl font-black text-status-success tracking-tight">
                    Rp ${Number(kembalian).toLocaleString('id-ID')}
                </div>
            </div>
            <div class="p-5 border-t border-outline-variant/20 bg-surface-container flex justify-center">
                <button class="px-8 py-3 bg-primary hover:bg-primary-dim text-on-primary rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] transition-all uppercase tracking-widest" onclick="closeModal('${id}')">OK</button>
            </div>
        </div>
        <style>
            #${id}.open { opacity: 1; pointer-events: auto; }
            #${id}.open > div { transform: scale(1); }
        </style>`;
    openModal(id);
    // Auto-close setelah 5 detik
    setTimeout(() => closeModal(id), 5000);
}

function showWAReceiptPrompt(waLink) {
    const id = 'modal-wa-receipt-' + Date.now();
    const el = document.createElement('div');
    el.className = 'hidden fixed inset-0 z-[1000] bg-inverse-surface/40 backdrop-blur-sm shadow flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none';
    el.id = id;
    el.innerHTML = `
        <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col transform scale-95 transition-transform duration-300">
            <div class="p-5 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
                <h3 class="text-lg font-bold text-on-surface flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#25D366] bg-[#25D366]/10 rounded-full p-1.5" style="font-size:18px;">chat</span> 
                    Kirim Struk ke WA?
                </h3>
                <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('${id}')">
                    <span class="material-symbols-outlined text-lg">close</span>
                </button>
            </div>
            <div class="p-6">
                <p class="text-on-surface-variant text-sm leading-relaxed">Kirim notifikasi bukti transaksi dan struk tagihan ke WhatsApp pelanggan?</p>
            </div>
            <div class="p-4 border-t border-outline-variant/20 bg-surface-container flex flex-wrap justify-end gap-2 sm:gap-3 rounded-b-2xl">
                <button class="px-4 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-lowest hover:bg-surface-container border border-outline-variant/30 transition-colors shadow-sm" onclick="closeModal('${id}')">Nanti</button>
                <button class="px-4 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-bright hover:bg-surface-container border border-outline-variant/30 transition-colors shadow-sm flex items-center gap-1.5" onclick="printReceipt(); closeModal('${id}')">
                    <span class="material-symbols-outlined text-[16px]">print</span> Cetak
                </button>
                <a href="${escHtml(waLink)}" target="_blank" onclick="closeModal('${id}')" class="flex-1 sm:flex-none px-4 py-2.5 bg-[#25D366] hover:bg-[#20BE5C] text-white rounded-xl font-bold text-sm shadow-[0_4px_12px_-2px_rgba(37,211,102,0.4)] transition-all flex items-center justify-center gap-1.5">
                    <span class="material-symbols-outlined text-[16px]">send</span> Kirim WA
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

function printReceipt() {
    const id = currentServiceId || parseInt(document.getElementById('kasir-service-id').value);
    if (id) window.open(`${BASE_URL}/cetak-nota.php?id=${id}&type=pembayaran&print=1`, '_blank');
}

function resetKasir() {
    ++billRequest;
    document.getElementById('kasir-service-id').value = '';
    document.getElementById('bill-loading').hidden = true;
    document.getElementById('payment-form-area').classList.add('hidden');
    document.getElementById('bayar-input').value = '';
    document.getElementById('pay-method-val').value = '';
    document.getElementById('transfer-proof-wrap').classList.add('hidden');
    document.getElementById('kembalian-row').classList.remove('hidden');
    document.querySelector('.sk-cash-options').classList.remove('exact-only');
    document.querySelectorAll('.pay-method-btn').forEach(btn => {
        btn.classList.remove('active');
        btn.setAttribute('aria-pressed','false');
    });
    currentServiceId = null;
    currentBill      = {};
    clearTransferProof(false);
    updateProofHPActions('');
    document.getElementById('search-area')?.classList.remove('hidden');
    document.getElementById('bill-area')?.classList.add('hidden');
    document.getElementById('service-search-input').value = '';
    document.getElementById('service-search-input').focus();
    window.history.replaceState({}, '', window.location.pathname);
}

// ── Upload Bukti Pembayaran ─────────────────────────────────────────────────
function initTransferProofUploader() {
    const fileInput = document.getElementById('transfer-proof-input');
    const btnPick   = document.getElementById('btn-transfer-proof');
    const btnRemove = document.getElementById('btn-transfer-proof-remove');

    btnPick?.addEventListener('click', () => fileInput?.click());

    fileInput?.addEventListener('change', async () => {
        const file = fileInput.files?.[0];
        if (!file) return;
        await uploadTransferProofFile(file);
    });

    btnRemove?.addEventListener('click', () => {
        clearTransferProof(true);
    });
}

async function uploadTransferProofFile(file) {
    const serviceId = parseInt(document.getElementById('kasir-service-id')?.value || '0', 10);
    if (!serviceId) {
        toast.error('Pilih servis dulu sebelum upload bukti pembayaran');
        clearTransferProof(false);
        return;
    }

    const bill = currentBill;
    if (bill.uploading) return;
    clearTransferProof(false);
    if (!file.type?.startsWith('image/')) {
        toast.error('File bukti harus berupa gambar');
        return;
    }

    const statusEl = document.getElementById('transfer-proof-status');
    if (statusEl) statusEl.textContent = 'Mengupload bukti pembayaran...';

    const fd = new FormData();
    fd.append('proof', file);
    fd.append('service_id', String(serviceId));
    fd.append('payment_method', getCurrentPaymentMethod());

    bill.uploading = true;
    const res = await api(`${BASE_URL}/api/kasir.php?action=upload-proof`, { method: 'POST', body: fd });
    bill.uploading = false;
    if (bill !== currentBill) return;
    if (!res.success) {
        if (statusEl) statusEl.textContent = '';
        toast.error(res.message || 'Gagal upload bukti pembayaran');
        return;
    }

    const path = res.data?.receipt_photo || '';
    const url  = res.data?.receipt_photo_url || (path ? `${BASE_URL}/${path}` : '');

    if (!path || !url) {
        if (statusEl) statusEl.textContent = '';
        toast.error('Upload bukti pembayaran gagal: path file tidak valid');
        return;
    }

    bill.service.version = res.data.version;
    setTransferProof(path, url, 'Bukti pembayaran siap dipakai untuk transaksi');
    toast.success('Bukti pembayaran berhasil diupload');
}

function setTransferProof(path, url, status = '') {
    const inputPath   = document.getElementById('transfer-proof-path');
    const previewWrap = document.getElementById('transfer-proof-preview-wrap');
    const previewImg  = document.getElementById('transfer-proof-preview');
    const statusEl    = document.getElementById('transfer-proof-status');

    if (inputPath) inputPath.value = path || '';
    if (previewImg) previewImg.src = url || '';

    if (previewWrap) {
        previewWrap.classList.toggle('hidden', !(path && url));
    }
    if (statusEl) {
        statusEl.textContent = status || '';
    }
}

function clearTransferProof(showToast = false) {
    const inputPath   = document.getElementById('transfer-proof-path');
    const fileInput   = document.getElementById('transfer-proof-input');
    const previewWrap = document.getElementById('transfer-proof-preview-wrap');
    const previewImg  = document.getElementById('transfer-proof-preview');
    const statusEl    = document.getElementById('transfer-proof-status');

    if (inputPath) inputPath.value = '';
    if (fileInput) fileInput.value = '';
    if (previewImg) previewImg.src = '';
    if (previewWrap) previewWrap.classList.add('hidden');
    if (statusEl) statusEl.textContent = '';

    if (showToast) {
        toast.info('Bukti pembayaran dihapus dari form');
    }
}

function methodNeedsProof(method) {
    return PROOF_REQUIRED_METHODS.includes(String(method || '').toLowerCase());
}

function getCurrentPaymentMethod() {
    return String(document.getElementById('pay-method-val')?.value || '').toLowerCase();
}

function updateProofHPActions(method = '') {
    const methodNormalized = String(method || '').toLowerCase();
    const serviceId = parseInt(document.getElementById('kasir-service-id')?.value || '0', 10);
    const btnHp = document.getElementById('btn-transfer-proof-hp');
    const qrWrap = document.getElementById('transfer-proof-qr-wrap');
    const qrImg = document.getElementById('transfer-proof-qr');

    if (!btnHp) return;

    if (!serviceId || !methodNeedsProof(methodNormalized)) {
        btnHp.href = '#';
        btnHp.classList.add('pointer-events-none', 'opacity-50');
        qrWrap?.classList.add('hidden');
        if (qrImg) qrImg.src = '';
        return;
    }

    const hpUrl = `${BASE_URL}/upload-bukti-bayar.php?service_id=${serviceId}&method=${encodeURIComponent(methodNormalized)}`;
    btnHp.href = hpUrl;
    btnHp.classList.remove('pointer-events-none', 'opacity-50');

    if (qrWrap && qrImg) {
        const code=qrcode(0,'M');
        code.addData(hpUrl);
        code.make();
        qrImg.src=code.createDataURL(6,24);
        qrWrap.classList.remove('hidden');
    }
}

// ── Pengeluaran Modal ─────────────────────────────────────────────────────────
async function submitPengeluaran() {
    const desc = document.getElementById('expense-desc').value.trim();
    const amt  = parseFloat(document.getElementById('expense-amount').value.replace(/[^0-9]/g,'')) || 0;
    const btn  = document.getElementById('btn-expense');

    if (!desc) { toast.error('Keterangan pengeluaran wajib diisi'); return; }
    if (amt <= 0) { toast.error('Jumlah harus lebih dari 0'); return; }

    await submitTransaction('finance:expense', BASE_URL + '/api/finance.php',
        {type:'pengeluaran',description:desc,amount:amt,method:'tunai'}, [btn], () => {
            closeModal('modal-expense');
            document.getElementById('expense-desc').value = '';
            document.getElementById('expense-amount').value = '';
        });
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function getStatusLabelJS(s) {
    const map = {antrian:'Antrian',dicek:'Sedang Dicek',menunggu_part:'Menunggu Part',dikerjakan:'Dikerjakan',selesai:'Selesai',siap_diambil:'Siap Diambil',diambil:'Sudah Diambil',batal:'Dibatalkan'};
    return map[s] || s;
}
function getStatusColorJS(s) {
    const map = {antrian:'warning',dicek:'info',menunggu_part:'secondary',dikerjakan:'primary',selesai:'success',siap_diambil:'success',diambil:'dark',batal:'danger'};
    return map[s] || 'secondary';
}
function getPayStatusLabelJS(s) {
    return {belum_bayar:'Belum Bayar',dp:'DP / Cicil',lunas:'Lunas',dikembalikan:'DP dikembalikan'}[s] || s;
}
function getPayMethodLabelJS(method) {
    const map = {tunai:'Tunai',qris:'QRIS',transfer:'Transfer',debit:'Debit',kredit:'Kredit',lainnya:'Lainnya'};
    const key = String(method || '').toLowerCase();
    return map[key] || method || '-';
}
function formatDateTimeLocal(dateString) {
    if (!dateString) return '-';
    const isoLike = String(dateString).replace(' ', 'T');
    const dt = new Date(isoLike);
    if (Number.isNaN(dt.getTime())) return String(dateString);
    return dt.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}
