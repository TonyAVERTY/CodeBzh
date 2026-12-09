<?php
/**
 * CodeBzh — API Typing Indicators
 * POST {"conversation_id":X}          → signale que l'utilisateur connecté est en train d'écrire
 * GET  ?conversation_id=X&user_id=Y   → retourne si l'utilisateur Y tape en ce moment dans la conv X
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSameOrigin();

$user   = currentUser();
$userId = $user['id'];
$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

/**
 * Vérifie que l'utilisateur courant est participant de la conversation.
 */
function canAccessTypingConversation(int $convId, int $userId, string $role): bool
{
    if (in_array($role, ['developer', 'marketing'], true)) {
        return true;
    }
    $stmt = db()->prepare("SELECT id FROM conversations WHERE id = ? AND client_id = ?");
    $stmt->execute([$convId, $userId]);
    return (bool)$stmt->fetch();
}

// ── POST : signaler que l'utilisateur est en train d'écrire ──────────────────
if ($method === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $convId = (int)($body['conversation_id'] ?? 0);

    if ($convId <= 0) {
        jsonResponse(['success' => false, 'message' => 'conversation_id requis.'], 400);
    }

    if (!canAccessTypingConversation($convId, $userId, $user['role'])) {
        jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
    }

    // Insérer ou mettre à jour l'indicateur de frappe
    $stmt = $pdo->prepare("
        INSERT INTO typing_indicators (conversation_id, user_id, updated_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE updated_at = NOW()
    ");
    $stmt->execute([$convId, $userId]);

    jsonResponse(['success' => true]);
}

// ── GET : vérifier si un utilisateur est en train d'écrire ───────────────────
if ($method === 'GET') {
    $convId      = (int)($_GET['conversation_id'] ?? 0);
    $watchUserId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

    if ($convId <= 0) {
        jsonResponse(['success' => false, 'message' => 'conversation_id requis.'], 400);
    }

    if (!canAccessTypingConversation($convId, $userId, $user['role'])) {
        jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
    }

    if ($watchUserId !== null && $watchUserId > 0) {
        // Mode ciblé : surveiller un utilisateur précis
        $stmt = $pdo->prepare("
            SELECT updated_at
            FROM typing_indicators
            WHERE conversation_id = ? AND user_id = ?
              AND updated_at >= DATE_SUB(NOW(), INTERVAL 5 SECOND)
        ");
        $stmt->execute([$convId, $watchUserId]);
        $row = $stmt->fetch();

        jsonResponse([
            'success' => true,
            'typing'  => (bool)$row,
        ]);
    } else {
        // Mode générique : quelqu'un d'autre que moi tape dans cette conversation
        $stmt = $pdo->prepare("
            SELECT u.prenom
            FROM typing_indicators ti
            INNER JOIN users u ON u.id = ti.user_id
            WHERE ti.conversation_id = ? AND ti.user_id != ?
              AND ti.updated_at >= DATE_SUB(NOW(), INTERVAL 5 SECOND)
            LIMIT 1
        ");
        $stmt->execute([$convId, $userId]);
        $row = $stmt->fetch();

        jsonResponse([
            'success' => true,
            'typing'  => (bool)$row,
            'name'    => $row ? ($row['prenom'] ?? '') : '',
        ]);
    }
}

jsonResponse(['success' => false, 'message' => 'Méthode non supportée.'], 405);
