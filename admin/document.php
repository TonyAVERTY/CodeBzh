<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

requireRole(['developer', 'marketing'], '/admin/login');

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('Identifiant de document manquant.');
}

$pdo = db();

// ── Récupérer le document ──────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT f.*,
           u.prenom          AS client_prenom,
           u.nom             AS client_nom,
           u.email           AS client_email,
           u.phone           AS client_phone,
           u.company         AS client_company,
           p.nom             AS projet_titre
    FROM finances f
    LEFT JOIN users    u ON u.id = f.client_id
    LEFT JOIN projects p ON p.id = f.project_id
    WHERE f.id = ?
");
$stmt->execute([$id]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$doc) {
    http_response_code(404);
    exit('Document introuvable.');
}

// ── Config entreprise ──────────────────────────────────────────────────────────
$configRows = [];
try {
    $configRows = $pdo->query("SELECT cle, valeur FROM company_config")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Exception $e) {}

$cfg = array_merge([
    'raison_sociale'     => 'CodeBzh',
    'prenom_nom'         => 'Tony Averty',
    'adresse'            => '',
    'siret'              => '',
    'email_facturation'  => 'contact@codebzh.fr',
    'telephone'          => '02 30 96 07 64',
    'regime_tva'         => 'franchise',
], $configRows);

// ── Lignes prestations ─────────────────────────────────────────────────────────
$items = [];
if (!empty($doc['items_json'])) {
    try {
        $decoded = json_decode($doc['items_json'], true);
        if (is_array($decoded)) $items = $decoded;
    } catch (Exception $e) {}
}

// ── Libellés ──────────────────────────────────────────────────────────────────
$typeLabels = [
    'devis'      => 'DEVIS',
    'facture'    => 'FACTURE',
    'acompte'    => 'FACTURE D\'ACOMPTE',
    'abonnement' => 'FACTURE D\'ABONNEMENT',
    'solde'      => 'FACTURE DE SOLDE',
    'autre'      => 'DOCUMENT',
];
$docLabel = $typeLabels[$doc['type'] ?? ''] ?? 'DOCUMENT';

$isFranchise  = ($cfg['regime_tva'] ?? 'franchise') === 'franchise';
$isDevis      = $doc['type'] === 'devis';
$isAbonnement = $doc['type'] === 'abonnement';
$labelPrix    = $isFranchise ? 'TTC' : 'HT';

$numDoc = $doc['numero_doc'] ?? $doc['reference'] ?? 'N/A';

