<?php
/**
 * CodeBzh — API Finances (CRUD)
 * Réservé au role 'developer' uniquement
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
requireRole(['developer']); // Marketing n'a pas accès aux finances
requireSameOrigin();

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)($_GET['id'] ?? 0);

// ── POST with JSON action (from admin/finance.php UI) ────────────────────────
if ($method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $body['action'] ?? '';

    // CSRF verification
    verifyCsrf($body['csrf_token'] ?? '');

    $allowedStatuts = ['en_attente', 'paye', 'annule', 'rembourse'];
    $allowedTypes   = ['devis', 'facture', 'acompte', 'solde', 'abonnement', 'autre'];

    // ── update_status (mark as paid) ──────────────────────────────────────────
    if ($action === 'update_status') {
        $entryId = (int)($body['id'] ?? 0);
        $statut  = $body['statut'] ?? '';
        if ($entryId <= 0 || !in_array($statut, $allowedStatuts, true)) {
            jsonResponse(['success' => false, 'error' => 'Données invalides.'], 400);
        }
        $extra = ($statut === 'paye') ? ', date_paiement = CURDATE()' : '';
        $stmt  = $pdo->prepare("UPDATE finances SET status = ? $extra WHERE id = ?");
        $stmt->execute([$statut, $entryId]);
        jsonResponse(['success' => true]);
    }

    // ── create ────────────────────────────────────────────────────────────────
    if ($action === 'create') {
        $clientId = (int)($body['client_id'] ?? 0);
        $type     = $body['type']    ?? '';
        $statut   = in_array($body['statut'] ?? '', $allowedStatuts, true) ? $body['statut'] : 'en_attente';
        $montant  = (float)($body['montant'] ?? 0);
        if ($clientId <= 0 || !in_array($type, $allowedTypes, true) || $montant < 0) {
            jsonResponse(['success' => false, 'error' => 'Données invalides.'], 400);
        }

        // ── Auto-numérotation si le champ est laissé vide ─────────────────────
        $numeroDoc = trim($body['numero_doc'] ?? '') ?: null;
        if ($numeroDoc === null) {
            $prefix = match($type) {
                'facture'    => 'CB',
                'devis'      => 'DV',
                'acompte'    => 'AC',
                'abonnement' => 'AB',
                default      => 'CB',
            };
            $year  = (int)date('Y');
            $cntSt = $pdo->prepare("SELECT COUNT(*) FROM finances WHERE type = ? AND YEAR(created_at) = ?");
            $cntSt->execute([$type, $year]);
            $numeroDoc = sprintf('%s-%s-%03d', $prefix, $year, (int)$cntSt->fetchColumn() + 1);
        }

        $stmt = $pdo->prepare("INSERT INTO finances
            (client_id, project_id, type, status, montant, numero_doc, reference, description,
             date_emission, date_echeance, notes, items_json, conditions)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $clientId,
            !empty($body['projet_id']) ? (int)$body['projet_id'] : null,
            $type, $statut, $montant,
            $numeroDoc,
            trim($body['reference']    ?? '') ?: null,
            trim($body['description']  ?? '') ?: null,
            !empty($body['date_emission'])  ? $body['date_emission']  : null,
            !empty($body['date_echeance'])  ? $body['date_echeance']  : null,
            trim($body['notes']        ?? '') ?: null,
            trim($body['items_json']   ?? '') ?: null,
            trim($body['conditions']   ?? '') ?: null,
        ]);
        jsonResponse(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
    }

    // ── update ────────────────────────────────────────────────────────────────
    if ($action === 'update') {
        $entryId = (int)($body['finance_id'] ?? 0);
        if ($entryId <= 0) {
            jsonResponse(['success' => false, 'error' => 'ID requis.'], 400);
        }
        $fields = [];
        $params = [];

        if (!empty($body['client_id'])) { $fields[] = 'client_id = ?'; $params[] = (int)$body['client_id']; }
        $projectId = isset($body['projet_id']) ? ((int)$body['projet_id'] ?: null) : null;
        $fields[]  = 'project_id = ?'; $params[] = $projectId;

        if (isset($body['type']) && in_array($body['type'], $allowedTypes, true)) {
            $fields[] = 'type = ?'; $params[] = $body['type'];
        }
        if (isset($body['statut']) && in_array($body['statut'], $allowedStatuts, true)) {
            $fields[] = 'status = ?'; $params[] = $body['statut'];
            if ($body['statut'] === 'paye') { $fields[] = 'date_paiement = CURDATE()'; }
        }
        if (isset($body['montant']))       { $fields[] = 'montant = ?';       $params[] = (float)$body['montant']; }
        if (isset($body['numero_doc']))    { $fields[] = 'numero_doc = ?';    $params[] = trim($body['numero_doc'])    ?: null; }
        if (isset($body['reference']))     { $fields[] = 'reference = ?';     $params[] = trim($body['reference'])     ?: null; }
        if (isset($body['description']))   { $fields[] = 'description = ?';   $params[] = trim($body['description'])   ?: null; }
        if (isset($body['notes']))         { $fields[] = 'notes = ?';         $params[] = trim($body['notes'])         ?: null; }
        if (isset($body['items_json']))    { $fields[] = 'items_json = ?';    $params[] = trim($body['items_json'])    ?: null; }
        if (isset($body['conditions']))    { $fields[] = 'conditions = ?';    $params[] = trim($body['conditions'])    ?: null; }
        if (isset($body['date_emission'])) { $fields[] = 'date_emission = ?'; $params[] = $body['date_emission'] ?: null; }
        if (isset($body['date_echeance'])) { $fields[] = 'date_echeance = ?'; $params[] = $body['date_echeance'] ?: null; }

        if (empty($fields)) { jsonResponse(['success' => false, 'error' => 'Aucun champ.'], 400); }

        $params[] = $entryId;
        $pdo->prepare("UPDATE finances SET " . implode(', ', $fields) . " WHERE id = ?")->execute($params);
        jsonResponse(['success' => true]);
    }

    // ── delete ────────────────────────────────────────────────────────────────
    if ($action === 'delete') {
        $entryId = (int)($body['id'] ?? 0);
        if ($entryId <= 0) { jsonResponse(['success' => false, 'error' => 'ID requis.'], 400); }
        $stmt = $pdo->prepare("DELETE FROM finances WHERE id = ?");
        $stmt->execute([$entryId]);
        if ($stmt->rowCount() === 0) { jsonResponse(['success' => false, 'error' => 'Entrée introuvable.'], 404); }
        jsonResponse(['success' => true]);
    }

    // ── create_charge ─────────────────────────────────────────────────────────
    if ($action === 'create_charge') {
        $nom        = trim($body['nom']        ?? '');
        $montant    = (float)($body['montant'] ?? 0);
        $periodicite = $body['periodicite'] ?? 'mensuel';
        $categorie  = trim($body['categorie'] ?? 'Autre');
        $notes      = trim($body['notes']     ?? '') ?: null;
        $allowed    = ['mensuel', 'annuel', 'trimestriel'];
        if (empty($nom) || $montant <= 0 || !in_array($periodicite, $allowed, true)) {
            jsonResponse(['success' => false, 'error' => 'Données invalides.'], 400);
        }
        $stmt = $pdo->prepare("INSERT INTO company_charges (nom, montant, periodicite, categorie, notes) VALUES (?,?,?,?,?)");
        $stmt->execute([$nom, $montant, $periodicite, $categorie ?: 'Autre', $notes]);
        jsonResponse(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
    }

    // ── update_charge ─────────────────────────────────────────────────────────
    if ($action === 'update_charge') {
        $chargeId   = (int)($body['id'] ?? 0);
        $nom        = trim($body['nom']        ?? '');
        $montant    = (float)($body['montant'] ?? 0);
        $periodicite = $body['periodicite'] ?? 'mensuel';
        $categorie  = trim($body['categorie'] ?? 'Autre');
        $notes      = trim($body['notes']     ?? '') ?: null;
        $allowed    = ['mensuel', 'annuel', 'trimestriel'];
        if ($chargeId <= 0 || empty($nom) || $montant <= 0 || !in_array($periodicite, $allowed, true)) {
            jsonResponse(['success' => false, 'error' => 'Données invalides.'], 400);
        }
        $stmt = $pdo->prepare("UPDATE company_charges SET nom=?, montant=?, periodicite=?, categorie=?, notes=? WHERE id=?");
        $stmt->execute([$nom, $montant, $periodicite, $categorie ?: 'Autre', $notes, $chargeId]);
        jsonResponse(['success' => true]);
    }

    // ── delete_charge ─────────────────────────────────────────────────────────
    if ($action === 'delete_charge') {
        $chargeId = (int)($body['id'] ?? 0);
        if ($chargeId <= 0) { jsonResponse(['success' => false, 'error' => 'ID requis.'], 400); }
        $pdo->prepare("DELETE FROM company_charges WHERE id = ?")->execute([$chargeId]);
        jsonResponse(['success' => true]);
    }

    // ── toggle_charge ─────────────────────────────────────────────────────────
    if ($action === 'toggle_charge') {
        $chargeId = (int)($body['id']        ?? 0);
        $newState = (int)($body['is_active'] ?? 0);
        if ($chargeId <= 0) { jsonResponse(['success' => false, 'error' => 'ID requis.'], 400); }
        $pdo->prepare("UPDATE company_charges SET is_active=? WHERE id=?")->execute([$newState ? 1 : 0, $chargeId]);
        jsonResponse(['success' => true]);
    }

    // ── save_config ───────────────────────────────────────────────────────────
    if ($action === 'save_config') {
        $allowed = [
            'raison_sociale', 'prenom_nom', 'adresse', 'siret',
            'email_facturation', 'telephone', 'regime_tva',
            'taux_cotisations', 'versement_liberatoire', 'taux_ir', 'cfe_annuel',
        ];
        $stmt = $pdo->prepare("INSERT INTO company_config (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)");
        foreach ($allowed as $key) {
            if (array_key_exists($key, $body)) {
                $stmt->execute([$key, trim((string)$body[$key])]);
            }
        }
        jsonResponse(['success' => true]);
    }

    jsonResponse(['success' => false, 'error' => 'Action inconnue.'], 400);
}

// ── GET : liste ou détail ─────────────────────────────────────────────────────
if ($method === 'GET') {
    if ($id > 0) {
        $stmt = $pdo->prepare("
            SELECT f.*,
                   u.prenom AS client_prenom, u.nom AS client_nom,
                   p.nom AS project_nom
            FROM finances f
            LEFT JOIN users u    ON f.client_id  = u.id
            LEFT JOIN projects p ON f.project_id = p.id
            WHERE f.id = ?
        ");
        $stmt->execute([$id]);
        $finance = $stmt->fetch();
        if (!$finance) {
            jsonResponse(['success' => false, 'message' => 'Entrée financière introuvable.'], 404);
        }
        jsonResponse(['success' => true, 'finance' => $finance]);
    }

    // Liste avec filtres optionnels
    $clientId = (int)($_GET['client_id'] ?? 0);
    $status   = $_GET['status'] ?? '';
    $type     = $_GET['type']   ?? '';
    $month    = $_GET['month']  ?? ''; // Format YYYY-MM

    $where  = ['1=1'];
    $params = [];

    if ($clientId > 0) {
        $where[]  = 'f.client_id = ?';
        $params[] = $clientId;
    }

    $allowedStatuses = ['en_attente', 'paye', 'annule', 'rembourse'];
    if ($status && in_array($status, $allowedStatuses, true)) {
        $where[]  = 'f.status = ?';
        $params[] = $status;
    }

    $allowedTypes = ['devis', 'facture', 'acompte', 'solde', 'abonnement', 'autre'];
    if ($type && in_array($type, $allowedTypes, true)) {
        $where[]  = 'f.type = ?';
        $params[] = $type;
    }

    if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $where[]  = "DATE_FORMAT(f.created_at, '%Y-%m') = ?";
        $params[] = $month;
    }

    $whereClause = implode(' AND ', $where);
    $stmt = $pdo->prepare("
        SELECT f.*,
               CONCAT(u.prenom, ' ', u.nom) AS client_name,
               p.nom AS project_nom
        FROM finances f
        LEFT JOIN users u    ON f.client_id  = u.id
        LEFT JOIN projects p ON f.project_id = p.id
        WHERE {$whereClause}
        ORDER BY f.created_at DESC
    ");
    $stmt->execute($params);
    $finances = $stmt->fetchAll();

    // Totaux résumés
    $totalStmt = $pdo->prepare("SELECT
        SUM(CASE WHEN status = 'paye' THEN montant ELSE 0 END)       AS total_paye,
        SUM(CASE WHEN status = 'en_attente' THEN montant ELSE 0 END) AS total_attente,
        COUNT(CASE WHEN status = 'en_attente' THEN 1 END)            AS count_attente
    FROM finances");
    $totalStmt->execute();
    $totals = $totalStmt->fetch();

    jsonResponse([
        'success'  => true,
        'finances' => $finances,
        'totals'   => $totals,
    ]);
}

// ── POST : créer une entrée financière ────────────────────────────────────────
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    $type    = trim($body['type']    ?? '');
    $montant = (float)($body['montant'] ?? 0);

    $allowedTypes = ['devis', 'facture', 'acompte', 'solde', 'abonnement', 'autre'];
    if (!in_array($type, $allowedTypes, true)) {
        jsonResponse(['success' => false, 'message' => 'Type invalide.'], 400);
    }
    if ($montant <= 0) {
        jsonResponse(['success' => false, 'message' => 'Le montant doit être positif.'], 400);
    }

    $allowedStatuses = ['en_attente', 'paye', 'annule', 'rembourse'];
    $status = in_array($body['status'] ?? '', $allowedStatuses, true) ? $body['status'] : 'en_attente';

    $stmt = $pdo->prepare("
        INSERT INTO finances
            (client_id, project_id, type, montant, status, description,
             date_echeance, date_paiement, reference, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        !empty($body['client_id'])     ? (int)$body['client_id']  : null,
        !empty($body['project_id'])    ? (int)$body['project_id'] : null,
        $type,
        $montant,
        $status,
        $body['description']           ?? null,
        !empty($body['date_echeance']) ? $body['date_echeance']   : null,
        !empty($body['date_paiement']) ? $body['date_paiement']   : null,
        $body['reference']             ?? null,
        $body['notes']                 ?? null,
    ]);

    jsonResponse(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
}

// ── PUT : modifier une entrée ─────────────────────────────────────────────────
if ($method === 'PUT') {
    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'id requis.'], 400);
    }

    $body    = json_decode(file_get_contents('php://input'), true) ?? [];
    $fields  = [];
    $params  = [];

    $allowedTypes    = ['devis', 'facture', 'acompte', 'solde', 'abonnement', 'autre'];
    $allowedStatuses = ['en_attente', 'paye', 'annule', 'rembourse'];

    if (isset($body['type']) && in_array($body['type'], $allowedTypes, true)) {
        $fields[] = 'type = ?'; $params[] = $body['type'];
    }
    if (isset($body['status']) && in_array($body['status'], $allowedStatuses, true)) {
        $fields[] = 'status = ?'; $params[] = $body['status'];
        if ($body['status'] === 'paye' && empty($body['date_paiement'])) {
            $fields[] = 'date_paiement = ?'; $params[] = date('Y-m-d');
        }
    }
    if (isset($body['montant'])) {
        $fields[] = 'montant = ?'; $params[] = (float)$body['montant'];
    }
    $textFields = ['description', 'reference', 'notes', 'date_echeance', 'date_paiement'];
    foreach ($textFields as $f) {
        if (array_key_exists($f, $body)) {
            $fields[] = "{$f} = ?";
            $params[] = $body[$f] ?: null;
        }
    }
    if (array_key_exists('client_id', $body)) {
        $fields[] = 'client_id = ?'; $params[] = $body['client_id'] ? (int)$body['client_id'] : null;
    }
    if (array_key_exists('project_id', $body)) {
        $fields[] = 'project_id = ?'; $params[] = $body['project_id'] ? (int)$body['project_id'] : null;
    }

    if (empty($fields)) {
        jsonResponse(['success' => false, 'message' => 'Aucun champ à modifier.'], 400);
    }

    $params[] = $id;
    $stmt = $pdo->prepare("UPDATE finances SET " . implode(', ', $fields) . " WHERE id = ?");
    $stmt->execute($params);

    jsonResponse(['success' => true]);
}

// ── DELETE : supprimer une entrée ─────────────────────────────────────────────
if ($method === 'DELETE') {
    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'id requis.'], 400);
    }

    $stmt = $pdo->prepare("DELETE FROM finances WHERE id = ?");
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        jsonResponse(['success' => false, 'message' => 'Entrée introuvable.'], 404);
    }

    jsonResponse(['success' => true]);
}

jsonResponse(['success' => false, 'message' => 'Méthode non supportée.'], 405);
