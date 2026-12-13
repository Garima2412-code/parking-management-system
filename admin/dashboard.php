<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Only logged-in Admin users can access this page
requireRole('Admin');

$adminName = $_SESSION['user_name'] ?? 'Admin';
// Total registered users
$userResult = $conn->query("SELECT COUNT(*) AS total FROM users");
$totalUsers = $userResult->fetch_assoc()['total'];

// Total parking slots
$slotResult = $conn->query("SELECT COUNT(*) AS total FROM parking_slots");
$totalSlots = $slotResult->fetch_assoc()['total'];

// Total bookings
$bookingResult = $conn->query("SELECT COUNT(*) AS total FROM bookings");
$totalBookings = $bookingResult->fetch_assoc()['total'];

// Total successful revenue
$revenueResult = $conn->query("
    SELECT COALESCE(SUM(amount), 0) AS revenue
    FROM payments
    WHERE payment_status = 'Paid'
");
$totalRevenue = $revenueResult->fetch_assoc()['revenue'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | ParkSmart</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<nav class="navbar navbar-dark bg-dark px-4">
    <span class="navbar-brand fw-bold">
        <i class="bi bi-p-square-fill me-2"></i>ParkSmart Admin
    </span>

    <div class="text-white">
        Welcome, <?php echo e($adminName); ?> |
        <a href="../auth/logout.php" class="btn btn-outline-light btn-sm ms-2">
            Logout
        </a>
    </div>
</nav>

<div class="container-fluid p-4">

    <h2 class="mb-4">Admin Dashboard</h2>
    <div class="row g-4">

    <div class="col-md-6 col-xl-3">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <h6 class="text-muted">Total Users</h6>
                <h2 class="fw-bold">
                    <?php echo $totalUsers; ?>
                </h2>
                <i class="bi bi-people-fill text-primary fs-3"></i>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <h6 class="text-muted">Total Parking Slots</h6>
                <h2 class="fw-bold">
                    <?php echo $totalSlots; ?>
                </h2>
                <i class="bi bi-p-square-fill text-success fs-3"></i>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <h6 class="text-muted">Total Bookings</h6>
                <h2 class="fw-bold">
                    <?php echo $totalBookings; ?>
                </h2>
                <i class="bi bi-calendar-check-fill text-warning fs-3"></i>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-xl-3">
        <div class="card shadow-sm border-0">
            <div class="card-body">
                <h6 class="text-muted">Total Revenue</h6>
                <h2 class="fw-bold">
                    ₹<?php echo number_format((float)$totalRevenue, 2); ?>
                </h2>
                <i class="bi bi-currency-rupee text-danger fs-3"></i>
            </div>
        </div>
    </div>
    <div class="mt-5">
    <h4 class="mb-3">Management</h4>

    <div class="list-group shadow-sm">

        <a href="manage_slots.php" class="list-group-item list-group-item-action p-3">
            <i class="bi bi-p-square-fill me-2"></i>
            Manage Parking Slots
            <i class="bi bi-arrow-right float-end"></i>
        </a>

        <a href="manage_users.php" class="list-group-item list-group-item-action p-3">
            <i class="bi bi-people-fill me-2"></i>
            Manage Users and Vehicles
            <i class="bi bi-arrow-right float-end"></i>
        </a>

        <a href="all_bookings.php" class="list-group-item list-group-item-action p-3">
            <i class="bi bi-calendar-check-fill me-2"></i>
            View All Bookings
            <i class="bi bi-arrow-right float-end"></i>
        </a>

        <a href="all_payments.php" class="list-group-item list-group-item-action p-3">
            <i class="bi bi-credit-card-fill me-2"></i>
            View All Payments
            <i class="bi bi-arrow-right float-end"></i>
        </a>

    </div>
</div>
</div>

</div>

</body>
</html>