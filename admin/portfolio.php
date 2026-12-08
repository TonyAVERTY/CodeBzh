<?php
/**
 * CodeBzh — Gestion du portfolio public
 * CRUD des réalisations affichées sur la page d'accueil.
 * Réponse JSON si $_POST['_ajax'] = '1'.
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

// Auto-migration légère
$pdo->exec("
    CREATE TABLE IF NOT EXISTS portfolio_projects (
        id            INT(11)      NOT NULL AUTO_INCREMENT,
        nom           VARCHAR(200) NOT NULL,
        description   TEXT         DEFAULT NULL,
        link          VARCHAR(500) NOT NULL,
        image         VARCHAR(500) DEFAULT NULL,
        display_order INT(11)      NOT NULL DEFAULT 0,
        is_active     TINYINT(1)   NOT NULL DEFAULT 1,
        created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

// ── Helper upload image ────────────────────────────────────────────────────────
$uploadDir = dirname(__DIR__) . '/uploads/portfolio';
if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0755, true); }

$handleUpload = function (array $file) use ($uploadDir): ?string {
    if (empty($file['name']) || $file['error'] !== UPLOAD_ERR_OK) return null;
    if ($file['size'] > 5 * 1024 * 1024) return null;
    $allowed = ['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset($allowed[$ext])) return null;
    $dest = $uploadDir . '/' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dest)) return null;
    return '/uploads/portfolio/' . basename($dest);
};

// ── Actions POST (réponse JSON si _ajax=1) ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = ($_POST['_ajax'] ?? '') === '1';

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        if ($isAjax) { jsonResponse(['success' => false, 'message' => 'Token CSRF invalide.'], 403); }
        $error = 'Token CSRF invalide.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'create') {
            $nom    = trim($_POST['nom']  ?? '');
            $desc   = trim($_POST['description'] ?? '');
            $link   = trim($_POST['link'] ?? '');
            $order  = (int)($_POST['display_order'] ?? 0);
            $active = isset($_POST['is_active']) ? 1 : 0;

            if (empty($nom) || empty($link)) {
                if ($isAjax) jsonResponse(['success' => false, 'message' => 'Nom et lien sont requis.']);
                $error = 'Nom et lien sont requis.';
            } elseif (!filter_var($link, FILTER_VALIDATE_URL)) {
                if ($isAjax) jsonResponse(['success' => false, 'message' => 'URL invalide.']);
                $error = 'URL invalide.';
            } else {
                $img = !empty($_FILES['image']) ? $handleUpload($_FILES['image']) : null;
                $pdo->prepare("INSERT INTO portfolio_projects (nom,description,link,image,display_order,is_active) VALUES (?,?,?,?,?,?)")
                    ->execute([$nom, $desc ?: null, $link, $img, $order, $active]);
                $newId = (int)$pdo->lastInsertId();
                if ($isAjax) {
                    $row = $pdo->prepare("SELECT * FROM portfolio_projects WHERE id=?")->execute([$newId]) ? null : null;
                    $stmt = $pdo->prepare("SELECT * FROM portfolio_projects WHERE id=?");
                    $stmt->execute([$newId]);
                    jsonResponse(['success' => true, 'message' => 'Réalisation ajoutée.', 'project' => $stmt->fetch()]);
                }
                $_SESSION['pf_success'] = "« {$nom} » ajouté au portfolio.";
                header('Location: /admin/portfolio'); exit;
            }

        } elseif ($action === 'update') {
            $id     = (int)($_POST['id'] ?? 0);
            $nom    = trim($_POST['nom']  ?? '');
            $desc   = trim($_POST['description'] ?? '');
            $link   = trim($_POST['link'] ?? '');
            $order  = (int)($_POST['display_order'] ?? 0);
            $active = isset($_POST['is_active']) ? 1 : 0;
            $rmImg  = isset($_POST['remove_image']);

            if ($id <= 0 || empty($nom) || empty($link)) {
                if ($isAjax) jsonResponse(['success' => false, 'message' => 'Données invalides.']);
                $error = 'Données invalides.';
            } else {
                $cur = $pdo->prepare("SELECT image FROM portfolio_projects WHERE id=?");
                $cur->execute([$id]); $row = $cur->fetch();
                $img = $row['image'] ?? null;
                if ($rmImg) $img = null;
                if (!empty($_FILES['image']['name'])) { $ni = $handleUpload($_FILES['image']); if ($ni) $img = $ni; }

                $pdo->prepare("UPDATE portfolio_projects SET nom=?,description=?,link=?,image=?,display_order=?,is_active=? WHERE id=?")
                    ->execute([$nom, $desc ?: null, $link, $img, $order, $active, $id]);
                if ($isAjax) {
                    $stmt = $pdo->prepare("SELECT * FROM portfolio_projects WHERE id=?");
                    $stmt->execute([$id]);
                    jsonResponse(['success' => true, 'message' => 'Réalisation mise à jour.', 'project' => $stmt->fetch()]);
                }
                $_SESSION['pf_success'] = 'Réalisation mise à jour.';
                header('Location: /admin/portfolio'); exit;
            }

        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare("DELETE FROM portfolio_projects WHERE id=?")->execute([$id]);
                if ($isAjax) jsonResponse(['success' => true, 'message' => 'Réalisation supprimée.']);
                $_SESSION['pf_success'] = 'Réalisation supprimée.';
            }
            header('Location: /admin/portfolio'); exit;

        } elseif ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare("UPDATE portfolio_projects SET is_active = 1 - is_active WHERE id=?")->execute([$id]);
                $stmt = $pdo->prepare("SELECT is_active FROM portfolio_projects WHERE id=?");
                $stmt->execute([$id]); $r = $stmt->fetch();
                if ($isAjax) jsonResponse(['success' => true, 'is_active' => (int)$r['is_active']]);
            }
            header('Location: /admin/portfolio'); exit;
        }
    }
}

// ── Lecture liste ──────────────────────────────────────────────────────────────
$rows = $pdo->query("SELECT * FROM portfolio_projects ORDER BY display_order ASC, created_at DESC")->fetchAll();
$csrfToken = csrfToken();

$flashSuccess = '';
if (!empty($_SESSION['pf_success'])) {
    $flashSuccess = $_SESSION['pf_success'];
    unset($_SESSION['pf_success']);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Portfolio — Admin CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/admin/assets/admin.css" />
    <style>
        /* ── Portfolio grid ── */
        .pf-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 18px;
        }
        .pf-card {
            background: #fff;
            border: 1px solid var(--c-border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            transition: box-shadow .2s, transform .2s;
        }
        .pf-card:hover { box-shadow: var(--shadow-md); transform: translateY(-2px); }

        .pf-card__thumb {
            height: 160px;
            background: linear-gradient(135deg, rgba(124,58,237,.15), rgba(225,29,72,.1));
            overflow: hidden;
            position: relative;
            flex-shrink: 0;
        }
        .pf-card__thumb img {
            width: 100%; height: 100%;
            object-fit: cover; object-position: top center;
            display: block;
        }
        .pf-card__thumb-placeholder {
            width: 100%; height: 100%;
            display: flex; align-items: center; justify-content: center;
            flex-direction: column; gap: 8px;
            color: var(--c-muted); font-size: 12px; font-weight: 600;
        }
        .pf-card__thumb-placeholder svg { opacity: .3; }

        .pf-card__badge {
            position: absolute; top: 10px; right: 10px;
            font-size: 10px; font-weight: 800;
            padding: 3px 9px; border-radius: 20px;
            text-transform: uppercase; letter-spacing: .05em;
            backdrop-filter: blur(8px);
        }
        .pf-card__badge.on  { background: rgba(5,150,105,.15); color: #059669; border: 1px solid rgba(5,150,105,.25); }
        .pf-card__badge.off { background: rgba(185,28,28,.12); color: #b91c1c; border: 1px solid rgba(185,28,28,.2); }

        .pf-card__order {
            position: absolute; top: 10px; left: 10px;
            width: 24px; height: 24px; border-radius: 50%;
            background: rgba(0,0,0,.45); backdrop-filter: blur(4px);
            color: #fff; font-size: 11px; font-weight: 700;
            display: flex; align-items: center; justify-content: center;
        }

        .pf-card__body { padding: 14px 16px; flex: 1; display: flex; flex-direction: column; gap: 6px; }
        .pf-card__name { font-weight: 700; font-size: 14px; color: var(--c-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pf-card__link { font-size: 12px; color: var(--c-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pf-card__desc { font-size: 12px; color: var(--c-muted); line-height: 1.5; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }

        .pf-card__footer {
            padding: 10px 16px;
            border-top: 1px solid var(--c-border);
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
        }

        /* ── Canvas drawer ── */
        .canvas-overlay {
            position: fixed; inset: 0;
            background: rgba(11,9,23,.5);
            backdrop-filter: blur(3px);
            z-index: 200;
            opacity: 0; pointer-events: none;
            transition: opacity .25s ease;
        }
        .canvas-overlay.open { opacity: 1; pointer-events: all; }

        .canvas-drawer {
            position: fixed;
            top: 0; right: 0; bottom: 0;
            width: 480px; max-width: 100vw;
            background: #fff;
            box-shadow: -8px 0 40px rgba(0,0,0,.15);
            z-index: 201;
            display: flex; flex-direction: column;
            transform: translateX(100%);
            transition: transform .3s cubic-bezier(.4,0,.2,1);
        }
        .canvas-drawer.open { transform: translateX(0); }

        .canvas-hd {
            padding: 18px 20px;
            border-bottom: 1px solid var(--c-border);
            display: flex; align-items: center; justify-content: space-between;
            flex-shrink: 0;
            background: var(--c-dark);
        }
        .canvas-hd h2 { font-size: 15px; font-weight: 700; color: #fff; }
        .canvas-hd p  { font-size: 12px; color: rgba(255,255,255,.45); margin-top: 2px; }
        .canvas-close {
            width: 30px; height: 30px;
            background: rgba(255,255,255,.1); border: none; border-radius: 6px;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            color: rgba(255,255,255,.6); transition: background .15s; flex-shrink: 0;
        }
        .canvas-close:hover { background: rgba(255,255,255,.2); color: #fff; }

        .canvas-body {
            flex: 1; overflow-y: auto;
            padding: 20px;
            display: flex; flex-direction: column; gap: 16px;
        }

        .canvas-ft {
            padding: 14px 20px;
            border-top: 1px solid var(--c-border);
            display: flex; gap: 8px; justify-content: flex-end;
            flex-shrink: 0;
        }

        /* ── Form elements ── */
        .fg { display: flex; flex-direction: column; gap: 5px; }
        .fg label { font-size: 13px; font-weight: 700; color: var(--c-text); }
        .fg .hint  { font-size: 11px; color: var(--c-muted); margin-top: -2px; }
        .fg input[type="text"],
        .fg input[type="url"],
        .fg input[type="number"],
        .fg textarea {
            font: inherit; padding: 9px 12px;
            border: 1.5px solid var(--c-border);
            border-radius: 8px;
            background: var(--c-light); color: var(--c-text);
            width: 100%; transition: border-color .15s;
            font-size: 14px;
        }
        .fg input:focus, .fg textarea:focus { border-color: var(--c-purple); background: #fff; outline: none; }
        .fg textarea { min-height: 80px; resize: vertical; line-height: 1.55; }
        .fg input[type="file"] { font: inherit; font-size: 12px; }
        .fg-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .check-row { display: flex; align-items: center; gap: 8px; cursor: pointer; }
        .check-row input[type="checkbox"] { width: 16px; height: 16px; cursor: pointer; accent-color: var(--c-purple); }
        .check-row span { font-size: 13px; font-weight: 600; color: var(--c-text); }

        /* ── Image preview ── */
        .img-preview {
            width: 100%; height: 140px;
            background: var(--c-light);
            border: 1.5px dashed var(--c-border);
            border-radius: 8px;
            overflow: hidden;
            display: flex; align-items: center; justify-content: center;
            color: var(--c-muted); font-size: 12px;
            position: relative;
        }
        .img-preview img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .img-preview-remove {
            position: absolute; top: 6px; right: 6px;
            background: rgba(225,29,72,.9); color: #fff;
            border: none; border-radius: 50%;
            width: 22px; height: 22px; font-size: 13px;
            cursor: pointer; display: none; align-items: center; justify-content: center;
        }
        .img-preview:hover .img-preview-remove { display: flex; }

        /* ── Empty state ── */
        .empty-pf {
            text-align: center; padding: 60px 20px;
            background: #fff; border-radius: var(--radius);
            border: 1px dashed var(--c-border);
        }
        .empty-pf svg { color: var(--c-purple); opacity: .3; margin: 0 auto 12px; display: block; }
        .empty-pf h3 { font-size: 15px; font-weight: 700; margin-bottom: 6px; }
        .empty-pf p  { font-size: 13px; color: var(--c-muted); }

        /* ── Buttons ── */
        .btn        { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 7px; font: 600 13px/1 inherit; cursor: pointer; border: none; text-decoration: none; transition: all .15s; }
        .btn-primary{ background: var(--c-purple); color: #fff; }
        .btn-primary:hover { background: #6d28d9; }
        .btn-secondary { background: var(--c-light); color: var(--c-text); border: 1px solid var(--c-border); }
        .btn-secondary:hover { background: #e9e8f5; }
        .btn-ghost   { background: none; color: var(--c-muted); border: 1px solid var(--c-border); }
        .btn-ghost:hover { background: var(--c-light); color: var(--c-text); }
        .btn-danger  { background: #fee2e2; color: #b91c1c; }
        .btn-danger:hover { background: #fecaca; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .btn-icon { width: 30px; height: 30px; padding: 0; justify-content: center; border-radius: 6px; }
        .btn:disabled { opacity: .5; cursor: not-allowed; }

        /* ── Alert flash ── */
        .alert-success {
            background: rgba(16,185,129,.1); border: 1px solid rgba(16,185,129,.25);
            color: #065f46; border-radius: 8px; padding: 10px 14px; font-size: 13px;
            font-weight: 500; margin-bottom: 20px;
        }
    </style>
</head>
<body>
<div class="sidebar-overlay" id="sidebar-overlay"></div>

<!-- ── Sidebar (full icon nav) ─────────────────────────────────────────────── -->
<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-logo">
        <a href="/admin/dashboard"><span class="logo-mark">CodeBzh</span></a>
        <div class="admin-tag">Administration</div>
    </div>
    <div class="sidebar-user">
        <div class="av"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div>
        <div>
            <div class="su-name"><?= sanitize($user['prenom'] . ' ' . $user['nom']) ?></div>
            <div class="su-role"><?= $user['role'] === 'developer' ? 'Développeur' : 'Marketing' ?></div>
        </div>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-section-title">Principal</div>
        <a href="/admin/dashboard">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            Tableau de bord
        </a>
        <a href="/admin/clients">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            Clients
        </a>
        <a href="/admin/projects">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            Projets
        </a>
        <a href="/admin/messages">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
            Messages
            <span class="nav-badge" id="nav-msg-badge" style="display:none">0</span>
        </a>
        <?php if ($user['role'] === 'developer'): ?>
        <a href="/admin/finance">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            Finances
        </a>
        <?php endif; ?>
        <a href="/admin/portfolio" class="active">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            Portfolio
        </a>
        <div class="nav-section-title">Compte</div>
        <a href="/admin/settings">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            Paramètres
        </a>
    </nav>
    <div class="sidebar-footer">
        <a href="/admin/logout">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            Déconnexion
        </a>
    </div>
</aside>

<!-- ── Topbar ───────────────────────────────────────────────────────────────── -->
<header class="admin-topbar">
    <button class="btn-hamburger" id="btn-menu">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <div class="topbar-breadcrumb">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
        <strong>Portfolio public</strong>
    </div>
    <div class="topbar-actions">
        <div class="topbar-avatar"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div>
    </div>
</header>

<!-- ── Contenu ──────────────────────────────────────────────────────────────── -->
<main class="admin-content">
<div class="content-inner">

    <div class="page-header" style="display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
        <div>
            <h1 style="font-size:1.5rem;font-weight:800;color:var(--c-text);letter-spacing:-.02em;">Portfolio public</h1>
            <p style="font-size:13px;color:var(--c-muted);margin-top:4px;">
                Gérez les réalisations visibles sur la page d'accueil.
                <strong id="count-label"><?= count($rows) ?> projet<?= count($rows) > 1 ? 's' : '' ?></strong>.
            </p>
        </div>
        <button class="btn btn-primary" id="btn-add">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Ajouter une réalisation
        </button>
    </div>

    <div id="flash-success" class="alert-success" style="<?= $flashSuccess ? '' : 'display:none' ?>">
        <?= sanitize($flashSuccess) ?>
    </div>

    <!-- Grille des réalisations -->
    <div class="pf-grid" id="pf-grid">
        <?php if (empty($rows)): ?>
        <div class="empty-pf" style="grid-column:1/-1" id="empty-state">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <h3>Aucune réalisation</h3>
            <p>Ajoutez votre premier projet pour qu'il apparaisse sur la page d'accueil du site.</p>
        </div>
        <?php else: ?>
        <?php foreach ($rows as $r): ?>
        <div class="pf-card" data-id="<?= (int)$r['id'] ?>">
            <div class="pf-card__thumb">
                <?php if (!empty($r['image'])): ?>
                    <img src="<?= sanitize($r['image']) ?>" alt="" loading="lazy" />
                <?php else: ?>
                    <div class="pf-card__thumb-placeholder">
                        <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Sans image
                    </div>
                <?php endif; ?>
                <span class="pf-card__badge <?= (int)$r['is_active'] ? 'on' : 'off' ?>">
                    <?= (int)$r['is_active'] ? 'Actif' : 'Masqué' ?>
                </span>
                <?php if ($r['display_order'] > 0): ?>
                    <span class="pf-card__order"><?= (int)$r['display_order'] ?></span>
                <?php endif; ?>
            </div>
            <div class="pf-card__body">
                <div class="pf-card__name"><?= sanitize($r['nom']) ?></div>
                <a href="<?= sanitize($r['link']) ?>" target="_blank" rel="noopener" class="pf-card__link">
                    <?= sanitize($r['link']) ?>
                </a>
                <?php if (!empty($r['description'])): ?>
                    <p class="pf-card__desc"><?= sanitize($r['description']) ?></p>
                <?php endif; ?>
            </div>
            <div class="pf-card__footer">
                <button class="btn btn-sm btn-secondary btn-toggle" data-id="<?= (int)$r['id'] ?>" title="<?= (int)$r['is_active'] ? 'Masquer' : 'Activer' ?>">
                    <?php if ((int)$r['is_active']): ?>
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                        Masquer
                    <?php else: ?>
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        Activer
                    <?php endif; ?>
                </button>
                <div style="display:flex;gap:6px;">
                    <button class="btn btn-sm btn-secondary btn-edit" data-id="<?= (int)$r['id'] ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Modifier
                    </button>
                    <button class="btn btn-sm btn-danger btn-delete" data-id="<?= (int)$r['id'] ?>" data-nom="<?= sanitize($r['nom']) ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>

</div>
</main>

<!-- ══════════════════════════════════════════════════════════
     CANVAS DRAWER — Ajouter / Modifier
══════════════════════════════════════════════════════════ -->
<div class="canvas-overlay" id="canvas-overlay"></div>
<div class="canvas-drawer" id="canvas-drawer" role="dialog" aria-modal="true">
    <div class="canvas-hd">
        <div>
            <h2 id="canvas-title">Nouvelle réalisation</h2>
            <p id="canvas-subtitle">Renseignez les informations du projet</p>
        </div>
        <button class="canvas-close" id="canvas-close" aria-label="Fermer">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>
    <div class="canvas-body">
        <input type="hidden" id="f-id" value="" />

        <div class="fg">
            <label for="f-nom">Nom du projet <span style="color:#e11d48">*</span></label>
            <input type="text" id="f-nom" placeholder="Ex : Boulangerie Le Fournil" maxlength="200" />
        </div>

        <div class="fg">
            <label for="f-link">URL du site <span style="color:#e11d48">*</span></label>
            <p class="hint">L'adresse complète du site livré (https://...).</p>
            <input type="url" id="f-link" placeholder="https://exemple.fr" />
        </div>

        <div class="fg">
            <label for="f-description">Description</label>
            <textarea id="f-description" placeholder="Courte description de la réalisation — secteur, prestations, résultats…"></textarea>
        </div>

        <div class="fg">
            <label>Image de couverture</label>
            <p class="hint">JPG, PNG ou WebP — max 5 Mo.</p>
            <div class="img-preview" id="img-preview">
                <span id="img-placeholder">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="display:block;margin:0 auto 6px;opacity:.3"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    Cliquez pour choisir une image
                </span>
                <img id="img-existing" src="" alt="" style="display:none" />
                <button type="button" class="img-preview-remove" id="img-remove" title="Supprimer l'image">✕</button>
            </div>
            <input type="file" id="f-image" accept="image/png,image/jpeg,image/webp,image/gif" style="margin-top:6px;" />
            <input type="hidden" id="f-remove-image" value="0" />
        </div>

        <div class="fg-row">
            <div class="fg">
                <label for="f-order">Ordre d'affichage</label>
                <p class="hint">0 = dernier, 1 = premier.</p>
                <input type="number" id="f-order" value="0" min="0" />
            </div>
            <div class="fg" style="justify-content:flex-end;padding-top:30px;">
                <label class="check-row">
                    <input type="checkbox" id="f-active" checked />
                    <span>Visible sur le site</span>
                </label>
            </div>
        </div>

        <div id="canvas-error" style="background:#fee2e2;border:1px solid #fecaca;color:#b91c1c;border-radius:7px;padding:9px 12px;font-size:13px;display:none;"></div>
    </div>
    <div class="canvas-ft">
        <button class="btn btn-ghost" id="canvas-cancel">Annuler</button>
        <button class="btn btn-primary" id="canvas-submit">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            Enregistrer
        </button>
    </div>
</div>

<script src="/admin/assets/admin.js"></script>
<script>
/* ── Config ─────────────────────────────────────────────────────────────── */
const CSRF = <?= json_encode($csrfToken) ?>;
let PROJECTS = <?= json_encode(array_values($rows)) ?>;

/* ── Canvas ─────────────────────────────────────────────────────────────── */
const overlay  = document.getElementById('canvas-overlay');
const drawer   = document.getElementById('canvas-drawer');
const titleEl  = document.getElementById('canvas-title');
const subEl    = document.getElementById('canvas-subtitle');
const errEl    = document.getElementById('canvas-error');
const submitBtn= document.getElementById('canvas-submit');

function openCanvas() {
    overlay.classList.add('open');
    drawer.classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeCanvas() {
    overlay.classList.remove('open');
    drawer.classList.remove('open');
    document.body.style.overflow = '';
    errEl.style.display = 'none';
}
overlay.addEventListener('click', closeCanvas);
document.getElementById('canvas-close').addEventListener('click', closeCanvas);
document.getElementById('canvas-cancel').addEventListener('click', closeCanvas);
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeCanvas(); });

/* ── Image preview ──────────────────────────────────────────────────────── */
const imgInput    = document.getElementById('f-image');
const imgPreview  = document.getElementById('img-preview');
const imgExisting = document.getElementById('img-existing');
const imgPlaceholder = document.getElementById('img-placeholder');
const imgRemoveBtn   = document.getElementById('img-remove');
const removeHidden   = document.getElementById('f-remove-image');

imgInput.addEventListener('change', () => {
    const file = imgInput.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        imgExisting.src = e.target.result;
        imgExisting.style.display = 'block';
        imgPlaceholder.style.display = 'none';
        removeHidden.value = '0';
    };
    reader.readAsDataURL(file);
});

imgPreview.addEventListener('click', e => {
    if (e.target === imgPreview || e.target === imgPlaceholder || imgPlaceholder.contains(e.target)) {
        imgInput.click();
    }
});

imgRemoveBtn.addEventListener('click', e => {
    e.stopPropagation();
    imgExisting.src = '';
    imgExisting.style.display = 'none';
    imgPlaceholder.style.display = 'block';
    imgInput.value = '';
    removeHidden.value = '1';
});

function setImage(url) {
    if (url) {
        imgExisting.src = url;
        imgExisting.style.display = 'block';
        imgPlaceholder.style.display = 'none';
    } else {
        imgExisting.src = '';
        imgExisting.style.display = 'none';
        imgPlaceholder.style.display = 'block';
    }
    removeHidden.value = '0';
    imgInput.value = '';
}

/* ── Ouvrir en mode création ────────────────────────────────────────────── */
function openCreate() {
    document.getElementById('f-id').value = '';
    document.getElementById('f-nom').value = '';
    document.getElementById('f-link').value = '';
    document.getElementById('f-description').value = '';
    document.getElementById('f-order').value = '0';
    document.getElementById('f-active').checked = true;
    setImage(null);
    titleEl.textContent = 'Nouvelle réalisation';
    subEl.textContent   = 'Tous les champs marqués * sont obligatoires.';
    submitBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Ajouter au portfolio';
    openCanvas();
}

/* ── Ouvrir en mode édition ─────────────────────────────────────────────── */
function openEdit(id) {
    const p = PROJECTS.find(x => x.id == id);
    if (!p) return;
    document.getElementById('f-id').value = p.id;
    document.getElementById('f-nom').value = p.nom;
    document.getElementById('f-link').value = p.link;
    document.getElementById('f-description').value = p.description || '';
    document.getElementById('f-order').value = p.display_order || '0';
    document.getElementById('f-active').checked = p.is_active == 1;
    setImage(p.image || null);
    titleEl.textContent = 'Modifier la réalisation';
    subEl.textContent   = p.nom;
    submitBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Enregistrer les modifications';
    openCanvas();
}

document.getElementById('btn-add').addEventListener('click', openCreate);
document.querySelectorAll('.btn-edit').forEach(b => b.addEventListener('click', () => openEdit(b.dataset.id)));

/* ── Soumission ─────────────────────────────────────────────────────────── */
submitBtn.addEventListener('click', async () => {
    errEl.style.display = 'none';
    const id   = document.getElementById('f-id').value;
    const nom  = document.getElementById('f-nom').value.trim();
    const link = document.getElementById('f-link').value.trim();

    if (!nom)  return showErr('Le nom du projet est requis.');
    if (!link) return showErr('L\'URL du site est requise.');
    if (!/^https?:\/\//i.test(link)) return showErr('L\'URL doit commencer par https://');

    const fd = new FormData();
    fd.append('csrf_token',    CSRF);
    fd.append('_ajax',         '1');
    fd.append('action',        id ? 'update' : 'create');
    if (id) fd.append('id', id);
    fd.append('nom',           nom);
    fd.append('link',          link);
    fd.append('description',   document.getElementById('f-description').value.trim());
    fd.append('display_order', document.getElementById('f-order').value);
    if (document.getElementById('f-active').checked) fd.append('is_active', '1');
    if (document.getElementById('f-remove-image').value === '1') fd.append('remove_image', '1');
    const imgFile = document.getElementById('f-image').files[0];
    if (imgFile) fd.append('image', imgFile);

    submitBtn.disabled = true;
    submitBtn.textContent = 'Enregistrement…';

    try {
        const res  = await fetch('/admin/portfolio', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success) {
            closeCanvas();
            showFlash(json.message);
            if (id) {
                // Mettre à jour dans PROJECTS
                const idx = PROJECTS.findIndex(x => x.id == id);
                if (idx !== -1 && json.project) PROJECTS[idx] = json.project;
            } else {
                if (json.project) PROJECTS.unshift(json.project);
            }
            renderGrid();
        } else {
            showErr(json.message || 'Une erreur est survenue.');
        }
    } catch {
        showErr('Erreur réseau. Veuillez réessayer.');
    }
    submitBtn.disabled = false;
    submitBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Enregistrer';
});

/* ── Toggle actif/inactif ───────────────────────────────────────────────── */
document.addEventListener('click', async e => {
    const btn = e.target.closest('.btn-toggle');
    if (!btn) return;
    const id = btn.dataset.id;
    const fd = new FormData();
    fd.append('csrf_token', CSRF);
    fd.append('_ajax', '1');
    fd.append('action', 'toggle');
    fd.append('id', id);
    btn.disabled = true;
    try {
        const res  = await fetch('/admin/portfolio', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success) {
            const idx = PROJECTS.findIndex(x => x.id == id);
            if (idx !== -1) PROJECTS[idx].is_active = json.is_active;
            renderGrid();
            showFlash(json.is_active ? 'Réalisation activée.' : 'Réalisation masquée.');
        }
    } catch {}
    btn.disabled = false;
});

/* ── Supprimer ──────────────────────────────────────────────────────────── */
document.addEventListener('click', async e => {
    const btn = e.target.closest('.btn-delete');
    if (!btn) return;
    if (!confirm(`Supprimer « ${btn.dataset.nom} » du portfolio ?`)) return;
    const id = btn.dataset.id;
    const fd = new FormData();
    fd.append('csrf_token', CSRF);
    fd.append('_ajax', '1');
    fd.append('action', 'delete');
    fd.append('id', id);
    try {
        const res  = await fetch('/admin/portfolio', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success) {
            PROJECTS = PROJECTS.filter(x => x.id != id);
            renderGrid();
            showFlash(json.message);
        }
    } catch {}
});

/* ── Render grid ────────────────────────────────────────────────────────── */
function renderGrid() {
    const grid = document.getElementById('pf-grid');
    // Mettre à jour le compteur
    const n = PROJECTS.length;
    document.getElementById('count-label').textContent = n + ' projet' + (n > 1 ? 's' : '');

    if (n === 0) {
        grid.innerHTML = `<div class="empty-pf" style="grid-column:1/-1">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <h3>Aucune réalisation</h3>
            <p>Ajoutez votre premier projet pour qu'il apparaisse sur la page d'accueil.</p>
        </div>`;
        return;
    }

    grid.innerHTML = PROJECTS.map(p => `
        <div class="pf-card" data-id="${p.id}">
            <div class="pf-card__thumb">
                ${p.image
                    ? `<img src="${escHtml(p.image)}" alt="" loading="lazy" />`
                    : `<div class="pf-card__thumb-placeholder"><svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>Sans image</div>`
                }
                <span class="pf-card__badge ${p.is_active ? 'on' : 'off'}">${p.is_active ? 'Actif' : 'Masqué'}</span>
                ${p.display_order > 0 ? `<span class="pf-card__order">${p.display_order}</span>` : ''}
            </div>
            <div class="pf-card__body">
                <div class="pf-card__name">${escHtml(p.nom)}</div>
                <a href="${escHtml(p.link)}" target="_blank" rel="noopener" class="pf-card__link">${escHtml(p.link)}</a>
                ${p.description ? `<p class="pf-card__desc">${escHtml(p.description)}</p>` : ''}
            </div>
            <div class="pf-card__footer">
                <button class="btn btn-sm btn-secondary btn-toggle" data-id="${p.id}" title="${p.is_active ? 'Masquer' : 'Activer'}">
                    ${p.is_active
                        ? '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg> Masquer'
                        : '<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg> Activer'
                    }
                </button>
                <div style="display:flex;gap:6px;">
                    <button class="btn btn-sm btn-secondary btn-edit" data-id="${p.id}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Modifier
                    </button>
                    <button class="btn btn-sm btn-danger btn-delete" data-id="${p.id}" data-nom="${escHtml(p.nom)}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                </div>
            </div>
        </div>
    `).join('');
}

/* ── Helpers ─────────────────────────────────────────────────────────────── */
function escHtml(s) {
    return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function showErr(msg) {
    errEl.textContent = msg;
    errEl.style.display = 'block';
    errEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}
function showFlash(msg) {
    const el = document.getElementById('flash-success');
    el.textContent = msg;
    el.style.display = 'block';
    clearTimeout(el._t);
    el._t = setTimeout(() => { el.style.display = 'none'; }, 4000);
}
</script>
</body>
</html>