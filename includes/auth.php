<?php
/**
 * CodeBzh — Authentification et gestion des sessions
 */

declare(strict_types=1);

// Démarrer la session si elle n'est pas déjà active
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || str_starts_with(APP_URL, 'https://');

    // Refuse les identifiants de session non générés par le serveur (fixation)
    ini_set('session.use_strict_mode', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Vérifie si un utilisateur est connecté.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
}

/**
 * Retourne les informations de l'utilisateur connecté depuis la session.
 * Retourne null si non connecté.
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'id'       => (int)$_SESSION['user_id'],
        'role'     => $_SESSION['user_role'],
        'prenom'   => $_SESSION['user_prenom'] ?? '',
        'nom'      => $_SESSION['user_nom'] ?? '',
        'email'    => $_SESSION['user_email'] ?? '',
        'username' => $_SESSION['user_username'] ?? '',
        'company'  => $_SESSION['user_company'] ?? '',
        'avatar'   => $_SESSION['user_avatar'] ?? null,
    ];
}

/**
 * Met à jour la colonne last_seen de l'utilisateur courant.
 * Throttle à 1 mise à jour par minute maximum pour éviter les requêtes excessives.
 */
function updateLastSeen(): void
{
    if (!isLoggedIn()) {
        return;
    }

    // Throttle : ne mettre à jour qu'une fois par minute en session
    $now = time();
    if (isset($_SESSION['last_seen_updated_at']) && ($now - $_SESSION['last_seen_updated_at']) < 60) {
        return;
    }

    try {
        $stmt = db()->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?");
        $stmt->execute([(int)$_SESSION['user_id']]);
        $_SESSION['last_seen_updated_at'] = $now;
    } catch (Throwable) {
        // Non critique
    }
}

/**
 * Empreinte courte du hash de mot de passe, gardée en session pour détecter
 * un changement de mot de passe effectué ailleurs (reset, autre appareil, admin).
 */
function passwordFingerprint(string $passwordHash): string
{
    return substr(hash('sha256', $passwordHash), 0, 16);
}

/**
 * À appeler après que l'utilisateur a changé SON mot de passe dans cette session,
 * pour ne pas se déconnecter lui-même.
 */
function refreshPasswordFingerprint(string $newPasswordHash): void
{
    $_SESSION['pwd_fp'] = passwordFingerprint($newPasswordHash);
}

/**
 * Vérifie (au plus une fois par minute) que le compte de la session est
 * toujours actif, avec le même rôle et le même mot de passe qu'à la connexion.
 * Sinon la session doit être fermée : mot de passe changé, compte désactivé
 * ou rôle retiré ne laissent plus d'accès ouvert.
 */
