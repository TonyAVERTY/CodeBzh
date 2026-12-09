<?php
/**
 * CodeBzh — API Upload de pièces jointes
 * POST multipart/form-data : file + conversation_id + message_id (optionnel)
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
$convId = (int)($_POST['conversation_id'] ?? 0);

if ($convId <= 0) {
    jsonResponse(['success' => false, 'message' => 'conversation_id requis.'], 400);
}

// Vérifier l'accès à la conversation
if (!in_array($user['role'], ['developer', 'marketing'], true)) {
    $stmt = $pdo->prepare("SELECT id FROM conversations WHERE id = ? AND client_id = ?");
    $stmt->execute([$convId, $user['id']]);
    if (!$stmt->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
    }
}

if (empty($_FILES['file'])) {
    jsonResponse(['success' => false, 'message' => 'Aucun fichier reçu.'], 400);
}

$file = $_FILES['file'];

// Vérifier les erreurs d'upload PHP
if ($file['error'] !== UPLOAD_ERR_OK) {
    $uploadErrors = [
        UPLOAD_ERR_INI_SIZE   => 'Le fichier dépasse la taille maximale autorisée par le serveur.',
        UPLOAD_ERR_FORM_SIZE  => 'Le fichier dépasse la taille maximale du formulaire.',
        UPLOAD_ERR_PARTIAL    => 'Le fichier n\'a été que partiellement transféré.',
        UPLOAD_ERR_NO_FILE    => 'Aucun fichier envoyé.',
        UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant.',
        UPLOAD_ERR_CANT_WRITE => 'Impossible d\'écrire le fichier sur le disque.',
        UPLOAD_ERR_EXTENSION  => 'Upload bloqué par une extension PHP.',
    ];
    $msg = $uploadErrors[$file['error']] ?? 'Erreur d\'upload inconnue.';
    jsonResponse(['success' => false, 'message' => $msg], 400);
}

// Taille max : 20 MB
$maxSize = 20 * 1024 * 1024;
if ($file['size'] > $maxSize) {
    jsonResponse(['success' => false, 'message' => 'Le fichier dépasse la taille maximale de 20 Mo.'], 400);
}

// Vérifier le MIME réel via finfo (pas celui déclaré par le navigateur)
$finfo    = new finfo(FILEINFO_MIME_TYPE);
$realMime = $finfo->file($file['tmp_name']);

// Récupérer l'extension depuis le nom original
$originalName = basename($file['name']);
$ext          = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

if (!isAllowedFileType($realMime, $ext)) {
    jsonResponse(['success' => false, 'message' => 'Type de fichier non autorisé.'], 400);
}

// Générer un nom de stockage unique (UUID + extension)
$storedName  = generateUuid() . ($ext ? '.' . $ext : '');
$uploadDir   = dirname(__DIR__) . '/uploads/attachments/';
$storedPath  = $uploadDir . $storedName;

// Vérifier que le dossier existe
if (!is_dir($uploadDir)) {
    if (!mkdir($uploadDir, 0750, true)) {
        jsonResponse(['success' => false, 'message' => 'Impossible de créer le dossier de stockage.'], 500);
    }
}

// Déplacer le fichier
if (!move_uploaded_file($file['tmp_name'], $storedPath)) {
    error_log('upload.php: move_uploaded_file failed for ' . $originalName);
    jsonResponse(['success' => false, 'message' => 'Erreur lors du stockage du fichier.'], 500);
}

// Vérification supplémentaire : le chemin de destination ne contient pas de traversal
$realStoredPath = realpath($storedPath);
$realUploadDir  = realpath($uploadDir);
if (!$realStoredPath || !str_starts_with($realStoredPath, $realUploadDir)) {
    @unlink($storedPath);
    jsonResponse(['success' => false, 'message' => 'Chemin de fichier invalide.'], 400);
}

// Enregistrer en base de données
try {
    $messageId = (int)($_POST['message_id'] ?? 0);

    // Un message existant doit appartenir à cette conversation ET à l'expéditeur,
    // sinon on pourrait glisser un fichier dans la conversation de quelqu'un d'autre.
    if ($messageId > 0) {
        $msgChk = $pdo->prepare("SELECT id FROM messages WHERE id = ? AND conversation_id = ? AND sender_id = ?");
        $msgChk->execute([$messageId, $convId, $user['id']]);
        if (!$msgChk->fetch()) {
            @unlink($storedPath);
            jsonResponse(['success' => false, 'message' => 'Message invalide.'], 403);
        }
    }

    // Si pas de message_id fourni, créer un message "fichier" dans la conversation
    if ($messageId <= 0) {
        $stmt = $pdo->prepare("
            INSERT INTO messages (conversation_id, sender_id, content) VALUES (?, ?, '[fichier joint]')
        ");
        $stmt->execute([$convId, $user['id']]);
        $messageId = (int)$pdo->lastInsertId();

        // Marquer comme lu par l'expéditeur
        $readStmt = $pdo->prepare("INSERT IGNORE INTO message_reads (message_id, user_id) VALUES (?, ?)");
        $readStmt->execute([$messageId, $user['id']]);
    }

    $stmt = $pdo->prepare("
        INSERT INTO attachments (message_id, original_name, stored_name, mime_type, file_size)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$messageId, $originalName, $storedName, $realMime, $file['size']]);
    $attachmentId = (int)$pdo->lastInsertId();

    jsonResponse([
        'success'    => true,
        'message_id' => $messageId,
        'attachment' => [
            'id'            => $attachmentId,
            'original_name' => $originalName,
            'stored_name'   => $storedName,
            'mime_type'     => $realMime,
            'file_size'     => $file['size'],
        ],
    ]);

} catch (Throwable $e) {
    @unlink($storedPath);
    error_log('upload.php DB error: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Erreur lors de l\'enregistrement du fichier.'], 500);
}
