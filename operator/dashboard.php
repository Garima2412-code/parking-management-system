<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('Operator');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$pageTitle = 'Operator Dashboard';
$operatorName = (string) ($_SESSION['user_name'] ?? 'Operator');

// Booking KPI summary
$stats = [
    'total_bookings'     => 0,
    'todays_bookings'    => 0,
    'pending_bookings'   => 0,
    'confirmed_bookings' => 0,
    'active_bookings'    => 0,
    'completed_bookings' => 0,
];

if ($bkRes = $conn->query(
    "SELECT
        COUNT(*) AS total_bookings,
        COALESCE(SUM(booking_date = CURDATE()), 0) AS todays_bookings,
        COALESCE(SUM(status = 'Pending'), 0) AS pending_bookings,
        COALESCE(SUM(status = 'Confirmed'), 0) AS confirmed_bookings,
        COALESCE(SUM(status = 'Active'), 0) AS active_bookings,
        COALESCE(SUM(status = 'Completed'), 0) AS completed_bookings
     FROM bookings"
)) {
    if ($row = $bkRes->fetch_assoc()) {
        foreach ($stats as $key => $val) {
            $stats[$key] = (int) ($row[$key] ?? 0);
        }
    }
    $bkRes->free();
}

// Slot occupancy summary
$slotStats = [
    'total_slots'       => 0,
    'available_slots'   => 0,
    'occupied_slots'    => 0,
    'maintenance_slots' => 0,
];

if ($slRes = $conn->query(
    "SELECT
        COUNT(*) AS total_slots,
        COALESCE(SUM(status = 'Available'), 0) AS available_slots,
        COALESCE(SUM(status = 'Occupied'), 0) AS occupied_slots,
        COALESCE(SUM(status = 'Maintenance'), 0) AS maintenance_slots
     FROM parking_slots"
)) {
    if ($row = $slRes->fetch_assoc()) {
        foreach ($slotStats as $key => $val) {
            $slotStats[$key] = (int) ($row[$key] ?? 0);
        }
    }
    $slRes->free();
}

// Actionable bookings queue (Pending, Confirmed, Active)
$queueBookings = [];
if ($qRes = $conn->query(
    "SELECT
        b.id, b.booking_date, b.start_time, b.end_time, b.status, b.total_amount,
        u.name AS customer_name, u.phone AS customer_phone,
        v.vehicle_number, v.vehicle_type,
        ps.slot_number, ps.location, ps.status AS slot_status,
        COALESCE(pay.payment_status, 'Unpaid') AS payment_status
     FROM bookings b
     INNER JOIN users u ON b.user_id = u.id
     INNER JOIN vehicles v ON b.vehicle_id = v.id
     INNER JOIN parking_slots ps ON b.slot_id = ps.id
     LEFT JOIN (
        SELECT booking_id,
               CASE
                   WHEN SUM(payment_status = 'Paid') > 0 THEN 'Paid'
                   WHEN SUM(payment_status = 'Pending') > 0 THEN 'Pending'
                   WHEN SUM(payment_status = 'Refunded') > 0 THEN 'Refunded'
                   WHEN SUM(payment_status = 'Failed') > 0 THEN 'Failed'
                   ELSE 'Unpaid'
               END AS payment_status
        FROM payments
        GROUP BY booking_id
     ) pay ON pay.booking_id = b.id
     WHERE b.status IN ('Pending', 'Confirmed', 'Active')
     ORDER BY FIELD(b.status, 'Active', 'Confirmed', 'Pending'), b.booking_date ASC, b.start_time ASC, b.id DESC
     LIMIT 8"
)) {
    while ($row = $qRes->fetch_assoc()) {
        $queueBookings[] = $row;
    }
    $qRes->free();
}

// Live parking slots grid
$allSlots = [];
if ($gridRes = $conn->query(
    'SELECT id, slot_number, vehicle_type, location, status FROM parking_slots ORDER BY slot_number ASC, id ASC'
)) {
    while ($row = $gridRes->fetch_assoc()) {
        $allSlots[] = $row;
    }
    $gridRes->free();
}

function operatorPaymentBadgeClass(string $status): string
{
    switch ($status) {
        case 'Paid':
            return 'success';
        case 'Pending':
            return 'warning text-dark';
        case 'Failed':
            return 'danger';
        case 'Refunded':
            return 'secondary';
        default:
            return 'light text-dark border';
    }
}

