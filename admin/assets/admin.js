/**
 * CodeBzh — Administration (admin.js)
 * Dashboard, messagerie, kanban, finances, modaux
 */

'use strict';

// ── Sidebar mobile ──────────────────────────────────────────────────────────
function initMobileSidebar() {
    const sidebar  = document.querySelector('.admin-sidebar');
    const overlay  = document.getElementById('sidebar-overlay');
    const openBtn  = document.getElementById('btn-menu');

    function openSidebar()  { sidebar?.classList.add('open'); overlay?.classList.add('open'); }
    function closeSidebar() { sidebar?.classList.remove('open'); overlay?.classList.remove('open'); }

    openBtn?.addEventListener('click', openSidebar);
    overlay?.addEventListener('click', closeSidebar);
}

// ── Tabs ────────────────────────────────────────────────────────────────────
function initTabs() {
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const target  = this.dataset.tab;
            const parent  = this.closest('.tabs-container') || document;

            parent.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            parent.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
            const panel = document.getElementById('tab-' + target);
            if (panel) panel.classList.add('active');
        });
    });
}

// ── Modaux ──────────────────────────────────────────────────────────────────
function openModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.classList.remove('open');
        document.body.style.overflow = '';
    }
}

function initModals() {
    // Fermer en cliquant sur l'arrière-plan
    document.querySelectorAll('.modal-backdrop').forEach(backdrop => {
        backdrop.addEventListener('click', function(e) {
            if (e.target === this) closeModal(this.id);
        });
    });

    // Boutons d'ouverture [data-modal="id"]
    document.querySelectorAll('[data-modal]').forEach(btn => {
        btn.addEventListener('click', function() {
            openModal(this.dataset.modal);
        });
    });

    // Boutons de fermeture [data-modal-close="id"]
    document.querySelectorAll('[data-modal-close]').forEach(btn => {
        btn.addEventListener('click', function() {
            closeModal(this.dataset.modalClose);
        });
    });

    // Échap pour fermer
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop.open').forEach(m => closeModal(m.id));
        }
    });
}

// ── Dashboard stats ─────────────────────────────────────────────────────────
function loadDashboardStats() {
    const container = document.getElementById('stats-container');
    if (!container) return;

    fetch('/api/stats')
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;

            setStatValue('stat-clients',    data.total_clients);
            setStatValue('stat-projects',   (data.projects_by_status?.en_cours || 0) + (data.projects_by_status?.recette || 0));
            setStatValue('stat-messages',   data.unread_messages);
            setStatValue('stat-revenue-m',  formatAmount(data.revenue_month));
            setStatValue('stat-revenue',    formatAmount(data.revenue_total));
            setStatValue('stat-conversion', data.conversion_rate + ' %');
            setStatValue('stat-new-clients',data.new_clients_month);

            // Graphique projets par statut
            drawProjectsChart(data.projects_by_status);
            drawRevenueChart(data.revenue_by_month);

            // Activité récente
            renderRecentActivity(data.recent_activity);

            // Badge non-lus dans topbar
            const dot = document.getElementById('notif-dot');
            if (dot) dot.style.display = data.unread_messages > 0 ? 'block' : 'none';
        })
        .catch(err => console.warn('Stats error:', err));
}

function setStatValue(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = value;
}

function formatAmount(v) {
    return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 }).format(v || 0);
}

function drawProjectsChart(data) {
    const container = document.getElementById('projects-chart');
    if (!container || !data) return;

    const items = [
        { label: 'Devis',    value: data.devis    || 0, cls: 'grey'   },
        { label: 'Validé',   value: data.valide   || 0, cls: 'blue'   },
        { label: 'En cours', value: data.en_cours || 0, cls: ''       },
        { label: 'Recette',  value: data.recette  || 0, cls: 'orange' },
        { label: 'Livré',    value: data.livre    || 0, cls: 'green'  },
    ];

    const total = items.reduce((s, i) => s + i.value, 0) || 1;
    container.innerHTML = items.map(item => {
        const pct = Math.round(item.value / total * 100);
        return `<div class="bar-item">
            <span class="bar-label">${item.label}</span>
            <div class="bar-track"><div class="bar-fill ${item.cls}" style="width:0%" data-pct="${pct}%"></div></div>
            <span class="bar-value">${item.value}</span>
        </div>`;
    }).join('');

    // Animer les barres
    requestAnimationFrame(() => {
        container.querySelectorAll('.bar-fill').forEach(bar => {
            bar.style.width = bar.dataset.pct;
        });
    });
}

