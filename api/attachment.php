<?php
/**
 * CodeBzh — Téléchargement d'une pièce jointe de messagerie
 * GET ?f=<stored_name>
 *
 * Les fichiers de uploads/attachments/ ne sont plus accessibles en direct :
 * ce script vérifie que l'utilisateur connecté a accès à la conversation.
 * - Admin  : toutes les conversations
 * - Client : uniquement la sienne
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireLogin();

$user   = currentUser();
$stored = (string)($_GET['f'] ?? '');

// Nom généré par generateUuid() + extension : rien d'autre n'est accepté
if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}(\.[a-z0-9]{1,5})?$/', $stored)) {
    http_response_code(400);
    exit;
}

$stmt = db()->prepare("
    SELECT a.original_name, a.stored_name, a.mime_type, c.client_id
    FROM attachments a
    INNER JOIN messages m      ON m.id = a.message_id
    INNER JOIN conversations c ON c.id = m.conversation_id
    WHERE a.stored_name = ?
    LIMIT 1
");
$stmt->execute([$stored]);
$att = $stmt->fetch();

if (!$att) {
    http_response_code(404);
    exit;
}

if (!isAdmin() && (int)$att['client_id'] !== (int)$user['id']) {
    http_response_code(403);
    exit;
}

$path = dirname(__DIR__) . '/uploads/attachments/' . $att['stored_name'];
if (!is_file($path)) {
    http_response_code(404);
    exit;
}

// Seules les images matricielles s'affichent dans la page ; tout le reste
// (SVG compris) est téléchargé, jamais rendu par le navigateur.
$inlineMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$inline      = in_array($att['mime_type'], $inlineMimes, true);

$fallbackName = preg_replace('/[^A-Za-z0-9._-]/', '_', $att['original_name']) ?: 'fichier';

header('Content-Type: ' . ($inline ? $att['mime_type'] : 'application/octet-stream'));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
    . '; filename="' . $fallbackName . '"; filename*=UTF-8\'\'' . rawurlencode($att['original_name']));
header('Content-Length: ' . (string)filesize($path));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, max-age=3600');
readfile($path);
exit;
