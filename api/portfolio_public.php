<?php
/**
 * CodeBzh — API publique du portfolio
 * Liste des projets affichés sur la page d'accueil (section Réalisations).
 * Aucune authentification requise (lecture publique).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=120');

try {
    $pdo = db();
    $stmt = $pdo->query("
        SELECT id, nom, description, link, image, display_order
        FROM portfolio_projects
        WHERE is_active = 1
        ORDER BY display_order ASC, created_at DESC
    ");
    $projects = $stmt->fetchAll();

    jsonResponse(['success' => true, 'projects' => $projects]);
} catch (Throwable $e) {
    jsonResponse(['success' => false, 'projects' => []], 200);
}
