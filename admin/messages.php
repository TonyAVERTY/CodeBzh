<?php
/**
 * CodeBzh — Messagerie administration
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireRole(['developer', 'marketing'], '/admin/login');

$user     = currentUser();
$initials = getInitials($user['prenom'], $user['nom']);
$pdo      = db();

// Conversation active (depuis URL ou première de la liste)
$activeConvId = (int)($_GET['conv'] ?? 0);

// Toutes les conversations triées par dernier message
$convsStmt = $pdo->prepare("
    SELECT c.*,
           u.prenom AS client_prenom, u.nom AS client_nom,
           u.email AS client_email, u.avatar AS client_avatar,
           (SELECT content FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) AS last_msg,
           (SELECT created_at FROM messages WHERE conversation_id = c.id ORDER BY created_at DESC LIMIT 1) AS last_msg_at,
           (SELECT COUNT(*) FROM messages m
            WHERE m.conversation_id = c.id
              AND m.sender_id NOT IN (SELECT id FROM users WHERE role IN ('developer','marketing'))
              AND m.id NOT IN (SELECT mr.message_id FROM message_reads mr WHERE mr.user_id = ?)
           ) AS unread_count
    FROM conversations c
    INNER JOIN users u ON c.client_id = u.id
    ORDER BY last_msg_at DESC
");
$convsStmt->execute([$user['id']]);
$conversations = $convsStmt->fetchAll();

// Sélectionner la première conversation si aucune n'est spécifiée
if ($activeConvId === 0 && !empty($conversations)) {
    $activeConvId = (int)$conversations[0]['id'];
}

// Charger les messages de la conversation active
$activeConv = null;
$messages   = [];
$attachments = [];

if ($activeConvId > 0) {
    foreach ($conversations as $c) {
        if ((int)$c['id'] === $activeConvId) {
            $activeConv = $c;
            break;
        }
    }

    $msgStmt = $pdo->prepare("
        SELECT m.*, u.prenom AS sender_prenom, u.nom AS sender_nom,
               u.role AS sender_role, u.avatar AS sender_avatar
        FROM messages m
        INNER JOIN users u ON m.sender_id = u.id
        WHERE m.conversation_id = ?
        ORDER BY m.created_at ASC
        LIMIT 300
    ");
    $msgStmt->execute([$activeConvId]);
    $messages = $msgStmt->fetchAll();

    // Pièces jointes
    $msgIds = array_column($messages, 'id');
    if (!empty($msgIds)) {
        $placeholders = implode(',', array_fill(0, count($msgIds), '?'));
        $attStmt = $pdo->prepare("SELECT * FROM attachments WHERE message_id IN ({$placeholders})");
        $attStmt->execute($msgIds);
        foreach ($attStmt->fetchAll() as $att) {
            $attachments[$att['message_id']][] = $att;
        }
    }

    // Marquer comme lu par l'admin
    $readStmt = $pdo->prepare("
        INSERT IGNORE INTO message_reads (message_id, user_id)
        SELECT m.id, ? FROM messages m WHERE m.conversation_id = ?
    ");
    $readStmt->execute([$user['id'], $activeConvId]);

    // Récupérer les IDs des messages admin qui ont été lus par le client
    $msgIds = array_column($messages, 'id');
    $readByClientIds = [];
    if (!empty($msgIds)) {
        $placeholders = implode(',', array_fill(0, count($msgIds), '?'));
        $rbcStmt = $pdo->prepare("
            SELECT DISTINCT mr.message_id
            FROM message_reads mr
            INNER JOIN users u ON mr.user_id = u.id
            WHERE mr.message_id IN ({$placeholders})
              AND u.role = 'client'
        ");
        $rbcStmt->execute($msgIds);
        $readByClientIds = array_flip(array_column($rbcStmt->fetchAll(), 'message_id'));
    }
}

$lastMsgTime     = !empty($messages) ? end($messages)['created_at'] : null;
$readByClientIds = $readByClientIds ?? [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Messagerie — Admin CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/admin/assets/admin.css" />
</head>
<body>
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-logo"><a href="/admin/dashboard"><span class="logo-mark">CodeBzh</span></a><div class="admin-tag">Administration</div></div>
    <div class="sidebar-user"><div class="av"><?= sanitize($initials) ?></div><div><div class="su-name"><?= sanitize($user['prenom'] . ' ' . $user['nom']) ?></div><div class="su-role"><?= $user['role'] === 'developer' ? 'Développeur' : 'Marketing' ?></div></div></div>
    <nav class="sidebar-nav">
        <div class="nav-section-title">Principal</div>
        <a href="/admin/dashboard"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>Tableau de bord</a>
        <a href="/admin/clients"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Clients</a>
        <a href="/admin/projects"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>Projets</a>
        <a href="/admin/messages" class="active"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>Messages<span class="nav-badge" id="nav-msg-badge" style="display:none">0</span></a>
        <?php if ($user['role'] === 'developer'): ?><a href="/admin/finance"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Finances</a><?php endif; ?>
        <a href="/admin/portfolio"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>Portfolio</a>
        <div class="nav-section-title">Compte</div>
        <a href="/admin/settings"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Paramètres</a>
    </nav>
    <div class="sidebar-footer"><a href="/admin/logout"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>Déconnexion</a></div>
</aside>

<header class="admin-topbar">
    <button class="btn-hamburger" id="btn-menu"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    <div class="topbar-breadcrumb"><strong>Messagerie</strong></div>
    <div class="topbar-actions"><div class="topbar-notif"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg><span class="notif-dot" id="notif-dot" style="display:none;"></span></div><div class="topbar-avatar"><?= sanitize($initials) ?></div></div>
</header>

<main class="admin-content" style="padding-top:var(--topbar-h); overflow:hidden;">
    <?php if (empty($conversations)): ?>
    <div style="padding:28px;">
        <div class="card"><p style="color:var(--c-muted);font-size:14px;text-align:center;padding:2rem;">Aucune conversation pour le moment.</p></div>
    </div>
    <?php endif; ?>

    <?php if (!empty($conversations)): ?>
    <div class="admin-chat-layout" style="margin:0 28px 28px;">

        <!-- Liste conversations -->
        <div class="chat-conv-list">
            <div class="chat-conv-header">
                <input type="text" class="chat-conv-search" placeholder="Rechercher un client…" id="conv-search" />
            </div>
            <?php foreach ($conversations as $conv): ?>
                <?php $convInit = getInitials($conv['client_prenom'], $conv['client_nom']); ?>
                <a href="/admin/messages?conv=<?= $conv['id'] ?>"
                   class="conv-item <?= (int)$conv['id'] === $activeConvId ? 'active' : '' ?>"
                   style="display:block;text-decoration:none;color:inherit;"
                   data-conv-name="<?= sanitize(strtolower($conv['client_prenom'] . ' ' . $conv['client_nom'])) ?>">
                    <div class="conv-item-head" style="display:flex;align-items:center;gap:8px;">
                        <div style="width:28px;height:28px;border-radius:50%;background:#6366f1;color:#fff;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;">
                            <?php if (!empty($conv['client_avatar'])): ?>
                                <img src="<?= sanitize($conv['client_avatar']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;" />
                            <?php else: ?>
                                <?= sanitize($convInit) ?>
                            <?php endif; ?>
                        </div>
                        <span class="conv-item-name"><?= sanitize($conv['client_prenom'] . ' ' . $conv['client_nom']) ?></span>
                        <?php if ($conv['last_msg_at']): ?><span class="conv-item-time" style="margin-left:auto;"><?= timeAgo($conv['last_msg_at']) ?></span><?php endif; ?>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;">
                        <div class="conv-item-prev"><?= sanitize(mb_substr($conv['last_msg'] && $conv['last_msg'] !== '[fichier joint]' ? $conv['last_msg'] : '📎 Fichier', 0, 45)) ?></div>
                        <?php if ($conv['unread_count'] > 0): ?>
                            <span class="conv-unread"><?= (int)$conv['unread_count'] ?></span>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Zone chat -->
        <div class="chat-main">
            <?php if ($activeConv): ?>
            <?php
                // Récupérer le last_seen du client actif
                $clientLastSeenStmt = $pdo->prepare("SELECT last_seen FROM users WHERE id = ?");
                $clientLastSeenStmt->execute([$activeConv['client_id']]);
                $clientLastSeen = $clientLastSeenStmt->fetchColumn();

                function getClientPresence(?string $lastSeen): string {
                    if (!$lastSeen) return 'Hors ligne';
                    $diff = time() - strtotime($lastSeen);
                    if ($diff < 300)   return '<span class="presence-online">En ligne</span>';
                    if ($diff < 3600)  return 'Vu il y a ' . floor($diff / 60) . ' min';
                    if ($diff < 86400) return 'Vu il y a ' . floor($diff / 3600) . ' h';
                    return 'Vu il y a ' . floor($diff / 86400) . ' j';
                }
                $clientPresence = getClientPresence($clientLastSeen ?: null);
            ?>
            <?php $activeConvInit = getInitials($activeConv['client_prenom'], $activeConv['client_nom']); ?>
            <div class="chat-top" style="display:flex;align-items:center;gap:12px;">
                <div style="width:38px;height:38px;border-radius:50%;background:#6366f1;color:#fff;font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;">
                    <?php if (!empty($activeConv['client_avatar'])): ?>
                        <img src="<?= sanitize($activeConv['client_avatar']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;" />
                    <?php else: ?>
                        <?= sanitize($activeConvInit) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="chat-top-name"><?= sanitize($activeConv['client_prenom'] . ' ' . $activeConv['client_nom']) ?></div>
                    <div class="chat-top-sub" id="chat-header-presence">
                        <?= $clientPresence ?>
                        &nbsp;·&nbsp;
                        <?= sanitize($activeConv['client_email']) ?>
                        &nbsp;·&nbsp;
                        <a href="/admin/client-detail?id=<?= $activeConv['client_id'] ?>" style="color:var(--c-purple);text-decoration:none;font-weight:600;">Voir la fiche client</a>
                    </div>
                </div>
            </div>

            <div class="chat-messages" id="chat-messages" data-user-id="<?= $user['id'] ?>" data-conv-id="<?= $activeConvId ?>" data-role="admin" data-client-id="<?= $activeConv['client_id'] ?>" data-client-name="<?= sanitize($activeConv['client_prenom']) ?>">
                <?php if (empty($messages)): ?>
                    <div style="text-align:center;color:var(--c-muted);font-size:13px;margin:auto;padding:2rem 0;">Aucun message dans cette conversation.</div>
                <?php else: ?>
                    <?php foreach ($messages as $msg):
                        $isMine   = in_array($msg['sender_role'], ['developer', 'marketing'], true);
                        $msgInit  = getInitials($msg['sender_prenom'], $msg['sender_nom']);
                        $msgAtts  = $attachments[$msg['id']] ?? [];
                    ?>
                        <div class="message-wrap <?= $isMine ? 'mine' : 'theirs' ?>" data-msg-id="<?= $msg['id'] ?>">
                            <div class="msg-avatar <?= !$isMine ? 'client' : '' ?>">
                                <?php if (!empty($msg['sender_avatar'])): ?>
                                    <img src="<?= sanitize($msg['sender_avatar']) ?>" alt="<?= sanitize($msgInit) ?>" />
                                <?php else: ?>
                                    <?= sanitize($msgInit) ?>
                                <?php endif; ?>
                            </div>
                            <div class="msg-body">
                                <div class="msg-sender"><?= $isMine ? sanitize($msg['sender_prenom']) . ' (vous)' : sanitize($msg['sender_prenom'] . ' ' . $msg['sender_nom']) ?></div>
                                <?php if ($msg['content'] !== '[fichier joint]'): ?>
                                    <div class="msg-bubble"><?= nl2br(sanitize($msg['content'])) ?></div>
                                <?php endif; ?>
                                <?php foreach ($msgAtts as $att):
                                    $isImage = str_starts_with($att['mime_type'], 'image/') && $att['mime_type'] !== 'image/svg+xml';
                                ?>
                                    <?php if ($isImage): ?>
                                        <div class="msg-image" onclick="openLightbox('/uploads/attachments/<?= sanitize($att['stored_name']) ?>')"><img src="/uploads/attachments/<?= sanitize($att['stored_name']) ?>" alt="<?= sanitize($att['original_name']) ?>" loading="lazy" /></div>
                                    <?php else: ?>
                                        <a href="/uploads/attachments/<?= sanitize($att['stored_name']) ?>" download="<?= sanitize($att['original_name']) ?>" class="msg-attachment" target="_blank"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg><?= sanitize($att['original_name']) ?> (<?= formatFileSize($att['file_size']) ?>)</a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <div class="msg-time">
                                    <?= formatDate($msg['created_at'], 'd/m/Y H:i') ?>
                                    <?php if ($isMine): ?>
                                        <span class="read-receipt <?= isset($readByClientIds[$msg['id']]) ? 'read' : '' ?>" title="<?= isset($readByClientIds[$msg['id']]) ? 'Lu' : 'Envoyé' ?>">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <!-- Indicateur de frappe (affiché dynamiquement par JS) -->
                <div id="typing-indicator" style="display:none" class="message-wrap theirs">
                    <div class="msg-avatar client" id="typing-avatar">
                        <?php if (!empty($activeConv['client_avatar'])): ?>
                            <img src="<?= sanitize($activeConv['client_avatar']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;" />
                        <?php else: ?>
                            <?= sanitize($activeConvInit) ?>
                        <?php endif; ?>
                    </div>
                    <div class="msg-body">
                        <div class="msg-sender" id="typing-sender">Client</div>
                        <div class="msg-bubble typing-dots"><span></span><span></span><span></span></div>
                    </div>
                </div>
            </div>

            <div class="chat-input-area">
                <div class="upload-preview" id="upload-preview"></div>
                <form id="chat-form" class="chat-input-wrap">
                    <input type="file" id="file-input" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.zip,.rar,.txt" style="display:none;" aria-label="Joindre un fichier" />
                    <button type="button" class="btn-attach" id="btn-attach" aria-label="Joindre">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                    </button>
                    <textarea class="chat-textarea" id="chat-input" placeholder="Répondre à <?= sanitize($activeConv['client_prenom']) ?>… (Entrée pour envoyer)" rows="1" aria-label="Message"></textarea>
                    <button type="submit" class="btn-send" id="btn-send" aria-label="Envoyer">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    </button>
                </form>
            </div>
            <?php else: ?>
                <div style="display:flex;align-items:center;justify-content:center;height:100%;color:var(--c-muted);font-size:14px;">Sélectionnez une conversation.</div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</main>

<script>
document.getElementById('conv-search')?.addEventListener('input', function() {
    const term = this.value.toLowerCase();
    document.querySelectorAll('.conv-item[data-conv-name]').forEach(item => {
        item.style.display = item.dataset.convName.includes(term) ? '' : 'none';
    });
});
<?php if ($lastMsgTime): ?>
window._initialLastMsgTime = <?= json_encode($lastMsgTime) ?>;
<?php endif; ?>
</script>
<script src="/admin/assets/admin.js"></script>
<script>
if (window._initialLastMsgTime) { adminLastMsgTime = window._initialLastMsgTime; }
</script>
</body>
</html>
