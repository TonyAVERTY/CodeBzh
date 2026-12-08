<?php
/**
 * CodeBzh — Fiche client détaillée (admin)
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
$clientId = (int)($_GET['id'] ?? 0);

if ($clientId <= 0) {
    header('Location: /admin/clients');
    exit;
}

// Récupérer le client
$clientStmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'client'");
$clientStmt->execute([$clientId]);
$client = $clientStmt->fetch();

if (!$client) {
    header('Location: /admin/clients');
    exit;
}

$success = '';
$error   = '';

// Traitement formulaires
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token CSRF invalide.';
    } elseif ($_POST['action'] === 'update_client') {
        $fields  = [];
        $params  = [];
        $editableFields = ['prenom', 'nom', 'phone', 'company'];
        foreach ($editableFields as $f) {
            $fields[] = "{$f} = ?";
            $params[] = trim($_POST[$f] ?? '') ?: null;
        }
        if (isset($_POST['email'])) {
            $newEmail = trim($_POST['email']);
            if (filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $chk->execute([$newEmail, $clientId]);
                if (!$chk->fetch()) {
                    $fields[] = 'email = ?';
                    $params[] = $newEmail;
                }
            }
        }
        if (isset($_POST['is_active'])) {
            $fields[] = 'is_active = ?';
            $params[] = (int)(bool)$_POST['is_active'];
        }
        $params[] = $clientId;
        $stmt = $pdo->prepare("UPDATE users SET " . implode(', ', $fields) . " WHERE id = ?");
        $stmt->execute($params);
        $success = 'Informations client mises à jour.';

        $clientStmt->execute([$clientId]);
        $client = $clientStmt->fetch();
    } elseif ($_POST['action'] === 'remove_avatar') {
        if (!empty($client['avatar'])) {
            $old = dirname(__DIR__) . '/uploads/avatars/' . basename($client['avatar']);
            if (file_exists($old)) @unlink($old);
        }
        $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = ?")->execute([$clientId]);
        $success = 'Photo de profil supprimée.';
        $clientStmt->execute([$clientId]);
        $client = $clientStmt->fetch();

    } elseif ($_POST['action'] === 'update_project_status') {
        $projectId = (int)($_POST['project_id'] ?? 0);
        $status    = $_POST['status'] ?? '';
        $allowed   = ['devis', 'valide', 'en_cours', 'recette', 'livre'];
        if ($projectId > 0 && in_array($status, $allowed, true)) {
            $stmt = $pdo->prepare("UPDATE projects SET status = ? WHERE id = ? AND client_id = ?");
            $stmt->execute([$status, $projectId, $clientId]);
            $success = 'Statut du projet mis à jour.';
        }
    }
}

// Récupérer les projets
$projectsStmt = $pdo->prepare("SELECT * FROM projects WHERE client_id = ? ORDER BY created_at DESC");
$projectsStmt->execute([$clientId]);
$projects = $projectsStmt->fetchAll();

// Conversations
$conv = getConversationForClient($clientId);

// Finances
$financesStmt = $pdo->prepare("SELECT * FROM finances WHERE client_id = ? ORDER BY created_at DESC LIMIT 10");
$financesStmt->execute([$clientId]);
$finances = $financesStmt->fetchAll();

// Messages récents
$recentMsgsStmt = $pdo->prepare("
    SELECT m.*, u.prenom AS sender_prenom, u.nom AS sender_nom
    FROM messages m
    INNER JOIN conversations c ON m.conversation_id = c.id
    INNER JOIN users u ON m.sender_id = u.id
    WHERE c.client_id = ?
    ORDER BY m.created_at DESC LIMIT 5
");
$recentMsgsStmt->execute([$clientId]);
$recentMsgs = array_reverse($recentMsgsStmt->fetchAll());

$csrfToken  = csrfToken();
$clientInit = getInitials($client['prenom'], $client['nom']);
$adminInit  = getInitials($user['prenom'], $user['nom']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= sanitize($client['prenom'] . ' ' . $client['nom']) ?> — Admin CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/admin/assets/admin.css" />
</head>
<body>
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-logo"><a href="/admin/dashboard"><span class="logo-mark">CodeBzh</span></a><div class="admin-tag">Administration</div></div>
    <div class="sidebar-user"><div class="av"><?= sanitize($adminInit) ?></div><div><div class="su-name"><?= sanitize($user['prenom'] . ' ' . $user['nom']) ?></div><div class="su-role"><?= $user['role'] === 'developer' ? 'Développeur' : 'Marketing' ?></div></div></div>
    <nav class="sidebar-nav">
        <div class="nav-section-title">Principal</div>
        <a href="/admin/dashboard"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>Tableau de bord</a>
        <a href="/admin/clients" class="active"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Clients</a>
        <a href="/admin/projects"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>Projets</a>
        <a href="/admin/messages"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>Messages<span class="nav-badge" id="nav-msg-badge" style="display:none">0</span></a>
        <?php if ($user['role'] === 'developer'): ?><a href="/admin/finance"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Finances</a><?php endif; ?>
        <a href="/admin/portfolio"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>Portfolio</a>
        <div class="nav-section-title">Compte</div>
        <a href="/admin/settings"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Paramètres</a>
    </nav>
    <div class="sidebar-footer"><a href="/admin/logout"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>Déconnexion</a></div>
</aside>

<header class="admin-topbar">
    <button class="btn-hamburger" id="btn-menu"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    <div class="topbar-breadcrumb"><a href="/admin/clients" style="color:var(--c-muted);text-decoration:none;">Clients</a> <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg> <strong><?= sanitize($client['prenom'] . ' ' . $client['nom']) ?></strong></div>
    <div class="topbar-actions"><div class="topbar-notif"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg><span class="notif-dot" id="notif-dot" style="display:none;"></span></div><div class="topbar-avatar"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($adminInit) ?><?php endif; ?></div></div>
</header>

<main class="admin-content">
    <div class="content-inner">
        <?php if ($success): ?><div class="alert alert-success"><?= sanitize($success) ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="alert alert-error"><?= sanitize($error) ?></div><?php endif; ?>

        <!-- En-tête client -->
        <div class="card" style="margin-bottom:20px;">
            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                <div style="position:relative;flex-shrink:0;">
                    <div style="width:56px;height:56px;border-radius:50%;background:var(--c-purple);color:#fff;font-size:18px;font-weight:700;display:flex;align-items:center;justify-content:center;overflow:hidden;">
                        <?php if (!empty($client['avatar'])): ?>
                            <img src="<?= sanitize($client['avatar']) ?>" alt="Avatar" style="width:100%;height:100%;object-fit:cover;" />
                        <?php else: ?>
                            <?= sanitize($clientInit) ?>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($client['avatar'])): ?>
                        <form method="POST" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .15s;" onmouseenter="this.style.opacity=1" onmouseleave="this.style.opacity=0">
                            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                            <input type="hidden" name="action" value="remove_avatar" />
                            <button type="submit" title="Supprimer la photo"
                                style="width:56px;height:56px;border-radius:50%;background:rgba(0,0,0,.55);border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;color:#fff;"
                                onclick="return confirm('Supprimer la photo de profil de ce client ?')">
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
                <div style="flex:1;">
                    <h2 style="font-size:20px;font-weight:800;"><?= sanitize($client['prenom'] . ' ' . $client['nom']) ?></h2>
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:4px;font-size:13px;color:var(--c-muted);">
                        <span><?= sanitize($client['email']) ?></span>
                        <?php if ($client['phone']): ?><span><?= sanitize($client['phone']) ?></span><?php endif; ?>
                        <?php if ($client['company']): ?><span><?= sanitize($client['company']) ?></span><?php endif; ?>
                        <span>Inscrit le <?= formatDate($client['created_at']) ?></span>
                    </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <span class="pill <?= $client['is_active'] ? 'status-green' : 'status-red' ?>"><?= $client['is_active'] ? 'Actif' : 'Inactif' ?></span>
                    <?php if (!empty($client['avatar'])): ?>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                            <input type="hidden" name="action" value="remove_avatar" />
                            <button type="submit" class="btn btn-sm" onclick="return confirm('Supprimer la photo de profil de ce client ?')"
                                style="background:rgba(225,29,72,.1);color:#e11d48;border:1px solid rgba(225,29,72,.25);">
                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                Retirer la photo
                            </button>
                        </form>
                    <?php endif; ?>
                    <a href="/admin/messages" class="btn btn-secondary btn-sm">Envoyer un message</a>
                </div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">

            <!-- Modifier les infos client -->
            <div class="card">
                <div class="card-header"><div class="card-title">Informations personnelles</div></div>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                    <input type="hidden" name="action" value="update_client" />
                    <div class="form-row">
                        <div class="form-group"><label class="form-label">Prénom</label><input type="text" name="prenom" class="form-input" value="<?= sanitize($client['prenom']) ?>" required /></div>
                        <div class="form-group"><label class="form-label">Nom</label><input type="text" name="nom" class="form-input" value="<?= sanitize($client['nom']) ?>" required /></div>
                    </div>
                    <div class="form-group"><label class="form-label">E-mail</label><input type="email" name="email" class="form-input" value="<?= sanitize($client['email']) ?>" /></div>
                    <div class="form-row">
                        <div class="form-group"><label class="form-label">Téléphone</label><input type="tel" name="phone" class="form-input" value="<?= sanitize($client['phone'] ?? '') ?>" /></div>
                        <div class="form-group"><label class="form-label">Entreprise</label><input type="text" name="company" class="form-input" value="<?= sanitize($client['company'] ?? '') ?>" /></div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Statut du compte</label>
                        <select name="is_active" class="form-select">
                            <option value="1" <?= $client['is_active'] ? 'selected' : '' ?>>Actif</option>
                            <option value="0" <?= !$client['is_active'] ? 'selected' : '' ?>>Inactif</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                </form>
            </div>

            <!-- Projets du client -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Projets</div>
                    <a href="/admin/projects" class="btn btn-sm btn-secondary">+ Nouveau projet</a>
                </div>
                <?php if (!empty($projects)): ?>
                    <?php foreach ($projects as $proj): ?>
                        <div style="padding:12px;background:var(--c-light);border-radius:10px;margin-bottom:10px;">
                            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                                <div>
                                    <div style="font-weight:700;font-size:14px;"><?= sanitize($proj['nom']) ?></div>
                                    <div style="font-size:12px;color:var(--c-muted);margin:3px 0;"><?= sanitize(ucfirst(str_replace('-', ' ', $proj['type']))) ?></div>
                                </div>
                                <form method="POST" style="display:flex;align-items:center;gap:6px;">
                                    <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                                    <input type="hidden" name="action" value="update_project_status" />
                                    <input type="hidden" name="project_id" value="<?= $proj['id'] ?>" />
                                    <select name="status" class="form-select" style="padding:4px 8px;font-size:12px;height:auto;" onchange="this.form.submit()">
                                        <?php foreach (['devis', 'valide', 'en_cours', 'recette', 'livre'] as $s): ?>
                                            <option value="<?= $s ?>" <?= $proj['status'] === $s ? 'selected' : '' ?>><?= getStatusLabel($s) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            </div>
                            <div style="margin-top:8px;display:flex;gap:6px;">
                                <a href="/admin/project-detail?id=<?= $proj['id'] ?>" class="btn btn-sm btn-secondary">Modifier</a>
                                <?php if ($proj['delivered_url']): ?>
                                    <a href="<?= sanitize($proj['delivered_url']) ?>" target="_blank" class="btn btn-sm btn-secondary">Voir le site</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color:var(--c-muted);font-size:13px;">Aucun projet.</p>
                <?php endif; ?>
            </div>

            <!-- Messages récents -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Messages récents</div>
                    <a href="/admin/messages" class="btn btn-sm btn-secondary">Voir tout</a>
                </div>
                <?php if (!empty($recentMsgs)): ?>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <?php foreach ($recentMsgs as $msg):
                            $isMine  = $msg['sender_id'] !== $clientId;
                            $msgInit = getInitials($msg['sender_prenom'], $msg['sender_nom']);
                        ?>
                            <div style="display:flex;gap:8px;align-items:flex-start;">
                                <div style="width:28px;height:28px;border-radius:50%;background:<?= $isMine ? 'var(--c-dark)' : '#6366f1' ?>;color:#fff;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?= sanitize($msgInit) ?></div>
                                <div style="flex:1;min-width:0;">
                                    <div style="font-size:12px;font-weight:600;"><?= sanitize($msg['sender_prenom']) ?> <?= $isMine ? '(vous)' : '' ?></div>
                                    <div style="font-size:12px;color:var(--c-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= sanitize(mb_substr($msg['content'] !== '[fichier joint]' ? $msg['content'] : '📎 Fichier', 0, 60)) ?></div>
                                </div>
                                <div style="font-size:10px;color:var(--c-muted);flex-shrink:0;"><?= timeAgo($msg['created_at']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:var(--c-muted);font-size:13px;">Aucun message.</p>
                <?php endif; ?>
            </div>

            <!-- Finances -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Historique financier</div>
                    <?php if ($user['role'] === 'developer'): ?><a href="/admin/finance" class="btn btn-sm btn-secondary">Gérer</a><?php endif; ?>
                </div>
                <?php if (!empty($finances)): ?>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>Réf.</th><th>Type</th><th>Montant</th><th>Statut</th><th>Date</th></tr></thead>
                            <tbody>
                                <?php foreach ($finances as $fin): ?>
                                    <tr>
                                        <td style="font-size:12px;"><?= sanitize($fin['reference'] ?: '—') ?></td>
                                        <td><?= sanitize(ucfirst($fin['type'])) ?></td>
                                        <td style="font-weight:700;"><?= formatMontant((float)$fin['montant']) ?></td>
                                        <td><span class="pill <?= getStatusColor($fin['status']) ?>"><?= getStatusLabel($fin['status']) ?></span></td>
                                        <td style="font-size:12px;"><?= formatDate($fin['created_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="color:var(--c-muted);font-size:13px;">Aucune entrée financière.</p>
                <?php endif; ?>
            </div>

        </div>
    </div>
</main>

<script src="/admin/assets/admin.js"></script>
</body>
</html>
