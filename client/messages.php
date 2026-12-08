<?php
/**
 * CodeBzh — Messagerie espace client
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireLogin('/client/login');
if (!hasRole('client')) {
    header('Location: /admin/messages');
    exit;
}

$user = currentUser();
$pdo  = db();

// Récupérer ou créer la conversation
$conv   = getConversationForClient($user['id']);
$convId = $conv ? (int)$conv['id'] : 0;

// Charger l'historique complet des messages
$messages = [];
if ($convId > 0) {
    $msgStmt = $pdo->prepare("
        SELECT m.*, u.prenom AS sender_prenom, u.nom AS sender_nom,
               u.role AS sender_role, u.avatar AS sender_avatar
        FROM messages m
        INNER JOIN users u ON m.sender_id = u.id
        WHERE m.conversation_id = ?
        ORDER BY m.created_at ASC
        LIMIT 200
    ");
    $msgStmt->execute([$convId]);
    $messages = $msgStmt->fetchAll();

    // Pièces jointes
    $msgIds = array_column($messages, 'id');
    $attachments = [];
    if (!empty($msgIds)) {
        $placeholders = implode(',', array_fill(0, count($msgIds), '?'));
        $attStmt = $pdo->prepare("
            SELECT * FROM attachments WHERE message_id IN ({$placeholders})
        ");
        $attStmt->execute($msgIds);
        foreach ($attStmt->fetchAll() as $att) {
            $attachments[$att['message_id']][] = $att;
        }
    }

    // Marquer tous les messages comme lus
    $readStmt = $pdo->prepare("
        INSERT IGNORE INTO message_reads (message_id, user_id)
        SELECT m.id, ? FROM messages m WHERE m.conversation_id = ?
    ");
    $readStmt->execute([$user['id'], $convId]);

    // Marquer aussi les notifications new_message comme lues
    $pdo->prepare("
        UPDATE notifications SET is_read = 1
        WHERE user_id = ? AND type = 'new_message' AND is_read = 0
    ")->execute([$user['id']]);

    // Récupérer les IDs des messages du client qui ont été lus par un admin
    $msgIds = array_column($messages, 'id');
    $readByAdminIds = [];
    if (!empty($msgIds)) {
        $placeholders = implode(',', array_fill(0, count($msgIds), '?'));
        $rbaStmt = $pdo->prepare("
            SELECT DISTINCT mr.message_id
            FROM message_reads mr
            INNER JOIN users u ON mr.user_id = u.id
            WHERE mr.message_id IN ({$placeholders})
              AND u.role IN ('developer', 'marketing')
        ");
        $rbaStmt->execute($msgIds);
        $readByAdminIds = array_flip(array_column($rbaStmt->fetchAll(), 'message_id'));
    }
}

$lastMsgTime    = !empty($messages) ? end($messages)['created_at'] : null;
$initials       = getInitials($user['prenom'], $user['nom']);
$readByAdminIds = $readByAdminIds ?? [];

// Récupérer le last_seen du dernier admin actif (pour afficher son statut)
$adminLastSeenStmt = $pdo->prepare("
    SELECT last_seen FROM users
    WHERE role IN ('developer', 'marketing') AND is_active = 1
    ORDER BY last_seen DESC
    LIMIT 1
");
$adminLastSeenStmt->execute();
$adminLastSeen = $adminLastSeenStmt->fetchColumn();

// Calculer le statut de présence de l'équipe
function getPresenceStatus(?string $lastSeen): string {
    if (!$lastSeen) return 'Hors ligne';
    $diff = time() - strtotime($lastSeen);
    if ($diff < 300)    return '<span class="presence-online">En ligne</span>';
    if ($diff < 3600)   return 'Vu il y a ' . floor($diff / 60) . ' min';
    if ($diff < 86400)  return 'Vu il y a ' . floor($diff / 3600) . ' h';
    return 'Vu il y a ' . floor($diff / 86400) . ' j';
}
$teamPresence = getPresenceStatus($adminLastSeen ?: null);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Messages — CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/client/assets/portal.css" />
</head>
<body>

<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <a href="/"><span class="logo-mark">CodeBzh</span></a>
        <div class="sidebar-badge">Espace client</div>
    </div>
    <div class="sidebar-user">
        <div class="avatar">
            <?php if (!empty($user['avatar'])): ?>
                <img src="<?= sanitize($user['avatar']) ?>" alt="Avatar" style="width:100%;height:100%;object-fit:cover;border-radius:50%;" />
            <?php else: ?>
                <?= sanitize($initials) ?>
            <?php endif; ?>
        </div>
        <div class="sidebar-user-info">
            <div class="sidebar-user-name"><?= sanitize($user['prenom'] . ' ' . $user['nom']) ?></div>
            <div class="sidebar-user-role"><?= sanitize($user['company'] ?: 'Client') ?></div>
        </div>
    </div>
    <nav class="sidebar-nav">
        <a href="/client/dashboard">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            Tableau de bord
        </a>
        <a href="/client/project">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            Mes projets
        </a>
        <a href="/client/messages" class="active">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
            Messages
            <span class="nav-badge" id="msg-nav-badge" style="display:none">0</span>
        </a>
        <a href="/client/settings">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            Paramètres
        </a>
    </nav>
    <div class="sidebar-footer">
        <a href="/client/logout">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            Déconnexion
        </a>
    </div>
</aside>

<header class="topbar">
    <button class="btn-hamburger" id="btn-menu" aria-label="Menu">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <div class="topbar-logo">Code<span>Bzh</span></div>
    <div id="notif-badge" style="background:#e11d48;color:#fff;border-radius:50%;width:20px;height:20px;font-size:11px;font-weight:700;display:none;align-items:center;justify-content:center;"></div>
</header>

<main class="main-content" style="padding: 0; margin-left: var(--sidebar-w);">
    <div id="alerts-container" style="padding:16px 20px 0;"></div>

    <div class="chat-layout" style="margin:0; border-radius:0; border-left:none; border-right:none; border-bottom:none; height:calc(100vh - var(--topbar-h, 0px));">

        <!-- Sidebar conversations (pour le client: une seule) -->
        <div class="chat-sidebar">
            <div class="chat-sidebar-header">Conversations</div>
            <?php if ($conv): ?>
                <div class="conv-item active">
                    <div class="conv-item-header" style="display:flex;align-items:center;gap:8px;">
                        <div style="width:28px;height:28px;border-radius:50%;background:var(--c-dark);color:#fff;font-size:9px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;letter-spacing:-.5px;">CB</div>
                        <span class="conv-item-name">Équipe CodeBzh</span>
                        <?php if ($lastMsgTime): ?><span class="conv-item-time" style="margin-left:auto;"><?= timeAgo($lastMsgTime) ?></span><?php endif; ?>
                    </div>
                    <div class="conv-item-preview"><?= sanitize($conv['subject']) ?></div>
                    <div class="conv-item-presence" style="font-size:11px;color:var(--c-muted);margin-top:3px;"><?= $teamPresence ?></div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Zone principale du chat -->
        <div class="chat-main">
            <div class="chat-header" style="display:flex;align-items:center;gap:12px;">
                <div style="width:38px;height:38px;border-radius:50%;background:var(--c-dark);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <span style="font-weight:800;font-size:13px;color:#fff;letter-spacing:-.5px;">CB</span>
                </div>
                <div>
                    <div class="chat-header-name">Équipe CodeBzh</div>
                    <div class="chat-header-sub" id="chat-header-presence"><?= $teamPresence ?> · Vos échanges avec notre équipe</div>
                </div>
            </div>

            <!-- Messages -->
            <div
                class="chat-messages"
                id="chat-messages"
                data-user-id="<?= $user['id'] ?>"
                data-conv-id="<?= $convId ?>"
                data-role="client"
            >
                <?php if (empty($messages)): ?>
                    <div style="text-align:center;color:var(--c-muted);font-size:14px;margin:auto;padding:2rem 0;">
                        <div style="font-size:40px;margin-bottom:12px;">💬</div>
                        <p style="font-weight:600;">Démarrez la conversation</p>
                        <p>Envoyez un message à l'équipe CodeBzh.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($messages as $msg):
                        $isMine    = $msg['sender_id'] == $user['id'];
                        $msgInit   = getInitials($msg['sender_prenom'], $msg['sender_nom']);
                        $isAdmin   = $msg['sender_role'] !== 'client';
                        $msgAttachments = $attachments[$msg['id']] ?? [];
                    ?>
                        <div class="message-wrap <?= $isMine ? 'mine' : 'theirs' ?>" data-msg-id="<?= $msg['id'] ?>">
                            <div class="msg-avatar <?= $isAdmin ? 'admin' : '' ?>">
                                <?php if (!empty($msg['sender_avatar'])): ?>
                                    <img src="<?= sanitize($msg['sender_avatar']) ?>" alt="<?= sanitize($msgInit) ?>" />
                                <?php else: ?>
                                    <?= sanitize($msgInit) ?>
                                <?php endif; ?>
                            </div>
                            <div class="msg-body">
                                <div class="msg-sender"><?= $isMine ? 'Vous' : sanitize($msg['sender_prenom'] . ' ' . $msg['sender_nom']) ?></div>
                                <?php if ($msg['content'] !== '[fichier joint]'): ?>
                                    <div class="msg-bubble"><?= nl2br(sanitize($msg['content'])) ?></div>
                                <?php endif; ?>
                                <?php foreach ($msgAttachments as $att):
                                    $isImage = str_starts_with($att['mime_type'], 'image/') && $att['mime_type'] !== 'image/svg+xml';
                                ?>
                                    <?php if ($isImage): ?>
                                        <div class="msg-image" onclick="openLightbox('/uploads/attachments/<?= sanitize($att['stored_name']) ?>')">
                                            <img src="/uploads/attachments/<?= sanitize($att['stored_name']) ?>" alt="<?= sanitize($att['original_name']) ?>" loading="lazy" />
                                        </div>
                                    <?php else: ?>
                                        <a href="/uploads/attachments/<?= sanitize($att['stored_name']) ?>" download="<?= sanitize($att['original_name']) ?>" class="msg-attachment" target="_blank">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <?= sanitize($att['original_name']) ?> (<?= formatFileSize($att['file_size']) ?>)
                                        </a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <div class="msg-time">
                                    <?= formatDate($msg['created_at'], 'd/m/Y H:i') ?>
                                    <?php if ($isMine): ?>
                                        <span class="read-receipt <?= isset($readByAdminIds[$msg['id']]) ? 'read' : '' ?>" title="<?= isset($readByAdminIds[$msg['id']]) ? 'Lu' : 'Envoyé' ?>">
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
                    <div class="msg-avatar admin" style="font-size:10px;font-weight:800;letter-spacing:-.5px;">CB</div>
                    <div class="msg-body">
                        <div class="msg-sender">Équipe CodeBzh</div>
                        <div class="msg-bubble typing-dots"><span></span><span></span><span></span></div>
                    </div>
                </div>
            </div>

            <!-- Zone saisie -->
            <div class="chat-input-area">
                <div class="upload-preview" id="upload-preview"></div>
                <form id="chat-form" class="chat-input-wrap">
                    <input type="file" id="file-input" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.rar" style="display:none;" aria-label="Joindre un fichier" />
                    <button type="button" class="btn-attach" id="btn-attach" aria-label="Joindre un fichier">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                    </button>
                    <textarea
                        class="chat-textarea"
                        id="chat-input"
                        placeholder="Écrivez votre message… (Entrée pour envoyer, Maj+Entrée pour saut de ligne)"
                        rows="1"
                        aria-label="Votre message"
                    ></textarea>
                    <button type="submit" class="btn-send" id="btn-send" aria-label="Envoyer">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    </button>
                </form>
            </div>
        </div>
    </div>
</main>

<script>
    // Passer le temps du dernier message au JS pour le polling
    <?php if ($lastMsgTime): ?>
    window._initialLastMsgTime = <?= json_encode($lastMsgTime) ?>;
    <?php endif; ?>
</script>
<script src="/client/assets/portal.js"></script>
<script>
    // Initialiser lastMessageTime avant le startPolling automatique
    if (window._initialLastMsgTime) {
        lastMessageTime = window._initialLastMsgTime;
    }
</script>
</body>
</html>
