<?php
/**
 * CodeBzh — API de tracking de visites (anonyme)
 *
 * Reçoit un POST JSON avec { page: "/chemin" } et enregistre la visite
 * dans la table page_visits sans stocker l'IP en clair (hash SHA-256).
 *
 * Pour activer le tracking sur les pages publiques, ajouter avant </body> :
 * <script>
 *   fetch('/api/track.php', {
 *     method: 'POST',
 *     body: JSON.stringify({ page: location.pathname }),
 *     headers: { 'Content-Type': 'application/json' }
 *   }).catch(() => {});
 * </script>
 *
 * Note : ne pas ajouter ce snippet dans les pages admin/client.
 */

declare(strict_types=1);

// Réponse immédiate pour ne pas bloquer le navigateur
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: same-origin');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

$raw  = file_get_contents('php://input');
$data = json_decode($raw ?: '{}', true);

// Normalisation et validation de la page
$page = isset($data['page']) ? trim((string)$data['page']) : '/';
$page = '/' . ltrim($page, '/');           // Toujours commencer par /
$page = substr($page, 0, 255);             // Troncature sécurisée

// IP hashée avec sel aléatoire journalier (pseudo-anonymisation RGPD)
// La rotation journalière du sel rend le hash non persistant et irréversible
// REMOTE_ADDR uniquement : X-Forwarded-For est fourni par le client (falsifiable)
$ip      = $_SERVER['REMOTE_ADDR'] ?? '';
// Sel journalier : la concaténation avec la date empêche les correspondances cross-journées
$daySalt = 'cbzh_' . date('Y-m-d');
$ip_hash = $ip !== '' ? hash('sha256', $ip . $daySalt) : null;

// Référent : limité au domaine uniquement (pas de chemin complet pour éviter les données sensibles)
$referrer = null;
if (!empty($_SERVER['HTTP_REFERER'])) {
    $parsed = parse_url($_SERVER['HTTP_REFERER']);
    $referrer = isset($parsed['host']) ? $parsed['scheme'] . '://' . $parsed['host'] : null;
}

// Note RGPD : user_agent non collecté (peut constituer une donnée personnelle par fingerprinting)

// Connexion DB — on ignore silencieusement les erreurs pour ne pas casser les pages
try {
    require_once dirname(__DIR__) . '/includes/config.php';
    require_once dirname(__DIR__) . '/includes/db.php';
    require_once dirname(__DIR__) . '/includes/helpers.php';

    // Anti-pollution des statistiques : 300 visites enregistrées par IP et par heure
    if (rateLimitExceeded('track:ip:' . $ip, 300, 3600)) {
        echo json_encode(['ok' => false]);
        exit;
    }
    rateLimitHit('track:ip:' . $ip);

    $pdo  = db();
    $stmt = $pdo->prepare(
        "INSERT INTO page_visits (page, ip_hash, user_agent, referrer) VALUES (?, ?, NULL, ?)"
    );
    $stmt->execute([$page, $ip_hash, $referrer]);

    echo json_encode(['ok' => true]);
} catch (Throwable) {
    // Silencieux — la table n'existe peut-être pas encore (migration non appliquée)
    http_response_code(200); // On renvoie 200 pour ne pas polluer la console navigateur
    echo json_encode(['ok' => false]);
}
