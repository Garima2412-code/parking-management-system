<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';

$userId = (int) currentUserId();
$pageTitle = 'User Dashboard';

// Fetch total registered vehicles
$totalVehicles = 0;
if ($stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM vehicles WHERE user_id = ?')) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $totalVehicles = (int) ($row['cnt'] ?? 0);
    $stmt->close();
}

// Fetch total bookings
$totalBookings = 0;
if ($stmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM bookings WHERE user_id = ?')) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $totalBookings = (int) ($row['cnt'] ?? 0);
    $stmt->close();
}

// Fetch upcoming bookings (Pending or Confirmed, future or today's remaining time)
$upcomingBookings = 0;
if ($stmt = $conn->prepare(
    "SELECT COUNT(*) AS cnt
     FROM bookings
     WHERE user_id = ?
       AND status IN ('Pending', 'Confirmed')
       AND (booking_date > CURDATE() OR (booking_date = CURDATE() AND end_time >= CURTIME()))"
)) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $upcomingBookings = (int) ($row['cnt'] ?? 0);
    $stmt->close();
}

// Fetch active bookings
$activeBookings = 0;
if ($stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM bookings WHERE user_id = ? AND status = 'Active'")) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $activeBookings = (int) ($row['cnt'] ?? 0);
    $stmt->close();
}

// Fetch recent booking history (latest 5)
$recentBookings = [];
if ($stmt = $conn->prepare(
    'SELECT b.id, b.booking_date, b.start_time, b.end_time, b.status, b.total_amount,
            v.vehicle_number, ps.slot_number, ps.location
     FROM bookings b
     INNER JOIN vehicles v ON b.vehicle_id = v.id
     INNER JOIN parking_slots ps ON b.slot_id = ps.id
     WHERE b.user_id = ?
     ORDER BY b.booking_date DESC, b.start_time DESC, b.id DESC
     LIMIT 5'
)) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $recentBookings[] = $row;
    }
    $stmt->close();
}

function dashboardStatusBadge(string $status): string
{
    switch ($status) {
        case 'Pending':
            return 'warning text-dark';
        case 'Confirmed':
            return 'primary';
        case 'Active':
            return 'info text-dark';
        case 'Completed':
            return 'success';
        case 'Cancelled':
            return 'secondary';
        default:
            return 'light text-dark';
    }
}

require_once __DIR__ . '/../includes/user_header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1 text-dark">Welcome back, <?= e($_SESSION['user_name'] ?? 'User') ?>!</h1>
        <p class="text-muted mb-0">Here is an overview of your vehicles and parking reservations.</p>
    </div>
    <div>
        <a href="search_slots.php" class="btn pms-btn-primary px-4">
            <i class="bi bi-plus-circle me-1"></i> Book a Parking Slot
        </a>
    </div>
</div>

<!-- Statistics Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card pms-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Registered Vehicles</div>
                    <div class="fs-2 fw-bold text-dark mt-1"><?= $totalVehicles ?></div>
                </div>
                <div class="pms-stat-icon bg-primary bg-opacity-10 text-primary">
                    <i class="bi bi-car-front-fill"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card pms-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Total Bookings</div>
                    <div class="fs-2 fw-bold text-dark mt-1"><?= $totalBookings ?></div>
                </div>
                <div class="pms-stat-icon bg-info bg-opacity-10 text-info">
                    <i class="bi bi-journal-check"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card pms-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Upcoming Bookings</div>
                    <div class="fs-2 fw-bold text-dark mt-1"><?= $upcomingBookings ?></div>
                </div>
                <div class="pms-stat-icon bg-warning bg-opacity-10 text-warning">
                    <i class="bi bi-clock-history"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card pms-card h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Active Bookings</div>
                    <div class="fs-2 fw-bold text-dark mt-1"><?= $activeBookings ?></div>
                </div>
                <div class="pms-stat-icon bg-success bg-opacity-10 text-success">
                    <i class="bi bi-check-circle-fill"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Quick Access Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <a href="search_slots.php" class="text-decoration-none">
            <div class="card pms-card h-100 border-start border-4 border-primary">
                <div class="card-body">
                    <i class="bi bi-search fs-3 text-primary"></i>
                    <h2 class="h6 fw-bold text-dark mt-2 mb-1">Search Parking</h2>
                    <p class="small text-muted mb-0">Find and reserve available parking slots.</p>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="my_bookings.php" class="text-decoration-none">
            <div class="card pms-card h-100 border-start border-4 border-info">
                <div class="card-body">
                    <i class="bi bi-calendar2-week fs-3 text-info"></i>
                    <h2 class="h6 fw-bold text-dark mt-2 mb-1">My Bookings</h2>
                    <p class="small text-muted mb-0">View booking history or cancel reservations.</p>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="my_vehicles.php" class="text-decoration-none">
            <div class="card pms-card h-100 border-start border-4 border-success">
                <div class="card-body">
                    <i class="bi bi-truck-front fs-3 text-success"></i>
                    <h2 class="h6 fw-bold text-dark mt-2 mb-1">My Vehicles</h2>
                    <p class="small text-muted mb-0">Add, edit, or manage your vehicles.</p>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-lg-3">
        <a href="profile.php" class="text-decoration-none">
            <div class="card pms-card h-100 border-start border-4 border-secondary">
                <div class="card-body">
                    <i class="bi bi-person-gear fs-3 text-secondary"></i>
                    <h2 class="h6 fw-bold text-dark mt-2 mb-1">My Profile</h2>
                    <p class="small text-muted mb-0">Update contact details and password.</p>
                </div>
            </div>
        </a>
    </div>
</div>

<!-- Recent Booking History -->
<div class="card pms-card">
    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center border-bottom">
        <h2 class="h5 fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Recent Booking History</h2>
        <a href="my_bookings.php" class="btn btn-sm btn-outline-primary">View All</a>
    </div>
    <div class="card-body p-0">
        <?php if (empty($recentBookings)): ?>
            <div class="text-center py-5 px-3">
                <i class="bi bi-calendar-x fs-1 text-muted"></i>
                <p class="mt-2 mb-1 fw-semibold text-dark">No bookings yet</p>
                <p class="small text-muted mb-3">Search for an available parking slot to make your first reservation.</p>
                <a href="search_slots.php" class="btn btn-sm pms-btn-primary">Search Parking Slots</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Booking ID</th>
                            <th>Vehicle</th>
                            <th>Slot</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentBookings as $booking): ?>
                            <tr>
                                <td class="fw-semibold">#<?= (int) $booking['id'] ?></td>
                                <td><?= e($booking['vehicle_number']) ?></td>
                                <td>
                                    <span class="fw-semibold"><?= e($booking['slot_number']) ?></span>
                                    <div class="small text-muted"><?= e($booking['location']) ?></div>
                                </td>
                                <td><?= e($booking['booking_date']) ?></td>
                                <td><?= e(substr($booking['start_time'], 0, 5)) ?> - <?= e(substr($booking['end_time'], 0, 5)) ?></td>
                                <td><?= number_format((float) $booking['total_amount'], 2) ?></td>
                                <td>
                                    <span class="badge rounded-pill bg-<?= dashboardStatusBadge($booking['status']) ?>">
                                        <?= e($booking['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
