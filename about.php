<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/booking_helpers.php';

$pageTitle = 'About Us';
require_once __DIR__ . '/includes/header.php';

$rates = [
    ['type' => 'Bike / Motorcycle', 'rate' => getHourlyRateForVehicleType('Bike'), 'desc' => 'Compact two-wheeler bays near main entry gates.'],
    ['type' => 'Electric (EV)', 'rate' => getHourlyRateForVehicleType('Electric'), 'desc' => 'Dedicated eco-friendly bays for electric vehicles.'],
    ['type' => 'Car', 'rate' => getHourlyRateForVehicleType('Car'), 'desc' => 'Standard covered bays for sedans and hatchbacks.'],
    ['type' => 'SUV / Van', 'rate' => getHourlyRateForVehicleType('SUV'), 'desc' => 'Wide-clearance parking slots for larger passenger vehicles.'],
    ['type' => 'Truck / Heavy', 'rate' => getHourlyRateForVehicleType('Truck'), 'desc' => 'Designated heavy-vehicle bays in outer loading zones.'],
];
?>

<div class="row align-items-center g-4 mb-5">
    <div class="col-lg-7">
        <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill mb-2">
            About ParkSmart
        </span>
        <h1 class="h2 fw-bold mb-3">A Unified Web-Based Parking Management System</h1>
        <p class="text-muted mb-3">
            ParkSmart is an integrated smart parking platform designed to replace manual paper-log parking lots
            with real-time slot discovery, conflict-free reservations, digital payments, and coordinated gate supervision.
        </p>
        <p class="text-muted mb-4">
            Built with Core PHP, MySQL (InnoDB transactions), Bootstrap 5, and JavaScript, the system streamlines every
            step from driver onboarding and vehicle registration to operator check-in and administrative revenue tracking.
        </p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(appUrl('index.php')) ?>" class="btn pms-btn-primary">
                <i class="bi bi-house-door me-1"></i> Explore Live Availability
            </a>
            <a href="<?= e(appUrl('contact.php')) ?>" class="btn btn-outline-secondary">
                <i class="bi bi-envelope me-1"></i> Get in Touch
            </a>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card pms-card p-4 bg-white">
            <h2 class="h5 fw-bold mb-3"><i class="bi bi-layers-fill text-primary me-2"></i>System Architecture Highlights</h2>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span class="text-muted">Frontend</span>
                    <span class="fw-semibold">HTML5, CSS3, Bootstrap 5, JS</span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span class="text-muted">Backend</span>
                    <span class="fw-semibold">Core PHP 8 (Prepared Statements)</span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span class="text-muted">Database</span>
                    <span class="fw-semibold">MySQL / MariaDB (InnoDB)</span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span class="text-muted">Security</span>
                    <span class="fw-semibold">RBAC, CSRF Tokens, Bcrypt, XSS Escaping</span>
                </li>
                <li class="list-group-item px-0 d-flex justify-content-between">
                    <span class="text-muted">Operating Hours</span>
                    <span class="fw-semibold">08:00 &ndash; 21:00 Daily</span>
                </li>
            </ul>
        </div>
    </div>
</div>

<!-- Four Integrated Modules -->
<div class="mb-5">
    <div class="mb-4">
        <div class="pms-section-eyebrow mb-1">System Modules</div>
        <h2 class="h3 fw-bold">Four Integrated Role Modules</h2>
    </div>
    <div class="row g-4">
        <div class="col-md-6 col-lg-3">
            <div class="card pms-card h-100 p-4">
                <div class="pms-stat-icon bg-dark bg-opacity-10 text-dark mb-3">
                    <i class="bi bi-gear-fill"></i>
                </div>
                <h3 class="h5 fw-bold">1. Admin Module</h3>
                <p class="text-muted small mb-0">
                    Manages parking slots, monitors registered users and vehicles, oversees all bookings, and audits payment revenue.
                </p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="card pms-card h-100 p-4">
                <div class="pms-stat-icon bg-primary bg-opacity-10 text-primary mb-3">
                    <i class="bi bi-person-badge-fill"></i>
                </div>
                <h3 class="h5 fw-bold">2. User &amp; Auth Module</h3>
                <p class="text-muted small mb-0">
                    Provides secure registration, login, session protection, vehicle CRUD management, profile updates, and booking history.
                </p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="card pms-card h-100 p-4">
                <div class="pms-stat-icon bg-success bg-opacity-10 text-success mb-3">
                    <i class="bi bi-credit-card-fill"></i>
                </div>
                <h3 class="h5 fw-bold">3. Booking &amp; Payment</h3>
                <p class="text-muted small mb-0">
                    Enables live slot search, interactive hourly time matrices, overlap-safe booking transactions, and payment checkout.
                </p>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="card pms-card h-100 p-4">
                <div class="pms-stat-icon bg-info bg-opacity-10 text-info mb-3">
                    <i class="bi bi-clipboard2-check-fill"></i>
                </div>
                <h3 class="h5 fw-bold">4. Operator &amp; Public UI</h3>
                <p class="text-muted small mb-0">
                    Powers the shared responsive UI, public website, and operator gate workflow from confirmation to slot release.
                </p>
            </div>
        </div>
    </div>
</div>

<!-- Tariff Table -->
<div class="card pms-card">
    <div class="card-header bg-white py-3">
        <h2 class="h5 fw-bold mb-0"><i class="bi bi-currency-rupee text-primary me-2"></i>Standard Hourly Parking Tariffs</h2>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table pms-table mb-0">
                <thead>
                    <tr>
                        <th>Vehicle Category</th>
                        <th>Description</th>
                        <th class="text-end">Hourly Rate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rates as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($r['type']) ?></td>
                            <td class="text-muted"><?= e($r['desc']) ?></td>
                            <td class="text-end fw-bold text-primary">&#8377;<?= number_format($r['rate'], 2) ?> / hr</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
