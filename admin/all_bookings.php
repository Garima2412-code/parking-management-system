
<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

requireRole('Admin');

$adminName = $_SESSION['user_name'] ?? 'Admin';

// Search and status filter
$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowedStatuses = [
    'Pending',
    'Confirmed',
    'Active',
    'Completed',
    'Cancelled'
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

// Fetch all bookings with customer, vehicle and slot details
$sql = "
    SELECT
        b.id AS booking_id,
        b.booking_date,
        b.start_time,
        b.end_time,
        b.status,
        b.total_amount,

        u.name AS user_name,
        u.email AS user_email,
        u.phone AS user_phone,

        v.vehicle_number,
        v.vehicle_type,
        v.model,

        ps.slot_number,
        ps.location AS slot_location

    FROM bookings b

    INNER JOIN users u
        ON b.user_id = u.id

    INNER JOIN vehicles v
        ON b.vehicle_id = v.id

    INNER JOIN parking_slots ps
        ON b.slot_id = ps.id

    WHERE 1 = 1
";

$params = [];
$types = "";

if ($search !== '') {

    $sql .= "
        AND (
            u.name LIKE ?
            OR u.email LIKE ?
            OR v.vehicle_number LIKE ?
            OR ps.slot_number LIKE ?
        )
    ";

    $searchTerm = "%" . $search . "%";

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= "ssss";
}

if ($status !== '') {
    $sql .= " AND b.status = ?";
    $params[] = $status;
    $types .= "s";
}

$sql .= " ORDER BY b.id DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Unable to fetch bookings: " . $conn->error);
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

$bookings = [];

while ($row = $result->fetch_assoc()) {
    $bookings[] = $row;
}

$stmt->close();

// Calculate summary counts from all bookings
$summarySql = "
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Pending') AS pending,
        SUM(status = 'Confirmed') AS confirmed,
        SUM(status = 'Active') AS active,
        SUM(status = 'Completed') AS completed,
        SUM(status = 'Cancelled') AS cancelled
    FROM bookings
";

$summaryResult = $conn->query($summarySql);
$summary = $summaryResult->fetch_assoc();

$totalBookings = (int)($summary['total'] ?? 0);
$pendingBookings = (int)($summary['pending'] ?? 0);
$confirmedBookings = (int)($summary['confirmed'] ?? 0);
$activeBookings = (int)($summary['active'] ?? 0);
$completedBookings = (int)($summary['completed'] ?? 0);
$cancelledBookings = (int)($summary['cancelled'] ?? 0);

