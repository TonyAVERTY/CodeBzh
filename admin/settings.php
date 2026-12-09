<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/email.php';

requireRole(['developer', 'marketing']);

$pdo      = db();
$user     = currentUser();
$initials = getInitials($user['prenom'], $user['nom']);
$csrf     = csrfToken();

$error   = '';
$success = '';

// ── Charger les données complètes de l'admin (pour l'avatar) ──────────────────
$adminDataStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$adminDataStmt->execute([$user['id']]);
$adminData = $adminDataStmt->fetch();

// ── Handle POST actions ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de sécurité invalide.';
    } else {

    $tab = $_POST['tab'] ?? '';

    // ── Tab 1 : Mon compte ────────────────────────────────────────────────────
    if ($tab === 'account') {
        $prenom = trim($_POST['prenom'] ?? '');
        $nom    = trim($_POST['nom']    ?? '');
        $email  = trim($_POST['email']  ?? '');

        if (empty($prenom) || empty($nom) || empty($email)) {
            $error = 'Prénom, nom et email sont obligatoires.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse e-mail invalide.';
        } elseif (
            // Changer l'e-mail permet de récupérer le compte via « mot de passe oublié » :
            // on exige le mot de passe actuel pour qu'une session volée ne suffise pas.
            mb_strtolower($email) !== mb_strtolower((string)$adminData['email'])
            && !verifyPassword($_POST['current_password_email'] ?? '', (string)$adminData['password_hash'])
        ) {
            $error = 'Mot de passe actuel incorrect : il est requis pour changer d\'adresse e-mail.';
        } else {
            // Check email uniqueness
            $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $chk->execute([$email, $user['id']]);
            if ($chk->fetch()) {
                $error = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
            } else {
                $pdo->prepare("UPDATE users SET prenom=?, nom=?, email=? WHERE id=?")
                    ->execute([$prenom, $nom, $email, $user['id']]);
                // Refresh session
                $_SESSION['user_prenom'] = $prenom;
                $_SESSION['user_nom']    = $nom;
                $_SESSION['user_email']  = $email;
                $user     = currentUser();
                $initials = getInitials($user['prenom'], $user['nom']);
                $success = 'Vos informations ont été mises à jour.';
            }
        }
    }

    // ── Tab 1 : Mot de passe ──────────────────────────────────────────────────
    if ($tab === 'password') {
        $current  = $_POST['current_password']  ?? '';
        $new      = $_POST['new_password']       ?? '';
        $confirm  = $_POST['confirm_password']   ?? '';

        $row = $pdo->prepare("SELECT password_hash FROM users WHERE id=?");
        $row->execute([$user['id']]);
        $row = $row->fetch();

        if (!verifyPassword($current, $row['password_hash'])) {
            $error = 'Mot de passe actuel incorrect.';
        } elseif (strlen($new) < 8) {
            $error = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif ($new !== $confirm) {
            $error = 'Les deux nouveaux mots de passe ne correspondent pas.';
        } else {
            $hash = hashPassword($new);
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$hash, $user['id']]);
            refreshPasswordFingerprint($hash);
            $success = 'Mot de passe mis à jour avec succès.';
        }
    }

    // ── Tab 2 : Ajouter un membre d'équipe (developer only) ──────────────────
    if ($tab === 'team_add' && $user['role'] === 'developer') {
        $prenom = trim($_POST['team_prenom'] ?? '');
        $nom    = trim($_POST['team_nom']    ?? '');
        $email  = trim($_POST['team_email']  ?? '');
        $role   = in_array($_POST['team_role'] ?? '', ['developer', 'marketing'], true) ? $_POST['team_role'] : 'marketing';

        if (empty($prenom) || empty($nom) || empty($email)) {
            $error = 'Prénom, nom et email sont obligatoires.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse e-mail invalide.';
        } else {
            $chk = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $chk->execute([$email]);
            if ($chk->fetch()) {
                $error = 'Cette adresse e-mail est déjà utilisée.';
            } else {
                $username = generateUniqueUsername($prenom, $nom);
                $password = generatePassword(12);
                $hash     = hashPassword($password);
                $pdo->prepare("INSERT INTO users (username,email,password_hash,role,prenom,nom,is_active) VALUES (?,?,?,?,?,?,1)")
                    ->execute([$username, $email, $hash, $role, $prenom, $nom]);
                // Send credentials email
                emailWelcomeAdmin($email, $prenom, $username, $password, $role);
                $success = "Compte créé pour $prenom $nom. Les identifiants ont été envoyés par email.";
            }
        }
    }

    // ── Tab 2 : Changer le rôle d'un membre (developer only) ─────────────────
    if ($tab === 'team_role' && $user['role'] === 'developer') {
        $memberId  = (int)($_POST['member_id'] ?? 0);
        $newRole   = in_array($_POST['new_role'] ?? '', ['developer', 'marketing'], true) ? $_POST['new_role'] : '';
        if ($memberId > 0 && $newRole && $memberId !== $user['id']) {
            $pdo->prepare("UPDATE users SET role=? WHERE id=? AND role IN ('developer','marketing')")
                ->execute([$newRole, $memberId]);
            $success = 'Rôle mis à jour.';
        }
    }

    // ── Tab 2 : Désactiver un membre (developer only) ─────────────────────────
    if ($tab === 'team_disable' && $user['role'] === 'developer') {
        $memberId = (int)($_POST['member_id'] ?? 0);
        if ($memberId > 0 && $memberId !== $user['id']) {
            $pdo->prepare("UPDATE users SET is_active=0 WHERE id=? AND role IN ('developer','marketing')")
                ->execute([$memberId]);
            $success = 'Membre désactivé.';
        }
    }

    // ── Tab 2 : Réactiver un membre (developer only) ──────────────────────────
    if ($tab === 'team_enable' && $user['role'] === 'developer') {
        $memberId = (int)($_POST['member_id'] ?? 0);
        if ($memberId > 0) {
            $pdo->prepare("UPDATE users SET is_active=1 WHERE id=? AND role IN ('developer','marketing')")
                ->execute([$memberId]);
            $success = 'Membre réactivé.';
        }
    }

    // ── Avatar upload ──────────────────────────────────────────────────────────
    if ($tab === 'upload_avatar') {
        $file = $_FILES['avatar'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Erreur lors de l\'upload. Veuillez réessayer.';
        } else {
            $allowed  = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            $maxSize  = 2 * 1024 * 1024;
            $mimeType = mime_content_type($file['tmp_name']);
            if (!in_array($mimeType, $allowed, true)) {
                $error = 'Format non accepté. Utilisez JPG, PNG, WebP ou GIF.';
            } elseif ($file['size'] > $maxSize) {
                $error = 'Image trop lourde (max 2 Mo).';
            } else {
                $uploadDir = dirname(__DIR__) . '/uploads/avatars/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                if (!empty($adminData['avatar'])) {
                    $old = $uploadDir . basename($adminData['avatar']);
                    if (file_exists($old)) @unlink($old);
                }
                $ext = match($mimeType) {
                    'image/jpeg' => 'jpg', 'image/png' => 'png',
                    'image/webp' => 'webp', 'image/gif' => 'gif', default => 'jpg',
                };
                $filename = 'avatar_' . $user['id'] . '_' . time() . '.' . $ext;
                move_uploaded_file($file['tmp_name'], $uploadDir . $filename);
                $avatarPath = '/uploads/avatars/' . $filename;
                $pdo->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$avatarPath, $user['id']]);
                $_SESSION['user_avatar'] = $avatarPath;
                $success = 'Photo de profil mise à jour.';
                $adminDataStmt->execute([$user['id']]);
                $adminData = $adminDataStmt->fetch();
                $user = currentUser();
            }
        }
    }

    // ── Supprimer son avatar ───────────────────────────────────────────────────
    if ($tab === 'remove_avatar') {
        if (!empty($adminData['avatar'])) {
            $old = dirname(__DIR__) . '/uploads/avatars/' . basename($adminData['avatar']);
            if (file_exists($old)) @unlink($old);
        }
        $pdo->prepare("UPDATE users SET avatar=NULL WHERE id=?")->execute([$user['id']]);
        $_SESSION['user_avatar'] = null;
        $success = 'Photo de profil supprimée.';
        $adminDataStmt->execute([$user['id']]);
        $adminData = $adminDataStmt->fetch();
        $user = currentUser();
    }

    } // end else (csrf ok)
}

