<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$userId    = (int) currentUserId();
$bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
$paymentId = filter_input(INPUT_GET, 'payment_id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId <= 0) {
    setFlash('danger', 'Invalid booking reference.');
    redirectTo('user/my_bookings.php');
}

if ($paymentId && $paymentId > 0) {
    $stmt = $conn->prepare(
        "SELECT p.id AS payment_id, p.amount, p.payment_method, p.payment_status, p.payment_date,
                b.id AS booking_id, b.booking_date, b.start_time, b.end_time, b.status AS booking_status, b.total_amount,
                v.vehicle_number, v.vehicle_type, v.model,
                ps.slot_number, ps.location, ps.vehicle_type AS slot_vehicle_type
         FROM payments p
         INNER JOIN bookings b ON p.booking_id = b.id
         INNER JOIN vehicles v ON b.vehicle_id = v.id
         INNER JOIN parking_slots ps ON b.slot_id = ps.id
         WHERE p.id = ? AND b.id = ? AND b.user_id = ? AND p.payment_status = 'Paid'
         LIMIT 1"
    );
    $stmt->bind_param('iii', $paymentId, $bookingId, $userId);
} else {
    $stmt = $conn->prepare(
        "SELECT p.id AS payment_id, p.amount, p.payment_method, p.payment_status, p.payment_date,
                b.id AS booking_id, b.booking_date, b.start_time, b.end_time, b.status AS booking_status, b.total_amount,
                v.vehicle_number, v.vehicle_type, v.model,
                ps.slot_number, ps.location, ps.vehicle_type AS slot_vehicle_type
         FROM payments p
         INNER JOIN bookings b ON p.booking_id = b.id
         INNER JOIN vehicles v ON b.vehicle_id = v.id
         INNER JOIN parking_slots ps ON b.slot_id = ps.id
         WHERE b.id = ? AND b.user_id = ? AND p.payment_status = 'Paid'
         ORDER BY p.id DESC
         LIMIT 1"
    );
    $stmt->bind_param('ii', $bookingId, $userId);
}

if (!$stmt) {
    setFlash('danger', 'Unable to load payment receipt.');
    redirectTo('user/my_bookings.php');
}

$stmt->execute();
$receipt = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$receipt) {
    setFlash('warning', 'No completed payment record found for this booking.');
    redirectTo('user/payment.php?booking_id=' . $bookingId);
}

$durationHours = calculateBookingDurationHours((string) $receipt['start_time'], (string) $receipt['end_time']);
$pageTitle     = 'Payment Receipt #PAY-' . $receipt['payment_id'];

require_once __DIR__ . '/../includes/user_header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card pms-card overflow-hidden">
            <div class="bg-success bg-opacity-10 border-bottom border-success border-opacity-25 p-4 text-center">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success text-white mb-3"
                     style="width: 64px; height: 64px;">
                    <i class="bi bi-patch-check-fill fs-2"></i>
                </div>
                <h1 class="h3 fw-bold text-dark mb-1">Payment Successful!</h1>
                <p class="text-muted mb-0">
                    Thank you, <?= e($_SESSION['user_name'] ?? 'User') ?>. Your parking payment has been recorded.
                </p>
            </div>

            <div class="card-body p-4">
                <div class="row g-3 bg-light rounded-3 p-3 mb-4">
                    <div class="col-6 col-sm-3">
                        <div class="small text-muted">Receipt ID</div>
                        <div class="fw-bold">#PAY-<?= (int) $receipt['payment_id'] ?></div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="small text-muted">Booking Ref</div>
                        <div class="fw-bold">#BK-<?= (int) $receipt['booking_id'] ?></div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="small text-muted">Payment Status</div>
                        <span class="badge rounded-pill bg-success"><?= e($receipt['payment_status']) ?></span>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="small text-muted">Booking Status</div>
                        <span class="badge rounded-pill bg-<?= e(bookingStatusBadgeClass((string) $receipt['booking_status'])) ?>">
                            <?= e($receipt['booking_status']) ?>
                        </span>
                    </div>
                </div>

                <h2 class="h6 fw-bold text-uppercase text-muted mb-3">Payment &amp; Reservation Details</h2>
                <div class="table-responsive mb-4">
                    <table class="table table-bordered align-middle mb-0">
                        <tbody>
                            <tr>
                                <th class="bg-light w-40">Parking Slot</th>
                                <td>
                                    <span class="fw-bold">Slot <?= e($receipt['slot_number']) ?></span>
                                    <span class="text-muted small ms-1">(<?= e($receipt['location']) ?> &bull; <?= e($receipt['slot_vehicle_type']) ?>)</span>
                                </td>
                            </tr>
                            <tr>
                                <th class="bg-light">Vehicle</th>
                                <td>
                                    <span class="fw-bold"><?= e($receipt['vehicle_number']) ?></span>
                                    <span class="text-muted small ms-1">
                                        (<?= e($receipt['vehicle_type']) ?><?= $receipt['model'] ? ', ' . e($receipt['model']) : '' ?>)
                                    </span>
                                </td>
                            </tr>
                            <tr>
                                <th class="bg-light">Booking Date &amp; Time</th>
                                <td>
                                    <?= e($receipt['booking_date']) ?> &bull;
                                    <?= e(substr($receipt['start_time'], 0, 5)) ?> &ndash; <?= e(substr($receipt['end_time'], 0, 5)) ?>
                                    (<?= number_format($durationHours, 1) ?> hr(s))
                                </td>
                            </tr>
                            <tr>
                                <th class="bg-light">Payment Method</th>
                                <td><?= e($receipt['payment_method']) ?></td>
                            </tr>
                            <tr>
                                <th class="bg-light">Payment Date &amp; Time</th>
                                <td><?= e($receipt['payment_date'] ?? date('Y-m-d H:i:s')) ?></td>
                            </tr>
                            <tr>
                                <th class="bg-light">Amount Paid</th>
                                <td class="fs-5 fw-bold text-success">&#8377;<?= number_format((float) $receipt['amount'], 2) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="alert alert-info small rounded-3 mb-4">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    <?php if ($receipt['booking_status'] === 'Pending'): ?>
                        Your booking is currently <strong>Pending</strong> operator confirmation. Once confirmed, you can park at your reserved slot.
                    <?php else: ?>
                        Your booking status is currently <strong><?= e($receipt['booking_status']) ?></strong>.
                    <?php endif; ?>
                </div>

                <div class="d-flex flex-column flex-sm-row justify-content-between gap-2 pt-2 d-print-none">
                    <button type="button" onclick="window.print()" class="btn btn-outline-dark">
                        <i class="bi bi-printer me-1"></i> Print Receipt
                    </button>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="my_bookings.php" class="btn btn-outline-primary">
                            <i class="bi bi-calendar-check me-1"></i> My Bookings
                        </a>
                        <a href="search_slots.php" class="btn btn-outline-secondary">
                            <i class="bi bi-search me-1"></i> Book Another Slot
                        </a>
                        <a href="dashboard.php" class="btn pms-btn-primary">
                            <i class="bi bi-speedometer2 me-1"></i> Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
