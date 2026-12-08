<?php
/**
 * CodeBzh — Réinitialisation de mot de passe via token (espace client)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

// Déjà connecté → rediriger
if (isLoggedIn() && hasRole('client')) {
    header('Location: /client/dashboard');
    exit;
}

$token = trim($_GET['token'] ?? '');
$error = '';

// Vérifier le token (GET et POST)
$tokenRow = null;

if (empty($token)) {
    $error = 'Lien invalide ou manquant.';
} else {
    try {
        $pdo  = db();
        $stmt = $pdo->prepare("
            SELECT prt.*, u.role
            FROM password_reset_tokens prt
            JOIN users u ON u.id = prt.user_id
            WHERE prt.token = ?
              AND prt.used_at IS NULL
              AND prt.expires_at > NOW()
              AND u.role = 'client'
              AND u.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$token]);
        $tokenRow = $stmt->fetch();

        if (!$tokenRow) {
            $error = 'Ce lien est invalide, expiré ou déjà utilisé.';
        }
    } catch (Throwable $e) {
        error_log('client/reset.php: ' . $e->getMessage());
        $error = 'Une erreur est survenue. Veuillez réessayer.';
    }
}

// Traitement du formulaire POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenRow) {
    $csrf        = trim($_POST['csrf_token']      ?? '');
    $newPassword = $_POST['new_password']          ?? '';
    $confirm     = $_POST['confirm_password']      ?? '';

    if (!verifyCsrf($csrf)) {
        $error = 'Token de sécurité invalide. Veuillez recharger la page.';
    } elseif (strlen($newPassword) < 8) {
        $error = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif ($newPassword !== $confirm) {
        $error = 'Les deux mots de passe ne correspondent pas.';
    } else {
        try {
            $pdo  = db();
            $hash = hashPassword($newPassword);

            // Mettre à jour le mot de passe
            $pdo->prepare("
                UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?
            ")->execute([$hash, $tokenRow['user_id']]);

            // Marquer le token comme utilisé
            $pdo->prepare("
                UPDATE password_reset_tokens SET used_at = NOW() WHERE token = ?
            ")->execute([$token]);

            $_SESSION['flash_success'] = 'Votre mot de passe a été réinitialisé. Vous pouvez maintenant vous connecter.';
            header('Location: /client/login');
            exit;
        } catch (Throwable $e) {
            error_log('client/reset.php POST: ' . $e->getMessage());
            $error = 'Une erreur est survenue lors de la mise à jour. Veuillez réessayer.';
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
    <title>Nouveau mot de passe — Espace client CodeBzh</title>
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
            max-width: 440px;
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
        .form-hint { font-size: 11px; color: rgba(255,255,255,0.35); margin-top: 4px; }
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
            <h1>Nouveau mot de passe</h1>
            <p class="subtitle">Espace client</p>
        </div>

        <?php if ($error && !$tokenRow): ?>
            <div class="error-msg"><?= sanitize($error) ?></div>
            <a href="/client/forgot" class="btn-submit" style="display:block;text-align:center;text-decoration:none;line-height:1;">
                Nouvelle demande de réinitialisation
            </a>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="error-msg"><?= sanitize($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="/client/reset?token=<?= urlencode($token) ?>">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />

                <div class="form-group">
                    <label class="form-label" for="new_password">Nouveau mot de passe</label>
                    <input
                        class="form-input"
                        type="password"
                        id="new_password"
                        name="new_password"
                        autocomplete="new-password"
                        placeholder="••••••••••••"
                        required
                    />
                    <p class="form-hint">8 caractères minimum.</p>
                </div>

                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirmer le mot de passe</label>
                    <input
                        class="form-input"
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        autocomplete="new-password"
                        placeholder="••••••••••••"
                        required
                    />
                </div>

                <button type="submit" class="btn-submit">Enregistrer le nouveau mot de passe</button>
            </form>
        <?php endif; ?>

        <a href="/client/login" class="back-link">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            Retour à la connexion
        </a>
    </div>
</body>
</html>
