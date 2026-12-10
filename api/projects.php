<?php
/**
 * CodeBzh — API Projets (CRUD)
 * Réservé aux administrateurs (developer + marketing)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
requireRole(['developer', 'marketing']);
requireSameOrigin();

$user   = currentUser();
$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)($_GET['id'] ?? 0);

// ── GET : liste ou détail ─────────────────────────────────────────────────────
if ($method === 'GET') {
    if ($id > 0) {
        $stmt = $pdo->prepare("
            SELECT p.*, u.prenom AS client_prenom, u.nom AS client_nom, u.email AS client_email
            FROM projects p
            INNER JOIN users u ON p.client_id = u.id
            WHERE p.id = ?
        ");
        $stmt->execute([$id]);
        $project = $stmt->fetch();

        if (!$project) {
            jsonResponse(['success' => false, 'message' => 'Projet introuvable.'], 404);
        }
        jsonResponse(['success' => true, 'project' => $project]);
    }

    // Liste de tous les projets
    $clientId = (int)($_GET['client_id'] ?? 0);
    $status   = $_GET['status'] ?? '';

    $where  = ['1=1'];
    $params = [];

    if ($clientId > 0) {
        $where[]  = 'p.client_id = ?';
        $params[] = $clientId;
    }

    $allowedStatuses = ['devis', 'devis_envoye', 'valide', 'en_cours', 'recette', 'livre'];
    if ($status && in_array($status, $allowedStatuses, true)) {
        $where[]  = 'p.status = ?';
        $params[] = $status;
    }

    $whereClause = implode(' AND ', $where);
    $stmt = $pdo->prepare("
        SELECT p.*, u.prenom AS client_prenom, u.nom AS client_nom
        FROM projects p
        INNER JOIN users u ON p.client_id = u.id
        WHERE {$whereClause}
        ORDER BY p.updated_at DESC
    ");
    $stmt->execute($params);
    $projects = $stmt->fetchAll();

    jsonResponse(['success' => true, 'projects' => $projects]);
}

// ── POST : créer un projet ────────────────────────────────────────────────────
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    $clientId = (int)($body['client_id'] ?? 0);
    $nom      = trim($body['nom'] ?? '');
    $type     = trim($body['type'] ?? '');

    if ($clientId <= 0 || empty($nom) || empty($type)) {
        jsonResponse(['success' => false, 'message' => 'client_id, nom et type sont requis.'], 400);
    }

    $allowedTypes    = ['site-vitrine', 'site-backoffice', 'refonte', 'maintenance', 'autre'];
    $allowedStatuses = ['devis', 'devis_envoye', 'valide', 'en_cours', 'recette', 'livre'];

    if (!in_array($type, $allowedTypes, true)) {
        jsonResponse(['success' => false, 'message' => 'Type de projet invalide.'], 400);
    }

    $status = in_array($body['status'] ?? '', $allowedStatuses, true) ? $body['status'] : 'devis';

    $stmt = $pdo->prepare("
        INSERT INTO projects
            (client_id, nom, type, status, has_images, domain, description,
             target_audience, competitors, color_preferences, reference_sites,
             specific_features, budget, start_date, end_date, notes_admin)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $clientId,
        $nom,
        $type,
        $status,
        (int)($body['has_images'] ?? 0),
        $body['domain']            ?? null,
        $body['description']       ?? null,
        $body['target_audience']   ?? null,
        $body['competitors']       ?? null,
        $body['color_preferences'] ?? null,
        $body['reference_sites']   ?? null,
        $body['specific_features'] ?? null,
        !empty($body['budget'])    ? (float)$body['budget']    : null,
        !empty($body['start_date']) ? $body['start_date']      : null,
        !empty($body['end_date'])   ? $body['end_date']        : null,
        $body['notes_admin']       ?? null,
    ]);

    $projectId = (int)$pdo->lastInsertId();
    jsonResponse(['success' => true, 'id' => $projectId], 201);
}

// ── PUT : modifier un projet ──────────────────────────────────────────────────
if ($method === 'PUT') {
    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'id requis.'], 400);
    }

    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    $allowedStatuses = ['devis', 'devis_envoye', 'valide', 'en_cours', 'recette', 'livre'];
    $allowedTypes    = ['site-vitrine', 'site-backoffice', 'refonte', 'maintenance', 'autre'];

    $fields  = [];
    $params  = [];

    $stringFields = ['nom', 'domain', 'description', 'target_audience', 'competitors',
                     'color_preferences', 'reference_sites', 'specific_features',
                     'delivered_url', 'notes_admin'];
    foreach ($stringFields as $f) {
        if (array_key_exists($f, $body)) {
            $fields[] = "{$f} = ?";
            $params[] = $body[$f] !== '' ? $body[$f] : null;
        }
    }

    if (isset($body['type']) && in_array($body['type'], $allowedTypes, true)) {
        $fields[] = 'type = ?';
        $params[] = $body['type'];
    }
    if (isset($body['status']) && in_array($body['status'], $allowedStatuses, true)) {
        $fields[] = 'status = ?';
        $params[] = $body['status'];
    }
    if (array_key_exists('has_images', $body)) {
        $fields[] = 'has_images = ?';
        $params[] = (int)(bool)$body['has_images'];
    }
    if (array_key_exists('budget', $body)) {
        $fields[] = 'budget = ?';
        $params[] = $body['budget'] !== '' ? (float)$body['budget'] : null;
    }
    if (array_key_exists('start_date', $body)) {
        $fields[] = 'start_date = ?';
        $params[] = $body['start_date'] ?: null;
    }
    if (array_key_exists('end_date', $body)) {
        $fields[] = 'end_date = ?';
        $params[] = $body['end_date'] ?: null;
    }

    if (empty($fields)) {
        jsonResponse(['success' => false, 'message' => 'Aucun champ à mettre à jour.'], 400);
    }

    $params[] = $id;
    $stmt = $pdo->prepare("UPDATE projects SET " . implode(', ', $fields) . " WHERE id = ?");
    $stmt->execute($params);

    jsonResponse(['success' => true]);
}

// ── DELETE : supprimer un projet ──────────────────────────────────────────────
if ($method === 'DELETE') {
    requireRole(['developer']); // Seul le developer peut supprimer

    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'id requis.'], 400);
    }

    $stmt = $pdo->prepare("DELETE FROM projects WHERE id = ?");
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        jsonResponse(['success' => false, 'message' => 'Projet introuvable.'], 404);
    }

    jsonResponse(['success' => true]);
}

jsonResponse(['success' => false, 'message' => 'Méthode non supportée.'], 405);
