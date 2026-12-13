<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$userId = (int) currentUserId();
$pageTitle = 'Book Parking Slot';
$today = date('Y-m-d');
$boundaries = getFixedTimeBoundaries();

// Fetch all parking slots for dropdown & initial lookup
$allSlots = [];
$slotsById = [];
if ($res = $conn->query('SELECT id, slot_number, vehicle_type, location, status FROM parking_slots ORDER BY slot_number ASC, id ASC')) {
    while ($row = $res->fetch_assoc()) {
        $row['id'] = (int) $row['id'];
        $row['hourly_rate'] = getHourlyRateForVehicleType((string) $row['vehicle_type']);
        $allSlots[] = $row;
        $slotsById[$row['id']] = $row;
    }
    $res->free();
}

// Fetch user's registered vehicles
$userVehicles = [];
$vehiclesById = [];
if ($vStmt = $conn->prepare('SELECT id, vehicle_number, vehicle_type, model FROM vehicles WHERE user_id = ? ORDER BY id DESC')) {
    $vStmt->bind_param('i', $userId);
    $vStmt->execute();
    $vRes = $vStmt->get_result();
    while ($vRow = $vRes->fetch_assoc()) {
        $vRow['id'] = (int) $vRow['id'];
        $userVehicles[] = $vRow;
        $vehiclesById[$vRow['id']] = $vRow;
    }
    $vStmt->close();
}

// Initial form state from GET or defaults
$selectedSlotId    = filter_input(INPUT_GET, 'slot_id', FILTER_VALIDATE_INT) ?: 0;
$selectedVehicleId = filter_input(INPUT_GET, 'vehicle_id', FILTER_VALIDATE_INT) ?: 0;
$bookingDate       = trim((string) ($_GET['date'] ?? $today));
$startTime         = trim((string) ($_GET['start_time'] ?? ''));
$endTime           = trim((string) ($_GET['end_time'] ?? ''));

if (!isValidBookingDate($bookingDate) || $bookingDate < $today) {
    $bookingDate = $today;
}

if ($selectedSlotId <= 0 || !isset($slotsById[$selectedSlotId])) {
    foreach ($allSlots as $sl) {
        if ($sl['status'] === 'Available') {
            $selectedSlotId = $sl['id'];
            break;
        }
    }
    if ($selectedSlotId <= 0 && !empty($allSlots)) {
        $selectedSlotId = $allSlots[0]['id'];
    }
}