$totalHT = 0.0;
foreach ($items as $item) {
    $totalHT += (float)($item['quantite'] ?? 1) * (float)($item['prix_unitaire'] ?? 0);
}
if ($totalHT == 0) {
    $totalHT = (float)($doc['montant'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<link rel="icon" type="image/svg+xml" href="/favicon.svg" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($docLabel . ' ' . $numDoc . ' — CodeBzh') ?></title>
<style>
/* ── RESET ── */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html { font-size: 13px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
body {
    font-family: 'Helvetica Neue', Arial, Helvetica, sans-serif;
    background: #eef1f7;
    color: #111827;
    line-height: 1.5;
}

/* ── BARRE D'ACTIONS ── */
.doc-actions {
    background: #111827;
    padding: .7rem 2rem;
    display: flex;
    align-items: center;
    gap: 1rem;
    position: sticky;
    top: 0;
    z-index: 20;
}
.doc-actions-back {
    color: #6b7280;
    text-decoration: none;
    font-size: .75rem;
    display: flex;
    align-items: center;
    gap: .3rem;
    transition: color .15s;
}
.doc-actions-back:hover { color: #fff; }
.doc-actions-spacer { flex: 1; }
.doc-actions-ref {
    font-size: .72rem;
    color: #4b5563;
    background: #1f2937;
    padding: .3rem .75rem;
    border-radius: 4px;
}
.btn-dl {
    background: #7c3aed;
    color: #fff;
    border: none;
    padding: .5rem 1.2rem;
    border-radius: 6px;
    font-size: .78rem;
    font-weight: 700;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: .4rem;
    transition: background .15s;
    white-space: nowrap;
}
.btn-dl:hover { background: #6d28d9; }
.btn-dl:disabled { opacity: .55; cursor: not-allowed; }

/* ── WRAPPER ── */
.page-wrap {
    max-width: 794px;
    margin: 2rem auto 4rem;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 8px 40px rgba(0,0,0,.1), 0 2px 8px rgba(0,0,0,.06);
    overflow: hidden;
}

/* ── BARRE BRAND ── */
.doc-topbar {
    height: 5px;
    background: linear-gradient(90deg, #541388 0%, #7c3aed 35%, #D90368 70%, #f59e0b 100%);
}

/* ── DOCUMENT ── */
.document { padding: 3rem 3.5rem; }

/* ── EN-TÊTE ── */
.doc-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 2rem;
    margin-bottom: 2.5rem;
}
.doc-brand {}
.doc-logo {
    display: flex;
    align-items: center;
    gap: .6rem;
    margin-bottom: .65rem;
}
.doc-logo-name {
    font-size: 1.5rem;
    font-weight: 800;
    color: #111827;
    letter-spacing: -.03em;
}
.doc-company-meta {
    font-size: .72rem;
    color: #6b7280;
    line-height: 1.9;
    padding-left: 2.35rem;
}

.doc-header-right { text-align: right; flex-shrink: 0; }
.doc-type-badge {
    display: inline-block;
    background: #7c3aed;
    color: #fff;
    font-size: .58rem;
    font-weight: 800;
    letter-spacing: .16em;
    text-transform: uppercase;
    padding: .28rem .9rem;
    border-radius: 999px;
    margin-bottom: .7rem;
}
.doc-num {
    font-size: 1.3rem;
    font-weight: 700;
    color: #111827;
    letter-spacing: -.02em;
    margin-bottom: .4rem;
}
.doc-meta {
    font-size: .72rem;
    color: #9ca3af;
    line-height: 2;
}
.doc-meta strong { color: #374151; font-weight: 600; }

/* ── SÉPARATEUR ── */
.doc-hr { border: none; border-top: 1px solid #f3f4f6; margin: 0 0 2.5rem; }

/* ── PARTIES ── */
.doc-parties {
    display: grid;
    grid-template-columns: 1fr 1fr;
    margin-bottom: 2.5rem;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    overflow: hidden;
}
.doc-party { padding: 1.25rem 1.5rem; }
.doc-party:first-child {
    border-right: 1px solid #e5e7eb;
    background: #fafafa;
}
.party-label {
    font-size: .6rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .14em;
    color: #9ca3af;
    margin-bottom: .5rem;
}
.party-name {
    font-size: .95rem;
    font-weight: 700;
    color: #111827;
    margin-bottom: .3rem;
}
.party-info {
    font-size: .74rem;
    color: #6b7280;
    line-height: 1.85;
}

/* ── OBJET ── */
.doc-objet {
    display: flex;
    align-items: baseline;
    gap: .6rem;
    padding: .8rem 1.1rem .8rem .95rem;
    border-left: 3px solid #7c3aed;
    background: #faf7ff;
    border-radius: 0 8px 8px 0;
    margin-bottom: 2rem;
}
.doc-objet .obj-label {
    font-size: .62rem;
    font-weight: 800;
    color: #7c3aed;
    text-transform: uppercase;
    letter-spacing: .1em;
    white-space: nowrap;
}
.doc-objet .obj-value { font-size: .85rem; color: #374151; line-height: 1.5; }

/* ── NOTICES ── */
.notice {
    display: flex;
    align-items: flex-start;
    gap: .6rem;
    padding: .7rem 1rem;
    border-radius: 8px;
    font-size: .78rem;
    font-weight: 500;
    margin-bottom: 1.5rem;
    line-height: 1.55;
}
.notice svg { flex-shrink: 0; margin-top: .1rem; }
.notice.violet { background: #faf5ff; border: 1px solid #e9d5ff; color: #6d28d9; }
.notice.green  { background: #f0fdf4; border: 1px solid #bbf7d0; color: #15803d; }

/* ── TABLE PRESTATIONS ── */
.items-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 1.25rem;
}
.items-table thead tr { border-bottom: 2px solid #111827; }
.items-table thead th {
    padding: .55rem .8rem;
    text-align: left;
    font-size: .62rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .09em;
    color: #6b7280;
    white-space: nowrap;
}
.items-table thead th:not(:first-child) { text-align: right; }
.items-table tbody tr { border-bottom: 1px solid #f3f4f6; }
.items-table tbody tr:last-child { border-bottom: 2px solid #e5e7eb; }
.items-table tbody td {
    padding: .85rem .8rem;
    font-size: .82rem;
    color: #374151;
    vertical-align: top;
}
.items-table tbody td:not(:first-child) {
    text-align: right;
    white-space: nowrap;
    color: #6b7280;
}
.items-table tbody td:last-child { font-weight: 700; color: #111827; }
.item-title { font-weight: 600; color: #111827; }
.item-sub   { font-size: .7rem; color: #9ca3af; margin-top: .18rem; line-height: 1.5; }

/* ── TOTAUX ── */
.doc-totals { display: flex; justify-content: flex-end; margin-bottom: 2.25rem; }
.totals-block { width: 265px; }
.total-row {
    display: flex;
    justify-content: space-between;
    padding: .42rem 0;
    font-size: .8rem;
    color: #374151;
}
.total-row + .total-row { border-top: 1px dashed #e5e7eb; }
.total-row.tva { font-size: .74rem; color: #9ca3af; }
.total-grand {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: .65rem;
    padding: .85rem 1.1rem;
    background: #111827;
    color: #fff;
    border-radius: 8px;
    font-size: .95rem;
    font-weight: 700;
}
.total-grand .grand-amount { color: #a78bfa; font-size: 1.05rem; }

/* ── CONDITIONS ── */
.doc-conditions {
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 1rem 1.25rem;
    margin-bottom: 2rem;
}
.cond-title {
    font-size: .68rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .1em;
    color: #374151;
    margin-bottom: .5rem;
    display: flex;
    align-items: center;
    gap: .45rem;
}
.cond-title::before {
    content: '';
    display: block;
    width: 3px;
    height: 11px;
    background: #7c3aed;
    border-radius: 99px;
    flex-shrink: 0;
}
.doc-conditions p { font-size: .78rem; color: #6b7280; line-height: 1.75; }

/* ── MENTIONS LÉGALES ── */
.doc-legal {
    border-top: 2px dashed #f3f4f6;
    padding-top: 1.25rem;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: .4rem 2rem;
}
.doc-legal p { font-size: .66rem; color: #9ca3af; line-height: 1.7; }
.doc-legal p strong { color: #6b7280; }
.legal-full { grid-column: 1 / -1; }

/* ── PRINT ── */
@media print {
    .doc-actions { display: none !important; }
    body { background: #fff; }
    .page-wrap { margin: 0; box-shadow: none; border-radius: 0; max-width: 100%; }
    .document { padding: 1.25cm 1.75cm; }
}
@page { size: A4; margin: 12mm 16mm; }

/* ── LOADING SPINNER ── */
@keyframes spin { to { transform: rotate(360deg); } }
.btn-dl.loading svg { animation: spin .75s linear infinite; }
</style>
</head>
<body>

<!-- ════ BARRE D'ACTIONS ════ -->
<div class="doc-actions">
    <a href="/admin/finance" class="doc-actions-back">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"/></svg>
        Finances
    </a>
    <div class="doc-actions-spacer"></div>
    <span class="doc-actions-ref"><?= htmlspecialchars($docLabel) ?> · <?= htmlspecialchars($numDoc) ?></span>
    <button class="btn-dl" id="btn-dl" onclick="downloadDoc()">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/>
            <polyline points="7 10 12 15 17 10"/>
            <line x1="12" y1="15" x2="12" y2="3"/>
        </svg>
        Télécharger PDF
    </button>
</div>

<!-- ════ DOCUMENT ════ -->
<div class="page-wrap">
    <div class="doc-topbar"></div>
    <div class="document">

        <!-- EN-TÊTE -->
        <div class="doc-header">
            <div class="doc-brand">
                <div class="doc-logo">
                    <svg viewBox="0 0 44 48" width="28" height="31" aria-hidden="true">
                        <defs>
                            <linearGradient id="lg-doc" x1="0" y1="1" x2="1" y2="0" gradientUnits="objectBoundingBox">
                                <stop offset="0%"   stop-color="#541388"/>
                                <stop offset="50%"  stop-color="#D90368"/>
                                <stop offset="100%" stop-color="#FFD400"/>
                            </linearGradient>
                        </defs>
                        <path d="M3,0 L22,0 Q37,0 37,10 Q37,20 26,22 Q40,24 40,35 Q40,48 22,48 L3,48 Z" fill="url(#lg-doc)"/>
                        <path d="M10,8 L10,36 L15,30 L18,38 L21.5,36 L18.5,28 L28,28 Z" fill="rgba(20,5,35,0.82)"/>
                    </svg>
                    <span class="doc-logo-name"><?= htmlspecialchars($cfg['raison_sociale'] ?? 'CodeBzh') ?></span>
                </div>
                <div class="doc-company-meta">
                    <?= htmlspecialchars($cfg['prenom_nom'] ?? '') ?><br>
                    <?php if (!empty($cfg['adresse'])): ?>
                        <?= nl2br(htmlspecialchars($cfg['adresse'])) ?><br>
                    <?php endif; ?>
                    <?php if (!empty($cfg['siret'])): ?>
                        SIRET&nbsp;: <?= htmlspecialchars($cfg['siret']) ?><br>
                    <?php endif; ?>
                    <?php if (!empty($cfg['email_facturation'])): ?>
                        <?= htmlspecialchars($cfg['email_facturation']) ?><br>
                    <?php endif; ?>
                    <?php if (!empty($cfg['telephone'])): ?>
                        <?= htmlspecialchars($cfg['telephone']) ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="doc-header-right">
                <div class="doc-type-badge"><?= htmlspecialchars($docLabel) ?></div>
                <div class="doc-num">N°&nbsp;<?= htmlspecialchars($numDoc) ?></div>
                <div class="doc-meta">
                    <?php if (!empty($doc['date_emission'])): ?>
                        Émis le&nbsp;<strong><?= formatDate($doc['date_emission']) ?></strong><br>
                    <?php endif; ?>
                    <?php if (!empty($doc['date_echeance'])): ?>
                        <?= $isDevis ? 'Valable jusqu\'au' : 'Échéance' ?>&nbsp;<strong><?= formatDate($doc['date_echeance']) ?></strong><br>
                    <?php endif; ?>
                    <?php if (!empty($doc['date_paiement']) && !$isDevis): ?>
                        Payé le&nbsp;<strong><?= formatDate($doc['date_paiement']) ?></strong>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <hr class="doc-hr">

        <!-- ÉMETTEUR / DESTINATAIRE -->
        <div class="doc-parties">
            <div class="doc-party">
                <div class="party-label">Émetteur</div>
                <div class="party-name"><?= htmlspecialchars($cfg['raison_sociale'] ?? 'CodeBzh') ?></div>
                <div class="party-info">
                    <?= htmlspecialchars($cfg['prenom_nom'] ?? '') ?><br>
                    <?php if (!empty($cfg['adresse'])): ?>
                        <?= nl2br(htmlspecialchars($cfg['adresse'])) ?><br>
                    <?php endif; ?>
                    <?php if (!empty($cfg['siret'])): ?>
                        SIRET&nbsp;: <?= htmlspecialchars($cfg['siret']) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="doc-party">
                <div class="party-label">Destinataire</div>
                <div class="party-name">
                    <?php if (!empty($doc['client_company'])): ?>
                        <?= htmlspecialchars($doc['client_company']) ?>
                    <?php else: ?>
                        <?= htmlspecialchars(trim(($doc['client_prenom'] ?? '') . ' ' . ($doc['client_nom'] ?? ''))) ?>
                    <?php endif; ?>
                </div>
                <div class="party-info">
                    <?php if (!empty($doc['client_company'])): ?>
                        <?= htmlspecialchars(trim(($doc['client_prenom'] ?? '') . ' ' . ($doc['client_nom'] ?? ''))) ?><br>
                    <?php endif; ?>
                    <?php if (!empty($doc['client_email'])): ?>
                        <?= htmlspecialchars($doc['client_email']) ?><br>
                    <?php endif; ?>
                    <?php if (!empty($doc['client_phone'])): ?>
                        <?= htmlspecialchars($doc['client_phone']) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- OBJET -->
        <?php if (!empty($doc['description']) || !empty($doc['projet_titre'])): ?>
            <div class="doc-objet">
                <span class="obj-label">Objet</span>
                <span class="obj-value">
                    <?= htmlspecialchars($doc['description'] ?? $doc['projet_titre'] ?? '') ?>
                    <?php if (!empty($doc['projet_titre']) && !empty($doc['description'])): ?>
                        &mdash; Projet&nbsp;: <?= htmlspecialchars($doc['projet_titre']) ?>
                    <?php endif; ?>
                </span>
            </div>
        <?php endif; ?>

        <!-- AVIS VALIDITÉ DEVIS -->
        <?php if ($isDevis && !empty($doc['date_echeance'])): ?>
            <div class="notice violet">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                </svg>
                Ce devis est valable jusqu'au <strong><?= formatDate($doc['date_echeance']) ?></strong>. Passé ce délai, les tarifs peuvent être révisés.
            </div>
        <?php endif; ?>

        <!-- BADGE ABONNEMENT -->
        <?php if ($isAbonnement): ?>
            <div class="notice green">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M3 12a9 9 0 019-9 9.75 9.75 0 016.74 2.74L21 8"/><path d="M21 3v5h-5"/>
                    <path d="M21 12a9 9 0 01-9 9 9.75 9.75 0 01-6.74-2.74L3 16"/><path d="M8 16H3v5"/>
                </svg>
                Abonnement
                <?php if (!empty($doc['recurr_period'])): ?>
                    <strong><?= htmlspecialchars(ucfirst($doc['recurr_period'])) ?></strong>
                <?php endif; ?>
                <?php if (!empty($doc['date_echeance'])): ?>
                    &mdash; Prochaine échéance&nbsp;: <strong><?= formatDate($doc['date_echeance']) ?></strong>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- TABLEAU PRESTATIONS -->
        <?php if (!empty($items)): ?>
            <table class="items-table">
                <thead>
                    <tr>
                        <th style="width:50%">Désignation</th>
                        <th style="width:12%">Qté</th>
                        <th style="width:19%">P.U. <?= $labelPrix ?></th>
                        <th style="width:19%">Montant <?= $labelPrix ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item):
                    $qty    = (float)($item['quantite']      ?? 1);
                    $pu     = (float)($item['prix_unitaire']  ?? 0);
                    $subtot = $qty * $pu;
                ?>
                    <tr>
                        <td>
                            <div class="item-title"><?= htmlspecialchars($item['designation'] ?? '') ?></div>
                            <?php if (!empty($item['description'])): ?>
                                <div class="item-sub"><?= htmlspecialchars($item['description']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= number_format($qty, 2, ',', '&nbsp;') ?></td>
                        <td><?= formatMontant($pu) ?></td>
                        <td><?= formatMontant($subtot) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <table class="items-table">
                <thead>
                    <tr>
                        <th>Désignation</th>
                        <th style="text-align:right">Montant <?= $labelPrix ?></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="item-title"><?= htmlspecialchars($doc['description'] ?? 'Prestation de services') ?></span></td>
                        <td><?= formatMontant($totalHT) ?></td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- TOTAUX -->
        <div class="doc-totals">
            <div class="totals-block">
                <?php if (!$isFranchise): ?>
                    <div class="total-row">
                        <span>Sous-total HT</span>
                        <span><?= formatMontant($totalHT) ?></span>
                    </div>
                    <div class="total-row tva">
                        <span>TVA (20&nbsp;%)</span>
                        <span><?= formatMontant($totalHT * 0.20) ?></span>
                    </div>
                    <div class="total-grand">
                        <span>Total TTC</span>
                        <span class="grand-amount"><?= formatMontant($totalHT * 1.20) ?></span>
                    </div>
                <?php else: ?>
                    <div class="total-row tva">
                        <span>TVA</span>
                        <span>Non applicable &mdash; art. 293&nbsp;B du CGI</span>
                    </div>
                    <div class="total-grand">
                        <span>Total TTC</span>
                        <span class="grand-amount"><?= formatMontant($totalHT) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- CONDITIONS DE RÈGLEMENT -->
        <div class="doc-conditions">
            <div class="cond-title">Conditions de règlement</div>
            <p>
                <?php if (!empty($doc['conditions'])): ?>
                    <?= nl2br(htmlspecialchars($doc['conditions'])) ?>
                <?php else: ?>
                    Paiement à réception de <?= $isDevis ? 'l\'acceptation du devis' : 'la facture' ?> par virement bancaire.
                    <?php if (!$isDevis): ?>
                        En cas de retard, des pénalités de retard seront appliquées au taux légal en vigueur multiplié par 3.
                        Une indemnité forfaitaire de recouvrement de 40&nbsp;€ sera également due (art. L441-10 du Code de commerce).
                    <?php endif; ?>
                <?php endif; ?>
            </p>
        </div>

        <!-- MENTIONS LÉGALES -->
        <div class="doc-legal">
            <?php if ($isFranchise): ?>
                <p><strong>TVA non applicable</strong> &mdash; art. 293&nbsp;B du CGI</p>
            <?php endif; ?>
            <?php if (!$isDevis): ?>
                <p>Pénalités de retard : taux légal &times;&nbsp;3, applicables dès le 1<sup>er</sup> jour suivant la date d'échéance.</p>
                <p>Indemnité forfaitaire pour frais de recouvrement : <strong>40&nbsp;€</strong> (art. L441-10 C.com.).</p>
                <p>Pas d'escompte pour règlement anticipé.</p>
            <?php else: ?>
                <p>Ce devis est soumis à l'acceptation expresse du client. Tout début de mission vaut acceptation tacite du présent devis.</p>
            <?php endif; ?>
            <?php if (!empty($cfg['siret'])): ?>
                <p>SIRET&nbsp;: <strong><?= htmlspecialchars($cfg['siret']) ?></strong> &mdash; <?= htmlspecialchars($cfg['raison_sociale'] ?? 'CodeBzh') ?></p>
            <?php endif; ?>
            <p class="legal-full">Documents à conserver pendant 10 ans minimum (art. L123-22 du Code de commerce).</p>
        </div>

    </div><!-- /document -->
</div><!-- /page-wrap -->

<script src="https://cdn.jsdelivr.net/npm/html2pdf.js@0.10.1/dist/html2pdf.bundle.min.js"></script>
<script>
function downloadDoc() {
    const el       = document.querySelector('.document');
    const raw      = '<?= addslashes($docLabel . '-' . $numDoc) ?>';
    const filename = raw.replace(/[^A-Za-z0-9\-]/g, '-').replace(/-+/g, '-') + '.pdf';

    const btn      = document.getElementById('btn-dl');
    const origHTML = btn.innerHTML;
    btn.disabled   = true;
    btn.classList.add('loading');
    btn.innerHTML  = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg> Génération…';

    html2pdf()
        .set({
            margin:      [12, 16, 12, 16],
            filename:    filename,
            image:       { type: 'jpeg', quality: 0.99 },
            html2canvas: { scale: 2, useCORS: true, logging: false, backgroundColor: '#ffffff' },
            jsPDF:       { unit: 'mm', format: 'a4', orientation: 'portrait' }
        })
        .from(el)
        .save()
        .then(() => {
            btn.disabled = false;
            btn.classList.remove('loading');
            btn.innerHTML = origHTML;
        })
        .catch(() => {
            btn.disabled = false;
            btn.classList.remove('loading');
            btn.innerHTML = origHTML;
        });
}
</script>
</body>
</html>
