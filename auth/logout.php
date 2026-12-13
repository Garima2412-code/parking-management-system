<?php
require_once __DIR__ . '/../includes/auth_check.php';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'] ?? '/',
        $params['domain'] ?? '',
        (bool) ($params['secure'] ?? false),
        (bool) ($params['httponly'] ?? true)
    );
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

redirectTo('auth/login.php?logged_out=1');
