<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/booking_helpers.php';

$pageTitle = 'Smart Parking Made Simple';
$skipMainContainer = true;

// Fetch live parking slot summary from database
$slotSummary = [
    'total'       => 0,
    'available'   => 0,
    'occupied'    => 0,
    'maintenance' => 0,
];

if ($summaryRes = $conn->query(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'Available'), 0) AS available,
        COALESCE(SUM(status = 'Occupied'), 0) AS occupied,
        COALESCE(SUM(status = 'Maintenance'), 0) AS maintenance
     FROM parking_slots"
)) {
    if ($row = $summaryRes->fetch_assoc()) {
        $slotSummary['total']       = (int) ($row['total'] ?? 0);
        $slotSummary['available']   = (int) ($row['available'] ?? 0);
        $slotSummary['occupied']    = (int) ($row['occupied'] ?? 0);
        $slotSummary['maintenance'] = (int) ($row['maintenance'] ?? 0);
    }
    $summaryRes->free();
}

// Fetch availability breakdown by vehicle type
$typeBreakdown = [];
if ($typeRes = $conn->query(
    "SELECT
        vehicle_type,
        COUNT(*) AS total_count,
        COALESCE(SUM(status = 'Available'), 0) AS available_count
     FROM parking_slots
     GROUP BY vehicle_type
     ORDER BY vehicle_type ASC"
)) {
    while ($row = $typeRes->fetch_assoc()) {
        $typeBreakdown[] = [
            'vehicle_type'    => (string) $row['vehicle_type'],
            'total_count'     => (int) $row['total_count'],
            'available_count' => (int) $row['available_count'],
            'hourly_rate'     => getHourlyRateForVehicleType((string) $row['vehicle_type']),
        ];
    }
    $typeRes->free();
}

// Fetch sample available parking slots for quick preview
$availableSlots = [];
if ($availRes = $conn->query(
    "SELECT id, slot_number, vehicle_type, location, status
     FROM parking_slots
     WHERE status = 'Available'
     ORDER BY slot_number ASC, id ASC
     LIMIT 6"
)) {
    while ($row = $availRes->fetch_assoc()) {
        $row['hourly_rate'] = getHourlyRateForVehicleType((string) $row['vehicle_type']);
        $availableSlots[] = $row;
    }
    $availRes->free();
}

$loggedIn = isLoggedIn();
$role = $loggedIn ? (string) currentUserRole() : 'Guest';
$bookNowUrl = ($loggedIn && $role === 'User') ? appUrl('user/search_slots.php') : appUrl('auth/login.php');
$loginOrDashUrl = $loggedIn ? appUrl(getRoleDashboardPath($role)) : appUrl('auth/login.php');

require_once __DIR__ . '/includes/header.php';
?>

