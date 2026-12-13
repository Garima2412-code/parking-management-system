<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$userId = (int) currentUserId();
$bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId <= 0) {
    setFlash('danger', 'Invalid booking reference.');
    redirectTo('user/my_bookings.php');
}

$stmt = $conn->prepare(
    'SELECT b.id, b.booking_date, b.start_time, b.end_time, b.status, b.total_amount,
            v.vehicle_number, v.vehicle_type, v.model,
            ps.slot_number, ps.location, ps.vehicle_type AS slot_vehicle_type
     FROM bookings b
     INNER JOIN vehicles v ON b.vehicle_id = v.id
     INNER JOIN parking_slots ps ON b.slot_id = ps.id
     WHERE b.id = ? AND b.user_id = ?
     LIMIT 1'
);
if (!$stmt) {
    setFlash('danger', 'Unable to load booking confirmation.');
    redirectTo('user/my_bookings.php');
}
$stmt->bind_param('ii', $bookingId, $userId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    setFlash('danger', 'Booking not found or access denied.');
    redirectTo('user/my_bookings.php');
}

// Check if payment has already been completed
$paidPayment = null;
$payStmt = $conn->prepare(
    "SELECT id, amount, payment_method, payment_status, payment_date
     FROM payments
     WHERE booking_id = ? AND payment_status = 'Paid'
     ORDER BY id DESC
     LIMIT 1"
);
if ($payStmt) {
    $payStmt->bind_param('i', $bookingId);
    $payStmt->execute();
    $paidPayment = $payStmt->get_result()->fetch_assoc();
    $payStmt->close();
}

$durationHours = calculateBookingDurationHours((string) $booking['start_time'], (string) $booking['end_time']);
$hourlyRate    = getHourlyRateForVehicleType((string) $booking['slot_vehicle_type']);
$canPay        = ($paidPayment === null && !in_array($booking['status'], ['Cancelled', 'Completed'], true));

$pageTitle = 'Booking Confirmed #' . $booking['id'];
require_once __DIR__ . '/../includes/user_header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card pms-card overflow-hidden">
            <div class="bg-success bg-opacity-10 border-bottom border-success border-opacity-25 p-4 text-center">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success text-white mb-3"
                     style="width: 64px; height: 64px;">
                    <i class="bi bi-check-lg fs-2"></i>
                </div>
                <h1 class="h3 fw-bold text-dark mb-1">Booking Created Successfully!</h1>
                <p class="text-muted mb-0">
                    Your reservation reference is <strong>#BK-<?= (int) $booking['id'] ?></strong>.
                    <?= $canPay ? 'Please complete payment to proceed with operator confirmation.' : '' ?>
                </p>
            </div>

            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center bg-light rounded-3 p-3 mb-4 gap-2">
                    <div>
                        <div class="small text-muted">Booking Status</div>
                        <span class="badge rounded-pill bg-<?= e(bookingStatusBadgeClass((string) $booking['status'])) ?> px-3 py-2 mt-1">
                            <?= e($booking['status']) ?>
                        </span>
                    </div>
                    <div>
                        <div class="small text-muted">Payment Status</div>
                        <?php if ($paidPayment): ?>
                            <span class="badge rounded-pill bg-success px-3 py-2 mt-1">Paid (<?= e($paidPayment['payment_method']) ?>)</span>
                        <?php else: ?>
                            <span class="badge rounded-pill bg-warning text-dark px-3 py-2 mt-1">Pending Payment</span>
                        <?php endif; ?>
                    </div>
                    <div class="text-sm-end">
                        <div class="small text-muted">Total Payable Amount</div>
                        <div class="fs-4 fw-bold text-primary">&#8377;<?= number_format((float) $booking['total_amount'], 2) ?></div>
                    </div>
                </div>

                <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Reservation Summary</h2>
                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="small text-muted mb-1"><i class="bi bi-p-square me-1"></i> Parking Slot</div>
                            <div class="fw-bold fs-5">Slot <?= e($booking['slot_number']) ?></div>
                            <div class="small text-muted"><?= e($booking['location']) ?></div>
                            <div class="small mt-1">
                                <span class="badge bg-primary bg-opacity-10 text-primary"><?= e($booking['slot_vehicle_type']) ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="small text-muted mb-1"><i class="bi bi-car-front me-1"></i> Vehicle Details</div>
                            <div class="fw-bold fs-5"><?= e($booking['vehicle_number']) ?></div>
                            <div class="small text-muted">
                                <?= e($booking['vehicle_type']) ?><?= $booking['model'] ? ' &bull; ' . e($booking['model']) : '' ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="small text-muted mb-1"><i class="bi bi-calendar-event me-1"></i> Date</div>
                            <div class="fw-bold"><?= e($booking['booking_date']) ?></div>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="small text-muted mb-1"><i class="bi bi-clock me-1"></i> Time Window</div>
                            <div class="fw-bold">
                                <?= e(substr($booking['start_time'], 0, 5)) ?> &ndash; <?= e(substr($booking['end_time'], 0, 5)) ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="border rounded-3 p-3 h-100">
                            <div class="small text-muted mb-1"><i class="bi bi-hourglass-split me-1"></i> Duration &amp; Rate</div>
                            <div class="fw-bold">
                                <?= number_format($durationHours, 1) ?> hr(s) &times; &#8377;<?= number_format($hourlyRate, 0) ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex flex-column flex-sm-row gap-2 justify-content-between pt-3 border-top">
                    <div class="d-flex gap-2">
                        <a href="my_bookings.php" class="btn btn-outline-secondary">
                            <i class="bi bi-list-ul me-1"></i> My Bookings
                        </a>
                        <a href="search_slots.php" class="btn btn-outline-primary">
                            <i class="bi bi-search me-1"></i> Search More Slots
                        </a>
                    </div>
                    <div>
                        <?php if ($canPay): ?>
                            <a href="payment.php?booking_id=<?= (int) $booking['id'] ?>" class="btn pms-btn-primary px-4 w-100">
                                <i class="bi bi-credit-card me-1"></i> Proceed to Payment (&#8377;<?= number_format((float) $booking['total_amount'], 2) ?>)
                            </a>
                        <?php elseif ($paidPayment): ?>
                            <a href="payment_success.php?booking_id=<?= (int) $booking['id'] ?>" class="btn btn-success px-4 w-100">
                                <i class="bi bi-receipt me-1"></i> View Payment Receipt
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
