<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Authentication required. Please log in again.',
        'slots'   => [],
    ]);
    exit;
}

if (currentUserRole() !== 'User') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Access denied.',
        'slots'   => [],
    ]);
    exit;
}

$today   = date('Y-m-d');
$nowTime = date('H:i:s');

$dateParam      = trim((string) ($_GET['date'] ?? $today));
$startParam     = trim((string) ($_GET['start_time'] ?? ''));
$endParam       = trim((string) ($_GET['end_time'] ?? ''));
$queryParam     = trim((string) ($_GET['q'] ?? ($_GET['slot_number'] ?? '')));
$locationParam  = trim((string) ($_GET['location'] ?? ''));
$typeParam      = trim((string) ($_GET['vehicle_type'] ?? ''));
$availableOnly  = (string) ($_GET['available_only'] ?? '0') === '1';
$slotIdParam    = filter_input(INPUT_GET, 'slot_id', FILTER_VALIDATE_INT);

if ($dateParam === '') {
    $dateParam = $today;
}

if (!isValidBookingDate($dateParam)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid date format. Expected YYYY-MM-DD.',
        'slots'   => [],
    ]);
    exit;
}

if ($dateParam < $today) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Past dates cannot be selected. Please choose today or a future date.',
        'slots'   => [],
    ]);
    exit;
}

$hasTimeRange = ($startParam !== '' || $endParam !== '');
$startHis = null;
$endHis   = null;
$durationHours = 0.0;

if ($hasTimeRange) {
    $timeErrors = validateBookingDateTime($dateParam, $startParam, $endParam);
    if (!empty($timeErrors)) {
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => $timeErrors[0],
            'errors'  => $timeErrors,
            'slots'   => [],
        ]);
        exit;
    }
    $startHis = normalizeTimeToHis($startParam);
    $endHis   = normalizeTimeToHis($endParam);
    $durationHours = calculateBookingDurationHours($startParam, $endParam);
}

// Single-slot time-slot matrix mode (used by book_slot.php and slot_details.php)
if ($slotIdParam && $slotIdParam > 0) {
    $slotStmt = $conn->prepare('SELECT id, slot_number, vehicle_type, location, status FROM parking_slots WHERE id = ? LIMIT 1');
    if (!$slotStmt) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to load slot details.']);
        exit;
    }
    $slotStmt->bind_param('i', $slotIdParam);
    $slotStmt->execute();
    $slotRow = $slotStmt->get_result()->fetch_assoc();
    $slotStmt->close();

    if (!$slotRow) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Parking slot not found.']);
        exit;
    }

    $bookedRanges = getSlotBookedRanges($conn, (int) $slotRow['id'], $dateParam);
    $matrix = buildSlotTimeMatrix((string) $slotRow['status'], $dateParam, $bookedRanges);
    $hourlyRate = getHourlyRateForVehicleType((string) $slotRow['vehicle_type']);

    $isRangeAvailable = ($slotRow['status'] === 'Available');
    $rangeReason = $slotRow['status'] === 'Available'
        ? 'Available'
        : 'Slot is currently ' . $slotRow['status'];

    if ($isRangeAvailable && $hasTimeRange && $startHis !== null && $endHis !== null) {
        foreach ($bookedRanges as $range) {
            if (hasTimeOverlap($startHis, $endHis, $range['start_time'], $range['end_time'])) {
                $isRangeAvailable = false;
                $rangeReason = 'Already booked during selected time';
                break;
            }
        }
    }

    echo json_encode([
        'success'            => true,
        'date'               => $dateParam,
        'slot'               => [
            'id'           => (int) $slotRow['id'],
            'slot_number'  => $slotRow['slot_number'],
            'vehicle_type' => $slotRow['vehicle_type'],
            'location'     => $slotRow['location'],
            'status'       => $slotRow['status'],
            'hourly_rate'  => $hourlyRate,
        ],
        'is_range_available' => $isRangeAvailable,
        'range_reason'       => $rangeReason,
        'booked_ranges'      => array_map(static function (array $r): array {
            return [
                'start_time' => substr($r['start_time'], 0, 5),
                'end_time'   => substr($r['end_time'], 0, 5),
                'status'     => $r['status'],
            ];
        }, $bookedRanges),
        'time_slots'         => $matrix,
    ]);
    exit;
}

// Slot search/list mode
$sql = 'SELECT id, slot_number, vehicle_type, location, status FROM parking_slots WHERE 1=1';
$types = '';
$params = [];

if ($queryParam !== '') {
    $sql .= ' AND (slot_number LIKE ? OR location LIKE ?)';
    $likeQuery = '%' . $queryParam . '%';
    $types .= 'ss';
    $params[] = $likeQuery;
    $params[] = $likeQuery;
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

$slotStmt = $conn->prepare($sql);
if (!$slotStmt) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to query parking slots.',
        'slots'   => [],
    ]);
    exit;
}

if ($types !== '') {
    $slotStmt->bind_param($types, ...$params);
}

$slotStmt->execute();
$slotRes = $slotStmt->get_result();
$slotRows = [];
while ($row = $slotRes->fetch_assoc()) {
    $slotRows[] = $row;
}
$slotStmt->close();

// Load all active/pending/confirmed bookings for the target date in one query
$bookingsBySlot = [];
$bkStmt = $conn->prepare(
    "SELECT slot_id, start_time, end_time, status
     FROM bookings
     WHERE booking_date = ?
       AND status IN ('Pending', 'Confirmed', 'Active')
     ORDER BY start_time ASC"
);
if ($bkStmt) {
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

$resultSlots = [];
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
            $availabilityLabel = $dateParam === $today && $nowTime >= '20:00:00'
                ? 'Closed Today'
                : 'Fully Booked';
        }
    }

    if ($availableOnly && !$isAvailable) {
        continue;
    }

    $resultSlots[] = [
        'id'                  => $sid,
        'slot_number'         => $slot['slot_number'],
        'vehicle_type'        => $slot['vehicle_type'],
        'location'            => $slot['location'],
        'status'              => $slotStatus,
        'hourly_rate'         => $hourlyRate,
        'estimated_amount'    => $hasTimeRange ? round($hourlyRate * $durationHours, 2) : null,
        'is_available'        => $isAvailable,
        'availability_label'  => $availabilityLabel,
        'open_windows_count'  => $openWindowCount,
        'booked_ranges'       => array_map(static function (array $r): array {
            return [
                'start_time' => substr($r['start_time'], 0, 5),
                'end_time'   => substr($r['end_time'], 0, 5),
            ];
        }, $bookedRanges),
    ];
}

echo json_encode([
    'success'        => true,
    'date'           => $dateParam,
    'start_time'     => $hasTimeRange ? substr((string) $startHis, 0, 5) : '',
    'end_time'       => $hasTimeRange ? substr((string) $endHis, 0, 5) : '',
    'duration_hours' => $durationHours,
    'count'          => count($resultSlots),
    'slots'          => $resultSlots,
]);
