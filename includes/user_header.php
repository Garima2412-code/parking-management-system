<?php
/**
 * Member 2: User Module Header Layout (Bootstrap 5)
 */
if (!isset($pageTitle)) {
    $pageTitle = 'Parking Management System';
}
$currentScript = basename($_SERVER['PHP_SELF'] ?? '');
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
    <style>
        :root {
            --pms-navy: #0f2544;
            --pms-blue: #1d4ed8;
            --pms-blue-soft: #eff6ff;
            --pms-bg: #f4f7fb;
        }
        body {
            background-color: var(--pms-bg);
            color: #1e293b;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .pms-navbar {
            background: linear-gradient(135deg, var(--pms-navy) 0%, #163a6b 100%);
            box-shadow: 0 2px 12px rgba(15, 37, 68, 0.15);
        }
        .pms-navbar .navbar-brand {
            font-weight: 700;
            letter-spacing: 0.3px;
        }
        .pms-navbar .nav-link {
            color: rgba(255, 255, 255, 0.85);
            font-weight: 500;
            border-radius: 0.5rem;
            padding: 0.5rem 0.85rem;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .pms-navbar .nav-link:hover,
        .pms-navbar .nav-link.active {
            color: #ffffff;
            background-color: rgba(255, 255, 255, 0.14);
        }
        .pms-card {
            border: 0;
            border-radius: 0.9rem;
            box-shadow: 0 4px 18px rgba(15, 37, 68, 0.06);
        }
        .pms-stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 0.75rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.35rem;
        }
        .pms-btn-primary {
            background-color: var(--pms-blue);
            border-color: var(--pms-blue);
            color: #ffffff;
        }
        .pms-btn-primary:hover {
            background-color: #1e40af;
            border-color: #1e40af;
            color: #ffffff;
        }
        main.pms-main {
            flex: 1;
        }
        .pms-footer {
            background-color: #ffffff;
            border-top: 1px solid #e2e8f0;
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark pms-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= e(appUrl('user/dashboard.php')) ?>">
            <i class="bi bi-p-square-fill text-info"></i>
            <span>ParkSmart</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#pmsNavbar" aria-controls="pmsNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="pmsNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-1">
                <li class="nav-item">
                    <a class="nav-link <?= $currentScript === 'dashboard.php' ? 'active' : '' ?>" href="<?= e(appUrl('user/dashboard.php')) ?>">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentScript === 'search_slots.php' ? 'active' : '' ?>" href="<?= e(appUrl('user/search_slots.php')) ?>">
                        <i class="bi bi-search me-1"></i> Search Parking
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentScript === 'my_bookings.php' ? 'active' : '' ?>" href="<?= e(appUrl('user/my_bookings.php')) ?>">
                        <i class="bi bi-calendar-check me-1"></i> My Bookings
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentScript === 'my_vehicles.php' ? 'active' : '' ?>" href="<?= e(appUrl('user/my_vehicles.php')) ?>">
                        <i class="bi bi-car-front me-1"></i> My Vehicles
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentScript === 'profile.php' ? 'active' : '' ?>" href="<?= e(appUrl('user/profile.php')) ?>">
                        <i class="bi bi-person-circle me-1"></i> Profile
                    </a>
                </li>
            </ul>
            <div class="d-flex align-items-center gap-3">
                <span class="text-white-50 small d-none d-md-inline">
                    <i class="bi bi-person-badge me-1 text-info"></i>
                    <?= e($_SESSION['user_name'] ?? 'User') ?>
                </span>
                <a href="<?= e(appUrl('auth/logout.php')) ?>" class="btn btn-outline-light btn-sm px-3">
                    <i class="bi bi-box-arrow-right me-1"></i> Logout
                </a>
            </div>
        </div>
    </div>
</nav>

<main class="pms-main py-4">
    <div class="container">
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm border-0 rounded-3 mb-4" role="alert">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
