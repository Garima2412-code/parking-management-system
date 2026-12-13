<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$userId = (int) currentUserId();
$bookingId = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
if (!$bookingId) {
    $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
}

if (!$bookingId || $bookingId <= 0) {
    setFlash('danger', 'Invalid booking selected for payment.');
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
    setFlash('danger', 'Unable to load booking for payment.');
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

if (in_array($booking['status'], ['Cancelled', 'Completed'], true)) {
    setFlash('warning', 'Payment is not allowed for ' . strtolower($booking['status']) . ' bookings.');
    redirectTo('user/my_bookings.php');
}

// Check if already paid
$paidCheck = $conn->prepare(
    "SELECT id FROM payments WHERE booking_id = ? AND payment_status = 'Paid' LIMIT 1"
);
if ($paidCheck) {
    $paidCheck->bind_param('i', $bookingId);
    $paidCheck->execute();
    $existingPaid = $paidCheck->get_result()->fetch_assoc();
    $paidCheck->close();

    if ($existingPaid) {
        setFlash('info', 'This booking has already been paid.');
        redirectTo('user/payment_success.php?booking_id=' . $bookingId . '&payment_id=' . (int) $existingPaid['id']);
    }
}

$paymentMethods = getAllowedPaymentMethods();
$selectedMethod = trim((string) ($_POST['payment_method'] ?? 'UPI'));
if (!array_key_exists($selectedMethod, $paymentMethods)) {
    $selectedMethod = 'UPI';
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    } else {
        $submittedMethod = trim((string) ($_POST['payment_method'] ?? ''));

        if ($submittedMethod === '' || !array_key_exists($submittedMethod, $paymentMethods)) {
            $errors[] = 'Please select a valid payment method.';
        } else {
            $selectedMethod = $submittedMethod;
        }

        if (empty($errors)) {
            try {
                $conn->begin_transaction();

                // Lock booking row to prevent concurrent double payments
                $lockBooking = $conn->prepare(
                    'SELECT id, total_amount, status FROM bookings WHERE id = ? AND user_id = ? LIMIT 1 FOR UPDATE'
                );
                if (!$lockBooking) {
                    throw new RuntimeException('Unable to lock booking record.');
                }
                $lockBooking->bind_param('ii', $bookingId, $userId);
                $lockBooking->execute();
                $lockedRow = $lockBooking->get_result()->fetch_assoc();
                $lockBooking->close();

                if (!$lockedRow || in_array($lockedRow['status'], ['Cancelled', 'Completed'], true)) {
                    $conn->rollback();
                    $errors[] = 'This booking is no longer eligible for payment.';
                } else {
                    $dupStmt = $conn->prepare(
                        "SELECT id FROM payments WHERE booking_id = ? AND payment_status = 'Paid' LIMIT 1 FOR UPDATE"
                    );
                    if (!$dupStmt) {
                        throw new RuntimeException('Unable to check payment status.');
                    }
                    $dupStmt->bind_param('i', $bookingId);
                    $dupStmt->execute();
                    $dupRow = $dupStmt->get_result()->fetch_assoc();
                    $dupStmt->close();

                    if ($dupRow) {
                        $conn->rollback();
                        redirectTo('user/payment_success.php?booking_id=' . $bookingId . '&payment_id=' . (int) $dupRow['id']);
                    }

                    $payAmount = (float) $lockedRow['total_amount'];
                    $payStatus = 'Paid';

                    $insertPay = $conn->prepare(
                        'INSERT INTO payments (booking_id, amount, payment_method, payment_status, payment_date)
                         VALUES (?, ?, ?, ?, NOW())'
                    );
                    if (!$insertPay) {
                        throw new RuntimeException('Unable to record payment.');
                    }
                    $insertPay->bind_param('idss', $bookingId, $payAmount, $selectedMethod, $payStatus);

                    if (!$insertPay->execute()) {
                        $insertPay->close();
                        throw new RuntimeException('Payment processing failed.');
                    }

                    $newPaymentId = (int) $insertPay->insert_id;
                    $insertPay->close();
                    $conn->commit();

                    setFlash('success', 'Payment of ₹' . number_format($payAmount, 2) . ' completed successfully!');
                    redirectTo('user/payment_success.php?booking_id=' . $bookingId . '&payment_id=' . $newPaymentId);
                }
            } catch (Throwable $e) {
                $conn->rollback();
                $errors[] = 'Unable to process payment right now. Please try again.';
            }
        }
    }
}

$durationHours = calculateBookingDurationHours((string) $booking['start_time'], (string) $booking['end_time']);
$hourlyRate    = getHourlyRateForVehicleType((string) $booking['slot_vehicle_type']);
$csrfToken     = generateCsrfToken();
$pageTitle     = 'Payment for Booking #' . $booking['id'];

