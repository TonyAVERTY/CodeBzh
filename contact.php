<?php
/**
 * CodeBzh — Traitement du formulaire de contact
 * Crée automatiquement un compte client et envoie les identifiants par e-mail.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/email.php';

// Uniquement les requêtes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    jsonResponse(['success' => false, 'message' => 'Méthode non autorisée.'], 405);
}

// Vérification CSRF
$csrfToken = trim($_POST['csrf_token'] ?? '');
if (!verifyCsrf($csrfToken)) {
    jsonResponse(['success' => false, 'message' => 'Token de sécurité invalide. Veuillez recharger la page.'], 403);
}

// Anti-spam honeypot : un champ caché vide que les bots remplissent souvent
if (!empty($_POST['website'])) {
    jsonResponse(['success' => true, 'message' => 'Votre message a bien été envoyé.']);
}

// Récupération et validation des champs
$nom        = trim($_POST['nom']         ?? '');
$email      = trim($_POST['email']       ?? '');
$telephone  = trim($_POST['telephone']   ?? '');
$typeProjet = trim($_POST['type_projet'] ?? '');
$message    = trim($_POST['message']     ?? '');

$errors = [];

if (empty($nom) || mb_strlen($nom) < 2) {
    $errors[] = 'Votre nom est requis (minimum 2 caractères).';
}
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Adresse e-mail invalide.';
}
if (empty($message) || mb_strlen($message) < 10) {
    $errors[] = 'Votre message doit contenir au moins 10 caractères.';
}
if (mb_strlen($nom) > 200 || mb_strlen($email) > 255 || mb_strlen($message) > 5000) {
    $errors[] = 'Un ou plusieurs champs dépassent la longueur autorisée.';
}

if (!empty($errors)) {
    jsonResponse(['success' => false, 'message' => implode(' ', $errors)], 422);
}

// reCAPTCHA v3 : actif dès que RECAPTCHA_SECRET est renseigné dans le .env
if (RECAPTCHA_SECRET !== '' && !verifyRecaptcha(trim($_POST['recaptcha_token'] ?? ''), 'contact')) {
    jsonResponse(['success' => false, 'message' => 'La vérification anti-spam a échoué. Rechargez la page et réessayez, ou écrivez-nous directement.'], 403);
}

// Anti-spam : chaque envoi crée un compte et déclenche des e-mails.
// 5 envois par IP et par heure, 3 par adresse e-mail et par jour.
if (
    rateLimitExceeded('contact:ip:' . clientIp(), 5, 3600)
    || rateLimitExceeded('contact:email:' . mb_strtolower($email), 3, 86400)
) {
    jsonResponse(['success' => false, 'message' => 'Trop de demandes envoyées. Réessayez plus tard ou écrivez-nous directement.'], 429);
}
rateLimitHit('contact:ip:' . clientIp());
rateLimitHit('contact:email:' . mb_strtolower($email));

// Traitement en base de données
try {
    $pdo = db();
    $pdo->beginTransaction();

    // 1. Enregistrer la soumission de contact
    $stmt = $pdo->prepare("
        INSERT INTO contact_submissions (nom, email, telephone, type_projet, message)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$nom, $email, $telephone, $typeProjet, $message]);
    $submissionId = (int)$pdo->lastInsertId();

    // 2. Vérifier si un compte client existe déjà avec cet e-mail
    $stmt = $pdo->prepare("SELECT id, prenom, nom, username, is_active FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $existingUser = $stmt->fetch();

    $userId          = null;
    $isNewUser       = false;
    $generatedPass   = null;
    $clientPrenom    = '';
    $clientUsername  = '';

    if ($existingUser) {
        $userId         = (int)$existingUser['id'];
        $clientPrenom   = $existingUser['prenom'];
        $clientUsername = $existingUser['username'];
    } else {
        // Nouveau client : créer le compte automatiquement
        $parts        = explode(' ', $nom, 2);
        $clientPrenom = $parts[0];
        $clientNom    = $parts[1] ?? $parts[0];

        $clientUsername = generateUniqueUsername($clientPrenom, $clientNom);
        $generatedPass  = generatePassword(12);
        $passwordHash   = hashPassword($generatedPass);

        $stmt = $pdo->prepare("
            INSERT INTO users (username, email, password_hash, role, prenom, nom, phone, is_active, must_change_password)
            VALUES (?, ?, ?, 'client', ?, ?, ?, 1, 1)
        ");
        $stmt->execute([$clientUsername, $email, $passwordHash, $clientPrenom, $clientNom, $telephone]);
        $userId    = (int)$pdo->lastInsertId();
        $isNewUser = true;
    }

    // 3. Lier la soumission au compte utilisateur
    $stmt = $pdo->prepare("UPDATE contact_submissions SET user_id = ? WHERE id = ?");
    $stmt->execute([$userId, $submissionId]);

    // 4. Injecter le message dans la conversation du client
    $stmt = $pdo->prepare("SELECT id FROM conversations WHERE client_id = ? ORDER BY created_at ASC LIMIT 1");
    $stmt->execute([$userId]);
    $conv = $stmt->fetch();

    if ($conv) {
        $convId = (int)$conv['id'];
    } else {
        $stmt = $pdo->prepare("INSERT INTO conversations (client_id, subject) VALUES (?, 'Discussion générale')");
        $stmt->execute([$userId]);
        $convId = (int)$pdo->lastInsertId();
    }

    $stmt = $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, content) VALUES (?, ?, ?)");
    $stmt->execute([$convId, $userId, $message]);

    // 5. Créer une notification pour tous les admins
    $stmt = $pdo->prepare("SELECT id FROM users WHERE role IN ('developer', 'marketing') AND is_active = 1");
    $stmt->execute();
    $admins = $stmt->fetchAll();

    foreach ($admins as $admin) {
        $notifStmt = $pdo->prepare("
            INSERT INTO notifications (user_id, type, title, content, link)
            VALUES (?, 'new_contact', ?, ?, ?)
        ");
        $notifStmt->execute([
            $admin['id'],
            'Nouveau contact de ' . $nom,
            mb_substr($message, 0, 150),
            '/admin/client-detail?id=' . $userId,
        ]);
    }

    $pdo->commit();

    // Envoi des e-mails (hors transaction)
    $welcomeEmailSent = false;
    if ($isNewUser && $generatedPass !== null) {
        $welcomeEmailSent = emailWelcomeClient($email, $clientPrenom, $clientUsername, $generatedPass);
    }

    emailNotifContact($nom, $email, $telephone ?: '', $typeProjet ?: '', $message);

    // Le message de confirmation mentionne les identifiants UNIQUEMENT si le mail a bien été envoyé
    if ($isNewUser) {
        $confirmMsg = $welcomeEmailSent
            ? "Votre message a bien été envoyé. Vos identifiants de connexion ont été envoyés à <strong>{$email}</strong>. Pensez à vérifier vos spams."
            : "Votre message a bien été envoyé. Nous vous contacterons très prochainement.";
    } else {
        $confirmMsg = 'Votre message a bien été envoyé. Nous vous répondrons dans les meilleurs délais.';
    }

    jsonResponse(['success' => true, 'message' => $confirmMsg]);

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('contact.php error: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Une erreur est survenue. Veuillez réessayer ou nous contacter directement.'], 500);
}