function drawRevenueChart(data) {
    const container = document.getElementById('revenue-chart');
    if (!container || !data || !data.length) return;

    const maxVal = Math.max(...data.map(d => parseFloat(d.total) || 0)) || 1;
    container.innerHTML = data.map(item => {
        const pct = Math.round((parseFloat(item.total) / maxVal) * 100);
        return `<div class="bar-item">
            <span class="bar-label" style="width:70px;font-size:11px;">${item.month_label}</span>
            <div class="bar-track"><div class="bar-fill green" style="width:0%" data-pct="${pct}%"></div></div>
            <span class="bar-value" style="font-size:11px;">${formatAmount(item.total)}</span>
        </div>`;
    }).join('');

    requestAnimationFrame(() => {
        container.querySelectorAll('.bar-fill').forEach(bar => {
            bar.style.width = bar.dataset.pct;
        });
    });
}

function renderRecentActivity(activities) {
    const container = document.getElementById('activity-feed');
    if (!container || !activities) return;

    const icons = {
        new_client:  '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>',
        new_project: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>',
        new_message: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>',
    };
    const labels = { new_client: 'Nouveau client', new_project: 'Nouveau projet', new_message: 'Message' };

    container.innerHTML = activities.map(act => `
        <div style="display:flex;align-items:center;gap:12px;padding:8px 0;border-bottom:1px solid rgba(228,226,239,.5)">
            <div style="width:28px;height:28px;border-radius:50%;background:rgba(124,58,237,.1);color:var(--c-purple);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <div style="width:14px;height:14px">${icons[act.type] || ''}</div>
            </div>
            <div style="flex:1;min-width:0">
                <div style="font-size:13px;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escHtml(act.label)}</div>
                <div style="font-size:11px;color:var(--c-muted)">${labels[act.type] || act.type}</div>
            </div>
            <div style="font-size:11px;color:var(--c-muted);flex-shrink:0">${timeAgo(act.created_at)}</div>
        </div>`).join('');
}

// ── Messagerie admin polling ─────────────────────────────────────────────────
let adminLastMsgTime = null;
let adminPollingInt  = null;
let adminConvId      = null;

function startAdminPolling(convId) {
    adminConvId = parseInt(convId, 10);
    if (adminPollingInt) clearInterval(adminPollingInt);
    adminPollingInt = setInterval(() => {
        fetchAdminMessages(adminConvId);
        updateConvListBadges();
    }, 2000);
}

function fetchAdminMessages(convId) {
    const since = adminLastMsgTime || '2000-01-01 00:00:00';
    fetch(`/api/messages?conversation_id=${convId}&since=${encodeURIComponent(since)}`)
        .then(r => r.json())
        .then(data => {
            if (data.messages && data.messages.length > 0) {
                data.messages.forEach(appendAdminMessage);
                adminLastMsgTime = data.messages[data.messages.length - 1].created_at;
                scrollChatToBottom();
                playPingSound();
            }
        })
        .catch(() => {});
}

