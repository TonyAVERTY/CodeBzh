<?php
/**
 * CodeBzh — API Marquer messages lus
 * POST : marque un ou plusieurs messages comme lus
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSameOrigin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
}

$user   = currentUser();
$pdo    = db();
$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$convId = (int)($body['conversation_id'] ?? 0);

if ($convId <= 0) {
    jsonResponse(['success' => false, 'message' => 'conversation_id requis.'], 400);
}

// Vérifier l'accès
if (!in_array($user['role'], ['developer', 'marketing'], true)) {
    $stmt = $pdo->prepare("SELECT id FROM conversations WHERE id = ? AND client_id = ?");
    $stmt->execute([$convId, $user['id']]);
    if (!$stmt->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
    }
}

// Marquer tous les messages de cette conversation comme lus
$stmt = $pdo->prepare("
    INSERT IGNORE INTO message_reads (message_id, user_id)
    SELECT m.id, ?
    FROM messages m
    WHERE m.conversation_id = ?
");
$stmt->execute([$user['id'], $convId]);
$marked = $stmt->rowCount();

// Marquer aussi les notifications de type new_message comme lues
$pdo->prepare("
    UPDATE notifications SET is_read = 1
    WHERE user_id = ? AND type = 'new_message' AND is_read = 0
")->execute([$user['id']]);

jsonResponse(['success' => true, 'marked' => $marked]);
