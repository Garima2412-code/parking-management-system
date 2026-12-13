<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$pageTitle = 'Search Parking Slots';
$today = date('Y-m-d');
$boundaries = getFixedTimeBoundaries();

// Read initial GET filters
$queryParam     = trim((string) ($_GET['q'] ?? ''));
$locationParam  = trim((string) ($_GET['location'] ?? ''));
$typeParam      = trim((string) ($_GET['vehicle_type'] ?? ''));
$dateParam      = trim((string) ($_GET['date'] ?? $today));
$startParam     = trim((string) ($_GET['start_time'] ?? ''));
$endParam       = trim((string) ($_GET['end_time'] ?? ''));
$availableOnly  = (string) ($_GET['available_only'] ?? '0') === '1';

$filterErrors = [];
if ($dateParam === '' || !isValidBookingDate($dateParam)) {
    $dateParam = $today;
} elseif ($dateParam < $today) {
    $filterErrors[] = 'Past dates cannot be searched. Showing availability for today instead.';
    $dateParam = $today;
}

$hasTimeRange = ($startParam !== '' || $endParam !== '');
$startHis = null;
$endHis   = null;
$durationHours = 0.0;

if ($hasTimeRange) {
    $timeErrors = validateBookingDateTime($dateParam, $startParam, $endParam);
    if (!empty($timeErrors)) {
        $filterErrors = array_merge($filterErrors, $timeErrors);
        $hasTimeRange = false;
    } else {
        $startHis = normalizeTimeToHis($startParam);
        $endHis   = normalizeTimeToHis($endParam);
        $durationHours = calculateBookingDurationHours($startParam, $endParam);
    }
}

// Fetch filter dropdown options from database
$locations = [];
if ($locRes = $conn->query('SELECT DISTINCT location FROM parking_slots ORDER BY location ASC')) {
    while ($row = $locRes->fetch_assoc()) {
        if ($row['location'] !== '') {
            $locations[] = $row['location'];
        }
    }
    $locRes->free();
}

$vehicleTypes = [];
if ($vtRes = $conn->query('SELECT DISTINCT vehicle_type FROM parking_slots ORDER BY vehicle_type ASC')) {
    while ($row = $vtRes->fetch_assoc()) {
        if ($row['vehicle_type'] !== '') {
            $vehicleTypes[] = $row['vehicle_type'];
        }
    }
    $vtRes->free();
}

// Initial server-side query for parking slots
$sql = 'SELECT id, slot_number, vehicle_type, location, status FROM parking_slots WHERE 1=1';
$types = '';
$params = [];

if ($queryParam !== '') {
    $sql .= ' AND (slot_number LIKE ? OR location LIKE ?)';
    $like = '%' . $queryParam . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if ($locationParam !== '') {
    $sql .= ' AND location = ?';
    $types .= 's';
    $params[] = $locationParam;
}
if ($typeParam !== '') {
    $sql .= ' AND vehicle_type = ?';
    $types .= 's';
    $params[] = $typeParam;
}
$sql .= ' ORDER BY slot_number ASC, id ASC';

$slotRows = [];
if ($stmt = $conn->prepare($sql)) {
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $slotRows[] = $row;
    }
    $stmt->close();
}

// Fetch active/reserved bookings for selected date
$bookingsBySlot = [];
if ($bkStmt = $conn->prepare(
    "SELECT slot_id, start_time, end_time, status
     FROM bookings
     WHERE booking_date = ?
       AND status IN ('Pending', 'Confirmed', 'Active')
     ORDER BY start_time ASC"
)) {
    $bkStmt->bind_param('s', $dateParam);
    $bkStmt->execute();
    $bkRes = $bkStmt->get_result();
    while ($bkRow = $bkRes->fetch_assoc()) {
        $sid = (int) $bkRow['slot_id'];
        $bookingsBySlot[$sid][] = [
            'start_time' => (string) $bkRow['start_time'],
            'end_time'   => (string) $bkRow['end_time'],
            'status'     => (string) $bkRow['status'],
        ];
    }
    $bkStmt->close();
}

