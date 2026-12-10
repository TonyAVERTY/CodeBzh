<?php
/**
 * CodeBzh — Fonctions utilitaires
 */

declare(strict_types=1);

/**
 * Nettoie une chaîne pour l'affichage HTML.
 */
function sanitize(string $input): string
{
    return htmlspecialchars(trim($input), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Génère un nom d'utilisateur à partir du prénom et du nom.
 * Format: "prenom-nom" en minuscules, sans accents.
 */
function generateUsername(string $prenom, string $nom): string
{
    $str = strtolower(trim($prenom) . '-' . trim($nom));

    // Supprimer les accents
    $translitMap = [
        'à'=>'a','â'=>'a','ä'=>'a','á'=>'a','ã'=>'a',
        'è'=>'e','ê'=>'e','ë'=>'e','é'=>'e',
        'î'=>'i','ï'=>'i','í'=>'i','ì'=>'i',
        'ô'=>'o','ö'=>'o','ó'=>'o','ò'=>'o','õ'=>'o',
        'û'=>'u','ü'=>'u','ú'=>'u','ù'=>'u',
        'ç'=>'c','ñ'=>'n','ý'=>'y','ÿ'=>'y',
    ];
    $str = strtr($str, $translitMap);

    // Remplacer tout ce qui n'est pas alphanumérique ou tiret
    $str = preg_replace('/[^a-z0-9\-]/', '-', $str);
    // Supprimer les tirets multiples
    $str = preg_replace('/-+/', '-', $str);
    // Supprimer les tirets en début/fin
    $str = trim($str, '-');

    return $str ?: 'user';
}

/**
 * Génère un nom d'utilisateur unique en base (suffixe numérique si conflit).
 */
function generateUniqueUsername(string $prenom, string $nom): string
{
    $base = generateUsername($prenom, $nom);
    $candidate = $base;
    $i = 2;

    while (true) {
        $stmt = db()->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$candidate]);
        if (!$stmt->fetch()) {
            break;
        }
        $candidate = $base . '-' . $i++;
    }

    return $candidate;
}

/**
 * Génère un mot de passe aléatoire alphanumérique + symboles.
 */
function generatePassword(int $length = 12): string
{
    $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%';
    $password = '';
    $max = strlen($chars) - 1;

    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, $max)];
    }

    return $password;
}

/**
 * Formate une date SQL en format français.
 */
function formatDate(string $date, string $format = 'd/m/Y'): string
{
    if (empty($date) || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '—';
    }

    try {
        $dt = new DateTimeImmutable($date);
        return $dt->format($format);
    } catch (Throwable) {
        return '—';
    }
}

/**
 * Formate un montant en euros (style français).
 */
function formatMontant(float $montant): string
{
    return number_format($montant, 2, ',', ' ') . ' €';
}

/**
 * Retourne le libellé lisible d'un statut projet.
 */
function getStatusLabel(string $status): string
{
    return match($status) {
        'devis'        => 'Devis en cours',
        'devis_envoye' => 'Devis envoyé',
        'valide'       => 'Devis accepté',
        'en_cours'     => 'En développement',
        'recette'      => 'En attente de retours',
        'livre'        => 'Livré',
        // Finances
        'en_attente' => 'En attente',
        'paye'       => 'Payé',
        'annule'     => 'Annulé',
        'rembourse'  => 'Remboursé',
        default    => ucfirst($status),
    };
}

/**
 * Retourne la classe CSS correspondant à un statut.
 */
function getStatusColor(string $status): string
{
    return match($status) {
        'devis'        => 'status-grey',
        'devis_envoye' => 'status-blue',
        'valide'       => 'status-teal',
        'en_cours'     => 'status-purple',
        'recette'      => 'status-orange',
        'livre'        => 'status-green',
        'en_attente' => 'status-orange',
        'paye'       => 'status-green',
        'annule'     => 'status-red',
        'rembourse'  => 'status-grey',
        default      => 'status-grey',
    };
}

/**
 * Vérifie si un type MIME et une extension sont autorisés pour l'upload.
 *
 * Liste blanche d'extensions : toute extension absente est refusée
 * (html, htm, xhtml, shtml, php*, etc.). Pour chaque extension, le MIME
 * réel détecté par finfo doit correspondre à l'une des valeurs attendues.
 */
