<?php
/**
 * CodeBzh — Connexion PDO (singleton)
 */

declare(strict_types=1);

/**
 * Retourne l'instance PDO singleton.
 * La connexion est établie une seule fois par requête HTTP.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $host    = $_ENV['DB_HOST'] ?? 'localhost';
    $name    = $_ENV['DB_NAME'] ?? 'codebzh';
    $user    = $_ENV['DB_USER'] ?? 'root';
    $pass    = $_ENV['DB_PASS'] ?? '';

    $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ]);
    } catch (PDOException $e) {
        // Ne pas exposer les détails de connexion en production
        error_log('PDO Connection failed: ' . $e->getMessage());
        http_response_code(503);
        exit('Service temporairement indisponible. Réessayez dans quelques instants.');
    }

    // Synchroniser le fuseau horaire MySQL avec PHP (UTC).
    // Non-fatal : certains hébergeurs mutualisés restreignent SET time_zone.
    // PHP est déjà en UTC via date_default_timezone_set() dans config.php.
    try {
        $pdo->exec("SET time_zone = '+00:00'");
    } catch (Throwable) {
        error_log('db.php: SET time_zone failed — server timezone assumed UTC');
    }

    return $pdo;
}
