<?php
/**
 * CodeBzh — API Pièces jointes de projet
 *
 * GET  ?project_id=X            → liste les fichiers d'un projet
 * GET  ?action=download&id=X    → télécharge un fichier (contrôle accès)
 * POST multipart : file + project_id + label + csrf_token → upload
 * POST : action=delete + id + csrf_token → suppression
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireLogin();
requireSameOrigin();

$user    = currentUser();
$pdo     = db();
$method  = $_SERVER['REQUEST_METHOD'];
$isAdmin = in_array($user['role'], ['developer', 'marketing'], true);

// ─── GET ─────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';

    // ── Téléchargement ────────────────────────────────────────────────────────
    if ($action === 'download') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); exit; }

        $stmt = $pdo->prepare("
            SELECT pa.*, p.client_id
            FROM project_attachments pa
            INNER JOIN projects p ON pa.project_id = p.id
            WHERE pa.id = ?
        ");
        $stmt->execute([$id]);
        $att = $stmt->fetch();

        if (!$att) { http_response_code(404); exit; }

        // Contrôle d'accès : admin ou propriétaire du projet
        if (!$isAdmin && (int)$att['client_id'] !== (int)$user['id']) {
            http_response_code(403); exit;
        }

        $uploadDir = dirname(__DIR__) . '/uploads/project_files/';
        $filePath  = $uploadDir . $att['stored_name'];

        if (!file_exists($filePath)) { http_response_code(404); exit; }

        // Protection path traversal
        $realPath = realpath($filePath);
        $realDir  = realpath($uploadDir);
        if (!$realPath || !$realDir || !str_starts_with($realPath, $realDir)) {
            http_response_code(403); exit;
        }

        header('Content-Type: ' . $att['mime_type']);
        header('Content-Disposition: attachment; filename="' . rawurlencode($att['original_name']) . '"');
        header('Content-Length: ' . $att['file_size']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private');
        readfile($filePath);
        exit;
    }

    // ── Liste ─────────────────────────────────────────────────────────────────
    header('Content-Type: application/json; charset=utf-8');

    $projectId = (int)($_GET['project_id'] ?? 0);
    if ($projectId <= 0) {
        jsonResponse(['success' => false, 'message' => 'project_id requis.'], 400);
    }

    if (!$isAdmin) {
        $chk = $pdo->prepare("SELECT id FROM projects WHERE id = ? AND client_id = ?");
        $chk->execute([$projectId, $user['id']]);
        if (!$chk->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
        }
    }

    try {
        $stmt = $pdo->prepare("
            SELECT pa.id, pa.original_name, pa.stored_name, pa.mime_type, pa.file_size, pa.label,
                   pa.created_at, pa.uploaded_by,
                   u.prenom, u.nom, u.role AS uploader_role
            FROM project_attachments pa
            INNER JOIN users u ON pa.uploaded_by = u.id
            WHERE pa.project_id = ?
            ORDER BY pa.created_at DESC
        ");
        $stmt->execute([$projectId]);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('project_attachments GET: ' . $e->getMessage());
        jsonResponse(['success' => true, 'attachments' => []]); // table absente → liste vide
    }

    jsonResponse(['success' => true, 'attachments' => array_values($rows)]);
}

// ─── POST ─────────────────────────────────────────────────────────────────────
if ($method === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        jsonResponse(['success' => false, 'message' => 'Token CSRF invalide.'], 403);
    }

    $action = $_POST['action'] ?? 'upload';

    // ── Mise à jour du label ──────────────────────────────────────────────────
    if ($action === 'update_label') {
        $id            = (int)($_POST['id'] ?? 0);
        $allowedLabels = ['charte', 'logo', 'maquette', 'autre'];
        $label         = $_POST['label'] ?? '';

        if ($id <= 0) {
            jsonResponse(['success' => false, 'message' => 'id requis.'], 400);
        }
        if (!in_array($label, $allowedLabels, true)) {
            jsonResponse(['success' => false, 'message' => 'Label invalide.'], 400);
        }

        $stmt = $pdo->prepare("
            SELECT pa.*, p.client_id
            FROM project_attachments pa
            INNER JOIN projects p ON pa.project_id = p.id
            WHERE pa.id = ?
        ");
        $stmt->execute([$id]);
        $att = $stmt->fetch();

        if (!$att) {
            jsonResponse(['success' => false, 'message' => 'Fichier introuvable.'], 404);
        }
        if (!$isAdmin && (int)$att['client_id'] !== (int)$user['id']) {
            jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
        }

        $pdo->prepare("UPDATE project_attachments SET label = ? WHERE id = ?")->execute([$label, $id]);
        jsonResponse(['success' => true]);
    }

    // ── Suppression ───────────────────────────────────────────────────────────
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            jsonResponse(['success' => false, 'message' => 'id requis.'], 400);
        }

        $stmt = $pdo->prepare("
            SELECT pa.*, p.client_id
            FROM project_attachments pa
            INNER JOIN projects p ON pa.project_id = p.id
            WHERE pa.id = ?
        ");
        $stmt->execute([$id]);
        $att = $stmt->fetch();

        if (!$att) {
            jsonResponse(['success' => false, 'message' => 'Fichier introuvable.'], 404);
        }

        // Contrôle d'accès
        if (!$isAdmin) {
            if ((int)$att['client_id'] !== (int)$user['id'] || (int)$att['uploaded_by'] !== (int)$user['id']) {
                jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
            }
        }

        $filePath = dirname(__DIR__) . '/uploads/project_files/' . $att['stored_name'];
        if (file_exists($filePath)) {
            @unlink($filePath);
        }

        $pdo->prepare("DELETE FROM project_attachments WHERE id = ?")->execute([$id]);
        jsonResponse(['success' => true]);
    }

    // ── Upload ────────────────────────────────────────────────────────────────
    $projectId = (int)($_POST['project_id'] ?? 0);
    if ($projectId <= 0) {
        jsonResponse(['success' => false, 'message' => 'project_id requis.'], 400);
    }

    // Contrôle d'accès
    if (!$isAdmin) {
        $chk = $pdo->prepare("SELECT id FROM projects WHERE id = ? AND client_id = ?");
        $chk->execute([$projectId, $user['id']]);
        if (!$chk->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Accès non autorisé.'], 403);
        }
    } else {
        // L'admin vérifie juste que le projet existe
        $chk = $pdo->prepare("SELECT id FROM projects WHERE id = ?");
        $chk->execute([$projectId]);
        if (!$chk->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Projet introuvable.'], 404);
        }
    }

    if (empty($_FILES['file'])) {
        jsonResponse(['success' => false, 'message' => 'Aucun fichier reçu.'], 400);
    }

    $file = $_FILES['file'];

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
        jsonResponse(['success' => false, 'message' => $uploadErrors[$file['error']] ?? 'Erreur d\'upload inconnue.'], 400);
    }

    if ($file['size'] > 20 * 1024 * 1024) {
        jsonResponse(['success' => false, 'message' => 'Le fichier dépasse la taille maximale de 20 Mo.'], 400);
    }

    $finfo        = new finfo(FILEINFO_MIME_TYPE);
    $realMime     = $finfo->file($file['tmp_name']);
    $originalName = basename($file['name']);
    $ext          = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!isAllowedFileType($realMime, $ext)) {
        jsonResponse(['success' => false, 'message' => 'Type de fichier non autorisé (' . htmlspecialchars($ext) . ').'], 400);
    }

    $storedName = generateUuid() . ($ext ? '.' . $ext : '');
    $uploadDir  = dirname(__DIR__) . '/uploads/project_files/';
    $storedPath = $uploadDir . $storedName;

    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0750, true)) {
            jsonResponse(['success' => false, 'message' => 'Impossible de créer le dossier de stockage.'], 500);
        }
    }

    if (!move_uploaded_file($file['tmp_name'], $storedPath)) {
        error_log('project_attachments.php: move_uploaded_file failed for ' . $originalName);
        jsonResponse(['success' => false, 'message' => 'Erreur lors du stockage du fichier.'], 500);
    }

    // Protection path traversal
    $realStoredPath = realpath($storedPath);
    $realUploadDir  = realpath($uploadDir);
    if (!$realStoredPath || !$realUploadDir || !str_starts_with($realStoredPath, $realUploadDir)) {
        @unlink($storedPath);
        jsonResponse(['success' => false, 'message' => 'Chemin de fichier invalide.'], 400);
    }

    $allowedLabels = ['charte', 'logo', 'maquette', 'autre'];
    $label = in_array($_POST['label'] ?? '', $allowedLabels, true) ? $_POST['label'] : 'autre';

    try {
        $stmt = $pdo->prepare("
            INSERT INTO project_attachments
                (project_id, uploaded_by, original_name, stored_name, mime_type, file_size, label)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$projectId, $user['id'], $originalName, $storedName, $realMime, $file['size'], $label]);
        $newId = (int)$pdo->lastInsertId();

        jsonResponse([
            'success'    => true,
            'attachment' => [
                'id'            => $newId,
                'original_name' => $originalName,
                'mime_type'     => $realMime,
                'file_size'     => $file['size'],
                'label'         => $label,
                'created_at'    => date('Y-m-d H:i:s'),
                'uploaded_by'   => $user['id'],
                'prenom'        => $user['prenom'],
                'nom'           => $user['nom'],
                'uploader_role' => $user['role'],
            ],
        ]);
    } catch (Throwable $e) {
        @unlink($storedPath);
        error_log('project_attachments.php DB error: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Erreur lors de l\'enregistrement du fichier.'], 500);
    }
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Méthode non autorisée.']);
