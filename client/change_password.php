<?php
/**
 * CodeBzh — Changement de mot de passe forcé (première connexion client)
 * Affiché uniquement si must_change_password = 1 en session.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

// Doit être connecté en tant que client
requireLogin('/client/login');
if (!hasRole('client')) {
    header('Location: /client/login');
    exit;
}

// Si le flag n'est pas actif, pas besoin d'être ici
if (empty($_SESSION['must_change_password'])) {
    header('Location: /client/dashboard');
    exit;
}

$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf        = trim($_POST['csrf_token']   ?? '');
    $newPassword = $_POST['new_password']       ?? '';
    $confirm     = $_POST['confirm_password']   ?? '';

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
            $userId = (int)$_SESSION['user_id'];

            $pdo->prepare("
                UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?
            ")->execute([$hash, $userId]);

            // Mettre à jour la session
            refreshPasswordFingerprint($hash);
            $_SESSION['must_change_password'] = 0;

            header('Location: /client/onboarding');
            exit;
        } catch (Throwable $e) {
            error_log('client/change_password.php: ' . $e->getMessage());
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
    <title>Définir votre mot de passe — Espace client CodeBzh</title>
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

        .notice-block {
            background: rgba(124,58,237,.12);
            border: 1px solid rgba(124,58,237,.3);
            border-radius: 10px;
            padding: 12px 16px;
            font-size: 13px;
            color: #c4b5fd;
            line-height: 1.6;
            margin-bottom: 20px;
        }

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

        .logout-link {
            display: block;
            text-align: center;
            margin-top: 16px;
            font-size: 12px;
            color: rgba(255,255,255,0.3);
            text-decoration: none;
            transition: color .15s;
        }
        .logout-link:hover { color: rgba(255,255,255,0.5); }
    </style>
</head>
<body>
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>

    <div class="login-card">
        <div class="logo-area">
            <div class="logo-mark">CodeBzh</div>
            <h1>Définir votre mot de passe</h1>
            <p class="subtitle">Première connexion</p>
        </div>

        <?php if ($error): ?>
            <div class="error-msg"><?= sanitize($error) ?></div>
        <?php endif; ?>

        <div class="notice-block">
            Bienvenue ! Pour des raisons de sécurité, vous devez définir un mot de passe personnel avant d'accéder à votre espace.
        </div>

        <form method="POST" action="/client/change_password">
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

            <button type="submit" class="btn-submit">Enregistrer et accéder à mon espace</button>
        </form>

        <a href="/client/logout" class="logout-link">Se déconnecter</a>
    </div>
</body>
</html>
