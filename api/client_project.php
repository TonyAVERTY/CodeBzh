<?php
/**
 * CodeBzh — API Projets côté client
 * GET    : liste des projets du client connecté
 * POST   : créer un nouveau projet (status = 'devis')
 * PUT    : modifier un projet (uniquement si status = 'devis')
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireLogin('/client/login');
requireSameOrigin();
if (!hasRole('client')) {
    jsonResponse(['success' => false, 'message' => 'Accès refusé.'], 403);
}

$user   = currentUser();
$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

// ── GET : liste des projets ────────────────────────────────────────────────────
if ($method === 'GET') {
    $stmt = $pdo->prepare("SELECT * FROM projects WHERE client_id = ? ORDER BY created_at DESC");
    $stmt->execute([$user['id']]);
    jsonResponse(['success' => true, 'projects' => $stmt->fetchAll()]);
}

// ── Vérification CSRF pour les mutations ──────────────────────────────────────
$body = [];
if ($method === 'PUT') {
    parse_str(file_get_contents('php://input'), $body);
} else {
    $body = $_POST;
}

$csrf = trim($body['csrf_token'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['success' => false, 'message' => 'Token de sécurité invalide.'], 403);
}

// ── POST : créer un projet ─────────────────────────────────────────────────────
if ($method === 'POST') {
    $nom              = trim($body['nom']               ?? '');
    $type             = trim($body['type']              ?? 'autre');
    $description      = trim($body['description']       ?? '');
    $targetAudience   = trim($body['target_audience']   ?? '');
    $competitors      = trim($body['competitors']       ?? '');
    $colorPreferences = trim($body['color_preferences'] ?? '');
    $referenceSites   = trim($body['reference_sites']   ?? '');
    $specificFeatures = trim($body['specific_features'] ?? '');
    $budget           = trim($body['budget']            ?? '');

    if (empty($nom)) {
        jsonResponse(['success' => false, 'message' => 'Le nom du projet est requis.']);
    }
    if (mb_strlen($nom) > 200) {
        jsonResponse(['success' => false, 'message' => 'Le nom du projet est trop long (200 caractères max).']);
    }

    $allowed = ['site-vitrine', 'site-backoffice', 'refonte', 'maintenance', 'autre'];
    if (!in_array($type, $allowed, true)) $type = 'autre';

    $budgetVal = ($budget !== '' && is_numeric($budget)) ? (float)$budget : null;

    try {
        // Supprimer le flag show_brief si c'est via l'onboarding
        unset($_SESSION['show_brief']);

        $pdo->prepare("
            INSERT INTO projects
                (client_id, nom, type, status, description, target_audience,
                 competitors, color_preferences, reference_sites, specific_features, budget)
            VALUES (?, ?, ?, 'devis', ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            (int)$user['id'],
            $nom,
            $type,
            $description      ?: null,
            $targetAudience   ?: null,
            $competitors      ?: null,
            $colorPreferences ?: null,
            $referenceSites   ?: null,
            $specificFeatures ?: null,
            $budgetVal,
        ]);

        $newId = (int)$pdo->lastInsertId();

        // Notification aux admins
        $admins = $pdo->query("SELECT id FROM users WHERE role IN ('developer','marketing') AND is_active = 1")
                      ->fetchAll();
        foreach ($admins as $admin) {
            $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, content, link)
                VALUES (?, 'new_project', ?, ?, ?)
            ")->execute([
                $admin['id'],
                'Nouveau projet : ' . $nom,
                'Demande de projet de ' . $user['prenom'] . ' ' . $user['nom'],
                '/admin/client-detail?id=' . $user['id'],
            ]);
        }

        jsonResponse(['success' => true, 'id' => $newId]);
    } catch (Throwable $e) {
        error_log('api/client_project POST: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Erreur serveur. Veuillez réessayer.'], 500);
    }
}

// ── PUT : modifier un projet ───────────────────────────────────────────────────
if ($method === 'PUT') {
    $id = (int)($body['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'Identifiant de projet manquant.'], 400);
    }

    // Vérifier que le projet appartient au client ET est encore modifiable
    $stmt = $pdo->prepare("SELECT id, status FROM projects WHERE id = ? AND client_id = ?");
    $stmt->execute([$id, (int)$user['id']]);
    $project = $stmt->fetch();

    if (!$project) {
        jsonResponse(['success' => false, 'message' => 'Projet introuvable.'], 404);
    }
    if ($project['status'] !== 'devis') {
        jsonResponse(['success' => false, 'message' => 'Ce projet ne peut plus être modifié.'], 403);
    }

    $nom              = trim($body['nom']               ?? '');
    $type             = trim($body['type']              ?? 'autre');
    $description      = trim($body['description']       ?? '');
    $targetAudience   = trim($body['target_audience']   ?? '');
    $competitors      = trim($body['competitors']       ?? '');
    $colorPreferences = trim($body['color_preferences'] ?? '');
    $referenceSites   = trim($body['reference_sites']   ?? '');
    $specificFeatures = trim($body['specific_features'] ?? '');
    $budget           = trim($body['budget']            ?? '');

    if (empty($nom)) {
        jsonResponse(['success' => false, 'message' => 'Le nom du projet est requis.']);
    }

    $allowed = ['site-vitrine', 'site-backoffice', 'refonte', 'maintenance', 'autre'];
    if (!in_array($type, $allowed, true)) $type = 'autre';

    $budgetVal = ($budget !== '' && is_numeric($budget)) ? (float)$budget : null;

    try {
        $pdo->prepare("
            UPDATE projects SET
                nom               = ?,
                type              = ?,
                description       = ?,
                target_audience   = ?,
                competitors       = ?,
                color_preferences = ?,
                reference_sites   = ?,
                specific_features = ?,
                budget            = ?
            WHERE id = ? AND client_id = ?
        ")->execute([
            $nom,
            $type,
            $description      ?: null,
            $targetAudience   ?: null,
            $competitors      ?: null,
            $colorPreferences ?: null,
            $referenceSites   ?: null,
            $specificFeatures ?: null,
            $budgetVal,
            $id,
            (int)$user['id'],
        ]);

        jsonResponse(['success' => true]);
    } catch (Throwable $e) {
        error_log('api/client_project PUT: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Erreur serveur. Veuillez réessayer.'], 500);
    }
}

jsonResponse(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
