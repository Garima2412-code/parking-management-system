<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('Operator');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/booking_helpers.php';

$pageTitle = 'Manage Bookings';

$allowedBookingStatuses = ['Pending', 'Confirmed', 'Active', 'Completed', 'Cancelled'];
$allowedPaymentStatuses = ['Paid', 'Unpaid', 'Pending', 'Failed', 'Refunded'];

$search        = trim((string) ($_GET['search'] ?? ''));
$statusFilter  = trim((string) ($_GET['status'] ?? ''));
$paymentFilter = trim((string) ($_GET['payment_status'] ?? ''));
$dateFilter    = trim((string) ($_GET['date'] ?? ''));

if ($statusFilter !== '' && !in_array($statusFilter, $allowedBookingStatuses, true)) {
    $statusFilter = '';
}
if ($paymentFilter !== '' && !in_array($paymentFilter, $allowedPaymentStatuses, true)) {
    $paymentFilter = '';
}
if ($dateFilter !== '' && !isValidBookingDate($dateFilter)) {
    $dateFilter = '';
}

$perPage = 10;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
if (!$page || $page < 1) {
    $page = 1;
}

$baseFromSql = "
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
               END AS payment_status,
               MAX(payment_method) AS payment_method
        FROM payments
        GROUP BY booking_id
    ) pay ON pay.booking_id = b.id
    WHERE 1 = 1
";

$whereSql = '';
$params = [];
$types = '';

if ($search !== '') {
    $normalizedIdSearch = ltrim(str_ireplace(['#BK-', 'BK-', '#'], '', $search));
    $like = '%' . $search . '%';

    if ($normalizedIdSearch !== '' && ctype_digit($normalizedIdSearch)) {
        $whereSql .= "
            AND (
                b.id = ?
                OR u.name LIKE ?
                OR u.email LIKE ?
                OR u.phone LIKE ?
                OR v.vehicle_number LIKE ?
                OR ps.slot_number LIKE ?
            )
        ";
        $idInt = (int) $normalizedIdSearch;
        $params[] = $idInt;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'isssss';
    } else {
        $whereSql .= "
            AND (
                CAST(b.id AS CHAR) LIKE ?
                OR u.name LIKE ?
                OR u.email LIKE ?
                OR u.phone LIKE ?
                OR v.vehicle_number LIKE ?
                OR ps.slot_number LIKE ?
            )
        ";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= 'ssssss';
    }
}