$csrfToken = generateCsrfToken();
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Operator Dashboard</h1>
        <p class="text-muted mb-0">
            Welcome, <strong><?= e($operatorName) ?></strong>. Monitor reservations, gate check-ins, and live bay occupancy.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(appUrl('operator/bookings.php')) ?>" class="btn pms-btn-primary">
            <i class="bi bi-clipboard-check me-1"></i> Manage All Bookings
        </a>
        <a href="<?= e(appUrl('operator/profile.php')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-person-circle me-1"></i> My Profile
        </a>
    </div>
</div>

<!-- 6 Required KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-4 col-xl-2">
        <div class="card pms-card pms-kpi-card pms-kpi-dark h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small text-muted fw-semibold">Total Bookings</div>
                        <div class="h3 fw-bold mb-0 mt-1"><?= $stats['total_bookings'] ?></div>
                    </div>
                    <div class="pms-stat-icon bg-dark bg-opacity-10 text-dark">
                        <i class="bi bi-journal-bookmark-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-lg-4 col-xl-2">
        <div class="card pms-card pms-kpi-card pms-kpi-info h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small text-muted fw-semibold">Today's Bookings</div>
                        <div class="h3 fw-bold mb-0 mt-1"><?= $stats['todays_bookings'] ?></div>
                    </div>
                    <div class="pms-stat-icon bg-info bg-opacity-10 text-info">
                        <i class="bi bi-calendar-event-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-lg-4 col-xl-2">
        <div class="card pms-card pms-kpi-card pms-kpi-warning h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small text-muted fw-semibold">Pending</div>
                        <div class="h3 fw-bold mb-0 mt-1"><?= $stats['pending_bookings'] ?></div>
                    </div>
                    <div class="pms-stat-icon bg-warning bg-opacity-10 text-warning">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-lg-4 col-xl-2">
        <div class="card pms-card pms-kpi-card pms-kpi-primary h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small text-muted fw-semibold">Confirmed</div>
                        <div class="h3 fw-bold mb-0 mt-1"><?= $stats['confirmed_bookings'] ?></div>
                    </div>
                    <div class="pms-stat-icon bg-primary bg-opacity-10 text-primary">
                        <i class="bi bi-check2-circle"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-lg-4 col-xl-2">
        <div class="card pms-card pms-kpi-card pms-kpi-danger h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small text-muted fw-semibold">Occupied Slots</div>
                        <div class="h3 fw-bold mb-0 mt-1"><?= $slotStats['occupied_slots'] ?></div>
                    </div>
                    <div class="pms-stat-icon bg-danger bg-opacity-10 text-danger">
                        <i class="bi bi-car-front-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-lg-4 col-xl-2">
        <div class="card pms-card pms-kpi-card pms-kpi-success h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="small text-muted fw-semibold">Completed</div>
                        <div class="h3 fw-bold mb-0 mt-1"><?= $stats['completed_bookings'] ?></div>
                    </div>
                    <div class="pms-stat-icon bg-success bg-opacity-10 text-success">
                        <i class="bi bi-flag-fill"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Actionable Bookings Queue -->
