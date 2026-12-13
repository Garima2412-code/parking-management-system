<?php
/**
 * Member 2: Authentication, Session, Role Protection, and Security Helpers
 */

if (!function_exists('startSecureSession')) {
    function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');

            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_start();
        }
    }
}

startSecureSession();

if (!function_exists('appBaseUrl')) {
    function appBaseUrl(): string
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }

        $projectRoot = realpath(dirname(__DIR__));
        $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;

        if ($projectRoot && $docRoot) {
            $projectRootNorm = str_replace('\\', '/', $projectRoot);
            $docRootNorm = rtrim(str_replace('\\', '/', $docRoot), '/');

            if ($docRootNorm !== '' && strpos($projectRootNorm, $docRootNorm) === 0) {
                $relative = substr($projectRootNorm, strlen($docRootNorm));
                $base = rtrim($relative, '/');
                return $base;
            }
        }

        $base = '';
        return $base;
    }
}

if (!function_exists('appUrl')) {
    function appUrl(string $path = ''): string
    {
        $base = appBaseUrl();
        $cleanPath = ltrim($path, '/');
        if ($cleanPath === '') {
            return $base === '' ? '/' : $base . '/';
        }
        return ($base === '' ? '' : $base) . '/' . $cleanPath;
    }
}

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('setFlash')) {
    function setFlash(string $type, string $message): void
    {
        $_SESSION['flash_message'] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('getFlash')) {
    function getFlash(): ?array
    {
        if (!empty($_SESSION['flash_message']) && is_array($_SESSION['flash_message'])) {
            $flash = $_SESSION['flash_message'];
            unset($_SESSION['flash_message']);
            return $flash;
        }
        return null;
    }
}

if (!function_exists('generateCsrfToken')) {
    function generateCsrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(?string $token): bool
    {
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], $token);
    }
}

if (!function_exists('isLoggedIn')) {
    function isLoggedIn(): bool
    {
        return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
    }
}

if (!function_exists('currentUserId')) {
    function currentUserId(): ?int
    {
        return isLoggedIn() ? (int) $_SESSION['user_id'] : null;
    }
}

if (!function_exists('currentUserRole')) {
    function currentUserRole(): ?string
    {
        return isLoggedIn() ? (string) $_SESSION['user_role'] : null;
    }
}

if (!function_exists('getRoleDashboardPath')) {
    function getRoleDashboardPath(string $role): string
    {
        switch ($role) {
            case 'Admin':
                return 'admin/dashboard.php';
            case 'Operator':
                return 'operator/dashboard.php';
            case 'User':
            default:
                return 'user/dashboard.php';
        }
    }
}

if (!function_exists('redirectTo')) {
    function redirectTo(string $relativePath): void
    {
        header('Location: ' . appUrl($relativePath));
        exit;
    }
}

if (!function_exists('requireLogin')) {
    function requireLogin(): void
    {
        if (!isLoggedIn()) {
            setFlash('warning', 'Please log in to access this page.');
            redirectTo('auth/login.php');
        }
    }
}

if (!function_exists('requireRole')) {
    /**
     * Restrict access to one or more roles ('Admin', 'User', 'Operator').
     *
     * @param string|array $allowedRoles
     */
    function requireRole($allowedRoles): void
    {
        requireLogin();

        $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];
        $userRole = currentUserRole();

        if ($userRole === null || !in_array($userRole, $roles, true)) {
            setFlash('danger', 'Access denied. You do not have permission to view that page.');
            if ($userRole !== null) {
                redirectTo(getRoleDashboardPath($userRole));
            }
            redirectTo('auth/login.php');
        }
    }
}
