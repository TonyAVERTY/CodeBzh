<?php
/**
 * CodeBzh — Projets (kanban + liste) — admin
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
$success  = isset($_GET['deleted']) ? 'Projet supprimé avec succès.' : '';
$error    = '';

// Créer un projet via modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_project') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token CSRF invalide.';
    } else {
        $clientId = (int)($_POST['client_id'] ?? 0);
        $nom      = trim($_POST['nom']  ?? '');
        $type     = trim($_POST['type'] ?? '');
        $allowedTypes = ['site-vitrine', 'site-backoffice', 'refonte', 'maintenance', 'autre'];

        if ($clientId <= 0 || empty($nom) || !in_array($type, $allowedTypes, true)) {
            $error = 'Client, nom et type sont requis.';
        } else {
            $status = in_array($_POST['status'] ?? '', ['devis','devis_envoye','valide','en_cours','recette','livre'], true) ? $_POST['status'] : 'devis';
            $stmt = $pdo->prepare("INSERT INTO projects (client_id, nom, type, status, budget, notes_admin) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $clientId, $nom, $type, $status,
                !empty($_POST['budget']) ? (float)$_POST['budget'] : null,
                trim($_POST['notes_admin'] ?? '') ?: null,
            ]);
            $success = "Projet {$nom} créé.";
        }
    }
}

// Récupérer tous les projets
$allProjects = $pdo->query("
    SELECT p.*, u.prenom AS client_prenom, u.nom AS client_nom
    FROM projects p
    INNER JOIN users u ON p.client_id = u.id
    ORDER BY p.updated_at DESC
")->fetchAll();

// Grouper par statut pour le kanban
$byStatus = ['devis' => [], 'devis_envoye' => [], 'valide' => [], 'en_cours' => [], 'recette' => [], 'livre' => []];
foreach ($allProjects as $p) {
    if (isset($byStatus[$p['status']])) {
        $byStatus[$p['status']][] = $p;
    }
}

// Récupérer les clients pour le formulaire
$clientsList = $pdo->query("SELECT id, prenom, nom FROM users WHERE role = 'client' AND is_active = 1 ORDER BY nom")->fetchAll();

$csrfToken = csrfToken();
$view      = $_GET['view'] ?? 'kanban'; // kanban | list
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Projets — Admin CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/admin/assets/admin.css" />
</head>
<body>
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-logo"><a href="/admin/dashboard"><span class="logo-mark">CodeBzh</span></a><div class="admin-tag">Administration</div></div>
    <div class="sidebar-user"><div class="av"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div><div><div class="su-name"><?= sanitize($user['prenom'] . ' ' . $user['nom']) ?></div><div class="su-role"><?= $user['role'] === 'developer' ? 'Développeur' : 'Marketing' ?></div></div></div>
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
    <div class="topbar-breadcrumb"><strong>Projets</strong></div>
    <div class="topbar-actions">
        <!-- Toggle vue -->
        <div style="display:flex;border:1px solid var(--c-border);border-radius:7px;overflow:hidden;">
            <a href="?view=kanban" class="btn btn-sm <?= $view === 'kanban' ? 'btn-primary' : 'btn-secondary' ?>" style="border-radius:0;border:none;">Kanban</a>
            <a href="?view=list"   class="btn btn-sm <?= $view === 'list'   ? 'btn-primary' : 'btn-secondary' ?>" style="border-radius:0;border:none;border-left:1px solid var(--c-border);">Liste</a>
        </div>
        <button class="btn btn-primary" data-modal="modal-new-project">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="14" height="14"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Nouveau projet
        </button>
        <div class="topbar-notif"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg><span class="notif-dot" id="notif-dot" style="display:none;"></span></div>
        <div class="topbar-avatar"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div>
    </div>
</header>

<main class="admin-content">
    <div class="content-inner">
        <div class="page-header">
            <h1>Projets</h1>
            <p><?= count($allProjects) ?> projet<?= count($allProjects) > 1 ? 's' : '' ?> au total</p>
        </div>

        <?php if ($success): ?><div class="alert alert-success"><?= sanitize($success) ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="alert alert-error"><?= sanitize($error) ?></div><?php endif; ?>

        <?php if ($view === 'kanban'): ?>
        <!-- Vue Kanban -->
        <div class="kanban-board">
            <?php
            $colColors = ['devis' => 'var(--c-muted)', 'devis_envoye' => '#3b82f6', 'valide' => '#0d9488', 'en_cours' => 'var(--c-purple)', 'recette' => '#d97706', 'livre' => '#059669'];
            foreach ($byStatus as $status => $items):
            ?>
                <div class="kanban-col">
                    <div class="kanban-col-header" style="color:<?= $colColors[$status] ?>;">
                        <?= getStatusLabel($status) ?>
                        <span class="kanban-count"><?= count($items) ?></span>
                    </div>
                    <div class="kanban-col-body">
                        <?php foreach ($items as $proj): ?>
                            <div class="kanban-card" data-href="/admin/project-detail?id=<?= (int)$proj['id'] ?>">
                                <div class="kanban-card-name"><?= sanitize($proj['nom']) ?></div>
                                <div class="kanban-card-client"><?= sanitize($proj['client_prenom'] . ' ' . $proj['client_nom']) ?></div>
                                <div class="kanban-card-meta">
                                    <span><?= sanitize(ucfirst(str_replace('-', ' ', $proj['type']))) ?></span>
                                    <?php if ($proj['budget']): ?><span style="font-weight:700;"><?= formatMontant((float)$proj['budget']) ?></span><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($items)): ?>
                            <div style="text-align:center;color:var(--c-border);font-size:12px;padding:20px 0;">Aucun projet</div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php else: ?>
        <!-- Vue liste -->
        <div class="card">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Projet</th><th>Client</th><th>Type</th><th>Statut</th><th>Budget</th><th>Début</th><th>Fin prévue</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allProjects as $proj): ?>
                            <tr>
                                <td style="font-weight:600;"><?= sanitize($proj['nom']) ?></td>
                                <td><?= sanitize($proj['client_prenom'] . ' ' . $proj['client_nom']) ?></td>
                                <td style="font-size:12px;"><?= sanitize(ucfirst(str_replace('-', ' ', $proj['type']))) ?></td>
                                <td><span class="pill <?= getStatusColor($proj['status']) ?>"><?= getStatusLabel($proj['status']) ?></span></td>
                                <td><?= $proj['budget'] ? formatMontant((float)$proj['budget']) : '—' ?></td>
                                <td><?= $proj['start_date'] ? formatDate($proj['start_date']) : '—' ?></td>
                                <td><?= $proj['end_date'] ? formatDate($proj['end_date']) : '—' ?></td>
                                <td><a href="/admin/project-detail?id=<?= $proj['id'] ?>" class="btn btn-sm btn-secondary">Modifier</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($allProjects)): ?>
                            <tr><td colspan="8" style="text-align:center;color:var(--c-muted);padding:2rem;">Aucun projet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</main>

<!-- Modal nouveau projet -->
<div class="modal-backdrop" id="modal-new-project">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title">Nouveau projet</h2>
            <button class="modal-close" data-modal-close="modal-new-project"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
            <input type="hidden" name="action" value="create_project" />
            <div class="form-group">
                <label class="form-label">Client *</label>
                <select name="client_id" class="form-select" required>
                    <option value="">— Sélectionner un client —</option>
                    <?php foreach ($clientsList as $c): ?>
                        <option value="<?= $c['id'] ?>"><?= sanitize($c['prenom'] . ' ' . $c['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Nom du projet *</label>
                <input type="text" name="nom" class="form-input" required placeholder="ex: Site vitrine Paul Dupont" />
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Type *</label>
                    <select name="type" class="form-select" required>
                        <option value="site-vitrine">Site vitrine</option>
                        <option value="site-backoffice">Site + back-office</option>
                        <option value="refonte">Refonte</option>
                        <option value="maintenance">Maintenance</option>
                        <option value="autre">Autre</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Statut initial</label>
                    <select name="status" class="form-select">
                        <option value="devis">Devis en cours</option>
                        <option value="devis_envoye">Devis envoyé</option>
                        <option value="valide">Devis accepté</option>
                        <option value="en_cours">En développement</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Budget (€)</label>
                <input type="number" name="budget" class="form-input" min="0" step="0.01" placeholder="ex: 1200" />
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label">Notes internes</label>
                <textarea name="notes_admin" class="form-textarea" rows="2"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="modal-new-project">Annuler</button>
                <button type="submit" class="btn btn-primary">Créer le projet</button>
            </div>
        </form>
    </div>
</div>

<script src="/assets/js/actions.js"></script>
<script src="/admin/assets/admin.js"></script>
</body>
</html>
