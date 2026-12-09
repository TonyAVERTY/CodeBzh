<?php
/**
 * CodeBzh — API Comptage messages non lus
 * GET ?conversation_id=X  → retourne le nombre de messages non lus pour l'utilisateur connecté
 *                            dans la conversation spécifiée, ainsi que les IDs lus par l'interlocuteur.
 *
 * La logique correcte : messages envoyés par l'autre partie, dont l'ID
 * n'est PAS dans message_reads pour l'utilisateur courant.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSameOrigin();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
}

$user   = currentUser();
$userId = $user['id'];
$pdo    = db();
$convId = (int)($_GET['conversation_id'] ?? 0);
$isAdmin = in_array($user['role'], ['developer', 'marketing'], true);

// ── Mode sans conversation_id : total non lus pour l'utilisateur ─────────────
if ($convId <= 0) {
    if ($isAdmin) {
        // Admin : messages de clients non lus par cet admin
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS unread_count
            FROM messages m
            INNER JOIN conversations c ON m.conversation_id = c.id
            LEFT JOIN message_reads mr ON m.id = mr.message_id AND mr.user_id = ?
            WHERE m.sender_id NOT IN (SELECT id FROM users WHERE role IN ('developer','marketing'))
              AND mr.message_id IS NULL
        ");
        $stmt->execute([$userId]);
    } else {
        // Client : messages d'admins non lus par ce client
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS unread_count
            FROM messages m
            INNER JOIN conversations c ON m.conversation_id = c.id
            LEFT JOIN message_reads mr ON m.id = mr.message_id AND mr.user_id = ?
            WHERE c.client_id = ?
              AND m.sender_id != ?
              AND mr.message_id IS NULL
        ");
        $stmt->execute([$userId, $userId, $userId]);
    }
    $unreadCount = (int)$stmt->fetchColumn();
    jsonResponse(['success' => true, 'unread_count' => $unreadCount, 'read_by_other' => []]);
}

// ── Mode avec conversation_id ─────────────────────────────────────────────────
// Vérifier l'accès
if (!$isAdmin) {
    $stmt = $pdo->prepare("SELECT id FROM conversations WHERE id = ? AND client_id = ?");
    $stmt->execute([$convId, $userId]);
    if (!$stmt->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
    }
}

// Compter les messages non lus : envoyés par l'autre partie et pas encore dans message_reads
$stmt = $pdo->prepare("
    SELECT COUNT(*) AS unread_count
    FROM messages m
    LEFT JOIN message_reads mr ON m.id = mr.message_id AND mr.user_id = ?
    WHERE m.conversation_id = ?
      AND m.sender_id != ?
      AND mr.message_id IS NULL
");
$stmt->execute([$userId, $convId, $userId]);
$unreadCount = (int)$stmt->fetchColumn();

// Récupérer les IDs des messages envoyés par l'utilisateur courant
// qui ont été lus par au moins une autre personne (pour les read receipts côté expéditeur)
$readStmt = $pdo->prepare("
    SELECT DISTINCT m.id AS message_id
    FROM messages m
    INNER JOIN message_reads mr ON m.id = mr.message_id
    WHERE m.conversation_id = ?
      AND m.sender_id = ?
      AND mr.user_id != ?
");
$readStmt->execute([$convId, $userId, $userId]);
$readByOther = array_column($readStmt->fetchAll(), 'message_id');

jsonResponse([
    'success'       => true,
    'unread_count'  => $unreadCount,
    'read_by_other' => $readByOther,
]);
