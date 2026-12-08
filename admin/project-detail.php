<?php
/**
 * CodeBzh — Détail / édition d'un projet (admin)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireRole(['developer', 'marketing'], '/admin/login');

$user      = currentUser();
$initials  = getInitials($user['prenom'], $user['nom']);
$pdo       = db();
$projectId = (int)($_GET['id'] ?? 0);

if ($projectId <= 0) {
    header('Location: /admin/projects');
    exit;
}

$projStmt = $pdo->prepare("
    SELECT p.*, u.prenom AS client_prenom, u.nom AS client_nom, u.email AS client_email
    FROM projects p
    INNER JOIN users u ON p.client_id = u.id
    WHERE p.id = ?
");
$projStmt->execute([$projectId]);
$project = $projStmt->fetch();

if (!$project) {
    header('Location: /admin/projects');
    exit;
}

$success = '';
$error   = '';

// ── Promouvoir en réalisation ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'promote_portfolio') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token CSRF invalide.';
    } else {
        try {
            // Vérifier si ce projet est déjà dans portfolio_projects
            $chkStmt = $pdo->prepare("SELECT id FROM portfolio_projects WHERE nom = ? LIMIT 1");
            $chkStmt->execute([$project['nom']]);
            $existing = $chkStmt->fetch();

            if ($existing) {
                $success = '✓ Ce projet est déjà dans les réalisations.';
            } else {
                $link = !empty($project['delivered_url']) ? $project['delivered_url'] : (!empty($project['domain']) ? 'https://'.$project['domain'] : '#');
                $stmt = $pdo->prepare("
                    INSERT INTO portfolio_projects (nom, description, link, display_order, is_active)
                    VALUES (?, ?, ?, (SELECT COALESCE(MAX(p2.display_order),0)+1 FROM portfolio_projects p2), 1)
                ");
                $stmt->execute([
                    $project['nom'],
                    $project['description'] ?? '',
                    $link,
                ]);
                $success = '🎉 Projet ajouté aux réalisations ! Vous pouvez ajouter une image dans <a href="/admin/portfolio">Portfolio</a>.';
            }
        } catch (PDOException $e) {
            $error = 'Erreur : ' . htmlspecialchars($e->getMessage());
        }
    }
}

// ── Suppression du projet ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_project') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token CSRF invalide.';
    } else {
        try {
            $pdo->prepare("DELETE FROM projects WHERE id = ?")->execute([$projectId]);
            header('Location: /admin/projects?deleted=1');
            exit;
        } catch (PDOException $e) {
            $error = 'Erreur lors de la suppression : ' . htmlspecialchars($e->getMessage());
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_project') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token CSRF invalide.';
    } else {
        $allowedTypes    = ['site-vitrine', 'site-backoffice', 'refonte', 'maintenance', 'autre'];
        $allowedStatuses = ['devis', 'devis_envoye', 'valide', 'en_cours', 'recette', 'livre'];

        $type   = in_array($_POST['type']   ?? '', $allowedTypes,    true) ? $_POST['type']   : $project['type'];
        $status = in_array($_POST['status'] ?? '', $allowedStatuses, true) ? $_POST['status'] : $project['status'];

        $stmt = $pdo->prepare("
            UPDATE projects SET
                nom=?, type=?, status=?, has_images=?, domain=?, description=?,
                target_audience=?, competitors=?, color_preferences=?,
                reference_sites=?, specific_features=?, budget=?,
                start_date=?, end_date=?, delivered_url=?, notes_admin=?
            WHERE id=?
        ");
        $stmt->execute([
            trim($_POST['nom']              ?? $project['nom']),
            $type, $status,
            (int)(bool)($_POST['has_images']     ?? 0),
            trim($_POST['domain']            ?? '') ?: null,
            trim($_POST['description']       ?? '') ?: null,
            trim($_POST['target_audience']   ?? '') ?: null,
            trim($_POST['competitors']       ?? '') ?: null,
            trim($_POST['color_preferences'] ?? '') ?: null,
            trim($_POST['reference_sites']   ?? '') ?: null,
            trim($_POST['specific_features'] ?? '') ?: null,
            !empty($_POST['budget'])  ? (float)$_POST['budget'] : null,
            !empty($_POST['start_date']) ? $_POST['start_date'] : null,
            !empty($_POST['end_date'])   ? $_POST['end_date']   : null,
            trim($_POST['delivered_url']     ?? '') ?: null,
            trim($_POST['notes_admin']       ?? '') ?: null,
            $projectId,
        ]);
        $success = 'Projet mis à jour.';
        $projStmt->execute([$projectId]);
        $project = $projStmt->fetch();
    }
}

$csrfToken = csrfToken();
$adminInit = getInitials($user['prenom'], $user['nom']);
$conv      = getConversationForClient((int)$project['client_id']);

// Pièces jointes du projet (table créée via init.sql — non-fatal si absente)
$attachments = [];
try {
    $attStmt = $pdo->prepare("
        SELECT pa.id, pa.original_name, pa.mime_type, pa.file_size, pa.label,
               pa.created_at, pa.uploaded_by,
               u.prenom, u.nom, u.role AS uploader_role
        FROM project_attachments pa
        INNER JOIN users u ON pa.uploaded_by = u.id
        WHERE pa.project_id = ?
        ORDER BY pa.created_at DESC
    ");
    $attStmt->execute([$projectId]);
    $attachments = $attStmt->fetchAll();
} catch (PDOException) {
    // Table project_attachments absente (migration non jouée) → ignorer
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?= sanitize($project['nom']) ?> — Admin CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/admin/assets/admin.css" />
</head>
<body>
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-logo"><a href="/admin/dashboard"><span class="logo-mark">CodeBzh</span></a><div class="admin-tag">Administration</div></div>
    <div class="sidebar-user"><div class="av"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($adminInit) ?><?php endif; ?></div><div><div class="su-name"><?= sanitize($user['prenom'] . ' ' . $user['nom']) ?></div><div class="su-role"><?= $user['role'] === 'developer' ? 'Développeur' : 'Marketing' ?></div></div></div>
    <nav class="sidebar-nav">
        <div class="nav-section-title">Principal</div>
        <a href="/admin/dashboard"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>Tableau de bord</a>
        <a href="/admin/clients"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Clients</a>
        <a href="/admin/projects" class="active"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>Projets</a>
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
    <div class="topbar-breadcrumb"><a href="/admin/projects" style="color:var(--c-muted);text-decoration:none;">Projets</a> <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg> <strong><?= sanitize($project['nom']) ?></strong></div>
    <div class="topbar-actions">
        <?php if ($project['status'] === 'livre'): ?>
            <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                <input type="hidden" name="action" value="promote_portfolio" />
                <button type="submit" class="btn btn-sm btn-primary" title="Ajouter aux réalisations publiques du site">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="width:14px;height:14px;vertical-align:middle;margin-right:4px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/></svg>
                    Ajouter aux réalisations
                </button>
            </form>
        <?php endif; ?>
        <?php if ($conv): ?>
            <a href="/admin/messages?conv=<?= $conv['id'] ?>" class="btn btn-sm btn-secondary">Conversation client</a>
        <?php endif; ?>
        <button type="button" onclick="document.getElementById('modal-delete').style.display='flex'"
            class="btn btn-sm" style="background:transparent;border:1.5px solid rgba(225,29,72,.4);color:#fda4af;">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="14" height="14"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            Supprimer
        </button>
        <div class="topbar-notif"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg><span class="notif-dot" id="notif-dot" style="display:none;"></span></div>
        <div class="topbar-avatar"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($adminInit) ?><?php endif; ?></div>
    </div>
</header>

<main class="admin-content">
    <div class="content-inner">
        <?php if ($success): ?><div class="alert alert-success"><?= sanitize($success) ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="alert alert-error"><?= sanitize($error) ?></div><?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
            <input type="hidden" name="action" value="update_project" />

            <div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;align-items:start;">

                <!-- Colonne gauche : détails projet + brief -->
                <div style="display:flex;flex-direction:column;gap:16px;">

                    <div class="card">
                        <div class="card-header"><div class="card-title">Informations générales</div></div>
                        <div class="form-group">
                            <label class="form-label">Nom du projet *</label>
                            <input type="text" name="nom" class="form-input" required value="<?= sanitize($project['nom']) ?>" />
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Type</label>
                                <select name="type" class="form-select">
                                    <?php foreach (['site-vitrine','site-backoffice','refonte','maintenance','autre'] as $t): ?>
                                        <option value="<?= $t ?>" <?= $project['type'] === $t ? 'selected' : '' ?>><?= ucfirst(str_replace('-', ' ', $t)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Statut</label>
                                <select name="status" class="form-select">
                                    <?php foreach (['devis','devis_envoye','valide','en_cours','recette','livre'] as $s): ?>
                                        <option value="<?= $s ?>" <?= $project['status'] === $s ? 'selected' : '' ?>><?= getStatusLabel($s) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Budget (€)</label>
                                <input type="number" name="budget" class="form-input" min="0" step="0.01" value="<?= $project['budget'] ?: '' ?>" />
                            </div>
                            <div class="form-group">
                                <label class="form-label">A des images ?</label>
                                <select name="has_images" class="form-select">
                                    <option value="1" <?= $project['has_images'] ? 'selected' : '' ?>>Oui</option>
                                    <option value="0" <?= !$project['has_images'] ? 'selected' : '' ?>>Non</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Date de début</label>
                                <input type="date" name="start_date" class="form-input" value="<?= $project['start_date'] ?: '' ?>" />
                            </div>
                            <div class="form-group">
                                <label class="form-label">Date de livraison prévue</label>
                                <input type="date" name="end_date" class="form-input" value="<?= $project['end_date'] ?: '' ?>" />
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">URL livrée</label>
                            <input type="url" name="delivered_url" class="form-input" value="<?= sanitize($project['delivered_url'] ?? '') ?>" placeholder="https://client.fr" />
                        </div>
                        <div class="form-group">
                            <label class="form-label">Domaine souhaité</label>
                            <input type="text" name="domain" class="form-input" value="<?= sanitize($project['domain'] ?? '') ?>" />
                        </div>
                        <div class="form-group">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-textarea"><?= sanitize($project['description'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><div class="card-title">Brief client</div></div>
                        <div class="form-group"><label class="form-label">Public cible</label><textarea name="target_audience" class="form-textarea" rows="2"><?= sanitize($project['target_audience'] ?? '') ?></textarea></div>
                        <div class="form-group"><label class="form-label">Concurrents / Sites à ne pas copier</label><textarea name="competitors" class="form-textarea" rows="2"><?= sanitize($project['competitors'] ?? '') ?></textarea></div>
                        <div class="form-group"><label class="form-label">Préférences couleurs</label><textarea name="color_preferences" class="form-textarea" rows="2"><?= sanitize($project['color_preferences'] ?? '') ?></textarea></div>
                        <div class="form-group"><label class="form-label">Sites de référence</label><textarea name="reference_sites" class="form-textarea" rows="2"><?= sanitize($project['reference_sites'] ?? '') ?></textarea></div>
                        <div class="form-group"><label class="form-label">Fonctionnalités spécifiques</label><textarea name="specific_features" class="form-textarea" rows="2"><?= sanitize($project['specific_features'] ?? '') ?></textarea></div>
                    </div>

                    <div class="card">
                        <div class="card-header"><div class="card-title">Notes internes (admin uniquement)</div></div>
                        <div class="form-group" style="margin-bottom:0;"><textarea name="notes_admin" class="form-textarea" rows="4" placeholder="Informations techniques, historique, observations…"><?= sanitize($project['notes_admin'] ?? '') ?></textarea></div>
                    </div>

                </div>

                <!-- Colonne droite : client + actions -->
                <div style="display:flex;flex-direction:column;gap:16px;">
                    <div class="card">
                        <div class="card-title">Client</div>
                        <a href="/admin/client-detail?id=<?= $project['client_id'] ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit;padding:8px;border-radius:8px;background:var(--c-light);margin-top:8px;">
                            <?php $ci = getInitials($project['client_prenom'], $project['client_nom']); ?>
                            <div style="width:36px;height:36px;border-radius:50%;background:var(--c-purple);color:#fff;font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?= sanitize($ci) ?></div>
                            <div>
                                <div style="font-weight:600;font-size:13px;"><?= sanitize($project['client_prenom'] . ' ' . $project['client_nom']) ?></div>
                                <div style="font-size:11px;color:var(--c-muted);"><?= sanitize($project['client_email']) ?></div>
                            </div>
                        </a>
                    </div>

                    <div class="card">
                        <div class="card-title">Statut actuel</div>
                        <div style="margin-top:10px;">
                            <span class="pill <?= getStatusColor($project['status']) ?>" style="font-size:14px;padding:6px 14px;"><?= getStatusLabel($project['status']) ?></span>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Enregistrer les modifications
                    </button>

                    <?php if ($conv): ?>
                        <a href="/admin/messages?conv=<?= $conv['id'] ?>" class="btn btn-secondary" style="width:100%;justify-content:center;">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="15" height="15"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                            Conversation client
                        </a>
                    <?php endif; ?>

                    <!-- ── Pièces jointes ── -->
                    <div class="card" id="attachments-card">
                        <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                            <div class="card-title" style="margin:0;">Pièces jointes</div>
                            <label for="admin-attach-input" style="display:inline-flex;align-items:center;gap:5px;padding:5px 10px;background:var(--c-light);border:1.5px solid var(--c-border);border-radius:7px;font-size:12px;font-weight:600;color:var(--c-text);cursor:pointer;transition:all .15s;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                Ajouter
                            </label>
                            <input type="file" id="admin-attach-input" style="display:none;" multiple />
                        </div>

                        <!-- Sélecteur de catégorie -->
                        <div style="display:flex;align-items:center;gap:8px;margin:10px 0 8px;">
                            <span style="font-size:12px;color:var(--c-muted);">Catégorie :</span>
                            <select id="admin-attach-label" style="font-size:12px;padding:4px 8px;border:1.5px solid var(--c-border);border-radius:6px;background:var(--c-light);color:var(--c-text);outline:none;flex:1;">
                                <option value="autre">Autre</option>
                                <option value="logo">Logo</option>
                                <option value="charte">Charte graphique</option>
                                <option value="maquette">Maquette</option>
                            </select>
                        </div>

                        <!-- Progression -->
                        <div id="admin-attach-progress" style="display:none;font-size:12px;color:var(--c-muted);padding:6px 0;display:none;align-items:center;gap:8px;">
                            <span style="width:14px;height:14px;border:2px solid var(--c-border);border-top-color:var(--c-purple);border-radius:50%;display:inline-block;animation:spin .7s linear infinite;flex-shrink:0;"></span>
                            Envoi en cours…
                        </div>

                        <!-- Liste des fichiers -->
                        <div id="admin-attach-list">
                            <?php if (empty($attachments)): ?>
                                <p style="font-size:13px;color:var(--c-muted);text-align:center;padding:16px 0;">Aucune pièce jointe.</p>
                            <?php else: ?>
                                <?php
                                $labelNames = ['charte' => 'Charte', 'logo' => 'Logo', 'maquette' => 'Maquette', 'autre' => 'Autre'];
                                foreach ($attachments as $att):
                                    $isClient = $att['uploader_role'] === 'client';
                                ?>
                                <div class="attach-row" data-id="<?= (int)$att['id'] ?>" style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--c-border);border-radius:8px;margin-bottom:6px;background:var(--c-light);">
                                    <div style="font-size:18px;flex-shrink:0;"><?= $att['mime_type'] === 'application/pdf' ? '📄' : (str_starts_with($att['mime_type'], 'image/') ? '🖼️' : '📎') ?></div>
                                    <div style="flex:1;min-width:0;">
                                        <div style="font-size:13px;font-weight:600;color:var(--c-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?= sanitize($att['original_name']) ?>"><?= sanitize($att['original_name']) ?></div>
                                        <div style="font-size:11px;color:var(--c-muted);">
                                            <?= formatFileSize((int)$att['file_size']) ?>
                                            · <?= sanitize($att['prenom'] . ' ' . $att['nom']) ?>
                                            <?php if ($isClient): ?><span style="color:var(--c-purple);font-weight:600;">(client)</span><?php endif; ?>
                                            · <?= formatDate($att['created_at'], 'd/m/Y H:i') ?>
                                        </div>
                                    </div>
                                    <span style="font-size:10px;font-weight:700;padding:2px 7px;border-radius:10px;background:#ede9fe;color:#6d28d9;white-space:nowrap;flex-shrink:0;">
                                        <?= sanitize($labelNames[$att['label']] ?? $att['label']) ?>
                                    </span>
                                    <a href="/api/project_attachments?action=download&id=<?= (int)$att['id'] ?>"
                                       class="btn btn-sm btn-ghost btn-icon" title="Télécharger" style="flex-shrink:0;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-ghost btn-icon btn-del-attach" data-id="<?= (int)$att['id'] ?>" title="Supprimer" style="flex-shrink:0;color:#e11d48;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>

            </div>
        </form>

        <!-- Modale de confirmation suppression -->
        <div id="modal-delete" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:1000;align-items:center;justify-content:center;backdrop-filter:blur(4px);">
            <div style="background:#13102a;border:1px solid rgba(225,29,72,.3);border-radius:16px;padding:2rem;max-width:420px;width:90%;text-align:center;">
                <div style="width:52px;height:52px;border-radius:50%;background:rgba(225,29,72,.15);display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="#f87171" width="24" height="24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </div>
                <h3 style="font-size:1.1rem;font-weight:700;color:#fff;margin-bottom:.5rem;">Supprimer ce projet ?</h3>
                <p style="font-size:14px;color:var(--c-muted);margin-bottom:1.5rem;">
                    Le projet <strong style="color:#fff;"><?= sanitize($project['nom']) ?></strong> sera définitivement supprimé.<br>Cette action est irréversible.
                </p>
                <div style="display:flex;gap:10px;justify-content:center;">
                    <button type="button" onclick="document.getElementById('modal-delete').style.display='none'"
                        class="btn btn-secondary">Annuler</button>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                        <input type="hidden" name="action" value="delete_project" />
                        <button type="submit" class="btn" style="background:#dc2626;color:#fff;border:none;">
                            Oui, supprimer
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<script src="/admin/assets/admin.js"></script>
<style>
@keyframes spin { to { transform: rotate(360deg); } }
</style>
<script>
/* ════════════════════════════════════════════════════════════
   PIÈCES JOINTES — Admin
════════════════════════════════════════════════════════════ */
const ADMIN_CSRF   = <?= json_encode($csrfToken) ?>;
const ADMIN_PID    = <?= json_encode($projectId) ?>;