function isAllowedFileType(string $mime, string $ext): bool
{
    $ext = strtolower(ltrim($ext, '.'));

    $office = ['application/vnd.ms-office', 'application/CDFV2', 'application/zip', 'application/octet-stream'];

    $allowed = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'svg'  => ['image/svg+xml'],
        'pdf'  => ['application/pdf'],
        'doc'  => array_merge(['application/msword'], $office),
        'docx' => array_merge(['application/vnd.openxmlformats-officedocument.wordprocessingml.document'], $office),
        'xls'  => array_merge(['application/vnd.ms-excel'], $office),
        'xlsx' => array_merge(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], $office),
        'ppt'  => array_merge(['application/vnd.ms-powerpoint'], $office),
        'pptx' => array_merge(['application/vnd.openxmlformats-officedocument.presentationml.presentation'], $office),
        'txt'  => ['text/plain'],
        'csv'  => ['text/csv', 'text/plain', 'application/csv'],
        'json' => ['application/json', 'text/plain'],
        'zip'  => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
        'rar'  => ['application/x-rar-compressed', 'application/vnd.rar', 'application/x-rar', 'application/octet-stream'],
        '7z'   => ['application/x-7z-compressed', 'application/octet-stream'],
        'mp3'  => ['audio/mpeg'],
        'wav'  => ['audio/wav', 'audio/x-wav', 'audio/vnd.wave'],
        'ogg'  => ['audio/ogg', 'video/ogg', 'application/ogg'],
        'mp4'  => ['video/mp4'],
        'webm' => ['video/webm', 'audio/webm'],
    ];

    return isset($allowed[$ext]) && in_array($mime, $allowed[$ext], true);
}

/**
 * Formate une taille en octets de manière lisible.
 */
function formatFileSize(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' o';
    } elseif ($bytes < 1048576) {
        return round($bytes / 1024, 1) . ' Ko';
    } elseif ($bytes < 1073741824) {
        return round($bytes / 1048576, 1) . ' Mo';
    }
    return round($bytes / 1073741824, 2) . ' Go';
}

/**
 * Retourne une date relative (ex: "il y a 5 min").
 */
function timeAgo(string $datetime): string
{
    try {
        $dt   = new DateTimeImmutable($datetime);
        $now  = new DateTimeImmutable();
        $diff = $now->getTimestamp() - $dt->getTimestamp();
    } catch (Throwable) {
        return $datetime;
    }

    if ($diff < 60) {
        return 'à l\'instant';
    } elseif ($diff < 3600) {
        $m = (int)floor($diff / 60);
        return "il y a {$m} min";
    } elseif ($diff < 86400) {
        $h = (int)floor($diff / 3600);
        return "il y a {$h}h";
    } elseif ($diff < 604800) {
        $d = (int)floor($diff / 86400);
        return "il y a {$d}j";
    } elseif ($diff < 2592000) {
        $w = (int)floor($diff / 604800);
        return "il y a {$w} sem.";
    } else {
        return (new DateTimeImmutable($datetime))->format('d/m/Y');
    }
}

/**
 * Envoie une réponse JSON et termine l'exécution.
 */
