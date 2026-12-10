<?php
/**
 * CodeBzh — Liste des clients (admin)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/email.php';

requireRole(['developer', 'marketing'], '/admin/login');

$user     = currentUser();
$initials = getInitials($user['prenom'], $user['nom']);
$pdo      = db();
$error    = '';
$success  = '';

// Créer un client manuellement via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_client') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token CSRF invalide.';
    } else {
        $prenom = trim($_POST['prenom'] ?? '');
        $nom    = trim($_POST['nom']    ?? '');
        $email  = trim($_POST['email']  ?? '');

        if (empty($prenom) || empty($nom) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Prénom, nom et e-mail valide sont requis.';
        } else {
            $chkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $chkStmt->execute([$email]);
            if ($chkStmt->fetch()) {
                $error = 'Cette adresse e-mail est déjà utilisée.';
            } else {
                $username = generateUniqueUsername($prenom, $nom);
                $password = generatePassword(12);
                $hash     = hashPassword($password);
                $phone    = trim($_POST['phone']   ?? '');
                $company  = trim($_POST['company'] ?? '');

                $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, role, prenom, nom, phone, company, is_active) VALUES (?, ?, ?, 'client', ?, ?, ?, ?, 1)");
                $stmt->execute([$username, $email, $hash, $prenom, $nom, $phone ?: null, $company ?: null]);
                $newId = (int)$pdo->lastInsertId();

                $convStmt = $pdo->prepare("INSERT INTO conversations (client_id, subject) VALUES (?, 'Discussion générale')");
                $convStmt->execute([$newId]);

                emailWelcomeClient($email, $prenom, $username, $password);
                $success = "Client {$prenom} {$nom} créé. Identifiants envoyés par e-mail.";
            }
        }
    }
}

// Récupérer tous les clients
$clients = $pdo->query("
    SELECT u.id, u.prenom, u.nom, u.email, u.phone, u.company, u.is_active,
           u.avatar, u.created_at, u.last_login,
           (SELECT COUNT(*) FROM projects WHERE client_id = u.id) AS project_count,
           (SELECT status FROM projects WHERE client_id = u.id ORDER BY created_at DESC LIMIT 1) AS last_status
    FROM users u
    WHERE u.role = 'client'
    ORDER BY u.created_at DESC
")->fetchAll();

$csrfToken = csrfToken();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Clients — Admin CodeBzh</title>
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
    <div class="topbar-breadcrumb">Tableau de bord <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg> <strong>Clients</strong></div>
    <div class="topbar-actions">
        <div class="topbar-notif"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg><span class="notif-dot" id="notif-dot" style="display:none;"></span></div>
        <div class="topbar-avatar"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div>
    </div>
</header>

<main class="admin-content">
    <div class="content-inner">
        <div class="page-header" style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;">
            <div>
                <h1>Clients</h1>
                <p><?= count($clients) ?> client<?= count($clients) > 1 ? 's' : '' ?> enregistré<?= count($clients) > 1 ? 's' : '' ?></p>
            </div>
            <button class="btn btn-primary" data-modal="modal-new-client">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Nouveau client
            </button>
        </div>

        <?php if ($success): ?><div class="alert alert-success"><?= sanitize($success) ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="alert alert-error"><?= sanitize($error) ?></div><?php endif; ?>

        <div class="card">
            <div style="margin-bottom:14px;">
                <input type="text" id="client-search" class="form-input" placeholder="Rechercher par nom, e-mail, entreprise…" style="max-width:340px;" />
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Client</th>
                            <th>E-mail</th>
                            <th>Téléphone</th>
                            <th>Projets</th>
                            <th>Statut projet</th>
                            <th>Inscription</th>
                            <th>Actif</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clients as $c):
                            $ci = getInitials($c['prenom'], $c['nom']);
                        ?>
                            <tr data-client-row>
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px;">
                                        <div style="width:32px;height:32px;border-radius:50%;background:var(--c-purple);color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;">
                                            <?php if (!empty($c['avatar'])): ?>
                                                <img src="<?= sanitize($c['avatar']) ?>" alt="" style="width:100%;height:100%;object-fit:cover;" />
                                            <?php else: ?>
                                                <?= sanitize($ci) ?>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div style="font-weight:600;"><?= sanitize($c['prenom'] . ' ' . $c['nom']) ?></div>
                                            <?php if ($c['company']): ?><div style="font-size:11px;color:var(--c-muted);"><?= sanitize($c['company']) ?></div><?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><?= sanitize($c['email']) ?></td>
                                <td><?= sanitize($c['phone'] ?: '—') ?></td>
                                <td><?= (int)$c['project_count'] ?></td>
                                <td><?php if ($c['last_status']): ?><span class="pill <?= getStatusColor($c['last_status']) ?>"><?= getStatusLabel($c['last_status']) ?></span><?php else: ?>—<?php endif; ?></td>
                                <td><?= formatDate($c['created_at']) ?></td>
                                <td>
                                    <span class="pill <?= $c['is_active'] ? 'status-green' : 'status-red' ?>">
                                        <?= $c['is_active'] ? 'Actif' : 'Inactif' ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display:flex;gap:4px;">
                                        <a href="/admin/client-detail?id=<?= $c['id'] ?>" class="btn btn-sm btn-secondary">Voir</a>
                                        <a href="/admin/messages" class="btn btn-sm btn-secondary">Message</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($clients)): ?>
                            <tr><td colspan="8" style="text-align:center;color:var(--c-muted);padding:2rem;">Aucun client enregistré.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- Modal nouveau client -->
<div class="modal-backdrop" id="modal-new-client">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title">Nouveau client</h2>
            <button class="modal-close" data-modal-close="modal-new-client"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg></button>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
            <input type="hidden" name="action" value="create_client" />
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Prénom *</label>
                    <input type="text" name="prenom" class="form-input" required />
                </div>
                <div class="form-group">
                    <label class="form-label">Nom *</label>
                    <input type="text" name="nom" class="form-input" required />
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">E-mail *</label>
                <input type="email" name="email" class="form-input" required />
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Téléphone</label>
                    <input type="tel" name="phone" class="form-input" />
                </div>
                <div class="form-group">
                    <label class="form-label">Entreprise</label>
                    <input type="text" name="company" class="form-input" />
                </div>
            </div>
            <p style="font-size:12px;color:var(--c-muted);margin-bottom:16px;">Les identifiants de connexion seront automatiquement envoyés par e-mail.</p>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="modal-new-client">Annuler</button>
                <button type="submit" class="btn btn-primary">Créer le client</button>
            </div>
        </form>
    </div>
</div>

<script src="/assets/js/actions.js"></script>
<script src="/admin/assets/admin.js"></script>
</body>
</html>
