<?php
/**
 * CodeBzh — Réinitialisation de mot de passe (espace client)
 * Génère un token et affiche le lien de reset pour transmission par l'agence.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/email.php';

// Déjà connecté → rediriger
if (isLoggedIn() && hasRole('client')) {
    header('Location: /client/dashboard');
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
        rateLimitExceeded('forgot:client:email:' . mb_strtolower($email), 3, 3600)
        || rateLimitExceeded('forgot:client:ip:' . clientIp(), 10, 3600)
    ) {
        // Même réponse que le cas normal (anti-énumération), mais aucun e-mail envoyé
        $success = true;
    } else {
        rateLimitHit('forgot:client:email:' . mb_strtolower($email));
        rateLimitHit('forgot:client:ip:' . clientIp());
        try {
            $pdo  = db();
            $stmt = $pdo->prepare("
                SELECT id, prenom, nom FROM users
                WHERE email = ? AND role = 'client' AND is_active = 1
                LIMIT 1
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user) {
                // Invalider les anciens tokens non utilisés pour cet utilisateur
                $pdo->prepare("
                    DELETE FROM password_reset_tokens
                    WHERE user_id = ? AND used_at IS NULL
                ")->execute([$user['id']]);

                // Générer un token sécurisé de 64 caractères hex
                $token     = generateToken(32); // 32 bytes → 64 hex chars
                $expiresAt = date('Y-m-d H:i:s', time() + 3600); // expire dans 1h

                $pdo->prepare("
                    INSERT INTO password_reset_tokens (user_id, token, expires_at)
                    VALUES (?, ?, ?)
                ")->execute([$user['id'], $token, $expiresAt]);

                // ── Construire l'URL avec APP_URL (jamais localhost) ──────────
                $appUrl    = rtrim($_ENV['APP_URL'] ?? 'https://codebzh.fr', '/');
                $resetUrl  = $appUrl . '/client/reset?token=' . urlencode($token);

                // ── Envoyer l'e-mail au client ────────────────────────────────
                emailResetPassword($email, $user['prenom'], $resetUrl);
            }

            // On affiche toujours "succès" pour ne pas révéler si l'adresse existe (anti-énumération)
            $success = true;

        } catch (Throwable $e) {
            error_log('client/forgot.php: ' . $e->getMessage());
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
    <title>Mot de passe oublié — Espace client CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
            background: #0b0917;
            color: #f5f4fb;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            position: relative;
            overflow: hidden;
        }
        .orb {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: .35;
            pointer-events: none;
        }
        .orb-1 { width: 500px; height: 500px; background: #7c3aed; top: -200px; right: -150px; }
        .orb-2 { width: 350px; height: 350px; background: #e11d48; bottom: -100px; left: -100px; }
        .orb-3 { width: 250px; height: 250px; background: #f59e0b; top: 50%; left: 50%; transform: translate(-50%,-50%); opacity: .15; }

        .login-card {
            background: rgba(19,16,42,.85);
            border: 1px solid rgba(124,58,237,0.2);
            border-radius: 20px;
            padding: 2.5rem;
            width: 100%;
            max-width: 480px;
            position: relative;
            z-index: 1;
            backdrop-filter: blur(16px);
        }
        .logo-area { text-align: center; margin-bottom: 2rem; }
        .logo-mark {
            display: inline-block;
            background: #7c3aed;
            color: #fff;
            font-weight: 800;
            font-size: 18px;
            padding: 6px 14px;
            border-radius: 8px;
            margin-bottom: 12px;
        }
        h1 { font-size: 1.4rem; font-weight: 700; color: #fff; margin-bottom: 4px; }
        .subtitle { font-size: 14px; color: #a78bfa; }

        .form-group { margin-bottom: 18px; }
        .form-label { display: block; font-size: 13px; font-weight: 600; color: #d1cfea; margin-bottom: 6px; }
        .form-input {
            width: 100%; padding: 11px 14px;
            background: rgba(11,9,23,.6);
            border: 1.5px solid rgba(124,58,237,0.25);
            border-radius: 10px;
            color: #fff;
            font-family: inherit; font-size: 15px;
            outline: none;
            transition: border-color .15s;
        }
        .form-input::placeholder { color: rgba(255,255,255,0.3); }
        .form-input:focus { border-color: #7c3aed; }

        .btn-submit {
            width: 100%; padding: 13px;
            background: #7c3aed;
            color: #fff;
            border: none; border-radius: 10px;
            font-family: inherit; font-size: 15px; font-weight: 700;
            cursor: pointer;
            transition: background .15s;
            margin-top: 4px;
        }
        .btn-submit:hover { background: #6d28d9; }

        .error-msg {
            background: rgba(225,29,72,.15);
            border: 1px solid rgba(225,29,72,.3);
            color: #fda4af;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            margin-bottom: 18px;
        }

        .info-block {
            background: rgba(124,58,237,.12);
            border: 1px solid rgba(124,58,237,.3);
            border-radius: 10px;
            padding: 14px 16px;
            font-size: 13px;
            color: #c4b5fd;
            line-height: 1.6;
            margin-bottom: 20px;
        }
        .info-block strong { color: #a78bfa; }

        .success-notice {
            text-align: center;
            font-size: 14px;
            color: #6ee7b7;
            margin-bottom: 18px;
            font-weight: 600;
        }

        .back-link {
            display: flex; align-items: center; justify-content: center; gap: 6px;
            margin-top: 20px;
            font-size: 13px; color: rgba(255,255,255,0.4);
            text-decoration: none;
            transition: color .15s;
        }
        .back-link:hover { color: #a78bfa; }
        .back-link svg { width: 14px; height: 14px; }
    </style>
</head>
<body>
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>

    <div class="login-card">
        <div class="logo-area">
            <div class="logo-mark">CodeBzh</div>
            <h1>Mot de passe oublié</h1>
            <p class="subtitle">Espace client</p>
        </div>

        <?php if ($error): ?>
            <div class="error-msg"><?= sanitize($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="info-block" style="border-color:rgba(16,185,129,.4);background:rgba(16,185,129,.08);">
                <strong style="color:#6ee7b7;display:block;margin-bottom:6px;">E-mail envoyé ✓</strong>
                Si cette adresse est associée à un compte, vous allez recevoir un e-mail avec un bouton pour réinitialiser votre mot de passe.<br><br>
                <strong>Pensez à vérifier vos spams.</strong> Le lien expire dans <strong>1 heure</strong>.
            </div>

            <a href="/client/login" class="btn-submit" style="display:block;text-align:center;text-decoration:none;line-height:1;">
                Retour à la connexion
            </a>
        <?php else: ?>
            <div class="info-block">
                Saisissez l'adresse e-mail associée à votre compte. Vous recevrez immédiatement un e-mail avec un bouton pour choisir un nouveau mot de passe.
            </div>

            <form method="POST" action="/client/forgot">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />

                <div class="form-group">
                    <label class="form-label" for="email">Adresse e-mail</label>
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

                <button type="submit" class="btn-submit">Envoyer la demande</button>
            </form>
        <?php endif; ?>

        <a href="/client/login" class="back-link">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            Retour à la connexion
        </a>
    </div>
</body>
</html>
