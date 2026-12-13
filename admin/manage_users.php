
<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Only administrators can access this page
requireRole('Admin');

$adminName = $_SESSION['user_name'] ?? 'Admin';

// Search and filter values
$search = trim($_GET['search'] ?? '');
$role = trim($_GET['role'] ?? '');

$allowedRoles = ['Admin', 'User', 'Operator'];

if (!in_array($role, $allowedRoles, true)) {
    $role = '';
}

// Fetch users and their vehicles
$sql = "
    SELECT
        u.id AS user_id,
        u.name,
        u.email,
        u.phone,
        u.role,
        v.id AS vehicle_id,
        v.vehicle_number,
        v.vehicle_type,
        v.model
    FROM users u
    LEFT JOIN vehicles v ON u.id = v.user_id
    WHERE 1 = 1
";

$params = [];
$types = "";

if ($search !== '') {
    $sql .= "
        AND (
            u.name LIKE ?
            OR u.email LIKE ?
            OR u.phone LIKE ?
        )
    ";

    $searchTerm = "%" . $search . "%";

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= "sss";
}

if ($role !== '') {
    $sql .= " AND u.role = ?";
    $params[] = $role;
    $types .= "s";
}

$sql .= " ORDER BY u.id DESC, v.id ASC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Unable to fetch users: " . $conn->error);
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Group vehicles under each user
$users = [];

while ($row = $result->fetch_assoc()) {

    $userId = (int)$row['user_id'];

    if (!isset($users[$userId])) {
        $users[$userId] = [
            'id' => $userId,
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'role' => $row['role'],
            'vehicles' => []
        ];
    }

    if ($row['vehicle_id'] !== null) {
        $users[$userId]['vehicles'][] = [
            'number' => $row['vehicle_number'],
            'type' => $row['vehicle_type'],
            'model' => $row['model']
        ];
    }
}

$stmt->close();

$totalUsers = count($users);
$totalVehicles = 0;

foreach ($users as $user) {
    $totalVehicles += count($user['vehicles']);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Users | ParkSmart Admin</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <style>
        body {
            background-color: #f4f6f9;
        }

        .stat-card {
            border: none;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
        }

        .user-name {
            font-weight: 600;
        }

        .vehicle-item {
            padding: 5px 0;
            border-bottom: 1px solid #eee;
        }

        .vehicle-item:last-child {
            border-bottom: none;
        }
    </style>
</head>

<body>

<!-- NAVBAR -->

<nav class="navbar navbar-dark bg-dark px-4">

    <a href="dashboard.php" class="navbar-brand fw-bold">
        <i class="bi bi-p-square-fill me-2"></i>
        ParkSmart Admin
    </a>

    <div class="text-white">
        Welcome, <?php echo e($adminName); ?>

        <a href="../auth/logout.php"
           class="btn btn-outline-light btn-sm ms-2">
            Logout
        </a>
    </div>

</nav>

<div class="container-fluid p-4">

    <!-- PAGE HEADER -->

    <div class="d-flex justify-content-between align-items-center mb-4">

        <h2>
            <i class="bi bi-people-fill me-2"></i>
            Manage Users
        </h2>

        <a href="dashboard.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i>
            Back to Dashboard
        </a>

    </div>

    <!-- SUMMARY CARDS -->

    <div class="row g-4 mb-4">

        <div class="col-md-6">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Registered Users</h6>

                    <h2 class="fw-bold">
                        <?php echo $totalUsers; ?>
                    </h2>

                    <i class="bi bi-people-fill text-primary fs-3"></i>

                </div>
            </div>

        </div>

        <div class="col-md-6">

            <div class="card stat-card">
                <div class="card-body">

                    <h6 class="text-muted">Registered Vehicles</h6>

                    <h2 class="fw-bold">
                        <?php echo $totalVehicles; ?>
                    </h2>

                    <i class="bi bi-car-front-fill text-success fs-3"></i>

                </div>
            </div>

        </div>

    </div>

    <!-- SEARCH AND FILTER -->

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-body">

            <form method="GET" action="">

                <div class="row g-3">

                    <div class="col-md-6">

                        <label class="form-label">
                            Search Users
                        </label>

                        <input type="text"
                               name="search"
                               class="form-control"
                               placeholder="Search by name, email or phone"
                               value="<?php echo e($search); ?>">

                    </div>

                    <div class="col-md-3">

                        <label class="form-label">
                            Filter by Role
                        </label>

                        <select name="role" class="form-select">

                            <option value="">All Roles</option>

                            <option value="Admin"
                                <?php echo $role === 'Admin' ? 'selected' : ''; ?>>
                                Admin
                            </option>

                            <option value="User"
                                <?php echo $role === 'User' ? 'selected' : ''; ?>>
                                User
                            </option>

                            <option value="Operator"
                                <?php echo $role === 'Operator' ? 'selected' : ''; ?>>
                                Operator
                            </option>

                        </select>

                    </div>

                    <div class="col-md-3 d-flex align-items-end">

                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-search me-1"></i>
                            Search
                        </button>

                    </div>

                </div>

                <div class="mt-3">
                    <a href="manage_users.php"
                       class="btn btn-outline-secondary btn-sm">
                        Clear Filters
                    </a>
                </div>

            </form>

        </div>

    </div>

    <!-- USERS TABLE -->

    <div class="card shadow-sm border-0">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">
                Registered Users and Vehicles
            </h5>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">

                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Role</th>
                            <th>Registered Vehicles</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($users)): ?>

                            <?php foreach ($users as $user): ?>

                                <tr>

                                    <td>
                                        <?php echo (int)$user['id']; ?>
                                    </td>

                                    <td class="user-name">
                                        <?php echo e($user['name']); ?>
                                    </td>

                                    <td>
                                        <?php echo e($user['email']); ?>
                                    </td>

                                    <td>
                                        <?php echo e($user['phone'] ?? 'N/A'); ?>
                                    </td>

                                    <td>

                                        <?php
                                        $badgeClass = 'bg-secondary';

                                        if ($user['role'] === 'Admin') {
                                            $badgeClass = 'bg-danger';
                                        } elseif ($user['role'] === 'User') {
                                            $badgeClass = 'bg-primary';
                                        } elseif ($user['role'] === 'Operator') {
                                            $badgeClass = 'bg-warning text-dark';
                                        }
                                        ?>

                                        <span class="badge <?php echo $badgeClass; ?>">
                                            <?php echo e($user['role']); ?>
                                        </span>

                                    </td>

                                    <td>

                                        <?php if (!empty($user['vehicles'])): ?>

                                            <?php foreach ($user['vehicles'] as $vehicle): ?>

                                                <div class="vehicle-item">

                                                    <strong>
                                                        <?php echo e($vehicle['number']); ?>
                                                    </strong>

                                                    <span class="text-muted">
                                                        (<?php echo e($vehicle['type']); ?>)
                                                    </span>

                                                    <?php if (!empty($vehicle['model'])): ?>

                                                        <div class="small text-muted">
                                                            <?php echo e($vehicle['model']); ?>
                                                        </div>

                                                    <?php endif; ?>

                                                </div>

                                            <?php endforeach; ?>

                                        <?php else: ?>

                                            <span class="text-muted">
                                                No vehicles registered
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="6" class="text-center py-4">

                                    <i class="bi bi-person-x fs-2 text-muted"></i>

                                    <p class="mb-0 mt-2">
                                        No users found.
                                    </p>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