$displaySlots = [];
$availableCount = 0;
$unavailableCount = 0;
$maintenanceCount = 0;

foreach ($slotRows as $slot) {
    $sid = (int) $slot['id'];
    $slotStatus = (string) $slot['status'];
    $bookedRanges = $bookingsBySlot[$sid] ?? [];
    $hourlyRate = getHourlyRateForVehicleType((string) $slot['vehicle_type']);
    $matrix = buildSlotTimeMatrix($slotStatus, $dateParam, $bookedRanges);

    $openWindowCount = 0;
    foreach ($matrix as $cell) {
        if ($cell['selectable']) {
            $openWindowCount++;
        }
    }

    $isAvailable = ($slotStatus === 'Available');
    $availabilityLabel = $slotStatus;

    if ($isAvailable) {
        if ($hasTimeRange && $startHis !== null && $endHis !== null) {
            foreach ($bookedRanges as $range) {
                if (hasTimeOverlap($startHis, $endHis, $range['start_time'], $range['end_time'])) {
                    $isAvailable = false;
                    $availabilityLabel = 'Booked';
                    break;
                }
            }
            if ($isAvailable) {
                $availabilityLabel = 'Available';
            }
        } elseif ($openWindowCount === 0) {
            $isAvailable = false;
            $availabilityLabel = $dateParam === $today && date('H:i:s') >= '20:00:00'
                ? 'Closed Today'
                : 'Fully Booked';
        }
    }

    if ($slotStatus === 'Maintenance') {
        $maintenanceCount++;
    }
    if ($isAvailable) {
        $availableCount++;
    } else {
        $unavailableCount++;
    }

    if ($availableOnly && !$isAvailable) {
        continue;
    }

    $displaySlots[] = [
        'id'                 => $sid,
        'slot_number'        => $slot['slot_number'],
        'vehicle_type'       => $slot['vehicle_type'],
        'location'           => $slot['location'],
        'status'             => $slotStatus,
        'hourly_rate'        => $hourlyRate,
        'estimated_amount'   => $hasTimeRange ? round($hourlyRate * $durationHours, 2) : null,
        'is_available'       => $isAvailable,
        'availability_label' => $availabilityLabel,
        'open_windows_count' => $openWindowCount,
        'booked_ranges'      => $bookedRanges,
    ];
}

require_once __DIR__ . '/../includes/user_header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Search Parking Slots</h1>
        <p class="text-muted mb-0">Filter by slot number, location, vehicle type, date, and time to reserve your spot.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="my_vehicles.php" class="btn btn-outline-primary">
            <i class="bi bi-car-front me-1"></i> My Vehicles
        </a>
        <a href="my_bookings.php" class="btn btn-outline-secondary">
            <i class="bi bi-calendar-check me-1"></i> My Bookings
        </a>
    </div>
</div>

