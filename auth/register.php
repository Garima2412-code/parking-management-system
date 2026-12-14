<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

if (isLoggedIn()) {
    redirectTo(getRoleDashboardPath((string) currentUserRole()));
}

$errors = [];
$old = [
    'name'  => '',
    'email' => '',
    'phone' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $name            = trim((string) ($_POST['name'] ?? ''));
        $email           = trim((string) ($_POST['email'] ?? ''));
        $phone           = trim((string) ($_POST['phone'] ?? ''));
        $password        = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $old['name']  = $name;
        $old['email'] = $email;
        $old['phone'] = $phone;

        if ($name === '') {
            $errors[] = 'Full name is required.';
        } elseif (mb_strlen($name) > 100) {
            $errors[] = 'Full name must not exceed 100 characters.';
        }

        if ($email === '') {
            $errors[] = 'Email address is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        } elseif (mb_strlen($email) > 150) {
            $errors[] = 'Email address must not exceed 150 characters.';
        }

        if ($phone === '') {
            $errors[] = 'Phone number is required.';
        } elseif (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            $errors[] = 'Please enter a valid phone number (7 to 20 characters).';
        }

        if ($password === '') {
            $errors[] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }

        if ($confirmPassword === '') {
            $errors[] = 'Please confirm your password.';
        } elseif ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            $checkStmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            if (!$checkStmt) {
                $errors[] = 'Unable to process registration right now. Please try again later.';
            } else {
                $checkStmt->bind_param('s', $email);
                $checkStmt->execute();
                $checkStmt->store_result();

                if ($checkStmt->num_rows > 0) {
                    $errors[] = 'An account with this email address already exists.';
                }
                $checkStmt->close();
            }
        }

        if (empty($errors)) {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $defaultRole = 'User';

            $insertStmt = $conn->prepare(
                'INSERT INTO users (name, email, password, phone, role) VALUES (?, ?, ?, ?, ?)'
            );
            if (!$insertStmt) {
                $errors[] = 'Unable to create account right now. Please try again later.';
            } else {
                $insertStmt->bind_param('sssss', $name, $email, $hashedPassword, $phone, $defaultRole);
                if ($insertStmt->execute()) {
                    $insertStmt->close();
                    setFlash('success', 'Registration successful! You can now log in with your credentials.');
                    redirectTo('auth/login.php');
                } else {
                    $errors[] = 'Registration failed. Please try again.';
                    $insertStmt->close();
                }
            }
        }
    }
}

$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | ParkSmart</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(appUrl('assets/css/style.css')) ?>" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0f2544 0%, #1d4ed8 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem 0;
        }
        .auth-card {
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.25);
            overflow: hidden;
        }
        .auth-brand {
            background-color: #0f2544;
            color: #ffffff;
        }
        .btn-navy {
            background-color: #1d4ed8;
            border-color: #1d4ed8;
            color: #ffffff;
            font-weight: 600;
        }
        .btn-navy:hover {
            background-color: #1e40af;
            border-color: #1e40af;
            color: #ffffff;
        }
    </style>
</head>
<body>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="card auth-card">
                <div class="auth-brand p-4 text-center">
                    <i class="bi bi-p-square-fill fs-1 text-info"></i>
                    <h1 class="h4 fw-bold mt-2 mb-1">Create Your ParkSmart Account</h1>
                    <p class="small text-white-50 mb-0">Register to manage vehicles and book parking slots</p>
                </div>
                <div class="card-body p-4 p-md-5 bg-white">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger rounded-3" role="alert">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" data-validate="register" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                        <div class="mb-3">
                            <label for="name" class="form-label fw-semibold">Full Name</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                                <input type="text" class="form-control" id="name" name="name"
                                       value="<?= e($old['name']) ?>" placeholder="Enter your full name" required maxlength="100">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label fw-semibold">Email Address</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-envelope"></i></span>
                                <input type="email" class="form-control" id="email" name="email"
                                       value="<?= e($old['email']) ?>" placeholder="name@example.com" required maxlength="150">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="phone" class="form-label fw-semibold">Phone Number</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-telephone"></i></span>
                                <input type="text" class="form-control" id="phone" name="phone"
                                       value="<?= e($old['phone']) ?>" placeholder="e.g. +91 9876543210" required maxlength="20">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label fw-semibold">Password</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                                <input type="password" class="form-control" id="password" name="password"
                                       placeholder="Minimum 8 characters" required minlength="8">
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="confirm_password" class="form-label fw-semibold">Confirm Password</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light"><i class="bi bi-shield-lock"></i></span>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                       placeholder="Re-enter your password" required minlength="8">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-navy w-100 py-2">
                            <i class="bi bi-person-plus me-1"></i> Create Account
                        </button>
                    </form>

                    <div class="text-center mt-4 pt-3 border-top">
                        <span class="text-muted small">Already have an account?</span>
                        <a href="login.php" class="small fw-semibold text-decoration-none ms-1">Sign in here</a>
                        <div class="mt-2">
                            <a href="<?= e(appUrl('index.php')) ?>" class="small text-muted text-decoration-none">
                                <i class="bi bi-arrow-left me-1"></i> Back to Home
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(appUrl('assets/js/validation.js')) ?>"></script>
</body>
</html>
