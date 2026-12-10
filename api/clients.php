<?php
/**
 * CodeBzh — API Clients (CRUD)
 * Réservé aux administrateurs (developer + marketing)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/email.php';

header('Content-Type: application/json; charset=utf-8');
requireRole(['developer', 'marketing']);
requireSameOrigin();

$user   = currentUser();
$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)($_GET['id'] ?? 0);

// ── GET : liste ou détail ─────────────────────────────────────────────────────
if ($method === 'GET') {

    // Projects for a given client (used by finance modal dropdown)
    if (($_GET['action'] ?? '') === 'projects') {
        $clientId = (int)($_GET['client_id'] ?? 0);
        if ($clientId <= 0) { jsonResponse(['success' => false, 'error' => 'client_id requis'], 400); }
        $stmt = $pdo->prepare("SELECT id, nom AS titre FROM projects WHERE client_id = ? ORDER BY nom ASC");
        $stmt->execute([$clientId]);
        jsonResponse(['success' => true, 'projects' => $stmt->fetchAll()]);
    }

    if ($id > 0) {
        $stmt = $pdo->prepare("
            SELECT u.*,
                   (SELECT COUNT(*) FROM projects WHERE client_id = u.id) AS project_count,
                   (SELECT status FROM projects WHERE client_id = u.id ORDER BY created_at DESC LIMIT 1) AS last_project_status,
                   (SELECT nom FROM projects WHERE client_id = u.id ORDER BY created_at DESC LIMIT 1) AS last_project_name
            FROM users u
            WHERE u.id = ? AND u.role = 'client'
        ");
        $stmt->execute([$id]);
        $client = $stmt->fetch();

        if (!$client) {
            jsonResponse(['success' => false, 'message' => 'Client introuvable.'], 404);
        }

        // Ne pas exposer le hash du mot de passe
        unset($client['password_hash']);

        jsonResponse(['success' => true, 'client' => $client]);
    }

    // Liste de tous les clients
    $search = trim($_GET['search'] ?? '');
    $params = [];
    $where  = "u.role = 'client'";

    if ($search !== '') {
        $where   .= " AND (u.prenom LIKE ? OR u.nom LIKE ? OR u.email LIKE ? OR u.company LIKE ?)";
        $like     = '%' . $search . '%';
        $params   = [$like, $like, $like, $like];
    }

    $stmt = $pdo->prepare("
        SELECT
            u.id, u.prenom, u.nom, u.email, u.phone, u.company,
            u.is_active, u.created_at, u.last_login,
            (SELECT COUNT(*) FROM projects WHERE client_id = u.id) AS project_count,
            (SELECT status FROM projects WHERE client_id = u.id ORDER BY created_at DESC LIMIT 1) AS last_project_status
        FROM users u
        WHERE {$where}
        ORDER BY u.created_at DESC
    ");
    $stmt->execute($params);
    $clients = $stmt->fetchAll();

    jsonResponse(['success' => true, 'clients' => $clients]);
}

// ── POST : créer un client manuellement ──────────────────────────────────────
if ($method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $prenom = trim($body['prenom'] ?? '');
    $nom    = trim($body['nom']    ?? '');
    $email  = trim($body['email']  ?? '');

    if (empty($prenom) || empty($nom) || empty($email)) {
        jsonResponse(['success' => false, 'message' => 'prenom, nom et email sont requis.'], 400);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Adresse e-mail invalide.'], 400);
    }

    // Vérifier unicité email
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Cette adresse e-mail est déjà utilisée.'], 409);
    }

    $username  = generateUniqueUsername($prenom, $nom);
    $password  = generatePassword(12);
    $passHash  = hashPassword($password);
    $phone     = trim($body['phone']   ?? '');
    $company   = trim($body['company'] ?? '');

    $stmt = $pdo->prepare("
        INSERT INTO users (username, email, password_hash, role, prenom, nom, phone, company, is_active)
        VALUES (?, ?, ?, 'client', ?, ?, ?, ?, 1)
    ");
    $stmt->execute([$username, $email, $passHash, $prenom, $nom, $phone ?: null, $company ?: null]);
    $userId = (int)$pdo->lastInsertId();

    // Créer la conversation principale
    $convStmt = $pdo->prepare("INSERT INTO conversations (client_id, subject) VALUES (?, 'Discussion générale')");
    $convStmt->execute([$userId]);

    // Envoyer l'e-mail de bienvenue
    emailWelcomeClient($email, $prenom, $username, $password);

    jsonResponse(['success' => true, 'id' => $userId, 'username' => $username], 201);
}

// ── PUT : modifier un client ──────────────────────────────────────────────────
if ($method === 'PUT') {
    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'id requis.'], 400);
    }

    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $fields = [];
    $params = [];

    $editableFields = ['prenom', 'nom', 'phone', 'company'];
    foreach ($editableFields as $f) {
        if (array_key_exists($f, $body)) {
            $fields[] = "{$f} = ?";
            $params[] = trim($body[$f]) ?: null;
        }
    }

    // Vérifier unicité email si changement
    if (isset($body['email'])) {
        $newEmail = trim($body['email']);
        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(['success' => false, 'message' => 'Adresse e-mail invalide.'], 400);
        }
        $chkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $chkStmt->execute([$newEmail, $id]);
        if ($chkStmt->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Cette adresse e-mail est déjà utilisée.'], 409);
        }
        $fields[] = 'email = ?';
        $params[] = $newEmail;
    }

    if (array_key_exists('is_active', $body)) {
        $fields[] = 'is_active = ?';
        $params[] = (int)(bool)$body['is_active'];
    }

    if (empty($fields)) {
        jsonResponse(['success' => false, 'message' => 'Aucun champ à modifier.'], 400);
    }

    $params[] = $id;
    $stmt = $pdo->prepare("UPDATE users SET " . implode(', ', $fields) . " WHERE id = ? AND role = 'client'");
    $stmt->execute($params);

    jsonResponse(['success' => true]);
}

jsonResponse(['success' => false, 'message' => 'Méthode non supportée.'], 405);
