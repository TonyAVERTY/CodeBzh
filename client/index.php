<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/auth.php';

if (isLoggedIn() && hasRole('client')) {
    header('Location: /client/dashboard', true, 302);
} else {
    header('Location: /client/login', true, 302);
}
exit;
