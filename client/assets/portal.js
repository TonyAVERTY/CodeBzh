/**
 * CodeBzh — Espace Client (portal.js)
 * Messagerie polling, upload, notifications, tabs
 */

'use strict';

// ── Messagerie Polling ──────────────────────────────────────────────────────
let lastMessageTime = null;
let pollingInterval  = null;
let currentConvId    = null;

function startPolling(conversationId) {
    currentConvId = parseInt(conversationId, 10);
    if (pollingInterval) clearInterval(pollingInterval);
    pollingInterval = setInterval(() => fetchNewMessages(currentConvId), 2000);
}

function stopPolling() {
    if (pollingInterval) {
        clearInterval(pollingInterval);
        pollingInterval = null;
    }
}

function fetchNewMessages(convId) {
    const since = lastMessageTime || '2000-01-01 00:00:00';
    fetch(`/api/messages?conversation_id=${convId}&since=${encodeURIComponent(since)}`)
        .then(r => r.json())
        .then(data => {
            if (data.messages && data.messages.length > 0) {
                data.messages.forEach(appendMessage);
                lastMessageTime = data.messages[data.messages.length - 1].created_at;
                scrollToBottom();
                updateUnreadBadge();
            }
        })
        .catch(err => console.warn('Polling error:', err));
}

function appendMessage(msg) {
    const chatMessages = document.getElementById('chat-messages');
    if (!chatMessages) return;

    const myId   = parseInt(chatMessages.dataset.userId || '0', 10);
    const isMine = msg.sender.id === myId;

    const wrap = document.createElement('div');
    wrap.className = `message-wrap ${isMine ? 'mine' : 'theirs'}`;
    wrap.dataset.msgId = msg.id;

    const initials = (msg.sender.prenom.charAt(0) + msg.sender.nom.charAt(0)).toUpperCase();
    const avatarClass = msg.sender.role !== 'client' ? 'msg-avatar admin' : 'msg-avatar';
    const time = formatMsgTime(msg.created_at);
    const senderLabel = isMine ? 'Vous' : msg.sender.prenom + ' ' + msg.sender.nom;

    let attachmentsHtml = '';
    if (msg.attachments && msg.attachments.length > 0) {
        msg.attachments.forEach(att => {
            if (att.mime_type.startsWith('image/') && att.mime_type !== 'image/svg+xml') {
                attachmentsHtml += `
                    <div class="msg-image" data-click="openLightbox" data-args="${escHtml(JSON.stringify(['/api/attachment?f=' + att.stored_name]))}">
                        <img src="/api/attachment?f=${escHtml(att.stored_name)}" alt="${escHtml(att.original_name)}" loading="lazy" />
                    </div>`;
            } else {
                attachmentsHtml += `
                    <a href="/api/attachment?f=${escHtml(att.stored_name)}" download="${escHtml(att.original_name)}" class="msg-attachment" target="_blank">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>${escHtml(att.original_name)}</span>
                    </a>`;
            }
        });
    }

    const content = msg.content !== '[fichier joint]' ? `<div class="msg-bubble">${escHtml(msg.content).replace(/\n/g, '<br>')}</div>` : '';

    wrap.innerHTML = `
        <div class="${avatarClass}">${escHtml(initials)}</div>
        <div class="msg-body">
            <div class="msg-sender">${escHtml(senderLabel)}</div>
            ${content}
            ${attachmentsHtml}
            <div class="msg-time">${time}</div>
        </div>`;

    chatMessages.appendChild(wrap);
}

function scrollToBottom() {
    const chatMessages = document.getElementById('chat-messages');
    if (chatMessages) {
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }
}

function formatMsgTime(dt) {
    try {
        const d = new Date(dt);
        const now = new Date();
        const diff = Math.floor((now - d) / 1000);
        if (diff < 60)   return 'à l\'instant';
        if (diff < 3600) return `il y a ${Math.floor(diff/60)} min`;
        if (diff < 86400 && d.getDate() === now.getDate()) {
            return d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
        }
        return d.toLocaleDateString('fr-FR', { day: '2-digit', month: 'short' }) + ' ' +
               d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    } catch(e) { return dt; }
}

function escHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

// ── Typing indicators ────────────────────────────────────────────────────────
let _typingDebounce     = null;
let _typingPollInterval = null;
let _isTypingShown      = false;