<!-- Hero Section -->
<section class="pms-hero py-5">
    <div class="container py-lg-4 position-relative">
        <div class="row align-items-center g-4">
            <div class="col-lg-7">
                <span class="badge bg-info text-dark fw-semibold px-3 py-2 rounded-pill mb-3">
                    <i class="bi bi-shield-check me-1"></i> Real-Time Smart Parking System
                </span>
                <h1 class="display-5 fw-bold mb-3">
                    Find, Book &amp; Park Without the Guesswork
                </h1>
                <p class="lead text-white-50 mb-4">
                    ParkSmart connects drivers, gate operators, and administrators in one unified platform.
                    Reserve verified parking bays in seconds, pay cashlessly, and breeze through gate check-in.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= e($bookNowUrl) ?>" class="btn btn-info text-dark fw-bold btn-lg px-4">
                        <i class="bi bi-calendar2-check me-2"></i> Book Now
                    </a>
                    <?php if (!$loggedIn): ?>
                        <a href="<?= e(appUrl('auth/login.php')) ?>" class="btn btn-outline-light btn-lg px-4">
                            <i class="bi bi-box-arrow-in-right me-2"></i> Login
                        </a>
                        <a href="<?= e(appUrl('auth/register.php')) ?>" class="btn btn-link text-white text-decoration-none btn-lg px-2">
                            Create Account <i class="bi bi-arrow-right ms-1"></i>
                        </a>
                    <?php else: ?>
                        <a href="<?= e($loginOrDashUrl) ?>" class="btn btn-outline-light btn-lg px-4">
                            <i class="bi bi-speedometer2 me-2"></i> Go to <?= e($role) ?> Dashboard
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="pms-hero-card p-4 text-white">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="fw-semibold"><i class="bi bi-broadcast text-info me-2"></i>Live Facility Status</span>
                        <span class="badge bg-success bg-opacity-75">Open 08:00 &ndash; 21:00</span>
                    </div>
                    <div class="row g-3 text-center">
                        <div class="col-6">
                            <div class="bg-white bg-opacity-10 rounded-3 p-3">
                                <div class="h2 fw-bold mb-0 text-info"><?= $slotSummary['available'] ?></div>
                                <div class="small text-white-50">Available Slots</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="bg-white bg-opacity-10 rounded-3 p-3">
                                <div class="h2 fw-bold mb-0"><?= $slotSummary['total'] ?></div>
                                <div class="small text-white-50">Total Capacity</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="bg-white bg-opacity-10 rounded-3 p-3">
                                <div class="h4 fw-bold mb-0"><?= $slotSummary['occupied'] ?></div>
                                <div class="small text-white-50">Occupied Now</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="bg-white bg-opacity-10 rounded-3 p-3">
                                <div class="h4 fw-bold mb-0">&#8377;20<span class="fs-6 fw-normal">/hr</span></div>
                                <div class="small text-white-50">Starting Tariff</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Live Database Availability Section -->
