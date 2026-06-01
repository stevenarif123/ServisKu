<?php
// =============================================================================
// ServisKu - WhatsApp Inbox (Chat Interface)
// =============================================================================
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/helpers.php';
require_once BASE_PATH . '/includes/wa-gateway-client.php';

// Role check: admin/owner/kasir only - redirect if unauthorized
requireAuth();
if (!hasRole(['admin', 'kasir'])) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

// Check risk acknowledgment - if not accepted, redirect to whatsapp-admin.php
$userId = $_SESSION['user_id'];
$disclaimerVersion = '1.0';
if (!wa_risk_acknowledged($userId, $disclaimerVersion)) {
    header('Location: ' . BASE_URL . '/whatsapp-admin.php');
    exit;
}

// Check if WA Gateway is enabled
$gatewayEnabled = wa_gateway_enabled();

$pageTitle  = 'Inbox WhatsApp';
$activePage = 'whatsapp-inbox';

// Extra scripts for this page
$extraScripts = ['/assets/js/whatsapp-inbox.js?v=' . time()];

include BASE_PATH . '/templates/header.php';
include BASE_PATH . '/templates/sidebar.php';
?>

<div class="flex flex-col h-[calc(100vh-64px)]">

    <!-- Risk Warning Banner (small, at top) -->
    <div class="bg-status-warning-bg border-b border-status-warning/20 px-4 py-2 flex items-center gap-2">
        <span class="material-symbols-outlined text-status-warning text-[16px]">warning</span>
        <p class="text-[11px] text-on-surface-variant">
            <span class="font-bold text-status-warning">Risiko:</span> Fitur ini menggunakan protokol tidak resmi. Nomor WA dapat di-banned tanpa peringatan.
        </p>
    </div>

    <?php if (!$gatewayEnabled): ?>
    <!-- Gateway Disabled Info Message -->
    <div class="flex-1 flex items-center justify-center p-6">
        <div class="max-w-md text-center space-y-4">
            <span class="material-symbols-outlined text-6xl text-outline">wifi_off</span>
            <h2 class="text-xl font-bold text-on-surface">WhatsApp Gateway Tidak Aktif</h2>
            <p class="text-sm text-on-surface-variant">
                Gateway WhatsApp harus diaktifkan terlebih dahulu sebelum Anda dapat menggunakan fitur Inbox.
                Aktifkan melalui halaman pengaturan atau hubungi administrator.
            </p>
            <a href="<?= BASE_URL ?>/whatsapp-admin.php" class="inline-flex items-center gap-2 px-5 py-2.5 bg-primary text-on-primary font-bold rounded-xl shadow-sm hover:opacity-90 active:scale-95 transition-all text-sm">
                <span class="material-symbols-outlined text-[18px]">settings</span>
                Buka WhatsApp Admin
            </a>
        </div>
    </div>
    <?php else: ?>
    <!-- Main Chat Layout -->
    <div class="flex flex-1 overflow-hidden">

        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- Left Panel: Chat List Sidebar (1/3 on desktop, full on mobile) -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <div id="chat-list-panel" class="w-full md:w-1/3 md:max-w-sm border-r border-outline-variant/20 flex flex-col bg-surface-container-lowest">

            <!-- Search Input -->
            <div class="p-3 border-b border-outline-variant/10">
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-[18px] text-outline">search</span>
                    <input type="text"
                           id="chat-search-input"
                           placeholder="Cari nama atau nomor..."
                           class="w-full pl-10 pr-4 py-2.5 bg-surface-container border border-outline-variant/20 rounded-xl text-sm text-on-surface placeholder:text-outline focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary transition-all">
                </div>
            </div>

            <!-- Chat List (scrollable) -->
            <div id="chat-list" class="flex-1 overflow-y-auto">
                <!-- Loading State -->
                <div id="chat-list-loading" class="flex flex-col items-center justify-center py-12">
                    <span class="material-symbols-outlined text-4xl text-outline animate-pulse">forum</span>
                    <p class="text-sm text-on-surface-variant mt-3">Memuat daftar chat...</p>
                </div>

                <!-- Empty State -->
                <div id="chat-list-empty" class="hidden flex flex-col items-center justify-center py-12 px-4">
                    <span class="material-symbols-outlined text-4xl text-outline">chat_bubble_outline</span>
                    <p class="text-sm text-on-surface-variant mt-3 text-center">Belum ada percakapan</p>
                </div>

                <!-- Chat Items Container -->
                <div id="chat-items-container" class="hidden">
                    <!-- Chat items will be rendered here by JS -->
                </div>
            </div>
        </div>

        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <!-- Right Panel: Conversation Area (2/3 on desktop) -->
        <!-- ═══════════════════════════════════════════════════════════════════ -->
        <div id="conversation-panel" class="hidden md:flex flex-1 flex-col bg-surface">

            <!-- Placeholder: No chat selected -->
            <div id="conversation-placeholder" class="flex-1 flex items-center justify-center">
                <div class="text-center space-y-3">
                    <span class="material-symbols-outlined text-7xl text-outline/50">forum</span>
                    <h3 class="text-lg font-bold text-on-surface-variant">Pilih percakapan</h3>
                    <p class="text-sm text-outline">Pilih chat dari daftar di sebelah kiri untuk mulai percakapan</p>
                </div>
            </div>

            <!-- Active Conversation View (hidden until chat selected) -->
            <div id="conversation-view" class="hidden flex-1 flex flex-col">

                <!-- Conversation Header -->
                <div id="conversation-header" class="h-16 px-4 flex items-center gap-3 border-b border-outline-variant/10 bg-surface-container-lowest shrink-0">
                    <!-- Back button (mobile only) -->
                    <button id="btn-back-to-list" class="md:hidden w-9 h-9 rounded-full flex items-center justify-center hover:bg-surface-container transition-colors text-on-surface-variant">
                        <span class="material-symbols-outlined">arrow_back</span>
                    </button>
                    <!-- Contact Avatar -->
                    <div id="conv-avatar" class="w-10 h-10 rounded-full bg-primary-container text-on-primary-container flex items-center justify-center font-bold text-sm shrink-0">
                        <span class="material-symbols-outlined">person</span>
                    </div>
                    <!-- Contact Info -->
                    <div class="flex-1 min-w-0">
                        <p id="conv-name" class="font-bold text-sm text-on-surface truncate">-</p>
                        <p id="conv-phone" class="text-xs text-on-surface-variant font-mono truncate">-</p>
                    </div>
                </div>

                <!-- Messages Area (scrollable, chronological) -->
                <div id="messages-area" class="flex-1 overflow-y-auto px-4 py-4 space-y-3">
                    <!-- Loading messages -->
                    <div id="messages-loading" class="flex items-center justify-center py-8">
                        <span class="material-symbols-outlined text-2xl text-outline animate-pulse">hourglass_empty</span>
                        <p class="text-sm text-on-surface-variant ml-2">Memuat pesan...</p>
                    </div>

                    <!-- Messages will be rendered here by JS -->
                    <div id="messages-container">
                        <!-- Message bubbles:
                             - Incoming (left): bg-surface-container-lowest border rounded-2xl rounded-tl-sm
                             - Outgoing (right): bg-primary-container rounded-2xl rounded-tr-sm
                        -->
                    </div>
                </div>

                <!-- Reply Input Box -->
                <div id="reply-box" class="shrink-0 border-t border-outline-variant/10 bg-surface-container-lowest p-3">
                    <div class="flex items-end gap-2">
                        <!-- Attach Media Button -->
                        <button id="btn-attach-media" class="w-10 h-10 rounded-full flex items-center justify-center hover:bg-surface-container transition-colors text-on-surface-variant shrink-0" title="Lampirkan media">
                            <span class="material-symbols-outlined text-[20px]">attach_file</span>
                        </button>
                        <!-- Text Input -->
                        <div class="flex-1 relative">
                            <textarea id="reply-input"
                                      rows="1"
                                      placeholder="Ketik pesan..."
                                      class="w-full px-4 py-2.5 bg-surface-container border border-outline-variant/20 rounded-2xl text-sm text-on-surface placeholder:text-outline resize-none focus:outline-none focus:ring-2 focus:ring-primary/30 focus:border-primary transition-all max-h-32 overflow-y-auto"></textarea>
                        </div>
                        <!-- Send Button -->
                        <button id="btn-send-message" class="w-10 h-10 rounded-full bg-primary text-on-primary flex items-center justify-center hover:opacity-90 active:scale-95 transition-all shrink-0 shadow-sm" title="Kirim pesan">
                            <span class="material-symbols-outlined text-[20px]">send</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

    </div>
    <?php endif; ?>

</div>

<!-- JS Configuration for whatsapp-inbox.js -->
<script>
    const WA_INBOX_CONFIG = {
        gatewayEnabled: <?= $gatewayEnabled ? 'true' : 'false' ?>,
        statusApiUrl: '<?= BASE_URL ?>/api/wa-status.php',
        sendApiUrl: '<?= BASE_URL ?>/api/wa-send.php',
        chatsApiUrl: '<?= BASE_URL ?>/api/wa-chats.php',
        messagesApiUrl: '<?= BASE_URL ?>/api/wa-messages.php',
    };
</script>

<?php include BASE_PATH . '/templates/footer.php'; ?>