const labelNames = { charte: 'Charte', logo: 'Logo', maquette: 'Maquette', autre: 'Autre' };

function escH(s) {
    return String(s)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function fmtSz(b) {
    b = parseInt(b,10);
    if (b < 1024)    return b + ' o';
    if (b < 1048576) return (b/1024).toFixed(1) + ' Ko';
    return (b/1048576).toFixed(1) + ' Mo';
}
function fileIco(mime) {
    if (!mime) return '📎';
    if (mime.startsWith('image/')) return '🖼️';
    if (mime === 'application/pdf') return '📄';
    if (mime.includes('word') || mime.includes('document')) return '📝';
    if (mime.includes('excel') || mime.includes('spreadsheet') || mime === 'text/csv') return '📊';
    if (mime.includes('zip') || mime.includes('rar') || mime.includes('7z')) return '🗜️';
    return '📎';
}

function attachRowHTML(a) {
    const isClient = a.uploader_role === 'client';
    const date = a.created_at ? a.created_at.replace('T',' ').substring(0,16) : '';
    return `
    <div class="attach-row" data-id="${a.id}" style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--c-border);border-radius:8px;margin-bottom:6px;background:var(--c-light);">
        <div style="font-size:18px;flex-shrink:0;">${fileIco(a.mime_type)}</div>
        <div style="flex:1;min-width:0;">
            <div style="font-size:13px;font-weight:600;color:var(--c-text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="${escH(a.original_name)}">${escH(a.original_name)}</div>
            <div style="font-size:11px;color:var(--c-muted);">
                ${fmtSz(a.file_size)}
                · ${escH(a.prenom)} ${escH(a.nom)}
                ${isClient ? '<span style="color:var(--c-purple);font-weight:600;">(client)</span>' : ''}
                · ${escH(date)}
            </div>
        </div>
        <span style="font-size:10px;font-weight:700;padding:2px 7px;border-radius:10px;background:#ede9fe;color:#6d28d9;white-space:nowrap;flex-shrink:0;">
            ${escH(labelNames[a.label] || a.label)}
        </span>
        <a href="/api/project_attachments?action=download&id=${a.id}"
           class="btn btn-sm btn-ghost btn-icon" title="Télécharger" style="flex-shrink:0;">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
        </a>
        <button type="button" class="btn btn-sm btn-ghost btn-icon btn-del-attach" data-id="${a.id}" title="Supprimer" style="flex-shrink:0;color:#e11d48;">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </button>
    </div>`;
}

function bindDeleteButtons() {
    document.querySelectorAll('#admin-attach-list .btn-del-attach').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('Supprimer ce fichier définitivement ?')) return;
            const id  = parseInt(btn.dataset.id, 10);
            const row = btn.closest('.attach-row');
            if (row) row.style.opacity = '0.4';

            try {
                const fd = new FormData();
                fd.append('csrf_token', ADMIN_CSRF);
                fd.append('action',     'delete');
                fd.append('id',         id);

                const res  = await fetch('/api/project_attachments', { method: 'POST', body: fd });
                const json = await res.json();

                if (json.success) {
                    if (row) row.remove();
                    const listEl = document.getElementById('admin-attach-list');
                    if (listEl && !listEl.querySelector('.attach-row')) {
                        listEl.innerHTML = '<p style="font-size:13px;color:var(--c-muted);text-align:center;padding:16px 0;">Aucune pièce jointe.</p>';
                    }
                } else {
                    alert(json.message || 'Impossible de supprimer.');
                    if (row) row.style.opacity = '1';
                }
            } catch {
                alert('Erreur réseau.');
                if (row) row.style.opacity = '1';
            }
        });
    });
}

