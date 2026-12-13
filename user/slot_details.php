<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$slotId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$slotId) {
    $slotId = filter_input(INPUT_GET, 'slot_id', FILTER_VALIDATE_INT);
}

if (!$slotId || $slotId <= 0) {
    setFlash('danger', 'Invalid parking slot selected.');
    redirectTo('user/search_slots.php');
}

$stmt = $conn->prepare('SELECT id, slot_number, vehicle_type, location, status FROM parking_slots WHERE id = ? LIMIT 1');
if (!$stmt) {
    setFlash('danger', 'Unable to load slot details.');
    redirectTo('user/search_slots.php');
}
$stmt->bind_param('i', $slotId);
$stmt->execute();
$slot = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$slot) {
    setFlash('danger', 'Parking slot not found.');
    redirectTo('user/search_slots.php');
}

$today = date('Y-m-d');
$selectedDate = trim((string) ($_GET['date'] ?? $today));
$dateWarning = null;

if ($selectedDate === '' || !isValidBookingDate($selectedDate)) {
    $selectedDate = $today;
} elseif ($selectedDate < $today) {
    $dateWarning = 'Past dates cannot be booked. Displaying today\'s schedule instead.';
    $selectedDate = $today;
}

$preStart = trim((string) ($_GET['start_time'] ?? ''));
$preEnd   = trim((string) ($_GET['end_time'] ?? ''));

$bookedRanges = getSlotBookedRanges($conn, (int) $slot['id'], $selectedDate);
$timeMatrix   = buildSlotTimeMatrix((string) $slot['status'], $selectedDate, $bookedRanges);
$hourlyRate   = getHourlyRateForVehicleType((string) $slot['vehicle_type']);
$isSlotActive = ($slot['status'] === 'Available');

$pageTitle = 'Slot ' . $slot['slot_number'] . ' Details';
require_once __DIR__ . '/../includes/user_header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="dashboard.php" class="text-decoration-none">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="search_slots.php" class="text-decoration-none">Search Parking Slots</a></li>
        <li class="breadcrumb-item active" aria-current="page">Slot <?= e($slot['slot_number']) ?></li>
    </ol>
</nav>