// Pre-select a matching vehicle type if user has not specified one
if ($selectedVehicleId <= 0 && !empty($userVehicles)) {
    $targetType = isset($slotsById[$selectedSlotId]) ? strtolower($slotsById[$selectedSlotId]['vehicle_type']) : '';
    foreach ($userVehicles as $uv) {
        if ($targetType !== '' && strtolower($uv['vehicle_type']) === $targetType) {
            $selectedVehicleId = $uv['id'];
            break;
        }
    }
    if ($selectedVehicleId <= 0) {
        $selectedVehicleId = $userVehicles[0]['id'];
    }
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $selectedSlotId    = filter_input(INPUT_POST, 'slot_id', FILTER_VALIDATE_INT) ?: 0;
        $selectedVehicleId = filter_input(INPUT_POST, 'vehicle_id', FILTER_VALIDATE_INT) ?: 0;
        $bookingDate       = trim((string) ($_POST['booking_date'] ?? ''));
        $startTime         = trim((string) ($_POST['start_time'] ?? ''));
        $endTime           = trim((string) ($_POST['end_time'] ?? ''));

        if ($selectedSlotId <= 0) {
            $errors[] = 'Please select a parking slot.';
        }

        if ($selectedVehicleId <= 0) {
            $errors[] = 'Please select one of your registered vehicles.';
        } elseif (!isset($vehiclesById[$selectedVehicleId])) {
            $errors[] = 'Selected vehicle was not found or does not belong to your account.';
        }

        $dateTimeErrors = validateBookingDateTime($bookingDate, $startTime, $endTime);
        if (!empty($dateTimeErrors)) {
            $errors = array_merge($errors, $dateTimeErrors);
        }

        if (empty($errors)) {
            $startHis = normalizeTimeToHis($startTime);
            $endHis   = normalizeTimeToHis($endTime);

            try {
                $conn->begin_transaction();

                // Lock slot row so concurrent bookings for the same slot are serialized
                $slotStmt = $conn->prepare(
                    'SELECT id, slot_number, vehicle_type, location, status
                     FROM parking_slots
                     WHERE id = ?
                     LIMIT 1
                     FOR UPDATE'
                );
                if (!$slotStmt) {
                    throw new RuntimeException('Unable to verify parking slot right now.');
                }
                $slotStmt->bind_param('i', $selectedSlotId);
                $slotStmt->execute();
                $lockedSlot = $slotStmt->get_result()->fetch_assoc();
                $slotStmt->close();

                if (!$lockedSlot) {
                    $conn->rollback();
                    $errors[] = 'The selected parking slot does not exist.';
                } elseif ($lockedSlot['status'] !== 'Available') {
                    $conn->rollback();
                    $errors[] = 'Slot ' . $lockedSlot['slot_number'] . ' is currently ' . $lockedSlot['status'] . ' and cannot be booked.';
                } else {
                    // Verify vehicle ownership inside transaction as well
                    $vehStmt = $conn->prepare('SELECT id FROM vehicles WHERE id = ? AND user_id = ? LIMIT 1');
                    if (!$vehStmt) {
                        throw new RuntimeException('Unable to verify vehicle ownership.');
                    }
                    $vehStmt->bind_param('ii', $selectedVehicleId, $userId);
                    $vehStmt->execute();
                    $vehRow = $vehStmt->get_result()->fetch_assoc();
                    $vehStmt->close();

                    if (!$vehRow) {
                        $conn->rollback();
                        $errors[] = 'Invalid vehicle selected.';
                    } else {
                        // Server-side overlap check before saving
                        $overlapStmt = $conn->prepare(
                            "SELECT id, start_time, end_time
                             FROM bookings
                             WHERE slot_id = ?
                               AND booking_date = ?
                               AND status IN ('Pending', 'Confirmed', 'Active')
                               AND start_time < ?
                               AND end_time > ?
                             LIMIT 1
                             FOR UPDATE"
                        );
                        if (!$overlapStmt) {
                            throw new RuntimeException('Unable to verify slot availability.');
                        }
                        $overlapStmt->bind_param('isss', $selectedSlotId, $bookingDate, $endHis, $startHis);
                        $overlapStmt->execute();
                        $existingOverlap = $overlapStmt->get_result()->fetch_assoc();
                        $overlapStmt->close();

                        if ($existingOverlap) {
                            $conn->rollback();
                            $errors[] = 'This slot is already booked from '
                                . substr($existingOverlap['start_time'], 0, 5)
                                . ' to '
                                . substr($existingOverlap['end_time'], 0, 5)
                                . ' on ' . $bookingDate . '. Please pick a non-overlapping time.';
                        } else {
                            // Authoritative server-side amount calculation
                            $totalAmount = calculateBookingAmount((string) $lockedSlot['vehicle_type'], (string) $startHis, (string) $endHis);
                            $initialStatus = 'Pending';

                            $insertStmt = $conn->prepare(
                                'INSERT INTO bookings (user_id, vehicle_id, slot_id, booking_date, start_time, end_time, status, total_amount)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                            );
                            if (!$insertStmt) {
                                throw new RuntimeException('Unable to create booking record.');
                            }
                            $insertStmt->bind_param(
                                'iiissssd',
                                $userId,
                                $selectedVehicleId,
                                $selectedSlotId,
                                $bookingDate,
                                $startHis,
                                $endHis,
                                $initialStatus,
                                $totalAmount
                            );

                            if (!$insertStmt->execute()) {
                                $insertStmt->close();
                                throw new RuntimeException('Failed to save your booking. Please try again.');
                            }

                            $newBookingId = (int) $conn->insert_id;
                            $insertStmt->close();
                            $conn->commit();

                            setFlash('success', 'Booking #' . $newBookingId . ' created! Complete payment to finalize your reservation.');
                            redirectTo('user/booking_success.php?booking_id=' . $newBookingId);
                        }
                    }
                }
            } catch (Throwable $e) {
                $conn->rollback();
                $errors[] = 'Booking could not be completed. Please try again.';
            }
        }
    }
}

$activeSlot = $slotsById[$selectedSlotId] ?? null;
$bookedRanges = [];
$timeMatrix = [];
if ($activeSlot && isValidBookingDate($bookingDate) && $bookingDate >= $today) {
    $bookedRanges = getSlotBookedRanges($conn, (int) $activeSlot['id'], $bookingDate);
    $timeMatrix   = buildSlotTimeMatrix((string) $activeSlot['status'], $bookingDate, $bookedRanges);
}

