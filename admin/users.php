<?php
/**
 * CodeBzh — Gestion des comptes utilisateurs (admin)
 * Réservé au rôle 'developer' pour des raisons de sécurité.
 *
 * Fonctionnalités :
 *  - Lister tous les comptes (clients + admins)
 *  - Modifier nom / prénom / email / téléphone / entreprise
 *  - Changer le rôle (client | marketing | developer)
 *  - Activer / désactiver un compte
 *  - Réinitialiser ou définir un mot de passe
 *  - Supprimer un compte (avec garde-fous)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireRole(['developer'], '/admin/login');

$user     = currentUser();
$initials = getInitials($user['prenom'], $user['nom']);
$pdo      = db();
$success  = '';
$error    = '';
$shownPassword = ''; // mot de passe généré, affiché une seule fois (échappé à l'affichage)

$VALID_ROLES = ['client', 'marketing', 'developer'];

// Helper : compter les developers actifs (sécurité anti-suppression du dernier dev)
function countActiveDevelopers(PDO $pdo, ?int $excludeId = null): int {
    $sql = "SELECT COUNT(*) FROM users WHERE role = 'developer' AND is_active = 1";
    $params = [];
    if ($excludeId !== null) { $sql .= " AND id != ?"; $params[] = $excludeId; }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

// ── Upload avatar (enctype multipart) ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['avatar']) && ($_POST['action'] ?? '') === 'upload_avatar') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token CSRF invalide.';
    } else {
        $targetId = (int)($_POST['id'] ?? 0);
        $file = $_FILES['avatar'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Erreur lors de l\'upload.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $error = 'L\'image ne doit pas dépasser 2 Mo.';
        } else {
            $allowedMimes = ['image/jpeg','image/png','image/webp','image/gif'];
            $mime = mime_content_type($file['tmp_name']);
            if (!in_array($mime, $allowedMimes, true)) {
                $error = 'Format non autorisé. Utilisez JPG, PNG, WebP ou GIF.';
            } else {
                $ext = match($mime) {
                    'image/jpeg' => 'jpg', 'image/png' => 'png',
                    'image/webp' => 'webp', 'image/gif' => 'gif', default => 'jpg'
                };
                $dir = dirname(__DIR__) . '/uploads/avatars/';
                if (!is_dir($dir)) { mkdir($dir, 0755, true); }
                $filename = 'avatar_' . $targetId . '_' . time() . '.' . $ext;
                if (move_uploaded_file($file['tmp_name'], $dir . $filename)) {
                    $stmt = $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                    $stmt->execute(['/uploads/avatars/' . $filename, $targetId]);
                    if ($targetId === $user['id']) { $_SESSION['user_avatar'] = '/uploads/avatars/' . $filename; }
                    $success = 'Photo de profil mise à jour.';
                } else {
                    $error = 'Impossible de sauvegarder le fichier.';
                }
            }
        }
    }
}

// ── Actions POST ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token CSRF invalide. Rechargez la page.';
    } else {
        $action = $_POST['action'] ?? '';
        $targetId = (int)($_POST['id'] ?? 0);

        // Charger la cible
        $target = null;
        if ($targetId > 0) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$targetId]);
            $target = $stmt->fetch();
        }

        if (!$target && $action !== 'create') {
            $error = 'Utilisateur introuvable.';
        } else {
            try {
                if ($action === 'update_profile') {
                    $prenom  = trim($_POST['prenom']  ?? '');
                    $nom     = trim($_POST['nom']     ?? '');
                    $email   = trim($_POST['email']   ?? '');
                    $phone   = trim($_POST['phone']   ?? '');
                    $company = trim($_POST['company'] ?? '');

                    if (empty($prenom) || empty($nom) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('Prénom, nom et e-mail valide sont requis.');
                    }
                    // Email unique
                    $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                    $chk->execute([$email, $targetId]);
                    if ($chk->fetch()) {
                        throw new RuntimeException('Cette adresse e-mail est déjà utilisée par un autre compte.');
                    }
                    $stmt = $pdo->prepare("UPDATE users SET prenom = ?, nom = ?, email = ?, phone = ?, company = ? WHERE id = ?");
                    $stmt->execute([$prenom, $nom, $email, $phone ?: null, $company ?: null, $targetId]);
                    $success = "Profil de {$prenom} {$nom} mis à jour.";

                    // Si on vient de modifier son propre profil, rafraîchir la session
                    if ($targetId === $user['id']) {
                        $_SESSION['user_prenom']  = $prenom;
                        $_SESSION['user_nom']     = $nom;
                        $_SESSION['user_email']   = $email;
                        $_SESSION['user_company'] = $company;
                    }
                }

                elseif ($action === 'change_password') {
                    $newPassword = $_POST['new_password'] ?? '';
                    $generate    = isset($_POST['generate']);

                    if ($generate) {
                        $newPassword = function_exists('generatePassword')
                            ? generatePassword(14)
                            : substr(bin2hex(random_bytes(8)), 0, 14);
                    }

                    if (strlen($newPassword) < 8) {
                        throw new RuntimeException('Le mot de passe doit faire au minimum 8 caractères.');
                    }
                    $hash = hashPassword($newPassword);
                    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    $stmt->execute([$hash, $targetId]);
                    if ($targetId === $user['id']) { refreshPasswordFingerprint($hash); }
                    $success = "Mot de passe mis à jour pour {$target['prenom']} {$target['nom']}.";
                    if ($generate) { $shownPassword = $newPassword; }
                }

                elseif ($action === 'change_role') {
                    $newRole = $_POST['role'] ?? '';
                    if (!in_array($newRole, $VALID_ROLES, true)) {
                        throw new RuntimeException('Rôle invalide.');
                    }
                    // Garde-fou : ne pas se rétrograder soi-même si on est le dernier developer actif
                    if ($targetId === $user['id'] && $target['role'] === 'developer' && $newRole !== 'developer'
                        && countActiveDevelopers($pdo, $targetId) === 0) {
                        throw new RuntimeException('Impossible : vous êtes le dernier développeur actif. Promouvez d\'abord un autre compte.');
                    }
                    $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
                    $stmt->execute([$newRole, $targetId]);
                    $success = "Rôle de {$target['prenom']} {$target['nom']} changé en « {$newRole} ».";
                    if ($targetId === $user['id']) { $_SESSION['user_role'] = $newRole; }
                }

                elseif ($action === 'toggle_active') {
                    $newActive = (int)$target['is_active'] === 1 ? 0 : 1;
                    // Garde-fou : ne pas se désactiver soi-même
                    if ($targetId === $user['id'] && $newActive === 0) {
                        throw new RuntimeException('Vous ne pouvez pas désactiver votre propre compte.');
                    }
                    // Garde-fou : ne pas désactiver le dernier developer actif
                    if ($newActive === 0 && $target['role'] === 'developer'
                        && countActiveDevelopers($pdo, $targetId) === 0) {
                        throw new RuntimeException('Impossible : ce compte est le dernier développeur actif.');
                    }
                    $stmt = $pdo->prepare("UPDATE users SET is_active = ? WHERE id = ?");
                    $stmt->execute([$newActive, $targetId]);
                    $success = $newActive ? "Compte de {$target['prenom']} {$target['nom']} réactivé." : "Compte de {$target['prenom']} {$target['nom']} désactivé.";
                }

                elseif ($action === 'delete') {
                    if ($targetId === $user['id']) {
                        throw new RuntimeException('Vous ne pouvez pas supprimer votre propre compte.');
                    }
                    if ($target['role'] === 'developer' && countActiveDevelopers($pdo, $targetId) === 0) {
                        throw new RuntimeException('Impossible : ce compte est le dernier développeur actif.');
                    }
                    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                    $stmt->execute([$targetId]);
                    $success = "Compte de {$target['prenom']} {$target['nom']} supprimé définitivement.";
                }

                elseif ($action === 'create') {
                    $prenom   = trim($_POST['prenom']  ?? '');
                    $nom      = trim($_POST['nom']     ?? '');
                    $email    = trim($_POST['email']   ?? '');
                    $phone    = trim($_POST['phone']   ?? '');
                    $company  = trim($_POST['company'] ?? '');
                    $role     = $_POST['role']         ?? 'client';
                    $password = $_POST['new_password'] ?? '';
                    $generate = isset($_POST['generate']);

                    if (empty($prenom) || empty($nom) || empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('Prénom, nom et e-mail valide sont requis.');
                    }
                    if (!in_array($role, $VALID_ROLES, true)) {
                        throw new RuntimeException('Rôle invalide.');
                    }
                    $chk = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                    $chk->execute([$email]);
                    if ($chk->fetch()) {
                        throw new RuntimeException('Cette adresse e-mail est déjà utilisée.');
                    }
                    if ($generate || strlen($password) < 8) {
                        $password = function_exists('generatePassword')
                            ? generatePassword(14)
                            : substr(bin2hex(random_bytes(8)), 0, 14);
                        $generate = true;
                    }
                    $username = function_exists('generateUniqueUsername')
                        ? generateUniqueUsername($prenom, $nom)
                        : strtolower(preg_replace('/[^a-z0-9]/i', '', $prenom . $nom)) . random_int(10, 999);
                    $hash = hashPassword($password);
                    // must_change_password=1 pour les clients (ils devront changer au premier login)
                    // La colonne est ajoutée par la migration 001_forgot_password.sql
                    $mustChange = ($role === 'client') ? 1 : 0;
                    try {
                        $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, role, prenom, nom, phone, company, is_active, must_change_password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)");
                        $stmt->execute([$username, $email, $hash, $role, $prenom, $nom, $phone ?: null, $company ?: null, $mustChange]);
                    } catch (PDOException $e2) {
                        // Fallback si la colonne must_change_password n'existe pas encore (avant migration)
                        $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, role, prenom, nom, phone, company, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
                        $stmt->execute([$username, $email, $hash, $role, $prenom, $nom, $phone ?: null, $company ?: null]);
                    }
                    $success = "Compte créé : {$prenom} {$nom} ({$role}).";
                    $shownPassword = $password;
                }

                else {
                    $error = 'Action inconnue.';
                }
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            } catch (PDOException $e) {
                $error = 'Erreur base de données.';
            }
        }
    }
}

// ── Liste des comptes ────────────────────────────────────────────────────────
$filterRole = $_GET['role'] ?? '';
$where = ['1=1']; $params = [];
if (in_array($filterRole, $VALID_ROLES, true)) { $where[] = 'role = ?'; $params[] = $filterRole; }
$whereSql = implode(' AND ', $where);
$stmt = $pdo->prepare("SELECT id, username, email, role, prenom, nom, phone, company, is_active, last_login, created_at FROM users WHERE {$whereSql} ORDER BY role = 'developer' DESC, role = 'marketing' DESC, created_at DESC");
$stmt->execute($params);
$accounts = $stmt->fetchAll();

$counts = [];
foreach ($pdo->query("SELECT role, COUNT(*) AS n FROM users GROUP BY role") as $r) { $counts[$r['role']] = (int)$r['n']; }
$totalAll = array_sum($counts);
$activeDevs = countActiveDevelopers($pdo);
$csrfToken = csrfToken();

// Édition d'un compte précis ?
$editId  = (int)($_GET['edit'] ?? 0);
$editRow = null;
if ($editId > 0) {
    foreach ($accounts as $a) { if ((int)$a['id'] === $editId) { $editRow = $a; break; } }
}

function roleLabel(string $r): string {
    return match($r) {
        'developer' => 'Développeur',
        'marketing' => 'Marketing',
        'client'    => 'Client',
        default     => $r,
    };
}
function roleColor(string $r): string {
    return match($r) {
        'developer' => 'background:#ede9fe;color:#6d28d9',
        'marketing' => 'background:#fef3c7;color:#b45309',
        'client'    => 'background:#e0f2fe;color:#0369a1',
        default     => 'background:#f3f4f6;color:#374151',
    };
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Comptes — Admin CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/admin/assets/admin.css" />
    <style>
      .users-toolbar { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:1rem; }
      .users-toolbar .pill { padding:4px 10px; border-radius:99px; font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; cursor:pointer; border:1px solid var(--c-border); background:#fff; color:var(--c-muted); }
      .users-toolbar .pill.active { background:var(--c-purple); color:#fff; border-color:var(--c-purple); }
      .role-pill { display:inline-block; font-size:10px; font-weight:800; padding:3px 9px; border-radius:99px; letter-spacing:.06em; text-transform:uppercase; }
      .row-self { background: rgba(124,58,237,0.04); }
      .pf-thumb { width:34px; height:34px; border-radius:50%; background:var(--c-purple); color:#fff; font-size:11px; font-weight:700; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
      .actions-cell { display:flex; gap:6px; flex-wrap:wrap; }
      .danger-btn { background:#fee2e2; color:#b91c1c; }
      .edit-card { display:grid; grid-template-columns:1fr; gap:1rem; margin-bottom:1.5rem; }
      @media (min-width: 980px) { .edit-card { grid-template-columns: 1fr 1fr; } }
      .edit-card .panel { background:#fff; border:1px solid var(--c-border); border-radius:10px; padding:1.25rem; }
      .edit-card h3 { font-size:14px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:var(--c-text); margin-bottom:.85rem; }
      .form-grid { display:grid; grid-template-columns:1fr 1fr; gap:.85rem; }
      .form-grid label { display:flex; flex-direction:column; gap:4px; font-size:13px; font-weight:600; color:var(--c-text); }
      .form-grid label.full { grid-column:1 / -1; }
      .form-grid input, .form-grid select { font:inherit; padding:9px 12px; border:1px solid var(--c-border); border-radius:7px; background:#fff; color:var(--c-text); width:100%; }
      .danger-zone { border:1px solid #fecaca; background:#fff5f5; border-radius:10px; padding:1.25rem; margin-top:1rem; }
      .danger-zone h3 { color:#b91c1c; }
      .alert.alert-info { background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe; padding:.85rem 1rem; border-radius:8px; font-size:13px; margin-bottom:1rem; }
    </style>
</head>
<body>
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-logo"><a href="/admin/dashboard"><span class="logo-mark">CodeBzh</span></a><div class="admin-tag">Administration</div></div>
    <div class="sidebar-user"><div class="av"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div><div><div class="su-name"><?= sanitize($user['prenom'] . ' ' . $user['nom']) ?></div><div class="su-role"><?= roleLabel($user['role']) ?></div></div></div>
    <nav class="sidebar-nav">
        <div class="nav-section-title">Principal</div>
        <a href="/admin/dashboard">Tableau de bord</a>
        <a href="/admin/clients">Clients</a>
        <a href="/admin/projects">Projets</a>
        <a href="/admin/portfolio">Portfolio (site)</a>
        <a href="/admin/messages">Messages</a>
        <?php if ($user['role'] === 'developer'): ?>
            <a href="/admin/finance">Finances</a>
            <a href="/admin/users" class="active">Comptes</a>
        <?php endif; ?>
        <a href="/admin/portfolio">Portfolio</a>
        <div class="nav-section-title">Compte</div>
        <a href="/admin/settings">Paramètres</a>
    </nav>
    <div class="sidebar-footer"><a href="/admin/logout">Déconnexion</a></div>
</aside>

<header class="admin-topbar">
    <button class="btn-hamburger" id="btn-menu">☰</button>
    <div class="topbar-breadcrumb"><strong>Gestion des comptes</strong></div>
    <div class="topbar-actions">
        <div class="topbar-avatar"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div>
    </div>
</header>

<main class="admin-content">
    <div class="content-inner">
        <div class="page-header" style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;">
            <div>
                <h1>Comptes</h1>
                <p><?= $totalAll ?> compte<?= $totalAll>1?'s':'' ?> · <?= $counts['developer'] ?? 0 ?> dev · <?= $counts['marketing'] ?? 0 ?> marketing · <?= $counts['client'] ?? 0 ?> client<?= ($counts['client']??0)>1?'s':'' ?></p>
            </div>
            <button class="btn btn-primary" data-modal="modal-new-user">+ Nouveau compte</button>
        </div>

        <?php if ($success): ?><div class="alert alert-success"><?= sanitize($success) ?><?php if ($shownPassword !== ''): ?> Mot de passe : <strong><?= sanitize($shownPassword) ?></strong> (notez-le, il ne sera plus affiché).<?php endif; ?></div><?php endif; ?>
        <?php if ($error):   ?><div class="alert alert-error"><?= sanitize($error) ?></div><?php endif; ?>

        <?php if ($activeDevs <= 1): ?>
            <div class="alert alert-info">
                ℹ️ Il n'y a qu'<strong>un seul développeur actif</strong> sur la plateforme.
                Pour des raisons de sécurité, ce compte ne peut pas être désactivé, supprimé ou rétrogradé.
                Pensez à promouvoir un second compte développeur de confiance.
            </div>
        <?php endif; ?>

        <?php if ($editRow): ?>
            <!-- ── Panneau d'édition d'un compte ── -->
            <div class="edit-card">
                <!-- Profil -->
                <div class="panel">
                    <h3>Profil</h3>

                    <!-- Avatar -->
                    <div style="display:flex;align-items:center;gap:14px;margin-bottom:1.25rem;padding-bottom:1.25rem;border-bottom:1px solid var(--c-border);">
                        <?php if (!empty($editRow['avatar'])): ?>
                            <img src="<?= sanitize($editRow['avatar']) ?>" alt="Avatar" style="width:56px;height:56px;border-radius:50%;object-fit:cover;border:2px solid var(--c-border);" />
                        <?php else: ?>
                            <div class="pf-thumb" style="width:56px;height:56px;font-size:18px;"><?= sanitize(getInitials($editRow['prenom'], $editRow['nom'])) ?></div>
                        <?php endif; ?>
                        <form method="POST" enctype="multipart/form-data" style="flex:1;">
                            <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>" />
                            <input type="hidden" name="action" value="upload_avatar" />
                            <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>" />
                            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                                <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" style="font:inherit;font-size:12px;color:var(--c-text);flex:1;min-width:0;" />
                                <button class="btn btn-sm btn-secondary" type="submit">Mettre à jour</button>
                            </div>
                            <p style="font-size:11px;color:var(--c-muted);margin-top:4px;">JPG, PNG, WebP — max 2 Mo</p>
                        </form>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>" />
                        <input type="hidden" name="action" value="update_profile" />
                        <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>" />
                        <div class="form-grid">
                            <label>Prénom *<input type="text" name="prenom" required value="<?= sanitize($editRow['prenom']) ?>" /></label>
                            <label>Nom *<input type="text" name="nom" required value="<?= sanitize($editRow['nom']) ?>" /></label>
                            <label class="full">E-mail *<input type="email" name="email" required value="<?= sanitize($editRow['email']) ?>" /></label>
                            <label>Téléphone<input type="tel" name="phone" value="<?= sanitize($editRow['phone'] ?? '') ?>" /></label>
                            <label>Entreprise<input type="text" name="company" value="<?= sanitize($editRow['company'] ?? '') ?>" /></label>
                        </div>
                        <div style="margin-top:1rem; display:flex; gap:8px;">
                            <button class="btn btn-primary" type="submit">Enregistrer</button>
                            <a href="/admin/users" class="btn btn-secondary">Retour à la liste</a>
                        </div>
                    </form>
                </div>

                <!-- Sécurité -->
                <div class="panel">
                    <h3>Sécurité</h3>

                    <!-- Rôle -->
                    <form method="POST" style="margin-bottom:1.25rem;">
                        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>" />
                        <input type="hidden" name="action" value="change_role" />
                        <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>" />
                        <label style="display:flex; flex-direction:column; gap:4px; font-size:13px; font-weight:600;">
                            Rôle
                            <select name="role" style="font:inherit; padding:9px 12px; border:1px solid var(--c-border); border-radius:7px;">
                                <?php foreach ($VALID_ROLES as $r): ?>
                                    <option value="<?= $r ?>" <?= $editRow['role']===$r?'selected':'' ?>><?= roleLabel($r) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button class="btn btn-secondary" type="submit" style="margin-top:.65rem;">Modifier le rôle</button>
                    </form>

                    <!-- Statut -->
                    <form method="POST" style="margin-bottom:1.25rem;" onsubmit="return confirm('<?= (int)$editRow['is_active']===1?'Désactiver':'Réactiver' ?> ce compte ?');">
                        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>" />
                        <input type="hidden" name="action" value="toggle_active" />
                        <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>" />
                        <div style="font-size:13px;font-weight:600;margin-bottom:6px;">Statut du compte</div>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <span class="role-pill" style="<?= (int)$editRow['is_active']===1 ? 'background:#dcfce7;color:#15803d' : 'background:#fee2e2;color:#b91c1c' ?>">
                                <?= (int)$editRow['is_active']===1 ? 'Actif' : 'Désactivé' ?>
                            </span>
                            <button class="btn btn-sm <?= (int)$editRow['is_active']===1 ? 'danger-btn' : 'btn-primary' ?>" type="submit">
                                <?= (int)$editRow['is_active']===1 ? 'Désactiver' : 'Réactiver' ?>
                            </button>
                        </div>
                    </form>

                    <!-- Mot de passe -->
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>" />
                        <input type="hidden" name="action" value="change_password" />
                        <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>" />
                        <label style="display:flex; flex-direction:column; gap:4px; font-size:13px; font-weight:600;">
                            Nouveau mot de passe
                            <input type="text" name="new_password" placeholder="8 caractères min. — laissez vide pour en générer un" autocomplete="new-password" style="font:inherit; padding:9px 12px; border:1px solid var(--c-border); border-radius:7px;" />
                        </label>
                        <div style="display:flex; gap:8px; margin-top:.65rem;">
                            <button class="btn btn-primary" type="submit">Définir</button>
                            <button class="btn btn-secondary" type="submit" name="generate" value="1">Générer un mot de passe</button>
                        </div>
                    </form>

                    <!-- Zone dangereuse -->
                    <?php if ((int)$editRow['id'] !== $user['id']): ?>
                    <div class="danger-zone">
                        <h3>Zone dangereuse</h3>
                        <p style="font-size:13px;color:var(--c-muted);margin-bottom:.75rem;">
                            La suppression est irréversible. Tous les projets, messages et données liés à ce compte seront supprimés en cascade.
                        </p>
                        <form method="POST" onsubmit="return confirm('Supprimer définitivement le compte de <?= sanitize($editRow['prenom'].' '.$editRow['nom']) ?> ? Cette action est IRRÉVERSIBLE.');">
                            <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>" />
                            <input type="hidden" name="action" value="delete" />
                            <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>" />
                            <button class="btn danger-btn" type="submit">Supprimer définitivement le compte</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- ── Filtres ── -->
        <div class="users-toolbar">
            <a href="/admin/users" class="pill <?= $filterRole===''?'active':'' ?>">Tous (<?= $totalAll ?>)</a>
            <?php foreach ($VALID_ROLES as $r): ?>
                <a href="?role=<?= $r ?>" class="pill <?= $filterRole===$r?'active':'' ?>"><?= roleLabel($r) ?> (<?= $counts[$r] ?? 0 ?>)</a>
            <?php endforeach; ?>
        </div>

        <!-- ── Liste ── -->
        <div class="card">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Compte</th>
                            <th>E-mail</th>
                            <th>Rôle</th>
                            <th>Statut</th>
                            <th>Dernière connexion</th>
                            <th>Inscription</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($accounts as $a):
                            $isSelf = (int)$a['id'] === $user['id'];
                        ?>
                            <tr class="<?= $isSelf?'row-self':'' ?>">
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px;">
                                        <?php if (!empty($a['avatar'])): ?>
                                            <img src="<?= sanitize($a['avatar']) ?>" alt="" style="width:34px;height:34px;border-radius:50%;object-fit:cover;flex-shrink:0;" />
                                        <?php else: ?>
                                            <div class="pf-thumb"><?= sanitize(getInitials($a['prenom'], $a['nom'])) ?></div>
                                        <?php endif; ?>
                                        <div>
                                            <div style="font-weight:600;">
                                                <?= sanitize($a['prenom'].' '.$a['nom']) ?>
                                                <?php if ($isSelf): ?><span style="font-size:10px;color:var(--c-purple);font-weight:700;">(vous)</span><?php endif; ?>
                                            </div>
                                            <?php if (!empty($a['company'])): ?><div style="font-size:11px;color:var(--c-muted);"><?= sanitize($a['company']) ?></div><?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><?= sanitize($a['email']) ?></td>
                                <td><span class="role-pill" style="<?= roleColor($a['role']) ?>"><?= roleLabel($a['role']) ?></span></td>
                                <td>
                                    <span class="role-pill" style="<?= (int)$a['is_active']===1 ? 'background:#dcfce7;color:#15803d' : 'background:#fee2e2;color:#b91c1c' ?>">
                                        <?= (int)$a['is_active']===1 ? 'Actif' : 'Désactivé' ?>
                                    </span>
                                </td>
                                <td style="font-size:12px;color:var(--c-muted);"><?= !empty($a['last_login']) ? formatDate($a['last_login']) : '—' ?></td>
                                <td style="font-size:12px;color:var(--c-muted);"><?= formatDate($a['created_at']) ?></td>
                                <td>
                                    <div class="actions-cell">
                                        <a href="?edit=<?= (int)$a['id'] ?>" class="btn btn-sm btn-secondary">Gérer</a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($accounts)): ?>
                            <tr><td colspan="7" style="text-align:center;color:var(--c-muted);padding:2rem;">Aucun compte avec ce filtre.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- Modal nouveau compte -->
<div class="modal-backdrop" id="modal-new-user">
    <div class="modal">
        <div class="modal-header">
            <h2 class="modal-title">Nouveau compte</h2>
            <button class="modal-close" data-modal-close="modal-new-user">×</button>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>" />
            <input type="hidden" name="action" value="create" />
            <div class="form-row">
                <div class="form-group"><label class="form-label">Prénom *</label><input type="text" name="prenom" class="form-input" required /></div>
                <div class="form-group"><label class="form-label">Nom *</label><input type="text" name="nom" class="form-input" required /></div>
            </div>
            <div class="form-group"><label class="form-label">E-mail *</label><input type="email" name="email" class="form-input" required /></div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Téléphone</label><input type="tel" name="phone" class="form-input" /></div>
                <div class="form-group"><label class="form-label">Entreprise</label><input type="text" name="company" class="form-input" /></div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Rôle *</label>
                    <select name="role" class="form-input">
                        <?php foreach ($VALID_ROLES as $r): ?>
                            <option value="<?= $r ?>"><?= roleLabel($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Mot de passe</label>
                    <input type="text" name="new_password" class="form-input" placeholder="Vide = généré automatiquement" />
                </div>
            </div>
            <p style="font-size:12px;color:var(--c-muted);margin-bottom:16px;">
                Si le mot de passe est laissé vide, un mot de passe sécurisé sera généré et affiché immédiatement après la création (à transmettre au nouveau compte).
            </p>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="modal-new-user">Annuler</button>
                <button type="submit" class="btn btn-primary">Créer le compte</button>
            </div>
        </form>
    </div>
</div>

<script src="/admin/assets/admin.js"></script>
<script>
  document.getElementById('btn-menu')?.addEventListener('click', () => {
    document.getElementById('admin-sidebar')?.classList.toggle('open');
    document.getElementById('sidebar-overlay')?.classList.toggle('open');
  });
</script>
</body>
</html>
