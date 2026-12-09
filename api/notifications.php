<?php
/**
 * CodeBzh — API Notifications
 * GET : retourne les notifications non lues de l'utilisateur connecté
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
requireLogin();
requireSameOrigin();

$user = currentUser();
$pdo  = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare("
        SELECT id, type, title, content, link, is_read, created_at
        FROM notifications
        WHERE user_id = ? AND is_read = 0
        ORDER BY created_at DESC
        LIMIT 20
    ");
    $stmt->execute([$user['id']]);
    $notifications = $stmt->fetchAll();

    // Compter le total non lu
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $countStmt->execute([$user['id']]);
    $unreadCount = (int)$countStmt->fetchColumn();

    jsonResponse([
        'success'      => true,
        'notifications' => $notifications,
        'unread_count' => $unreadCount,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $body['action'] ?? '';

    if ($action === 'mark_all_read') {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        jsonResponse(['success' => true]);
    }

    if ($action === 'mark_read' && isset($body['id'])) {
        $notifId = (int)$body['id'];
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
        $stmt->execute([$notifId, $user['id']]);
        jsonResponse(['success' => true]);
    }
}

jsonResponse(['success' => false, 'message' => 'Méthode non supportée.'], 405);