/**
 * Signale au serveur que l'utilisateur est en train d'écrire (debounce 2s).
 */
function signalTyping(convId) {
    if (_typingDebounce) clearTimeout(_typingDebounce);
    _typingDebounce = setTimeout(() => {
        fetch('/api/typing', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ conversation_id: convId }),
        }).catch(() => {});
    }, 300); // on envoie rapidement, le debounce coté serveur est de 5s
}

/**
 * Démarre le polling des indicateurs de frappe de l'interlocuteur.
 * Pour le client, on surveille les admins (rôle != client donc on passe user_id fictif 0
 * et on interroge côté serveur l'admin le plus récent).
 * Simplifié : l'API accepte user_id=0 pour signifier "n'importe quel admin".
 */
function startTypingPolling(convId, watchUserId) {
    if (_typingPollInterval) clearInterval(_typingPollInterval);
    _typingPollInterval = setInterval(() => checkTyping(convId, watchUserId), 2000);
}

function stopTypingPolling() {
    if (_typingPollInterval) { clearInterval(_typingPollInterval); _typingPollInterval = null; }
}

function checkTyping(convId, watchUserId) {
    if (!watchUserId) return;
    fetch(`/api/typing?conversation_id=${convId}&user_id=${watchUserId}`)
        .then(r => r.json())
        .then(data => {
            const indicator = document.getElementById('typing-indicator');
            if (!indicator) return;
            if (data.typing && !_isTypingShown) {
                _isTypingShown = true;
                indicator.style.display = 'flex';
                scrollToBottom();
            } else if (!data.typing && _isTypingShown) {
                _isTypingShown = false;
                indicator.style.display = 'none';
            }
        })
        .catch(() => {});
}

// ── Read receipts polling ────────────────────────────────────────────────────
let _readReceiptInterval = null;

function startReadReceiptPolling(convId) {
    if (_readReceiptInterval) clearInterval(_readReceiptInterval);
    _readReceiptInterval = setInterval(() => updateReadReceipts(convId), 4000);
}

function updateReadReceipts(convId) {
    fetch(`/api/unread?conversation_id=${convId}`)
        .then(r => r.json())
        .then(data => {
            if (!data.success || !data.read_by_other) return;
            // Mettre à jour les icônes de lecture pour les messages envoyés
            data.read_by_other.forEach(msgId => {
                const wrap = document.querySelector(`.message-wrap[data-msg-id="${msgId}"]`);
                if (wrap) {
                    const receipt = wrap.querySelector('.read-receipt');
                    if (receipt && !receipt.classList.contains('read')) {
                        receipt.classList.add('read');
                        receipt.title = 'Lu';
                    }
                }
            });
        })
        .catch(() => {});
}

// ── Envoi de message ────────────────────────────────────────────────────────
function initChatForm(convId) {
    const form     = document.getElementById('chat-form');
    const textarea = document.getElementById('chat-input');
    if (!form || !textarea) return;

    // Enter pour envoyer, Shift+Enter pour saut de ligne
    textarea.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage(convId);
        }
    });

    form.addEventListener('submit', function(e) {
        e.preventDefault();
        sendMessage(convId);
    });

    // Auto-resize textarea + signaler la frappe
    textarea.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 160) + 'px';
        signalTyping(convId);
    });
}

function sendMessage(convId) {
    const textarea = document.getElementById('chat-input');
    const pendingFiles = window._pendingFiles || [];

    const content = textarea ? textarea.value.trim() : '';

    if (!content && pendingFiles.length === 0) return;

    const sendBtn = document.getElementById('btn-send');
    if (sendBtn) sendBtn.disabled = true;

    // Si des fichiers en attente, les uploader d'abord
    if (pendingFiles.length > 0) {
        uploadFiles(pendingFiles, convId, content).finally(() => {
            window._pendingFiles = [];
            clearUploadPreview();
            if (sendBtn) sendBtn.disabled = false;
        });
        if (textarea) textarea.value = '';
        return;
    }

    fetch('/api/messages', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ conversation_id: convId, content }),
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            appendMessage(data.message);
            if (textarea) {
                textarea.value = '';
                textarea.style.height = 'auto';
            }
            lastMessageTime = data.message.created_at;
            scrollToBottom();
        } else {
            showAlert(data.message || 'Erreur lors de l\'envoi.', 'error');
        }
    })
    .catch(() => showAlert('Erreur réseau.', 'error'))
    .finally(() => { if (sendBtn) sendBtn.disabled = false; });
}

