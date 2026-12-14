// =============================================================================
// ServisKu — Global App JavaScript
// =============================================================================

// ── Sidebar Toggle ────────────────────────────────────────────────────────────
let menuTrigger;
function toggleSidebar() {
  const sidebar = document.getElementById('sidebar');
  if (!sidebar) return;
  if (!sidebar.inert) return closeSidebar();
  menuTrigger = document.activeElement;
  sidebar.inert = false;
  document.querySelector('.sk-main').inert = true;
  document.querySelector('.sk-shade').hidden = false;
  document.body.classList.add('sk-menu-open');
  document.getElementById('open-sidebar').setAttribute('aria-expanded','true');
  document.getElementById('close-sidebar').focus();
}

function closeSidebar() {
  const sidebar = document.getElementById('sidebar');
  if (!sidebar || sidebar.inert) return;
  document.querySelector('.sk-main').inert = false;
  document.querySelector('.sk-shade').hidden = true;
  document.body.classList.remove('sk-menu-open');
  sidebar.inert = true;
  const trigger = document.getElementById('open-sidebar');
  trigger.setAttribute('aria-expanded','false');
  (menuTrigger && menuTrigger!==document.body ? menuTrigger : trigger).focus();
}

// ── Dropdown ──────────────────────────────────────────────────────────────────
function toggleDropdown(id) {
  const el  = document.getElementById(id);
  const isOpen = el.classList.contains('open');
  // Tutup semua dropdown lain
  document.querySelectorAll('.dropdown.open').forEach(d => d.classList.remove('open'));
  if (!isOpen) el.classList.add('open');
}

// Tutup dropdown saat klik di luar
document.addEventListener('click', (e) => {
  if (!e.target.closest('.dropdown')) {
    document.querySelectorAll('.dropdown.open').forEach(d => d.classList.remove('open'));
  }
});

// ── Toast Notifications ───────────────────────────────────────────────────────
const TOAST_ICONS = {
  success: 'check_circle',
  error:   'error',
  warning: 'warning',
  info:    'info',
};

const TOAST_COLORS = {
  success: 'bg-status-success text-white',
  error:   'bg-status-danger text-white',
  warning: 'bg-status-warning text-white',
  info:    'bg-primary text-white',
};

function showToast(message, type = 'info', duration = 3500) {
  let container = document.getElementById('toast-container');
  if (!container) {
    container = document.createElement('div');
    container.id = 'toast-container';
    container.className = 'fixed top-4 right-4 z-[999] flex flex-col gap-2 pointer-events-none';
    document.body.appendChild(container);
  }

  const toast = document.createElement('div');
  const colorClass = TOAST_COLORS[type] || TOAST_COLORS.info;
  const icon = TOAST_ICONS[type] || 'info';
  
  toast.className = `flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg min-w-[280px] max-w-[380px] pointer-events-auto transform transition-all duration-300 translate-x-[120%] opacity-0 ${colorClass}`;
  
  toast.innerHTML = `
    <span class="material-symbols-outlined shrink-0">${icon}</span>
    <span class="text-sm font-medium pr-2">${escHtml(message)}</span>
  `;
  container.appendChild(toast);

  // Trigger animation in
  requestAnimationFrame(() => {
    toast.classList.remove('translate-x-[120%]', 'opacity-0');
    toast.classList.add('translate-x-0', 'opacity-100');
  });

  setTimeout(() => {
    // Animation out
    toast.classList.remove('translate-x-0', 'opacity-100');
    toast.classList.add('translate-x-[120%]', 'opacity-0');
    setTimeout(() => toast.remove(), 300);
  }, duration);
}

// Shortcuts
const toast = {
  success: (msg, dur) => showToast(msg, 'success', dur),
  error:   (msg, dur) => showToast(msg, 'error', dur),
  warning: (msg, dur) => showToast(msg, 'warning', dur),
  info:    (msg, dur) => showToast(msg, 'info', dur),
};

// ── AJAX Helper ───────────────────────────────────────────────────────────────

/**
 * Fetch JSON dari API
 * @param {string} url   - URL endpoint
 * @param {object} opts  - Options: method, body (object/FormData), params, signal
 * @returns {Promise<{success, message, data}>}
 */
