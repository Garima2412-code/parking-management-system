
<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

requireRole('Admin');

$adminName = $_SESSION['user_name'] ?? 'Admin';

// Search and filter
$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowedStatuses = ['Pending', 'Paid', 'Failed', 'Refunded'];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

// Fetch payment records with booking and customer details
$sql = "
    SELECT
        p.id AS payment_id,
        p.booking_id,
        p.amount,
        p.payment_method,
        p.payment_status,
        p.payment_date,

        b.booking_date,
        b.status AS booking_status,

        u.name AS customer_name,
        u.email AS customer_email

    FROM payments p

    INNER JOIN bookings b
        ON p.booking_id = b.id

    INNER JOIN users u
        ON b.user_id = u.id

    WHERE 1 = 1
";

$params = [];
$types = "";

if ($search !== '') {

    $sql .= "
        AND (
            u.name LIKE ?
            OR u.email LIKE ?
            OR CAST(p.booking_id AS CHAR) LIKE ?
            OR CAST(p.id AS CHAR) LIKE ?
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
    $sql .= " AND p.payment_status = ?";
    $params[] = $status;
    $types .= "s";
}

$sql .= " ORDER BY p.id DESC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Unable to fetch payments: " . $conn->error);
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

$payments = [];

while ($row = $result->fetch_assoc()) {
    $payments[] = $row;
}

$stmt->close();

// Calculate payment statistics using all payment records
$summarySql = "
    SELECT
        COUNT(*) AS total_payments,

        COALESCE(SUM(payment_status = 'Paid'), 0) AS successful,

        COALESCE(SUM(payment_status = 'Pending'), 0) AS pending,

        COALESCE(SUM(payment_status = 'Failed'), 0) AS failed,

        COALESCE(SUM(payment_status = 'Refunded'), 0) AS refunded,

        COALESCE(
            SUM(
                CASE
                    WHEN payment_status = 'Paid' THEN amount
                    ELSE 0
                END
            ), 0
        ) AS revenue

    FROM payments
";

$summaryResult = $conn->query($summarySql);

if (!$summaryResult) {
    die("Unable to calculate payment statistics: " . $conn->error);
}

$summary = $summaryResult->fetch_assoc();

$totalPayments = (int)$summary['total_payments'];
$successfulPayments = (int)$summary['successful'];
$pendingPayments = (int)$summary['pending'];
$failedPayments = (int)$summary['failed'];
$refundedPayments = (int)$summary['refunded'];
$totalRevenue = (float)$summary['revenue'];

function paymentStatusClass($status)
{
    switch ($status) {
        case 'Paid':
            return 'bg-success';

        case 'Pending':
            return 'bg-warning text-dark';

        case 'Failed':
            return 'bg-danger';

        case 'Refunded':
            return 'bg-secondary';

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

    <title>All Payments | ParkSmart Admin</title>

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

        .revenue-card {
            border-left: 5px solid #198754;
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
            <i class="bi bi-credit-card-fill me-2"></i>
            All Payments
        </h2>

        <a href="dashboard.php" class="btn btn-secondary">

            <i class="bi bi-arrow-left"></i>
            Back to Dashboard

        </a>

    </div>

    <!-- REVENUE CARD -->

    <div class="card stat-card revenue-card mb-4">

        <div class="card-body">

            <h6 class="text-muted">
                Total Successful Revenue
            </h6>

            <h2 class="fw-bold text-success mb-0">

                ₹<?php echo number_format($totalRevenue, 2); ?>

            </h2>

            <small class="text-muted">
                Calculated only from payments marked as Paid.
            </small>

        </div>

    </div>

    <!-- PAYMENT SUMMARY CARDS -->

    <div class="row g-3 mb-4">

        <div class="col-md-4 col-lg">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Total Payments</h6>

                    <h3 class="fw-bold">
                        <?php echo $totalPayments; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Paid</h6>

                    <h3 class="fw-bold text-success">
                        <?php echo $successfulPayments; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Pending</h6>

                    <h3 class="fw-bold text-warning">
                        <?php echo $pendingPayments; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Failed</h6>

                    <h3 class="fw-bold text-danger">
                        <?php echo $failedPayments; ?>
                    </h3>

                </div>
            </div>

        </div>

        <div class="col-md-4 col-lg">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Refunded</h6>

                    <h3 class="fw-bold text-secondary">
                        <?php echo $refundedPayments; ?>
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
                            Search Payments
                        </label>

                        <input
                            type="text"
                            name="search"
                            class="form-control"
                            placeholder="Search customer, email, payment ID or booking ID"
                            value="<?php echo e($search); ?>"
                        >

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            Payment Status
                        </label>

                        <select name="status" class="form-select">

                            <option value="">All Statuses</option>

                            <?php foreach ($allowedStatuses as $paymentStatus): ?>

                                <option
                                    value="<?php echo e($paymentStatus); ?>"
                                    <?php echo $status === $paymentStatus ? 'selected' : ''; ?>
                                >
                                    <?php echo e($paymentStatus); ?>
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

                    <a href="all_payments.php"
                       class="btn btn-outline-secondary btn-sm">

                        Clear Filters

                    </a>

                </div>

            </form>

        </div>

    </div>

    <!-- PAYMENTS TABLE -->

    <div class="card shadow-sm border-0">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">
                Payment Transaction Records
            </h5>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">

                        <tr>
                            <th>Payment ID</th>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Amount</th>
                            <th>Payment Method</th>
                            <th>Payment Date</th>
                            <th>Booking Status</th>
                            <th>Payment Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($payments)): ?>

                            <?php foreach ($payments as $payment): ?>

                                <tr>

                                    <td>
                                        #<?php echo (int)$payment['payment_id']; ?>
                                    </td>

                                    <td>
                                        #<?php echo (int)$payment['booking_id']; ?>
                                    </td>

                                    <td>

                                        <div class="customer-name">
                                            <?php echo e($payment['customer_name']); ?>
                                        </div>

                                        <small class="text-muted">
                                            <?php echo e($payment['customer_email']); ?>
                                        </small>

                                    </td>

                                    <td class="fw-bold">
                                        ₹<?php echo number_format((float)$payment['amount'], 2); ?>
                                    </td>

                                    <td>
                                        <?php echo e($payment['payment_method'] ?? 'N/A'); ?>
                                    </td>

                                    <td>
                                        <?php echo e($payment['payment_date'] ?? 'N/A'); ?>
                                    </td>

                                    <td>
                                        <?php echo e($payment['booking_status']); ?>
                                    </td>

                                    <td>

                                        <span class="badge <?php echo paymentStatusClass($payment['payment_status']); ?>">

                                            <?php echo e($payment['payment_status']); ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="8" class="text-center py-5">

                                    <i class="bi bi-receipt fs-1 text-muted"></i>

                                    <p class="mt-2 mb-0">
                                        No payment records found.
                                    </p>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <p class="text-muted small mb-0">

                Showing <?php echo count($payments); ?> payment record(s).

            </p>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