// ── Upload pièces jointes ───────────────────────────────────────────────────
window._pendingFiles = [];

function initFileUpload(convId) {
    const attachBtn  = document.getElementById('btn-attach');
    const fileInput  = document.getElementById('file-input');
    const chatArea   = document.getElementById('chat-messages');

    if (attachBtn && fileInput) {
        attachBtn.addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', function() {
            addPendingFiles(Array.from(this.files));
            this.value = '';
        });
    }

    // Drag & drop
    if (chatArea) {
        chatArea.addEventListener('dragover', e => { e.preventDefault(); chatArea.classList.add('drag-over'); });
        chatArea.addEventListener('dragleave', () => chatArea.classList.remove('drag-over'));
        chatArea.addEventListener('drop', e => {
            e.preventDefault();
            chatArea.classList.remove('drag-over');
            addPendingFiles(Array.from(e.dataTransfer.files));
        });
    }
}

function addPendingFiles(files) {
    window._pendingFiles = (window._pendingFiles || []).concat(files);
    renderUploadPreview();
}

function renderUploadPreview() {
    const preview = document.getElementById('upload-preview');
    if (!preview) return;

    preview.innerHTML = '';
    (window._pendingFiles || []).forEach((file, idx) => {
        const item = document.createElement('div');
        item.className = 'upload-preview-item';
        item.innerHTML = `
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:14px;height:14px">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>
            </svg>
            <span>${escHtml(file.name.substring(0, 30))}${file.name.length > 30 ? '…' : ''}</span>
            <button class="remove-file" data-click="removeFile" data-args="[${idx}]" type="button" aria-label="Supprimer">&times;</button>`;
        preview.appendChild(item);
    });
}

function removeFile(idx) {
    window._pendingFiles = (window._pendingFiles || []).filter((_, i) => i !== idx);
    renderUploadPreview();
}

function clearUploadPreview() {
    window._pendingFiles = [];
    const preview = document.getElementById('upload-preview');
    if (preview) preview.innerHTML = '';
}

async function uploadFiles(files, convId, textContent) {
    for (const file of files) {
        const formData = new FormData();
        formData.append('file', file);
        formData.append('conversation_id', convId);

        try {
            const resp = await fetch('/api/upload', { method: 'POST', body: formData });
            const data = await resp.json();

            if (data.success && data.message_id) {
                // Si du texte accompagne les fichiers, l'attacher au premier message
                if (textContent) {
                    await fetch('/api/messages', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ conversation_id: convId, content: textContent }),
                    });
                    textContent = '';
                }
                // Recharger les messages pour afficher la pièce jointe
                fetchNewMessages(convId);
            } else {
                showAlert(data.message || 'Erreur upload.', 'error');
            }
        } catch(e) {
            showAlert('Erreur réseau lors de l\'upload.', 'error');
        }
    }
}

// ── Notifications polling ───────────────────────────────────────────────────
function startNotificationsPolling() {
    updateUnreadBadge();
    setInterval(updateUnreadBadge, 5000);
}

/**
 * Source unique de vérité pour les badges non-lus.
 * Utilise /api/unread qui se base sur message_reads (pas la table notifications).
 * - Si on est sur la page messages (currentConvId connu) : requête ciblée sur la conversation.
 * - Sinon : requête globale pour l'utilisateur (total toutes conversations).
 */
function updateUnreadBadge() {
    const url = currentConvId
        ? `/api/unread?conversation_id=${currentConvId}`
        : '/api/unread';

    fetch(url)
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            const count    = data.unread_count || 0;
            const badge    = document.getElementById('msg-nav-badge');
            const topBadge = document.getElementById('notif-badge');

            if (badge) {
                badge.textContent   = count;
                badge.style.display = count > 0 ? 'inline-flex' : 'none';
            }
            if (topBadge) {
                topBadge.textContent   = count;
                topBadge.style.display = count > 0 ? 'flex' : 'none';
            }
        })
        .catch(() => {});
}