async function api(url, opts = {}) {
  const { method = 'GET', body, params } = opts;

  let fetchUrl = url;
  if (params) {
    const qs = new URLSearchParams(params).toString();
    fetchUrl += (url.includes('?') ? '&' : '?') + qs;
  }

  const fetchOpts = { method, credentials: 'same-origin' };
  if (body) {
    if (body instanceof FormData) {
      fetchOpts.body = body;
    } else {
      fetchOpts.headers = { 'Content-Type': 'application/json' };
      fetchOpts.body = JSON.stringify(body);
    }
  }

  try {
    const res = await fetch(fetchUrl, fetchOpts);
    const raw = await res.text();

    let json = null;
    try {
      json = raw ? JSON.parse(raw) : null;
    } catch (parseErr) {
      const looksLikeLogin = raw.includes('<form') && raw.toLowerCase().includes('login');
      const looksLikeHtml  = /^\s*</.test(raw);

      if (looksLikeLogin) {
        return {
          success: false,
          message: 'Sesi login berakhir. Silakan refresh halaman lalu login kembali.',
          data: null,
        };
      }

      if (looksLikeHtml) {
        console.error('API returned HTML instead of JSON:', {
          url: fetchUrl,
          status: res.status,
          snippet: raw.slice(0, 300),
        });
        return {
          success: false,
          message: `Server mengembalikan response tidak valid (HTTP ${res.status}).`,
          data: null,
        };
      }

      console.error('API JSON parse error:', parseErr, { url: fetchUrl, status: res.status, raw });
      return {
        success: false,
        message: `Response API tidak valid (HTTP ${res.status}).`,
        data: null,
      };
    }

    if (!json || typeof json !== 'object' || !('success' in json)) {
      return {
        success: false,
        message: `Format response API tidak dikenali (HTTP ${res.status}).`,
        data: null,
      };
    }

    if (opts.transaction) json.confirmed = true;
    return json;
  } catch (err) {
    console.error('API Error:', err);
    return { success: false, message: 'Koneksi gagal. Periksa server.', data: null };
  }
}

// Pertahankan hanya ID permintaan di tab sampai server mengembalikan hasil JSON.
const pendingTransactions = new Map();
// Pratinjau saja. Jumlah final selalu mengikuti respons transaksi.
function paymentPreview(target, method, due, tendered) {
  const box = document.getElementById(target);
  const rupiah = n => 'Rp ' + Number(n).toLocaleString('id-ID');
  box.hidden = !tendered;
  const excess = method && method !== 'tunai' && tendered > due;
  box.classList.toggle('is-warning', Boolean(excess));
  if (!method) box.textContent = 'Pilih metode pembayaran.';
  else if (excess) box.textContent = 'Nominal nontunai melebihi sisa tagihan. Periksa kembali jumlah dan bukti.';
  else if (tendered < due) box.textContent = 'Jika disimpan sebagai DP, sisa tagihan ' + rupiah(due - tendered) + '.';
  else box.textContent = 'Penerimaan bersih ' + rupiah(due) + ' · ' + method.toUpperCase();
}

async function submitTransaction(scope, url, body, buttons, onSaved, proof = null) {
  if (pendingTransactions.has(scope)) return;
  const key = 'servisku:' + BASE_URL + ':' + scope;
  const controls = [...buttons].filter(Boolean);
  pendingTransactions.set(scope, true);
  controls.forEach(btn => { btn.disabled = true; });
  try {
    let id = sessionStorage.getItem(key);
    if (!id) {
      id = Array.from(crypto.getRandomValues(new Uint8Array(16)), n => n.toString(16).padStart(2,'0')).join('');
      sessionStorage.setItem(key, id);
    }
    let payload = {...body, request_id:id};
    if (proof) {
      const form = new FormData();
      for (const [name,value] of Object.entries(payload)) form.append(name, String(value));
      form.append('proof',proof);
      payload = form;
    }
    const result = await api(url, {method:'POST', transaction:true, body:payload});
    if (!result.confirmed) {
      toast.error('Hasil belum diketahui. Periksa nota atau kirim ulang dengan data yang sama.');
      return;
    }
    sessionStorage.removeItem(key);
    if (!result.success) { toast.error(result.message); return; }
    toast.success(result.message);
    await onSaved(result.data);
  } catch (error) {
    toast.error('Periksa riwayat nota dan akses penyimpanan browser sebelum mencoba lagi.');
  } finally {
    pendingTransactions.delete(scope);
    controls.forEach(btn => { btn.disabled = false; });
  }
}

// ── Modal System ──────────────────────────────────────────────────────────────

