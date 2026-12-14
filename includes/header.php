<?php
/**
 * Member 4: Shared Header Layout & Role-Based Navigation (Bootstrap 5)
 */
require_once __DIR__ . '/auth_check.php';

if (!isset($pageTitle)) {
    $pageTitle = 'Parking Management System';
}

$useFluidContainer = !empty($useFluidContainer);
$skipMainContainer = !empty($skipMainContainer);
$containerClass = $useFluidContainer ? 'container-fluid px-4' : 'container';

$scriptPath = str_replace('\\', '/', $_SERVER['PHP_SELF'] ?? '');
$isNavActive = static function (string $relativeTarget) use ($scriptPath): bool {
    $normalized = '/' . ltrim($relativeTarget, '/');
    return substr($scriptPath, -strlen($normalized)) === $normalized;
};

$loggedIn = isLoggedIn();
$userRole = $loggedIn ? (string) currentUserRole() : 'Guest';
$userName = $loggedIn ? (string) ($_SESSION['user_name'] ?? $userRole) : '';
$brandTarget = $loggedIn ? getRoleDashboardPath($userRole) : 'index.php';
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | ParkSmart</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(appUrl('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark pms-navbar sticky-top">
    <div class="<?= e($containerClass) ?>">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= e(appUrl($brandTarget)) ?>">
            <i class="bi bi-p-square-fill text-info"></i>
            <span>ParkSmart</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#pmsNavbar"
                aria-controls="pmsNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="pmsNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-1">
                <?php if (!$loggedIn): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('index.php') ? 'active' : '' ?>" href="<?= e(appUrl('index.php')) ?>">
                            <i class="bi bi-house-door me-1"></i> Home
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('about.php') ? 'active' : '' ?>" href="<?= e(appUrl('about.php')) ?>">
                            <i class="bi bi-info-circle me-1"></i> About
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('contact.php') ? 'active' : '' ?>" href="<?= e(appUrl('contact.php')) ?>">
                            <i class="bi bi-envelope me-1"></i> Contact
                        </a>
                    </li>
                <?php elseif ($userRole === 'User'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('user/dashboard.php') ? 'active' : '' ?>" href="<?= e(appUrl('user/dashboard.php')) ?>">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('user/search_slots.php') ? 'active' : '' ?>" href="<?= e(appUrl('user/search_slots.php')) ?>">
                            <i class="bi bi-search me-1"></i> Search Parking
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('user/my_bookings.php') ? 'active' : '' ?>" href="<?= e(appUrl('user/my_bookings.php')) ?>">
                            <i class="bi bi-calendar-check me-1"></i> My Bookings
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('user/my_vehicles.php') ? 'active' : '' ?>" href="<?= e(appUrl('user/my_vehicles.php')) ?>">
                            <i class="bi bi-car-front me-1"></i> My Vehicles
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('user/profile.php') ? 'active' : '' ?>" href="<?= e(appUrl('user/profile.php')) ?>">
                            <i class="bi bi-person-circle me-1"></i> Profile
                        </a>
                    </li>
                <?php elseif ($userRole === 'Operator'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('operator/dashboard.php') ? 'active' : '' ?>" href="<?= e(appUrl('operator/dashboard.php')) ?>">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('operator/bookings.php') ? 'active' : '' ?>" href="<?= e(appUrl('operator/bookings.php')) ?>">
                            <i class="bi bi-clipboard-check me-1"></i> Bookings
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('operator/profile.php') ? 'active' : '' ?>" href="<?= e(appUrl('operator/profile.php')) ?>">
                            <i class="bi bi-person-circle me-1"></i> Profile
                        </a>
                    </li>
                <?php elseif ($userRole === 'Admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('admin/dashboard.php') ? 'active' : '' ?>" href="<?= e(appUrl('admin/dashboard.php')) ?>">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('admin/manage_slots.php') ? 'active' : '' ?>" href="<?= e(appUrl('admin/manage_slots.php')) ?>">
                            <i class="bi bi-p-square me-1"></i> Slots
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('admin/manage_users.php') ? 'active' : '' ?>" href="<?= e(appUrl('admin/manage_users.php')) ?>">
                            <i class="bi bi-people me-1"></i> Users
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('admin/all_bookings.php') ? 'active' : '' ?>" href="<?= e(appUrl('admin/all_bookings.php')) ?>">
                            <i class="bi bi-calendar-check me-1"></i> Bookings
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $isNavActive('admin/all_payments.php') ? 'active' : '' ?>" href="<?= e(appUrl('admin/all_payments.php')) ?>">
                            <i class="bi bi-credit-card me-1"></i> Payments
                        </a>
                    </li>
                <?php endif; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 gap-md-3">
                <?php if (!$loggedIn): ?>
                    <a href="<?= e(appUrl('auth/login.php')) ?>" class="btn btn-outline-light btn-sm px-3">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Login
                    </a>
                    <a href="<?= e(appUrl('auth/register.php')) ?>" class="btn btn-info text-dark fw-semibold btn-sm px-3">
                        <i class="bi bi-person-plus me-1"></i> Register
                    </a>
                <?php else: ?>
                    <span class="text-white small d-none d-md-inline-flex align-items-center gap-2">
                        <i class="bi bi-person-badge text-info"></i>
                        <span><?= e($userName) ?></span>
                        <span class="pms-role-badge"><?= e($userRole) ?></span>
                    </span>
                    <a href="<?= e(appUrl('auth/logout.php')) ?>" class="btn btn-outline-light btn-sm px-3">
                        <i class="bi bi-box-arrow-right me-1"></i> Logout
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<main class="pms-main <?= $skipMainContainer ? '' : 'py-4' ?>">
<?php if (!$skipMainContainer): ?>
    <div class="<?= e($containerClass) ?>">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm border-0 rounded-3 mb-4" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
<?php else: ?>
    <?php if ($flash): ?>
        <div class="container pt-3">
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm border-0 rounded-3 mb-0" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
