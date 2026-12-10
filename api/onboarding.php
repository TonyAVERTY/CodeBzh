<?php
/**
 * CodeBzh — API Onboarding (première connexion)
 * Action : change_password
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
}

$csrf = trim($_POST['csrf_token'] ?? '');
if (!verifyCsrf($csrf)) {
    jsonResponse(['success' => false, 'message' => 'Token de sécurité invalide.'], 403);
}

$action = trim($_POST['action'] ?? '');
$user   = currentUser();

if ($action === 'change_password') {
    $newPassword = $_POST['new_password']     ?? '';
    $confirm     = $_POST['confirm_password'] ?? '';

    if (strlen($newPassword) < 8) {
        jsonResponse(['success' => false, 'message' => 'Le mot de passe doit contenir au moins 8 caractères.']);
    }
    if ($newPassword !== $confirm) {
        jsonResponse(['success' => false, 'message' => 'Les deux mots de passe ne correspondent pas.']);
    }

    try {
        $hash = hashPassword($newPassword);
        db()->prepare("UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?")
            ->execute([$hash, (int)$user['id']]);
        refreshPasswordFingerprint($hash);

        $_SESSION['must_change_password'] = 0;
        $_SESSION['show_brief']           = 1;

        jsonResponse(['success' => true]);
    } catch (Throwable $e) {
        error_log('api/onboarding change_password: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Erreur serveur. Veuillez réessayer.'], 500);
    }
}

if ($action === 'skip_brief') {
    unset($_SESSION['show_brief']);
    jsonResponse(['success' => true]);
}

jsonResponse(['success' => false, 'message' => 'Action inconnue.'], 400);
