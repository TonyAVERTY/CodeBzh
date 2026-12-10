<?php
/**
 * CodeBzh — API : retourne un token CSRF pour le formulaire de contact public
 * Accessible sans authentification.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Autoriser les requêtes depuis la même origine uniquement
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$appUrl = rtrim(APP_URL, '/');
if ($origin && $origin !== $appUrl) {
    http_response_code(403);
    echo json_encode(['success' => false]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false]);
    exit;
}

$token = csrfToken(); // initialise la session et génère le token

echo json_encode([
    'success'          => true,
    'token'            => $token,
    'recaptchaSiteKey' => RECAPTCHA_SECRET !== '' ? RECAPTCHA_SITE_KEY : '',
]);
