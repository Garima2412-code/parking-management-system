
<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

// Only administrators can access this page
requireRole('Admin');

$adminName = $_SESSION['user_name'] ?? 'Admin';
$csrfToken = generateCsrfToken();

$successMessage = '';
$errorMessage = '';
$editSlot = null;

// Validate CSRF token before processing any POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        die("Invalid security token. Please refresh the page and try again.");
    }
}

// Handle Add, Edit and Delete operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ADD PARKING SLOT
    if (isset($_POST['add_slot'])) {

        $slotNumber = trim($_POST['slot_number'] ?? '');
        $vehicleType = trim($_POST['vehicle_type'] ?? '');
        $location = trim($_POST['location'] ?? '');

        $allowedTypes = ['Car', 'Bike', 'SUV'];

        if (
            $slotNumber === '' ||
            $location === '' ||
            strlen($slotNumber) > 20 ||
            strlen($location) > 150 ||
            !in_array($vehicleType, $allowedTypes, true)
        ) {
            $errorMessage = "Please enter valid details for all fields.";
        } else {
            $stmt = $conn->prepare(
                "INSERT INTO parking_slots
                (slot_number, vehicle_type, location, status)
                VALUES (?, ?, ?, 'Available')"
            );

            if ($stmt) {
                $stmt->bind_param(
                    "sss",
                    $slotNumber,
                    $vehicleType,
                    $location
                );

                if ($stmt->execute()) {
                    $stmt->close();
                    header("Location: manage_slots.php?added=1");
                    exit;
                } else {
                    $errorMessage = "Unable to add slot. The slot number may already exist.";
                    $stmt->close();
                }
            } else {
                $errorMessage = "Database query failed.";
            }
        }
    }

    // UPDATE PARKING SLOT
    elseif (isset($_POST['update_slot'])) {

        $slotId = (int)($_POST['slot_id'] ?? 0);
        $slotNumber = trim($_POST['slot_number'] ?? '');
        $vehicleType = trim($_POST['vehicle_type'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $status = trim($_POST['status'] ?? '');

        $allowedTypes = ['Car', 'Bike', 'SUV'];
        $allowedStatuses = ['Available', 'Occupied', 'Maintenance'];

        if (
            $slotId <= 0 ||
            $slotNumber === '' ||
            $location === '' ||
            strlen($slotNumber) > 20 ||
            strlen($location) > 150 ||
            !in_array($vehicleType, $allowedTypes, true) ||
            !in_array($status, $allowedStatuses, true)
        ) {
            $errorMessage = "Please enter valid details for all fields.";
        } else {
            $stmt = $conn->prepare(
                "UPDATE parking_slots
                 SET slot_number = ?,
                     vehicle_type = ?,
                     location = ?,
                     status = ?
                 WHERE id = ?"
            );

            if ($stmt) {
                $stmt->bind_param(
                    "ssssi",
                    $slotNumber,
                    $vehicleType,
                    $location,
                    $status,
                    $slotId
                );

                if ($stmt->execute()) {
                    $stmt->close();
                    header("Location: manage_slots.php?updated=1");
                    exit;
                } else {
                    $errorMessage = "Unable to update slot. Check whether the slot number already exists.";
                    $stmt->close();
                }
            } else {
                $errorMessage = "Database query failed.";
            }
        }
    }

    // DELETE PARKING SLOT
    elseif (isset($_POST['delete_slot'])) {

        $slotId = (int)($_POST['slot_id'] ?? 0);

        if ($slotId > 0) {
            $stmt = $conn->prepare(
                "DELETE FROM parking_slots WHERE id = ?"
            );

            if ($stmt) {
                $stmt->bind_param("i", $slotId);

                if ($stmt->execute()) {
                    $stmt->close();
                    header("Location: manage_slots.php?deleted=1");
                    exit;
                } else {
                    $stmt->close();
                    header("Location: manage_slots.php?error=delete");
                    exit;
                }
            } else {
                $errorMessage = "Database query failed.";
            }
        }
    }
}

// Display operation messages
if (isset($_GET['added'])) {
    $successMessage = "Parking slot added successfully!";
}

if (isset($_GET['updated'])) {
    $successMessage = "Parking slot updated successfully!";
}

if (isset($_GET['deleted'])) {
    $successMessage = "Parking slot deleted successfully!";
}

if (isset($_GET['error']) && $_GET['error'] === 'delete') {
    $errorMessage = "Cannot delete this slot because it may be linked to existing bookings.";
}

// Fetch slot details when Edit is clicked
if (isset($_GET['edit'])) {

    $editId = (int)$_GET['edit'];

    if ($editId > 0) {
        $stmt = $conn->prepare(
            "SELECT * FROM parking_slots WHERE id = ?"
        );

        if ($stmt) {
            $stmt->bind_param("i", $editId);
            $stmt->execute();

            $result = $stmt->get_result();
            $editSlot = $result->fetch_assoc();

            $stmt->close();
        }
    }
}

// Fetch all parking slots
$slotQuery = "SELECT * FROM parking_slots ORDER BY id DESC";
$slotResult = $conn->query($slotQuery);

if (!$slotResult) {
    die("Unable to fetch parking slots: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Parking Slots | ParkSmart</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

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

        <h2>Manage Parking Slots</h2>

        <a href="dashboard.php" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i>
            Back to Dashboard
        </a>

    </div>

    <!-- SUCCESS MESSAGE -->

    <?php if ($successMessage !== ''): ?>

        <div class="alert alert-success alert-dismissible fade show">
            <?php echo e($successMessage); ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>
        </div>

    <?php endif; ?>

    <!-- ERROR MESSAGE -->

    <?php if ($errorMessage !== ''): ?>

        <div class="alert alert-danger alert-dismissible fade show">
            <?php echo e($errorMessage); ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>
        </div>

    <?php endif; ?>

    <!-- EDIT SLOT FORM -->

    <?php if ($editSlot): ?>

        <div class="card shadow-sm border-0 mb-4">

            <div class="card-header bg-warning">
                <h5 class="mb-0">Edit Parking Slot</h5>
            </div>

            <div class="card-body">

                <form method="POST" action="">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?php echo e($csrfToken); ?>">

                    <input type="hidden"
                           name="slot_id"
                           value="<?php echo (int)$editSlot['id']; ?>">

                    <div class="row g-3">

                        <div class="col-md-3">
                            <label class="form-label">Slot Number</label>

                            <input type="text"
                                   name="slot_number"
                                   class="form-control"
                                   maxlength="20"
                                   value="<?php echo e($editSlot['slot_number']); ?>"
                                   required>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Vehicle Type</label>

                            <select name="vehicle_type"
                                    class="form-select"
                                    required>

                                <option value="Car"
                                    <?php echo $editSlot['vehicle_type'] === 'Car' ? 'selected' : ''; ?>>
                                    Car
                                </option>

                                <option value="Bike"
                                    <?php echo $editSlot['vehicle_type'] === 'Bike' ? 'selected' : ''; ?>>
                                    Bike
                                </option>

                                <option value="SUV"
                                    <?php echo $editSlot['vehicle_type'] === 'SUV' ? 'selected' : ''; ?>>
                                    SUV
                                </option>

                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Location</label>

                            <input type="text"
                                   name="location"
                                   class="form-control"
                                   maxlength="150"
                                   value="<?php echo e($editSlot['location']); ?>"
                                   required>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Status</label>

                            <select name="status"
                                    class="form-select"
                                    required>

                                <option value="Available"
                                    <?php echo $editSlot['status'] === 'Available' ? 'selected' : ''; ?>>
                                    Available
                                </option>

                                <option value="Occupied"
                                    <?php echo $editSlot['status'] === 'Occupied' ? 'selected' : ''; ?>>
                                    Occupied
                                </option>

                                <option value="Maintenance"
                                    <?php echo $editSlot['status'] === 'Maintenance' ? 'selected' : ''; ?>>
                                    Maintenance
                                </option>

                            </select>
                        </div>

                        <div class="col-12">
                            <button type="submit"
                                    name="update_slot"
                                    class="btn btn-warning">
                                <i class="bi bi-check-circle me-1"></i>
                                Update Slot
                            </button>

                            <a href="manage_slots.php"
                               class="btn btn-secondary">
                                Cancel
                            </a>
                        </div>

                    </div>

                </form>

            </div>

        </div>

    <?php endif; ?>

    <!-- ADD SLOT FORM -->

    <div class="card shadow-sm border-0 mb-4">

        <div class="card-header bg-white py-3">
            <h5 class="mb-0">Add New Parking Slot</h5>
        </div>

        <div class="card-body">

            <form method="POST" action="">

                <input type="hidden"
                       name="csrf_token"
                       value="<?php echo e($csrfToken); ?>">

                <div class="row g-3">

                    <div class="col-md-3">
                        <label class="form-label">Slot Number</label>

                        <input type="text"
                               name="slot_number"
                               class="form-control"
                               maxlength="20"
                               placeholder="Example: A103"
                               required>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Vehicle Type</label>

                        <select name="vehicle_type"
                                class="form-select"
                                required>

                            <option value="">Select Vehicle</option>
                            <option value="Car">Car</option>
                            <option value="Bike">Bike</option>
                            <option value="SUV">SUV</option>

                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Location</label>

                        <input type="text"
                               name="location"
                               class="form-control"
                               maxlength="150"
                               placeholder="Example: Ground Floor"
                               required>
                    </div>

                    <div class="col-md-3 d-flex align-items-end">

                        <button type="submit"
                                name="add_slot"
                                class="btn btn-primary w-100">

                            <i class="bi bi-plus-circle me-1"></i>
                            Add Slot

                        </button>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- PARKING SLOTS TABLE -->

    <div class="card shadow-sm border-0">

        <div class="card-header bg-white py-3">
            <h5 class="mb-0">All Parking Slots</h5>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover align-middle">

                    <thead class="table-dark">

                        <tr>
                            <th>ID</th>
                            <th>Slot Number</th>
                            <th>Vehicle Type</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($slotResult->num_rows > 0): ?>

                            <?php while ($slot = $slotResult->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?php echo (int)$slot['id']; ?>
                                    </td>

                                    <td>
                                        <?php echo e($slot['slot_number']); ?>
                                    </td>

                                    <td>
                                        <?php echo e($slot['vehicle_type']); ?>
                                    </td>

                                    <td>
                                        <?php echo e($slot['location']); ?>
                                    </td>

                                    <td>
                                        <?php echo e($slot['status']); ?>
                                    </td>

                                    <td>

                                        <a href="manage_slots.php?edit=<?php echo (int)$slot['id']; ?>"
                                           class="btn btn-sm btn-warning">

                                            <i class="bi bi-pencil-square"></i>
                                            Edit

                                        </a>

                                        <form method="POST"
                                              action=""
                                              class="d-inline"
                                              onsubmit="return confirm('Are you sure you want to delete this slot?');">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?php echo e($csrfToken); ?>">

                                            <input type="hidden"
                                                   name="slot_id"
                                                   value="<?php echo (int)$slot['id']; ?>">

                                            <button type="submit"
                                                    name="delete_slot"
                                                    class="btn btn-sm btn-danger">

                                                <i class="bi bi-trash"></i>
                                                Delete

                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="text-center">
                                    No parking slots found.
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
