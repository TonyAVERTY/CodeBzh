<?php
/**
 * CodeBzh — Paramètres espace client
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireLogin('/client/login');
if (!hasRole('client')) {
    header('Location: /admin/settings');
    exit;
}

$user    = currentUser();
$pdo     = db();
$success = '';
$error   = '';

// Données complètes de l'utilisateur
$userStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$user['id']]);
$userData = $userStmt->fetch();

// Messages non lus (badge nav)
$conv        = getConversationForClient($user['id']);
$convId      = $conv ? (int)$conv['id'] : 0;
$unreadCount = 0;
if ($convId > 0) {
    $ur = $pdo->prepare("
        SELECT COUNT(*) FROM messages m
        WHERE m.conversation_id = ?
          AND m.sender_id != ?
          AND m.id NOT IN (SELECT message_id FROM message_reads WHERE user_id = ?)
    ");
    $ur->execute([$convId, $user['id'], $user['id']]);
    $unreadCount = (int)$ur->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de sécurité invalide.';

    } elseif ($_POST['action'] === 'update_account') {
        $prenom  = trim($_POST['prenom']  ?? '');
        $nom     = trim($_POST['nom']     ?? '');
        $email   = trim($_POST['email']   ?? '');
        $phone   = trim($_POST['phone']   ?? '');
        $company = trim($_POST['company'] ?? '');

        if (empty($prenom) || empty($nom)) {
            $error = 'Prénom et nom sont requis.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Adresse e-mail invalide.';
        } elseif (
            // Changer l'e-mail permet de récupérer le compte via « mot de passe oublié » :
            // on exige le mot de passe actuel pour qu'une session volée ne suffise pas.
            mb_strtolower($email) !== mb_strtolower((string)$userData['email'])
            && !verifyPassword($_POST['current_password_email'] ?? '', (string)$userData['password_hash'])
        ) {
            $error = 'Mot de passe actuel incorrect : il est requis pour changer d\'adresse e-mail.';
        } else {
            $chkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $chkStmt->execute([$email, $user['id']]);
            if ($chkStmt->fetch()) {
                $error = 'Cette adresse e-mail est déjà utilisée.';
            } else {
                $pdo->prepare("UPDATE users SET prenom=?, nom=?, email=?, phone=?, company=? WHERE id=?")
                    ->execute([$prenom, $nom, $email, $phone ?: null, $company ?: null, $user['id']]);
                $_SESSION['user_prenom']  = $prenom;
                $_SESSION['user_nom']     = $nom;
                $_SESSION['user_email']   = $email;
                $_SESSION['user_company'] = $company;
                $success = 'Vos informations ont été mises à jour.';
                $userStmt->execute([$user['id']]);
                $userData = $userStmt->fetch();
            }
        }

    } elseif ($_POST['action'] === 'change_password') {
        $oldPass = $_POST['old_password']     ?? '';
        $newPass = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!verifyPassword($oldPass, $userData['password_hash'])) {
            $error = 'Mot de passe actuel incorrect.';
        } elseif (strlen($newPass) < 8) {
            $error = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif ($newPass !== $confirm) {
            $error = 'Les mots de passe ne correspondent pas.';
        } else {
            $newHash = hashPassword($newPass);
            $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")
                ->execute([$newHash, $user['id']]);
            refreshPasswordFingerprint($newHash);
            $success = 'Mot de passe mis à jour avec succès.';
        }

    } elseif ($_POST['action'] === 'upload_avatar') {
        $file = $_FILES['avatar'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Erreur lors de l\'upload. Veuillez réessayer.';
        } else {
            $allowed   = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            $maxSize   = 2 * 1024 * 1024; // 2 Mo
            $mimeType  = mime_content_type($file['tmp_name']);

            if (!in_array($mimeType, $allowed, true)) {
                $error = 'Format non accepté. Utilisez JPG, PNG, WebP ou GIF.';
            } elseif ($file['size'] > $maxSize) {
                $error = 'Image trop lourde (max 2 Mo).';
            } else {
                $uploadDir = dirname(__DIR__) . '/uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                // Supprimer l'ancien avatar
                if (!empty($userData['avatar'])) {
                    $old = $uploadDir . basename($userData['avatar']);
                    if (file_exists($old)) @unlink($old);
                }
                $ext      = match($mimeType) {
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp',
                    'image/gif'  => 'gif',
                    default      => 'jpg',
                };
                $filename = 'avatar_' . $user['id'] . '_' . time() . '.' . $ext;
                move_uploaded_file($file['tmp_name'], $uploadDir . $filename);

                $avatarPath = '/uploads/avatars/' . $filename;
                $pdo->prepare("UPDATE users SET avatar=? WHERE id=?")->execute([$avatarPath, $user['id']]);
                $_SESSION['user_avatar'] = $avatarPath;
                $success = 'Photo de profil mise à jour.';
                $userStmt->execute([$user['id']]);
                $userData = $userStmt->fetch();
            }
        }

    } elseif ($_POST['action'] === 'remove_avatar') {
        if (!empty($userData['avatar'])) {
            $old = dirname(__DIR__) . '/uploads/avatars/' . basename($userData['avatar']);
            if (file_exists($old)) @unlink($old);
        }
        $pdo->prepare("UPDATE users SET avatar=NULL WHERE id=?")->execute([$user['id']]);
        $_SESSION['user_avatar'] = null;
        $success = 'Photo de profil supprimée.';
        $userStmt->execute([$user['id']]);
        $userData = $userStmt->fetch();
    }
}

$csrfToken = csrfToken();
$initials  = getInitials($userData['prenom'], $userData['nom']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Paramètres — CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/client/assets/portal.css" />
    <style>
        .settings-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; max-width: 900px; }
        .settings-grid .card { grid-column: span 1; }
        .settings-grid .card.full { grid-column: span 2; }
        @media (max-width: 768px) {
            .settings-grid { grid-template-columns: 1fr; }
            .settings-grid .card.full { grid-column: span 1; }
        }

        /* Avatar */
        .avatar-zone {
            display: flex; align-items: center; gap: 20px;
            padding: 16px 0;
        }
        .avatar-preview {
            width: 72px; height: 72px; border-radius: 50%;
            background: var(--c-purple);
            color: #fff; font-size: 22px; font-weight: 800;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; overflow: hidden;
            border: 3px solid rgba(124,58,237,.2);
        }
        .avatar-preview img { width: 100%; height: 100%; object-fit: cover; }
        .avatar-actions { display: flex; flex-direction: column; gap: 8px; }
        .btn-upload-label {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 8px 14px; border-radius: 8px;
            background: var(--c-purple); color: #fff;
            font-size: 13px; font-weight: 600; cursor: pointer;
            transition: background .15s;
        }
        .btn-upload-label:hover { background: #6d28d9; }
        .btn-remove-avatar {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 7px 14px; border-radius: 8px;
            background: transparent;
            border: 1.5px solid rgba(225,29,72,.3);
            color: #e11d48; font-size: 13px; font-weight: 600; cursor: pointer;
            transition: background .15s;
        }
        .btn-remove-avatar:hover { background: rgba(225,29,72,.06); }
        .avatar-hint { font-size: 11px; color: var(--c-muted); margin-top: 4px; }
    </style>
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
            <?php if (!empty($userData['avatar'])): ?>
                <img src="<?= sanitize($userData['avatar']) ?>" alt="Avatar" style="width:100%;height:100%;object-fit:cover;border-radius:50%;" />
            <?php else: ?>
                <?= sanitize($initials) ?>
            <?php endif; ?>
        </div>
        <div class="sidebar-user-info">
            <div class="sidebar-user-name"><?= sanitize($userData['prenom'] . ' ' . $userData['nom']) ?></div>
            <div class="sidebar-user-role"><?= sanitize($userData['company'] ?: 'Client') ?></div>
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
        <a href="/client/messages">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
            Messages
            <?php if ($unreadCount > 0): ?>
                <span class="nav-badge"><?= $unreadCount ?></span>
            <?php else: ?>
                <span class="nav-badge" id="msg-nav-badge" style="display:none">0</span>
            <?php endif; ?>
        </a>
        <a href="/client/settings" class="active">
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
</header>

<main class="main-content">
    <div class="page-header">
        <h1>Paramètres</h1>
        <p>Gérez votre compte et votre photo de profil.</p>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= sanitize($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= sanitize($error) ?></div>
    <?php endif; ?>

    <div class="settings-grid">

        <!-- Photo de profil -->
        <div class="card full">
            <div class="card-title">Photo de profil</div>
            <div class="avatar-zone">
                <div class="avatar-preview" id="avatar-preview">
                    <?php if (!empty($userData['avatar'])): ?>
                        <img src="<?= sanitize($userData['avatar']) ?>" alt="Avatar" id="avatar-img" />
                    <?php else: ?>
                        <span id="avatar-initials"><?= sanitize($initials) ?></span>
                    <?php endif; ?>
                </div>
                <div class="avatar-actions">
                    <form method="POST" enctype="multipart/form-data" id="form-avatar">
                        <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                        <input type="hidden" name="action" value="upload_avatar" />
                        <input type="file" name="avatar" id="input-avatar" accept="image/jpeg,image/png,image/webp,image/gif"
                               style="display:none" data-autosubmit />
                        <label for="input-avatar" class="btn-upload-label">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="14" height="14"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                            <?= !empty($userData['avatar']) ? 'Changer la photo' : 'Ajouter une photo' ?>
                        </label>
                    </form>
                    <?php if (!empty($userData['avatar'])): ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                            <input type="hidden" name="action" value="remove_avatar" />
                            <button type="submit" class="btn-remove-avatar">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" width="13" height="13"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                Supprimer
                            </button>
                        </form>
                    <?php endif; ?>
                    <p class="avatar-hint">JPG, PNG, WebP ou GIF · max 2 Mo</p>
                </div>
            </div>
        </div>

        <!-- Informations personnelles -->
        <div class="card full">
            <div class="card-title">Informations personnelles</div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                <input type="hidden" name="action" value="update_account" />
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">
                    <div class="form-group">
                        <label class="form-label" for="prenom">Prénom</label>
                        <input class="form-input" type="text" id="prenom" name="prenom" required value="<?= sanitize($userData['prenom']) ?>" />
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="nom">Nom</label>
                        <input class="form-input" type="text" id="nom" name="nom" required value="<?= sanitize($userData['nom']) ?>" />
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="email">E-mail</label>
                    <input class="form-input" type="email" id="email" name="email" required value="<?= sanitize($userData['email']) ?>" />
                </div>
                <div class="form-group">
                    <label class="form-label" for="current_password_email">Mot de passe actuel <span style="font-weight:400;opacity:.7;">(uniquement pour changer d'e-mail)</span></label>
                    <input class="form-input" type="password" id="current_password_email" name="current_password_email" autocomplete="current-password" />
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">
                    <div class="form-group">
                        <label class="form-label" for="phone">Téléphone</label>
                        <input class="form-input" type="tel" id="phone" name="phone" value="<?= sanitize($userData['phone'] ?? '') ?>" placeholder="06 00 00 00 00" />
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="company">Entreprise</label>
                        <input class="form-input" type="text" id="company" name="company" value="<?= sanitize($userData['company'] ?? '') ?>" />
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Identifiant de connexion</label>
                    <input class="form-input" type="text" value="<?= sanitize($userData['username']) ?>" readonly aria-readonly="true"
                           style="background:var(--c-light);color:var(--c-muted);cursor:not-allowed;" />
                </div>
                <div style="margin-top:20px;">
                    <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                </div>
            </form>
        </div>

        <!-- Changer le mot de passe -->
        <div class="card full">
            <div class="card-title">Changer le mot de passe</div>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
                <input type="hidden" name="action" value="change_password" />
                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:16px;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="old_password">Mot de passe actuel</label>
                        <input class="form-input" type="password" id="old_password" name="old_password" required autocomplete="current-password" />
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="new_password">Nouveau mot de passe</label>
                        <input class="form-input" type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password" />
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label class="form-label" for="confirm_password">Confirmer</label>
                        <input class="form-input" type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password" />
                    </div>
                </div>
                <div style="margin-top:20px;">
                    <button type="submit" class="btn btn-primary">Changer le mot de passe</button>
                </div>
            </form>
        </div>

    </div>
</main>

<script src="/assets/js/actions.js"></script>
<script src="/client/assets/portal.js"></script>
</body>
</html>