$initialHours = ($startTime !== '' && $endTime !== '') ? calculateBookingDurationHours($startTime, $endTime) : 0.0;
$initialRate  = $activeSlot ? (float) $activeSlot['hourly_rate'] : 50.00;
$initialTotal = ($initialHours > 0 && $activeSlot) ? round($initialHours * $initialRate, 2) : 0.00;

$csrfToken = generateCsrfToken();
require_once __DIR__ . '/../includes/user_header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="search_slots.php" class="text-decoration-none">Search Parking Slots</a></li>
        <li class="breadcrumb-item active" aria-current="page">Book Slot</li>
    </ol>
</nav>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Book a Parking Slot</h1>
        <p class="text-muted mb-0">Select your vehicle, preferred date, and an available time window.</p>
    </div>
    <a href="search_slots.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Slot Search
    </a>
</div>

<?php if (empty($allSlots)): ?>
    <div class="alert alert-warning rounded-3">
        <i class="bi bi-exclamation-circle me-1"></i>
        No parking slots are currently configured in the system. Please check back later.
    </div>
<?php elseif (empty($userVehicles)): ?>
    <div class="card pms-card">
        <div class="card-body text-center py-5">
            <i class="bi bi-car-front fs-1 text-primary"></i>
            <h2 class="h5 fw-bold mt-3 mb-1">Register a Vehicle First</h2>
            <p class="text-muted mb-3">You need at least one registered vehicle on your account before booking a parking slot.</p>
            <a href="my_vehicles.php" class="btn pms-btn-primary px-4">
                <i class="bi bi-plus-circle me-1"></i> Add Vehicle
            </a>
        </div>
    </div>
