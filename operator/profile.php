<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('Operator');
require_once __DIR__ . '/../config/db.php';

$operatorId = (int) currentUserId();
$pageTitle = 'Operator Profile';

$profileErrors = [];
$passwordErrors = [];

// Fetch current operator details
$stmt = $conn->prepare('SELECT id, name, email, phone, role FROM users WHERE id = ? LIMIT 1');
if (!$stmt) {
    die('Unable to load operator profile.');
}
$stmt->bind_param('i', $operatorId);
$stmt->execute();
$operator = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$operator) {
    redirectTo('auth/logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('danger', 'Invalid security token. Please try again.');
        redirectTo('operator/profile.php');
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'update_profile') {
        $name  = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));

        if ($name === '') {
            $profileErrors[] = 'Full name is required.';
        } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $profileErrors[] = 'Full name must be between 2 and 100 characters.';
        }

        if ($email === '') {
            $profileErrors[] = 'Email address is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $profileErrors[] = 'Please enter a valid email address.';
        } elseif (mb_strlen($email) > 150) {
            $profileErrors[] = 'Email address must not exceed 150 characters.';
        }

        if ($phone === '') {
            $profileErrors[] = 'Phone number is required.';
        } elseif (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            $profileErrors[] = 'Please enter a valid phone number (7 to 20 characters).';
        }

        if (empty($profileErrors)) {
            $dupStmt = $conn->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
            if ($dupStmt) {
                $dupStmt->bind_param('si', $email, $operatorId);
                $dupStmt->execute();
                $dupStmt->store_result();
                if ($dupStmt->num_rows > 0) {
                    $profileErrors[] = 'This email address is already used by another account.';
                }
                $dupStmt->close();
            }
        }

        if (empty($profileErrors)) {
            $updStmt = $conn->prepare('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?');
            if ($updStmt) {
                $updStmt->bind_param('sssi', $name, $email, $phone, $operatorId);
                if ($updStmt->execute()) {
                    $updStmt->close();
                    $_SESSION['user_name']  = $name;
                    $_SESSION['user_email'] = $email;
                    setFlash('success', 'Operator profile updated successfully.');
                    redirectTo('operator/profile.php');
                }
                $updStmt->close();
            }
            $profileErrors[] = 'Unable to update profile. Please try again.';
        }

        $operator['name']  = $name;
        $operator['email'] = $email;
        $operator['phone'] = $phone;
    } elseif ($action === 'change_password') {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword     = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPassword === '') {
            $passwordErrors[] = 'Current password is required.';
        }

        if ($newPassword === '') {
            $passwordErrors[] = 'New password is required.';
        } elseif (strlen($newPassword) < 8) {
            $passwordErrors[] = 'New password must be at least 8 characters long.';
        }

        if ($confirmPassword === '') {
            $passwordErrors[] = 'Please confirm your new password.';
        } elseif ($newPassword !== $confirmPassword) {
            $passwordErrors[] = 'New password and confirmation do not match.';
        }

        if (empty($passwordErrors)) {
            $pwStmt = $conn->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
            if ($pwStmt) {
                $pwStmt->bind_param('i', $operatorId);
                $pwStmt->execute();
                $pwRow = $pwStmt->get_result()->fetch_assoc();
                $pwStmt->close();

                if (!$pwRow || !password_verify($currentPassword, $pwRow['password'])) {
                    $passwordErrors[] = 'Current password is incorrect.';
                } else {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updPw = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                    if ($updPw) {
                        $updPw->bind_param('si', $newHash, $operatorId);
                        if ($updPw->execute()) {
                            $updPw->close();
                            setFlash('success', 'Password changed successfully.');
                            redirectTo('operator/profile.php');
                        }
                        $updPw->close();
                    }
                    $passwordErrors[] = 'Unable to update password. Please try again.';
                }
            } else {
                $passwordErrors[] = 'Unable to verify current password.';
            }
        }
    }
}

$csrfToken = generateCsrfToken();
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
    <div>
        <h1 class="h3 fw-bold mb-1">Operator Profile</h1>
        <p class="text-muted mb-0">View and update your operator account details and password.</p>
    </div>
    <a href="<?= e(appUrl('operator/dashboard.php')) ?>" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
    </a>
</div>

<div class="row g-4">
    <!-- View & Edit Profile -->
    <div class="col-lg-6">
        <div class="card pms-card h-100">
            <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                <h2 class="h5 fw-bold mb-0"><i class="bi bi-person-lines-fill me-2 text-primary"></i>Account Information</h2>
                <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2">
                    Role: <?= e($operator['role']) ?>
                </span>
            </div>
            <div class="card-body">
                <?php if (!empty($profileErrors)): ?>
                    <div class="alert alert-danger rounded-3" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($profileErrors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="profile.php" data-validate="profile" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="mb-3">
                        <label for="name" class="form-label pms-form-label">Full Name</label>
                        <input type="text" class="form-control" id="name" name="name"
                               value="<?= e($operator['name']) ?>" required maxlength="100">
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label pms-form-label">Email Address</label>
                        <input type="email" class="form-control" id="email" name="email"
                               value="<?= e($operator['email']) ?>" required maxlength="150">
                    </div>

                    <div class="mb-3">
                        <label for="phone" class="form-label pms-form-label">Phone Number</label>
                        <input type="text" class="form-control" id="phone" name="phone"
                               value="<?= e($operator['phone'] ?? '') ?>" required maxlength="20">
                    </div>

                    <div class="mb-4">
                        <label class="form-label pms-form-label">Account Role</label>
                        <input type="text" class="form-control bg-light" value="<?= e($operator['role']) ?>" disabled>
                    </div>

                    <button type="submit" class="btn pms-btn-primary">
                        <i class="bi bi-save me-1"></i> Save Profile Changes
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Change Password -->
    <div class="col-lg-6">
        <div class="card pms-card h-100">
            <div class="card-header bg-white py-3 border-bottom">
                <h2 class="h5 fw-bold mb-0"><i class="bi bi-shield-lock-fill me-2 text-primary"></i>Change Password</h2>
            </div>
            <div class="card-body">
                <?php if (!empty($passwordErrors)): ?>
                    <div class="alert alert-danger rounded-3" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($passwordErrors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="profile.php" data-validate="password" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="change_password">

                    <div class="mb-3">
                        <label for="current_password" class="form-label pms-form-label">Current Password</label>
                        <input type="password" class="form-control" id="current_password" name="current_password"
                               placeholder="Enter current password" required>
                    </div>

                    <div class="mb-3">
                        <label for="new_password" class="form-label pms-form-label">New Password</label>
                        <input type="password" class="form-control" id="new_password" name="new_password"
                               placeholder="Minimum 8 characters" required minlength="8">
                    </div>

                    <div class="mb-4">
                        <label for="confirm_password" class="form-label pms-form-label">Confirm New Password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                               placeholder="Re-enter new password" required minlength="8">
                    </div>

                    <button type="submit" class="btn btn-dark">
                        <i class="bi bi-key me-1"></i> Update Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
