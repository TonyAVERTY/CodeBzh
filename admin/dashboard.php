<?php
/**
 * CodeBzh — Dashboard administration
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

// ── Statistiques générales (KPI) ──────────────────────────────────────────
$stats = [];
$stats['clients']   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='client' AND is_active=1")->fetchColumn();
$stats['en_cours']  = (int)$pdo->query("SELECT COUNT(*) FROM projects WHERE status IN ('valide','en_cours','recette')")->fetchColumn();
$stats['livres']    = (int)$pdo->query("SELECT COUNT(*) FROM projects WHERE status='livre'")->fetchColumn();
$stats['ca_total']  = (float)($pdo->query("SELECT COALESCE(SUM(montant),0) FROM finances WHERE status='paye'")->fetchColumn());
$stats['portfolio'] = (int)$pdo->query("SELECT COUNT(*) FROM portfolio_projects WHERE is_active=1")->fetchColumn();

// Visites (nécessite table page_visits — créer via setup/migrations/003_page_visits.sql)
// Pour activer le tracking, ajouter dans les pages publiques :
// <script>fetch('/api/track.php',{method:'POST',body:JSON.stringify({page:location.pathname}),headers:{'Content-Type':'application/json'}}).catch(()=>{})</script>
try {
    $stats['visits_today'] = (int)$pdo->query("SELECT COUNT(*) FROM page_visits WHERE DATE(created_at)=CURDATE()")->fetchColumn();
    $stats['visits_month'] = (int)$pdo->query("SELECT COUNT(*) FROM page_visits WHERE YEAR(created_at)=YEAR(NOW()) AND MONTH(created_at)=MONTH(NOW())")->fetchColumn();
    $stats['visits_year']  = (int)$pdo->query("SELECT COUNT(*) FROM page_visits WHERE YEAR(created_at)=YEAR(NOW())")->fetchColumn();
} catch (PDOException) {
    $stats['visits_today'] = $stats['visits_month'] = $stats['visits_year'] = null;
}

// Messages non lus pour les admins
$unreadStmt = $pdo->prepare("
    SELECT COUNT(*) FROM messages m
    LEFT JOIN message_reads mr ON m.id = mr.message_id AND mr.user_id = ?
    WHERE mr.message_id IS NULL AND m.sender_id NOT IN (
        SELECT id FROM users WHERE role IN ('developer','marketing')
    )
");
$unreadStmt->execute([$user['id']]);
$stats['unread_msgs'] = (int)$unreadStmt->fetchColumn();

// Récupérer les 5 derniers clients
$lastClientsStmt = $pdo->query("
    SELECT id, prenom, nom, email, created_at, company
    FROM users WHERE role = 'client'
    ORDER BY created_at DESC LIMIT 5
");
$lastClients = $lastClientsStmt->fetchAll();

// Récupérer les 5 derniers messages reçus
$lastMsgsStmt = $pdo->query("
    SELECT m.id, m.content, m.created_at, c.client_id,
           u.prenom AS client_prenom, u.nom AS client_nom
    FROM messages m
    INNER JOIN conversations c ON m.conversation_id = c.id
    INNER JOIN users u ON c.client_id = u.id
    WHERE m.sender_id = c.client_id
    ORDER BY m.created_at DESC LIMIT 5
");
$lastMessages = $lastMsgsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Dashboard — Admin CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/admin/assets/admin.css" />
    <style>
        /* ── KPI Stats Grid ─────────────────────────────────────────────────── */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .kpi-card {
            background: #fff;
            border: 1px solid var(--c-border);
            border-radius: 10px;
            padding: 1.25rem;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .kpi-icon {
            width: 36px; height: 36px;
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 4px;
            flex-shrink: 0;
        }
        .kpi-icon svg { width: 18px; height: 18px; }
        .kpi-icon.i-purple { background: rgba(124,58,237,0.12); color: #7c3aed; }
        .kpi-icon.i-blue   { background: rgba(59,130,246,0.12);  color: #3b82f6; }
        .kpi-icon.i-green  { background: rgba(16,185,129,0.12);  color: #059669; }
        .kpi-icon.i-gold   { background: rgba(245,158,11,0.12);  color: #d97706; }
        .kpi-icon.i-rose   { background: rgba(225,29,72,0.12);   color: #e11d48; }
        .kpi-icon.i-teal   { background: rgba(20,184,166,0.12);  color: #0d9488; }
        .kpi-icon.i-indigo { background: rgba(99,102,241,0.12);  color: #6366f1; }
        .kpi-icon.i-slate  { background: rgba(100,116,139,0.12); color: #64748b; }
        .kpi-value {
            font-size: 1.75rem;
            font-weight: 800;
            color: var(--c-text);
            line-height: 1;
        }
        .kpi-label {
            font-size: 12px;
            color: var(--c-muted);
            font-weight: 500;
        }
        .kpi-null {
            font-size: 1rem;
            color: var(--c-muted);
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>

<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-logo">
        <a href="/admin/dashboard">
            <span class="logo-mark">CodeBzh</span>
        </a>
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
        <a href="/admin/dashboard" class="active">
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
        <a href="/admin/portfolio">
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

<!-- Topbar -->
<header class="admin-topbar">
    <button class="btn-hamburger" id="btn-menu" aria-label="Menu">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <div class="topbar-breadcrumb">
        <strong>Tableau de bord</strong>
    </div>
    <div class="topbar-actions">
        <div class="topbar-notif" title="Notifications">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
            <span class="notif-dot" id="notif-dot" style="display:none;"></span>
        </div>
        <div class="topbar-avatar"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div>
    </div>
</header>

<!-- Contenu -->
<main class="admin-content">
    <div class="content-inner" id="stats-container">
        <div class="page-header">
            <h1>Tableau de bord</h1>
            <p>Vue d'ensemble de l'activité CodeBzh</p>
        </div>

        <!-- ── KPI Statistiques (PHP) ───────────────────────────────────── -->
        <section aria-label="Statistiques générales">
            <div class="kpi-grid">

                <!-- Clients actifs -->
                <div class="kpi-card">
                    <div class="kpi-icon i-purple">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </div>
                    <div class="kpi-value"><?= $stats['clients'] ?></div>
                    <div class="kpi-label">Clients actifs</div>
                </div>

                <!-- Projets en cours -->
                <div class="kpi-card">
                    <div class="kpi-icon i-blue">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    </div>
                    <div class="kpi-value"><?= $stats['en_cours'] ?></div>
                    <div class="kpi-label">Projets en cours</div>
                </div>

                <!-- Projets livrés -->
                <div class="kpi-card">
                    <div class="kpi-icon i-green">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div class="kpi-value"><?= $stats['livres'] ?></div>
                    <div class="kpi-label">Projets livrés</div>
                </div>

                <!-- CA total -->
                <div class="kpi-card">
                    <div class="kpi-icon i-gold">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div class="kpi-value"><?= number_format($stats['ca_total'], 0, ',', ' ') ?> €</div>
                    <div class="kpi-label">CA total (payé)</div>
                </div>

                <!-- Messages non lus -->
                <div class="kpi-card">
                    <div class="kpi-icon i-rose">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                    </div>
                    <div class="kpi-value"><?= $stats['unread_msgs'] ?></div>
                    <div class="kpi-label">Messages non lus</div>
                </div>

                <!-- Réalisations publiées -->
                <div class="kpi-card">
                    <div class="kpi-icon i-indigo">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </div>
                    <div class="kpi-value"><?= $stats['portfolio'] ?></div>
                    <div class="kpi-label">Réalisations publiées</div>
                </div>

                <!-- Visites aujourd'hui -->
                <div class="kpi-card">
                    <div class="kpi-icon i-teal">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    </div>
                    <?php if ($stats['visits_today'] !== null): ?>
                        <div class="kpi-value"><?= $stats['visits_today'] ?></div>
                    <?php else: ?>
                        <div class="kpi-null">—</div>
                    <?php endif; ?>
                    <div class="kpi-label">Visites aujourd'hui</div>
                </div>

                <!-- Visites ce mois -->
                <div class="kpi-card">
                    <div class="kpi-icon i-teal">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                    </div>
                    <?php if ($stats['visits_month'] !== null): ?>
                        <div class="kpi-value"><?= $stats['visits_month'] ?></div>
                    <?php else: ?>
                        <div class="kpi-null">—</div>
                    <?php endif; ?>
                    <div class="kpi-label">Visites ce mois</div>
                </div>

                <!-- Visites cette année -->
                <div class="kpi-card">
                    <div class="kpi-icon i-slate">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </div>
                    <?php if ($stats['visits_year'] !== null): ?>
                        <div class="kpi-value"><?= $stats['visits_year'] ?></div>
                    <?php else: ?>
                        <div class="kpi-null">—</div>
                    <?php endif; ?>
                    <div class="kpi-label">Visites cette année</div>
                </div>

            </div>
        </section>

        <!-- Stats cards -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-icon si-purple">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </div>
                <div class="stat-label">Total clients</div>
                <div class="stat-value" id="stat-clients">—</div>
                <div class="stat-sub"><span id="stat-new-clients">—</span> ce mois</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon si-blue">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                </div>
                <div class="stat-label">Projets actifs</div>
                <div class="stat-value" id="stat-projects">—</div>
                <div class="stat-sub">En cours + recette</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon si-rose">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                </div>
                <div class="stat-label">Messages non lus</div>
                <div class="stat-value" id="stat-messages">—</div>
                <div class="stat-sub"><a href="/admin/messages" style="color:var(--c-purple);text-decoration:none;font-size:11px;font-weight:600;">Voir les messages</a></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon si-gold">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="stat-label">CA ce mois</div>
                <div class="stat-value" id="stat-revenue-m">—</div>
                <div class="stat-sub">Total : <span id="stat-revenue">—</span></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon si-green">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                </div>
                <div class="stat-label">Taux conversion</div>
                <div class="stat-value" id="stat-conversion">—</div>
                <div class="stat-sub">Contact → client</div>
            </div>
        </div>

        <!-- Graphiques -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px;">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                        Projets par statut
                    </div>
                </div>
                <div class="bar-chart" id="projects-chart">
                    <div style="color:var(--c-muted);font-size:13px;">Chargement…</div>
                </div>
            </div>
            <div class="card">
                <div class="card-header">
                    <div class="card-title">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"/></svg>
                        Revenus 6 derniers mois
                    </div>
                </div>
                <div class="bar-chart" id="revenue-chart">
                    <div style="color:var(--c-muted);font-size:13px;">Chargement…</div>
                </div>
            </div>
        </div>

        <!-- Tableaux et activité -->
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;">

            <!-- Derniers clients -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Derniers clients</div>
                    <a href="/admin/clients" class="btn btn-sm btn-secondary">Tous →</a>
                </div>
                <?php if (!empty($lastClients)): ?>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        <?php foreach ($lastClients as $c):
                            $ci = getInitials($c['prenom'], $c['nom']);
                        ?>
                            <a href="/admin/client-detail?id=<?= $c['id'] ?>" style="display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit;padding:6px;border-radius:8px;transition:background .15s;" onmouseover="this.style.background='var(--c-light)'" onmouseout="this.style.background=''"">
                                <div style="width:32px;height:32px;border-radius:50%;background:var(--c-purple);color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;"><?= sanitize($ci) ?></div>
                                <div style="min-width:0;">
                                    <div style="font-weight:600;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= sanitize($c['prenom'] . ' ' . $c['nom']) ?></div>
                                    <div style="font-size:11px;color:var(--c-muted);"><?= timeAgo($c['created_at']) ?></div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:var(--c-muted);font-size:13px;">Aucun client.</p>
                <?php endif; ?>
            </div>

            <!-- Derniers messages -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Derniers messages</div>
                    <a href="/admin/messages" class="btn btn-sm btn-secondary">Tous →</a>
                </div>
                <?php if (!empty($lastMessages)): ?>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        <?php foreach ($lastMessages as $msg): ?>
                            <a href="/admin/messages" style="display:flex;gap:10px;text-decoration:none;color:inherit;padding:6px;border-radius:8px;transition:background .15s;" onmouseover="this.style.background='var(--c-light)'" onmouseout="this.style.background=''">
                                <div style="min-width:0;flex:1;">
                                    <div style="font-weight:600;font-size:13px;"><?= sanitize($msg['client_prenom'] . ' ' . $msg['client_nom']) ?></div>
                                    <div style="font-size:12px;color:var(--c-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= sanitize(mb_substr($msg['content'] !== '[fichier joint]' ? $msg['content'] : '📎 Fichier', 0, 50)) ?></div>
                                </div>
                                <div style="font-size:11px;color:var(--c-muted);flex-shrink:0;"><?= timeAgo($msg['created_at']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="color:var(--c-muted);font-size:13px;">Aucun message.</p>
                <?php endif; ?>
            </div>

            <!-- Activité récente -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Activité récente</div>
                </div>
                <div id="activity-feed">
                    <div style="color:var(--c-muted);font-size:13px;">Chargement…</div>
                </div>
            </div>

        </div>
    </div>
</main>

<script src="/admin/assets/admin.js"></script>
</body>
</html>
