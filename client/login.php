<?php
/**
 * CodeBzh — Connexion espace client
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

// Déjà connecté en tant que client → rediriger
if (isLoggedIn() && hasRole('client')) {
    header('Location: /client/dashboard');
    exit;
}

$error        = '';
$flashSuccess = '';

if (isset($_SESSION['flash_success'])) {
    $flashSuccess = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = trim($_POST['password']   ?? '');
    $csrf       = trim($_POST['csrf_token'] ?? '');

    if (!verifyCsrf($csrf)) {
        $error = 'Token de sécurité invalide. Veuillez recharger la page.';
    } elseif (empty($identifier) || empty($password)) {
        $error = 'Veuillez remplir tous les champs.';
    } elseif (
        // 5 échecs par identifiant ou 30 par IP sur 15 min
        rateLimitExceeded('login:client:id:' . mb_strtolower($identifier), 5, 900)
        || rateLimitExceeded('login:client:ip:' . clientIp(), 30, 900)
    ) {
        $error = 'Trop de tentatives. Réessayez dans 15 minutes.';
    } else {
        try {
            $pdo  = db();
            $stmt = $pdo->prepare("
                SELECT id, username, email, password_hash, role, prenom, nom, company, avatar, is_active, must_change_password
                FROM users
                WHERE (email = ? OR username = ?) AND role = 'client'
                LIMIT 1
            ");
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();

            if ($user && verifyPassword($password, $user['password_hash'])) {
                if (!(bool)$user['is_active']) {
                    $error = 'Votre compte est désactivé. Contactez-nous.';
                } else {
                    rateLimitClear('login:client:id:' . mb_strtolower($identifier));
                    login((int)$user['id'], $user);
                    $_SESSION['must_change_password'] = (int)$user['must_change_password'];
                    // Le canvas onboarding sur le dashboard gère le changement de MDP et le brief
                    header('Location: /client/dashboard');
                    exit;
                }
            } else {
                // Délai + compteur pour limiter le brute-force
                rateLimitHit('login:client:id:' . mb_strtolower($identifier));
                rateLimitHit('login:client:ip:' . clientIp());
                sleep(1);
                $error = 'Identifiants incorrects.';
            }
        } catch (Throwable $e) {
            error_log('client/login.php: ' . $e->getMessage());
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
    <title>Espace client — CodeBzh</title>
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
        /* Orbs décoratifs comme le site vitrine */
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
        h1 { font-size: 1.5rem; font-weight: 700; color: #fff; margin-bottom: 4px; }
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

        .btn-login {
            width: 100%; padding: 13px;
            background: #7c3aed;
            color: #fff;
            border: none; border-radius: 10px;
            font-family: inherit; font-size: 15px; font-weight: 700;
            cursor: pointer;
            transition: background .15s;
            margin-top: 4px;
        }
        .btn-login:hover { background: #6d28d9; }

        .error-msg {
            background: rgba(225,29,72,.15);
            border: 1px solid rgba(225,29,72,.3);
            color: #fda4af;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            margin-bottom: 18px;
        }

        .success-msg {
            background: rgba(16,185,129,.12);
            border: 1px solid rgba(16,185,129,.3);
            color: #6ee7b7;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            margin-bottom: 18px;
            font-weight: 500;
        }

        .forgot {
            text-align: center;
            margin-top: 16px;
            font-size: 13px;
            color: rgba(255,255,255,0.4);
        }

        .btn-register {
            display: block;
            text-align: center;
            margin-top: 14px;
            padding: 11px;
            background: transparent;
            border: 1.5px solid rgba(124,58,237,0.3);
            border-radius: 10px;
            color: #a78bfa;
            font-family: inherit;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: border-color .15s, background .15s;
        }
        .btn-register:hover {
            border-color: #7c3aed;
            background: rgba(124,58,237,0.08);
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
            <h1>Espace client</h1>
            <p class="subtitle">Suivez votre projet en temps réel</p>
        </div>

        <?php if ($flashSuccess): ?>
            <div class="success-msg"><?= sanitize($flashSuccess) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="error-msg"><?= sanitize($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="/client/login">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />

            <div class="form-group">
                <label class="form-label" for="identifier">E-mail ou identifiant</label>
                <input
                    class="form-input"
                    type="text"
                    id="identifier"
                    name="identifier"
                    autocomplete="username"
                    placeholder="votre@email.fr ou identifiant"
                    required
                    value="<?= sanitize($_POST['identifier'] ?? '') ?>"
                />
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Mot de passe</label>
                <input
                    class="form-input"
                    type="password"
                    id="password"
                    name="password"
                    autocomplete="current-password"
                    placeholder="••••••••••••"
                    required
                />
            </div>

            <button type="submit" class="btn-login">Se connecter</button>
        </form>

        <a href="/#contact" class="btn-register">
            Pas encore de compte ? Contactez-nous
        </a>

        <p class="forgot"><a href="/client/forgot" style="color:#a78bfa;text-decoration:none;">Mot de passe oublié ?</a></p>

        <a href="/" class="back-link">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            Retour au site
        </a>
    </div>

    <canvas id="particles" style="position:fixed;inset:0;pointer-events:none;z-index:0;"></canvas>
    <script>
    (function(){
        const canvas = document.getElementById('particles');
        const ctx    = canvas.getContext('2d');
        let W, H, pts;
        const N = 70, LINK = 130, SPEED = 0.4;
        const COL = '124,58,237';

        function resize(){ W = canvas.width = innerWidth; H = canvas.height = innerHeight; }

        function rand(a,b){ return Math.random()*(b-a)+a; }

        function mkPt(){ return { x:rand(0,W), y:rand(0,H), vx:rand(-SPEED,SPEED), vy:rand(-SPEED,SPEED), r:rand(1.5,3) }; }

        function init(){ resize(); pts = Array.from({length:N}, mkPt); }

        function draw(){
            ctx.clearRect(0,0,W,H);
            /* Lignes de connexion */
            for(let i=0;i<N;i++){
                for(let j=i+1;j<N;j++){
                    const dx=pts[i].x-pts[j].x, dy=pts[i].y-pts[j].y;
                    const d=Math.sqrt(dx*dx+dy*dy);
                    if(d<LINK){
                        ctx.beginPath();
                        ctx.moveTo(pts[i].x,pts[i].y);
                        ctx.lineTo(pts[j].x,pts[j].y);
                        ctx.strokeStyle=`rgba(${COL},${(1-d/LINK)*0.25})`;
                        ctx.lineWidth=0.8;
                        ctx.stroke();
                    }
                }
            }
            /* Points */
            for(const p of pts){
                ctx.beginPath();
                ctx.arc(p.x,p.y,p.r,0,Math.PI*2);
                ctx.fillStyle=`rgba(${COL},0.55)`;
                ctx.fill();
                p.x+=p.vx; p.y+=p.vy;
                if(p.x<0||p.x>W) p.vx*=-1;
                if(p.y<0||p.y>H) p.vy*=-1;
            }
            requestAnimationFrame(draw);
        }

        window.addEventListener('resize', ()=>{ resize(); });
        init(); draw();
    })();
    </script>
</body>
</html>
