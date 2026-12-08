<?php
/**
 * CodeBzh — Dashboard espace client
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireLogin('/client/login');
if (!hasRole('client')) {
    header('Location: /admin/dashboard');
    exit;
}

$user         = currentUser();
$pdo          = db();
$flashSuccess = '';

if (isset($_SESSION['flash_success'])) {
    $flashSuccess = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

// Récupérer tous les projets du client
$projectStmt = $pdo->prepare("
    SELECT * FROM projects WHERE client_id = ? ORDER BY updated_at DESC
");
$projectStmt->execute([$user['id']]);
$projects = $projectStmt->fetchAll();
$project  = $projects[0] ?? null; // Projet principal (le plus récent)

// Récupérer la conversation
$conv = getConversationForClient($user['id']);
$convId = $conv ? (int)$conv['id'] : 0;

// Messages non lus
$unreadCount = 0;
if ($convId > 0) {
    $unreadStmt = $pdo->prepare("
        SELECT COUNT(*) FROM messages m
        WHERE m.conversation_id = ?
          AND m.sender_id != ?
          AND m.id NOT IN (SELECT message_id FROM message_reads WHERE user_id = ?)
    ");
    $unreadStmt->execute([$convId, $user['id'], $user['id']]);
    $unreadCount = (int)$unreadStmt->fetchColumn();
}

// 3 derniers messages
$recentMsgs = [];
if ($convId > 0) {
    $msgStmt = $pdo->prepare("
        SELECT m.*, u.prenom AS sender_prenom, u.nom AS sender_nom, u.role AS sender_role
        FROM messages m
        INNER JOIN users u ON m.sender_id = u.id
        WHERE m.conversation_id = ?
        ORDER BY m.created_at DESC
        LIMIT 3
    ");
    $msgStmt->execute([$convId]);
    $recentMsgs = array_reverse($msgStmt->fetchAll());
}

// Étapes de progression projet
$steps   = ['devis', 'valide', 'en_cours', 'recette', 'livre'];
$stepLabels = ['Devis', 'Validé', 'En cours', 'Recette', 'Livré'];
$currentStep = $project ? array_search($project['status'], $steps) : 0;
if ($currentStep === false) $currentStep = 0;

$initials = getInitials($user['prenom'], $user['nom']);

// Étape d'onboarding à afficher (0 = rien, 1 = changer MDP, 2 = brief projet)
$onboardingStep = 0;
if (!empty($_SESSION['must_change_password'])) {
    $onboardingStep = 1;
} elseif (!empty($_SESSION['show_brief'])) {
    $onboardingStep = 2;
}

$csrfToken = csrfToken();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Tableau de bord — CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/client/assets/portal.css" />
</head>
<body>

<div class="sidebar-overlay" id="sidebar-overlay"></div>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <a href="/">
            <span class="logo-mark">CodeBzh</span>
        </a>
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
        <a href="/client/dashboard" class="active">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            Tableau de bord
        </a>
        <a href="/client/project">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            Mes projets
        </a>
        <a href="/client/messages">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
            Messages
            <?php if ($unreadCount > 0): ?>
                <span class="nav-badge" id="msg-nav-badge"><?= $unreadCount ?></span>
            <?php else: ?>
                <span class="nav-badge" id="msg-nav-badge" style="display:none">0</span>
            <?php endif; ?>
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

<!-- Topbar mobile -->
<header class="topbar">
    <button class="btn-hamburger" id="btn-menu" aria-label="Menu">
        <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <div class="topbar-logo">Code<span>Bzh</span></div>
    <div id="notif-badge" style="background:#e11d48;color:#fff;border-radius:50%;width:20px;height:20px;font-size:11px;font-weight:700;display:none;align-items:center;justify-content:center;"></div>
</header>

<!-- Contenu principal -->
<main class="main-content">
    <div id="alerts-container">
        <?php if ($flashSuccess): ?>
            <div style="background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.3);color:#6ee7b7;border-radius:10px;padding:12px 16px;font-size:14px;font-weight:500;margin-bottom:16px;">
                <?= sanitize($flashSuccess) ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="page-header">
        <h1>Bonjour <?= sanitize($user['prenom']) ?> 👋</h1>
        <p>Bienvenue dans votre espace client CodeBzh.</p>
    </div>

    <!-- Cards stats -->
    <div class="stats-grid" style="grid-template-columns: repeat(auto-fill, minmax(220px,1fr)); margin-bottom: 24px;">

        <!-- Statut projet -->
        <div class="stat-card">
            <?php $nbProjects = count($projects); ?>
            <div class="stat-label"><?= $nbProjects > 1 ? 'Projets' : 'Statut du projet' ?></div>
            <?php if ($nbProjects === 0): ?>
                <div class="stat-value" style="font-size:1rem; color:var(--c-muted);">Aucun projet</div>
                <div class="stat-sub"><a href="/client/project" style="color:var(--c-purple);text-decoration:none;font-weight:600;">Soumettre une demande →</a></div>
            <?php elseif ($nbProjects === 1): ?>
                <div style="margin: 8px 0;">
                    <span class="pill <?= getStatusColor($project['status']) ?>"><?= getStatusLabel($project['status']) ?></span>
                </div>
                <div class="stat-sub"><?= sanitize($project['nom']) ?></div>
            <?php else: ?>
                <div class="stat-value"><?= $nbProjects ?></div>
                <div class="stat-sub">
                    <?php
                    $enCours = count(array_filter($projects, fn($p) => $p['status'] === 'en_cours'));
                    $livres  = count(array_filter($projects, fn($p) => $p['status'] === 'livre'));
                    if ($enCours > 0) echo $enCours . ' en cours · ';
                    if ($livres > 0)  echo $livres . ' livré' . ($livres > 1 ? 's' : '');
                    ?>
                    <a href="/client/project" style="display:block;margin-top:4px;color:var(--c-purple);text-decoration:none;font-weight:600;">Voir tout →</a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Messages non lus -->
        <div class="stat-card">
            <div class="stat-label">Messages non lus</div>
            <div class="stat-value" style="color:<?= $unreadCount > 0 ? 'var(--c-rose)' : 'var(--c-text)' ?>"><?= $unreadCount ?></div>
            <div class="stat-sub">
                <?php if ($unreadCount > 0): ?>
                    <a href="/client/messages" style="color:var(--c-purple);text-decoration:none;font-weight:600;">Voir les messages →</a>
                <?php else: ?>
                    Aucun nouveau message
                <?php endif; ?>
            </div>
        </div>

        <!-- Dernière activité -->
        <div class="stat-card">
            <div class="stat-label">Dernière activité</div>
            <?php
            $lastMsg = !empty($recentMsgs) ? end($recentMsgs) : null;
            if ($lastMsg):
            ?>
                <div class="stat-value" style="font-size:0.9rem;"><?= sanitize($lastMsg['sender_prenom']) ?></div>
                <div class="stat-sub"><?= timeAgo($lastMsg['created_at']) ?></div>
            <?php else: ?>
                <div class="stat-value" style="font-size:0.9rem;color:var(--c-muted);">—</div>
                <div class="stat-sub">Pas encore de messages</div>
            <?php endif; ?>
        </div>

    </div>

    <div style="display:grid; grid-template-columns: 1fr 1fr; gap: 20px;">

        <!-- Carte projet -->
        <div class="card" style="grid-column: span 2;">
            <div class="card-title">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                <?= count($projects) > 1 ? 'Vos projets' : 'Votre projet' ?>
            </div>
            <?php if (!empty($projects)): ?>
                <div style="display:flex;flex-direction:column;gap:20px;">
                <?php foreach ($projects as $proj):
                    $projStep = array_search($proj['status'], $steps);
                    if ($projStep === false) $projStep = 0;
                ?>
                    <div style="display:flex; gap:20px; align-items:flex-start; flex-wrap:wrap; <?= count($projects) > 1 ? 'padding-bottom:20px;border-bottom:1px solid var(--c-border);' : '' ?>">
                        <div style="flex:1; min-width:200px;">
                            <div style="font-weight:700; font-size:18px; margin-bottom:4px;"><?= sanitize($proj['nom']) ?></div>
                            <div style="color:var(--c-muted); font-size:14px; margin-bottom:12px;"><?= sanitize(ucfirst(str_replace('-', ' ', $proj['type']))) ?></div>
                            <?php if ($proj['description']): ?>
                                <p style="font-size:14px; color:var(--c-muted); line-height:1.6;"><?= sanitize($proj['description']) ?></p>
                            <?php endif; ?>
                            <?php if ($proj['delivered_url']): ?>
                                <a href="<?= sanitize($proj['delivered_url']) ?>" target="_blank" rel="noopener"
                                   style="display:inline-flex;align-items:center;gap:6px;margin-top:12px;color:var(--c-purple);font-size:14px;font-weight:600;text-decoration:none;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                    Voir le site livré
                                </a>
                            <?php endif; ?>
                        </div>
                        <div style="min-width:220px;">
                            <div style="font-size:12px;font-weight:600;color:var(--c-muted);margin-bottom:8px;text-transform:uppercase;letter-spacing:.06em;">Avancement</div>
                            <div class="progress-steps">
                                <?php foreach ($steps as $i => $step):
                                    $stepClass = $i < $projStep ? 'done' : ($i === $projStep ? 'active' : '');
                                ?>
                                    <div class="progress-step <?= $stepClass ?>"></div>
                                <?php endforeach; ?>
                            </div>
                            <div class="progress-labels">
                                <?php foreach ($stepLabels as $label): ?>
                                    <span><?= $label ?></span>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($proj['start_date']): ?>
                                <div style="margin-top:16px;font-size:12px;color:var(--c-muted);">
                                    Début : <?= formatDate($proj['start_date']) ?>
                                    <?php if ($proj['end_date']): ?>
                                        &nbsp;·&nbsp; Livraison prévue : <?= formatDate($proj['end_date']) ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p style="color:var(--c-muted);font-size:14px;">Vous n'avez pas encore de projet enregistré. Envoyez-nous un message pour démarrer.</p>
            <?php endif; ?>
        </div>

        <!-- Messages récents -->
        <div class="card" style="grid-column: span 2;">
            <div class="card-title" style="justify-content:space-between;">
                <span style="display:flex;align-items:center;gap:8px;">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="18" height="18"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                    Messages récents
                </span>
                <a href="/client/messages" style="font-size:13px;font-weight:600;color:var(--c-purple);text-decoration:none;">Voir tout →</a>
            </div>
            <?php if (!empty($recentMsgs)): ?>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <?php foreach ($recentMsgs as $msg):
                        $isMe    = $msg['sender_id'] == $user['id'];
                        $initMsg = getInitials($msg['sender_prenom'], $msg['sender_nom']);
                    ?>
                        <div style="display:flex;gap:10px;align-items:flex-start;padding:10px;background:var(--c-light);border-radius:10px;">
                            <div style="width:32px;height:32px;border-radius:50%;background:<?= $isMe ? 'var(--c-purple)' : 'var(--c-dark)' ?>;color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?= sanitize($initMsg) ?></div>
                            <div style="flex:1;min-width:0;">
                                <div style="font-size:13px;font-weight:600;margin-bottom:2px;"><?= $isMe ? 'Vous' : sanitize($msg['sender_prenom'] . ' ' . $msg['sender_nom']) ?></div>
                                <div style="font-size:13px;color:var(--c-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= sanitize(mb_substr($msg['content'] !== '[fichier joint]' ? $msg['content'] : '📎 Fichier joint', 0, 80)) ?></div>
                            </div>
                            <div style="font-size:11px;color:var(--c-muted);flex-shrink:0;"><?= timeAgo($msg['created_at']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p style="color:var(--c-muted);font-size:14px;">Pas encore de messages. <a href="/client/messages" style="color:var(--c-purple);font-weight:600;">Envoyer un message</a></p>
            <?php endif; ?>
        </div>

    </div>

    <!-- Actions rapides -->
    <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:20px;">
        <a href="/client/messages" class="btn btn-primary">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
            Envoyer un message
        </a>
        <a href="/client/settings" class="btn btn-secondary">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            Mes paramètres
        </a>
    </div>

</main>

<script src="/client/assets/portal.js"></script>

<?php if ($onboardingStep > 0): ?>
<!-- ══════════════════════════════════════════════════════════════════════
     CANVAS ONBOARDING — Première connexion
     Étape 1 : Changement de mot de passe forcé
     Étape 2 : Brief projet (optionnel)
══════════════════════════════════════════════════════════════════════ -->
<style>
.ob-overlay {
    position: fixed; inset: 0;
    background: rgba(11,9,23,.75);
    backdrop-filter: blur(6px);
    z-index: 500;
    display: flex; align-items: center; justify-content: center;
    padding: 1.5rem;
}
.ob-card {
    background: rgba(19,16,42,.97);
    border: 1px solid rgba(124,58,237,0.25);
    border-radius: 20px;
    width: 100%; max-width: 500px;
    box-shadow: 0 24px 80px rgba(0,0,0,.5);
    overflow: hidden;
    position: relative;
}
.ob-panel {
    padding: 2rem 2.25rem 2.25rem;
    transition: opacity .25s ease, transform .25s ease;
}
.ob-panel.hide-left  { opacity: 0; transform: translateX(-40px); pointer-events: none; position: absolute; top: 0; left: 0; right: 0; }
.ob-panel.hide-right { opacity: 0; transform: translateX(40px);  pointer-events: none; position: absolute; top: 0; left: 0; right: 0; }

/* Steps indicator */
.ob-steps {
    display: flex; align-items: center; gap: 8px;
    margin-bottom: 1.75rem;
}
.ob-step { display: flex; align-items: center; gap: 7px; font-size: 12px; font-weight: 600; }
.ob-step-dot {
    width: 22px; height: 22px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 10px; font-weight: 800; flex-shrink: 0;
}
.ob-step.done .ob-step-dot   { background: transparent; border: 1.5px solid rgba(167,139,250,.2); color: rgba(167,139,250,.35); font-size: 9px; font-weight: 400; }
.ob-step.active .ob-step-dot { background: #7c3aed; color: #fff; box-shadow: 0 0 0 3px rgba(124,58,237,.3); }
.ob-step.pending .ob-step-dot { background: rgba(255,255,255,.08); color: rgba(255,255,255,.35); }
.ob-step.done span   { color: rgba(167,139,250,.55); }
.ob-step.active span { color: #c4b5fd; }
.ob-step.pending span{ color: rgba(255,255,255,.3); }
.ob-step-line { flex: 1; height: 1px; background: rgba(124,58,237,.2); }

.ob-logo { text-align: center; margin-bottom: 1.5rem; }
.ob-logo-mark { display: inline-block; background: #7c3aed; color: #fff; font-weight: 800; font-size: 16px; padding: 5px 12px; border-radius: 7px; margin-bottom: 12px; }
.ob-logo h2 { font-size: 1.3rem; font-weight: 700; color: #fff; margin-bottom: 3px; }
.ob-logo p  { font-size: 13px; color: #a78bfa; }

.ob-notice {
    background: rgba(124,58,237,.12);
    border: 1px solid rgba(124,58,237,.25);
    border-radius: 9px;
    padding: 11px 14px;
    font-size: 13px; color: #c4b5fd; line-height: 1.6;
    margin-bottom: 1.25rem;
}

.ob-group { margin-bottom: 16px; }
.ob-label { display: block; font-size: 13px; font-weight: 600; color: #d1cfea; margin-bottom: 5px; }
.ob-hint  { font-size: 11px; color: rgba(255,255,255,.35); margin-bottom: 6px; line-height: 1.5; }
.ob-input, .ob-select, .ob-textarea {
    width: 100%; padding: 10px 13px;
    background: rgba(11,9,23,.6);
    border: 1.5px solid rgba(124,58,237,.22);
    border-radius: 9px;
    color: #f0eeff; font-family: inherit; font-size: 14px;
    outline: none; transition: border-color .15s;
}
.ob-input::placeholder, .ob-textarea::placeholder { color: rgba(255,255,255,.25); }
.ob-input:focus, .ob-select:focus, .ob-textarea:focus { border-color: #7c3aed; }
.ob-select option { background: #0b0917; }
.ob-textarea { resize: vertical; min-height: 75px; line-height: 1.55; }

.ob-error {
    background: rgba(225,29,72,.14);
    border: 1px solid rgba(225,29,72,.28);
    color: #fda4af; border-radius: 7px;
    padding: 9px 12px; font-size: 13px;
    margin-bottom: 14px; display: none;
}
.ob-error.show { display: block; }

.ob-btn {
    width: 100%; padding: 13px;
    background: #7c3aed; color: #fff;
    border: none; border-radius: 9px;
    font-family: inherit; font-size: 15px; font-weight: 700;
    cursor: pointer; transition: background .15s; margin-top: 4px;
}
.ob-btn:hover:not(:disabled) { background: #6d28d9; }
.ob-btn:disabled { opacity: .6; cursor: not-allowed; }
.ob-btn-skip {
    display: block; text-align: center; margin-top: 12px;
    font-size: 12px; color: rgba(255,255,255,.3);
    text-decoration: none; cursor: pointer; background: none; border: none;
    font-family: inherit; width: 100%;
    transition: color .15s;
}
.ob-btn-skip:hover { color: rgba(255,255,255,.55); }

@media (max-width: 540px) {
    .ob-panel { padding: 1.5rem 1.25rem 1.75rem; }
}
</style>

<div class="ob-overlay" id="ob-overlay">
<div class="ob-card" id="ob-card">

    <!-- ── PANEL 1 : Changer le mot de passe ─────────────────────────────── -->
    <div class="ob-panel" id="ob-panel-1">
        <div class="ob-steps">
            <div class="ob-step <?= $onboardingStep === 1 ? 'active' : 'done' ?>">
                <div class="ob-step-dot"><?= $onboardingStep === 1 ? '1' : '✓' ?></div>
                <span>Mot de passe</span>
            </div>
            <div class="ob-step-line"></div>
            <div class="ob-step pending">
                <div class="ob-step-dot">2</div>
                <span>Votre projet</span>
            </div>
        </div>

        <div class="ob-logo">
            <div class="ob-logo-mark">CodeBzh</div>
            <h2>Définissez votre mot de passe</h2>
            <p>Première connexion — étape obligatoire</p>
        </div>

        <div class="ob-notice">
            Pour votre sécurité, remplacez le mot de passe temporaire qui vous a été envoyé par e-mail.
        </div>

        <div class="ob-error" id="ob-err-1"></div>

        <div class="ob-group">
            <label class="ob-label" for="ob-new-pass">Nouveau mot de passe</label>
            <input class="ob-input" type="password" id="ob-new-pass" autocomplete="new-password" placeholder="••••••••••••" />
            <p class="ob-hint">8 caractères minimum.</p>
        </div>
        <div class="ob-group">
            <label class="ob-label" for="ob-confirm-pass">Confirmer le mot de passe</label>
            <input class="ob-input" type="password" id="ob-confirm-pass" autocomplete="new-password" placeholder="••••••••••••" />
        </div>

        <button class="ob-btn" id="ob-btn-1">Enregistrer et continuer →</button>
        <a href="/client/logout" class="ob-btn-skip">Se déconnecter</a>
    </div>

    <!-- ── PANEL 2 : Brief projet ─────────────────────────────────────────── -->
    <div class="ob-panel <?= $onboardingStep === 1 ? 'hide-right' : '' ?>" id="ob-panel-2"
         style="<?= $onboardingStep === 1 ? 'display:none' : '' ?>">
        <div class="ob-steps">
            <div class="ob-step done">
                <div class="ob-step-dot">✓</div>
                <span>Mot de passe</span>
            </div>
            <div class="ob-step-line"></div>
            <div class="ob-step active">
                <div class="ob-step-dot">2</div>
                <span>Votre projet</span>
            </div>
        </div>

        <div class="ob-logo">
            <div class="ob-logo-mark">CodeBzh</div>
            <h2>Parlez-nous de votre projet</h2>
            <p>3 minutes pour nous aider à démarrer</p>
        </div>

        <div class="ob-notice">
            Ces informations permettent à notre équipe de préparer un devis adapté à votre besoin réel. <strong style="color:#a78bfa">Aucun champ n'est obligatoire.</strong>
        </div>

        <div class="ob-error" id="ob-err-2"></div>

        <div class="ob-group">
            <label class="ob-label" for="ob-nom">Nom du projet <span style="color:#e11d48">*</span></label>
            <input class="ob-input" type="text" id="ob-nom" placeholder="Ex : Site vitrine plombier Rennes" />
        </div>
        <div class="ob-group">
            <label class="ob-label" for="ob-type">Type de projet <span style="color:#e11d48">*</span></label>
            <select class="ob-select" id="ob-type">
                <option value="">— Choisir —</option>
                <option value="site-vitrine">Site vitrine</option>
                <option value="site-backoffice">Back-office</option>
                <option value="refonte">Refonte de site existant</option>
                <option value="maintenance">Maintenance</option>
                <option value="autre">Autre</option>
            </select>
        </div>
        <div class="ob-group">
            <label class="ob-label" for="ob-description">Votre activité</label>
            <textarea class="ob-textarea" id="ob-description" placeholder="Décrivez votre activité, zone d'intervention, ce qui vous différencie…"></textarea>
        </div>
        <div class="ob-group">
            <label class="ob-label" for="ob-features">Fonctionnalités souhaitées</label>
            <textarea class="ob-textarea" id="ob-features" placeholder="Ex : formulaire de contact, galerie, prise de RDV, FAQ…"></textarea>
        </div>
        <div class="ob-group">
            <label class="ob-label" for="ob-colors">Couleurs et style souhaités</label>
            <input class="ob-input" type="text" id="ob-colors" placeholder="Ex : Bleu et blanc, style épuré et professionnel" />
        </div>

        <button class="ob-btn" id="ob-btn-2">Envoyer mon brief à l'équipe →</button>
        <button class="ob-btn-skip" id="ob-skip-2">Passer cette étape pour l'instant</button>
    </div>

</div><!-- /ob-card -->
</div><!-- /ob-overlay -->

<script>
(function() {
    const CSRF = <?= json_encode($csrfToken) ?>;
    const step = <?= (int)$onboardingStep ?>;

    const panel1  = document.getElementById('ob-panel-1');
    const panel2  = document.getElementById('ob-panel-2');
    const err1    = document.getElementById('ob-err-1');
    const err2    = document.getElementById('ob-err-2');
    const overlay = document.getElementById('ob-overlay');

    function showError(el, msg) { el.textContent = msg; el.classList.add('show'); }
    function clearError(el) { el.textContent = ''; el.classList.remove('show'); }

    /* ── Transition panel 1 → panel 2 ───────────────────────────────── */
    function goToStep2() {
        panel1.classList.add('hide-left');
        panel2.style.display = '';
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                panel2.classList.remove('hide-right');
            });
        });
        setTimeout(() => { panel1.style.display = 'none'; }, 280);
    }

    /* ── Fermer le canvas ────────────────────────────────────────────── */
    function closeOnboarding() {
        overlay.style.transition = 'opacity .3s ease';
        overlay.style.opacity    = '0';
        setTimeout(() => { overlay.remove(); }, 320);
    }

    /* ── Étape 1 : changement de mot de passe ────────────────────────── */
    if (step === 1) {
        document.getElementById('ob-btn-1').addEventListener('click', async () => {
            clearError(err1);
            const pass    = document.getElementById('ob-new-pass').value;
            const confirm = document.getElementById('ob-confirm-pass').value;

            if (pass.length < 8)       return showError(err1, 'Le mot de passe doit contenir au moins 8 caractères.');
            if (pass !== confirm)       return showError(err1, 'Les deux mots de passe ne correspondent pas.');

            const btn = document.getElementById('ob-btn-1');
            btn.disabled = true; btn.textContent = 'Enregistrement…';

            try {
                const fd = new FormData();
                fd.append('csrf_token',       CSRF);
                fd.append('action',           'change_password');
                fd.append('new_password',     pass);
                fd.append('confirm_password', confirm);

                const res  = await fetch('/api/onboarding', { method: 'POST', body: fd });
                const json = await res.json();

                if (json.success) {
                    goToStep2();
                } else {
                    showError(err1, json.message || 'Une erreur est survenue.');
                    btn.disabled = false; btn.textContent = 'Enregistrer et continuer →';
                }
            } catch {
                showError(err1, 'Erreur réseau. Veuillez réessayer.');
                btn.disabled = false; btn.textContent = 'Enregistrer et continuer →';
            }
        });
    }

    /* ── Étape 2 : brief projet ──────────────────────────────────────── */
    document.getElementById('ob-btn-2')?.addEventListener('click', async () => {
        clearError(err2);
        const nom  = document.getElementById('ob-nom').value.trim();
        const type = document.getElementById('ob-type').value;

        if (!nom)  return showError(err2, 'Le nom du projet est requis.');
        if (!type) return showError(err2, 'Choisissez un type de projet.');

        const btn = document.getElementById('ob-btn-2');
        btn.disabled = true; btn.textContent = 'Envoi en cours…';

        try {
            const fd = new FormData();
            fd.append('csrf_token',        CSRF);
            fd.append('nom',               nom);
            fd.append('type',              type);
            fd.append('description',       document.getElementById('ob-description').value.trim());
            fd.append('specific_features', document.getElementById('ob-features').value.trim());
            fd.append('color_preferences', document.getElementById('ob-colors').value.trim());

            const res  = await fetch('/api/client_project', { method: 'POST', body: fd });
            const json = await res.json();

            if (json.success) {
                closeOnboarding();
                // Petit flash de confirmation
                const alerts = document.getElementById('alerts-container');
                if (alerts) {
                    alerts.innerHTML = `<div style="background:rgba(16,185,129,.12);border:1px solid rgba(16,185,129,.3);color:#6ee7b7;border-radius:10px;padding:12px 16px;font-size:14px;font-weight:500;margin-bottom:16px;">
                        Votre demande de projet a bien été transmise à l'équipe CodeBzh ! Nous vous répondrons sous 24h.
                    </div>`;
                }
            } else {
                showError(err2, json.message || 'Une erreur est survenue.');
                btn.disabled = false; btn.textContent = 'Envoyer mon brief à l\'équipe →';
            }
        } catch {
            showError(err2, 'Erreur réseau. Veuillez réessayer.');
            btn.disabled = false; btn.textContent = 'Envoyer mon brief à l\'équipe →';
        }
    });

    /* Passer l'étape 2 */
    document.getElementById('ob-skip-2')?.addEventListener('click', async () => {
        try {
            const fd = new FormData();
            fd.append('csrf_token', CSRF);
            fd.append('action', 'skip_brief');
            await fetch('/api/onboarding', { method: 'POST', body: fd });
        } catch {}
        closeOnboarding();
    });

    /* Si déjà à l'étape 2 dès le chargement */
    if (step === 2) {
        panel1.style.display = 'none';
        panel2.style.display = '';
        panel2.classList.remove('hide-right');
    }
})();
</script>
<?php endif; ?>
</body>
</html>
