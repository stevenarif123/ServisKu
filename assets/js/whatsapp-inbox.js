/**
 * ServisKu - WhatsApp Inbox Page JavaScript
 * Handles chat list, conversation view, message sending, and real-time polling.
 *
 * Reads config from global WA_INBOX_CONFIG object set in whatsapp-inbox.php:
 *   - gatewayEnabled, statusApiUrl, sendApiUrl, chatsApiUrl, messagesApiUrl
 */

(function () {
    'use strict';

    // ── Config ────────────────────────────────────────────────────────────────
    const CONFIG = window.WA_INBOX_CONFIG || {};
    const BASE_URL = (typeof window.BASE_URL !== 'undefined') ? window.BASE_URL : '';
    const CHATS_API_URL = BASE_URL + '/api/wa-chats.php';
    const MESSAGES_API_URL = BASE_URL + '/api/wa-messages.php';
    const SEND_API_URL = CONFIG.sendApiUrl || (BASE_URL + '/api/wa-send.php');

    // ── Constants ─────────────────────────────────────────────────────────────
    const SEARCH_DEBOUNCE_MS = 300;
    const MESSAGE_POLL_INTERVAL_MS = 15000;
    const TEXTAREA_MAX_LINES = 5;

    // ── State ─────────────────────────────────────────────────────────────────
    let activeChat = null;         // { chatId, name, phone }
    let searchTimeout = null;
    let messagePollInterval = null;
    let isMobileConversationOpen = false;

    // ── DOM Elements ──────────────────────────────────────────────────────────
    const els = {
        // Panels
        chatListPanel: document.getElementById('chat-list-panel'),
        conversationPanel: document.getElementById('conversation-panel'),

        // Chat list
        chatSearchInput: document.getElementById('chat-search-input'),
        chatList: document.getElementById('chat-list'),
        chatListLoading: document.getElementById('chat-list-loading'),
        chatListEmpty: document.getElementById('chat-list-empty'),
        chatItemsContainer: document.getElementById('chat-items-container'),

        // Conversation
        conversationPlaceholder: document.getElementById('conversation-placeholder'),
        conversationView: document.getElementById('conversation-view'),
        conversationHeader: document.getElementById('conversation-header'),
        btnBackToList: document.getElementById('btn-back-to-list'),
        convAvatar: document.getElementById('conv-avatar'),
        convName: document.getElementById('conv-name'),
        convPhone: document.getElementById('conv-phone'),

        // Messages
        messagesArea: document.getElementById('messages-area'),
        messagesLoading: document.getElementById('messages-loading'),
        messagesContainer: document.getElementById('messages-container'),

        // Reply
        replyInput: document.getElementById('reply-input'),
        btnSendMessage: document.getElementById('btn-send-message'),
        btnAttachMedia: document.getElementById('btn-attach-media'),
    };

    // ── Initialization ────────────────────────────────────────────────────────
    document.addEventListener('DOMContentLoaded', init);

    function init() {
        if (!CONFIG.gatewayEnabled) return;

        // Load chat list
        loadChats();

        // Bind search
        if (els.chatSearchInput) {
            els.chatSearchInput.addEventListener('input', handleSearchInput);
        }

        // Bind send button
        if (els.btnSendMessage) {
            els.btnSendMessage.addEventListener('click', handleSendMessage);
        }

        // Bind Enter key on textarea
        if (els.replyInput) {
            els.replyInput.addEventListener('keydown', handleReplyKeydown);
            els.replyInput.addEventListener('input', handleTextareaAutoResize);
        }

        // Bind back button (mobile)
        if (els.btnBackToList) {
            els.btnBackToList.addEventListener('click', handleBackToList);
        }

        // Bind attach media button
        if (els.btnAttachMedia) {
            els.btnAttachMedia.addEventListener('click', handleAttachMedia);
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Chat List
    // ═══════════════════════════════════════════════════════════════════════════

    async function loadChats(search) {
        showChatListLoading();

        var params = { limit: 50, offset: 0 };
        if (search) params.search = search;

        try {
            var res = await api(CHATS_API_URL, { params: params });

            if (res && res.success && res.data) {
                var chats = res.data.chats || [];
                renderChatList(chats);
            } else {
                showChatListEmpty();
            }
        } catch (err) {
            showChatListEmpty();
        }
    }

    function renderChatList(chats) {
        if (!els.chatItemsContainer) return;

        if (chats.length === 0) {
            showChatListEmpty();
            return;
        }

        // Hide loading/empty, show container
        if (els.chatListLoading) els.chatListLoading.classList.add('hidden');
        if (els.chatListEmpty) els.chatListEmpty.classList.add('hidden');
        els.chatItemsContainer.classList.remove('hidden');

        // Build HTML
        var html = '';
        for (var i = 0; i < chats.length; i++) {
            html += buildChatItemHtml(chats[i]);
        }
        els.chatItemsContainer.innerHTML = html;

        // Bind click events
        els.chatItemsContainer.querySelectorAll('[data-chat-id]').forEach(function (el) {
            el.addEventListener('click', function () {
                var chatId = this.dataset.chatId;
                var name = this.dataset.chatName;
                var phone = this.dataset.chatPhone;
                selectChat(chatId, name, phone);
            });
        });
    }

    function buildChatItemHtml(chat) {
        var initials = getInitials(chat.name || chat.phone || '?');
        var name = escHtml(chat.name || chat.phone || 'Unknown');
        var lastMsg = escHtml(truncate(chat.lastMessage || '', 40));
        var time = chat.lastMessageAt ? formatRelativeTime(chat.lastMessageAt) : '';
        var unread = chat.unreadCount || 0;
        var isActive = activeChat && activeChat.chatId === chat.chatId;

        var activeClass = isActive ? ' bg-primary-container/30' : ' hover:bg-surface-container';
        var unreadBadge = unread > 0
            ? '<span class="w-5 h-5 rounded-full bg-primary text-on-primary text-[10px] font-bold flex items-center justify-center shrink-0">' + unread + '</span>'
            : '';

        return '<div class="flex items-center gap-3 px-4 py-3 cursor-pointer transition-colors border-b border-outline-variant/5' + activeClass + '"'
            + ' data-chat-id="' + escHtml(chat.chatId) + '"'
            + ' data-chat-name="' + escHtml(chat.name || chat.phone || '') + '"'
            + ' data-chat-phone="' + escHtml(chat.phone || '') + '">'
            + '<div class="w-11 h-11 rounded-full bg-primary-container text-on-primary-container flex items-center justify-center font-bold text-sm shrink-0">'
            + initials
            + '</div>'
            + '<div class="flex-1 min-w-0">'
            + '<div class="flex items-center justify-between gap-2">'
            + '<p class="font-bold text-sm text-on-surface truncate">' + name + '</p>'
            + '<span class="text-[10px] text-on-surface-variant shrink-0">' + time + '</span>'
            + '</div>'
            + '<div class="flex items-center justify-between gap-2 mt-0.5">'
            + '<p class="text-xs text-on-surface-variant truncate">' + lastMsg + '</p>'
            + unreadBadge
            + '</div>'
            + '</div>'
            + '</div>';
    }

    function showChatListLoading() {
        if (els.chatListLoading) els.chatListLoading.classList.remove('hidden');
        if (els.chatListEmpty) els.chatListEmpty.classList.add('hidden');
        if (els.chatItemsContainer) els.chatItemsContainer.classList.add('hidden');
    }

    function showChatListEmpty() {
        if (els.chatListLoading) els.chatListLoading.classList.add('hidden');
        if (els.chatListEmpty) els.chatListEmpty.classList.remove('hidden');
        if (els.chatItemsContainer) els.chatItemsContainer.classList.add('hidden');
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Search (Debounced)
    // ═══════════════════════════════════════════════════════════════════════════

    function handleSearchInput() {
        var query = els.chatSearchInput.value.trim();

        if (searchTimeout) {
            clearTimeout(searchTimeout);
        }

        searchTimeout = setTimeout(function () {
            loadChats(query || undefined);
        }, SEARCH_DEBOUNCE_MS);
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Chat Selection & Messages
    // ═══════════════════════════════════════════════════════════════════════════

    function selectChat(chatId, name, phone) {
        activeChat = { chatId: chatId, name: name, phone: phone };

        // Update header
        if (els.convName) els.convName.textContent = name || phone || '-';
        if (els.convPhone) els.convPhone.textContent = phone ? formatPhoneDisplay(phone) : '-';
        if (els.convAvatar) {
            var initials = getInitials(name || phone || '?');
            els.convAvatar.innerHTML = '<span class="text-sm font-bold">' + initials + '</span>';
        }

        // Show conversation view, hide placeholder
        if (els.conversationPlaceholder) els.conversationPlaceholder.classList.add('hidden');
        if (els.conversationView) els.conversationView.classList.remove('hidden');

        // Show conversation panel (mobile)
        showConversationMobile();

        // Load messages
        loadMessages(chatId);

        // Start polling for new messages
        startMessagePolling();

        // Highlight active chat in list
        highlightActiveChat(chatId);
    }

    function highlightActiveChat(chatId) {
        if (!els.chatItemsContainer) return;
        els.chatItemsContainer.querySelectorAll('[data-chat-id]').forEach(function (el) {
            if (el.dataset.chatId === chatId) {
                el.classList.add('bg-primary-container/30');
                el.classList.remove('hover:bg-surface-container');
            } else {
                el.classList.remove('bg-primary-container/30');
                el.classList.add('hover:bg-surface-container');
            }
        });
    }

    async function loadMessages(chatId) {
        showMessagesLoading();

        try {
            var res = await api(MESSAGES_API_URL, { params: { chatId: chatId, limit: 50 } });

            if (res.success && res.data) {
                var messages = res.data.messages || [];
                renderMessages(messages);
            } else {
                renderMessages([]);
            }
        } catch (err) {
            renderMessages([]);
        }
    }

    function renderMessages(messages) {
        if (!els.messagesContainer) return;

        // Hide loading
        if (els.messagesLoading) els.messagesLoading.classList.add('hidden');

        if (messages.length === 0) {
            els.messagesContainer.innerHTML = '<div class="flex items-center justify-center py-8"><p class="text-sm text-on-surface-variant">Belum ada pesan</p></div>';
            return;
        }

        var html = '';
        for (var i = 0; i < messages.length; i++) {
            html += buildMessageBubbleHtml(messages[i]);
        }
        els.messagesContainer.innerHTML = html;

        // Scroll to bottom
        scrollMessagesToBottom();
    }

    function buildMessageBubbleHtml(msg) {
        var isOutgoing = msg.fromMe === true;
        var body = escHtml(msg.body || '');
        var time = msg.timestamp ? formatMessageTime(msg.timestamp) : '';

        if (isOutgoing) {
            // Outgoing: right-aligned, primary bg
            return '<div class="flex justify-end">'
                + '<div class="max-w-[75%] md:max-w-[60%]">'
                + '<div class="bg-primary-container text-on-primary-container px-4 py-2.5 rounded-2xl rounded-tr-sm shadow-sm">'
                + '<p class="text-sm whitespace-pre-wrap break-words">' + body + '</p>'
                + '</div>'
                + '<p class="text-[10px] text-on-surface-variant mt-1 text-right">' + time + '</p>'
                + '</div>'
                + '</div>';
        } else {
            // Incoming: left-aligned, light bg
            return '<div class="flex justify-start">'
                + '<div class="max-w-[75%] md:max-w-[60%]">'
                + '<div class="bg-surface-container-lowest border border-outline-variant/10 text-on-surface px-4 py-2.5 rounded-2xl rounded-tl-sm shadow-sm">'
                + '<p class="text-sm whitespace-pre-wrap break-words">' + body + '</p>'
                + '</div>'
                + '<p class="text-[10px] text-on-surface-variant mt-1">' + time + '</p>'
                + '</div>'
                + '</div>';
        }
    }

    function showMessagesLoading() {
        if (els.messagesLoading) els.messagesLoading.classList.remove('hidden');
        if (els.messagesContainer) els.messagesContainer.innerHTML = '';
    }

    function scrollMessagesToBottom() {
        if (els.messagesArea) {
            els.messagesArea.scrollTop = els.messagesArea.scrollHeight;
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Send Message (Reply)
    // ═══════════════════════════════════════════════════════════════════════════

    function handleReplyKeydown(e) {
        // Send on Enter (without Shift)
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            handleSendMessage();
        }
    }

    async function handleSendMessage() {
        if (!activeChat) return;

        var message = els.replyInput ? els.replyInput.value.trim() : '';
        if (!message) return;

        var phone = activeChat.phone;
        if (!phone) return;

        // Disable send button
        if (els.btnSendMessage) els.btnSendMessage.disabled = true;

        // Clear input immediately
        if (els.replyInput) {
            els.replyInput.value = '';
            resetTextareaHeight();
        }

        // Optimistically append message to conversation
        appendOptimisticMessage(message);

        try {
            var res = await api(SEND_API_URL, {
                method: 'POST',
                body: { phone: phone, message: message },
            });

            if (!res.success) {
                if (typeof toast !== 'undefined') {
                    toast.error(res.message || 'Gagal mengirim pesan');
                }
                // Mark last optimistic message as failed
                markLastMessageFailed();
            }
        } catch (err) {
            if (typeof toast !== 'undefined') {
                toast.error('Gagal mengirim pesan: ' + err.message);
            }
            markLastMessageFailed();
        }

        // Re-enable send button
        if (els.btnSendMessage) els.btnSendMessage.disabled = false;
    }

    function appendOptimisticMessage(message) {
        if (!els.messagesContainer) return;

        var time = formatMessageTime(Math.floor(Date.now() / 1000));
        var html = '<div class="flex justify-end" data-optimistic="true">'
            + '<div class="max-w-[75%] md:max-w-[60%]">'
            + '<div class="bg-primary-container text-on-primary-container px-4 py-2.5 rounded-2xl rounded-tr-sm shadow-sm">'
            + '<p class="text-sm whitespace-pre-wrap break-words">' + escHtml(message) + '</p>'
            + '</div>'
            + '<p class="text-[10px] text-on-surface-variant mt-1 text-right">' + time + '</p>'
            + '</div>'
            + '</div>';

        els.messagesContainer.insertAdjacentHTML('beforeend', html);
        scrollMessagesToBottom();
    }

    function markLastMessageFailed() {
        if (!els.messagesContainer) return;
        var optimistic = els.messagesContainer.querySelectorAll('[data-optimistic="true"]');
        if (optimistic.length > 0) {
            var last = optimistic[optimistic.length - 1];
            var bubble = last.querySelector('.bg-primary-container');
            if (bubble) {
                bubble.classList.add('opacity-50');
                var timeEl = last.querySelector('.text-\\[10px\\]');
                if (timeEl) {
                    timeEl.innerHTML += ' <span class="text-error font-bold">• Gagal</span>';
                }
            }
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Auto-resize Textarea
    // ═══════════════════════════════════════════════════════════════════════════

    function handleTextareaAutoResize() {
        var textarea = els.replyInput;
        if (!textarea) return;

        // Reset height to auto to get scrollHeight
        textarea.style.height = 'auto';

        // Calculate max height (approx 5 lines)
        var lineHeight = parseInt(window.getComputedStyle(textarea).lineHeight) || 20;
        var maxHeight = lineHeight * TEXTAREA_MAX_LINES;

        var newHeight = Math.min(textarea.scrollHeight, maxHeight);
        textarea.style.height = newHeight + 'px';
    }

    function resetTextareaHeight() {
        if (els.replyInput) {
            els.replyInput.style.height = 'auto';
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Mobile Responsive
    // ═══════════════════════════════════════════════════════════════════════════

    function showConversationMobile() {
        if (window.innerWidth >= 768) return; // Only on mobile

        isMobileConversationOpen = true;

        // Hide chat list, show conversation
        if (els.chatListPanel) els.chatListPanel.classList.add('hidden');
        if (els.conversationPanel) {
            els.conversationPanel.classList.remove('hidden');
            els.conversationPanel.classList.add('flex');
        }
    }

    function handleBackToList() {
        isMobileConversationOpen = false;

        // Show chat list, hide conversation
        if (els.chatListPanel) els.chatListPanel.classList.remove('hidden');
        if (els.conversationPanel) {
            els.conversationPanel.classList.add('hidden');
            els.conversationPanel.classList.remove('flex');
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Message Polling (every 15 seconds)
    // ═══════════════════════════════════════════════════════════════════════════

    function startMessagePolling() {
        stopMessagePolling();
        messagePollInterval = setInterval(pollMessages, MESSAGE_POLL_INTERVAL_MS);
    }

    function stopMessagePolling() {
        if (messagePollInterval) {
            clearInterval(messagePollInterval);
            messagePollInterval = null;
        }
    }

    async function pollMessages() {
        if (!activeChat) return;

        try {
            var res = await api(MESSAGES_API_URL, { params: { chatId: activeChat.chatId, limit: 50 } });

            if (res.success && res.data) {
                var messages = res.data.messages || [];
                renderMessages(messages);
            }
        } catch (err) {
            // Silent fail on polling
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Attach Media (Placeholder)
    // ═══════════════════════════════════════════════════════════════════════════

    function handleAttachMedia() {
        alert('Fitur upload media akan segera tersedia');
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Utilities
    // ═══════════════════════════════════════════════════════════════════════════

    function getInitials(name) {
        if (!name) return '?';
        var parts = name.trim().split(/\s+/);
        if (parts.length >= 2) {
            return (parts[0][0] + parts[1][0]).toUpperCase();
        }
        return parts[0].substring(0, 2).toUpperCase();
    }

    function truncate(str, maxLen) {
        if (!str) return '';
        return str.length > maxLen ? str.substring(0, maxLen) + '...' : str;
    }

    function formatPhoneDisplay(phone) {
        if (!phone) return '-';
        // Add + prefix if starts with country code
        if (/^[1-9]/.test(phone)) {
            return '+' + phone;
        }
        return phone;
    }

    function formatRelativeTime(isoStr) {
        if (!isoStr) return '';
        try {
            var d = new Date(isoStr);
            var now = new Date();
            var diffMs = now - d;
            var diffMin = Math.floor(diffMs / 60000);
            var diffHr = Math.floor(diffMs / 3600000);
            var diffDay = Math.floor(diffMs / 86400000);

            if (diffMin < 1) return 'Baru saja';
            if (diffMin < 60) return diffMin + ' mnt';
            if (diffHr < 24) return diffHr + ' jam';
            if (diffDay < 7) return diffDay + ' hari';

            return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
        } catch (e) {
            return '';
        }
    }

    function formatMessageTime(timestamp) {
        if (!timestamp) return '';
        try {
            // timestamp can be unix seconds or ISO string
            var d = typeof timestamp === 'number' ? new Date(timestamp * 1000) : new Date(timestamp);
            return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        } catch (e) {
            return '';
        }
    }

    function escHtml(str) {
        if (!str) return '';
        var div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

})();