require_once __DIR__ . '/../includes/user_header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="my_bookings.php" class="text-decoration-none">My Bookings</a></li>
        <li class="breadcrumb-item active" aria-current="page">Payment (#BK-<?= (int) $booking['id'] ?>)</li>
    </ol>
</nav>

<div class="mb-4">
    <h1 class="h3 fw-bold mb-1">Complete Your Payment</h1>
    <p class="text-muted mb-0">Choose a payment method to finalize reservation <strong>#BK-<?= (int) $booking['id'] ?></strong>.</p>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger rounded-3 mb-4" role="alert">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Payment Method Form -->
    <div class="col-lg-7">
        <div class="card pms-card">
            <div class="card-header bg-white py-3 border-bottom">
                <h2 class="h5 fw-bold mb-0"><i class="bi bi-wallet2 me-2 text-primary"></i>Select Payment Method</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="payment.php" id="paymentForm">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">

                    <div class="d-grid gap-3 mb-4">
                        <?php foreach ($paymentMethods as $methodKey => $methodMeta): ?>
                            <?php $inputId = 'pm_' . preg_replace('/[^a-z0-9]/i', '_', strtolower($methodKey)); ?>
                            <label for="<?= e($inputId) ?>"
                                   class="border rounded-3 p-3 d-flex align-items-start gap-3 cursor-pointer payment-option <?= $selectedMethod === $methodKey ? 'border-primary bg-primary bg-opacity-10' : '' ?>"
                                   style="cursor: pointer;">
                                <input class="form-check-input mt-1 payment-radio"
                                       type="radio"
                                       name="payment_method"
                                       id="<?= e($inputId) ?>"
                                       value="<?= e($methodKey) ?>"
                                       <?= $selectedMethod === $methodKey ? 'checked' : '' ?>
                                       required>
                                <div class="flex-fill">
                                    <div class="fw-bold text-dark">
                                        <i class="bi <?= e($methodMeta['icon']) ?> me-1 text-primary"></i>
                                        <?= e($methodMeta['label']) ?>
                                    </div>
                                    <div class="small text-muted"><?= e($methodMeta['description']) ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="bg-light rounded-3 p-3 mb-4 small text-muted">
                        <i class="bi bi-shield-lock-fill text-success me-1"></i>
                        Your booking amount is calculated automatically from the parking duration and slot rate.
                        Once paid, your booking remains <strong>Pending</strong> until confirmed by the parking operator.
                    </div>

                    <div class="d-flex flex-column flex-sm-row justify-content-between gap-2">
                        <a href="booking_success.php?booking_id=<?= (int) $booking['id'] ?>" class="btn btn-outline-secondary px-4">
                            <i class="bi bi-arrow-left me-1"></i> Back
                        </a>
                        <button type="submit" class="btn pms-btn-primary px-5 py-2 fw-semibold">
                            <i class="bi bi-lock-fill me-1"></i> Pay &#8377;<?= number_format((float) $booking['total_amount'], 2) ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Order Summary -->
    <div class="col-lg-5">
        <div class="card pms-card">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <h2 class="h5 fw-bold mb-0"><i class="bi bi-receipt-cutoff me-2 text-primary"></i>Booking Summary</h2>
                <span class="badge rounded-pill bg-<?= e(bookingStatusBadgeClass((string) $booking['status'])) ?>">
                    <?= e($booking['status']) ?>
                </span>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Booking ID</span>
                    <span class="fw-bold">#BK-<?= (int) $booking['id'] ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Parking Slot</span>
                    <span class="fw-semibold text-end">
                        Slot <?= e($booking['slot_number']) ?>
                        <div class="small text-muted fw-normal"><?= e($booking['location']) ?></div>
                    </span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Vehicle</span>
                    <span class="fw-semibold text-end">
                        <?= e($booking['vehicle_number']) ?>
                        <div class="small text-muted fw-normal"><?= e($booking['vehicle_type']) ?></div>
                    </span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Date</span>
                    <span class="fw-semibold"><?= e($booking['booking_date']) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Time Window</span>
                    <span class="fw-semibold">
                        <?= e(substr($booking['start_time'], 0, 5)) ?> &ndash; <?= e(substr($booking['end_time'], 0, 5)) ?>
                    </span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Rate Breakdown</span>
                    <span class="fw-semibold">
                        <?= number_format($durationHours, 1) ?> hr(s) &times; &#8377;<?= number_format($hourlyRate, 2) ?>
                    </span>
                </div>
                <div class="d-flex justify-content-between align-items-center pt-3">
                    <span class="fw-bold fs-6 text-dark">Total Payable</span>
                    <span class="fw-bold fs-3 text-primary">&#8377;<?= number_format((float) $booking['total_amount'], 2) ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const radios = document.querySelectorAll('.payment-radio');
    radios.forEach(radio => {
        radio.addEventListener('change', function () {
            document.querySelectorAll('.payment-option').forEach(opt => {
                opt.classList.remove('border-primary', 'bg-primary', 'bg-opacity-10');
            });
            if (this.checked) {
                const label = this.closest('.payment-option');
                if (label) {
                    label.classList.add('border-primary', 'bg-primary', 'bg-opacity-10');
                }
            }
        });
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
