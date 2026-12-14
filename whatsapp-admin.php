<?php
// =============================================================================
// ServisKu - WhatsApp Gateway (Simplified: QR + Status only)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

requireAuth();
if (!hasRole(['admin'])) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$pageTitle  = 'WhatsApp Gateway';
$activePage = 'whatsapp-admin';

// JANGAN panggil gateway di server-side (bikin lambat)
// Status akan di-fetch via JS setelah page load
$state = 'loading';
$isOnline = false;
$account = null;

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="sk-section p-6 lg:p-8 min-h-[calc(100vh-64px)]">
    <div class="max-w-2xl mx-auto space-y-6">

        <!-- Header -->
        <div class="flex items-center gap-3">
            <span class="material-symbols-outlined text-primary text-3xl">chat</span>
            <div>
                <h1 class="text-2xl font-bold text-on-surface">WhatsApp Gateway</h1>
                <p class="text-sm text-on-surface-variant">Periksa koneksi perangkat dan status pengiriman pesan.</p>
            </div>
        </div>

        <!-- Status Card (content filled by JS) -->
        <div id="wa-card" class="bg-surface-container-lowest rounded-2xl border border-outline-variant/10 shadow-sm overflow-hidden">
            <div class="p-6" id="wa-content">
                <!-- Loading state -->
                <div class="text-center py-8">
                    <span class="material-symbols-outlined text-4xl text-outline animate-pulse">sync</span>
                    <p class="text-sm text-on-surface-variant mt-2">Memeriksa koneksi...</p>
                </div>
            </div>
        </div>

        <!-- Info -->
        <div class="bg-yellow-50 border border-yellow-200 rounded-xl p-4">
            <div class="flex items-start gap-3">
                <span class="material-symbols-outlined text-yellow-600 text-[18px] mt-0.5">warning</span>
                <div class="text-xs text-yellow-800">
                    <p class="font-bold">Risiko</p>
                    <p class="mt-0.5">Fitur ini menggunakan protokol tidak resmi. Nomor WA dapat diblokir tanpa peringatan oleh Meta.</p>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
const WA_BASE = '<?= BASE_URL ?>';

// Fetch status segera setelah page load
checkStatus();
let pollTimer = setInterval(checkStatus, 8000);

async function checkStatus() {
    const el = document.getElementById('wa-content');
    try {
        const r = await fetch(WA_BASE + '/api/wa-status.php', { credentials: 'same-origin' });
        if (!r.ok) throw new Error('HTTP ' + r.status);
        const j = await r.json();

        if (!j.success || !j.data) {
            renderOffline(el);
            return;
        }

        const state = j.data.state;
        const account = j.data.account;

        if (!j.data.gatewayRunning) {
            renderOffline(el);
        } else if (state === 'connected' && account) {
            renderConnected(el, account);
        } else if (state === 'qr_pending') {
            renderQR(el);
        } else {
            renderDisconnected(el, state);
        }
    } catch(e) {
        renderOffline(el);
    }
}

function renderConnected(el, account) {
    el.innerHTML = `
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-[20px]">wifi</span> Status
            </h2>
            <span class="flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-green-100 text-green-700">
                <span class="w-2 h-2 rounded-full bg-green-500"></span> Terhubung
            </span>
        </div>
        <div class="flex items-center gap-4 p-4 bg-green-50 rounded-xl border border-green-200">
            <div class="w-12 h-12 rounded-full bg-green-200 text-green-700 flex items-center justify-center font-bold text-lg">
                ${(account.name || 'W').charAt(0)}
            </div>
            <div>
                <p class="font-bold text-on-surface">${account.name || '-'}</p>
                <p class="text-sm text-on-surface-variant font-mono">+${account.phone || '-'}</p>
            </div>
            <button onclick="doLogout()" class="ml-auto px-4 py-2 bg-red-100 text-red-700 text-xs font-bold rounded-lg hover:bg-red-200 transition-colors">
                Logout
            </button>
        </div>
        <p class="text-xs text-on-surface-variant mt-3">✅ Pesan WA terkirim otomatis saat status servis berubah.</p>`;
}

