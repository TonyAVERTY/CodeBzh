<?php
/**
 * CodeBzh — Onboarding client (brief créatif)
 * Étape 2/2 après le changement de mot de passe forcé.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

requireLogin('/client/login');
if (!hasRole('client')) {
    header('Location: /client/login');
    exit;
}

$user  = currentUser();
$pdo   = db();
$error = '';

// Récupérer le projet lié au client
$projectStmt = $pdo->prepare("
    SELECT id, nom FROM projects
    WHERE client_id = ?
    ORDER BY created_at DESC
    LIMIT 1
");
$projectStmt->execute([$user['id']]);
$project = $projectStmt->fetch();

$noProject = !$project;

if (!$noProject && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = trim($_POST['csrf_token'] ?? '');

    if (!verifyCsrf($csrf)) {
        $error = 'Token de sécurité invalide. Veuillez recharger la page.';
    } else {
        $description      = trim($_POST['description']      ?? '');
        $targetAudience   = trim($_POST['target_audience']  ?? '');
        $competitors      = trim($_POST['competitors']      ?? '');
        $colorPreferences = trim($_POST['color_preferences'] ?? '');
        $referenceSites   = trim($_POST['reference_sites']  ?? '');
        $specificFeatures = trim($_POST['specific_features'] ?? '');

        try {
            $pdo->prepare("
                UPDATE projects
                SET
                    description       = ?,
                    target_audience   = ?,
                    competitors       = ?,
                    color_preferences = ?,
                    reference_sites   = ?,
                    specific_features = ?
                WHERE id = ? AND client_id = ?
            ")->execute([
                $description ?: null,
                $targetAudience ?: null,
                $competitors ?: null,
                $colorPreferences ?: null,
                $referenceSites ?: null,
                $specificFeatures ?: null,
                (int)$project['id'],
                (int)$user['id'],
            ]);

            $_SESSION['flash_success'] = 'Merci ! Votre brief a été transmis à l\'équipe CodeBzh.';
            header('Location: /client/dashboard');
            exit;
        } catch (Throwable $e) {
            error_log('client/onboarding.php POST: ' . $e->getMessage());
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
    <title>Votre brief créatif — Espace client CodeBzh</title>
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
            align-items: flex-start;
            justify-content: center;
            padding: 2rem 1.5rem 3rem;
            position: relative;
            overflow-x: hidden;
        }
        .orb {
            position: fixed;
            border-radius: 50%;
            filter: blur(80px);
            opacity: .35;
            pointer-events: none;
        }
        .orb-1 { width: 500px; height: 500px; background: #7c3aed; top: -200px; right: -150px; }
        .orb-2 { width: 350px; height: 350px; background: #e11d48; bottom: -100px; left: -100px; }
        .orb-3 { width: 250px; height: 250px; background: #f59e0b; top: 45%; left: 50%; transform: translate(-50%,-50%); opacity: .12; }

        .onboarding-card {
            background: rgba(19,16,42,.85);
            border: 1px solid rgba(124,58,237,0.2);
            border-radius: 20px;
            padding: 2.5rem;
            width: 100%;
            max-width: 640px;
            position: relative;
            z-index: 1;
            backdrop-filter: blur(16px);
            margin-top: 1rem;
        }

        /* Progress indicator */
        .progress-bar {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 2rem;
        }
        .progress-step {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            font-weight: 600;
        }
        .progress-step .dot {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 10px;
            font-weight: 700;
            flex-shrink: 0;
        }
        .progress-step.done .dot {
            background: #7c3aed;
            color: #fff;
        }
        .progress-step.active .dot {
            background: #7c3aed;
            color: #fff;
            box-shadow: 0 0 0 3px rgba(124,58,237,.3);
        }
        .progress-step.done .label { color: rgba(167,139,250,.6); }
        .progress-step.active .label { color: #c4b5fd; }
        .progress-connector {
            flex: 1;
            height: 1px;
            background: rgba(124,58,237,.25);
        }

        .logo-area { text-align: center; margin-bottom: 1.75rem; }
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

        .intro-block {
            background: rgba(124,58,237,.1);
            border: 1px solid rgba(124,58,237,.22);
            border-radius: 10px;
            padding: 14px 16px;
            font-size: 13px;
            color: #c4b5fd;
            line-height: 1.65;
            margin-bottom: 22px;
        }
        .intro-block strong { color: #a78bfa; }

        .form-group { margin-bottom: 20px; }
        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            color: #d1cfea;
            margin-bottom: 4px;
        }
        .form-hint {
            font-size: 12px;
            color: rgba(255,255,255,.35);
            margin-bottom: 7px;
            line-height: 1.5;
        }
        .form-textarea {
            width: 100%;
            padding: 11px 14px;
            background: rgba(11,9,23,.55);
            border: 1.5px solid rgba(124,58,237,0.22);
            border-radius: 10px;
            color: #f0eeff;
            font-family: inherit;
            font-size: 14px;
            outline: none;
            transition: border-color .15s;
            resize: vertical;
            min-height: 88px;
            line-height: 1.55;
        }
        .form-textarea::placeholder { color: rgba(255,255,255,.25); }
        .form-textarea:focus { border-color: #7c3aed; }

        .btn-submit {
            width: 100%;
            padding: 14px;
            background: #7c3aed;
            color: #fff;
            border: none;
            border-radius: 10px;
            font-family: inherit;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: background .15s;
            margin-top: 6px;
        }
        .btn-submit:hover { background: #6d28d9; }

        .btn-skip {
            display: block;
            text-align: center;
            margin-top: 14px;
            font-size: 13px;
            color: rgba(255,255,255,.35);
            text-decoration: none;
            transition: color .15s;
        }
        .btn-skip:hover { color: rgba(255,255,255,.55); }

        .error-msg {
            background: rgba(225,29,72,.15);
            border: 1px solid rgba(225,29,72,.3);
            color: #fda4af;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .no-project-block {
            text-align: center;
            padding: 1rem 0 .5rem;
        }
        .no-project-block .icon {
            font-size: 2.5rem;
            margin-bottom: 14px;
            opacity: .6;
        }
        .no-project-block p {
            font-size: 14px;
            color: rgba(255,255,255,.55);
            line-height: 1.6;
            margin-bottom: 22px;
        }

        .divider {
            border: none;
            border-top: 1px solid rgba(124,58,237,.15);
            margin: 22px 0;
        }
    </style>
</head>
<body>
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>

    <div class="onboarding-card">

        <div class="progress-bar">
            <div class="progress-step done">
                <div class="dot">&#10003;</div>
                <span class="label">Mot de passe</span>
            </div>
            <div class="progress-connector"></div>
            <div class="progress-step active">
                <div class="dot">2</div>
                <span class="label">Votre brief créatif</span>
            </div>
        </div>

        <div class="logo-area">
            <div class="logo-mark">CodeBzh</div>
            <h1>Votre brief créatif</h1>
            <p class="subtitle">Aidez-nous à construire votre projet</p>
        </div>

        <?php if ($error): ?>
            <div class="error-msg"><?= sanitize($error) ?></div>
        <?php endif; ?>

        <?php if ($noProject): ?>
            <div class="no-project-block">
                <div class="icon">&#128736;</div>
                <p>Votre espace est en cours de configuration.<br>Revenez bientôt — votre projet sera disponible ici très prochainement.</p>
                <a href="/client/dashboard" class="btn-submit" style="display:inline-block;text-decoration:none;padding:12px 28px;width:auto;font-size:14px;">
                    Accéder à mon espace
                </a>
            </div>

        <?php else: ?>
            <div class="intro-block">
                Bienvenue sur votre espace client ! Pour que notre équipe puisse démarrer votre projet dans les meilleures conditions, prenez 3 minutes pour nous partager quelques informations. <strong>Aucun champ n'est obligatoire</strong> — répondez uniquement à ce qui vous semble utile.
            </div>

            <form method="POST" action="/client/onboarding">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />

                <div class="form-group">
                    <label class="form-label" for="description">Votre activité</label>
                    <p class="form-hint">Décrivez votre activité en quelques lignes : ce que vous faites, votre zone d'intervention, ce qui vous différencie.</p>
                    <textarea
                        class="form-textarea"
                        id="description"
                        name="description"
                        placeholder="Ex : Je suis plombier chauffagiste à Rennes depuis 10 ans, spécialisé en dépannage et installation de chaudières..."
                    ></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label" for="target_audience">Vos clients cibles</label>
                    <p class="form-hint">Qui sont vos clients idéaux ? Particuliers, professionnels, entreprises, une région précise ?</p>
                    <textarea
                        class="form-textarea"
                        id="target_audience"
                        name="target_audience"
                        placeholder="Ex : Particuliers propriétaires en Ille-et-Vilaine, principalement 35-60 ans cherchant un artisan fiable..."
                    ></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label" for="competitors">Concurrents ou références</label>
                    <p class="form-hint">Avez-vous des concurrents directs ou des sites que vous trouvez bien faits dans votre secteur ?</p>
                    <textarea
                        class="form-textarea"
                        id="competitors"
                        name="competitors"
                        placeholder="Ex : société-martin.fr, dupont-plomberie.com — j'aime leur présentation claire et leurs tarifs affichés..."
                    ></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label" for="color_preferences">Couleurs et style</label>
                    <p class="form-hint">Avez-vous des préférences de couleurs, d'ambiance ou de style visuel ?</p>
                    <textarea
                        class="form-textarea"
                        id="color_preferences"
                        name="color_preferences"
                        placeholder="Ex : Bleu et blanc, style épuré et professionnel. Pas de noir, ça fait trop froid..."
                    ></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label" for="reference_sites">Sites inspirants</label>
                    <p class="form-hint">Des sites (tous secteurs confondus) qui vous plaisent, que vous aimeriez prendre comme inspiration ?</p>
                    <textarea
                        class="form-textarea"
                        id="reference_sites"
                        name="reference_sites"
                        placeholder="Ex : apple.com pour la clarté, leboncoin.fr pour la simplicité..."
                    ></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label" for="specific_features">Fonctionnalités souhaitées</label>
                    <p class="form-hint">Y a-t-il des fonctionnalités particulières que vous souhaitez sur votre site ?</p>
                    <textarea
                        class="form-textarea"
                        id="specific_features"
                        name="specific_features"
                        placeholder="Ex : Formulaire de devis en ligne, galerie photos, bouton d'appel visible sur mobile, FAQ..."
                    ></textarea>
                </div>

                <hr class="divider" />

                <button type="submit" class="btn-submit">Envoyer mon brief à l'équipe CodeBzh</button>
            </form>

            <a href="/client/dashboard" class="btn-skip">Passer cette étape pour l'instant</a>
        <?php endif; ?>
    </div>
</body>
</html>
