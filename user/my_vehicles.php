<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';

$userId = (int) currentUserId();
$pageTitle = 'My Vehicles';

$supportedTypes = ['Car', 'Motorcycle', 'SUV', 'Truck', 'Van', 'Electric'];
$errors = [];
$editVehicle = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirectTo('user/my_vehicles.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add') {
        $vehicleNumber = strtoupper(trim((string) ($_POST['vehicle_number'] ?? '')));
        $vehicleType   = trim((string) ($_POST['vehicle_type'] ?? ''));
        $model         = trim((string) ($_POST['model'] ?? ''));

        if ($vehicleNumber === '') {
            $errors[] = 'Vehicle number is required.';
        } elseif (mb_strlen($vehicleNumber) > 30 || !preg_match('/^[A-Z0-9\-\s]{2,30}$/', $vehicleNumber)) {
            $errors[] = 'Please enter a valid vehicle number (2-30 alphanumeric characters, spaces, or hyphens).';
        }

        if ($vehicleType === '' || !in_array($vehicleType, $supportedTypes, true)) {
            $errors[] = 'Please select a valid vehicle type.';
        }

        if (mb_strlen($model) > 100) {
            $errors[] = 'Vehicle model must not exceed 100 characters.';
        }

        if (empty($errors)) {
            $dupStmt = $conn->prepare('SELECT id FROM vehicles WHERE user_id = ? AND vehicle_number = ? LIMIT 1');
            if ($dupStmt) {
                $dupStmt->bind_param('is', $userId, $vehicleNumber);
                $dupStmt->execute();
                $dupStmt->store_result();
                if ($dupStmt->num_rows > 0) {
                    $errors[] = 'You have already registered a vehicle with this number.';
                }
                $dupStmt->close();
            }
        }

        if (empty($errors)) {
            $stmt = $conn->prepare('INSERT INTO vehicles (user_id, vehicle_number, vehicle_type, model) VALUES (?, ?, ?, ?)');
            if ($stmt) {
                $stmt->bind_param('isss', $userId, $vehicleNumber, $vehicleType, $model);
                if ($stmt->execute()) {
                    $stmt->close();
                    setFlash('success', 'Vehicle ' . $vehicleNumber . ' added successfully.');
                    redirectTo('user/my_vehicles.php');
                }
                $stmt->close();
            }
            $errors[] = 'Unable to add vehicle. Please try again.';
        }
    } elseif ($action === 'edit') {
        $vehicleId     = filter_input(INPUT_POST, 'vehicle_id', FILTER_VALIDATE_INT);
        $vehicleNumber = strtoupper(trim((string) ($_POST['vehicle_number'] ?? '')));
        $vehicleType   = trim((string) ($_POST['vehicle_type'] ?? ''));
        $model         = trim((string) ($_POST['model'] ?? ''));

        if (!$vehicleId || $vehicleId <= 0) {
            $errors[] = 'Invalid vehicle selected.';
        }

        if ($vehicleNumber === '') {
            $errors[] = 'Vehicle number is required.';
        } elseif (mb_strlen($vehicleNumber) > 30 || !preg_match('/^[A-Z0-9\-\s]{2,30}$/', $vehicleNumber)) {
            $errors[] = 'Please enter a valid vehicle number (2-30 alphanumeric characters, spaces, or hyphens).';
        }

        if ($vehicleType === '' || !in_array($vehicleType, $supportedTypes, true)) {
            $errors[] = 'Please select a valid vehicle type.';
        }

        if (mb_strlen($model) > 100) {
            $errors[] = 'Vehicle model must not exceed 100 characters.';
        }

        if (empty($errors)) {
            // Verify ownership
            $ownStmt = $conn->prepare('SELECT id FROM vehicles WHERE id = ? AND user_id = ? LIMIT 1');
            if ($ownStmt) {
                $ownStmt->bind_param('ii', $vehicleId, $userId);
                $ownStmt->execute();
                $ownStmt->store_result();
                if ($ownStmt->num_rows === 0) {
                    $errors[] = 'Vehicle not found or you do not have permission to edit it.';
                }
                $ownStmt->close();
            }
        }

        if (empty($errors)) {
            $dupStmt = $conn->prepare('SELECT id FROM vehicles WHERE user_id = ? AND vehicle_number = ? AND id != ? LIMIT 1');
            if ($dupStmt) {
                $dupStmt->bind_param('isi', $userId, $vehicleNumber, $vehicleId);
                $dupStmt->execute();
                $dupStmt->store_result();
                if ($dupStmt->num_rows > 0) {
                    $errors[] = 'Another vehicle with this number is already registered to your account.';
                }
                $dupStmt->close();
            }
        }

        if (empty($errors)) {
            $updStmt = $conn->prepare('UPDATE vehicles SET vehicle_number = ?, vehicle_type = ?, model = ? WHERE id = ? AND user_id = ?');
            if ($updStmt) {
                $updStmt->bind_param('sssii', $vehicleNumber, $vehicleType, $model, $vehicleId, $userId);
                if ($updStmt->execute()) {
                    $updStmt->close();
                    setFlash('success', 'Vehicle updated successfully.');
                    redirectTo('user/my_vehicles.php');
                }
                $updStmt->close();
            }
            $errors[] = 'Unable to update vehicle. Please try again.';
        }

        if (!empty($errors) && $vehicleId) {
            $editVehicle = [
                'id'             => $vehicleId,
                'vehicle_number' => $vehicleNumber,
                'vehicle_type'   => $vehicleType,
                'model'          => $model,
            ];
        }
    } elseif ($action === 'delete') {
        $vehicleId = filter_input(INPUT_POST, 'vehicle_id', FILTER_VALIDATE_INT);

        if (!$vehicleId || $vehicleId <= 0) {
            setFlash('danger', 'Invalid vehicle selected.');
            redirectTo('user/my_vehicles.php');
        }

        // Verify ownership
        $ownStmt = $conn->prepare('SELECT id, vehicle_number FROM vehicles WHERE id = ? AND user_id = ? LIMIT 1');
        if (!$ownStmt) {
            setFlash('danger', 'Unable to process request right now.');
            redirectTo('user/my_vehicles.php');
        }
        $ownStmt->bind_param('ii', $vehicleId, $userId);
        $ownStmt->execute();
        $vehicleRow = $ownStmt->get_result()->fetch_assoc();
        $ownStmt->close();

        if (!$vehicleRow) {
            setFlash('danger', 'Vehicle not found or you do not have permission to delete it.');
            redirectTo('user/my_vehicles.php');
        }

        // Check active/upcoming bookings first
        $activeStmt = $conn->prepare(
            "SELECT COUNT(*) AS cnt FROM bookings WHERE vehicle_id = ? AND status IN ('Pending', 'Confirmed', 'Active')"
        );
        if ($activeStmt) {
            $activeStmt->bind_param('i', $vehicleId);
            $activeStmt->execute();
            $activeCnt = (int) ($activeStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $activeStmt->close();

            if ($activeCnt > 0) {
                setFlash('danger', 'Cannot delete vehicle ' . $vehicleRow['vehicle_number'] . ' because it is linked to an active or upcoming booking.');
                redirectTo('user/my_vehicles.php');
            }
        }

        // Check any historical bookings (bookings.vehicle_id has ON DELETE RESTRICT)
        $histStmt = $conn->prepare('SELECT COUNT(*) AS cnt FROM bookings WHERE vehicle_id = ?');
        if ($histStmt) {
            $histStmt->bind_param('i', $vehicleId);
            $histStmt->execute();
            $histCnt = (int) ($histStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
            $histStmt->close();

            if ($histCnt > 0) {
                setFlash('danger', 'Cannot delete vehicle ' . $vehicleRow['vehicle_number'] . ' because it has existing booking history.');
                redirectTo('user/my_vehicles.php');
            }
        }

        $delStmt = $conn->prepare('DELETE FROM vehicles WHERE id = ? AND user_id = ?');
        if ($delStmt) {
            $delStmt->bind_param('ii', $vehicleId, $userId);
            if ($delStmt->execute() && $delStmt->affected_rows > 0) {
                $delStmt->close();
                setFlash('success', 'Vehicle ' . $vehicleRow['vehicle_number'] . ' deleted successfully.');
                redirectTo('user/my_vehicles.php');
            }
            $delStmt->close();
        }

        setFlash('danger', 'Unable to delete vehicle.');
        redirectTo('user/my_vehicles.php');
    }
}

// Check if edit mode requested via GET
if ($editVehicle === null && isset($_GET['edit'])) {
    $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
    if ($editId && $editId > 0) {
        $stmt = $conn->prepare('SELECT id, vehicle_number, vehicle_type, model FROM vehicles WHERE id = ? AND user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('ii', $editId, $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            $editVehicle = $res ? $res->fetch_assoc() : null;
            $stmt->close();
        }
        if (!$editVehicle) {
            setFlash('danger', 'Vehicle not found or access denied.');
            redirectTo('user/my_vehicles.php');
        }
    }
}

// Fetch all vehicles belonging to logged-in user
$vehicles = [];
$listStmt = $conn->prepare(
    'SELECT v.id, v.vehicle_number, v.vehicle_type, v.model,
            (SELECT COUNT(*) FROM bookings b WHERE b.vehicle_id = v.id) AS total_bookings
     FROM vehicles v
     WHERE v.user_id = ?
     ORDER BY v.id DESC'
);
if ($listStmt) {
    $listStmt->bind_param('i', $userId);
    $listStmt->execute();
    $res = $listStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $vehicles[] = $row;
    }
    $listStmt->close();
}

