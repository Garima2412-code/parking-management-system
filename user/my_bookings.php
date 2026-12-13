<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';

$userId = (int) currentUserId();
$pageTitle = 'My Bookings';

$allowedStatuses = ['Pending', 'Confirmed', 'Active', 'Completed', 'Cancelled'];
$statusFilter = trim((string) ($_GET['status'] ?? ''));
if ($statusFilter !== '' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$bookings = [];
if ($statusFilter !== '') {
    $stmt = $conn->prepare(
        'SELECT b.id, b.booking_date, b.start_time, b.end_time, b.status, b.total_amount,
                v.vehicle_number, v.vehicle_type,
                ps.slot_number, ps.location
         FROM bookings b
         INNER JOIN vehicles v ON b.vehicle_id = v.id
         INNER JOIN parking_slots ps ON b.slot_id = ps.id
         WHERE b.user_id = ? AND b.status = ?
         ORDER BY b.booking_date DESC, b.start_time DESC, b.id DESC'
    );
    if ($stmt) {
        $stmt->bind_param('is', $userId, $statusFilter);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $bookings[] = $row;
        }
        $stmt->close();
    }
} else {
    $stmt = $conn->prepare(
        'SELECT b.id, b.booking_date, b.start_time, b.end_time, b.status, b.total_amount,
                v.vehicle_number, v.vehicle_type,
                ps.slot_number, ps.location
         FROM bookings b
         INNER JOIN vehicles v ON b.vehicle_id = v.id
         INNER JOIN parking_slots ps ON b.slot_id = ps.id
         WHERE b.user_id = ?
         ORDER BY b.booking_date DESC, b.start_time DESC, b.id DESC'
    );
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $bookings[] = $row;
        }
        $stmt->close();
    }
}

function bookingStatusBadgeClass(string $status): string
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

$csrfToken = generateCsrfToken();
require_once __DIR__ . '/../includes/user_header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">My Bookings</h1>
        <p class="text-muted mb-0">Track your parking reservations and manage upcoming bookings.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="search_slots.php" class="btn pms-btn-primary">
            <i class="bi bi-search me-1"></i> Search Parking Slots
        </a>
    </div>
</div>

<!-- Status Filter Pills -->
<div class="card pms-card mb-4">
    <div class="card-body py-3 d-flex flex-wrap align-items-center gap-2">
        <span class="small fw-semibold text-muted me-2">Filter by status:</span>
        <a href="my_bookings.php" class="btn btn-sm <?= $statusFilter === '' ? 'btn-dark' : 'btn-outline-secondary' ?>">All</a>
        <?php foreach ($allowedStatuses as $st): ?>
            <a href="my_bookings.php?status=<?= urlencode($st) ?>"
               class="btn btn-sm <?= $statusFilter === $st ? 'btn-primary' : 'btn-outline-secondary' ?>">
                <?= e($st) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<div class="card pms-card">
    <div class="card-body p-0">
        <?php if (empty($bookings)): ?>
            <div class="text-center py-5 px-3">
                <i class="bi bi-calendar2-x fs-1 text-muted"></i>
                <h2 class="h5 fw-bold mt-3 mb-1">No bookings found</h2>
                <p class="text-muted mb-3">
                    <?= $statusFilter !== '' ? 'No bookings match the selected status filter.' : 'You have not made any parking reservations yet.' ?>
                </p>
                <a href="search_slots.php" class="btn pms-btn-primary">
                    <i class="bi bi-search me-1"></i> Find a Parking Slot
                </a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Booking ID</th>
                            <th>Vehicle Number</th>
                            <th>Parking Slot Number</th>
                            <th>Booking Date</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Total Amount</th>
                            <th>Booking Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $booking): ?>
                            <?php
                            $canCancel = in_array($booking['status'], ['Pending', 'Confirmed'], true);
                            ?>
                            <tr>
                                <td class="fw-semibold">#<?= (int) $booking['id'] ?></td>
                                <td>
                                    <span class="fw-semibold"><?= e($booking['vehicle_number']) ?></span>
                                    <div class="small text-muted"><?= e($booking['vehicle_type']) ?></div>
                                </td>
                                <td>
                                    <span class="fw-semibold"><?= e($booking['slot_number']) ?></span>
                                    <div class="small text-muted"><?= e($booking['location']) ?></div>
                                </td>
                                <td><?= e($booking['booking_date']) ?></td>
                                <td><?= e(substr($booking['start_time'], 0, 5)) ?></td>
                                <td><?= e(substr($booking['end_time'], 0, 5)) ?></td>
                                <td class="fw-semibold"><?= number_format((float) $booking['total_amount'], 2) ?></td>
                                <td>
                                    <span class="badge rounded-pill bg-<?= bookingStatusBadgeClass($booking['status']) ?>">
                                        <?= e($booking['status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <?php if ($canCancel): ?>
                                        <form method="POST" action="cancel_booking.php" class="d-inline"
                                              onsubmit="return confirm('Are you sure you want to cancel booking #<?= (int) $booking['id'] ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-x-circle me-1"></i> Cancel
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted small">&mdash;</span>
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

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