const modalOrigins = new WeakMap();
function openModal(id) {
  const backdrop = document.getElementById(id);
  if (!backdrop) return;

  if (!backdrop.classList.contains('open')) modalOrigins.set(backdrop, document.activeElement);
  backdrop.setAttribute('role', 'dialog');
  backdrop.setAttribute('aria-modal', 'true');
  const heading = backdrop.querySelector('h2,h3,h4');
  if (heading) {
    if (!heading.id) heading.id = id + '-heading';
    backdrop.setAttribute('aria-labelledby', heading.id);
  }
  backdrop.classList.remove('hidden', 'opacity-0', 'pointer-events-none');
  backdrop.classList.add('open', 'opacity-100', 'pointer-events-auto');

  const dialog = backdrop.firstElementChild;
  if (dialog) {
    dialog.classList.remove('scale-95', 'translate-y-4');
    dialog.classList.add('scale-100', 'translate-y-0');
  }

  document.body.style.overflow = 'hidden';
  requestAnimationFrame(() => {
    if (!backdrop.classList.contains('open')) return;
    const fields = backdrop.querySelectorAll('input:not([type=hidden]), select, textarea');
    const first = Array.from(fields).find(el => !el.disabled && el.getClientRects().length);
    (first || backdrop.querySelector('button'))?.focus();
  });
}

function closeModal(id) {
  const backdrop = document.getElementById(id);
  if (!backdrop) return;

  backdrop.classList.remove('open', 'opacity-100', 'pointer-events-auto');
  backdrop.classList.add('opacity-0', 'pointer-events-none');

  const dialog = backdrop.firstElementChild;
  if (dialog) {
    dialog.classList.remove('scale-100', 'translate-y-0');
    dialog.classList.add('scale-95');
  }

  if (!document.querySelector('.modal-backdrop.open')) document.body.style.overflow = '';
  const origin = modalOrigins.get(backdrop);
  if (origin?.isConnected) origin.focus({preventScroll:true});
  modalOrigins.delete(backdrop);
}

// Tutup modal saat klik backdrop
document.addEventListener('click', (e) => {
  if (e.target.classList.contains('modal-backdrop')) {
    closeModal(e.target.id);
  }
});

// Tutup modal dengan Escape
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    const openBackdrop = document.querySelector('.modal-backdrop.open');
    if (openBackdrop) closeModal(openBackdrop.id);
  }
});

// ── Confirmation Dialog ───────────────────────────────────────────────────────

function confirmAction(message, onConfirm, opts = {}) {
  const { title = 'Konfirmasi', confirmText = 'Ya, Lanjutkan', cancelText = 'Batal', danger = false } = opts;

  // Buat modal konfirmasi dinamis
  const id = 'confirm-modal-' + Date.now();
  const el = document.createElement('div');
  el.className = 'fixed inset-0 z-[999] bg-inverse-surface/40 backdrop-blur-sm flex items-center justify-center p-4 transition-opacity duration-300 opacity-0 pointer-events-none modal-backdrop';
  el.id = id;
  
  const btnClass = danger 
    ? 'bg-status-danger hover:bg-[#b91c1c] text-white shadow-sm hover:-translate-y-0.5 transition-all' 
    : 'bg-primary hover:bg-primary-dim text-on-primary shadow-[0_4px_12px_-2px_rgba(60,96,138,0.4)] hover:-translate-y-0.5 transition-all';
    
  const icon = danger ? 'warning' : 'help';
  const iconColor = danger ? 'text-status-danger bg-status-danger-bg' : 'text-primary bg-primary-container';

  el.innerHTML = `
    <div class="bg-surface-container-lowest rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden flex flex-col transform scale-95 transition-transform duration-300">
      <div class="p-5 border-b border-outline-variant/20 flex justify-between items-center bg-surface-container-low/50">
        <h3 class="text-title-md font-bold text-on-surface flex items-center gap-2">
            <span class="material-symbols-outlined rounded-full p-1.5 ${iconColor}" style="font-size:20px;">${icon}</span> 
            ${escHtml(title)}
        </h3>
        <button class="w-8 h-8 rounded-full hover:bg-surface-container flex items-center justify-center text-on-surface-variant transition-colors" onclick="closeModal('${id}')">
            <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
      </div>
      <div class="p-6">
        <p class="text-on-surface text-sm font-medium leading-relaxed">${escHtml(message)}</p>
      </div>
      <div class="p-5 border-t border-outline-variant/20 bg-surface-container flex justify-end gap-3">
        <button class="px-5 py-2.5 rounded-xl text-on-surface font-bold text-sm bg-surface-container-low hover:bg-surface-container-highest border border-outline-variant/30 transition-all cursor-pointer" onclick="closeModal('${id}')">${escHtml(cancelText)}</button>
        <button class="px-5 py-2.5 rounded-xl font-bold text-sm cursor-pointer ${btnClass}" id="confirm-ok-${id}">
          ${escHtml(confirmText)}
        </button>
      </div>
    </div>
  `;
  document.body.appendChild(el);
  
  // Custom open for confirm modal to manipulate Tailwind classes
  requestAnimationFrame(() => {
    el.classList.remove('opacity-0', 'pointer-events-none');
    el.classList.add('opacity-100', 'pointer-events-auto');
    el.querySelector('div').classList.remove('scale-95');
    el.querySelector('div').classList.add('scale-100');
  });

  document.getElementById('confirm-ok-' + id).onclick = () => {
    // Custom close
    el.classList.add('opacity-0', 'pointer-events-none');
    el.classList.remove('opacity-100', 'pointer-events-auto');
    el.querySelector('div').classList.add('scale-95');
    el.querySelector('div').classList.remove('scale-100');
    setTimeout(() => el.remove(), 300);
    onConfirm();
  };
}