<?php else: ?>

    <?php if ($activeSlot && $activeSlot['status'] !== 'Available'): ?>
        <div class="alert alert-warning rounded-3 mb-4" role="alert">
            <i class="bi bi-exclamation-circle-fill me-1"></i>
            Slot <strong><?= e($activeSlot['slot_number']) ?></strong> is currently marked as
            <strong><?= e($activeSlot['status']) ?></strong> and cannot be booked. Please select an available slot.
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger rounded-3 mb-4" role="alert">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Please fix the following:</div>
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <!-- Booking Form -->
        <div class="col-lg-7">
            <div class="card pms-card">
                <div class="card-header bg-white py-3 border-bottom">
                    <h2 class="h5 fw-bold mb-0"><i class="bi bi-calendar-plus me-2 text-primary"></i>Reservation Details</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="book_slot.php" id="bookingForm" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                        <div class="mb-3">
                            <label for="slot_id" class="form-label fw-semibold">Parking Slot</label>
                            <select class="form-select" id="slot_id" name="slot_id" required>
                                <option value="">-- Select Parking Slot --</option>
                                <?php foreach ($allSlots as $sl): ?>
                                    <?php $isSlotAvail = ($sl['status'] === 'Available'); ?>
                                    <option value="<?= (int) $sl['id'] ?>"
                                            data-rate="<?= e(number_format((float) $sl['hourly_rate'], 2, '.', '')) ?>"
                                            data-type="<?= e($sl['vehicle_type']) ?>"
                                            data-location="<?= e($sl['location']) ?>"
                                            data-status="<?= e($sl['status']) ?>"
                                            <?= $selectedSlotId === (int) $sl['id'] ? 'selected' : '' ?>
                                            <?= !$isSlotAvail ? 'disabled' : '' ?>>
                                        Slot <?= e($sl['slot_number']) ?> &mdash; <?= e($sl['location']) ?> (<?= e($sl['vehicle_type']) ?>, &#8377;<?= number_format((float) $sl['hourly_rate'], 0) ?>/hr)<?= !$isSlotAvail ? ' [' . e($sl['status']) . ']' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Slots marked Occupied or Maintenance are disabled and cannot be booked.</div>
                        </div>

                        <div class="mb-3">
                            <label for="vehicle_id" class="form-label fw-semibold">Select Vehicle</label>
                            <select class="form-select" id="vehicle_id" name="vehicle_id" required>
                                <option value="">-- Choose Your Vehicle --</option>
                                <?php foreach ($userVehicles as $uv): ?>
                                    <option value="<?= (int) $uv['id'] ?>"
                                            data-vtype="<?= e($uv['vehicle_type']) ?>"
                                            <?= $selectedVehicleId === (int) $uv['id'] ? 'selected' : '' ?>>
                                        <?= e($uv['vehicle_number']) ?> (<?= e($uv['vehicle_type']) ?><?= $uv['model'] ? ' - ' . e($uv['model']) : '' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div id="vehicleTypeNotice" class="form-text text-warning d-none">
                                <i class="bi bi-info-circle me-1"></i>
                                Note: Your selected vehicle type differs from this slot's designated type.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="booking_date" class="form-label fw-semibold">Booking Date</label>
                            <input type="date" class="form-control" id="booking_date" name="booking_date"
                                   value="<?= e($bookingDate) ?>" min="<?= e($today) ?>" required>
                        </div>

                        <!-- Fixed Time-Slot Quick Picker -->
                        <div class="mb-3">
                            <label class="form-label fw-semibold d-flex justify-content-between align-items-center">
                                <span>Quick Pick: Fixed 1-Hour Time Slots</span>
                                <span class="small fw-normal text-muted">Click an open slot or choose custom span below</span>
                            </label>
                            <div id="quickTimeSlotAlert" class="alert alert-warning small py-2 d-none"></div>
                            <div class="row g-2" id="quickTimeSlotGrid">
                                <?php foreach ($timeMatrix as $cell): ?>
                                    <?php
                                    $isSelectedCell = ($startTime === $cell['start'] && $endTime === $cell['end']);
                                    $btnStateClass = $cell['selectable']
                                        ? ($isSelectedCell ? 'btn-primary' : 'btn-outline-primary')
                                        : ($cell['state'] === 'booked' ? 'btn-outline-danger' : 'btn-outline-secondary');
                                    ?>
                                    <div class="col-6 col-sm-4">
                                        <button type="button"
                                                class="btn btn-sm <?= $btnStateClass ?> w-100 quick-slot-btn"
                                                data-start="<?= e($cell['start']) ?>"
                                                data-end="<?= e($cell['end']) ?>"
                                                <?= !$cell['selectable'] ? 'disabled' : '' ?>>
                                            <?= e($cell['label']) ?>
                                            <?php if (!$cell['selectable']): ?>
                                                <span class="d-block small opacity-75">(<?= e(ucfirst($cell['state'])) ?>)</span>
                                            <?php endif; ?>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-sm-6">
                                <label for="start_time" class="form-label fw-semibold">Start Time</label>
                                <select class="form-select" id="start_time" name="start_time" required>
                                    <option value="">-- Select Start --</option>
                                    <?php foreach (array_slice($boundaries, 0, -1) as $b): ?>
                                        <option value="<?= e($b) ?>" <?= $startTime === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-6">
                                <label for="end_time" class="form-label fw-semibold">End Time</label>
                                <select class="form-select" id="end_time" name="end_time" required>
                                    <option value="">-- Select End --</option>
                                    <?php foreach (array_slice($boundaries, 1) as $b): ?>
                                        <option value="<?= e($b) ?>" <?= $endTime === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div id="clientOverlapAlert" class="alert alert-danger small d-none mb-3"></div>

                        <div class="d-grid gap-2 d-sm-flex justify-content-sm-end">
                            <a href="search_slots.php" class="btn btn-outline-secondary px-4">Cancel</a>
                            <button type="submit" id="submitBookingBtn" class="btn pms-btn-primary px-4">
                                <i class="bi bi-check2-circle me-1"></i> Confirm &amp; Create Booking
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Live Pricing & Slot Summary -->
        <div class="col-lg-5">
            <div class="card pms-card mb-4">
                <div class="card-header bg-white py-3 border-bottom">
                    <h2 class="h5 fw-bold mb-0"><i class="bi bi-receipt me-2 text-primary"></i>Booking Summary</h2>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Slot</span>
                        <span class="fw-bold" id="summarySlotLabel">
                            <?= $activeSlot ? 'Slot ' . e($activeSlot['slot_number']) : 'Not Selected' ?>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Location</span>
                        <span class="fw-semibold text-end" id="summaryLocation">
                            <?= $activeSlot ? e($activeSlot['location']) : '&mdash;' ?>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Slot Vehicle Type</span>
                        <span class="badge bg-primary bg-opacity-10 text-primary align-self-center" id="summarySlotType">
                            <?= $activeSlot ? e($activeSlot['vehicle_type']) : '&mdash;' ?>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Hourly Rate</span>
                        <span class="fw-semibold" id="summaryRate">&#8377;<?= number_format($initialRate, 2) ?> / hr</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Duration</span>
                        <span class="fw-semibold" id="summaryDuration">
                            <?= $initialHours > 0 ? number_format($initialHours, 1) . ' hr(s)' : 'Select time range' ?>
                        </span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-3">
                        <span class="fs-6 fw-bold text-dark">Estimated Total</span>
                        <span class="fs-3 fw-bold text-primary" id="summaryTotal">
                            &#8377;<?= number_format($initialTotal, 2) ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="card pms-card">
                <div class="card-body small text-muted">
                    <div class="fw-bold text-dark mb-2"><i class="bi bi-shield-check text-success me-1"></i> Booking Rules</div>
                    <ul class="mb-0 ps-3">
                        <li>Bookings are saved with <strong>Pending</strong> status and verified against overlapping time slots on the server.</li>
                        <li>Past dates and already-started time windows cannot be booked.</li>
                        <li>After creating the booking, proceed to the payment page to complete your transaction.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const slotSelect = document.getElementById('slot_id');
        const vehicleSelect = document.getElementById('vehicle_id');
        const vehicleTypeNotice = document.getElementById('vehicleTypeNotice');
        const dateInput = document.getElementById('booking_date');
        const startSelect = document.getElementById('start_time');
        const endSelect = document.getElementById('end_time');
        const quickGrid = document.getElementById('quickTimeSlotGrid');
        const quickAlert = document.getElementById('quickTimeSlotAlert');
        const overlapAlert = document.getElementById('clientOverlapAlert');
        const submitBtn = document.getElementById('submitBookingBtn');

        const summarySlotLabel = document.getElementById('summarySlotLabel');
        const summaryLocation = document.getElementById('summaryLocation');
        const summarySlotType = document.getElementById('summarySlotType');
        const summaryRate = document.getElementById('summaryRate');
        const summaryDuration = document.getElementById('summaryDuration');
        const summaryTotal = document.getElementById('summaryTotal');

        let currentBookedRanges = <?= json_encode(array_map(static function (array $r): array {
            return [
                'start_time' => substr($r['start_time'], 0, 5),
                'end_time'   => substr($r['end_time'], 0, 5),
            ];
        }, $bookedRanges)) ?>;
        let currentSlotStatus = <?= json_encode($activeSlot ? $activeSlot['status'] : 'Available') ?>;
        let currentRate = <?= json_encode($initialRate) ?>;

        function escapeHtml(value) {
            const div = document.createElement('div');
            div.textContent = value == null ? '' : String(value);
            return div.innerHTML;
        }

        function checkVehicleCompatibility() {
            const slotOpt = slotSelect.options[slotSelect.selectedIndex];
            const vehOpt = vehicleSelect.options[vehicleSelect.selectedIndex];
            if (!slotOpt || !vehOpt || !slotOpt.value || !vehOpt.value) {
                vehicleTypeNotice.classList.add('d-none');
                return;
            }
            const sType = (slotOpt.dataset.type || '').toLowerCase();
            const vType = (vehOpt.dataset.vtype || '').toLowerCase();
            if (sType && vType && sType !== vType) {
                vehicleTypeNotice.classList.remove('d-none');
            } else {
                vehicleTypeNotice.classList.add('d-none');
            }
        }

        function updateSummaryAndValidate() {
            const start = startSelect.value;
            const end = endSelect.value;

            overlapAlert.classList.add('d-none');
            overlapAlert.textContent = '';

            // Highlight matching quick button
            document.querySelectorAll('.quick-slot-btn').forEach(btn => {
                if (btn.disabled) return;
                if (btn.dataset.start === start && btn.dataset.end === end) {
                    btn.classList.remove('btn-outline-primary');
                    btn.classList.add('btn-primary');
                } else {
                    btn.classList.remove('btn-primary');
                    btn.classList.add('btn-outline-primary');
                }
            });

            if (start && end) {
                const startParts = start.split(':').map(Number);
                const endParts = end.split(':').map(Number);
                const hours = ((endParts[0] * 60 + endParts[1]) - (startParts[0] * 60 + startParts[1])) / 60;

                if (hours <= 0) {
                    summaryDuration.textContent = 'Invalid time range';
                    summaryTotal.innerHTML = '&#8377;0.00';
                    overlapAlert.textContent = 'End time must be later than start time.';
                    overlapAlert.classList.remove('d-none');
                    return;
                }

                summaryDuration.textContent = hours.toFixed(1) + ' hr(s)';
                summaryTotal.innerHTML = '&#8377;' + (hours * currentRate).toFixed(2);

                if (currentSlotStatus !== 'Available') {
                    overlapAlert.textContent = 'Selected slot is currently ' + currentSlotStatus + ' and cannot be booked.';
                    overlapAlert.classList.remove('d-none');
                    return;
                }

                for (const br of currentBookedRanges) {
                    if (start < br.end_time && end > br.start_time) {
                        overlapAlert.textContent = 'Time conflict: This slot is already booked from ' + br.start_time + ' to ' + br.end_time + '.';
                        overlapAlert.classList.remove('d-none');
                        break;
                    }
                }
            } else {
                summaryDuration.textContent = 'Select time range';
                summaryTotal.innerHTML = '&#8377;0.00';
            }
        }

        async function refreshSlotAvailability() {
            const slotId = slotSelect.value;
            const dateVal = dateInput.value;

            quickAlert.classList.add('d-none');
            quickAlert.textContent = '';

            const opt = slotSelect.options[slotSelect.selectedIndex];
            if (opt && opt.value) {
                currentRate = parseFloat(opt.dataset.rate || '50');
                currentSlotStatus = opt.dataset.status || 'Available';
                summarySlotLabel.textContent = opt.text.split('—')[0].trim();
                summaryLocation.textContent = opt.dataset.location || '—';
                summarySlotType.textContent = opt.dataset.type || '—';
                summaryRate.innerHTML = '&#8377;' + currentRate.toFixed(2) + ' / hr';
            }

            checkVehicleCompatibility();

            if (!slotId || !dateVal) {
                updateSummaryAndValidate();
                return;
            }

            try {
                const resp = await fetch('get_slots.php?slot_id=' + encodeURIComponent(slotId) + '&date=' + encodeURIComponent(dateVal), {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await resp.json();

                if (!resp.ok || !data.success) {
                    quickAlert.textContent = data.message || 'Unable to load availability.';
                    quickAlert.classList.remove('d-none');
                    quickGrid.innerHTML = '';
                    currentBookedRanges = [];
                    updateSummaryAndValidate();
                    return;
                }

                currentBookedRanges = Array.isArray(data.booked_ranges) ? data.booked_ranges : [];
                currentSlotStatus = data.slot.status;
                currentRate = Number(data.slot.hourly_rate || 50);

                const cells = Array.isArray(data.time_slots) ? data.time_slots : [];
                quickGrid.innerHTML = cells.map(cell => {
                    const isSelected = (startSelect.value === cell.start && endSelect.value === cell.end);
                    let btnClass = 'btn-outline-secondary';
                    if (cell.selectable) {
                        btnClass = isSelected ? 'btn-primary' : 'btn-outline-primary';
                    } else if (cell.state === 'booked') {
                        btnClass = 'btn-outline-danger';
                    }
                    const stateTag = !cell.selectable
                        ? `<span class="d-block small opacity-75">(${escapeHtml(cell.state.charAt(0).toUpperCase() + cell.state.slice(1))})</span>`
                        : '';

                    return `
                        <div class="col-6 col-sm-4">
                            <button type="button"
                                    class="btn btn-sm ${btnClass} w-100 quick-slot-btn"
                                    data-start="${escapeHtml(cell.start)}"
                                    data-end="${escapeHtml(cell.end)}"
                                    ${!cell.selectable ? 'disabled' : ''}>
                                ${escapeHtml(cell.label)}
                                ${stateTag}
                            </button>
                        </div>`;
                }).join('');

                bindQuickButtons();
                updateSummaryAndValidate();
            } catch (err) {
                quickAlert.textContent = 'Could not refresh live time slots.';
                quickAlert.classList.remove('d-none');
            }
        }

        function bindQuickButtons() {
            document.querySelectorAll('.quick-slot-btn').forEach(btn => {
                btn.addEventListener('click', function () {
                    if (this.disabled) return;
                    startSelect.value = this.dataset.start;
                    endSelect.value = this.dataset.end;
                    updateSummaryAndValidate();
                });
            });
        }

        slotSelect.addEventListener('change', refreshSlotAvailability);
        dateInput.addEventListener('change', refreshSlotAvailability);
        vehicleSelect.addEventListener('change', checkVehicleCompatibility);
        startSelect.addEventListener('change', updateSummaryAndValidate);
        endSelect.addEventListener('change', updateSummaryAndValidate);

        bindQuickButtons();
        checkVehicleCompatibility();
        updateSummaryAndValidate();
    })();
    </script>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