function appendAdminMessage(msg) {
    const chatMessages = document.getElementById('chat-messages');
    if (!chatMessages) return;

    const myId   = parseInt(chatMessages.dataset.userId || '0', 10);
    const isMine = msg.sender.role !== 'client';

    const wrap = document.createElement('div');
    wrap.className = `message-wrap ${isMine ? 'mine' : 'theirs'}`;
    wrap.dataset.msgId = msg.id;

    const initials = (msg.sender.prenom.charAt(0) + msg.sender.nom.charAt(0)).toUpperCase();
    const avatarClass = isMine ? 'msg-avatar' : 'msg-avatar client';
    const senderLabel = isMine ? 'Vous' : msg.sender.prenom + ' ' + msg.sender.nom;

    let attachmentsHtml = '';
    if (msg.attachments && msg.attachments.length > 0) {
        msg.attachments.forEach(att => {
            if (att.mime_type && att.mime_type.startsWith('image/') && att.mime_type !== 'image/svg+xml') {
                attachmentsHtml += `<div class="msg-image" data-click="openLightbox" data-args="${escHtml(JSON.stringify(['/api/attachment?f=' + att.stored_name]))}"><img src="/api/attachment?f=${escHtml(att.stored_name)}" alt="${escHtml(att.original_name)}" loading="lazy" /></div>`;
            } else {
                attachmentsHtml += `<a href="/api/attachment?f=${escHtml(att.stored_name)}" download="${escHtml(att.original_name)}" class="msg-attachment" target="_blank"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg><span>${escHtml(att.original_name)}</span></a>`;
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
            <div class="msg-time">${formatMsgTime(msg.created_at)}</div>
        </div>`;

    chatMessages.appendChild(wrap);
}

function updateConvListBadges() {
    // Recharger les badges de conversations non lues
    fetch('/api/stats')
        .then(r => r.json())
        .then(data => {
            const dot = document.getElementById('notif-dot');
            if (dot) dot.style.display = (data.unread_messages || 0) > 0 ? 'block' : 'none';
            const badge = document.getElementById('nav-msg-badge');
            if (badge) {
                if (data.unread_messages > 0) {
                    badge.textContent = data.unread_messages;
                    badge.style.display = 'inline-flex';
                } else {
                    badge.style.display = 'none';
                }
            }
        })
        .catch(() => {});
}

function scrollChatToBottom() {
    const el = document.getElementById('chat-messages');
    if (!el) return;
    requestAnimationFrame(() => {
        el.scrollTop = el.scrollHeight;
    });
}

// ── Upload fichiers messagerie admin ─────────────────────────────────────────
window._adminPendingFiles = [];

function initAdminFileUpload(convId) {
    const attachBtn = document.getElementById('btn-attach');
    const fileInput = document.getElementById('file-input');
    const chatArea  = document.getElementById('chat-messages');

    if (attachBtn && fileInput) {
        attachBtn.addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', function() {
            addAdminPendingFiles(Array.from(this.files));
            this.value = '';
        });
    }

    if (chatArea) {
        chatArea.addEventListener('dragover',  e => { e.preventDefault(); chatArea.classList.add('drag-over'); });
        chatArea.addEventListener('dragleave', ()  => chatArea.classList.remove('drag-over'));
        chatArea.addEventListener('drop', e => {
            e.preventDefault();
            chatArea.classList.remove('drag-over');
            addAdminPendingFiles(Array.from(e.dataTransfer.files));
        });
    }
}

function addAdminPendingFiles(files) {
    window._adminPendingFiles = (window._adminPendingFiles || []).concat(files);
    renderAdminUploadPreview();
}

function renderAdminUploadPreview() {
    const preview = document.getElementById('upload-preview');
    if (!preview) return;
    preview.innerHTML = '';
    (window._adminPendingFiles || []).forEach((file, idx) => {
        const item = document.createElement('div');
        item.className = 'upload-preview-item';
        item.innerHTML = `<span>${escHtml(file.name.substring(0,28))}${file.name.length>28?'…':''}</span><button class="remove-file" data-click="removeAdminFile" data-args="[${idx}]" type="button">&times;</button>`;
        preview.appendChild(item);
    });
}

function removeAdminFile(idx) {
    window._adminPendingFiles = (window._adminPendingFiles || []).filter((_, i) => i !== idx);
    renderAdminUploadPreview();
}

function initAdminChatForm(convId) {
    const form     = document.getElementById('chat-form');
    const textarea = document.getElementById('chat-input');
    if (!form || !textarea) return;

    textarea.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendAdminMessage(convId);
        }
    });
    form.addEventListener('submit', e => { e.preventDefault(); sendAdminMessage(convId); });
    textarea.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 150) + 'px';
    });
}

function sendAdminMessage(convId) {
    const textarea     = document.getElementById('chat-input');
    const pendingFiles = window._adminPendingFiles || [];
    const content      = textarea ? textarea.value.trim() : '';

    if (!content && pendingFiles.length === 0) return;

    const sendBtn = document.getElementById('btn-send');
    if (sendBtn) sendBtn.disabled = true;

    if (pendingFiles.length > 0) {
        uploadAdminFiles(pendingFiles, convId, content).finally(() => {
            window._adminPendingFiles = [];
            renderAdminUploadPreview();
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
            appendAdminMessage(data.message);
            if (textarea) { textarea.value = ''; textarea.style.height = 'auto'; }
            adminLastMsgTime = data.message.created_at;
            scrollChatToBottom();
        } else {
            alert(data.message || 'Erreur');
        }
    })
    .catch(() => alert('Erreur réseau'))
    .finally(() => { if (sendBtn) sendBtn.disabled = false; });
}

async function uploadAdminFiles(files, convId, textContent) {
    for (const file of files) {
        const formData = new FormData();
        formData.append('file', file);
        formData.append('conversation_id', convId);
        try {
            const resp = await fetch('/api/upload', { method: 'POST', body: formData });
            const data = await resp.json();
            if (data.success) {
                if (textContent) {
                    await fetch('/api/messages', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ conversation_id: convId, content: textContent }),
                    });
                    textContent = '';
                }
                fetchAdminMessages(convId);
            } else {
                alert(data.message || 'Erreur upload');
            }
        } catch(e) { alert('Erreur réseau'); }
    }
}

// ── Filtres finance JS ────────────────────────────────────────────────────────
function initFinanceFilters() {
    const filterBtns = document.querySelectorAll('[data-filter]');
    if (!filterBtns.length) return;

    filterBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const filterType  = this.dataset.filterType;
            const filterValue = this.dataset.filter;

            // Mettre à jour les boutons actifs du même groupe
            document.querySelectorAll(`[data-filter-type="${filterType}"]`).forEach(b => b.classList.remove('active'));
            this.classList.add('active');

            applyFinanceFilters();
        });
    });

    const searchInput = document.getElementById('finance-search');
    if (searchInput) {
        searchInput.addEventListener('input', applyFinanceFilters);
    }
}

function applyFinanceFilters() {
    const activeStatus = document.querySelector('[data-filter-type="status"].active')?.dataset.filter || '';
    const activeType   = document.querySelector('[data-filter-type="type"].active')?.dataset.filter   || '';
    const searchTerm   = document.getElementById('finance-search')?.value.toLowerCase() || '';

    document.querySelectorAll('tr[data-finance-row]').forEach(row => {
        const status  = row.dataset.status  || '';
        const type    = row.dataset.type    || '';
        const text    = row.textContent.toLowerCase();

        const matchStatus = !activeStatus || activeStatus === 'all' || status === activeStatus;
        const matchType   = !activeType   || activeType === 'all'   || type   === activeType;
        const matchSearch = !searchTerm   || text.includes(searchTerm);

        row.style.display = (matchStatus && matchType && matchSearch) ? '' : 'none';
    });
}

// ── Recherche clients ─────────────────────────────────────────────────────────
function initClientSearch() {
    const input = document.getElementById('client-search');
    if (!input) return;
    input.addEventListener('input', function() {
        const term = this.value.toLowerCase();
        document.querySelectorAll('tr[data-client-row]').forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(term) ? '' : 'none';
        });
    });
}

// ── Notification sonore ───────────────────────────────────────────────────────
let lastPingTime = 0;
let pingEnabled  = localStorage.getItem('ping_enabled') !== 'false';

function playPingSound() {
    if (!pingEnabled) return;
    const now = Date.now();
    if (now - lastPingTime < 3000) return; // max 1 ping toutes les 3s
    lastPingTime = now;
    try {
        const ctx   = new (window.AudioContext || window.webkitAudioContext)();
        const osc   = ctx.createOscillator();
        const gain  = ctx.createGain();
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.type      = 'sine';
        osc.frequency.value = 800;
        gain.gain.setValueAtTime(0.15, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
        osc.start(ctx.currentTime);
        osc.stop(ctx.currentTime + 0.4);
    } catch(e) {}
}

// ── Utilitaires partagés ─────────────────────────────────────────────────────
function escHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function formatMsgTime(dt) {
    try {
        const d = new Date(dt);
        const now = new Date();
        const diff = Math.floor((now - d) / 1000);
        if (diff < 60) return 'à l\'instant';
        if (diff < 3600) return `il y a ${Math.floor(diff/60)} min`;
        if (d.getDate() === now.getDate()) return d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
        return d.toLocaleDateString('fr-FR', { day: '2-digit', month: 'short' }) + ' ' + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    } catch(e) { return dt; }
}

function timeAgo(dt) {
    try {
        const diff = Math.floor((Date.now() - new Date(dt)) / 1000);
        if (diff < 60) return 'à l\'instant';
        if (diff < 3600) return `il y a ${Math.floor(diff/60)} min`;
        if (diff < 86400) return `il y a ${Math.floor(diff/3600)}h`;
        return new Date(dt).toLocaleDateString('fr-FR', { day: '2-digit', month: 'short' });
    } catch(e) { return dt; }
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

function confirmAction(message, callback) {
    if (confirm(message)) callback();
}

// ── Panneau de notifications ──────────────────────────────────────────────────
function initNotificationPanel() {
    const btn = document.getElementById('btn-notif') || document.querySelector('.topbar-notif');
    if (!btn || document.getElementById('notif-panel')) return;

    // Créer le panneau dynamiquement
    const panel = document.createElement('div');
    panel.id        = 'notif-panel';
    panel.className = 'notif-panel';
    panel.innerHTML = `
        <div class="notif-panel-header">
            <span>Notifications</span>
            <button class="notif-mark-all" id="notif-mark-all-btn">Tout marquer lu</button>
        </div>
        <div class="notif-panel-list" id="notif-panel-list">
            <div class="notif-empty">Chargement…</div>
        </div>`;
    document.body.appendChild(panel);

    // Toggle ouverture
    btn.addEventListener('click', function(e) {
        e.stopPropagation();
        const isOpen = panel.classList.toggle('open');
        if (isOpen) loadNotifications();
    });

    // Fermer en cliquant ailleurs
    document.addEventListener('click', function(e) {
        if (!panel.contains(e.target) && !btn.contains(e.target)) {
            panel.classList.remove('open');
        }
    });

    // Tout marquer comme lu
    document.getElementById('notif-mark-all-btn').addEventListener('click', function() {
        fetch('/api/notifications', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'mark_all_read' })
        }).then(() => {
            document.getElementById('notif-panel-list').innerHTML = '<div class="notif-empty">Aucune notification non lue.</div>';
            const dot = document.getElementById('notif-dot');
            if (dot) dot.style.display = 'none';
        }).catch(() => {});
    });
}

function loadNotifications() {
    const list = document.getElementById('notif-panel-list');
    if (!list) return;

    fetch('/api/notifications')
        .then(r => r.json())
        .then(data => {
            const dot = document.getElementById('notif-dot');

            if (!data.notifications || data.notifications.length === 0) {
                list.innerHTML = '<div class="notif-empty">Aucune notification non lue.</div>';
                if (dot) dot.style.display = 'none';
                return;
            }

            if (dot) dot.style.display = data.unread_count > 0 ? 'block' : 'none';

            const iconMap = {
                message:     '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>',
                new_client:  '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>',
                new_project: '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>',
                finance:     '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
            };
            const defaultIcon = iconMap.message;

            list.innerHTML = data.notifications.map(n => `
                <div class="notif-item ${n.is_read ? 'read' : ''}" data-id="${n.id}" data-link="${escHtml(n.link || '')}">
                    <div class="notif-icon">${iconMap[n.type] || defaultIcon}</div>
                    <div class="notif-body">
                        <div class="notif-title">${escHtml(n.title)}</div>
                        ${n.content ? `<div class="notif-content">${escHtml(n.content)}</div>` : ''}
                        <div class="notif-time">${timeAgo(n.created_at)}</div>
                    </div>
                </div>`).join('');

            // Clic sur une notification → marquer lue + naviguer si lien
            list.querySelectorAll('.notif-item').forEach(item => {
                item.addEventListener('click', function() {
                    const id   = parseInt(this.dataset.id, 10);
                    const link = this.dataset.link;
                    if (!this.classList.contains('read')) {
                        fetch('/api/notifications', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ action: 'mark_read', id })
                        }).catch(() => {});
                        this.classList.add('read');
                    }
                    if (link) window.location.href = link;
                });
            });
        })
        .catch(() => {
            const list = document.getElementById('notif-panel-list');
            if (list) list.innerHTML = '<div class="notif-empty">Impossible de charger les notifications.</div>';
        });
}

// ── Init ──────────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function() {
    initMobileSidebar();
    initTabs();
    initModals();
    initFinanceFilters();
    initClientSearch();
    initNotificationPanel();

    // Dashboard
    if (document.getElementById('stats-container')) {
        loadDashboardStats();
        setInterval(loadDashboardStats, 30000);
    }

    // Messagerie admin
    const chatMessages = document.getElementById('chat-messages');
    if (chatMessages) {
        const convId = parseInt(chatMessages.dataset.convId || '0', 10);
        if (convId > 0) {
            startAdminPolling(convId);
            initAdminChatForm(convId);
            initAdminFileUpload(convId);
            scrollChatToBottom();
            // Re-scroll after images have loaded
            window.addEventListener('load', scrollChatToBottom);
        }
    }

    // Badge non-lus
    updateConvListBadges();
    setInterval(updateConvListBadges, 15000);
});

// Actions déclenchées par data-click (voir /assets/js/actions.js)
if (window.Actions) Actions.register({ openLightbox, removeAdminFile });
