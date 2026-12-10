<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole(['developer']);

$pdo      = db();
$user     = currentUser();
$initials = getInitials($user['prenom'], $user['nom']);

// ── COMPANY CONFIG ────────────────────────────────────────────────────────────
$configRows = [];
try {
    $configRows = $pdo->query("SELECT cle, valeur FROM company_config")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Exception $e) { /* table not yet created */ }
$cfg = array_merge([
    'raison_sociale'        => 'CodeBzh',
    'prenom_nom'            => 'Tony Averty',
    'adresse'               => '',
    'siret'                 => '',
    'email_facturation'     => 'contact@codebzh.fr',
    'telephone'             => '02 30 96 07 64',
    'regime_tva'            => 'franchise',
    'taux_cotisations'      => '21.2',
    'versement_liberatoire' => '1',
    'taux_ir'               => '2.2',
    'cfe_annuel'            => '0',
    'numero_facture_seq'    => '1',
], $configRows);

// ── KPI GLOBAL ────────────────────────────────────────────────────────────────
$kpi = $pdo->query("
    SELECT
        COALESCE(SUM(CASE WHEN status='paye' THEN montant ELSE 0 END),0) AS ca_encaisse,
        COALESCE(SUM(CASE WHEN status='paye'
            AND MONTH(date_paiement)=MONTH(NOW())
            AND YEAR(date_paiement)=YEAR(NOW()) THEN montant ELSE 0 END),0) AS ca_mois,
        COALESCE(SUM(CASE WHEN status='en_attente' THEN montant ELSE 0 END),0) AS en_attente,
        COALESCE(SUM(CASE WHEN type='devis' AND status='en_attente' THEN montant ELSE 0 END),0) AS devis_encours
    FROM finances
")->fetch(PDO::FETCH_ASSOC);

// ── CA ANNUEL (seuil TVA) ─────────────────────────────────────────────────────
$caAnnuel = (float)$pdo->query(
    "SELECT COALESCE(SUM(montant),0) FROM finances WHERE status='paye' AND YEAR(date_paiement)=YEAR(NOW())"
)->fetchColumn();

// ── DONNÉES PAR TYPE ──────────────────────────────────────────────────────────
$fetchByType = function(string $type) use ($pdo): array {
    $stmt = $pdo->prepare("
        SELECT f.*,
               CONCAT(u.prenom,' ',u.nom)  AS client_nom,
               u.email   AS client_email,
               u.phone   AS client_phone,
               u.company AS client_company,
               p.nom     AS projet_titre
        FROM finances f
        LEFT JOIN users u    ON u.id = f.client_id
        LEFT JOIN projects p ON p.id = f.project_id
        WHERE f.type = :type
        ORDER BY f.date_emission DESC, f.created_at DESC
    ");
    $stmt->execute([':type' => $type]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
};

$devis       = $fetchByType('devis');
$factures    = $fetchByType('facture');
$acomptes    = $fetchByType('acompte');
$abonnements = $fetchByType('abonnement');

// ── KPI PAR TYPE ──────────────────────────────────────────────────────────────
$kpiByType = function(string $type) use ($pdo): array {
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN status='paye'
                AND MONTH(date_paiement)=MONTH(NOW())
                AND YEAR(date_paiement)=YEAR(NOW()) THEN montant ELSE 0 END),0) AS ca_mois,
            COALESCE(SUM(CASE WHEN status='en_attente' THEN montant ELSE 0 END),0) AS en_attente,
            COUNT(*) AS nb_total
        FROM finances WHERE type = ?
    ");
    $stmt->execute([$type]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: ['ca_mois'=>0,'en_attente'=>0,'nb_total'=>0];
};
$kpiDevis       = $kpiByType('devis');
$kpiFactures    = $kpiByType('facture');
$kpiAcomptes    = $kpiByType('acompte');
$kpiAbonnements = $kpiByType('abonnement');

// ── CLIENTS ───────────────────────────────────────────────────────────────────
$clients = $pdo->query(
    "SELECT id, prenom, nom, email, phone, company FROM users WHERE role='client' ORDER BY nom, prenom"
)->fetchAll(PDO::FETCH_ASSOC);

// ── CHARGES ───────────────────────────────────────────────────────────────────
$charges    = [];
$chargesAll = [];
try {
    $chargesAll = $pdo->query("SELECT * FROM company_charges ORDER BY is_active DESC, periodicite, nom")->fetchAll(PDO::FETCH_ASSOC);
    $charges    = array_filter($chargesAll, fn($c) => (int)$c['is_active'] === 1);
    $charges    = array_values($charges);
} catch (Exception $e) { /* table not yet created */ }

$chargesMensuel = 0.0;
foreach ($charges as $ch) {
    if ($ch['periodicite'] === 'mensuel')         $chargesMensuel += (float)$ch['montant'];
    elseif ($ch['periodicite'] === 'annuel')       $chargesMensuel += (float)$ch['montant'] / 12;
    elseif ($ch['periodicite'] === 'trimestriel')  $chargesMensuel += (float)$ch['montant'] / 3;
}

// ── NUMÉRO DOC AUTO ───────────────────────────────────────────────────────────
$nextDocNum = function(string $type) use ($pdo): string {
    $prefix = match($type) {
        'facture'  => 'CB',
        'devis'    => 'DV',
        'acompte'  => 'AC',
        'abonnement' => 'AB',
        default    => 'CB',
    };
    $year  = date('Y');
    $stmt  = $pdo->prepare("SELECT COUNT(*) FROM finances WHERE type = ? AND YEAR(created_at) = ?");
    $stmt->execute([$type, $year]);
    $count = (int)$stmt->fetchColumn();
    return sprintf('%s-%s-%03d', $prefix, $year, $count + 1);
};

$csrf = csrfToken();
$isFranchise = ($cfg['regime_tva'] ?? 'franchise') === 'franchise';
$seuilTva    = 36800;
$seuilTol    = 39100;
$pctCa       = min(100, round($caAnnuel / $seuilTva * 100, 1));
$fillClass   = $pctCa >= 90 ? 'danger' : ($pctCa >= 70 ? 'warning' : '');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<link rel="icon" type="image/svg+xml" href="/favicon.svg" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Finances — CodeBzh Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/admin/assets/admin.css">
<style>
/* ── KPI CARDS ── */
.kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:1rem;margin-bottom:2rem}
.kpi-card{background:#fff;border-radius:12px;padding:1.25rem 1.5rem;border:1px solid var(--c-border)}
.kpi-card .kpi-label{font-size:.76rem;font-weight:600;color:var(--c-muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.5rem}
.kpi-card .kpi-val{font-size:1.65rem;font-weight:700;color:var(--c-dark);line-height:1}
.kpi-card .kpi-val.green{color:#16a34a}
.kpi-card .kpi-val.amber{color:#d97706}
.kpi-card .kpi-val.violet{color:var(--c-purple)}
.kpi-card .kpi-val.blue{color:#2563eb}

/* ── MINI KPI ROW ── */
.mini-kpi-row{display:flex;gap:1rem;flex-wrap:wrap;margin-bottom:1.25rem}
.mini-kpi{background:#f9fafb;border:1px solid var(--c-border);border-radius:10px;padding:.75rem 1.1rem;flex:1;min-width:160px}
.mini-kpi .mk-label{font-size:.74rem;font-weight:600;color:var(--c-muted);text-transform:uppercase;letter-spacing:.04em;margin-bottom:.3rem}
.mini-kpi .mk-val{font-size:1.15rem;font-weight:700;color:var(--c-dark)}
.mini-kpi .mk-val.green{color:#16a34a}
.mini-kpi .mk-val.amber{color:#d97706}
.mini-kpi .mk-val.muted{color:var(--c-muted)}

/* ── MAIN TABS ── */
.main-tabs{display:flex;gap:0;border-bottom:2px solid var(--c-border);margin-bottom:0}
.main-tab-btn{padding:.75rem 1.75rem;font-size:.95rem;font-weight:600;color:var(--c-muted);background:none;border:none;border-bottom:2px solid transparent;margin-bottom:-2px;cursor:pointer;transition:color .15s,border-color .15s;letter-spacing:.01em}
.main-tab-btn:hover{color:var(--c-dark)}
.main-tab-btn.active{color:var(--c-purple);border-bottom-color:var(--c-purple)}
.main-tab-pane{display:none;padding-top:1.5rem}
.main-tab-pane.active{display:block}

/* ── SUB TABS ── */
.sub-tabs{display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1.5rem}
.sub-tab-btn{padding:.5rem 1.1rem;font-size:.875rem;font-weight:500;color:var(--c-muted);background:#f9fafb;border:1px solid var(--c-border);border-radius:8px;cursor:pointer;transition:all .15s}
.sub-tab-btn:hover{background:#ede9fe;color:var(--c-purple);border-color:#c4b5fd}
.sub-tab-btn.active{background:var(--c-purple);color:#fff;border-color:var(--c-purple)}
.sub-tab-pane{display:none}
.sub-tab-pane.active{display:block}
.count-badge{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;background:rgba(0,0,0,.12);border-radius:99px;font-size:.7rem;font-weight:700;padding:0 5px;margin-left:4px}
.sub-tab-btn.active .count-badge{background:rgba(255,255,255,.25)}

/* ── DOC TABLE ── */
.doc-table-wrap{background:#fff;border-radius:12px;border:1px solid var(--c-border);overflow:hidden;margin-top:0}
.doc-table-header{display:flex;align-items:center;justify-content:space-between;padding:1rem 1.5rem;border-bottom:1px solid #f3f4f6}
.doc-table-header h3{font-size:.95rem;font-weight:600;color:var(--c-dark);margin:0}
.doc-table{width:100%;border-collapse:collapse;font-size:.875rem}
.doc-table th{text-align:left;padding:.65rem 1rem;background:#f9fafb;color:#374151;font-weight:600;font-size:.76rem;text-transform:uppercase;letter-spacing:.04em;border-bottom:2px solid var(--c-border);white-space:nowrap}
.doc-table td{padding:.8rem 1rem;border-bottom:1px solid #f3f4f6;color:#374151;vertical-align:middle}
.doc-table tr:last-child td{border-bottom:none}
.doc-table tr:hover td{background:#fafafa}
.doc-table .amount{font-weight:700;color:var(--c-dark)}
.doc-table .ref{font-family:monospace;font-size:.8rem;color:var(--c-muted)}

/* ── STATUS PILLS ── */
.status-pill{display:inline-flex;align-items:center;padding:.25rem .7rem;border-radius:99px;font-size:.75rem;font-weight:600;white-space:nowrap}
.pill-paye{background:#dcfce7;color:#16a34a}
.pill-en_attente{background:#fef3c7;color:#d97706}
.pill-annule{background:#fee2e2;color:#dc2626}
.pill-rembourse{background:#ede9fe;color:var(--c-purple)}

/* ── ACTION BTNS ── */
.action-btns{display:flex;gap:.35rem;align-items:center}
.btn-icon{background:none;border:none;cursor:pointer;padding:.3rem .4rem;border-radius:6px;color:var(--c-muted);display:flex;align-items:center;transition:background .15s,color .15s}
.btn-icon:hover{background:#f3f4f6;color:var(--c-dark)}
.btn-icon.danger:hover{background:#fee2e2;color:#e11d48}
.btn-icon.success:hover{background:#dcfce7;color:#16a34a}
.btn-icon.pdf:hover{background:#ede9fe;color:var(--c-purple)}

/* ── MODAL ── */
.form-row-2{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
.form-row-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem}
@media(max-width:640px){.form-row-2,.form-row-3{grid-template-columns:1fr}}
.modal-body{padding:1.5rem;max-height:70vh;overflow-y:auto}

/* ── ITEMS LIGNES ── */
.items-table{width:100%;border-collapse:collapse;margin-top:.5rem}
.items-table th{font-size:.74rem;font-weight:600;color:var(--c-muted);text-transform:uppercase;padding:.4rem .5rem;text-align:left;border-bottom:1px solid var(--c-border)}
.items-table td{padding:.4rem .35rem;vertical-align:middle}
.items-table input{width:100%;padding:.35rem .5rem;border:1px solid #d1d5db;border-radius:6px;font-size:.82rem;font-family:inherit}
.items-table input[type=number]{text-align:right}
.items-total-row{text-align:right;padding:.6rem .5rem;font-size:.875rem;font-weight:700;color:var(--c-dark);border-top:2px solid var(--c-border)}

/* ── TARIF HINT ── */
.tarif-hint{background:#f0fdf4;border:1px solid #86efac;border-radius:8px;padding:.6rem .9rem;font-size:.82rem;color:#374151;margin-top:.4rem;display:none}
.tarif-hint strong{color:#16a34a}

/* ── EMPTY STATE ── */
.empty-state{text-align:center;padding:3rem 1rem;color:#9ca3af}
.empty-state svg{margin-bottom:.75rem;opacity:.4}
.empty-state p{font-size:.875rem;margin:.2rem 0}

/* ── SOCIÉTÉ SECTIONS ── */
.soc-section{background:#fff;border-radius:12px;border:1px solid var(--c-border);padding:1.5rem;margin-bottom:1.5rem}
.soc-section h3{font-size:1rem;font-weight:700;color:var(--c-dark);margin:0 0 1.25rem;padding-bottom:.75rem;border-bottom:1px solid #f3f4f6}
.soc-section h4{font-size:.875rem;font-weight:600;color:#374151;margin:1.1rem 0 .5rem}

/* ── INFO PANELS ── */
.info-panel{background:#f5f3ff;border:1px solid #c4b5fd;border-radius:10px;padding:1rem 1.25rem;margin-bottom:.75rem}
.info-panel.amber{background:#fffbeb;border-color:#fcd34d}
.info-panel.green{background:#f0fdf4;border-color:#86efac}
.info-panel.red{background:#fff1f2;border-color:#fca5a5}
.info-panel p{margin:.25rem 0;font-size:.875rem;color:#374151;line-height:1.5}
.info-panel strong{color:var(--c-dark)}

/* ── OBLIGATIONS LÉGALES ── */
.obligations-block{background:#0b0917;color:#e5e7eb;border-radius:12px;padding:1.5rem;font-family:monospace;font-size:.82rem;line-height:1.7;white-space:pre-wrap}
.obligations-block .ob-title{color:#a78bfa;font-weight:700;font-size:.875rem}
.obligations-block .ob-section{color:#34d399;font-weight:700;margin-top:.75rem}
.obligations-block .ob-item{color:#d1d5db}
.obligations-block .ob-note{color:#fbbf24}

/* ── TVA PROGRESS ── */
.tva-progress-wrap{margin:1rem 0}
.tva-progress-bar{height:8px;background:#e5e7eb;border-radius:99px;overflow:hidden}
.tva-progress-fill{height:100%;border-radius:99px;background:#16a34a;transition:width .4s}
.tva-progress-fill.warning{background:#d97706}
.tva-progress-fill.danger{background:#dc2626}
.tva-labels{display:flex;justify-content:space-between;font-size:.76rem;color:var(--c-muted);margin-top:.35rem}

/* ── CHARGES TABLE ── */
.charges-table{width:100%;border-collapse:collapse;font-size:.875rem}
.charges-table th{text-align:left;padding:.6rem .75rem;background:#f9fafb;font-weight:600;font-size:.76rem;text-transform:uppercase;letter-spacing:.04em;color:#374151;border-bottom:2px solid var(--c-border)}
.charges-table td{padding:.7rem .75rem;border-bottom:1px solid #f3f4f6;vertical-align:middle}
.charges-table tr:last-child td{border-bottom:none}
.charges-total{background:#f9fafb;border-radius:8px;padding:.75rem 1rem;text-align:right;font-size:.9rem;font-weight:600;color:var(--c-dark);margin-top:.75rem;border:1px solid var(--c-border)}

/* ── SIMULATOR ── */
.simulator-grid{display:grid;grid-template-columns:1fr 1fr;gap:1.5rem}
@media(max-width:700px){.simulator-grid{grid-template-columns:1fr}}
.sim-input-block{margin-bottom:1rem}
.sim-input-block label{font-size:.875rem;font-weight:600;color:#374151;display:block;margin-bottom:.35rem}
.sim-input-block input{width:100%;padding:.6rem .9rem;border:1px solid #d1d5db;border-radius:8px;font-size:1rem;font-family:inherit;box-sizing:border-box}
.sim-result-table{width:100%;border-collapse:collapse;font-size:.875rem}
.sim-result-table td{padding:.55rem .75rem;border-bottom:1px solid #f3f4f6}
.sim-result-table td:last-child{text-align:right;font-weight:600}
.sim-result-table .deduction{color:#dc2626}
.sim-result-table .total-row td{background:var(--c-dark);color:#fff;font-weight:700}
.sim-result-table .total-row td:first-child{border-radius:6px 0 0 6px}
.sim-result-table .total-row td:last-child{border-radius:0 6px 6px 0}
.sim-pct{font-size:.8rem;color:var(--c-muted);text-align:right;margin-top:.5rem}
</style>
</head>
<body>
<div class="sidebar-overlay" id="sidebar-overlay"></div>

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
        <a href="/admin/dashboard"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>Tableau de bord</a>
        <a href="/admin/clients"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Clients</a>
        <a href="/admin/projects"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>Projets</a>
        <a href="/admin/messages"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>Messages<span class="nav-badge" id="nav-msg-badge" style="display:none">0</span></a>
        <a href="/admin/finance" class="active"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Finances</a>
        <a href="/admin/portfolio"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>Portfolio</a>
        <div class="nav-section-title">Compte</div>
        <a href="/admin/settings"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>Paramètres</a>
    </nav>
    <div class="sidebar-footer">
        <a href="/admin/logout"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>Déconnexion</a>
    </div>
</aside>

<header class="admin-topbar">
    <button class="btn-hamburger" id="btn-menu">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <div class="topbar-breadcrumb"><strong>Finances</strong></div>
    <div class="topbar-actions">
        <div class="topbar-notif" id="btn-notif" title="Notifications">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
            <span class="notif-dot" id="notif-dot" style="display:none;"></span>
        </div>
        <div class="topbar-avatar"><?php if (!empty($user['avatar'])): ?><img src="<?= sanitize($user['avatar']) ?>" alt="" /><?php else: ?><?= sanitize($initials) ?><?php endif; ?></div>
    </div>
</header>

<main class="admin-content">
<div class="content-inner">

    <!-- KPI GLOBAUX -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label">CA encaissé (total)</div>
            <div class="kpi-val green"><?= formatMontant((float)$kpi['ca_encaisse']) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">CA ce mois</div>
            <div class="kpi-val blue"><?= formatMontant((float)$kpi['ca_mois']) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">En attente de paiement</div>
            <div class="kpi-val amber"><?= formatMontant((float)$kpi['en_attente']) ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Devis en cours</div>
            <div class="kpi-val violet"><?= formatMontant((float)$kpi['devis_encours']) ?></div>
        </div>
    </div>

    <!-- MAIN TABS -->
    <div class="main-tabs" role="tablist">
        <button class="main-tab-btn active" role="tab" data-main-tab="tab-client" aria-selected="true">Client</button>
        <button class="main-tab-btn" role="tab" data-main-tab="tab-societe" aria-selected="false">Société</button>
    </div>

    <!-- ═══════════════════════════════════════════════════
         TAB CLIENT
    ══════════════════════════════════════════════════════ -->
    <div class="main-tab-pane active" id="tab-client">

        <div class="sub-tabs" role="tablist">
            <button class="sub-tab-btn active" data-sub-tab="sub-devis">
                Devis <span class="count-badge"><?= count($devis) ?></span>
            </button>
            <button class="sub-tab-btn" data-sub-tab="sub-factures">
                Factures <span class="count-badge"><?= count($factures) ?></span>
            </button>
            <button class="sub-tab-btn" data-sub-tab="sub-acomptes">
                Acomptes <span class="count-badge"><?= count($acomptes) ?></span>
            </button>
            <button class="sub-tab-btn" data-sub-tab="sub-abonnements">
                Abonnements <span class="count-badge"><?= count($abonnements) ?></span>
            </button>
        </div>

        <!-- DEVIS -->
        <div class="sub-tab-pane active" id="sub-devis">
            <div class="mini-kpi-row">
                <div class="mini-kpi">
                    <div class="mk-label">Encaissé ce mois</div>
                    <div class="mk-val green"><?= formatMontant((float)$kpiDevis['ca_mois']) ?></div>
                </div>
                <div class="mini-kpi">
                    <div class="mk-label">En attente</div>
                    <div class="mk-val amber"><?= formatMontant((float)$kpiDevis['en_attente']) ?></div>
                </div>
                <div class="mini-kpi">
                    <div class="mk-label">Total documents</div>
                    <div class="mk-val muted"><?= (int)$kpiDevis['nb_total'] ?></div>
                </div>
            </div>
            <div class="doc-table-wrap">
                <div class="doc-table-header">
                    <h3>Devis</h3>
                    <button class="btn btn-primary btn-sm" data-click="openDocModal" data-args='["devis"]'>
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Nouveau devis
                    </button>
                </div>
                <?php renderDocTable($devis, 'devis'); ?>
            </div>
        </div>

        <!-- FACTURES -->
        <div class="sub-tab-pane" id="sub-factures">
            <div class="mini-kpi-row">
                <div class="mini-kpi">
                    <div class="mk-label">Encaissé ce mois</div>
                    <div class="mk-val green"><?= formatMontant((float)$kpiFactures['ca_mois']) ?></div>
                </div>
                <div class="mini-kpi">
                    <div class="mk-label">En attente</div>
                    <div class="mk-val amber"><?= formatMontant((float)$kpiFactures['en_attente']) ?></div>
                </div>
                <div class="mini-kpi">
                    <div class="mk-label">Total documents</div>
                    <div class="mk-val muted"><?= (int)$kpiFactures['nb_total'] ?></div>
                </div>
            </div>
            <div class="doc-table-wrap">
                <div class="doc-table-header">
                    <h3>Factures</h3>
                    <button class="btn btn-primary btn-sm" data-click="openDocModal" data-args='["facture"]'>
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Nouvelle facture
                    </button>
                </div>
                <?php renderDocTable($factures, 'facture'); ?>
            </div>
        </div>

        <!-- ACOMPTES -->
        <div class="sub-tab-pane" id="sub-acomptes">
            <div class="mini-kpi-row">
                <div class="mini-kpi">
                    <div class="mk-label">Encaissé ce mois</div>
                    <div class="mk-val green"><?= formatMontant((float)$kpiAcomptes['ca_mois']) ?></div>
                </div>
                <div class="mini-kpi">
                    <div class="mk-label">En attente</div>
                    <div class="mk-val amber"><?= formatMontant((float)$kpiAcomptes['en_attente']) ?></div>
                </div>
                <div class="mini-kpi">
                    <div class="mk-label">Total documents</div>
                    <div class="mk-val muted"><?= (int)$kpiAcomptes['nb_total'] ?></div>
                </div>
            </div>
            <div class="doc-table-wrap">
                <div class="doc-table-header">
                    <h3>Acomptes</h3>
                    <button class="btn btn-primary btn-sm" data-click="openDocModal" data-args='["acompte"]'>
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Nouvel acompte
                    </button>
                </div>
                <?php renderDocTable($acomptes, 'acompte'); ?>
            </div>
        </div>

        <!-- ABONNEMENTS -->
        <div class="sub-tab-pane" id="sub-abonnements">
            <div class="mini-kpi-row">
                <div class="mini-kpi">
                    <div class="mk-label">Encaissé ce mois</div>
                    <div class="mk-val green"><?= formatMontant((float)$kpiAbonnements['ca_mois']) ?></div>
                </div>
                <div class="mini-kpi">
                    <div class="mk-label">En attente</div>
                    <div class="mk-val amber"><?= formatMontant((float)$kpiAbonnements['en_attente']) ?></div>
                </div>
                <div class="mini-kpi">
                    <div class="mk-label">Total documents</div>
                    <div class="mk-val muted"><?= (int)$kpiAbonnements['nb_total'] ?></div>
                </div>
            </div>
            <div class="doc-table-wrap">
                <div class="doc-table-header">
                    <h3>Abonnements récurrents</h3>
                    <button class="btn btn-primary btn-sm" data-click="openDocModal" data-args='["abonnement"]'>
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Nouvel abonnement
                    </button>
                </div>
                <?php renderDocTable($abonnements, 'abonnement'); ?>
            </div>
        </div>

    </div><!-- /tab-client -->

    <!-- ═══════════════════════════════════════════════════
         TAB SOCIÉTÉ
    ══════════════════════════════════════════════════════ -->
    <div class="main-tab-pane" id="tab-societe">

        <div class="sub-tabs" role="tablist">
            <button class="sub-tab-btn active" data-sub-tab="sub-charges-pro">Charges pro</button>
            <button class="sub-tab-btn"        data-sub-tab="sub-config-entreprise">Configuration</button>
            <button class="sub-tab-btn"        data-sub-tab="sub-obligations">Obligations légales</button>
            <button class="sub-tab-btn"        data-sub-tab="sub-simulator">Simulateur</button>
        </div>

        <!-- 1. CHARGES PRO -->
        <div class="sub-tab-pane active" id="sub-charges-pro">
            <div class="soc-section">
                <h3>Charges professionnelles récurrentes</h3>

                <div style="text-align:right;margin-bottom:1rem;">
                    <button class="btn btn-primary btn-sm" data-click="openChargeModal">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Ajouter une charge
                    </button>
                </div>

                <?php if (empty($chargesAll)): ?>
                    <div class="empty-state">
                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 00-4 0v2"/><line x1="12" y1="12" x2="12" y2="16"/></svg>
                        <p>Aucune charge enregistrée.</p>
                        <p>Ajoutez vos abonnements, hébergements, outils SaaS…</p>
                    </div>
                <?php else: ?>
                    <div style="overflow-x:auto;">
                        <table class="charges-table">
                            <thead>
                                <tr>
                                    <th>Désignation</th>
                                    <th>Catégorie</th>
                                    <th>Périodicité</th>
                                    <th>Montant</th>
                                    <th>Mensuel éq.</th>
                                    <th>Actif</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($chargesAll as $ch):
                                $mensuel = match($ch['periodicite']) {
                                    'mensuel'      => (float)$ch['montant'],
                                    'annuel'       => (float)$ch['montant'] / 12,
                                    'trimestriel'  => (float)$ch['montant'] / 3,
                                    default        => 0.0,
                                };
                            ?>
                                <tr data-charge-id="<?= (int)$ch['id'] ?>" <?= !$ch['is_active'] ? 'style="opacity:.55"' : '' ?>>
                                    <td><?= htmlspecialchars($ch['nom']) ?></td>
                                    <td><span style="font-size:.8rem;color:var(--c-muted)"><?= htmlspecialchars($ch['categorie'] ?? 'Autre') ?></span></td>
                                    <td><span class="status-pill" style="background:#f3f4f6;color:#374151;"><?= ucfirst($ch['periodicite']) ?></span></td>
                                    <td class="amount" style="font-weight:600"><?= formatMontant((float)$ch['montant']) ?></td>
                                    <td style="color:var(--c-muted);font-size:.82rem"><?= formatMontant($mensuel) ?>/mois</td>
                                    <td>
                                        <?php if ($ch['is_active']): ?>
                                            <span class="status-pill pill-paye">Actif</span>
                                        <?php else: ?>
                                            <span class="status-pill pill-annule">Inactif</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-btns">
                                            <button class="btn-icon" title="Modifier"
                                                    data-click="openChargeModal" data-args="<?= htmlspecialchars(json_encode([$ch]), ENT_QUOTES) ?>">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                            </button>
                                            <button class="btn-icon" title="<?= $ch['is_active'] ? 'Désactiver' : 'Activer' ?>"
                                                    data-click="toggleCharge" data-args="[<?= (int)$ch['id'] ?>, <?= $ch['is_active'] ? 0 : 1 ?>]">
                                                <?php if ($ch['is_active']): ?>
                                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                                <?php else: ?>
                                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
                                                <?php endif; ?>
                                            </button>
                                            <button class="btn-icon danger" title="Supprimer" data-click="deleteCharge" data-args="[<?= (int)$ch['id'] ?>]">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 011-1h4a1 1 0 011 1v2"/></svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="charges-total">
                        Total mensuel estimé (charges actives) : <strong><?= formatMontant($chargesMensuel) ?>/mois</strong>
                        &nbsp;·&nbsp; <span style="font-weight:400;color:var(--c-muted)"><?= formatMontant($chargesMensuel * 12) ?>/an</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- 2. CONFIGURATION ENTREPRISE -->
        <div class="sub-tab-pane" id="sub-config-entreprise">
            <div class="soc-section">
                <h3>Configuration de l'entreprise</h3>

                <!-- Statut TVA -->
                <div class="info-panel <?= $isFranchise ? 'green' : 'amber' ?>" style="margin-bottom:1.25rem;">
                    <p><strong>Régime TVA actuel :</strong>
                    <?php if ($isFranchise): ?>
                        Franchise en base — TVA non applicable (art. 293 B du CGI) · Seuil : <?= formatMontant($seuilTva) ?> HT/an pour les prestations de services
                    <?php else: ?>
                        Soumis à la TVA — Pensez à facturer et déclarer la TVA.
                    <?php endif; ?>
                    </p>
                </div>

                <!-- Barre de progression CA vs seuil -->
                <div class="tva-progress-wrap">
                    <div style="display:flex;justify-content:space-between;font-size:.8rem;font-weight:600;color:#374151;margin-bottom:.4rem;">
                        <span>CA <?= date('Y') ?> : <?= formatMontant($caAnnuel) ?></span>
                        <span>Seuil TVA : <?= formatMontant($seuilTva) ?></span>
                    </div>
                    <div class="tva-progress-bar">
                        <div class="tva-progress-fill <?= $fillClass ?>" style="width:<?= $pctCa ?>%"></div>
                    </div>
                    <div class="tva-labels">
                        <span><?= $pctCa ?>% du seuil atteint</span>
                        <span>Marge : <?= formatMontant(max(0, $seuilTva - $caAnnuel)) ?></span>
                    </div>
                </div>

                <form id="formConfig" style="margin-top:1.5rem;" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">

                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label" for="cfg_raison_sociale">Raison sociale</label>
                            <input type="text" class="form-control" id="cfg_raison_sociale" name="raison_sociale"
                                   value="<?= htmlspecialchars($cfg['raison_sociale'] ?? '') ?>" placeholder="CodeBzh">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="cfg_prenom_nom">Prénom &amp; Nom</label>
                            <input type="text" class="form-control" id="cfg_prenom_nom" name="prenom_nom"
                                   value="<?= htmlspecialchars($cfg['prenom_nom'] ?? '') ?>" placeholder="Tony Averty">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="cfg_adresse">Adresse professionnelle</label>
                        <input type="text" class="form-control" id="cfg_adresse" name="adresse"
                               value="<?= htmlspecialchars($cfg['adresse'] ?? '') ?>" placeholder="Rue, Code postal, Ville">
                    </div>

                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label" for="cfg_siret">SIRET</label>
                            <input type="text" class="form-control" id="cfg_siret" name="siret"
                                   value="<?= htmlspecialchars($cfg['siret'] ?? '') ?>" placeholder="000 000 000 00000">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="cfg_email_facturation">E-mail de facturation</label>
                            <input type="email" class="form-control" id="cfg_email_facturation" name="email_facturation"
                                   value="<?= htmlspecialchars($cfg['email_facturation'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label" for="cfg_telephone">Téléphone</label>
                            <input type="tel" class="form-control" id="cfg_telephone" name="telephone"
                                   value="<?= htmlspecialchars($cfg['telephone'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Régime TVA</label>
                            <div style="display:flex;gap:1rem;margin-top:.4rem;">
                                <label style="display:flex;align-items:center;gap:.4rem;font-size:.875rem;cursor:pointer;">
                                    <input type="radio" name="regime_tva" value="franchise"
                                           <?= ($cfg['regime_tva'] ?? 'franchise') === 'franchise' ? 'checked' : '' ?>>
                                    Franchise en base
                                </label>
                                <label style="display:flex;align-items:center;gap:.4rem;font-size:.875rem;cursor:pointer;">
                                    <input type="radio" name="regime_tva" value="normal"
                                           <?= ($cfg['regime_tva'] ?? '') === 'normal' ? 'checked' : '' ?>>
                                    TVA normale
                                </label>
                            </div>
                        </div>
                    </div>

                    <div style="text-align:right;margin-top:1.25rem;">
                        <button type="submit" class="btn btn-primary" id="btnSaveConfig">Enregistrer la configuration</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 3. OBLIGATIONS LÉGALES -->
        <div class="sub-tab-pane" id="sub-obligations">
            <div class="soc-section">
                <h3>Obligations légales — Micro-entrepreneur (prestataire de services)</h3>

                <div class="obligations-block">
<span class="ob-title">RAPPEL OBLIGATIONS MICRO-ENTREPRENEUR — Prestataire de services (BNC)</span>

<span class="ob-section">COTISATIONS SOCIALES URSSAF</span>
<span class="ob-item">• Taux : 21,2% du CA encaissé (prestations de services libéraux / BNC)</span>
<span class="ob-item">• Déclaration : mensuelle ou trimestrielle (choix initial)</span>
<span class="ob-item">• Paiement : dès le premier euro de CA (aucune cotisation si CA nul)</span>
<span class="ob-item">• Plateforme : autoentrepreneur.urssaf.fr</span>

<span class="ob-section">IMPÔT SUR LE REVENU</span>
<span class="ob-item">• Option versement libératoire : 2,2% du CA</span>
<span class="ob-note">  (si revenu fiscal de référence N-2 ≤ 27 478 € par part — vérifier chaque année)</span>
<span class="ob-item">• Sans versement libératoire : abattement forfaitaire 34% (BNC) + barème progressif IR</span>
<span class="ob-item">• Choix à faire à la création ou avant le 30/09 pour l'année suivante</span>
<span class="ob-item">• Déclaration annuelle sur impots.gouv.fr (avril–mai)</span>

<span class="ob-section">CFE — Cotisation Foncière des Entreprises</span>
<span class="ob-item">• Exonération la 1ère année civile d'activité</span>
<span class="ob-item">• Paiement unique en décembre — avis sur impots.gouv.fr</span>
<span class="ob-item">• Montant variable selon commune (100–500 €/an sans local professionnel)</span>

<span class="ob-section">FACTURATION — MENTIONS OBLIGATOIRES</span>
<span class="ob-item">• Numérotation : chronologique, continue, sans rupture ni doublon</span>
<span class="ob-item">• Mentions : date, numéro, SIRET, coordonnées vendeur + client,</span>
<span class="ob-item">  description précise de la prestation, montant HT + TVA (ou mention franchise)</span>
<span class="ob-item">• Mention franchise obligatoire : "TVA non applicable — art. 293 B du CGI"</span>
<span class="ob-item">• Date d'échéance et pénalités de retard obligatoires sur factures B2B</span>
<span class="ob-item">• Conservation minimale : 10 ans</span>

<span class="ob-section">PLAFONDS CA (2024–2025)</span>
<span class="ob-item">• Franchise TVA (prestations) : 36 800 € HT/an</span>
<span class="ob-item">• Seuil de tolérance TVA : 39 100 € (2 années consécutives sous seuil → retrouve franchise)</span>
<span class="ob-item">• Maintien régime micro-BNC : 77 700 € HT/an</span>
<span class="ob-note">  Au-delà → sortie automatique du régime micro, passage au régime réel obligatoire</span>

<span class="ob-section">AGENDA FISCAL DE RÉFÉRENCE</span>
<span class="ob-item">• Mensuel/trimestriel : déclaration + paiement URSSAF</span>
<span class="ob-item">• Avril–Mai         : déclaration revenus (formulaire 2042-C-PRO)</span>
<span class="ob-item">• Décembre          : paiement CFE</span>
<span class="ob-item">• Annuel            : vérifier les plafonds CA et le dépassement éventuel du seuil TVA</span>
                </div>

                <div class="info-panel amber" style="margin-top:1.25rem;">
                    <p><strong>CA <?= date('Y') ?> :</strong> <?= formatMontant($caAnnuel) ?> — Seuil TVA : <?= formatMontant($seuilTva) ?> — Marge restante : <?= formatMontant(max(0, $seuilTva - $caAnnuel)) ?></p>
                    <?php if ($caAnnuel > $seuilTol): ?>
                    <p><strong>Attention :</strong> Vous avez dépassé le seuil de tolérance (<?= formatMontant($seuilTol) ?>). Contactez un comptable pour le passage à la TVA.</p>
                    <?php elseif ($caAnnuel > $seuilTva): ?>
                    <p><strong>Attention :</strong> Vous avez dépassé le seuil de franchise TVA. Si cela dure 2 années consécutives, vous perdez la franchise.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- 4. SIMULATEUR -->
        <div class="sub-tab-pane" id="sub-simulator">
            <div class="soc-section">
                <h3>Simulateur de rémunération nette</h3>
                <p style="font-size:.875rem;color:var(--c-muted);margin-bottom:1.5rem;">Estimez votre revenu disponible après toutes les charges obligatoires. Les taux sont modifiables et enregistrables.</p>

                <div class="simulator-grid">
                    <!-- INPUTS -->
                    <div>
                        <div class="sim-input-block">
                            <label for="sim_ca">CA encaissé ce mois (€)</label>
                            <input type="number" id="sim_ca" placeholder="ex : 3 000" min="0" step="50" data-input="updateSimulator">
                        </div>
                        <div class="sim-input-block">
                            <label for="sim_cotis">Cotisations sociales URSSAF (%)</label>
                            <input type="number" id="sim_cotis" value="<?= htmlspecialchars($cfg['taux_cotisations'] ?? '21.2') ?>" step="0.1" min="0" data-input="updateSimulator">
                        </div>
                        <div class="sim-input-block">
                            <label for="sim_ir">
                                Versement libératoire IR
                                <?php if (($cfg['versement_liberatoire'] ?? '1') === '1'): ?>
                                    <span style="font-size:.75rem;color:#16a34a;font-weight:600;margin-left:.4rem;">Actif</span>
                                <?php else: ?>
                                    <span style="font-size:.75rem;color:var(--c-muted);font-weight:500;margin-left:.4rem;">Désactivé</span>
                                <?php endif; ?>
                                (%)
                            </label>
                            <input type="number" id="sim_ir" value="<?= ($cfg['versement_liberatoire'] ?? '1') === '1' ? htmlspecialchars($cfg['taux_ir'] ?? '2.2') : '0' ?>" step="0.1" min="0" data-input="updateSimulator">
                        </div>
                        <div class="sim-input-block">
                            <label for="sim_cfe">CFE annuel (€)</label>
                            <input type="number" id="sim_cfe" value="<?= htmlspecialchars($cfg['cfe_annuel'] ?? '0') ?>" step="10" min="0" data-input="updateSimulator">
                        </div>
                        <div class="sim-input-block">
                            <label for="sim_charges_pro">Charges pro mensuelles (€)</label>
                            <input type="number" id="sim_charges_pro" value="<?= number_format($chargesMensuel, 2, '.', '') ?>" step="10" min="0" data-input="updateSimulator">
                        </div>
                        <div style="margin-top:1rem;">
                            <button class="btn btn-secondary btn-sm" data-click="saveSimConfig">Enregistrer les taux</button>
                        </div>
                    </div>

                    <!-- RÉSULTAT -->
                    <div>
                        <table class="sim-result-table" id="simTable">
                            <tbody>
                                <tr><td>CA brut mensuel</td><td id="sr_ca">—</td></tr>
                                <tr>
                                    <td class="deduction">— Cotisations sociales (<span id="sr_cotis_pct">21,2</span>%)</td>
                                    <td id="sr_cotis" class="deduction">—</td>
                                </tr>
                                <tr>
                                    <td class="deduction">— Impôt libératoire (<span id="sr_ir_pct">2,2</span>%)</td>
                                    <td id="sr_ir" class="deduction">—</td>
                                </tr>
                                <tr>
                                    <td class="deduction">— CFE mensuelle (annuel ÷ 12)</td>
                                    <td id="sr_cfe" class="deduction">—</td>
                                </tr>
                                <tr>
                                    <td class="deduction">— Charges pro</td>
                                    <td id="sr_charges" class="deduction">—</td>
                                </tr>
                                <tr class="total-row">
                                    <td>= Revenu net disponible</td>
                                    <td id="sr_net">—</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="sim-pct" id="sr_pct_wrap" style="display:none;">soit <strong id="sr_pct">—</strong> du CA</div>

                        <div id="sim_alert" style="display:none;margin-top:1rem;" class="info-panel amber">
                            <p id="sim_alert_msg"></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- /tab-societe -->

</div><!-- /content-inner -->
</main>

<!-- ═══════════════════════════════════════════════════════════
     MODAL : Document
═══════════════════════════════════════════════════════════ -->
<div class="modal-backdrop" id="modal-doc" role="dialog" aria-modal="true" aria-labelledby="modal-doc-title">
    <div class="modal" style="max-width:700px;">
        <div class="modal-header">
            <h2 class="modal-title" id="modal-doc-title">Nouveau document</h2>
            <button class="modal-close" data-modal-close="modal-doc" aria-label="Fermer">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form id="docForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="doc_id"     id="doc_id"   value="">
            <input type="hidden" name="type"        id="doc_type" value="">
            <div class="modal-body">

                <!-- CLIENT + PROJET -->
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label" for="doc_client_id">Client <abbr title="requis">*</abbr></label>
                        <select class="form-control" id="doc_client_id" name="client_id" required>
                            <option value="">— Sélectionner un client —</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?= $c['id'] ?>"
                                        data-email="<?= htmlspecialchars($c['email'] ?? '') ?>"
                                        data-phone="<?= htmlspecialchars($c['phone'] ?? '') ?>"
                                        data-company="<?= htmlspecialchars($c['company'] ?? '') ?>">
                                    <?= htmlspecialchars($c['prenom'] . ' ' . $c['nom']) ?>
                                    <?php if ($c['company']): ?> — <?= htmlspecialchars($c['company']) ?><?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="doc_projet_id">Projet (optionnel)</label>
                        <select class="form-control" id="doc_projet_id" name="projet_id">
                            <option value="">— Sélectionner un projet —</option>
                        </select>
                    </div>
                </div>

                <!-- PREVIEW CLIENT -->
                <div id="client-info-preview" style="display:none;background:#f9fafb;border:1px solid var(--c-border);border-radius:8px;padding:.65rem 1rem;font-size:.8rem;color:#374151;margin-bottom:.75rem;">
                    <strong id="ci_company"></strong> &nbsp;·&nbsp; <span id="ci_email"></span> &nbsp;·&nbsp; <span id="ci_phone"></span>
                </div>

                <!-- NUMÉRO + DATES -->
                <div class="form-row-3">
                    <div class="form-group">
                        <label class="form-label" for="doc_numero">Numéro</label>
                        <input type="text" class="form-control" id="doc_numero" name="numero_doc" placeholder="Auto-généré">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="doc_date_emission">Date d'émission</label>
                        <input type="date" class="form-control" id="doc_date_emission" name="date_emission">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="doc_date_echeance">Échéance</label>
                        <input type="date" class="form-control" id="doc_date_echeance" name="date_echeance">
                    </div>
                </div>

                <!-- STATUT -->
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label" for="doc_statut">Statut</label>
                        <select class="form-control" id="doc_statut" name="statut">
                            <option value="en_attente">En attente</option>
                            <option value="paye">Payé</option>
                            <option value="annule">Annulé</option>
                            <option value="rembourse">Remboursé</option>
                        </select>
                    </div>
                    <!-- AIDE TARIF DEVIS -->
                    <div class="form-group" id="tarif-type-group" style="display:none;">
                        <label class="form-label" for="doc_projet_type">Type de projet (aide au tarif)</label>
                        <select class="form-control" id="doc_projet_type" data-change="showTarifHint" data-args='["$value"]'>
                            <option value="">— Sélectionner pour aide —</option>
                            <option value="vitrine-simple">Site vitrine simple</option>
                            <option value="vitrine-premium">Site vitrine premium</option>
                            <option value="backoffice">Site + backoffice</option>
                            <option value="refonte">Refonte</option>
                            <option value="maintenance">Maintenance mensuelle</option>
                        </select>
                        <div class="tarif-hint" id="tarifHint"></div>
                    </div>
                </div>

                <!-- DESCRIPTION GLOBALE -->
                <div class="form-group">
                    <label class="form-label" for="doc_description">Description / Objet de la prestation</label>
                    <textarea class="form-control" id="doc_description" name="description" rows="2"
                              placeholder="Description générale du document..."></textarea>
                </div>

                <!-- LIGNES DE PRESTATIONS -->
                <div class="form-group">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.5rem;">
                        <label class="form-label" style="margin:0;">Détail des prestations</label>
                        <button type="button" class="btn btn-secondary btn-sm" data-click="addItemLine">
                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            Ajouter une ligne
                        </button>
                    </div>
                    <div style="overflow-x:auto;">
                        <table class="items-table">
                            <thead>
                                <tr>
                                    <th style="width:45%">Désignation</th>
                                    <th style="width:12%">Qté</th>
                                    <th style="width:18%">PU HT (€)</th>
                                    <th style="width:18%">Total HT</th>
                                    <th style="width:7%"></th>
                                </tr>
                            </thead>
                            <tbody id="items-tbody"></tbody>
                        </table>
                    </div>
                    <div class="items-total-row">
                        Total HT : <strong id="items-total">0,00 €</strong>
                    </div>
                </div>

                <!-- MONTANT GLOBAL (sécurité si pas de lignes) -->
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label" for="doc_montant">Montant HT total (€) <abbr title="requis">*</abbr></label>
                        <input type="number" class="form-control" id="doc_montant" name="montant" min="0" step="0.01" required placeholder="0.00">
                        <p style="font-size:.76rem;color:var(--c-muted);margin:.3rem 0 0">Rempli automatiquement depuis les lignes ci-dessus.</p>
                    </div>
                    <div id="acompte-fields" style="display:none;" class="form-group">
                        <label class="form-label">Calcul automatique acompte</label>
                        <div style="display:flex;gap:.5rem;align-items:center;">
                            <input type="number" id="acompte_pct"   min="1" max="100" step="1"   placeholder="%" style="width:70px;padding:.5rem;border:1px solid #d1d5db;border-radius:6px;font-size:.875rem;">
                            <span style="color:var(--c-muted);font-size:.875rem;">% de</span>
                            <input type="number" id="acompte_total" min="0"           step="0.01" placeholder="Total projet €" style="flex:1;padding:.5rem;border:1px solid #d1d5db;border-radius:6px;font-size:.875rem;" data-input="calcAcompte">
                        </div>
                    </div>
                </div>

                <!-- EXTRAS PAR TYPE -->
                <div id="extra-devis" style="display:none;">
                    <div class="info-panel" style="font-size:.82rem;">
                        <p><strong>Devis :</strong> Validité 30 jours à compter de la date d'émission. La mention sera intégrée au document imprimable.</p>
                    </div>
                </div>

                <div id="extra-abonnement" style="display:none;">
                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label">Récurrence</label>
                            <select class="form-control" name="recurr_period">
                                <option value="mensuel">Mensuel</option>
                                <option value="trimestriel">Trimestriel</option>
                                <option value="annuel">Annuel</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label style="display:flex;align-items:center;gap:.5rem;font-size:.875rem;cursor:pointer;margin-top:1.6rem;">
                                <input type="checkbox" name="is_recurring" value="1" checked style="width:16px;height:16px;">
                                Marquer comme récurrent
                            </label>
                        </div>
                    </div>
                </div>

                <!-- CONDITIONS + NOTES -->
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label" for="doc_conditions">Conditions de règlement</label>
                        <textarea class="form-control" id="doc_conditions" name="conditions" rows="2"
                                  placeholder="ex : Paiement à réception de facture par virement…"></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="doc_notes">Notes internes (non imprimées)</label>
                        <textarea class="form-control" id="doc_notes" name="notes" rows="2" placeholder="Notes privées…"></textarea>
                    </div>
                </div>

            </div><!-- /modal-body -->
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="modal-doc">Annuler</button>
                <button type="submit" class="btn btn-primary" id="docSubmitBtn">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL : Charge pro -->
<div class="modal-backdrop" id="modal-charge" role="dialog" aria-modal="true" aria-labelledby="modal-charge-title">
    <div class="modal" style="max-width:480px;">
        <div class="modal-header">
            <h2 class="modal-title" id="modal-charge-title">Ajouter une charge</h2>
            <button class="modal-close" data-modal-close="modal-charge" aria-label="Fermer">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form id="chargeForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="charge_id"  id="charge_id" value="">
            <div class="modal-body">
                <div class="form-group">
                    <label class="form-label" for="ch_nom">Désignation <abbr title="requis">*</abbr></label>
                    <input type="text" class="form-control" id="ch_nom" name="nom" required
                           placeholder="ex : Hébergement OVH, Figma Pro…">
                </div>
                <div class="form-row-2">
                    <div class="form-group">
                        <label class="form-label" for="ch_montant">Montant (€) <abbr title="requis">*</abbr></label>
                        <input type="number" class="form-control" id="ch_montant" name="montant" min="0" step="0.01" required placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="ch_periodicite">Périodicité</label>
                        <select class="form-control" id="ch_periodicite" name="periodicite">
                            <option value="mensuel">Mensuel</option>
                            <option value="trimestriel">Trimestriel</option>
                            <option value="annuel">Annuel</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="ch_categorie">Catégorie</label>
                    <select class="form-control" id="ch_categorie" name="categorie">
                        <option value="Hébergement">Hébergement</option>
                        <option value="Domaine">Domaine</option>
                        <option value="Logiciel">Logiciel</option>
                        <option value="Bureau">Bureau</option>
                        <option value="Formation">Formation</option>
                        <option value="Autre">Autre</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="ch_notes">Notes</label>
                    <textarea class="form-control" id="ch_notes" name="notes" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-modal-close="modal-charge">Annuler</button>
                <button type="submit" class="btn btn-primary" id="chargeSubmitBtn">Ajouter</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL : Confirmer paiement -->
<div class="modal-backdrop" id="modal-paid" role="dialog" aria-modal="true">
    <div class="modal" style="max-width:380px;">
        <div class="modal-header">
            <h2 class="modal-title">Confirmer le paiement</h2>
            <button class="modal-close" data-modal-close="modal-paid" aria-label="Fermer">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p style="color:#374151;">Marquer ce document comme <strong>payé</strong> et enregistrer la date de paiement aujourd'hui ?</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-modal-close="modal-paid">Annuler</button>
            <button type="button" class="btn btn-primary" id="confirmPaidBtn">Confirmer</button>
        </div>
    </div>
</div>

<?= pageDataScript([
    'csrf'     => $csrf,
    'clients'  => array_values($clients),
    'autoNums' => [
        'devis'      => $nextDocNum('devis'),
        'facture'    => $nextDocNum('facture'),
        'acompte'    => $nextDocNum('acompte'),
        'abonnement' => $nextDocNum('abonnement'),
    ],
]) ?>
<script src="/assets/js/actions.js"></script>
<script src="/admin/assets/admin.js"></script>
<script src="/admin/assets/pages/finance.js"></script>
</body>
</html>

<?php
/* ── HELPER : tableau de documents ──────────────────────────────────────────── */
function renderDocTable(array $docs, string $type): void
{
    $statusLabels = ['en_attente' => 'En attente', 'paye' => 'Payé', 'annule' => 'Annulé', 'rembourse' => 'Remboursé'];
    ?>
    <div style="overflow-x:auto;">
    <?php if (empty($docs)): ?>
        <div class="empty-state">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/>
            </svg>
            <p>Aucun document enregistré pour ce type.</p>
        </div>
    <?php else: ?>
        <table class="doc-table">
            <thead>
                <tr>
                    <th>N° document</th>
                    <th>Date émission</th>
                    <th>Échéance</th>
                    <th>Client</th>
                    <th>Projet</th>
                    <th>Montant TTC</th>
                    <?php if ($type === 'abonnement'): ?><th>Récurrence</th><?php endif; ?>
                    <th>Statut</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($docs as $doc): ?>
                <tr data-id="<?= (int)$doc['id'] ?>">
                    <td><span class="ref"><?= htmlspecialchars($doc['numero_doc'] ?? $doc['reference'] ?? '—') ?></span></td>
                    <td style="font-size:.82rem;white-space:nowrap"><?= htmlspecialchars(formatDate($doc['date_emission'] ?? '')) ?></td>
                    <td style="font-size:.82rem;white-space:nowrap;color:<?= !empty($doc['date_echeance']) && strtotime($doc['date_echeance']) < time() && ($doc['status'] ?? '') === 'en_attente' ? '#dc2626' : '#6b7280' ?>">
                        <?= htmlspecialchars(formatDate($doc['date_echeance'] ?? '')) ?>
                    </td>
                    <td>
                        <div style="font-weight:500;font-size:.875rem"><?= htmlspecialchars($doc['client_nom'] ?? '—') ?></div>
                        <?php if (!empty($doc['client_company'])): ?>
                            <div style="font-size:.75rem;color:#6b7280"><?= htmlspecialchars($doc['client_company']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:.82rem;color:#6b7280"><?= htmlspecialchars($doc['projet_titre'] ?? '—') ?></td>
                    <td class="amount"><?= formatMontant((float)($doc['montant'] ?? 0)) ?></td>
                    <?php if ($type === 'abonnement'): ?>
                        <td><span style="font-size:.8rem;color:#6b7280"><?= htmlspecialchars(ucfirst($doc['recurr_period'] ?? '—')) ?></span></td>
                    <?php endif; ?>
                    <td>
                        <span class="status-pill pill-<?= htmlspecialchars($doc['status'] ?? 'en_attente') ?>">
                            <?= htmlspecialchars($statusLabels[$doc['status'] ?? 'en_attente'] ?? ucfirst($doc['status'] ?? '')) ?>
                        </span>
                    </td>
                    <td>
                        <div class="action-btns">
                            <?php if (($doc['status'] ?? '') === 'en_attente'): ?>
                                <button class="btn-icon success btn-paid" title="Marquer comme payé"
                                        data-click="markPaid" data-args="[<?= (int)$doc['id'] ?>]">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                </button>
                            <?php endif; ?>
                            <button class="btn-icon pdf" title="Générer / Imprimer le document"
                                    data-click="generateDoc" data-args="[<?= (int)$doc['id'] ?>]">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
                            </button>
                            <button class="btn-icon" title="Modifier"
                                    data-click="openDocModal" data-args="<?= htmlspecialchars(json_encode([$type, $doc]), ENT_QUOTES) ?>">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                            </button>
                            <button class="btn-icon danger" title="Supprimer"
                                    data-click="deleteDoc" data-args="[<?= (int)$doc['id'] ?>]">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 011-1h4a1 1 0 011 1v2"/></svg>
                            </button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    </div>
    <?php
}