// Bind les boutons déjà présents (rendu PHP)
bindDeleteButtons();

// ── Upload ──────────────────────────────────────────────────
document.getElementById('admin-attach-input')?.addEventListener('change', async function () {
    const files    = Array.from(this.files);
    if (!files.length) return;

    const progress = document.getElementById('admin-attach-progress');
    const labelSel = document.getElementById('admin-attach-label');
    const label    = labelSel ? labelSel.value : 'autre';
    const listEl   = document.getElementById('admin-attach-list');

    if (progress) { progress.style.display = 'flex'; }

    const errors = [];

    for (const file of files) {
        const fd = new FormData();
        fd.append('csrf_token',  ADMIN_CSRF);
        fd.append('project_id',  ADMIN_PID);
        fd.append('label',       label);
        fd.append('file',        file);

        try {
            const res  = await fetch('/api/project_attachments', { method: 'POST', body: fd });
            const json = await res.json();

            if (json.success) {
                // Retirer le message "Aucune pièce jointe" si présent
                const empty = listEl?.querySelector('p');
                if (empty && !listEl.querySelector('.attach-row')) empty.remove();

                // Insérer la nouvelle ligne en haut
                if (listEl) {
                    listEl.insertAdjacentHTML('afterbegin', attachRowHTML(json.attachment));
                    bindDeleteButtons();
                }
            } else {
                errors.push(`${file.name} : ${json.message}`);
            }
        } catch {
            errors.push(`${file.name} : Erreur réseau`);
        }
    }

    if (progress) progress.style.display = 'none';
    this.value = '';

    if (errors.length) alert('Erreurs :\n' + errors.join('\n'));
});
</script>
</body>
</html>