<div class="card pms-card mb-4">
    <div class="card-header bg-white py-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <div>
            <h2 class="h5 fw-bold mb-0"><i class="bi bi-list-task text-primary me-2"></i>Active Gate &amp; Confirmation Queue</h2>
            <small class="text-muted">Workflow: Pending &rarr; Confirmed &rarr; Active (Occupied) &rarr; Completed (Released)</small>
        </div>
        <a href="<?= e(appUrl('operator/bookings.php')) ?>" class="btn btn-sm btn-outline-primary">
            View All Bookings <i class="bi bi-arrow-right ms-1"></i>
        </a>
    </div>
    <div class="card-body p-0">
        <?php if (empty($queueBookings)): ?>
            <div class="text-center py-5 px-3 text-muted">
                <i class="bi bi-check2-all fs-1 text-success d-block mb-2"></i>
                <h3 class="h6 fw-bold mb-1">All caught up!</h3>
                <p class="small mb-0">There are currently no Pending, Confirmed, or Active bookings waiting for action.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table pms-table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Booking</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Slot</th>
                            <th>Schedule</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th class="text-end">Gate Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($queueBookings as $row): ?>
                            <tr>
                                <td class="fw-bold">#BK-<?= (int) $row['id'] ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($row['customer_name']) ?></div>
                                    <div class="small text-muted"><?= e($row['customer_phone'] ?? 'No phone') ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($row['vehicle_number']) ?></div>
                                    <div class="small text-muted"><?= e($row['vehicle_type']) ?></div>
                                </td>
                                <td>
                                    <span class="fw-semibold"><?= e($row['slot_number']) ?></span>
                                    <div class="small text-muted"><?= e($row['location']) ?></div>
                                </td>
                                <td>
                                    <div><?= e($row['booking_date']) ?></div>
                                    <div class="small text-muted">
                                        <?= e(substr((string) $row['start_time'], 0, 5)) ?> &ndash; <?= e(substr((string) $row['end_time'], 0, 5)) ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-<?= e(operatorPaymentBadgeClass((string) $row['payment_status'])) ?>">
                                        <?= e($row['payment_status']) ?>
                                    </span>
                                    <div class="small text-muted mt-1">&#8377;<?= number_format((float) $row['total_amount'], 2) ?></div>
                                </td>
                                <td>
                                    <span class="badge rounded-pill bg-<?= e(bookingStatusBadgeClass((string) $row['status'])) ?>">
                                        <?= e($row['status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <?php if ($row['status'] === 'Pending'): ?>
                                        <form method="POST" action="<?= e(appUrl('operator/update_status.php')) ?>" class="d-inline"
                                              data-confirm="Confirm booking #BK-<?= (int) $row['id'] ?>?">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int) $row['id'] ?>">
                                            <input type="hidden" name="new_status" value="Confirmed">
                                            <input type="hidden" name="return_to" value="dashboard">
                                            <button type="submit" class="btn btn-sm btn-primary">
                                                <i class="bi bi-check-lg me-1"></i> Confirm
                                            </button>
                                        </form>
                                    <?php elseif ($row['status'] === 'Confirmed'): ?>
                                        <form method="POST" action="<?= e(appUrl('operator/update_status.php')) ?>" class="d-inline"
                                              data-confirm="Mark vehicle as parked for #BK-<?= (int) $row['id'] ?>? Slot <?= e($row['slot_number']) ?> will become Occupied.">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int) $row['id'] ?>">
                                            <input type="hidden" name="new_status" value="Active">
                                            <input type="hidden" name="return_to" value="dashboard">
                                            <button type="submit" class="btn btn-sm btn-info text-dark fw-semibold">
                                                <i class="bi bi-car-front me-1"></i> Park Vehicle
                                            </button>
                                        </form>
                                    <?php elseif ($row['status'] === 'Active'): ?>
                                        <form method="POST" action="<?= e(appUrl('operator/update_status.php')) ?>" class="d-inline"
                                              data-confirm="Complete booking #BK-<?= (int) $row['id'] ?> and release slot <?= e($row['slot_number']) ?>?">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int) $row['id'] ?>">
                                            <input type="hidden" name="new_status" value="Completed">
                                            <input type="hidden" name="return_to" value="dashboard">
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-box-arrow-right me-1"></i> Complete Exit
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Live Parking Slot Status Grid -->
<div class="card pms-card">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h5 fw-bold mb-0"><i class="bi bi-grid-3x3-gap-fill text-primary me-2"></i>Live Parking Slot Status</h2>
        <div class="d-flex flex-wrap gap-2 small">
            <span class="badge bg-success">Available: <?= $slotStats['available_slots'] ?></span>
            <span class="badge bg-danger">Occupied: <?= $slotStats['occupied_slots'] ?></span>
            <span class="badge bg-warning text-dark">Maintenance: <?= $slotStats['maintenance_slots'] ?></span>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($allSlots)): ?>
            <p class="text-muted text-center mb-0 py-3">No parking slots configured in the system yet.</p>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($allSlots as $slot): ?>
                    <?php
                    $tileClass = 'slot-available';
                    if ($slot['status'] === 'Occupied') {
                        $tileClass = 'slot-occupied';
                    } elseif ($slot['status'] === 'Maintenance') {
                        $tileClass = 'slot-maintenance';
                    }
                    ?>
                    <div class="col-6 col-md-4 col-lg-3">
                        <div class="pms-slot-tile <?= e($tileClass) ?> h-100">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-bold"><?= e($slot['slot_number']) ?></span>
                                <span class="badge rounded-pill bg-<?= e(slotStatusBadgeClass((string) $slot['status'])) ?>">
                                    <?= e($slot['status']) ?>
                                </span>
                            </div>
                            <div class="small text-muted"><?= e($slot['vehicle_type']) ?></div>
                            <div class="small text-muted text-truncate" title="<?= e($slot['location']) ?>">
                                <i class="bi bi-geo-alt me-1"></i><?= e($slot['location']) ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