// ── Tab System ────────────────────────────────────────────────────────────────

function initTabs(containerSelector = '.tab-nav') {
  document.querySelectorAll(containerSelector).forEach(nav => {
    nav.querySelectorAll('.tab-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const target = btn.dataset.tab;

        nav.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');

        document.querySelectorAll('.tab-content').forEach(pane => {
          pane.classList.toggle('active', pane.id === target);
        });
      });
    });
  });
}

// ── Search / Filter Utility ───────────────────────────────────────────────────

function liveSearch(inputId, tableBodyId, colIndexes = []) {
  const input = document.getElementById(inputId);
  if (!input) return;

  input.addEventListener('input', () => {
    const q    = input.value.toLowerCase().trim();
    const rows = document.querySelectorAll(`#${tableBodyId} tr`);
    rows.forEach(row => {
      const cells = row.querySelectorAll('td');
      const text   = (colIndexes.length > 0
        ? colIndexes.map(i => cells[i]?.textContent || '').join(' ')
        : row.textContent
      ).toLowerCase();
      row.style.display = text.includes(q) ? '' : 'none';
    });
  });
}

// ── Format Helpers ─────────────────────────────────────────────────────────────

function formatRupiah(amount) {
  if (isNaN(amount)) return 'Rp 0';
  return 'Rp ' + Number(amount).toLocaleString('id-ID');
}

function escHtml(str) {
  const d = document.createElement('div');
  d.textContent = str;
  return d.innerHTML;
}

// ── WA Link Helper ────────────────────────────────────────────────────────────

function openWALink(phone, message) {
  const normalized = phone.replace(/[^0-9]/g, '').replace(/^0/, '62');
  const url = `https://wa.me/${normalized}?text=${encodeURIComponent(message)}`;
  window.open(url, '_blank', 'noopener,noreferrer');
}

// ── Print Utility ─────────────────────────────────────────────────────────────

function printPage() {
  window.print();
}

function printElement(elementId) {
  const el = document.getElementById(elementId);
  if (!el) return;
  const printWin = window.open('', '_blank', 'width=800,height=600');
  printWin.document.write(`
    <html><head>
    <title>Cetak</title>
    <link rel="stylesheet" href="${window.location.origin}/assets/css/style.css">
    <link rel="stylesheet" href="${window.location.origin}/assets/css/print.css">
    </head><body class="print-only">
    ${el.outerHTML}
    <script>window.onload=()=>{window.print();window.close();}<\/script>
    </body></html>
  `);
  printWin.document.close();
}

// ── Image Preview ─────────────────────────────────────────────────────────────

function previewImage(input, previewId) {
  const preview = document.getElementById(previewId);
  if (!preview || !input.files || !input.files[0]) return;
  const reader = new FileReader();
  reader.onload = (e) => {
    preview.src = e.target.result;
    preview.style.display = 'block';
  };
  reader.readAsDataURL(input.files[0]);
}

// ── Rupiah Input Auto-Format ──────────────────────────────────────────────────

function initRupiahInputs() {
  document.querySelectorAll('input[data-rupiah]').forEach(input => {
    input.addEventListener('input', () => {
      let val = input.value.replace(/[^0-9]/g, '');
      input.value = val ? Number(val).toLocaleString('id-ID') : '';
    });
  });
}

// ── Auto-dismiss Flash Messages ───────────────────────────────────────────────

function initFlashMessages() {
  document.querySelectorAll('.flash-message').forEach(el => {
    const type = el.dataset.type || 'info';
    const msg  = el.dataset.message || el.textContent;
    if (msg) showToast(msg, type);
    el.remove();
  });
}

// ── Number field: format on blur ──────────────────────────────────────────────
function parseRupiah(str) {
  return parseInt(str.replace(/[^0-9]/g, ''), 10) || 0;
}

// ── Init on DOM Ready ─────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  initTabs();
  initRupiahInputs();
  initFlashMessages();

  closeSidebar();
  window.matchMedia('(min-width: 768px)').addEventListener('change', closeSidebar);
  document.addEventListener('keydown',e=>{
    if (e.key==='Escape') closeSidebar();
  });
});