function bookingStatusClass($status)
{
    switch ($status) {
        case 'Pending':
            return 'bg-warning text-dark';

        case 'Confirmed':
            return 'bg-primary';

        case 'Active':
            return 'bg-success';

        case 'Completed':
            return 'bg-secondary';

        case 'Cancelled':
            return 'bg-danger';

        default:
            return 'bg-dark';
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>All Bookings | ParkSmart Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <style>
        body {
            background-color: #f4f6f9;
        }

        .stat-card {
            border: none;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
        }

        .table th,
        .table td {
            vertical-align: middle;
            white-space: nowrap;
        }

        .customer-name {
            font-weight: 600;
        }
    </style>

</head>

<body>

<!-- NAVBAR -->

<nav class="navbar navbar-dark bg-dark px-4">

    <a href="dashboard.php" class="navbar-brand fw-bold">
        <i class="bi bi-p-square-fill me-2"></i>
        ParkSmart Admin
    </a>

    <div class="text-white">

        Welcome, <?php echo e($adminName); ?>

        <a href="../auth/logout.php"
           class="btn btn-outline-light btn-sm ms-2">
            Logout
        </a>

    </div>

</nav>

<div class="container-fluid p-4">

    <!-- PAGE HEADER -->

    <div class="d-flex justify-content-between align-items-center mb-4">

        <h2>
            <i class="bi bi-calendar-check-fill me-2"></i>
            All Bookings
        </h2>

        <a href="dashboard.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i>
            Back to Dashboard
        </a>

    </div>

    <!-- SUMMARY CARDS -->

    <div class="row g-3 mb-4">

        <div class="col-md-4 col-lg-2">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Total Bookings</h6>

                    <h3 class="fw-bold">
                        <?php echo $totalBookings; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg-2">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Pending</h6>

                    <h3 class="fw-bold text-warning">
                        <?php echo $pendingBookings; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg-2">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Confirmed</h6>

                    <h3 class="fw-bold text-primary">
                        <?php echo $confirmedBookings; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg-2">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Active</h6>

                    <h3 class="fw-bold text-success">
                        <?php echo $activeBookings; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg-2">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Completed</h6>

                    <h3 class="fw-bold text-secondary">
                        <?php echo $completedBookings; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg-2">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Cancelled</h6>

                    <h3 class="fw-bold text-danger">
                        <?php echo $cancelledBookings; ?>
                    </h3>

                </div>
            </div>

        </div>

    </div>

    <!-- SEARCH AND FILTER -->

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body">

            <form method="GET" action="">

                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            Search Bookings
                        </label>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Search customer, email, vehicle or slot"
                            value="<?php echo e($search); ?>"
                        >

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            Booking Status
                        </label>

                        <select name="status" class="form-select">

                            <option value="">All Statuses</option>

                            <?php foreach ($allowedStatuses as $bookingStatus): ?>

                                <option
                                    value="<?php echo e($bookingStatus); ?>"
                                    <?php echo $status === $bookingStatus ? 'selected' : ''; ?>
                                >
                                    <?php echo e($bookingStatus); ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-3 d-flex align-items-end">

                        <button type="submit" class="btn btn-primary w-100">

                            <i class="bi bi-search me-1"></i>
                            Search

                        </button>

                    </div>

                </div>

                <div class="mt-3">

                    <a href="all_bookings.php"
                       class="btn btn-outline-secondary btn-sm">

                        Clear Filters

                    </a>

                </div>

            </form>

        </div>

    </div>

    <!-- BOOKINGS TABLE -->

    <div class="card shadow-sm border-0">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">
                Booking Records
            </h5>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">

                        <tr>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Parking Slot</th>
                            <th>Booking Date</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($bookings)): ?>

                            <?php foreach ($bookings as $booking): ?>

                                <tr>

                                    <td>
                                        #<?php echo (int)$booking['booking_id']; ?>
                                    </td>

                                    <td>

                                        <div class="customer-name">
                                            <?php echo e($booking['user_name']); ?>
                                        </div>

                                        <small class="text-muted">
                                            <?php echo e($booking['user_email']); ?>
                                        </small>

                                        <br>

                                        <small class="text-muted">
                                            <?php echo e($booking['user_phone'] ?? 'N/A'); ?>
                                        </small>

                                    </td>

                                    <td>

                                        <strong>
                                            <?php echo e($booking['vehicle_number']); ?>
                                        </strong>

                                        <br>

                                        <small class="text-muted">
                                            <?php echo e($booking['vehicle_type']); ?>

                                            <?php if (!empty($booking['model'])): ?>
                                                - <?php echo e($booking['model']); ?>
                                            <?php endif; ?>
                                        </small>

                                    </td>

                                    <td>

                                        <strong>
                                            <?php echo e($booking['slot_number']); ?>
                                        </strong>

                                        <br>

                                        <small class="text-muted">
                                            <?php echo e($booking['slot_location']); ?>
                                        </small>

                                    </td>

                                    <td>
                                        <?php echo e($booking['booking_date']); ?>
                                    </td>

                                    <td>
                                        <?php echo e($booking['start_time']); ?>
                                    </td>

                                    <td>
                                        <?php echo e($booking['end_time']); ?>
                                    </td>

                                    <td>
                                        ₹<?php echo number_format((float)$booking['total_amount'], 2); ?>
                                    </td>

                                    <td>

                                        <span class="badge <?php echo bookingStatusClass($booking['status']); ?>">

                                            <?php echo e($booking['status']); ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="9" class="text-center py-5">

                                    <i class="bi bi-calendar-x fs-1 text-muted"></i>

                                    <p class="mt-2 mb-0">
                                        No bookings found.
                                    </p>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <p class="text-muted small mb-0">
                Showing <?php echo count($bookings); ?> booking record(s).
            </p>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