function sessionStillValid(): bool
{
    $now = time();
    if (isset($_SESSION['cred_checked_at']) && ($now - $_SESSION['cred_checked_at']) < 60) {
        return true;
    }

    try {
        $stmt = db()->prepare("SELECT password_hash, role, is_active FROM users WHERE id = ?");
        $stmt->execute([(int)$_SESSION['user_id']]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        error_log('sessionStillValid: ' . $e->getMessage());
        return true; // base indisponible : la page échouera de toute façon
    }

    if (!$row || !(bool)$row['is_active'] || $row['role'] !== ($_SESSION['user_role'] ?? '')) {
        return false;
    }

    $fp = passwordFingerprint((string)$row['password_hash']);
    if (!isset($_SESSION['pwd_fp'])) {
        // Session ouverte avant ce contrôle : on l'adopte
        $_SESSION['pwd_fp'] = $fp;
    } elseif (!hash_equals($_SESSION['pwd_fp'], $fp)) {
        return false;
    }

    $_SESSION['cred_checked_at'] = $now;
    return true;
}

/**
 * Redirige vers la page de connexion si l'utilisateur n'est pas connecté.
 */
function requireLogin(string $redirect = '/client/login'): void
{
    if (!isLoggedIn()) {
        header('Location: ' . $redirect);
        exit;
    }
    if (!sessionStillValid()) {
        logout();
        header('Location: ' . $redirect);
        exit;
    }
    updateLastSeen();
}

/**
 * Redirige si l'utilisateur ne possède pas l'un des rôles requis.
 */
function requireRole(array $roles, string $redirect = '/admin/login'): void
{
    requireLogin($redirect);

    if (!in_array($_SESSION['user_role'] ?? '', $roles, true)) {
        header('Location: ' . $redirect);
        exit;
    }
    // updateLastSeen() déjà appelé dans requireLogin()
}

/**
 * Vérifie si l'utilisateur est administrateur (developer ou marketing).
 */
function isAdmin(): bool
{
    return in_array($_SESSION['user_role'] ?? '', ['developer', 'marketing'], true);
}

/**
 * Vérifie si l'utilisateur possède un rôle précis.
 */
function hasRole(string $role): bool
{
    return ($_SESSION['user_role'] ?? '') === $role;
}

/**
 * Connecte un utilisateur et initialise la session.
 */
function login(int $userId, array $userData): void
{
    // Régénérer l'ID de session pour éviter la fixation de session
    session_regenerate_id(true);

    $_SESSION['user_id']       = $userId;
    $_SESSION['user_role']     = $userData['role'];
    $_SESSION['user_prenom']   = $userData['prenom'];
    $_SESSION['user_nom']      = $userData['nom'];
    $_SESSION['user_email']    = $userData['email'];
    $_SESSION['user_username'] = $userData['username'];
    $_SESSION['user_company']  = $userData['company'] ?? '';
    $_SESSION['user_avatar']   = $userData['avatar'] ?? null;
    $_SESSION['csrf_token']    = generateToken(32);
    $_SESSION['pwd_fp']        = passwordFingerprint((string)($userData['password_hash'] ?? ''));
    $_SESSION['cred_checked_at'] = time();

    // Mettre à jour last_login en base
    try {
        $stmt = db()->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $stmt->execute([$userId]);
    } catch (Throwable) {
        // Non critique, ne pas bloquer la connexion
    }
}

/**
 * Déconnecte l'utilisateur et détruit la session.
 */
function logout(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Génère un token aléatoire de longueur donnée (hex).
 */
function generateToken(int $length = 32): string
{
    return bin2hex(random_bytes((int)ceil($length / 2)));
}

/**
 * Hache un mot de passe avec bcrypt.
 */
function hashPassword(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

/**
 * Vérifie un mot de passe contre son hash.
 */
function verifyPassword(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

/**
 * Vérifie le token CSRF soumis dans un formulaire.
 * Retourne false si invalide.
 */
function verifyCsrf(string $token): bool
{
    return isset($_SESSION['csrf_token']) &&
           hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Retourne le token CSRF courant (pour l'insérer dans les formulaires).
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = generateToken(32);
    }
    return $_SESSION['csrf_token'];
}

/**
 * Protection CSRF des API : refuse toute requête qui modifie des données
 * (POST, PUT, PATCH, DELETE) si elle ne vient pas du site lui-même.
 *
 * S'appuie sur les en-têtes que le navigateur pose lui-même et qu'une page
 * tierce ne peut pas falsifier :
 *  - Sec-Fetch-Site (navigateurs récents) : doit valoir « same-origin »
 *  - sinon Origin : son hôte doit être celui de la requête
 * Sans aucun des deux (client non-navigateur, ex. curl), la requête passe :
 * ce n'est pas un vecteur CSRF, et la session reste exigée.
 */
function requireSameOrigin(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }

    $deny = static function (): never {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Requête refusée (origine invalide).']);
        exit;
    };

    $site = strtolower($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($site !== '') {
        if ($site !== 'same-origin') {
            $deny();
        }
        return;
    }

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        $parts      = parse_url($origin);
        $originHost = strtolower(($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
        $host       = strtolower($_SERVER['HTTP_HOST'] ?? '');
        if ($originHost === '' || $originHost !== $host) {
            $deny();
        }
    }
}