<?php if ($dateWarning !== null): ?>
    <div class="alert alert-warning rounded-3 mb-4" role="alert">
        <?= e($dateWarning) ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Left Column: Slot Info -->
    <div class="col-lg-5">
        <div class="card pms-card h-100">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <h1 class="h5 fw-bold mb-0">
                    <i class="bi bi-p-square-fill text-primary me-2"></i>Slot <?= e($slot['slot_number']) ?>
                </h1>
                <span class="badge rounded-pill bg-<?= e(slotStatusBadgeClass((string) $slot['status'])) ?> px-3 py-2">
                    <?= e($slot['status']) ?>
                </span>
            </div>
            <div class="card-body d-flex flex-column">
                <div class="list-group list-group-flush mb-4">
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-hash me-2"></i>Slot Number</span>
                        <span class="fw-bold"><?= e($slot['slot_number']) ?></span>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-geo-alt me-2"></i>Location</span>
                        <span class="fw-semibold text-end"><?= e($slot['location']) ?></span>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-car-front me-2"></i>Vehicle Type</span>
                        <span class="badge bg-primary bg-opacity-10 text-primary"><?= e($slot['vehicle_type']) ?></span>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-currency-rupee me-2"></i>Hourly Rate</span>
                        <span class="fw-bold text-primary">&#8377;<?= number_format($hourlyRate, 2) ?> / hour</span>
                    </div>
                    <div class="list-group-item px-0 d-flex justify-content-between">
                        <span class="text-muted"><i class="bi bi-clock me-2"></i>Operating Hours</span>
                        <span class="fw-semibold">08:00 &ndash; 21:00</span>
                    </div>
                </div>

                <?php if (!$isSlotActive): ?>
                    <div class="alert alert-<?= $slot['status'] === 'Maintenance' ? 'warning' : 'danger' ?> rounded-3 small mb-4">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        This parking slot is currently marked as <strong><?= e($slot['status']) ?></strong> and cannot be booked right now.
                    </div>
                <?php endif; ?>

                <div class="mt-auto d-grid gap-2">
                    <?php if ($isSlotActive): ?>
                        <?php
                        $bookQuery = ['slot_id' => $slot['id'], 'date' => $selectedDate];
                        if ($preStart !== '' && $preEnd !== '') {
                            $bookQuery['start_time'] = $preStart;
                            $bookQuery['end_time']   = $preEnd;
                        }
                        ?>
                        <a id="bookThisSlotBtn"
                           href="book_slot.php?<?= e(http_build_query($bookQuery)) ?>"
                           class="btn pms-btn-primary py-2">
                            <i class="bi bi-calendar-plus me-1"></i> Book This Slot
                        </a>
                    <?php else: ?>
                        <button type="button" class="btn btn-secondary py-2" disabled>
                            <i class="bi bi-lock me-1"></i> Currently Unavailable for Booking
                        </button>
                    <?php endif; ?>
                    <a href="search_slots.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i> Back to Search
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Fixed Time-Slot Schedule -->
    <div class="col-lg-7">
        <div class="card pms-card h-100">
            <div class="card-header bg-white py-3 border-bottom d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                <div>
                    <h2 class="h5 fw-bold mb-0">
                        <i class="bi bi-calendar3 me-2 text-primary"></i>Daily Time-Slot Availability
                    </h2>
                    <div class="small text-muted">Select an available 1-hour window to jump straight to booking.</div>
                </div>
                <form method="GET" action="slot_details.php" class="d-flex align-items-center gap-2">
                    <input type="hidden" name="id" value="<?= (int) $slot['id'] ?>">
                    <label for="schedule_date" class="small fw-semibold text-muted mb-0">Date:</label>
                    <input type="date" class="form-control form-control-sm" id="schedule_date" name="date"
                           value="<?= e($selectedDate) ?>" min="<?= e($today) ?>">
                </form>
            </div>
            <div class="card-body">
                <div class="alert alert-danger rounded-3 small d-none" id="scheduleErrorAlert"></div>

                <div class="d-flex flex-wrap gap-3 small mb-3">
                    <span><span class="badge bg-success">&nbsp;</span> Available</span>
                    <span><span class="badge bg-danger">&nbsp;</span> Already Booked</span>
                    <span><span class="badge bg-secondary">&nbsp;</span> Past / Unavailable</span>
                </div>

                <div class="row g-2" id="timeMatrixGrid">
                    <?php foreach ($timeMatrix as $cell): ?>
                        <div class="col-6 col-md-4">
                            <?php if ($cell['selectable']): ?>
                                <?php
                                $slotUrl = 'book_slot.php?' . http_build_query([
                                    'slot_id'    => $slot['id'],
                                    'date'       => $selectedDate,
                                    'start_time' => $cell['start'],
                                    'end_time'   => $cell['end'],
                                ]);
                                ?>
                                <a href="<?= e($slotUrl) ?>"
                                   class="btn btn-outline-success w-100 text-start py-2 px-3 d-flex justify-content-between align-items-center">
                                    <span class="fw-semibold"><?= e($cell['label']) ?></span>
                                    <span class="badge bg-success">Open</span>
                                </a>
                            <?php else: ?>
                                <?php
                                $stateLabel = ucfirst($cell['state']);
                                $btnClass = $cell['state'] === 'booked' ? 'btn-outline-danger' : 'btn-outline-secondary';
                                $badgeCls = $cell['state'] === 'booked' ? 'bg-danger' : 'bg-secondary';
                                ?>
                                <button type="button" class="btn <?= $btnClass ?> w-100 text-start py-2 px-3 d-flex justify-content-between align-items-center" disabled>
                                    <span><?= e($cell['label']) ?></span>
                                    <span class="badge <?= $badgeCls ?>"><?= e($stateLabel) ?></span>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const dateInput = document.getElementById('schedule_date');
    const matrixGrid = document.getElementById('timeMatrixGrid');
    const errorAlert = document.getElementById('scheduleErrorAlert');
    const bookBtn = document.getElementById('bookThisSlotBtn');
    const slotId = <?= (int) $slot['id'] ?>;

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    dateInput.addEventListener('change', async function () {
        errorAlert.classList.add('d-none');
        errorAlert.textContent = '';

        const chosenDate = dateInput.value;
        if (!chosenDate) return;

        if (bookBtn) {
            const url = new URL(bookBtn.href, window.location.href);
            url.searchParams.set('date', chosenDate);
            bookBtn.href = url.toString();
        }

        try {
            const resp = await fetch('get_slots.php?slot_id=' + slotId + '&date=' + encodeURIComponent(chosenDate), {
                headers: { 'Accept': 'application/json' }
            });
            const data = await resp.json();

            if (!resp.ok || !data.success) {
                errorAlert.textContent = data.message || 'Unable to load schedule for the selected date.';
                errorAlert.classList.remove('d-none');
                return;
            }

            const cells = Array.isArray(data.time_slots) ? data.time_slots : [];
            matrixGrid.innerHTML = cells.map(cell => {
                if (cell.selectable) {
                    const href = 'book_slot.php?' + new URLSearchParams({
                        slot_id: slotId,
                        date: data.date,
                        start_time: cell.start,
                        end_time: cell.end
                    }).toString();

                    return `
                        <div class="col-6 col-md-4">
                            <a href="${href}" class="btn btn-outline-success w-100 text-start py-2 px-3 d-flex justify-content-between align-items-center">
                                <span class="fw-semibold">${escapeHtml(cell.label)}</span>
                                <span class="badge bg-success">Open</span>
                            </a>
                        </div>`;
                }

                const label = cell.state.charAt(0).toUpperCase() + cell.state.slice(1);
                const btnCls = cell.state === 'booked' ? 'btn-outline-danger' : 'btn-outline-secondary';
                const badgeCls = cell.state === 'booked' ? 'bg-danger' : 'bg-secondary';

                return `
                    <div class="col-6 col-md-4">
                        <button type="button" class="btn ${btnCls} w-100 text-start py-2 px-3 d-flex justify-content-between align-items-center" disabled>
                            <span>${escapeHtml(cell.label)}</span>
                            <span class="badge ${badgeCls}">${escapeHtml(label)}</span>
                        </button>
                    </div>`;
            }).join('');
        } catch (err) {
            errorAlert.textContent = 'Network error while refreshing schedule.';
            errorAlert.classList.remove('d-none');
        }
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