$csrfToken = generateCsrfToken();
require_once __DIR__ . '/../includes/user_header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">My Vehicles</h1>
        <p class="text-muted mb-0">Register and manage your vehicles for quick parking reservations.</p>
    </div>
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
    <!-- Add / Edit Vehicle Form -->
    <div class="col-lg-4">
        <div class="card pms-card">
            <div class="card-header bg-white py-3 border-bottom">
                <h2 class="h5 fw-bold mb-0">
                    <?php if ($editVehicle): ?>
                        <i class="bi bi-pencil-square me-2 text-primary"></i>Edit Vehicle
                    <?php else: ?>
                        <i class="bi bi-plus-circle me-2 text-primary"></i>Add New Vehicle
                    <?php endif; ?>
                </h2>
            </div>
            <div class="card-body">
                <form method="POST" action="my_vehicles.php">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="<?= $editVehicle ? 'edit' : 'add' ?>">
                    <?php if ($editVehicle): ?>
                        <input type="hidden" name="vehicle_id" value="<?= (int) $editVehicle['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="vehicle_number" class="form-label fw-semibold">Vehicle Number</label>
                        <input type="text" class="form-control text-uppercase" id="vehicle_number" name="vehicle_number"
                               value="<?= e($editVehicle['vehicle_number'] ?? ($_POST['vehicle_number'] ?? '')) ?>"
                               placeholder="e.g. KA-01-AB-1234" required maxlength="30">
                    </div>

                    <div class="mb-3">
                        <label for="vehicle_type" class="form-label fw-semibold">Vehicle Type</label>
                        <?php $selectedType = $editVehicle['vehicle_type'] ?? ($_POST['vehicle_type'] ?? ''); ?>
                        <select class="form-select" id="vehicle_type" name="vehicle_type" required>
                            <option value="">-- Select Type --</option>
                            <?php foreach ($supportedTypes as $type): ?>
                                <option value="<?= e($type) ?>" <?= $selectedType === $type ? 'selected' : '' ?>>
                                    <?= e($type) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label for="model" class="form-label fw-semibold">Vehicle Model</label>
                        <input type="text" class="form-control" id="model" name="model"
                               value="<?= e($editVehicle['model'] ?? ($_POST['model'] ?? '')) ?>"
                               placeholder="e.g. Honda City / Yamaha FZ" maxlength="100">
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn pms-btn-primary">
                            <i class="bi bi-check-lg me-1"></i>
                            <?= $editVehicle ? 'Update Vehicle' : 'Add Vehicle' ?>
                        </button>
                        <?php if ($editVehicle): ?>
                            <a href="my_vehicles.php" class="btn btn-outline-secondary">Cancel Edit</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Vehicles List -->
    <div class="col-lg-8">
        <div class="card pms-card">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <h2 class="h5 fw-bold mb-0"><i class="bi bi-car-front me-2 text-primary"></i>Registered Vehicles</h2>
                <span class="badge bg-primary rounded-pill"><?= count($vehicles) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($vehicles)): ?>
                    <div class="text-center py-5 px-3">
                        <i class="bi bi-car-front fs-1 text-muted"></i>
                        <p class="mt-2 mb-1 fw-semibold text-dark">No vehicles registered</p>
                        <p class="small text-muted mb-0">Use the form on the left to add your first vehicle.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Vehicle Number</th>
                                    <th>Type</th>
                                    <th>Model</th>
                                    <th>Bookings</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($vehicles as $v): ?>
                                    <tr>
                                        <td class="fw-bold text-dark"><?= e($v['vehicle_number']) ?></td>
                                        <td><span class="badge bg-light text-dark border"><?= e($v['vehicle_type']) ?></span></td>
                                        <td><?= $v['model'] !== null && $v['model'] !== '' ? e($v['model']) : '<span class="text-muted">&mdash;</span>' ?></td>
                                        <td><?= (int) $v['total_bookings'] ?></td>
                                        <td class="text-end">
                                            <a href="my_vehicles.php?edit=<?= (int) $v['id'] ?>" class="btn btn-sm btn-outline-primary me-1">
                                                <i class="bi bi-pencil"></i> Edit
                                            </a>
                                            <form method="POST" action="my_vehicles.php" class="d-inline"
                                                  onsubmit="return confirm('Delete vehicle <?= e($v['vehicle_number']) ?>?');">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="vehicle_id" value="<?= (int) $v['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash"></i> Delete
                                                </button>
                                            </form>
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
</div>

<?php require_once __DIR__ . '/../includes/user_footer.php'; ?>