<?php if (!empty($filterErrors)): ?>
    <div class="alert alert-warning rounded-3 mb-4" id="serverFilterAlert" role="alert">
        <ul class="mb-0 ps-3">
            <?php foreach ($filterErrors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="alert alert-danger rounded-3 mb-4 d-none" id="ajaxFilterAlert" role="alert"></div>

<!-- Search & Filter Card -->
<div class="card pms-card mb-4">
    <div class="card-header bg-white py-3 border-bottom">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-funnel me-2 text-primary"></i>Search &amp; Availability Filters</h2>
    </div>
    <div class="card-body">
        <form id="slotSearchForm" method="GET" action="search_slots.php" class="row g-3 align-items-end">
            <div class="col-md-6 col-lg-3">
                <label for="filter_q" class="form-label fw-semibold small">Slot Number / Keyword</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="filter_q" name="q"
                           value="<?= e($queryParam) ?>" placeholder="e.g. A-01 or Basement">
                </div>
            </div>

            <div class="col-md-6 col-lg-3">
                <label for="filter_location" class="form-label fw-semibold small">Location</label>
                <select class="form-select" id="filter_location" name="location">
                    <option value="">All Locations</option>
                    <?php foreach ($locations as $loc): ?>
                        <option value="<?= e($loc) ?>" <?= $locationParam === $loc ? 'selected' : '' ?>>
                            <?= e($loc) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6 col-lg-2">
                <label for="filter_vehicle_type" class="form-label fw-semibold small">Vehicle Type</label>
                <select class="form-select" id="filter_vehicle_type" name="vehicle_type">
                    <option value="">All Types</option>
                    <?php foreach ($vehicleTypes as $vt): ?>
                        <option value="<?= e($vt) ?>" <?= $typeParam === $vt ? 'selected' : '' ?>>
                            <?= e($vt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6 col-lg-2">
                <label for="filter_date" class="form-label fw-semibold small">Date</label>
                <input type="date" class="form-control" id="filter_date" name="date"
                       value="<?= e($dateParam) ?>" min="<?= e($today) ?>">
            </div>

            <div class="col-6 col-lg-1">
                <label for="filter_start_time" class="form-label fw-semibold small">Start</label>
                <select class="form-select" id="filter_start_time" name="start_time">
                    <option value="">Any</option>
                    <?php foreach (array_slice($boundaries, 0, -1) as $b): ?>
                        <option value="<?= e($b) ?>" <?= $startParam === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-lg-1">
                <label for="filter_end_time" class="form-label fw-semibold small">End</label>
                <select class="form-select" id="filter_end_time" name="end_time">
                    <option value="">Any</option>
                    <?php foreach (array_slice($boundaries, 1) as $b): ?>
                        <option value="<?= e($b) ?>" <?= $endParam === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 pt-2 border-top mt-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="filter_available_only" name="available_only" value="1"
                           <?= $availableOnly ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="filter_available_only">
                        Show only available slots (hide occupied, maintenance, and booked)
                    </label>
                </div>
                <div class="d-flex gap-2">
                    <a href="search_slots.php" class="btn btn-outline-secondary btn-sm px-3">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Reset
                    </a>
                    <button type="submit" class="btn pms-btn-primary btn-sm px-4">
                        <i class="bi bi-search me-1"></i> Check Availability
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Summary Strip -->
<div class="row g-3 mb-4" id="slotSummaryRow">
    <div class="col-sm-4">
        <div class="card pms-card">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Matching Slots</div>
                    <div class="fs-4 fw-bold text-dark" id="summaryTotal"><?= count($slotRows) ?></div>
                </div>
                <span class="pms-stat-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-grid-3x3-gap"></i></span>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="card pms-card">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Available</div>
                    <div class="fs-4 fw-bold text-success" id="summaryAvailable"><?= $availableCount ?></div>
                </div>
                <span class="pms-stat-icon bg-success bg-opacity-10 text-success"><i class="bi bi-check-circle"></i></span>
            </div>
        </div>
    </div>
    <div class="col-sm-4">
        <div class="card pms-card">
            <div class="card-body py-3 d-flex justify-content-between align-items-center">
                <div>
                    <div class="text-muted small fw-semibold text-uppercase">Unavailable / Booked</div>
                    <div class="fs-4 fw-bold text-secondary" id="summaryUnavailable"><?= $unavailableCount ?></div>
                </div>
                <span class="pms-stat-icon bg-secondary bg-opacity-10 text-secondary"><i class="bi bi-slash-circle"></i></span>
            </div>
        </div>
    </div>
</div>

<!-- Results Grid -->
<div id="slotsResultsContainer">
    <?php if (empty($displaySlots)): ?>
        <div class="card pms-card">
            <div class="card-body text-center py-5">
                <i class="bi bi-p-circle fs-1 text-muted"></i>
                <h2 class="h5 fw-bold mt-3 mb-1">No parking slots matched your search</h2>
                <p class="text-muted mb-3">Try adjusting your filters, selecting a different time slot, or unchecking "Available only".</p>
                <a href="search_slots.php" class="btn pms-btn-primary">Reset Filters</a>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($displaySlots as $slot): ?>
                <?php
                $isAvail = $slot['is_available'];
                $badgeClass = $isAvail
                    ? 'success'
                    : ($slot['availability_label'] === 'Maintenance' ? 'warning text-dark' : 'danger');
                $detailParams = [
                    'id'   => $slot['id'],
                    'date' => $dateParam,
                ];
                $bookParams = [
                    'slot_id' => $slot['id'],
                    'date'    => $dateParam,
                ];
                if ($hasTimeRange) {
                    $detailParams['start_time'] = $startParam;
                    $detailParams['end_time']   = $endParam;
                    $bookParams['start_time']   = $startParam;
                    $bookParams['end_time']     = $endParam;
                }
                ?>
                <div class="col-md-6 col-xl-4">
                    <div class="card pms-card h-100 <?= !$isAvail ? 'opacity-75 bg-light' : '' ?>">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <span class="badge bg-primary bg-opacity-10 text-primary mb-1">
                                        <?= e($slot['vehicle_type']) ?>
                                    </span>
                                    <h2 class="h4 fw-bold mb-0 text-dark">Slot <?= e($slot['slot_number']) ?></h2>
                                </div>
                                <span class="badge rounded-pill bg-<?= $badgeClass ?> px-3 py-2">
                                    <?= e($slot['availability_label']) ?>
                                </span>
                            </div>

                            <p class="text-muted small mb-3">
                                <i class="bi bi-geo-alt-fill text-primary me-1"></i><?= e($slot['location']) ?>
                            </p>

                            <div class="bg-light rounded-3 p-3 mb-3 small">
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">Hourly Rate:</span>
                                    <span class="fw-bold text-dark">&#8377;<?= number_format((float) $slot['hourly_rate'], 2) ?> / hr</span>
                                </div>
                                <?php if ($slot['estimated_amount'] !== null): ?>
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-muted">Selected Window (<?= e($startParam) ?> - <?= e($endParam) ?>):</span>
                                        <span class="fw-bold text-primary">&#8377;<?= number_format((float) $slot['estimated_amount'], 2) ?></span>
                                    </div>
                                <?php else: ?>
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-muted">Open 1-hr Windows (<?= e($dateParam) ?>):</span>
                                        <span class="fw-semibold"><?= (int) $slot['open_windows_count'] ?> slots</span>
                                    </div>
                                <?php endif; ?>
                                <div class="d-flex justify-content-between">
                                    <span class="text-muted">Slot Condition:</span>
                                    <span class="fw-semibold"><?= e($slot['status']) ?></span>
                                </div>
                            </div>

                            <?php if (!empty($slot['booked_ranges'])): ?>
                                <div class="mb-3">
                                    <div class="small text-muted fw-semibold mb-1">Reserved on <?= e($dateParam) ?>:</div>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php foreach ($slot['booked_ranges'] as $br): ?>
                                            <span class="badge bg-secondary bg-opacity-25 text-dark">
                                                <?= e(substr($br['start_time'], 0, 5)) ?>-<?= e(substr($br['end_time'], 0, 5)) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="mt-auto d-flex gap-2 pt-2">
                                <a href="slot_details.php?<?= e(http_build_query($detailParams)) ?>"
                                   class="btn btn-outline-primary flex-fill">
                                    <i class="bi bi-info-circle me-1"></i> Details
                                </a>
                                <?php if ($isAvail): ?>
                                    <a href="book_slot.php?<?= e(http_build_query($bookParams)) ?>"
                                       class="btn pms-btn-primary flex-fill">
                                        <i class="bi bi-calendar-plus me-1"></i> Book Now
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary flex-fill" disabled>
                                        <i class="bi bi-lock me-1"></i> Unavailable
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    const form = document.getElementById('slotSearchForm');
    const qInput = document.getElementById('filter_q');
    const locationSelect = document.getElementById('filter_location');
    const typeSelect = document.getElementById('filter_vehicle_type');
    const dateInput = document.getElementById('filter_date');
    const startSelect = document.getElementById('filter_start_time');
    const endSelect = document.getElementById('filter_end_time');
    const availableOnlyCheckbox = document.getElementById('filter_available_only');
    const resultsContainer = document.getElementById('slotsResultsContainer');
    const ajaxAlert = document.getElementById('ajaxFilterAlert');
    const summaryTotal = document.getElementById('summaryTotal');
    const summaryAvailable = document.getElementById('summaryAvailable');
    const summaryUnavailable = document.getElementById('summaryUnavailable');

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function formatMoney(num) {
        return Number(num || 0).toFixed(2);
    }

    function showError(message) {
        ajaxAlert.textContent = message;
        ajaxAlert.classList.remove('d-none');
    }

    function clearError() {
        ajaxAlert.textContent = '';
        ajaxAlert.classList.add('d-none');
    }

    async function loadSlots() {
        clearError();

        const startVal = startSelect.value;
        const endVal = endSelect.value;
        if ((startVal && !endVal) || (!startVal && endVal)) {
            showError('Please select both Start Time and End Time to filter by a time window.');
            return;
        }
        if (startVal && endVal && endVal <= startVal) {
            showError('End time must be later than start time.');
            return;
        }

        const params = new URLSearchParams();
        if (qInput.value.trim()) params.set('q', qInput.value.trim());
        if (locationSelect.value) params.set('location', locationSelect.value);
        if (typeSelect.value) params.set('vehicle_type', typeSelect.value);
        if (dateInput.value) params.set('date', dateInput.value);
        if (startVal && endVal) {
            params.set('start_time', startVal);
            params.set('end_time', endVal);
        }
        if (availableOnlyCheckbox.checked) {
            params.set('available_only', '1');
        }

        try {
            const response = await fetch('get_slots.php?' + params.toString(), {
                headers: { 'Accept': 'application/json' }
            });
            const data = await response.json();

            if (!response.ok || !data.success) {
                showError(data.message || 'Unable to load parking slots.');
                return;
            }

            renderSlots(data);
        } catch (err) {
            showError('Network error while checking slot availability. Please try again.');
        }
    }

    function renderSlots(data) {
        const slots = Array.isArray(data.slots) ? data.slots : [];
        let avail = 0;
        let unavail = 0;
        slots.forEach(s => {
            if (s.is_available) avail++;
            else unavail++;
        });

        summaryTotal.textContent = slots.length;
        summaryAvailable.textContent = avail;
        summaryUnavailable.textContent = unavail;

        if (slots.length === 0) {
            resultsContainer.innerHTML = `
                <div class="card pms-card">
                    <div class="card-body text-center py-5">
                        <i class="bi bi-p-circle fs-1 text-muted"></i>
                        <h2 class="h5 fw-bold mt-3 mb-1">No parking slots matched your search</h2>
                        <p class="text-muted mb-3">Try adjusting your filters, selecting a different time slot, or unchecking "Available only".</p>
                        <a href="search_slots.php" class="btn pms-btn-primary">Reset Filters</a>
                    </div>
                </div>`;
            return;
        }

        const cardsHtml = slots.map(slot => {
            const isAvail = Boolean(slot.is_available);
            const badgeClass = isAvail
                ? 'success'
                : (slot.availability_label === 'Maintenance' ? 'warning text-dark' : 'danger');

            const detailQuery = new URLSearchParams({ id: slot.id, date: data.date });
            const bookQuery = new URLSearchParams({ slot_id: slot.id, date: data.date });
            if (data.start_time && data.end_time) {
                detailQuery.set('start_time', data.start_time);
                detailQuery.set('end_time', data.end_time);
                bookQuery.set('start_time', data.start_time);
                bookQuery.set('end_time', data.end_time);
            }

            const estimateRow = slot.estimated_amount !== null
                ? `<div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Selected Window (${escapeHtml(data.start_time)} - ${escapeHtml(data.end_time)}):</span>
                        <span class="fw-bold text-primary">&#8377;${formatMoney(slot.estimated_amount)}</span>
                   </div>`
                : `<div class="d-flex justify-content-between mb-1">
                        <span class="text-muted">Open 1-hr Windows (${escapeHtml(data.date)}):</span>
                        <span class="fw-semibold">${Number(slot.open_windows_count || 0)} slots</span>
                   </div>`;

            let bookedHtml = '';
            if (Array.isArray(slot.booked_ranges) && slot.booked_ranges.length > 0) {
                const badges = slot.booked_ranges.map(br =>
                    `<span class="badge bg-secondary bg-opacity-25 text-dark">${escapeHtml(br.start_time)}-${escapeHtml(br.end_time)}</span>`
                ).join(' ');
                bookedHtml = `
                    <div class="mb-3">
                        <div class="small text-muted fw-semibold mb-1">Reserved on ${escapeHtml(data.date)}:</div>
                        <div class="d-flex flex-wrap gap-1">${badges}</div>
                    </div>`;
            }

            const actionBtn = isAvail
                ? `<a href="book_slot.php?${bookQuery.toString()}" class="btn pms-btn-primary flex-fill">
                        <i class="bi bi-calendar-plus me-1"></i> Book Now
                   </a>`
                : `<button type="button" class="btn btn-secondary flex-fill" disabled>
                        <i class="bi bi-lock me-1"></i> Unavailable
                   </button>`;

            return `
                <div class="col-md-6 col-xl-4">
                    <div class="card pms-card h-100 ${!isAvail ? 'opacity-75 bg-light' : ''}">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <span class="badge bg-primary bg-opacity-10 text-primary mb-1">${escapeHtml(slot.vehicle_type)}</span>
                                    <h2 class="h4 fw-bold mb-0 text-dark">Slot ${escapeHtml(slot.slot_number)}</h2>
                                </div>
                                <span class="badge rounded-pill bg-${badgeClass} px-3 py-2">${escapeHtml(slot.availability_label)}</span>
                            </div>
                            <p class="text-muted small mb-3">
                                <i class="bi bi-geo-alt-fill text-primary me-1"></i>${escapeHtml(slot.location)}
                            </p>
                            <div class="bg-light rounded-3 p-3 mb-3 small">
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">Hourly Rate:</span>
                                    <span class="fw-bold text-dark">&#8377;${formatMoney(slot.hourly_rate)} / hr</span>
                                </div>
                                ${estimateRow}
                                <div class="d-flex justify-content-between">
                                    <span class="text-muted">Slot Condition:</span>
                                    <span class="fw-semibold">${escapeHtml(slot.status)}</span>
                                </div>
                            </div>
                            ${bookedHtml}
                            <div class="mt-auto d-flex gap-2 pt-2">
                                <a href="slot_details.php?${detailQuery.toString()}" class="btn btn-outline-primary flex-fill">
                                    <i class="bi bi-info-circle me-1"></i> Details
                                </a>
                                ${actionBtn}
                            </div>
                        </div>
                    </div>
                </div>`;
        }).join('');

        resultsContainer.innerHTML = `<div class="row g-3">${cardsHtml}</div>`;
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        loadSlots();
    });

    [locationSelect, typeSelect, dateInput, startSelect, endSelect, availableOnlyCheckbox].forEach(el => {
        el.addEventListener('change', loadSlots);
    });

    let debounceTimer = null;
    qInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(loadSlots, 250);
    });
})();
</script>

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