// ── Tabs ────────────────────────────────────────────────────────────────────
function initTabs() {
    const tabBtns = document.querySelectorAll('.tab-btn');
    tabBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const target = this.dataset.tab;

            tabBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');

            document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
            const panel = document.getElementById('tab-' + target);
            if (panel) panel.classList.add('active');
        });
    });
}

// ── Sidebar mobile toggle ───────────────────────────────────────────────────
function initMobileSidebar() {
    const sidebar  = document.getElementById('sidebar');
    const overlay  = document.getElementById('sidebar-overlay');
    const openBtn  = document.getElementById('btn-menu');
    const closeBtn = document.getElementById('btn-sidebar-close');

    function openSidebar()  { sidebar?.classList.add('open'); overlay?.classList.add('open'); }
    function closeSidebar() { sidebar?.classList.remove('open'); overlay?.classList.remove('open'); }

    openBtn?.addEventListener('click',  openSidebar);
    closeBtn?.addEventListener('click', closeSidebar);
    overlay?.addEventListener('click',  closeSidebar);
}

// ── Utilitaires ─────────────────────────────────────────────────────────────
function showAlert(message, type = 'info') {
    const container = document.getElementById('alerts-container');
    if (!container) { console.warn('Alert:', message); return; }

    const alert = document.createElement('div');
    alert.className = `alert alert-${type}`;
    alert.textContent = message;
    container.appendChild(alert);
    setTimeout(() => alert.remove(), 5000);
}

function openLightbox(src) {
    const lb = document.createElement('div');
    lb.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;display:flex;align-items:center;justify-content:center;cursor:zoom-out;';
    const img = document.createElement('img');
    img.src = src;
    img.style.cssText = 'max-width:90vw;max-height:90vh;border-radius:8px;box-shadow:0 0 40px rgba(0,0,0,.5);';
    lb.appendChild(img);
    lb.addEventListener('click', () => lb.remove());
    document.body.appendChild(lb);
}

// ── Init ─────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function() {
    initMobileSidebar();
    initTabs();
    startNotificationsPolling();

    const chatMessages = document.getElementById('chat-messages');
    if (chatMessages) {
        const convId     = parseInt(chatMessages.dataset.convId  || '0', 10);
        const role       = chatMessages.dataset.role || 'client';
        const clientId   = parseInt(chatMessages.dataset.clientId || '0', 10);

        if (convId > 0) {
            startPolling(convId);
            initChatForm(convId);
            initFileUpload(convId);
            scrollToBottom();
            startReadReceiptPolling(convId);

            // Démarrer le polling des indicateurs de frappe :
            // - côté client : surveiller les admins (on passe 0 → l'API retourne n'importe quel admin)
            // - côté admin  : surveiller le client de la conversation
            if (role === 'admin' && clientId > 0) {
                startTypingPolling(convId, clientId);
            } else if (role === 'client') {
                // Pour le client, on surveille le premier admin actif via user_id=0
                // L'API typing.php supporte user_id=0 via la logique de checkTyping
                // On utilise checkTyping directement avec un user_id fictif non nul ;
                // l'API retourne typing=true si N'IMPORTE quel admin tape (user_id != current)
                // → on passe 0 mais cela requiert une adaptation côté serveur.
                // Pour compatibilité : on interroge l'API sans user_id (GET sans user_id param)
                // en utilisant notre propre implémentation de polling simplifiée.
                if (_typingPollInterval) clearInterval(_typingPollInterval);
                _typingPollInterval = setInterval(() => {
                    fetch(`/api/typing?conversation_id=${convId}`)
                        .then(r => r.json())
                        .then(data => {
                            const indicator = document.getElementById('typing-indicator');
                            if (!indicator) return;
                            if (data.typing && !_isTypingShown) {
                                _isTypingShown = true;
                                indicator.style.display = 'flex';
                                scrollToBottom();
                            } else if (!data.typing && _isTypingShown) {
                                _isTypingShown = false;
                                indicator.style.display = 'none';
                            }
                        })
                        .catch(() => {});
                }, 2000);
            }

            // Marquer comme lu quand la page est visible
            fetch('/api/mark-read', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ conversation_id: convId }),
            });
        }
    }
});

// Actions déclenchées par data-click (voir /assets/js/actions.js)
if (window.Actions) Actions.register({ openLightbox, removeFile });
