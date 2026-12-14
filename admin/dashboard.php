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
$pageTitle = 'Admin Dashboard';
$useFluidContainer = true;
require_once __DIR__ . '/../includes/header.php';
?>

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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>