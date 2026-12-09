<?php
/**
 * CodeBzh — API Messagerie
 * GET  : récupère les messages depuis une date donnée
 * POST : envoie un nouveau message
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/email.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSameOrigin();

$user   = currentUser();
$userId = $user['id'];
$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

/**
 * Vérifie que l'utilisateur courant a accès à une conversation donnée.
 * - Client : uniquement sa propre conversation
 * - Admin  : toutes les conversations
 */
function canAccessConversation(int $convId, int $userId, string $role): bool
{
    if (in_array($role, ['developer', 'marketing'], true)) {
        return true;
    }

    $stmt = db()->prepare("SELECT id FROM conversations WHERE id = ? AND client_id = ?");
    $stmt->execute([$convId, $userId]);
    return (bool)$stmt->fetch();
}

// ── GET : récupérer les messages ──────────────────────────────────────────────
if ($method === 'GET') {
    $convId = (int)($_GET['conversation_id'] ?? 0);
    $since  = $_GET['since'] ?? '2000-01-01 00:00:00';

    if ($convId <= 0) {
        jsonResponse(['success' => false, 'message' => 'conversation_id requis.'], 400);
    }

    if (!canAccessConversation($convId, $userId, $user['role'])) {
        jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
    }

    // Valider le format de la date
    try {
        $sinceDate = new DateTimeImmutable($since);
        $sinceFormatted = $sinceDate->format('Y-m-d H:i:s');
    } catch (Throwable) {
        $sinceFormatted = '2000-01-01 00:00:00';
    }

    // Récupérer les messages avec infos expéditeur
    $stmt = $pdo->prepare("
        SELECT
            m.id,
            m.conversation_id,
            m.content,
            m.created_at,
            u.id     AS sender_id,
            u.prenom AS sender_prenom,
            u.nom    AS sender_nom,
            u.role   AS sender_role,
            u.avatar AS sender_avatar
        FROM messages m
        INNER JOIN users u ON m.sender_id = u.id
        WHERE m.conversation_id = ?
          AND m.created_at > ?
        ORDER BY m.created_at ASC
        LIMIT 100
    ");
    $stmt->execute([$convId, $sinceFormatted]);
    $rows = $stmt->fetchAll();

    if (empty($rows)) {
        jsonResponse(['success' => true, 'messages' => []]);
    }

    // Récupérer en une seule requête les IDs de messages lus par d'autres que l'expéditeur
    $msgIds      = array_map(fn($r) => (int)$r['id'], $rows);
    $placeholders = implode(',', array_fill(0, count($msgIds), '?'));

    // Messages lus par au moins une autre personne que l'utilisateur courant
    $readByOtherStmt = $pdo->prepare("
        SELECT DISTINCT mr.message_id
        FROM message_reads mr
        INNER JOIN messages m ON m.id = mr.message_id
        WHERE mr.message_id IN ({$placeholders})
          AND mr.user_id != m.sender_id
    ");
    $readByOtherStmt->execute($msgIds);
    $readByOtherIds = array_flip(array_column($readByOtherStmt->fetchAll(), 'message_id'));

    // Récupérer les pièces jointes pour ces messages
    $attStmt = $pdo->prepare("
        SELECT id, message_id, original_name, stored_name, mime_type, file_size
        FROM attachments
        WHERE message_id IN ({$placeholders})
    ");
    $attStmt->execute($msgIds);
    $attachmentsMap = [];
    foreach ($attStmt->fetchAll() as $att) {
        $attachmentsMap[$att['message_id']][] = $att;
    }

    $messages = [];
    foreach ($rows as $row) {
        $msgId = (int)$row['id'];

        $messages[] = [
            'id'         => $msgId,
            'content'    => $row['content'],
            'created_at' => $row['created_at'],
            'is_read'    => isset($readByOtherIds[$msgId]),
            'sender'     => [
                'id'     => (int)$row['sender_id'],
                'prenom' => $row['sender_prenom'],
                'nom'    => $row['sender_nom'],
                'role'   => $row['sender_role'],
                'avatar' => $row['sender_avatar'],
            ],
            'attachments' => $attachmentsMap[$msgId] ?? [],
        ];

        // Marquer le message comme lu par l'utilisateur courant
        $readStmt = $pdo->prepare("
            INSERT IGNORE INTO message_reads (message_id, user_id) VALUES (?, ?)
        ");
        $readStmt->execute([$msgId, $userId]);
    }

    jsonResponse(['success' => true, 'messages' => $messages]);
}

// ── POST : envoyer un message ─────────────────────────────────────────────────
if ($method === 'POST') {
    $body    = json_decode(file_get_contents('php://input'), true) ?? [];
    $convId  = (int)($body['conversation_id'] ?? 0);
    $content = trim($body['content'] ?? '');

    if ($convId <= 0) {
        jsonResponse(['success' => false, 'message' => 'conversation_id requis.'], 400);
    }
    if (empty($content)) {
        jsonResponse(['success' => false, 'message' => 'Le message ne peut pas être vide.'], 400);
    }
    if (mb_strlen($content) > 10000) {
        jsonResponse(['success' => false, 'message' => 'Message trop long (max 10 000 caractères).'], 400);
    }

    if (!canAccessConversation($convId, $userId, $user['role'])) {
        jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
    }

    // Insérer le message
    $stmt = $pdo->prepare("
        INSERT INTO messages (conversation_id, sender_id, content) VALUES (?, ?, ?)
    ");
    $stmt->execute([$convId, $userId, $content]);
    $messageId = (int)$pdo->lastInsertId();

    // Récupérer les infos du message créé
    $stmt = $pdo->prepare("
        SELECT m.*, u.prenom AS sender_prenom, u.nom AS sender_nom,
               u.role AS sender_role, u.avatar AS sender_avatar
        FROM messages m
        INNER JOIN users u ON m.sender_id = u.id
        WHERE m.id = ?
    ");
    $stmt->execute([$messageId]);
    $newMsg = $stmt->fetch();

    // Identifier les destinataires de la notification
    $convStmt = $pdo->prepare("SELECT client_id FROM conversations WHERE id = ?");
    $convStmt->execute([$convId]);
    $conv = $convStmt->fetch();

    $senderName = $user['prenom'] . ' ' . $user['nom'];

    if (in_array($user['role'], ['developer', 'marketing'], true)) {
        // Admin envoie → notifier le client
        $clientId = (int)($conv['client_id'] ?? 0);
        if ($clientId > 0) {
            $notifStmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, content, link)
                VALUES (?, 'new_message', ?, ?, '/client/messages')
            ");
            $notifStmt->execute([
                $clientId,
                "Nouveau message de {$senderName}",
                mb_substr($content, 0, 100),
            ]);

            // E-mail si le client existe
            $clientStmt = $pdo->prepare("SELECT email, prenom FROM users WHERE id = ?");
            $clientStmt->execute([$clientId]);
            $client = $clientStmt->fetch();
            if ($client) {
                emailNotifNewMessage($client['email'], $client['prenom'], $senderName, $content);
            }
        }
    } else {
        // Client envoie → notifier tous les admins
        $adminStmt = $pdo->prepare("SELECT id FROM users WHERE role IN ('developer', 'marketing') AND is_active = 1");
        $adminStmt->execute();
        $admins = $adminStmt->fetchAll();

        foreach ($admins as $admin) {
            $notifStmt = $pdo->prepare("
                INSERT INTO notifications (user_id, type, title, content, link)
                VALUES (?, 'new_message', ?, ?, '/admin/messages?conv={$convId}')
            ");
            $notifStmt->execute([
                $admin['id'],
                "Message de {$senderName}",
                mb_substr($content, 0, 100),
            ]);
        }
    }

    // Marquer comme lu par l'expéditeur
    $readStmt = $pdo->prepare("INSERT IGNORE INTO message_reads (message_id, user_id) VALUES (?, ?)");
    $readStmt->execute([$messageId, $userId]);

    jsonResponse([
        'success' => true,
        'message' => [
            'id'         => $messageId,
            'content'    => $newMsg['content'],
            'created_at' => $newMsg['created_at'],
            'is_read'    => false, // Pas encore lu par le destinataire au moment de l'envoi
            'sender'     => [
                'id'     => $userId,
                'prenom' => $newMsg['sender_prenom'],
                'nom'    => $newMsg['sender_nom'],
                'role'   => $newMsg['sender_role'],
                'avatar' => $newMsg['sender_avatar'],
            ],
            'attachments' => [],
        ],
    ]);
}

jsonResponse(['success' => false, 'message' => 'Méthode non supportée.'], 405);
