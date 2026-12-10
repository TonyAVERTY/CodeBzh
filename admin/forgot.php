<?php
/**
 * CodeBzh — Mot de passe oublié (espace admin)
 * Envoie le lien de réinitialisation par e-mail.
 * Réservé aux rôles developer et marketing.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/email.php';

// Déjà connecté admin → rediriger
if (isLoggedIn() && isAdmin()) {
    header('Location: /admin/dashboard');
    exit;
}

$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $csrf  = trim($_POST['csrf_token'] ?? '');

    if (!verifyCsrf($csrf)) {
        $error = 'Token de sécurité invalide. Veuillez recharger la page.';
    } elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Veuillez saisir une adresse e-mail valide.';
    } elseif (
        // 3 demandes par adresse ou 10 par IP et par heure
        rateLimitExceeded('forgot:admin:email:' . mb_strtolower($email), 3, 3600)
        || rateLimitExceeded('forgot:admin:ip:' . clientIp(), 10, 3600)
    ) {
        // Même réponse que le cas normal (anti-énumération), mais aucun e-mail envoyé
        $success = true;
    } else {
        rateLimitHit('forgot:admin:email:' . mb_strtolower($email));
        rateLimitHit('forgot:admin:ip:' . clientIp());
        try {
            $pdo  = db();
            $stmt = $pdo->prepare("
                SELECT id, prenom, nom FROM users
                WHERE email = ? AND role IN ('developer', 'marketing') AND is_active = 1
                LIMIT 1
            ");
            $stmt->execute([$email]);
            $adminUser = $stmt->fetch();

            if ($adminUser) {
                // Invalider les anciens tokens non utilisés pour cet utilisateur
                $pdo->prepare("
                    DELETE FROM password_reset_tokens
                    WHERE user_id = ? AND used_at IS NULL
                ")->execute([$adminUser['id']]);

                $token     = generateToken(32);
                $expiresAt = date('Y-m-d H:i:s', time() + 3600);

                $pdo->prepare("
                    INSERT INTO password_reset_tokens (user_id, token, expires_at)
                    VALUES (?, ?, ?)
                ")->execute([$adminUser['id'], $token, $expiresAt]);

                // URL construite depuis APP_URL, jamais depuis l'en-tête Host
                // (contrôlé par le client → empoisonnement du lien de reset)
                $appUrl    = rtrim($_ENV['APP_URL'] ?? 'https://codebzh.fr', '/');
                $resetLink = $appUrl . '/admin/reset?token=' . urlencode($token);

                // Envoyer le lien par e-mail — jamais affiché à l'écran
                $sent = emailResetPasswordAdmin($email, $adminUser['prenom'], $resetLink);

                if (!$sent) {
                    // Échec d'envoi : on log mais on ne révèle rien côté client
                    error_log("admin/forgot.php: échec envoi email reset vers {$email}");
                }
            }

            // Toujours afficher succès, même si l'adresse n'existe pas
            // (protection contre l'énumération d'e-mails)
            $success = true;

        } catch (Throwable $e) {
            error_log('admin/forgot.php: ' . $e->getMessage());
            $error = 'Une erreur est survenue. Veuillez réessayer.';
        }
    }
}

$csrfToken = csrfToken();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Mot de passe oublié — Administration CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background: #0b0917; color: #f5f4fb; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; position: relative; overflow: hidden; }
        .orb { position: absolute; border-radius: 50%; filter: blur(80px); opacity: .3; pointer-events: none; }
        .orb-1 { width: 450px; height: 450px; background: #7c3aed; top: -180px; right: -120px; }
        .orb-2 { width: 300px; height: 300px; background: #f59e0b; bottom: -80px; left: -80px; }
        .card { background: rgba(19,16,42,.9); border: 1px solid rgba(124,58,237,.2); border-radius: 20px; padding: 2.5rem; width: 100%; max-width: 440px; position: relative; z-index: 1; backdrop-filter: blur(16px); }
        .logo-area { text-align: center; margin-bottom: 2rem; }
        .logo-mark { display: inline-block; background: #7c3aed; color: #fff; font-weight: 800; font-size: 18px; padding: 6px 14px; border-radius: 8px; margin-bottom: 12px; }
        .admin-badge { display: inline-block; font-size: 11px; font-weight: 600; color: rgba(245,158,11,.9); background: rgba(245,158,11,.1); padding: 3px 10px; border-radius: 4px; margin-bottom: 10px; border: 1px solid rgba(245,158,11,.2); }
        h1 { font-size: 1.35rem; font-weight: 700; color: #fff; margin-bottom: 4px; }
        .subtitle { font-size: 13px; color: rgba(167,139,250,.7); }
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-size: 12px; font-weight: 600; color: #d1cfea; margin-bottom: 5px; }
        .form-input { width: 100%; padding: 10px 13px; background: rgba(11,9,23,.6); border: 1.5px solid rgba(124,58,237,.2); border-radius: 8px; color: #fff; font-family: inherit; font-size: 14px; outline: none; transition: border-color .15s; }
        .form-input::placeholder { color: rgba(255,255,255,.3); }
        .form-input:focus { border-color: #7c3aed; }
        .btn-submit { width: 100%; padding: 12px; background: #7c3aed; color: #fff; border: none; border-radius: 8px; font-family: inherit; font-size: 14px; font-weight: 700; cursor: pointer; transition: background .15s; margin-top: 4px; }
        .btn-submit:hover { background: #6d28d9; }
        .error-msg { background: rgba(225,29,72,.15); border: 1px solid rgba(225,29,72,.3); color: #fda4af; border-radius: 7px; padding: 9px 13px; font-size: 13px; margin-bottom: 16px; }
        .info-block { background: rgba(124,58,237,.1); border: 1px solid rgba(124,58,237,.25); border-radius: 8px; padding: 12px 14px; font-size: 12px; color: #c4b5fd; line-height: 1.6; margin-bottom: 16px; }
        .success-block { text-align: center; padding: 12px 0; }
        .success-icon { width: 56px; height: 56px; background: rgba(16,185,129,.12); border: 1.5px solid rgba(16,185,129,.3); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; }
        .success-block h2 { font-size: 1.1rem; font-weight: 700; color: #fff; margin-bottom: 8px; }
        .success-block p { font-size: 13px; color: rgba(167,243,208,.75); line-height: 1.6; margin-bottom: 6px; }
        .back-link { display: flex; align-items: center; justify-content: center; gap: 5px; margin-top: 18px; font-size: 12px; color: rgba(255,255,255,.35); text-decoration: none; transition: color .15s; }
        .back-link:hover { color: #a78bfa; }
    </style>
</head>
<body>
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>

    <div class="card">
        <div class="logo-area">
            <div class="logo-mark">CodeBzh</div>
            <div class="admin-badge">Espace administrateur</div>
            <h1>Mot de passe oublié</h1>
            <p class="subtitle">Réinitialisation de compte admin</p>
        </div>

        <?php if ($error): ?>
            <div class="error-msg"><?= sanitize($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="success-block">
                <div class="success-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="#6ee7b7"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                </div>
                <h2>E-mail envoyé</h2>
                <p>Si cette adresse correspond à un compte administrateur actif, vous allez recevoir un e-mail avec un lien de réinitialisation.</p>
                <p style="font-size:12px;color:rgba(167,243,208,.45);margin-top:10px;">Le lien expire dans 1 heure. Vérifiez aussi vos spams.</p>
            </div>

            <a href="/admin/login" class="btn-submit" style="display:block;text-align:center;text-decoration:none;line-height:1;margin-top:20px;">
                Retour à la connexion
            </a>
        <?php else: ?>
            <div class="info-block">
                Saisissez votre adresse e-mail administrateur. Vous recevrez un lien pour choisir un nouveau mot de passe.
            </div>

            <form method="POST" action="/admin/forgot">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />

                <div class="form-group">
                    <label class="form-label" for="email">E-mail administrateur</label>
                    <input
                        class="form-input"
                        type="email"
                        id="email"
                        name="email"
                        autocomplete="email"
                        placeholder="votre@email.fr"
                        required
                        value="<?= sanitize($_POST['email'] ?? '') ?>"
                    />
                </div>

                <button type="submit" class="btn-submit">Envoyer le lien de réinitialisation</button>
            </form>
        <?php endif; ?>

        <a href="/admin/login" class="back-link">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            Retour à la connexion
        </a>
    </div>
</body>
</html>