// Load team members
$team = $pdo->query("SELECT id, prenom, nom, email, role, is_active, last_login FROM users WHERE role IN ('developer','marketing') ORDER BY role DESC, nom ASC")->fetchAll(PDO::FETCH_ASSOC);

// Active tab
$activeTab = $_GET['tab'] ?? 'account';
if (!in_array($activeTab, ['account', 'team', 'app'], true)) $activeTab = 'account';

// If POST redirected message, keep tab
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $activeTab = match($_POST['tab'] ?? '') {
        'account', 'password', 'upload_avatar', 'remove_avatar' => 'account',
        'team_add', 'team_role', 'team_disable', 'team_enable'  => 'team',
        default => 'account',
    };
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<link rel="icon" type="image/svg+xml" href="/favicon.svg" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Paramètres — CodeBzh Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
<style>
.settings-grid { display:grid; grid-template-columns:220px 1fr; gap:2rem; align-items:start; }
@media(max-width:768px){ .settings-grid { grid-template-columns:1fr; } }

.settings-tabs { background:#fff; border-radius:12px; border:1px solid #e5e7eb; overflow:hidden; }
.settings-tab-btn { display:flex; align-items:center; gap:.75rem; width:100%; padding:.85rem 1.25rem; background:none; border:none; border-bottom:1px solid #f3f4f6; font-family:inherit; font-size:.9rem; color:#6b7280; cursor:pointer; text-align:left; font-weight:500; transition:background .15s,color .15s; }
.settings-tab-btn:last-child { border-bottom:none; }
.settings-tab-btn:hover { background:#f9fafb; color:#0b0917; }
.settings-tab-btn.active { background:#f5f3ff; color:#7c3aed; }
.settings-tab-btn svg { flex-shrink:0; }

.settings-card { background:#fff; border-radius:12px; border:1px solid #e5e7eb; overflow:hidden; }
.settings-card-header { padding:1.25rem 1.5rem; border-bottom:1px solid #f3f4f6; }
.settings-card-header h2 { font-size:1rem; font-weight:600; color:#0b0917; margin:0 0 .25rem; }
.settings-card-header p { font-size:.85rem; color:#6b7280; margin:0; }
.settings-card-body { padding:1.5rem; }

.tab-panel { display:none; }
.tab-panel.active { display:block; }

.team-table { width:100%; border-collapse:collapse; }
.team-table th { padding:.6rem 1rem; text-align:left; font-size:.78rem; text-transform:uppercase; letter-spacing:.04em; color:#6b7280; font-weight:600; border-bottom:2px solid #e5e7eb; }
.team-table td { padding:.85rem 1rem; border-bottom:1px solid #f3f4f6; font-size:.9rem; vertical-align:middle; }
.team-table tr:last-child td { border-bottom:none; }
.team-table .member-name { font-weight:600; color:#0b0917; }
.team-table .member-email { color:#6b7280; font-size:.85rem; }

.role-badge { display:inline-flex; align-items:center; gap:.35rem; padding:.25rem .6rem; border-radius:6px; font-size:.78rem; font-weight:600; text-transform:uppercase; letter-spacing:.04em; }
.role-badge.developer { background:#f5f3ff; color:#7c3aed; }
.role-badge.marketing { background:#fef3c7; color:#d97706; }

.member-actions { display:flex; gap:.5rem; align-items:center; }
.badge-inactive { background:#f3f4f6; color:#9ca3af; padding:.25rem .6rem; border-radius:6px; font-size:.75rem; font-weight:600; }

.alert { padding:1rem 1.25rem; border-radius:10px; margin-bottom:1.5rem; font-size:.9rem; font-weight:500; }
.alert-success { background:#dcfce7; color:#16a34a; border:1px solid #bbf7d0; }
.alert-error   { background:#fee2e2; color:#dc2626; border:1px solid #fecaca; }

.env-hint { background:#f9fafb; border:1px dashed #d1d5db; border-radius:8px; padding:1rem 1.25rem; font-size:.85rem; color:#6b7280; margin-top:1rem; }
.env-hint code { font-family:monospace; background:#e5e7eb; padding:.1em .3em; border-radius:4px; color:#374151; font-size:.9em; }

.divider { border:none; border-top:1px solid #f3f4f6; margin:1.5rem 0; }

.form-section-title { font-size:.9rem; font-weight:600; color:#374151; margin:0 0 1rem; }
</style>
</head>
<body>
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-logo"><a href="/admin/dashboard"><span class="logo-mark">CodeBzh</span></a><div class="admin-tag">Administration</div></div>
    <div class="sidebar-user"><div class="av"><?php if (!empty($adminData['avatar'])): ?><img src="<?= sanitize($adminData['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div><div><div class="su-name"><?= sanitize($user['prenom'] . ' ' . $user['nom']) ?></div><div class="su-role"><?= $user['role'] === 'developer' ? 'Développeur' : 'Marketing' ?></div></div></div>
    <nav class="sidebar-nav">
        <div class="nav-section-title">Principal</div>
        <a href="/admin/dashboard"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>Tableau de bord</a>
        <a href="/admin/clients"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Clients</a>
        <a href="/admin/projects"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>Projets</a>
        <a href="/admin/messages"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>Messages<span class="nav-badge" id="nav-msg-badge" style="display:none">0</span></a>
        <?php if ($user['role'] === 'developer'): ?><a href="/admin/finance"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Finances</a><?php endif; ?>
        <a href="/admin/portfolio"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>Portfolio</a>
        <div class="nav-section-title">Compte</div>
        <a href="/admin/settings" class="active"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Paramètres</a>
    </nav>
    <div class="sidebar-footer"><a href="/admin/logout"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>Déconnexion</a></div>
</aside>

<header class="admin-topbar">
    <button class="btn-hamburger" id="btn-menu"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    <div class="topbar-breadcrumb"><strong>Paramètres</strong></div>
    <div class="topbar-actions">
        <div class="topbar-notif" id="btn-notif" title="Notifications"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg><span class="notif-dot" id="notif-dot" style="display:none;"></span></div>
        <div class="topbar-avatar"><?php if (!empty($adminData['avatar'])): ?><img src="<?= sanitize($adminData['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div>
    </div>
</header>

<main class="admin-content">
<div class="content-inner">
      <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>
      <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
      <?php endif; ?>

      <div class="settings-grid">
        <!-- Tabs nav -->
        <div class="settings-tabs" role="tablist">
          <button class="settings-tab-btn <?= $activeTab==='account'?'active':'' ?>"
                  onclick="switchTab('account')" role="tab" aria-selected="<?= $activeTab==='account'?'true':'false' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20v-1a8 8 0 0116 0v1"/></svg>
            Mon compte
          </button>
          <button class="settings-tab-btn <?= $activeTab==='team'?'active':'' ?>"
                  onclick="switchTab('team')" role="tab" aria-selected="<?= $activeTab==='team'?'true':'false' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="7" r="4"/><path d="M3 21v-2a4 4 0 014-4h4a4 4 0 014 4v2"/><path d="M16 3.13a4 4 0 010 7.75"/><path d="M21 21v-2a4 4 0 00-3-3.85"/></svg>
            Gestion équipe
          </button>
          <button class="settings-tab-btn <?= $activeTab==='app'?'active':'' ?>"
                  onclick="switchTab('app')" role="tab" aria-selected="<?= $activeTab==='app'?'true':'false' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
            Paramètres app
          </button>
        </div>

        <!-- Panels -->
        <div>

          <!-- ── TAB 1 : Mon compte ─────────────────────────────────────────── -->
          <div id="panel-account" class="tab-panel <?= $activeTab==='account'?'active':'' ?>">

            <!-- Photo de profil -->
            <div class="settings-card" style="margin-bottom:1.5rem;">
              <div class="settings-card-header">
                <h2>Photo de profil</h2>
                <p>Visible par vos clients dans la messagerie et les messages.</p>
              </div>
              <div class="settings-card-body">
                <div style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
                  <div style="width:72px;height:72px;border-radius:50%;background:var(--c-purple);color:#fff;font-size:22px;font-weight:800;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;border:3px solid rgba(124,58,237,.15);">
                    <?php if (!empty($adminData['avatar'])): ?>
                      <img src="<?= htmlspecialchars($adminData['avatar']) ?>" alt="Avatar" style="width:100%;height:100%;object-fit:cover;" />
                    <?php else: ?>
                      <?= htmlspecialchars($initials) ?>
                    <?php endif; ?>
                  </div>
                  <div style="display:flex;flex-direction:column;gap:8px;">
                    <form method="POST" enctype="multipart/form-data">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                      <input type="hidden" name="tab" value="upload_avatar">
                      <input type="file" name="avatar" id="admin-avatar-input" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;" onchange="this.form.submit()" />
                      <label for="admin-avatar-input" style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;background:var(--c-purple);color:#fff;font-size:13px;font-weight:600;cursor:pointer;transition:background .15s;" onmouseover="this.style.background='#6d28d9'" onmouseout="this.style.background='var(--c-purple)'">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="14" height="14"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        <?= !empty($adminData['avatar']) ? 'Changer la photo' : 'Ajouter une photo' ?>
                      </label>
                    </form>
                    <?php if (!empty($adminData['avatar'])): ?>
                      <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                        <input type="hidden" name="tab" value="remove_avatar">
                        <button type="submit" style="display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;background:transparent;border:1.5px solid rgba(220,38,38,.3);color:#dc2626;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;transition:background .15s;" onmouseover="this.style.background='rgba(220,38,38,.06)'" onmouseout="this.style.background='transparent'">
                          <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="13" height="13"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                          Supprimer
                        </button>
                      </form>
                    <?php endif; ?>
                    <p style="font-size:11px;color:#9ca3af;margin-top:2px;">JPG, PNG, WebP ou GIF · max 2 Mo</p>
                  </div>
                </div>
              </div>
            </div>

            <!-- Profile info -->
            <div class="settings-card" style="margin-bottom:1.5rem;">
              <div class="settings-card-header">
                <h2>Informations personnelles</h2>
                <p>Modifier votre nom et votre adresse e-mail.</p>
              </div>
              <div class="settings-card-body">
                <form method="POST" novalidate>
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                  <input type="hidden" name="tab" value="account">
                  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                    <div class="form-group">
                      <label class="form-label" for="s_prenom">Prénom</label>
                      <input type="text" class="form-control" id="s_prenom" name="prenom" required
                             value="<?= htmlspecialchars($user['prenom']) ?>">
                    </div>
                    <div class="form-group">
                      <label class="form-label" for="s_nom">Nom</label>
                      <input type="text" class="form-control" id="s_nom" name="nom" required
                             value="<?= htmlspecialchars($user['nom']) ?>">
                    </div>
                  </div>
                  <div class="form-group">
                    <label class="form-label" for="s_email">Adresse e-mail</label>
                    <input type="email" class="form-control" id="s_email" name="email" required
                           value="<?= htmlspecialchars($user['email']) ?>">
                  </div>
                  <div class="form-group">
                    <label class="form-label" for="s_current_password_email">Mot de passe actuel <span style="font-weight:400;opacity:.7;">(uniquement pour changer d'e-mail)</span></label>
                    <input type="password" class="form-control" id="s_current_password_email" name="current_password_email" autocomplete="current-password">
                  </div>
                  <div class="form-group">
                    <label class="form-label">Nom d'utilisateur</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($user['username']) ?>" disabled
                           style="background:#f9fafb;color:#9ca3af;cursor:not-allowed;">
                    <small style="color:#9ca3af;font-size:.8rem;">Le nom d'utilisateur ne peut pas être modifié.</small>
                  </div>
                  <div style="text-align:right;">
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                  </div>
                </form>
              </div>
            </div>

            <!-- Password change -->
            <div class="settings-card">
              <div class="settings-card-header">
                <h2>Changer le mot de passe</h2>
                <p>Utilisez un mot de passe fort d'au moins 8 caractères.</p>
              </div>
              <div class="settings-card-body">
                <form method="POST" novalidate>
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                  <input type="hidden" name="tab" value="password">
                  <div class="form-group">
                    <label class="form-label" for="s_current">Mot de passe actuel</label>
                    <input type="password" class="form-control" id="s_current" name="current_password" required autocomplete="current-password">
                  </div>
                  <div class="form-group">
                    <label class="form-label" for="s_new">Nouveau mot de passe</label>
                    <input type="password" class="form-control" id="s_new" name="new_password" required autocomplete="new-password" minlength="8">
                  </div>
                  <div class="form-group">
                    <label class="form-label" for="s_confirm">Confirmer le nouveau mot de passe</label>
                    <input type="password" class="form-control" id="s_confirm" name="confirm_password" required autocomplete="new-password" minlength="8">
                  </div>
                  <div style="text-align:right;">
                    <button type="submit" class="btn btn-primary">Mettre à jour le mot de passe</button>
                  </div>
                </form>
              </div>
            </div>
          </div><!-- /panel-account -->

          <!-- ── TAB 2 : Gestion équipe ────────────────────────────────────── -->
          <div id="panel-team" class="tab-panel <?= $activeTab==='team'?'active':'' ?>">
            <div class="settings-card" style="margin-bottom:1.5rem;">
              <div class="settings-card-header">
                <h2>Membres de l'équipe</h2>
                <p><?= count($team) ?> membre<?= count($team)>1?'s':'' ?> (développeurs + marketing).</p>
              </div>
              <div style="overflow-x:auto;">
                <table class="team-table">
                  <thead>
                    <tr>
                      <th>Membre</th>
                      <th>Rôle</th>
                      <th>Dernière connexion</th>
                      <th>Statut</th>
                      <?php if($user['role']==='developer'): ?><th>Actions</th><?php endif; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach($team as $m): ?>
                      <tr>
                        <td>
                          <div class="member-name"><?= htmlspecialchars($m['prenom'].' '.$m['nom']) ?>
                            <?php if($m['id'] == $user['id']): ?><span style="font-size:.75rem;color:#9ca3af;font-weight:400;"> (vous)</span><?php endif; ?>
                          </div>
                          <div class="member-email"><?= htmlspecialchars($m['email']) ?></div>
                        </td>
                        <td>
                          <span class="role-badge <?= $m['role'] ?>">
                            <?= $m['role']==='developer' ? 'Développeur' : 'Marketing' ?>
                          </span>
                        </td>
                        <td style="color:#6b7280;font-size:.85rem;">
                          <?= $m['last_login'] ? htmlspecialchars(formatDate($m['last_login'])) : 'Jamais' ?>
                        </td>
                        <td>
                          <?php if($m['is_active']): ?>
                            <span class="status-pill pill-livre" style="font-size:.78rem;">Actif</span>
                          <?php else: ?>
                            <span class="badge-inactive">Désactivé</span>
                          <?php endif; ?>
                        </td>
                        <?php if($user['role']==='developer'): ?>
                          <td>
                            <?php if($m['id'] != $user['id']): ?>
                              <div class="member-actions">
                                <!-- Change role -->
                                <form method="POST" style="display:inline;">
                                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                  <input type="hidden" name="tab" value="team_role">
                                  <input type="hidden" name="member_id" value="<?= $m['id'] ?>">
                                  <select name="new_role" onchange="this.form.submit()"
                                          class="form-control" style="height:32px;padding:0 .5rem;font-size:.8rem;min-width:120px;">
                                    <option value="developer" <?= $m['role']==='developer'?'selected':'' ?>>Développeur</option>
                                    <option value="marketing" <?= $m['role']==='marketing'?'selected':'' ?>>Marketing</option>
                                  </select>
                                </form>
                                <!-- Toggle active -->
                                <form method="POST" style="display:inline;">
                                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                                  <input type="hidden" name="tab" value="<?= $m['is_active'] ? 'team_disable' : 'team_enable' ?>">
                                  <input type="hidden" name="member_id" value="<?= $m['id'] ?>">
                                  <button type="submit" class="btn <?= $m['is_active'] ? 'btn-secondary' : 'btn-primary' ?> btn-sm"
                                          onclick="return confirm('<?= $m['is_active'] ? 'Désactiver ce membre ?' : 'Réactiver ce membre ?' ?>')">
                                    <?= $m['is_active'] ? 'Désactiver' : 'Réactiver' ?>
                                  </button>
                                </form>
                              </div>
                            <?php else: ?>
                              <span style="color:#9ca3af;font-size:.85rem;">—</span>
                            <?php endif; ?>
                          </td>
                        <?php endif; ?>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- Add team member (developer only) -->
            <?php if($user['role']==='developer'): ?>
            <div class="settings-card">
              <div class="settings-card-header">
                <h2>Ajouter un membre</h2>
                <p>Un email avec les identifiants sera envoyé automatiquement.</p>
              </div>
              <div class="settings-card-body">
                <form method="POST" novalidate>
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
                  <input type="hidden" name="tab" value="team_add">
                  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                    <div class="form-group">
                      <label class="form-label" for="t_prenom">Prénom</label>
                      <input type="text" class="form-control" id="t_prenom" name="team_prenom" required>
                    </div>
                    <div class="form-group">
                      <label class="form-label" for="t_nom">Nom</label>
                      <input type="text" class="form-control" id="t_nom" name="team_nom" required>
                    </div>
                  </div>
                  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;">
                    <div class="form-group">
                      <label class="form-label" for="t_email">Email professionnel</label>
                      <input type="email" class="form-control" id="t_email" name="team_email" required>
                    </div>
                    <div class="form-group">
                      <label class="form-label" for="t_role">Rôle</label>
                      <select class="form-control" id="t_role" name="team_role">
                        <option value="marketing">Marketing</option>
                        <option value="developer">Développeur</option>
                      </select>
                    </div>
                  </div>
                  <div style="text-align:right;">
                    <button type="submit" class="btn btn-primary">Créer le compte</button>
                  </div>
                </form>
              </div>
            </div>
            <?php else: ?>
              <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:1rem 1.25rem;font-size:.9rem;color:#92400e;">
                Seul un développeur peut ajouter ou gérer les membres de l'équipe.
              </div>
            <?php endif; ?>
          </div><!-- /panel-team -->

          <!-- ── TAB 3 : Paramètres app ────────────────────────────────────── -->
          <div id="panel-app" class="tab-panel <?= $activeTab==='app'?'active':'' ?>">
            <div class="settings-card">
              <div class="settings-card-header">
                <h2>Configuration de l'application</h2>
                <p>Ces paramètres sont définis dans le fichier <code>.env</code> à la racine du projet.</p>
              </div>
              <div class="settings-card-body">
                <p style="color:#374151;font-size:.9rem;margin-bottom:1rem;">
                  Pour modifier la configuration (base de données, email, URL), éditez directement le fichier
                  <code style="font-family:monospace;background:#f3f4f6;padding:.1em .4em;border-radius:4px;">.env</code>
                  à la racine du projet et redémarrez le serveur si nécessaire.
                </p>

                <div class="env-hint">
                  <strong style="display:block;margin-bottom:.5rem;color:#374151;">Variables disponibles dans <code>.env</code></strong>
                  <dl style="margin:0;display:grid;grid-template-columns:auto 1fr;gap:.35rem 1rem;font-size:.85rem;">
                    <dt><code>DB_HOST</code></dt><dd style="color:#6b7280;">Hôte MySQL (ex. localhost)</dd>
                    <dt><code>DB_NAME</code></dt><dd style="color:#6b7280;">Nom de la base de données</dd>
                    <dt><code>DB_USER</code></dt><dd style="color:#6b7280;">Utilisateur MySQL</dd>
                    <dt><code>DB_PASS</code></dt><dd style="color:#6b7280;">Mot de passe MySQL</dd>
                    <dt><code>SMTP_FROM</code></dt><dd style="color:#6b7280;">Email d'envoi (ex. hello@codebzh.fr)</dd>
                    <dt><code>SMTP_FROM_NAME</code></dt><dd style="color:#6b7280;">Nom affiché dans les emails</dd>
                    <dt><code>APP_URL</code></dt><dd style="color:#6b7280;">URL publique du site (ex. https://codebzh.fr)</dd>
                    <dt><code>APP_SECRET</code></dt><dd style="color:#6b7280;">Clé secrète de l'application (tokens)</dd>
                  </dl>
                </div>

                <hr class="divider">

                <div style="font-size:.9rem;color:#374151;">
                  <strong style="display:block;margin-bottom:.5rem;">Informations système</strong>
                  <table style="border-collapse:collapse;font-size:.85rem;width:100%;">
                    <tr><td style="padding:.4rem .75rem .4rem 0;color:#6b7280;width:160px;">Version PHP</td><td><?= phpversion() ?></td></tr>
                    <tr><td style="padding:.4rem .75rem .4rem 0;color:#6b7280;">URL application</td><td><?= htmlspecialchars(APP_URL) ?></td></tr>
                    <tr><td style="padding:.4rem .75rem .4rem 0;color:#6b7280;">Votre rôle</td><td><?= $user['role'] === 'developer' ? 'Développeur' : 'Marketing' ?></td></tr>
                    <tr><td style="padding:.4rem .75rem .4rem 0;color:#6b7280;">Dossier uploads</td>
                      <td><?= is_writable(APP_ROOT . '/uploads/attachments') ? '<span style="color:#16a34a;">Accessible en écriture</span>' : '<span style="color:#e11d48;">Non accessible — vérifier les permissions</span>' ?></td></tr>
                  </table>
                </div>
              </div>
            </div>
          </div><!-- /panel-app -->

        </div><!-- /panels col -->
      </div><!-- /settings-grid -->
</div><!-- /content-inner -->
</main>

<script src="/admin/assets/admin.js"></script>
<script>
function switchTab(name) {
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.settings-tab-btn').forEach(b => {
    b.classList.remove('active');
    b.setAttribute('aria-selected','false');
  });
  document.getElementById('panel-' + name).classList.add('active');
  const btn = document.querySelector(`[onclick="switchTab('${name}')"]`);
  if (btn) { btn.classList.add('active'); btn.setAttribute('aria-selected','true'); }
  history.replaceState(null,'','?tab=' + name);
}
initMobileSidebar();
initNotificationPanel();
updateConvListBadges();
</script>
</body>
</html>
