<?php
/**
 * CodeBzh — Configuration
 * Parse le fichier .env et charge les variables d'environnement.
 */

declare(strict_types=1);

// Chemin vers .env à la racine du projet
$envPath = dirname(__DIR__) . '/.env';

if (!file_exists($envPath)) {
    // En production, un .env manquant est critique
    http_response_code(500);
    exit('Configuration manquante. Contactez l\'administrateur.');
}

$lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

foreach ($lines as $line) {
    $line = trim($line);

    // Ignorer les lignes vides et commentaires
    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }

    // Parser KEY=VALUE
    if (!str_contains($line, '=')) {
        continue;
    }

    [$key, $value] = explode('=', $line, 2);
    $key   = trim($key);
    $value = trim($value);

    // Retirer les guillemets éventuels autour de la valeur
    if (
        (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
        (str_starts_with($value, "'") && str_ends_with($value, "'"))
    ) {
        $value = substr($value, 1, -1);
    }

    if ($key !== '') {
        $_ENV[$key] = $value;
        putenv("{$key}={$value}");
        // Rendre accessible via $_SERVER également
        $_SERVER[$key] = $value;
    }
}

// Constantes utiles
define('APP_ROOT', dirname(__DIR__));
define('APP_URL',  $_ENV['APP_URL'] ?? 'https://codebzh.fr');

// reCAPTCHA v3 (formulaire de contact). Vide = vérification désactivée.
define('RECAPTCHA_SITE_KEY',  $_ENV['RECAPTCHA_SITE_KEY'] ?? '');
define('RECAPTCHA_SECRET',    $_ENV['RECAPTCHA_SECRET'] ?? '');
define('RECAPTCHA_MIN_SCORE', (float)($_ENV['RECAPTCHA_MIN_SCORE'] ?? 0.5));

// Forcer UTC partout pour cohérence avec MySQL
date_default_timezone_set('UTC');
