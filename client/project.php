<?php
/**
 * CodeBzh — Espace client : Mes projets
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

$user = currentUser();
$pdo  = db();

// Projets du client
$projectsStmt = $pdo->prepare("SELECT * FROM projects WHERE client_id = ? ORDER BY created_at DESC");
$projectsStmt->execute([$user['id']]);
$projects = $projectsStmt->fetchAll();

// Messages non lus (pour le badge nav)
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

// Logos par projet (pièce jointe label = 'logo', le plus récent)
$projectLogos = [];
if (!empty($projects)) {
    $ids = array_column($projects, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $ls  = $pdo->prepare(
        "SELECT project_id, stored_name FROM project_attachments
         WHERE project_id IN ($in) AND label = 'logo'
         ORDER BY created_at DESC"
    );
    $ls->execute($ids);
    foreach ($ls->fetchAll() as $row) {
        if (!isset($projectLogos[$row['project_id']])) {
            $projectLogos[$row['project_id']] = $row['stored_name'];
        }
    }
}

$initials  = getInitials($user['prenom'], $user['nom']);
$csrfToken = csrfToken();

$typeLabels = [
    'site-vitrine'   => 'Site vitrine',
    'site-backoffice'=> 'Back-office',
    'refonte'        => 'Refonte',
    'maintenance'    => 'Maintenance',
    'autre'          => 'Autre',
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Mes projets — CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="/client/assets/portal.css" />
    <style>
        /* ── Accordéon projets ── */
        .acc-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 8px;
        }
        .acc-item {
            background: #fff;
            border: 1.5px solid var(--c-border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            transition: border-color .2s, box-shadow .2s;
        }
        .acc-item.open {
            border-color: #c4b5fd;
            box-shadow: 0 4px 24px rgba(124,58,237,.10);
        }
        .acc-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 18px 22px;
            cursor: pointer;
            user-select: none;
            transition: background .15s;
        }
        .acc-header:hover { background: #faf9ff; }
        .acc-item.open .acc-header { background: #faf9ff; }
        .acc-header-left { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .acc-icon {
            width: 40px; height: 40px; flex-shrink: 0;
            border-radius: 10px;
            background: #f0ebff;
            display: flex; align-items: center; justify-content: center;
            color: var(--c-purple);
            transition: background .2s;
            overflow: hidden;
        }
        .acc-item.open .acc-icon { background: var(--c-purple); color: #fff; }
        .acc-icon--logo {
            background: #fff !important;
            border: 1.5px solid var(--c-border);
            padding: 3px;
        }
        .acc-item.open .acc-icon--logo { background: #fff !important; }
        .acc-icon__img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 7px;
            display: block;
        }
        .acc-title {
            font-weight: 700;
            font-size: 15px;
            color: var(--c-text);
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .acc-meta {
            font-size: 12px;
            color: var(--c-muted);
            margin-top: 2px;
            display: flex; align-items: center; gap: 8px;
        }
        .acc-header-right {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
        }
        .acc-chevron {
            width: 18px; height: 18px;
            color: var(--c-muted);
            transition: transform .35s cubic-bezier(0.4,0,0.2,1);
            flex-shrink: 0;
        }
        .acc-item.open .acc-chevron { transform: rotate(180deg); }

        /* ── Corps accordéon ── */
        .acc-body-wrap {
            display: grid;
            grid-template-rows: 0fr;
            transition: grid-template-rows .38s cubic-bezier(0.4,0,0.2,1);
        }
        .acc-item.open .acc-body-wrap { grid-template-rows: 1fr; }
        .acc-body-inner {
            overflow: hidden;
            min-height: 0;
        }
        .acc-body {
            padding: 0 22px 22px;
            border-top: 1px solid var(--c-border);
        }

        /* ── Barre de progression ── */
        .acc-progress {
            display: flex;
            gap: 6px;
            padding: 18px 0 20px;
            align-items: center;
        }
        .acc-progress-step {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
            position: relative;
        }
        .acc-progress-step::before {
            content: '';
            position: absolute;
            top: 10px;
            left: calc(50% + 10px);
            right: calc(-50% + 10px);
            height: 2px;
            background: var(--c-border);
        }
        .acc-progress-step:last-child::before { display: none; }
        .acc-progress-step.done::before { background: var(--c-purple); }
        .acc-progress-dot {
            width: 20px; height: 20px;
            border-radius: 50%;
            border: 2px solid var(--c-border);
            background: #fff;
            display: flex; align-items: center; justify-content: center;
            transition: all .2s;
            z-index: 1;
        }
        .acc-progress-step.done .acc-progress-dot {
            background: var(--c-purple);
            border-color: var(--c-purple);
        }
        .acc-progress-step.current .acc-progress-dot {
            border-color: var(--c-purple);
            box-shadow: 0 0 0 4px rgba(124,58,237,.15);
        }
        .acc-progress-label {
            font-size: 10px;
            color: var(--c-muted);
            white-space: nowrap;
            font-weight: 500;
        }
        .acc-progress-step.done .acc-progress-label,
        .acc-progress-step.current .acc-progress-label { color: var(--c-purple); font-weight: 700; }

        /* ── Grille 2 colonnes des questions ── */
        .acc-fields {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-bottom: 20px;
        }
        .acc-field-full { grid-column: 1 / -1; }
        .acc-field {
            background: var(--c-light);
            border-radius: 10px;
            padding: 13px 14px;
        }
        .acc-field-label {
            font-size: 11px;
            font-weight: 700;
            color: var(--c-muted);
            text-transform: uppercase;
            letter-spacing: .05em;
            margin-bottom: 5px;
        }
        .acc-field-value {
            font-size: 13px;
            color: var(--c-text);
            line-height: 1.6;
        }
        .acc-field-empty {
            font-size: 13px;
            color: #c4c1d4;
            font-style: italic;
        }

        /* ── Actions dans l'accordéon ── */
        .acc-actions {
            display: flex;
            gap: 10px;
            align-items: center;
            padding-top: 18px;
            border-top: 1px solid var(--c-border);
            flex-wrap: wrap;
        }

        /* ── Pièces jointes inline ── */
        .acc-attach-wrap { margin-top: 20px; }
        .acc-attach-header {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 12px;
            gap: 10px;
        }
        .acc-attach-title {
            font-size: 13px;
            font-weight: 700;
            color: var(--c-text);
        }

        /* ── Champs éditables inline ── */
        .acc-edit-field {
            width: 100%;
            padding: 9px 11px;
            background: #fff;
            border: 1.5px solid var(--c-border);
            border-radius: 8px;
            font-family: var(--font-base);
            font-size: 13px;
            color: var(--c-text);
            line-height: 1.55;
            outline: none;
            transition: border-color .15s, box-shadow .15s;
            box-sizing: border-box;
        }
        .acc-edit-field:focus {
            border-color: var(--c-purple);
            box-shadow: 0 0 0 3px rgba(124,58,237,.10);
        }
        textarea.acc-edit-field { min-height: 72px; resize: vertical; }
        select.acc-edit-field   { cursor: pointer; }
        .acc-save-feedback {
            font-size: 13px;
            font-weight: 600;
            color: #16a34a;
            display: flex;
            align-items: center;
            gap: 5px;
            opacity: 0;
            transition: opacity .3s;
        }
        .acc-save-feedback.show { opacity: 1; }

        /* ── Status pills ── */
        .pill {
            display: inline-flex; align-items: center;
            font-size: 11px; font-weight: 700;
            padding: 3px 10px; border-radius: 20px;
            white-space: nowrap; flex-shrink: 0;
        }
        .status-grey   { background: #f3f4f6; color: #6b7280; }
        .status-blue   { background: #eff6ff; color: #2563eb; }
        .status-teal   { background: #f0fdfa; color: #0d9488; }
        .status-purple { background: #f5f3ff; color: #7c3aed; }
        .status-orange { background: #fff7ed; color: #d97706; }
        .status-green  { background: #f0fdf4; color: #16a34a; }

        /* ── Buttons ── */
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; border: none; text-decoration: none; transition: all .15s; }
        .btn-primary   { background: var(--c-purple); color: #fff; }
        .btn-primary:hover { background: #6d28d9; }
        .btn-secondary { background: var(--c-light); color: var(--c-text); border: 1px solid var(--c-border); }
        .btn-secondary:hover { background: #e9e8f5; }
        .btn-ghost     { background: none; color: var(--c-muted); border: 1px solid var(--c-border); }
        .btn-ghost:hover   { background: var(--c-light); color: var(--c-text); }
        .btn-sm { padding: 6px 12px; font-size: 12px; }
        .btn-icon { width: 32px; height: 32px; padding: 0; justify-content: center; border-radius: 6px; }

        /* ── Empty state ── */
        .empty-state {
            text-align: center;
            padding: 64px 24px;
            background: #fff;
            border-radius: var(--radius);
            border: 1px dashed var(--c-border);
        }
        .empty-state__icon {
            width: 56px; height: 56px;
            background: #f5f3ff;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 16px;
            color: var(--c-purple);
        }
        .empty-state h3 { font-size: 16px; font-weight: 700; color: var(--c-text); margin-bottom: 8px; }
        .empty-state p  { font-size: 14px; color: var(--c-muted); margin-bottom: 24px; line-height: 1.55; }

        /* ── Canvas drawer ── */
        .canvas-overlay {
            position: fixed; inset: 0;
            background: rgba(11,9,23,.55);
            backdrop-filter: blur(4px);
            z-index: 200;
            opacity: 0; pointer-events: none;
            transition: opacity .25s ease;
        }
        .canvas-overlay.open { opacity: 1; pointer-events: all; }

        .canvas-drawer {
            position: fixed;
            top: 0; right: 0; bottom: 0;
            width: 520px; max-width: 100vw;
            background: #fff;
            box-shadow: -8px 0 40px rgba(0,0,0,.15);
            z-index: 201;
            display: flex; flex-direction: column;
            transform: translateX(100%);
            transition: transform .3s cubic-bezier(0.4,0,0.2,1);
            overflow: hidden;
        }
        .canvas-drawer.open { transform: translateX(0); }

        .canvas-header {
            display: flex; align-items: center; justify-content: space-between;
            padding: 20px 24px;
            border-bottom: 1px solid var(--c-border);
            flex-shrink: 0;
            background: var(--c-dark);
            color: #fff;
        }
        .canvas-header h2 { font-size: 16px; font-weight: 700; color: #fff; }
        .canvas-header p  { font-size: 13px; color: rgba(255,255,255,.5); margin-top: 2px; }

        .canvas-close {
            width: 32px; height: 32px;
            background: rgba(255,255,255,.1);
            border: none; border-radius: 6px;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            color: rgba(255,255,255,.7);
            transition: background .15s;
            flex-shrink: 0;
        }
        .canvas-close:hover { background: rgba(255,255,255,.2); color: #fff; }

        .canvas-body {
            flex: 1; overflow-y: auto;
            padding: 24px;
        }

        .canvas-footer {
            padding: 16px 24px;
            border-top: 1px solid var(--c-border);
            display: flex; gap: 10px; justify-content: flex-end;
            flex-shrink: 0;
        }

        /* ── Form elements in canvas ── */
        .form-group { margin-bottom: 18px; }
        .form-label { display: block; font-size: 13px; font-weight: 700; color: var(--c-text); margin-bottom: 5px; }
        .form-hint  { font-size: 12px; color: var(--c-muted); margin-bottom: 6px; line-height: 1.5; }
        .form-input, .form-select, .form-textarea {
            width: 100%; padding: 10px 14px;
            background: var(--c-light);
            border: 1.5px solid var(--c-border);
            border-radius: 8px;
            color: var(--c-text);
            font-family: var(--font-base);
            font-size: 14px;
            outline: none;
            transition: border-color .15s;
        }
        .form-input:focus, .form-select:focus, .form-textarea:focus { border-color: var(--c-purple); background: #fff; }
        .form-textarea { resize: vertical; min-height: 80px; line-height: 1.55; }
        .form-select   { cursor: pointer; }
        .form-error    { font-size: 12px; color: #e11d48; margin-top: 4px; display: none; }
        .form-error.show { display: block; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }

        .readonly-field {
            width: 100%; padding: 10px 14px;
            background: #fafafa;
            border: 1.5px solid var(--c-border);
            border-radius: 8px;
            color: var(--c-muted);
            font-size: 14px;
            line-height: 1.55;
        }

        /* ── Notice banner ── */
        .notice {
            display: flex; align-items: flex-start; gap: 10px;
            padding: 12px 14px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 20px;
            line-height: 1.5;
        }
        .notice-info   { background: #f0f9ff; border: 1px solid #bae6fd; color: #0369a1; }
        .notice-locked { background: #fefce8; border: 1px solid #fef08a; color: #854d0e; }

        /* ── Pièces jointes ── */
        .attach-section {
            margin-top: 24px;
            border-top: 1px solid var(--c-border);
            padding-top: 20px;
        }
        .attach-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
            gap: 12px;
        }
        .attach-section-header h3 {
            font-size: 13px;
            font-weight: 700;
            color: var(--c-text);
            margin: 0 0 2px;
        }
        .attach-section-header p {
            font-size: 11px;
            color: var(--c-muted);
            margin: 0;
        }
        .attach-upload-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: var(--c-light);
            border: 1.5px solid var(--c-border);
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            color: var(--c-text);
            cursor: pointer;
            transition: all .15s;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .attach-upload-btn:hover { background: #e9e8f5; border-color: var(--c-purple); }
        .attach-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 9px 12px;
            border: 1px solid var(--c-border);
            border-radius: 8px;
            margin-bottom: 6px;
            background: #fafafa;
            transition: background .15s;
        }
        .attach-item:hover { background: #f5f3ff; }
        .attach-item-icon {
            width: 36px;
            height: 36px;
            border-radius: 7px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            overflow: hidden;
            background: var(--c-light);
            flex-shrink: 0;
        }
        .attach-item-name {
            font-size: 13px;
            font-weight: 600;
            color: var(--c-text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .attach-item-meta {
            font-size: 11px;
            color: var(--c-muted);
            margin-top: 1px;
        }
        .attach-label-badge {
            font-size: 10px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 10px;
            background: #ede9fe;
            color: #6d28d9;
            white-space: nowrap;
        }
        .attach-progress {
            font-size: 12px;
            color: var(--c-muted);
            padding: 6px 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .attach-progress::before {
            content: '';
            width: 14px;
            height: 14px;
            border: 2px solid var(--c-border);
            border-top-color: var(--c-purple);
            border-radius: 50%;
            animation: spin .7s linear infinite;
            flex-shrink: 0;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* ── Label select éditable ── */
        .attach-label-select {
            font-size: 10px;
            font-weight: 700;
            padding: 3px 22px 3px 8px;
            border-radius: 10px;
            background: #ede9fe;
            color: #6d28d9;
            border: 1.5px solid transparent;
            cursor: pointer;
            outline: none;
            appearance: none;
            -webkit-appearance: none;
            white-space: nowrap;
            flex-shrink: 0;
            transition: background .15s, border-color .15s;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 24 24' fill='none' stroke='%236d28d9' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 6px center;
        }
        .attach-label-select:hover  { background-color: #ddd6fe; border-color: #a78bfa; }
        .attach-label-select:focus  { background-color: #ddd6fe; border-color: #7c3aed; }
        .attach-label-select.saving { opacity: .55; pointer-events: none; }
        .attach-label-select.saved  { background-color: #dcfce7; color: #16a34a;
                                       border-color: #86efac;
                                       background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 24 24' fill='none' stroke='%2316a34a' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 13l4 4L19 7'/%3E%3C/svg%3E"); }

        /* ── Modale de confirmation ── */
        .confirm-overlay {
            position: fixed; inset: 0;
            background: rgba(11,9,23,.55);
            backdrop-filter: blur(4px);
            z-index: 400;
            display: flex; align-items: center; justify-content: center;
            padding: 16px;
            opacity: 0; pointer-events: none;
            transition: opacity .2s;
        }
        .confirm-overlay.open { opacity: 1; pointer-events: all; }
        .confirm-dialog {
            background: #fff;
            border-radius: 18px;
            padding: 32px 28px 24px;
            width: 360px;
            max-width: 100%;
            box-shadow: 0 24px 64px rgba(0,0,0,.18);
            text-align: center;
            transform: scale(.94) translateY(12px);
            transition: transform .25s cubic-bezier(0.34,1.56,0.64,1);
        }
        .confirm-overlay.open .confirm-dialog { transform: scale(1) translateY(0); }
        .confirm-icon-wrap {
            width: 52px; height: 52px;
            background: #fef2f2;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 16px;
            color: #e11d48;
        }
        .confirm-dialog h3  { font-size: 16px; font-weight: 700; color: var(--c-text); margin-bottom: 8px; }
        .confirm-dialog p   { font-size: 13px; color: var(--c-muted); line-height: 1.55; margin-bottom: 24px; }
        .confirm-dialog p strong { color: var(--c-text); }
        .confirm-btns { display: flex; gap: 10px; }
        .confirm-btns .btn { flex: 1; justify-content: center; }
        .btn-danger { background: #e11d48; color: #fff; }
        .btn-danger:hover { background: #be123c; }

        /* ── Responsive ── */
        @media (max-width: 768px) {
            .canvas-drawer { width: 100vw; }
            .form-row { grid-template-columns: 1fr; }
            .acc-fields { grid-template-columns: 1fr; }
            .acc-field-full { grid-column: 1; }
            .acc-progress-label { display: none; }
            .acc-header-right .pill { display: none; }
        }
        @media (max-width: 480px) {
            .acc-header { padding: 14px 16px; }
            .acc-body   { padding: 0 16px 18px; }
        }
    </style>
</head>
<body>

<div class="sidebar-overlay" id="sidebar-overlay"></div>

<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <a href="/"><span class="logo-mark">CodeBzh</span></a>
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
        <a href="/client/dashboard">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            Tableau de bord
        </a>
        <a href="/client/project" class="active">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            Mes projets
        </a>
        <a href="/client/messages">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
            Messages
            <?php if ($unreadCount > 0): ?>
                <span class="nav-badge"><?= $unreadCount ?></span>
            <?php else: ?>
                <span class="nav-badge" style="display:none">0</span>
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
</header>

<!-- Contenu principal -->
<main class="main-content">

    <div class="page-header" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;">
        <div>
            <h1><?= count($projects) === 1 ? 'Votre projet' : 'Mes projets' ?></h1>
            <p><?= count($projects) === 0
                ? 'Soumettez votre première demande, nous vous répondrons rapidement.'
                : (count($projects) === 1
                    ? 'Suivez l\'avancement de votre projet et échangez avec notre équipe.'
                    : 'Suivez l\'avancement de vos ' . count($projects) . ' projets.') ?></p>
        </div>
        <button class="btn btn-primary" id="btn-new-project">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            Nouveau projet
        </button>
    </div>

    <!-- Liste des projets -->
    <?php if (empty($projects)): ?>
        <div class="empty-state">
            <div class="empty-state__icon">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            </div>
            <h3>Aucun projet pour l'instant</h3>
            <p>Soumettez votre première demande de projet.<br>Notre équipe vous répondra rapidement avec un devis personnalisé.</p>
            <button class="btn btn-primary" id="btn-empty-new">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Soumettre une demande
            </button>
        </div>
    <?php else: ?>
        <div class="acc-list">
        <?php
        $steps      = ['devis','devis_envoye','valide','en_cours','recette','livre'];
        $stepLabels = ['Devis','Devis envoyé','Validé','En cours','Recette','Livré'];
        foreach ($projects as $p):
            $editable    = $p['status'] === 'devis';
            $typeLabel   = $typeLabels[$p['type']] ?? ucfirst($p['type']);
            $currentStep = array_search($p['status'], $steps);
            if ($currentStep === false) $currentStep = 0;

            $fields = [
                ['description',      'Activité / description'],
                ['target_audience',  'Clients cibles'],
                ['competitors',      'Concurrents / références'],
                ['color_preferences','Couleurs et style'],
                ['reference_sites',  'Sites inspirants'],
                ['specific_features','Fonctionnalités souhaitées'],
            ];
        ?>
            <div class="acc-item" data-id="<?= (int)$p['id'] ?>">

                <!-- En-tête cliquable -->
                <div class="acc-header">
                    <div class="acc-header-left">
                        <?php $hasLogo = isset($projectLogos[$p['id']]); ?>
                        <div class="acc-icon<?= $hasLogo ? ' acc-icon--logo' : '' ?>" id="acc-icon-<?= (int)$p['id'] ?>">
                            <?php if ($hasLogo): ?>
                                <img class="acc-icon__img"
                                     src="/uploads/project_files/<?= sanitize($projectLogos[$p['id']]) ?>"
                                     alt="Logo" />
                            <?php else: ?>
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                            <?php endif; ?>
                        </div>
                        <div style="min-width:0;">
                            <div class="acc-title"><?= sanitize($p['nom']) ?></div>
                            <div class="acc-meta">
                                <span><?= sanitize($typeLabel) ?></span>
                                <span style="color:var(--c-border)">·</span>
                                <span><?= formatDate($p['created_at'], 'd/m/Y') ?></span>
                                <?php if (!empty($p['end_date'])): ?>
                                    <span style="color:var(--c-border)">·</span>
                                    <span>Livraison : <?= formatDate($p['end_date']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="acc-header-right">
                        <span class="pill <?= getStatusColor($p['status']) ?>"><?= getStatusLabel($p['status']) ?></span>
                        <svg class="acc-chevron" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </div>
                </div>

                <!-- Corps extensible -->
                <div class="acc-body-wrap">
                    <div class="acc-body-inner">
                        <div class="acc-body">

                            <!-- Étapes de progression -->
                            <div class="acc-progress">
                                <?php foreach ($steps as $si => $sv): ?>
                                    <div class="acc-progress-step <?= $si < $currentStep ? 'done' : ($si === $currentStep ? 'current' : '') ?>">
                                        <div class="acc-progress-dot">
                                            <?php if ($si < $currentStep): ?>
                                                <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            <?php endif; ?>
                                        </div>
                                        <span class="acc-progress-label"><?= $stepLabels[$si] ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($editable): ?>
                            <!-- ── Formulaire inline éditable ── -->
                            <div class="acc-edit-form" data-id="<?= (int)$p['id'] ?>">
                                <div class="acc-fields" style="margin-bottom:14px;">
                                    <div class="acc-field">
                                        <div class="acc-field-label">Nom du projet <span style="color:#e11d48">*</span></div>
                                        <input type="text" class="acc-edit-field" name="nom"
                                               value="<?= htmlspecialchars($p['nom'], ENT_QUOTES) ?>"
                                               placeholder="Ex : Site vitrine plombier Rennes" />
                                    </div>
                                    <div class="acc-field">
                                        <div class="acc-field-label">Type de projet <span style="color:#e11d48">*</span></div>
                                        <select class="acc-edit-field" name="type">
                                            <option value="">— Choisir —</option>
                                            <?php foreach ($typeLabels as $tk => $tl): ?>
                                                <option value="<?= $tk ?>" <?= $p['type'] === $tk ? 'selected' : '' ?>><?= $tl ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="acc-fields">
                                    <?php
                                    $placeholders = [
                                        'description'      => 'Décrivez votre activité, zone d\'intervention…',
                                        'target_audience'  => 'Particuliers, professionnels, une région précise ?',
                                        'competitors'      => 'Sites concurrents ou que vous trouvez réussis…',
                                        'color_preferences'=> 'Ambiance souhaitée, couleurs, style épuré…',
                                        'reference_sites'  => 'Sites tous secteurs qui vous plaisent…',
                                        'specific_features'=> 'Formulaire de devis, galerie photos, prise de RDV…',
                                    ];
                                    foreach ($fields as [$key, $label]): ?>
                                        <div class="acc-field">
                                            <div class="acc-field-label"><?= $label ?></div>
                                            <textarea class="acc-edit-field" name="<?= $key ?>"
                                                      placeholder="<?= htmlspecialchars($placeholders[$key] ?? '', ENT_QUOTES) ?>"><?= sanitize($p[$key] ?? '') ?></textarea>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="acc-fields" style="margin-top:14px;">
                                    <div class="acc-field">
                                        <div class="acc-field-label">Budget indicatif (€)</div>
                                        <input type="number" class="acc-edit-field" name="budget" min="0"
                                               value="<?= htmlspecialchars($p['budget'] ?? '', ENT_QUOTES) ?>"
                                               placeholder="Ex : 1500" />
                                    </div>
                                    <div></div>
                                </div>
                            </div>

                            <?php else: ?>
                            <!-- ── Vue lecture seule ── -->
                            <div class="acc-fields">
                                <?php foreach ($fields as [$key, $label]): ?>
                                    <div class="acc-field">
                                        <div class="acc-field-label"><?= $label ?></div>
                                        <?php if (!empty($p[$key])): ?>
                                            <div class="acc-field-value"><?= nl2br(sanitize($p[$key] ?? '')) ?></div>
                                        <?php else: ?>
                                            <div class="acc-field-empty">Non renseigné</div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (!empty($p['budget']) || !empty($p['delivered_url'])): ?>
                                    <div class="acc-field acc-field-full" style="display:flex;gap:24px;flex-wrap:wrap;">
                                        <?php if (!empty($p['budget'])): ?>
                                            <div>
                                                <div class="acc-field-label">Budget indicatif</div>
                                                <div class="acc-field-value"><?= sanitize($p['budget']) ?> €</div>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($p['delivered_url'])): ?>
                                            <div>
                                                <div class="acc-field-label">URL livrée</div>
                                                <div class="acc-field-value">
                                                    <a href="<?= sanitize($p['delivered_url']) ?>" target="_blank" rel="noopener noreferrer" style="color:var(--c-purple);text-decoration:underline;"><?= sanitize($p['delivered_url']) ?></a>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <!-- Actions -->
                            <div class="acc-actions">
                                <?php if ($editable): ?>
                                    <button class="btn btn-primary btn-sm btn-save-project" data-id="<?= (int)$p['id'] ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Enregistrer
                                    </button>
                                <?php endif; ?>
                                <button class="btn btn-secondary btn-sm btn-attach-project" data-id="<?= (int)$p['id'] ?>">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                                    Pièces jointes
                                </button>
                                <?php if ($editable): ?>
                                    <span class="acc-save-feedback" id="save-feedback-<?= (int)$p['id'] ?>">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        Enregistré
                                    </span>
                                <?php endif; ?>
                            </div>

                            <!-- Pièces jointes inline (chargées à l'ouverture) -->
                            <div class="acc-attach-wrap" id="acc-attach-<?= (int)$p['id'] ?>" style="display:none;"></div>

                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>

</main>

<!-- ══════════════════════════════════════════════════════════
     CANVAS DRAWER — Création / édition / visualisation
══════════════════════════════════════════════════════════ -->
<div class="canvas-overlay" id="canvas-overlay"></div>
<div class="canvas-drawer" id="canvas-drawer" role="dialog" aria-modal="true" aria-labelledby="canvas-title">

    <div class="canvas-header">
        <div>
            <h2 id="canvas-title">Nouveau projet</h2>
            <p id="canvas-subtitle">Remplissez les informations ci-dessous</p>
        </div>
        <button class="canvas-close" id="canvas-close" aria-label="Fermer">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <div class="canvas-body" id="canvas-body">
        <!-- Contenu injecté dynamiquement par JS -->
    </div>

    <div class="canvas-footer" id="canvas-footer">
        <button class="btn btn-ghost" id="canvas-cancel">Annuler</button>
        <button class="btn btn-primary" id="canvas-submit">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            Envoyer la demande
        </button>
    </div>
</div>

<!-- ── Modale de confirmation suppression ── -->
<div class="confirm-overlay" id="confirm-overlay" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
    <div class="confirm-dialog">
        <div class="confirm-icon-wrap">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        </div>
        <h3 id="confirm-title">Supprimer le fichier ?</h3>
        <p id="confirm-message">Ce fichier sera supprimé définitivement.</p>
        <div class="confirm-btns">
            <button class="btn btn-secondary" id="confirm-cancel">Annuler</button>
            <button class="btn btn-danger" id="confirm-ok">Supprimer</button>
        </div>
    </div>
</div>

<script src="/client/assets/portal.js"></script>
<script>
/* ── Données PHP → JS ───────────────────────────────────────────────────── */
const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
const PROJECTS   = <?= json_encode(array_values($projects)) ?>;
const TYPE_LABELS = <?= json_encode($typeLabels) ?>;

/* ── Helpers ────────────────────────────────────────────────────────────── */
const overlay = document.getElementById('canvas-overlay');
const drawer  = document.getElementById('canvas-drawer');
const titleEl = document.getElementById('canvas-title');
const subEl   = document.getElementById('canvas-subtitle');
const bodyEl  = document.getElementById('canvas-body');
const footerEl= document.getElementById('canvas-footer');
const submitBtn = document.getElementById('canvas-submit');

let currentMode   = 'create'; // 'create' | 'edit' | 'view'
let currentProject = null;

function openCanvas() {
    overlay.classList.add('open');
    drawer.classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeCanvas() {
    overlay.classList.remove('open');
    drawer.classList.remove('open');
    document.body.style.overflow = '';
    currentProject = null;
}

overlay.addEventListener('click', closeCanvas);
document.getElementById('canvas-close').addEventListener('click', closeCanvas);
document.getElementById('canvas-cancel').addEventListener('click', closeCanvas);

/* ── Template formulaire ────────────────────────────────────────────────── */
function projectFormHTML(p = null, readonly = false) {
    const v = (key) => p ? (p[key] || '') : '';
    const inp = (id, label, hint, placeholder, type = 'input') => {
        const val = v(id);
        if (type === 'input') {
            return `<div class="form-group">
                <label class="form-label" for="f-${id}">${label}</label>
                ${hint ? `<p class="form-hint">${hint}</p>` : ''}
                ${readonly
                    ? `<div class="readonly-field">${val || '<span style="color:#bbb">Non renseigné</span>'}</div>`
                    : `<input class="form-input" id="f-${id}" name="${id}" type="text" placeholder="${placeholder}" value="${val.replace(/"/g,'&quot;')}" />`
                }
                <p class="form-error" id="err-${id}"></p>
            </div>`;
        }
        return `<div class="form-group">
            <label class="form-label" for="f-${id}">${label}</label>
            ${hint ? `<p class="form-hint">${hint}</p>` : ''}
            ${readonly
                ? `<div class="readonly-field" style="min-height:60px;">${val || '<span style="color:#bbb">Non renseigné</span>'}</div>`
                : `<textarea class="form-textarea" id="f-${id}" name="${id}" placeholder="${placeholder}">${val}</textarea>`
            }
            <p class="form-error" id="err-${id}"></p>
        </div>`;
    };

    const typeOptions = Object.entries(TYPE_LABELS).map(([k,l]) =>
        `<option value="${k}" ${v('type') === k ? 'selected' : ''}>${l}</option>`
    ).join('');

    const typeField = readonly
        ? `<div class="form-group">
            <label class="form-label">Type de projet</label>
            <div class="readonly-field">${TYPE_LABELS[v('type')] || 'Non renseigné'}</div>
          </div>`
        : `<div class="form-group">
            <label class="form-label" for="f-type">Type de projet <span style="color:#e11d48">*</span></label>
            <select class="form-select" id="f-type" name="type">
                <option value="">— Choisir —</option>
                ${typeOptions}
            </select>
            <p class="form-error" id="err-type"></p>
          </div>`;

    const budgetField = readonly
        ? `<div class="form-group">
            <label class="form-label">Budget indicatif</label>
            <div class="readonly-field">${v('budget') ? v('budget') + ' €' : '<span style="color:#bbb">Non renseigné</span>'}</div>
          </div>`
        : `<div class="form-group">
            <label class="form-label" for="f-budget">Budget indicatif (€)</label>
            <p class="form-hint">Facultatif — aide à calibrer le devis.</p>
            <input class="form-input" id="f-budget" name="budget" type="number" min="0" placeholder="Ex : 1500" value="${v('budget')}" />
          </div>`;

    return `
        ${inp('nom', 'Nom du projet <span style="color:#e11d48">*</span>', '', 'Ex : Site vitrine plombier Rennes')}
        ${typeField}
        ${inp('description', 'Votre activité', 'Décrivez votre activité, zone d\'intervention, ce qui vous différencie.', 'Ex : Plombier à Rennes depuis 10 ans...', 'textarea')}
        ${inp('target_audience', 'Clients cibles', 'Particuliers, professionnels, une région précise ?', 'Ex : Particuliers en Ille-et-Vilaine...', 'textarea')}
        ${inp('competitors', 'Concurrents / références', 'Sites concurrents ou que vous trouvez réussis.', 'Ex : site-concurrent.fr...', 'textarea')}
        ${inp('color_preferences', 'Couleurs et style', 'Préférences visuelles, ambiance souhaitée.', 'Ex : Bleu et blanc, style épuré...', 'textarea')}
        ${inp('reference_sites', 'Sites inspirants', 'Sites (tous secteurs) qui vous plaisent.', 'Ex : apple.com, leboncoin.fr...', 'textarea')}
        ${inp('specific_features', 'Fonctionnalités souhaitées', 'Formulaire, galerie, prise de RDV, FAQ...', 'Ex : Formulaire de devis, galerie photos...', 'textarea')}
        ${budgetField}
    `;
}

/* ── Mode CRÉATION ──────────────────────────────────────────────────────── */
function openCreate() {
    currentMode    = 'create';
    currentProject = null;
    titleEl.textContent = 'Nouveau projet';
    subEl.textContent   = 'Tous les champs marqués * sont obligatoires.';
    bodyEl.innerHTML    = projectFormHTML(null, false);
    submitBtn.textContent = 'Envoyer la demande';
    submitBtn.style.display = '';
    submitBtn.onclick = null;
    document.getElementById('canvas-cancel').textContent = 'Annuler';
    openCanvas();
}

/* ── Soumission (création uniquement) ──────────────────────────────────── */
submitBtn.addEventListener('click', async () => {
    const get = (id) => {
        const el = document.getElementById('f-' + id);
        return el ? el.value.trim() : '';
    };

    document.querySelectorAll('.form-error').forEach(e => { e.textContent = ''; e.classList.remove('show'); });

    const nom  = get('nom');
    const type = get('type');
    let valid  = true;

    if (!nom)  { const e = document.getElementById('err-nom');  if (e) { e.textContent = 'Le nom du projet est requis.'; e.classList.add('show'); } valid = false; }
    if (!type) { const e = document.getElementById('err-type'); if (e) { e.textContent = 'Choisissez un type de projet.'; e.classList.add('show'); } valid = false; }
    if (!valid) return;

    const payload = new FormData();
    payload.append('csrf_token',        CSRF_TOKEN);
    payload.append('nom',               nom);
    payload.append('type',              type);
    payload.append('description',       get('description'));
    payload.append('target_audience',   get('target_audience'));
    payload.append('competitors',       get('competitors'));
    payload.append('color_preferences', get('color_preferences'));
    payload.append('reference_sites',   get('reference_sites'));
    payload.append('specific_features', get('specific_features'));
    payload.append('budget',            get('budget'));

    submitBtn.disabled    = true;
    submitBtn.textContent = 'Enregistrement…';

    try {
        const res  = await fetch('/api/client_project', { method: 'POST', body: payload });
        const json = await res.json();
        if (json.success) {
            closeCanvas();
            window.location.reload();
        } else {
            alert(json.message || 'Une erreur est survenue.');
            submitBtn.disabled    = false;
            submitBtn.textContent = 'Envoyer la demande';
        }
    } catch {
        alert('Erreur réseau. Veuillez réessayer.');
        submitBtn.disabled    = false;
        submitBtn.textContent = 'Envoyer la demande';
    }
});

/* ── Listeners boutons ──────────────────────────────────────────────────── */
document.getElementById('btn-new-project')?.addEventListener('click', openCreate);
document.getElementById('btn-empty-new')?.addEventListener('click', openCreate);

/* ── Sauvegarde inline (projets au statut devis) ── */
document.querySelectorAll('.btn-save-project').forEach(btn => {
    btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        const id   = parseInt(btn.dataset.id);
        const form = document.querySelector(`.acc-edit-form[data-id="${id}"]`);
        if (!form) return;

        const get  = (name) => { const el = form.querySelector(`[name="${name}"]`); return el ? el.value.trim() : ''; };
        const nom  = get('nom');
        const type = get('type');

        if (!nom || !type) {
            if (!nom)  { const el = form.querySelector('[name="nom"]');  if (el) el.focus(); }
            else if (!type) { const el = form.querySelector('[name="type"]'); if (el) el.focus(); }
            return;
        }

        const originalHTML  = btn.innerHTML;
        btn.disabled        = true;
        btn.textContent     = 'Enregistrement…';

        const payload = new URLSearchParams();
        payload.append('csrf_token',        CSRF_TOKEN);
        payload.append('id',                id);
        payload.append('nom',               nom);
        payload.append('type',              type);
        payload.append('description',       get('description'));
        payload.append('target_audience',   get('target_audience'));
        payload.append('competitors',       get('competitors'));
        payload.append('color_preferences', get('color_preferences'));
        payload.append('reference_sites',   get('reference_sites'));
        payload.append('specific_features', get('specific_features'));
        payload.append('budget',            get('budget'));

        try {
            const res  = await fetch('/api/client_project', {
                method: 'PUT',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: payload.toString(),
            });
            const json = await res.json();

            if (json.success) {
                // Mettre à jour le titre dans l'en-tête de l'accordéon
                const item = form.closest('.acc-item');
                if (item) {
                    const titleEl = item.querySelector('.acc-title');
                    const metaSpan = item.querySelector('.acc-meta span');
                    if (titleEl) titleEl.textContent = nom;
                    if (metaSpan) metaSpan.textContent = TYPE_LABELS[type] || type;
                }
                // Mettre à jour le tableau PROJECTS en mémoire
                const p = PROJECTS.find(x => x.id == id);
                if (p) { p.nom = nom; p.type = type; }

                // Feedback visuel
                const feedback = document.getElementById(`save-feedback-${id}`);
                if (feedback) { feedback.classList.add('show'); setTimeout(() => feedback.classList.remove('show'), 3000); }
                btn.innerHTML = originalHTML;
                btn.disabled  = false;
            } else {
                alert(json.message || 'Une erreur est survenue.');
                btn.innerHTML = originalHTML;
                btn.disabled  = false;
            }
        } catch {
            alert('Erreur réseau. Veuillez réessayer.');
            btn.innerHTML = originalHTML;
            btn.disabled  = false;
        }
    });
});

/* ── Pièces jointes via bouton inline ── */
document.querySelectorAll('.btn-attach-project').forEach(btn => {
    btn.addEventListener('click', (e) => {
        e.stopPropagation();
        const id     = parseInt(btn.dataset.id);
        const wrap   = document.getElementById(`acc-attach-${id}`);
        if (!wrap) return;

        if (wrap.style.display === 'none') {
            wrap.style.display = '';
            if (!wrap.dataset.loaded) {
                wrap.dataset.loaded = '1';
                wrap.innerHTML = attachSectionHTML();
                loadProjectAttachments(id);
                initAttachUpload(id);
            }
            btn.textContent = '× Fermer les fichiers';
        } else {
            wrap.style.display = 'none';
            btn.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg> Pièces jointes`;
        }
    });
});

/* ── Accordéon ── */
document.querySelectorAll('.acc-header').forEach(header => {
    header.addEventListener('click', () => {
        const item   = header.closest('.acc-item');
        const isOpen = item.classList.contains('open');

        // Fermer tous les items ouverts
        document.querySelectorAll('.acc-item.open').forEach(i => i.classList.remove('open'));

        // Ouvrir celui qui était fermé
        if (!isOpen) item.classList.add('open');
    });
});

/* Fermer avec Escape */
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeCanvas(); });

/* ════════════════════════════════════════════════════════════
   PIÈCES JOINTES DE PROJET
════════════════════════════════════════════════════════════ */

/* ── Helpers ── */
function escHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}
function fmtSize(bytes) {
    bytes = parseInt(bytes, 10);
    if (bytes < 1024)    return bytes + ' o';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' Ko';
    return (bytes / 1048576).toFixed(1) + ' Mo';
}
function fileIcon(mime) {
    if (!mime) return '📎';
    if (mime.startsWith('image/')) return '🖼️';  // fallback si pas de stored_name
    if (mime === 'application/pdf') return '📄';
    if (mime.includes('word') || mime.includes('document')) return '📝';
    if (mime.includes('excel') || mime.includes('spreadsheet') || mime === 'text/csv') return '📊';
    if (mime.includes('zip') || mime.includes('rar') || mime.includes('7z')) return '🗜️';
    return '📎';
}
const LABEL_NAMES = { charte: 'Charte', logo: 'Logo', maquette: 'Maquette', autre: 'Autre' };

function filePreview(mime, storedName) {
    if (mime && mime.startsWith('image/') && storedName) {
        return `<img src="/uploads/project_files/${escHtml(storedName)}"
                     alt="Aperçu"
                     style="width:100%;height:100%;object-fit:cover;border-radius:7px;display:block;"
                     loading="lazy" />`;
    }
    return fileIcon(mime);
}

/* ── HTML de la section pièces jointes ── */
function attachSectionHTML() {
    return `
    <div class="attach-section" id="attach-section">
        <div class="attach-section-header">
            <div>
                <h3>Pièces jointes</h3>
                <p>Charte graphique, logo, maquettes, documents…</p>
            </div>
            <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
                <select id="attach-label-sel" style="font-size:12px;padding:5px 8px;border:1.5px solid var(--c-border);border-radius:7px;background:var(--c-light);color:var(--c-text);outline:none;cursor:pointer;">
                    <option value="autre">Autre</option>
                    <option value="logo">Logo</option>
                    <option value="charte">Charte</option>
                    <option value="maquette">Maquette</option>
                </select>
                <label for="attach-file-input" class="attach-upload-btn">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    Ajouter un fichier
                </label>
                <input type="file" id="attach-file-input" style="display:none;" multiple />
            </div>
        </div>
        <div id="attach-progress" style="display:none;" class="attach-progress">Envoi en cours…</div>
        <div id="attach-list"><div style="text-align:center;padding:20px 0;font-size:13px;color:var(--c-muted);">Chargement…</div></div>
    </div>`;
}

/* ── Modale de confirmation ── */
function showConfirm(filename) {
    return new Promise(resolve => {
        const overlay   = document.getElementById('confirm-overlay');
        const msgEl     = document.getElementById('confirm-message');
        const okBtn     = document.getElementById('confirm-ok');
        const cancelBtn = document.getElementById('confirm-cancel');

        msgEl.innerHTML = `<strong>${escHtml(filename)}</strong> sera supprimé définitivement. Cette action est irréversible.`;
        overlay.classList.add('open');
        okBtn.focus();

        function cleanup(result) {
            overlay.classList.remove('open');
            okBtn.removeEventListener('click', onOk);
            cancelBtn.removeEventListener('click', onCancel);
            overlay.removeEventListener('click', onBg);
            document.removeEventListener('keydown', onKey);
            resolve(result);
        }
        const onOk     = ()  => cleanup(true);
        const onCancel = ()  => cleanup(false);
        const onBg     = (e) => { if (e.target === overlay) cleanup(false); };
        const onKey    = (e) => { if (e.key === 'Escape') cleanup(false); };

        okBtn.addEventListener('click',     onOk);
        cancelBtn.addEventListener('click', onCancel);
        overlay.addEventListener('click',   onBg);
        document.addEventListener('keydown', onKey);
    });
}

/* ── Charger la liste ── */
async function loadProjectAttachments(projectId) {
    const listEl = document.getElementById('attach-list');
    if (!listEl) return;

    try {
        const res  = await fetch(`/api/project_attachments?project_id=${projectId}`);
        const json = await res.json();

        if (!json.success) {
            listEl.innerHTML = `<p style="font-size:12px;color:#e11d48;padding:8px 0;">Erreur : ${escHtml(json.message)}</p>`;
            return;
        }

        if (!json.attachments.length) {
            listEl.innerHTML = `<p style="font-size:13px;color:var(--c-muted);text-align:center;padding:20px 0;">Aucun fichier pour l'instant.</p>`;
            return;
        }

        const labelOpts = (current) => ['autre','logo','charte','maquette'].map(v =>
            `<option value="${v}" ${current===v?'selected':''}>${escHtml(LABEL_NAMES[v]||v)}</option>`
        ).join('');

        listEl.innerHTML = json.attachments.map(a => `
            <div class="attach-item" data-attach-id="${a.id}">
                <div class="attach-item-icon">${filePreview(a.mime_type, a.stored_name)}</div>
                <div style="flex:1;min-width:0;">
                    <div class="attach-item-name" title="${escHtml(a.original_name)}">${escHtml(a.original_name)}</div>
                    <div class="attach-item-meta">${fmtSize(a.file_size)} · par ${escHtml(a.prenom)} ${escHtml(a.nom)}</div>
                </div>
                <select class="attach-label-select" data-id="${a.id}" title="Modifier le type">
                    ${labelOpts(a.label)}
                </select>
                <a href="/api/project_attachments?action=download&id=${a.id}"
                   class="btn btn-ghost btn-sm btn-icon" title="Télécharger" style="flex-shrink:0;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                </a>
                <button class="btn btn-ghost btn-sm btn-icon btn-del-attach"
                        data-id="${a.id}" data-name="${escHtml(a.original_name)}"
                        title="Supprimer" style="flex-shrink:0;color:#e11d48;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            </div>
        `).join('');

        // Changement de label → auto-save
        listEl.querySelectorAll('.attach-label-select').forEach(sel => {
            sel.addEventListener('change', async () => {
                sel.classList.add('saving');
                const fd = new FormData();
                fd.append('csrf_token', CSRF_TOKEN);
                fd.append('action',     'update_label');
                fd.append('id',         sel.dataset.id);
                fd.append('label',      sel.value);
                try {
                    const r = await fetch('/api/project_attachments', { method: 'POST', body: fd });
                    const j = await r.json();
                    sel.classList.remove('saving');
                    if (j.success) {
                        sel.classList.add('saved');
                        setTimeout(() => sel.classList.remove('saved'), 1800);
                        // Mettre à jour l'icône si le label modifié est "logo"
                        await loadAndRefreshIcon(projectId);
                    } else {
                        alert(j.message || 'Erreur lors de la mise à jour.');
                    }
                } catch {
                    sel.classList.remove('saving');
                    alert('Erreur réseau.');
                }
            });
        });

        // Suppression avec modale custom
        listEl.querySelectorAll('.btn-del-attach').forEach(btn => {
            btn.addEventListener('click', async () => {
                const confirmed = await showConfirm(btn.dataset.name || 'ce fichier');
                if (!confirmed) return;
                await deleteProjectAttachment(parseInt(btn.dataset.id, 10), projectId);
            });
        });

        // Mettre à jour l'icône avec le logo le plus récent
        updateAccIcon(projectId, json.attachments);

    } catch {
        listEl.innerHTML = `<p style="font-size:12px;color:#e11d48;padding:8px 0;">Erreur réseau.</p>`;
    }
}

/* ── Rafraîchir l'icône après un changement de label ── */
async function loadAndRefreshIcon(projectId) {
    try {
        const res  = await fetch(`/api/project_attachments?project_id=${projectId}`);
        const json = await res.json();
        if (json.success) updateAccIcon(projectId, json.attachments);
    } catch { /* silencieux */ }
}

/* ── Mettre à jour l'icône de l'accordéon avec le logo ── */
function updateAccIcon(projectId, attachments) {
    const iconEl = document.getElementById(`acc-icon-${projectId}`);
    if (!iconEl) return;

    const logo = attachments.find(a => a.label === 'logo');

    if (logo) {
        iconEl.classList.add('acc-icon--logo');
        iconEl.innerHTML = `<img class="acc-icon__img" src="/uploads/project_files/${escHtml(logo.stored_name)}" alt="Logo" />`;
    } else {
        // Aucun logo → revenir à l'icône par défaut
        iconEl.classList.remove('acc-icon--logo');
        iconEl.innerHTML = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>`;
    }
}

/* ── Supprimer un fichier ── */
async function deleteProjectAttachment(id, projectId) {
    const item = document.querySelector(`.attach-item[data-attach-id="${id}"]`);
    if (item) item.style.opacity = '0.4';

    try {
        const fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('action',     'delete');
        fd.append('id',         id);

        const res  = await fetch('/api/project_attachments', { method: 'POST', body: fd });
        const json = await res.json();

        if (json.success) {
            if (item) item.remove();
            // Si la liste est vide maintenant, afficher le message
            const listEl = document.getElementById('attach-list');
            if (listEl && !listEl.querySelectorAll('.attach-item').length) {
                listEl.innerHTML = `<p style="font-size:13px;color:var(--c-muted);text-align:center;padding:20px 0;">Aucun fichier pour l'instant.</p>`;
            }
        } else {
            alert(json.message || 'Impossible de supprimer le fichier.');
            if (item) item.style.opacity = '1';
        }
    } catch {
        alert('Erreur réseau.');
        if (item) item.style.opacity = '1';
    }
}

/* ── Initialiser l'upload ── */
function initAttachUpload(projectId) {
    const input    = document.getElementById('attach-file-input');
    const progress = document.getElementById('attach-progress');
    if (!input) return;

    input.addEventListener('change', async () => {
        const files = Array.from(input.files);
        if (!files.length) return;

        if (progress) { progress.style.display = 'flex'; progress.textContent = `Envoi de ${files.length} fichier(s)…`; }

        const labelSel = document.getElementById('attach-label-sel');
        const label    = labelSel ? labelSel.value : 'autre';
        const errors   = [];

        for (const file of files) {
            const fd = new FormData();
            fd.append('csrf_token',  CSRF_TOKEN);
            fd.append('project_id',  projectId);
            fd.append('label',       label);
            fd.append('file',        file);

            try {
                const res  = await fetch('/api/project_attachments', { method: 'POST', body: fd });
                const json = await res.json();
                if (!json.success) errors.push(`${file.name} : ${json.message}`);
            } catch {
                errors.push(`${file.name} : Erreur réseau`);
            }
        }

        if (progress) progress.style.display = 'none';
        input.value = ''; // Reset

        if (errors.length) alert('Erreurs lors de l\'envoi :\n' + errors.join('\n'));

        await loadProjectAttachments(projectId);
    });
}

</script>
</body>
</html>