if ($statusFilter !== '') {
    $whereSql .= ' AND b.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}

if ($paymentFilter !== '') {
    $whereSql .= " AND COALESCE(pay.payment_status, 'Unpaid') = ?";
    $params[] = $paymentFilter;
    $types .= 's';
}

if ($dateFilter !== '') {
    $whereSql .= ' AND b.booking_date = ?';
    $params[] = $dateFilter;
    $types .= 's';
}

// Count total matching records
$totalRecords = 0;
$countSql = 'SELECT COUNT(*) AS cnt ' . $baseFromSql . $whereSql;
$countStmt = $conn->prepare($countSql);
if (!$countStmt) {
    die('Unable to count bookings.');
}
if (!empty($params)) {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$countRow = $countStmt->get_result()->fetch_assoc();
$totalRecords = (int) ($countRow['cnt'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int) ceil($totalRecords / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Fetch paginated booking records
$dataSql = "
    SELECT
        b.id AS booking_id,
        b.booking_date,
        b.start_time,
        b.end_time,
        b.status AS booking_status,
        b.total_amount,
        u.name AS customer_name,
        u.email AS customer_email,
        u.phone AS customer_phone,
        v.vehicle_number,
        v.vehicle_type,
        v.model AS vehicle_model,
        ps.slot_number,
        ps.location AS slot_location,
        ps.status AS slot_status,
        COALESCE(pay.payment_status, 'Unpaid') AS payment_status,
        pay.payment_method
    " . $baseFromSql . $whereSql . "
    ORDER BY b.id DESC
    LIMIT ? OFFSET ?
";

$dataStmt = $conn->prepare($dataSql);
if (!$dataStmt) {
    die('Unable to load bookings.');
}

$dataTypes = $types . 'ii';
$dataParams = array_merge($params, [$perPage, $offset]);
$dataStmt->bind_param($dataTypes, ...$dataParams);
$dataStmt->execute();
$res = $dataStmt->get_result();

$bookings = [];
while ($row = $res->fetch_assoc()) {
    $bookings[] = $row;
}
$dataStmt->close();

function bookingPaymentBadgeClass(string $status): string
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

$currentQueryParams = [];
if ($search !== '') {
    $currentQueryParams['search'] = $search;
}
if ($statusFilter !== '') {
    $currentQueryParams['status'] = $statusFilter;
}
if ($paymentFilter !== '') {
    $currentQueryParams['payment_status'] = $paymentFilter;
}
if ($dateFilter !== '') {
    $currentQueryParams['date'] = $dateFilter;
}
if ($page > 1) {
    $currentQueryParams['page'] = $page;
}
$returnQuery = http_build_query($currentQueryParams);

$buildPageUrl = static function (int $targetPage) use ($currentQueryParams): string {
    $query = $currentQueryParams;
    $query['page'] = $targetPage;
    return 'bookings.php?' . http_build_query($query);
};

$csrfToken = generateCsrfToken();
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Operator Bookings Management</h1>
        <p class="text-muted mb-0">
            Verify reservations, check in arriving vehicles, and release completed slots.
        </p>
    </div>
    <a href="<?= e(appUrl('operator/dashboard.php')) ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
    </a>
</div>

<!-- Search & Filter Form -->
<div class="card pms-card mb-4">
    <div class="card-body">
        <form method="GET" action="bookings.php" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label for="search" class="form-label pms-form-label">Search</label>
                <input type="text" class="form-control" id="search" name="search"
                       value="<?= e($search) ?>" placeholder="Booking ID, customer, vehicle, slot...">
            </div>

            <div class="col-sm-6 col-md-2">
                <label for="status" class="form-label pms-form-label">Booking Status</label>
                <select name="status" id="status" class="form-select">
                    <option value="">All Statuses</option>
                    <?php foreach ($allowedBookingStatuses as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                            <?= e($st) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-sm-6 col-md-2">
                <label for="payment_status" class="form-label pms-form-label">Payment Status</label>
                <select name="payment_status" id="payment_status" class="form-select">
                    <option value="">All Payments</option>
                    <?php foreach ($allowedPaymentStatuses as $ps): ?>
                        <option value="<?= e($ps) ?>" <?= $paymentFilter === $ps ? 'selected' : '' ?>>
                            <?= e($ps) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-sm-6 col-md-2">
                <label for="date" class="form-label pms-form-label">Booking Date</label>
                <input type="date" class="form-control" id="date" name="date" value="<?= e($dateFilter) ?>">
            </div>

            <div class="col-sm-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn pms-btn-primary flex-grow-1">
                    <i class="bi bi-funnel me-1"></i> Filter
                </button>
                <a href="bookings.php" class="btn btn-outline-secondary" title="Reset filters">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Bookings Table -->
<div class="card pms-card">
    <div class="card-header bg-white py-3 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
        <span class="fw-semibold">
            <i class="bi bi-table text-primary me-2"></i>Booking Records
        </span>
        <span class="small text-muted">
            <?php if ($totalRecords > 0): ?>
                Showing <?= $offset + 1 ?>&ndash;<?= min($offset + $perPage, $totalRecords) ?> of <?= $totalRecords ?> booking(s)
            <?php else: ?>
                0 bookings found
            <?php endif; ?>
        </span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($bookings)): ?>
            <div class="text-center py-5 px-3 text-muted">
                <i class="bi bi-calendar-x fs-1 d-block mb-2"></i>
                <h2 class="h5 fw-bold mb-1">No matching bookings found</h2>
                <p class="small mb-3">Try adjusting your search keywords or clearing active filters.</p>
                <a href="bookings.php" class="btn btn-sm btn-outline-primary">Reset Filters</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table pms-table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Booking ID</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Parking Slot</th>
                            <th>Date &amp; Time</th>
                            <th>Booking Status</th>
                            <th>Payment</th>
                            <th>Total Amount</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $bk): ?>
                            <tr>
                                <td class="fw-bold">#BK-<?= (int) $bk['booking_id'] ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($bk['customer_name']) ?></div>
                                    <div class="small text-muted"><?= e($bk['customer_email']) ?></div>
                                    <?php if (!empty($bk['customer_phone'])): ?>
                                        <div class="small text-muted"><?= e($bk['customer_phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($bk['vehicle_number']) ?></div>
                                    <div class="small text-muted">
                                        <?= e($bk['vehicle_type']) ?>
                                        <?= !empty($bk['vehicle_model']) ? ' &bull; ' . e($bk['vehicle_model']) : '' ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= e($bk['slot_number']) ?>
                                        <span class="badge bg-<?= e(slotStatusBadgeClass((string) $bk['slot_status'])) ?> ms-1">
                                            <?= e($bk['slot_status']) ?>
                                        </span>
                                    </div>
                                    <div class="small text-muted"><?= e($bk['slot_location']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($bk['booking_date']) ?></div>
                                    <div class="small text-muted">
                                        <?= e(substr((string) $bk['start_time'], 0, 5)) ?> &ndash; <?= e(substr((string) $bk['end_time'], 0, 5)) ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge rounded-pill bg-<?= e(bookingStatusBadgeClass((string) $bk['booking_status'])) ?>">
                                        <?= e($bk['booking_status']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?= e(bookingPaymentBadgeClass((string) $bk['payment_status'])) ?>">
                                        <?= e($bk['payment_status']) ?>
                                    </span>
                                    <?php if (!empty($bk['payment_method'])): ?>
                                        <div class="small text-muted mt-1"><?= e($bk['payment_method']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-bold">&#8377;<?= number_format((float) $bk['total_amount'], 2) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($bk['booking_status'] === 'Pending'): ?>
                                        <form method="POST" action="update_status.php" class="d-inline"
                                              data-confirm="Confirm booking #BK-<?= (int) $bk['booking_id'] ?>?">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int) $bk['booking_id'] ?>">
                                            <input type="hidden" name="new_status" value="Confirmed">
                                            <input type="hidden" name="return_query" value="<?= e($returnQuery) ?>">
                                            <button type="submit" class="btn btn-sm btn-primary">
                                                <i class="bi bi-check-lg me-1"></i> Confirm
                                            </button>
                                        </form>
                                    <?php elseif ($bk['booking_status'] === 'Confirmed'): ?>
                                        <form method="POST" action="update_status.php" class="d-inline"
                                              data-confirm="Mark vehicle parked for #BK-<?= (int) $bk['booking_id'] ?>? Slot <?= e($bk['slot_number']) ?> will be set to Occupied.">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int) $bk['booking_id'] ?>">
                                            <input type="hidden" name="new_status" value="Active">
                                            <input type="hidden" name="return_query" value="<?= e($returnQuery) ?>">
                                            <button type="submit" class="btn btn-sm btn-info text-dark fw-semibold">
                                                <i class="bi bi-car-front me-1"></i> Vehicle Parked
                                            </button>
                                        </form>
                                    <?php elseif ($bk['booking_status'] === 'Active'): ?>
                                        <form method="POST" action="update_status.php" class="d-inline"
                                              data-confirm="Mark booking #BK-<?= (int) $bk['booking_id'] ?> Completed and release slot <?= e($bk['slot_number']) ?>?">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int) $bk['booking_id'] ?>">
                                            <input type="hidden" name="new_status" value="Completed">
                                            <input type="hidden" name="return_query" value="<?= e($returnQuery) ?>">
                                            <button type="submit" class="btn btn-sm btn-success">
                                                <i class="bi bi-box-arrow-right me-1"></i> Complete
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted small">No action</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($totalPages > 1): ?>
        <div class="card-footer bg-white py-3">
            <nav aria-label="Bookings pagination">
                <ul class="pagination pagination-sm justify-content-center mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e($buildPageUrl(max(1, $page - 1))) ?>">Previous</a>
                    </li>
                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage   = min($totalPages, $page + 2);
                    for ($p = $startPage; $p <= $endPage; $p++):
                    ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e($buildPageUrl($p)) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="<?= e($buildPageUrl(min($totalPages, $page + 1))) ?>">Next</a>
                    </li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
