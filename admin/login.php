<?php
/**
 * CodeBzh — Connexion administration
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

if (isLoggedIn() && isAdmin()) {
    header('Location: /admin/dashboard');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password   = trim($_POST['password']   ?? '');
    $csrf       = trim($_POST['csrf_token'] ?? '');

    if (!verifyCsrf($csrf)) {
        $error = 'Token de sécurité invalide.';
    } elseif (empty($identifier) || empty($password)) {
        $error = 'Veuillez remplir tous les champs.';
    } elseif (
        // 5 échecs par identifiant ou 30 par IP sur 15 min
        rateLimitExceeded('login:admin:id:' . mb_strtolower($identifier), 5, 900)
        || rateLimitExceeded('login:admin:ip:' . clientIp(), 30, 900)
    ) {
        $error = 'Trop de tentatives. Réessayez dans 15 minutes.';
    } else {
        try {
            $pdo  = db();
            $stmt = $pdo->prepare("
                SELECT id, username, email, password_hash, role, prenom, nom, company, avatar, is_active
                FROM users
                WHERE (email = ? OR username = ?) AND role IN ('developer', 'marketing')
                LIMIT 1
            ");
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch();

            if ($user && verifyPassword($password, $user['password_hash'])) {
                if (!(bool)$user['is_active']) {
                    $error = 'Ce compte est désactivé.';
                } else {
                    rateLimitClear('login:admin:id:' . mb_strtolower($identifier));
                    login((int)$user['id'], $user);
                    header('Location: /admin/dashboard');
                    exit;
                }
            } else {
                rateLimitHit('login:admin:id:' . mb_strtolower($identifier));
                rateLimitHit('login:admin:ip:' . clientIp());
                sleep(1);
                $error = 'Identifiants incorrects.';
            }
        } catch (Throwable $e) {
            error_log('admin/login.php: ' . $e->getMessage());
            $error = 'Une erreur est survenue.';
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
    <title>Administration — CodeBzh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background: #0b0917; color: #f5f4fb; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; position: relative; overflow: hidden; }
        .orb { position: absolute; border-radius: 50%; filter: blur(80px); opacity: .3; pointer-events: none; }
        .orb-1 { width: 450px; height: 450px; background: #7c3aed; top: -180px; right: -120px; }
        .orb-2 { width: 300px; height: 300px; background: #f59e0b; bottom: -80px; left: -80px; }
        .card { background: rgba(19,16,42,.9); border: 1px solid rgba(124,58,237,.2); border-radius: 20px; padding: 2.5rem; width: 100%; max-width: 420px; position: relative; z-index: 1; backdrop-filter: blur(16px); }
        .logo-area { text-align: center; margin-bottom: 2rem; }
        .logo-mark { display: inline-block; background: #7c3aed; color: #fff; font-weight: 800; font-size: 18px; padding: 6px 14px; border-radius: 8px; margin-bottom: 12px; }
        .admin-badge { display: inline-block; font-size: 11px; font-weight: 600; color: rgba(245,158,11,.9); background: rgba(245,158,11,.1); padding: 3px 10px; border-radius: 4px; margin-bottom: 10px; border: 1px solid rgba(245,158,11,.2); }
        h1 { font-size: 1.4rem; font-weight: 700; color: #fff; margin-bottom: 4px; }
        .subtitle { font-size: 13px; color: rgba(167,139,250,.7); }
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-size: 12px; font-weight: 600; color: #d1cfea; margin-bottom: 5px; }
        .form-input { width: 100%; padding: 10px 13px; background: rgba(11,9,23,.6); border: 1.5px solid rgba(124,58,237,.2); border-radius: 8px; color: #fff; font-family: inherit; font-size: 14px; outline: none; transition: border-color .15s; }
        .form-input::placeholder { color: rgba(255,255,255,.3); }
        .form-input:focus { border-color: #7c3aed; }
        .btn-login { width: 100%; padding: 12px; background: #7c3aed; color: #fff; border: none; border-radius: 8px; font-family: inherit; font-size: 14px; font-weight: 700; cursor: pointer; transition: background .15s; margin-top: 4px; }
        .btn-login:hover { background: #6d28d9; }
        .error-msg { background: rgba(225,29,72,.15); border: 1px solid rgba(225,29,72,.3); color: #fda4af; border-radius: 7px; padding: 9px 13px; font-size: 13px; margin-bottom: 16px; }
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
            <h1>Connexion</h1>
            <p class="subtitle">Accès réservé à l'équipe CodeBzh</p>
        </div>
        <?php if ($error): ?>
            <div class="error-msg"><?= sanitize($error) ?></div>
        <?php endif; ?>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>" />
            <div class="form-group">
                <label class="form-label" for="identifier">E-mail ou identifiant</label>
                <input class="form-input" type="text" id="identifier" name="identifier" autocomplete="username" required value="<?= sanitize($_POST['identifier'] ?? '') ?>" />
            </div>
            <div class="form-group">
                <label class="form-label" for="password">Mot de passe</label>
                <input class="form-input" type="password" id="password" name="password" autocomplete="current-password" required />
            </div>
            <button type="submit" class="btn-login">Se connecter</button>
        </form>
        <p style="text-align:center;margin-top:14px;font-size:12px;"><a href="/admin/forgot" style="color:rgba(167,139,250,.6);text-decoration:none;">Mot de passe oublié ?</a></p>
        <a href="/client/login" class="back-link">
            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            Espace client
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
        init();
        draw();
    })();
    </script>
</body>
</html>