<section class="py-5">
    <div class="container">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4 gap-2">
            <div>
                <div class="pms-section-eyebrow mb-1">Live Database Snapshot</div>
                <h2 class="h3 fw-bold mb-0">Available Parking Information</h2>
            </div>
            <a href="<?= e($bookNowUrl) ?>" class="btn pms-btn-primary btn-sm px-3">
                <i class="bi bi-search me-1"></i> Search All Slots
            </a>
        </div>

        <?php if (!empty($typeBreakdown)): ?>
            <div class="row g-3 mb-4">
                <?php foreach ($typeBreakdown as $item): ?>
                    <div class="col-sm-6 col-lg-3">
                        <div class="card pms-card pms-card-hover h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <span class="badge bg-primary bg-opacity-10 text-primary px-2 py-1">
                                        <?= e($item['vehicle_type']) ?>
                                    </span>
                                    <span class="fw-bold text-dark">&#8377;<?= number_format($item['hourly_rate'], 0) ?>/hr</span>
                                </div>
                                <div class="h4 fw-bold mb-1">
                                    <?= $item['available_count'] ?>
                                    <span class="fs-6 fw-normal text-muted">/ <?= $item['total_count'] ?> open</span>
                                </div>
                                <div class="progress" style="height: 6px;">
                                    <?php
                                    $pct = $item['total_count'] > 0
                                        ? (int) round(($item['available_count'] / $item['total_count']) * 100)
                                        : 0;
                                    ?>
                                    <div class="progress-bar bg-success" role="progressbar" style="width: <?= $pct ?>%;"
                                         aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="card pms-card">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h3 class="h5 fw-bold mb-0">
                    <i class="bi bi-p-circle-fill text-success me-2"></i>Currently Available Parking Slots
                </h3>
                <span class="badge rounded-pill bg-success bg-opacity-10 text-success px-3 py-2">
                    <?= $slotSummary['available'] ?> Ready for Booking
                </span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($availableSlots)): ?>
                    <div class="text-center py-5 px-3 text-muted">
                        <i class="bi bi-p-square fs-1 d-block mb-2"></i>
                        <p class="mb-0">No available parking slots are currently listed in the database.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table pms-table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Slot Number</th>
                                    <th>Vehicle Type</th>
                                    <th>Location / Zone</th>
                                    <th>Hourly Rate</th>
                                    <th>Status</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($availableSlots as $slot): ?>
                                    <?php
                                    $slotActionUrl = ($loggedIn && $role === 'User')
                                        ? appUrl('user/book_slot.php?slot_id=' . (int) $slot['id'])
                                        : appUrl('auth/login.php');
                                    ?>
                                    <tr>
                                        <td class="fw-bold"><?= e($slot['slot_number']) ?></td>
                                        <td>
                                            <span class="badge bg-primary bg-opacity-10 text-primary">
                                                <?= e($slot['vehicle_type']) ?>
                                            </span>
                                        </td>
                                        <td><i class="bi bi-geo-alt text-muted me-1"></i><?= e($slot['location']) ?></td>
                                        <td class="fw-semibold">&#8377;<?= number_format((float) $slot['hourly_rate'], 2) ?>/hr</td>
                                        <td>
                                            <span class="badge rounded-pill bg-<?= e(slotStatusBadgeClass((string) $slot['status'])) ?>">
                                                <?= e($slot['status']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <a href="<?= e($slotActionUrl) ?>" class="btn btn-sm pms-btn-primary">
                                                Book Slot
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Parking Facilities Section -->
<section class="py-5 bg-white border-top border-bottom">
    <div class="container">
        <div class="text-center mb-5">
            <div class="pms-section-eyebrow mb-1">Designed for Every Driver</div>
            <h2 class="h3 fw-bold">Parking Facilities</h2>
            <p class="text-muted mb-0">Organized zones and digital gate operations built for safety and speed.</p>
        </div>

        <div class="row g-4">
            <div class="col-md-6 col-lg-3">
                <div class="card pms-card pms-card-hover h-100">
                    <div class="card-body p-4">
                        <div class="pms-stat-icon bg-primary bg-opacity-10 text-primary mb-3">
                            <i class="bi bi-car-front-fill"></i>
                        </div>
                        <h3 class="h5 fw-bold">Multi-Vehicle Bays</h3>
                        <p class="text-muted small mb-0">
                            Dedicated slots sized for Cars, Bikes, SUVs, and Electric vehicles across clearly marked levels.
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="card pms-card pms-card-hover h-100">
                    <div class="card-body p-4">
                        <div class="pms-stat-icon bg-success bg-opacity-10 text-success mb-3">
                            <i class="bi bi-shield-lock-fill"></i>
                        </div>
                        <h3 class="h5 fw-bold">Verified Gate Control</h3>
                        <p class="text-muted small mb-0">
                            On-site parking operators confirm reservations, log vehicle arrivals, and release slots on exit.
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="card pms-card pms-card-hover h-100">
                    <div class="card-body p-4">
                        <div class="pms-stat-icon bg-info bg-opacity-10 text-info mb-3">
                            <i class="bi bi-credit-card-2-front-fill"></i>
                        </div>
                        <h3 class="h5 fw-bold">Cashless Payments</h3>
                        <p class="text-muted small mb-0">
                            Pay via UPI, cards, net banking, or digital wallet with automatic server-side fee calculation.
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="card pms-card pms-card-hover h-100">
                    <div class="card-body p-4">
                        <div class="pms-stat-icon bg-warning bg-opacity-10 text-warning mb-3">
                            <i class="bi bi-calendar2-check-fill"></i>
                        </div>
                        <h3 class="h5 fw-bold">Overlap Protection</h3>
                        <p class="text-muted small mb-0">
                            Transactional time-slot locking prevents double bookings for the same parking bay and hour.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- How It Works Section -->
<section class="py-5">
    <div class="container">
        <div class="text-center mb-5">
            <div class="pms-section-eyebrow mb-1">Simple 4-Step Workflow</div>
            <h2 class="h3 fw-bold">How ParkSmart Works</h2>
        </div>

        <div class="row g-4">
            <div class="col-md-6 col-lg-3">
                <div class="card pms-card h-100 text-center p-4">
                    <div class="mb-3"><span class="pms-step-badge">1</span></div>
                    <h3 class="h5 fw-bold">Register &amp; Add Vehicle</h3>
                    <p class="text-muted small mb-0">
                        Create your driver account and save your vehicle registration details in seconds.
                    </p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="card pms-card h-100 text-center p-4">
                    <div class="mb-3"><span class="pms-step-badge">2</span></div>
                    <h3 class="h5 fw-bold">Search &amp; Book Slot</h3>
                    <p class="text-muted small mb-0">
                        Filter available bays by zone, date, and hourly schedule between 08:00 and 21:00.
                    </p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="card pms-card h-100 text-center p-4">
                    <div class="mb-3"><span class="pms-step-badge">3</span></div>
                    <h3 class="h5 fw-bold">Pay &amp; Get Confirmed</h3>
                    <p class="text-muted small mb-0">
                        Complete digital payment and receive confirmation from our gate operator team.
                    </p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="card pms-card h-100 text-center p-4">
                    <div class="mb-3"><span class="pms-step-badge">4</span></div>
                    <h3 class="h5 fw-bold">Park &amp; Exit Smoothly</h3>
                    <p class="text-muted small mb-0">
                        Operator marks your arrival Active and releases the slot automatically once you depart.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Benefits & CTA Section -->
<section class="py-5 bg-white border-top">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-6">
                <div class="pms-section-eyebrow mb-1">Why Choose ParkSmart</div>
                <h2 class="h3 fw-bold mb-3">Benefits for Drivers &amp; Facility Teams</h2>
                <ul class="list-unstyled d-grid gap-3 mb-0">
                    <li class="d-flex gap-3">
                        <i class="bi bi-check-circle-fill text-success fs-5"></i>
                        <div>
                            <strong>No More Circling for Spots:</strong> Check exact bay availability before you leave.
                        </div>
                    </li>
                    <li class="d-flex gap-3">
                        <i class="bi bi-check-circle-fill text-success fs-5"></i>
                        <div>
                            <strong>Transparent Hourly Rates:</strong> Exact fee previewed before confirming any reservation.
                        </div>
                    </li>
                    <li class="d-flex gap-3">
                        <i class="bi bi-check-circle-fill text-success fs-5"></i>
                        <div>
                            <strong>Accurate Occupancy Tracking:</strong> Operators keep live slot statuses synchronized with gate traffic.
                        </div>
                    </li>
                    <li class="d-flex gap-3">
                        <i class="bi bi-check-circle-fill text-success fs-5"></i>
                        <div>
                            <strong>Complete Audit Visibility:</strong> Administrators track revenue, users, vehicles, and bookings centrally.
                        </div>
                    </li>
                </ul>
            </div>
            <div class="col-lg-6">
                <div class="card pms-card bg-light border-0 p-4 p-md-5 text-center">
                    <i class="bi bi-p-square-fill text-primary display-4 mb-3"></i>
                    <h3 class="h4 fw-bold mb-2">Ready to Reserve Your Parking Space?</h3>
                    <p class="text-muted mb-4">
                        Sign in to access your dashboard or register as a new driver to book your next parking slot.
                    </p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="<?= e($bookNowUrl) ?>" class="btn pms-btn-primary px-4">
                            <i class="bi bi-calendar-check me-1"></i> Book Now
                        </a>
                        <a href="<?= e($loginOrDashUrl) ?>" class="btn btn-outline-dark px-4">
                            <?= $loggedIn ? 'Open Dashboard' : 'Login' ?>
                        </a>
                        <a href="<?= e(appUrl('contact.php')) ?>" class="btn btn-outline-secondary px-4">
                            Contact Support
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