function renderQR(el) {
    el.innerHTML = `
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-[20px]">wifi</span> Status
            </h2>
            <span class="flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-yellow-100 text-yellow-700">
                <span class="w-2 h-2 rounded-full bg-yellow-500 animate-pulse"></span> Menunggu QR Scan
            </span>
        </div>
        <div class="text-center">
            <div class="inline-block p-4 bg-white rounded-xl border shadow-sm">
                <div id="qr-loading" class="w-64 h-64 flex items-center justify-center">
                    <span class="material-symbols-outlined text-5xl text-gray-300 animate-pulse">qr_code_2</span>
                </div>
                <img id="qr-image" class="hidden w-64 h-64" alt="QR Code">
            </div>
            <p class="text-xs text-on-surface-variant mt-4">Buka WhatsApp di HP → Menu (⋮) → Linked Devices → Link a Device</p>
        </div>`;
    fetchQR();
}

function renderDisconnected(el, state) {
    el.innerHTML = `
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-[20px]">wifi</span> Status
            </h2>
            <span class="flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-600">
                <span class="w-2 h-2 rounded-full bg-gray-400"></span> ${state || 'Disconnected'}
            </span>
        </div>
        <div class="text-center py-4">
            <p class="text-sm text-on-surface-variant mb-4">WhatsApp belum terhubung.</p>
            <button onclick="doStart()" id="btn-start" class="px-6 py-2.5 bg-primary text-white font-bold rounded-xl hover:opacity-90 transition-all text-sm">
                Start Session
            </button>
        </div>`;
}

function renderOffline(el) {
    el.innerHTML = `
        <div class="flex items-center justify-between mb-4">
            <h2 class="font-bold text-on-surface flex items-center gap-2">
                <span class="material-symbols-outlined text-[20px]">wifi</span> Status
            </h2>
            <span class="flex items-center gap-2 px-3 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-600">
                <span class="w-2 h-2 rounded-full bg-gray-400"></span> Offline
            </span>
        </div>
        <div class="p-4 bg-gray-50 rounded-xl border border-gray-200 text-center">
            <span class="material-symbols-outlined text-4xl text-gray-400">cloud_off</span>
            <p class="font-bold text-on-surface mt-2">Gateway Tidak Aktif</p>
            <p class="text-xs text-on-surface-variant mt-1">Jalankan: <code class="bg-gray-200 px-2 py-0.5 rounded">cd wa-gateway && node src/index.js</code></p>
        </div>`;
}

async function doStart() {
    const btn = document.getElementById('btn-start');
    if (btn) { btn.disabled = true; btn.textContent = 'Memulai...'; }
    try {
        const r = await fetch(WA_BASE + '/api/wa-session.php?action=start', { method: 'POST', credentials: 'same-origin' });
        const j = await r.json();
        if (j.success) {
            setTimeout(checkStatus, 3000);
        } else {
            alert(j.message || 'Gagal');
            if (btn) { btn.disabled = false; btn.textContent = 'Start Session'; }
        }
    } catch(e) {
        alert('Error: ' + e.message);
        if (btn) { btn.disabled = false; btn.textContent = 'Start Session'; }
    }
}

async function fetchQR() {
    try {
        const r = await fetch(WA_BASE + '/api/wa-qr.php', { credentials: 'same-origin' });
        const j = await r.json();
        if (j.success && j.data && j.data.qr) {
            const img = document.getElementById('qr-image');
            const loading = document.getElementById('qr-loading');
            if (img) { img.src = j.data.qr; img.classList.remove('hidden'); }
            if (loading) loading.classList.add('hidden');
        } else {
            setTimeout(fetchQR, 3000);
        }
    } catch(e) {
        setTimeout(fetchQR, 5000);
    }
}

async function doLogout() {
    if (!confirm('Yakin logout? Perlu scan QR ulang.')) return;
    await fetch(WA_BASE + '/api/wa-session.php?action=logout', { method: 'POST', credentials: 'same-origin' });
    checkStatus();
}
</script>

<?php include BASE_PATH . '/templates/footer.php'; ?>