function jsonResponse(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Récupère ou crée la conversation d'un client.
 * Chaque client possède au maximum une conversation principale.
 */
function getConversationForClient(int $clientId): ?array
{
    try {
        $pdo = db();

        // Chercher une conversation existante
        $stmt = $pdo->prepare("
            SELECT c.*, p.nom AS project_name
            FROM conversations c
            LEFT JOIN projects p ON c.project_id = p.id
            WHERE c.client_id = ?
            ORDER BY c.created_at ASC
            LIMIT 1
        ");
        $stmt->execute([$clientId]);
        $conv = $stmt->fetch();

        if ($conv) {
            return $conv;
        }

        // Créer une nouvelle conversation
        $stmt = $pdo->prepare("
            INSERT INTO conversations (client_id, subject) VALUES (?, 'Discussion générale')
        ");
        $stmt->execute([$clientId]);
        $convId = (int)$pdo->lastInsertId();

        return [
            'id'           => $convId,
            'client_id'    => $clientId,
            'project_id'   => null,
            'subject'      => 'Discussion générale',
            'project_name' => null,
        ];
    } catch (Throwable $e) {
        error_log('getConversationForClient error: ' . $e->getMessage());
        return null;
    }
}

/**
 * Crée une notification en base de données.
 */
function createNotification(int $userId, string $type, string $title, string $content = '', string $link = ''): bool
{
    try {
        $stmt = db()->prepare("
            INSERT INTO notifications (user_id, type, title, content, link)
            VALUES (?, ?, ?, ?, ?)
        ");
        return $stmt->execute([$userId, $type, $title, $content, $link]);
    } catch (Throwable $e) {
        error_log('createNotification error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Retourne les initiales d'un utilisateur (pour l'avatar).
 */
function getInitials(string $prenom, string $nom): string
{
    $p = mb_strtoupper(mb_substr(trim($prenom), 0, 1));
    $n = mb_strtoupper(mb_substr(trim($nom), 0, 1));
    return $p . $n;
}

/**
 * Génère un UUID v4.
 */
function generateUuid(): string
{
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/* ──────────────────────────────────────────────────────────────────────────
   Limitation de débit (anti brute-force / anti-spam)
   Compteurs stockés en base, clés hachées (aucune IP ni e-mail en clair).
   En cas d'erreur base, on laisse passer (fail-open) pour ne pas bloquer
   le site : la limite est une protection supplémentaire, pas la seule.
   ────────────────────────────────────────────────────────────────────────── */

/**
 * Retourne l'IP du client telle que vue par le serveur.
 * REMOTE_ADDR uniquement : X-Forwarded-For est fourni par le client et falsifiable.
 */
function clientIp(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

/**
 * Crée la table rate_limits si besoin (une fois par requête).
 */
function rateLimitEnsureTable(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS rate_limits (
            id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bucket     CHAR(64)        NOT NULL,
            created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_bucket_time (bucket, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=ascii
    ");
    $done = true;
}

/**
 * Vrai si la clé a atteint $max événements sur les $windowSec dernières secondes.
 */
function rateLimitExceeded(string $key, int $max, int $windowSec): bool
{
    try {
        $pdo = db();
        rateLimitEnsureTable($pdo);
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM rate_limits
            WHERE bucket = ? AND created_at > (NOW() - INTERVAL ? SECOND)
        ");
        $stmt->execute([hash('sha256', $key), $windowSec]);
        return (int)$stmt->fetchColumn() >= $max;
    } catch (Throwable $e) {
        error_log('rateLimitExceeded: ' . $e->getMessage());
        return false;
    }
}

/**
 * Enregistre un événement pour la clé.
 */
function rateLimitHit(string $key): void
{
    try {
        $pdo = db();
        rateLimitEnsureTable($pdo);
        $pdo->prepare("INSERT INTO rate_limits (bucket) VALUES (?)")
            ->execute([hash('sha256', $key)]);

        // Purge occasionnelle des entrées de plus de 24 h
        if (random_int(1, 100) === 1) {
            $pdo->exec("DELETE FROM rate_limits WHERE created_at < (NOW() - INTERVAL 1 DAY)");
        }
    } catch (Throwable $e) {
        error_log('rateLimitHit: ' . $e->getMessage());
    }
}

/**
 * Remet à zéro le compteur d'une clé (ex. après une connexion réussie).
 */
function rateLimitClear(string $key): void
{
    try {
        $pdo = db();
        rateLimitEnsureTable($pdo);
        $pdo->prepare("DELETE FROM rate_limits WHERE bucket = ?")
            ->execute([hash('sha256', $key)]);
    } catch (Throwable $e) {
        error_log('rateLimitClear: ' . $e->getMessage());
    }
}

/**
 * Données serveur pour le JavaScript de la page, sans script inline exécutable
 * (compatible CSP sans 'unsafe-inline'). Lecture côté JS : Actions.pageData().
 * Les options JSON_HEX_* empêchent toute sortie du bloc via « </script> ».
 */
function pageDataScript(array $data, string $id = 'page-data'): string
{
    $json = json_encode(
        $data,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
    );
    return '<script type="application/json" id="' . htmlspecialchars($id, ENT_QUOTES) . '">'
        . ($json === false ? '{}' : $json) . '</script>';
}

/**
 * Vérifie un jeton reCAPTCHA v3 auprès de Google.
 * Renvoie true si le jeton est valide, correspond à l'action attendue
 * et atteint le score minimum. Échoue fermé si Google ne répond pas.
 */
function verifyRecaptcha(string $token, string $expectedAction): bool
{
    if ($token === '' || strlen($token) > 4000) {
        return false;
    }

    $body = http_build_query([
        'secret'   => RECAPTCHA_SECRET,
        'response' => $token,
        'remoteip' => clientIp(),
    ]);
    $url = 'https://www.google.com/recaptcha/api/siteverify';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
    } else {
        $raw = @file_get_contents($url, false, stream_context_create(['http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => 8,
        ]]));
    }

    if (!is_string($raw)) {
        error_log('reCAPTCHA : vérification impossible, Google injoignable');
        return false;
    }

    $res = json_decode($raw, true);
    if (!is_array($res) || empty($res['success'])) {
        return false;
    }
    if (($res['action'] ?? '') !== $expectedAction) {
        return false;
    }
    return (float)($res['score'] ?? 0) >= RECAPTCHA_MIN_SCORE;
}
