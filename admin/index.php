<?php
/**
 * CodeBzh — Point d'entrée admin
 * Redirige vers le BO si connecté, sinon vers le login.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/auth.php';

if (isLoggedIn() && isAdmin()) {
    header('Location: /admin/dashboard');
} else {
    header('Location: /admin/login');
}
exit;
