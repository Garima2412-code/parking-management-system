<?php
require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Contact Us';
$errors = [];
$old = [
    'name'    => '',
    'email'   => '',
    'phone'   => '',
    'subject' => '',
    'message' => '',
];

if (isLoggedIn()) {
    $old['name']  = (string) ($_SESSION['user_name'] ?? '');
    $old['email'] = (string) ($_SESSION['user_email'] ?? '');
}

/**
 * Persist validated contact inquiries into xml/contact_messages.xml without altering shared DB tables.
 */
function saveContactInquiryXml(array $entry): bool
{
    $xmlDir = __DIR__ . '/xml';
    if (!is_dir($xmlDir)) {
        return false;
    }

    $xmlPath = $xmlDir . '/contact_messages.xml';
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->formatOutput = true;

    if (file_exists($xmlPath) && filesize($xmlPath) > 0) {
        $loaded = @$doc->load($xmlPath);
        if (!$loaded || !$doc->documentElement) {
            $doc = new DOMDocument('1.0', 'UTF-8');
            $doc->formatOutput = true;
            $root = $doc->createElement('contact_messages');
            $doc->appendChild($root);
        } else {
            $root = $doc->documentElement;
        }
    } else {
        $root = $doc->createElement('contact_messages');
        $doc->appendChild($root);
    }

    $msgNode = $doc->createElement('inquiry');
    $msgNode->setAttribute('submitted_at', date('c'));

    foreach (['name', 'email', 'phone', 'subject', 'message'] as $field) {
        $child = $doc->createElement($field);
        $child->appendChild($doc->createTextNode((string) ($entry[$field] ?? '')));
        $msgNode->appendChild($child);
    }

    $root->appendChild($msgNode);
    return @$doc->save($xmlPath) !== false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $name    = trim((string) ($_POST['name'] ?? ''));
        $email   = trim((string) ($_POST['email'] ?? ''));
        $phone   = trim((string) ($_POST['phone'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));

        $old = [
            'name'    => $name,
            'email'   => $email,
            'phone'   => $phone,
            'subject' => $subject,
            'message' => $message,
        ];

        if ($name === '') {
            $errors[] = 'Full name is required.';
        } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'Full name must be between 2 and 100 characters.';
        }

        if ($email === '') {
            $errors[] = 'Email address is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            $errors[] = 'Please enter a valid email address.';
        }

        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
            $errors[] = 'Phone number must be 7 to 20 valid characters.';
        }

        if ($subject === '') {
            $errors[] = 'Subject is required.';
        } elseif (mb_strlen($subject) < 3 || mb_strlen($subject) > 120) {
            $errors[] = 'Subject must be between 3 and 120 characters.';
        }

        if ($message === '') {
            $errors[] = 'Message is required.';
        } elseif (mb_strlen($message) < 10 || mb_strlen($message) > 1000) {
            $errors[] = 'Message must be between 10 and 1000 characters.';
        }

        if (empty($errors)) {
            saveContactInquiryXml($old);
            setFlash('success', 'Thank you, ' . $name . '! Your inquiry has been received and our team will respond shortly.');
            redirectTo('contact.php');
        }
    }
}

$csrfToken = generateCsrfToken();
require_once __DIR__ . '/includes/header.php';
?>

<div class="mb-4">
    <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill mb-2">Support &amp; Inquiries</span>
    <h1 class="h2 fw-bold mb-1">Contact ParkSmart</h1>
    <p class="text-muted mb-0">Have questions about slot bookings, gate entry, or billing? Send us a message.</p>
</div>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card pms-card h-100">
            <div class="card-body p-4 d-flex flex-column gap-4">
                <div>
                    <h2 class="h5 fw-bold mb-3">Parking Helpdesk</h2>
                    <p class="text-muted small mb-0">
                        Our operations and support staff monitor inquiries daily during facility operating hours.
                    </p>
                </div>

                <div class="d-flex align-items-start gap-3">
                    <div class="pms-stat-icon bg-primary bg-opacity-10 text-primary">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <div>
                        <div class="fw-semibold">Facility Location</div>
                        <div class="small text-muted">Central Smart Parking Plaza, Tech Park Avenue, Sector 5</div>
                    </div>
                </div>

                <div class="d-flex align-items-start gap-3">
                    <div class="pms-stat-icon bg-success bg-opacity-10 text-success">
                        <i class="bi bi-telephone-fill"></i>
                    </div>
                    <div>
                        <div class="fw-semibold">Helpline</div>
                        <div class="small text-muted">+91 98765 43210</div>
                    </div>
                </div>

                <div class="d-flex align-items-start gap-3">
                    <div class="pms-stat-icon bg-info bg-opacity-10 text-info">
                        <i class="bi bi-envelope-fill"></i>
                    </div>
                    <div>
                        <div class="fw-semibold">Support Email</div>
                        <div class="small text-muted">support@parksmart.local</div>
                    </div>
                </div>

                <div class="d-flex align-items-start gap-3">
                    <div class="pms-stat-icon bg-warning bg-opacity-10 text-warning">
                        <i class="bi bi-clock-fill"></i>
                    </div>
                    <div>
                        <div class="fw-semibold">Operating Hours</div>
                        <div class="small text-muted">Monday &ndash; Sunday: 08:00 AM to 09:00 PM</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card pms-card">
            <div class="card-header bg-white py-3">
                <h2 class="h5 fw-bold mb-0"><i class="bi bi-chat-left-text text-primary me-2"></i>Send Us a Message</h2>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger rounded-3" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="contact.php" data-validate="contact" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="name" class="form-label pms-form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name"
                                   value="<?= e($old['name']) ?>" placeholder="Your full name" required maxlength="100">
                        </div>
                        <div class="col-md-6">
                            <label for="email" class="form-label pms-form-label">Email Address <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?= e($old['email']) ?>" placeholder="name@example.com" required maxlength="150">
                        </div>
                        <div class="col-md-6">
                            <label for="phone" class="form-label pms-form-label">Phone Number <span class="text-muted fw-normal">(Optional)</span></label>
                            <input type="text" class="form-control" id="phone" name="phone"
                                   value="<?= e($old['phone']) ?>" placeholder="e.g. +91 9876543210" maxlength="20">
                        </div>
                        <div class="col-md-6">
                            <label for="subject" class="form-label pms-form-label">Subject <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="subject" name="subject"
                                   value="<?= e($old['subject']) ?>" placeholder="Booking inquiry or feedback" required maxlength="120">
                        </div>
                        <div class="col-12">
                            <label for="message" class="form-label pms-form-label">Message <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="message" name="message" rows="5"
                                      placeholder="Write your message (at least 10 characters)..." required maxlength="1000"><?= e($old['message']) ?></textarea>
                        </div>
                    </div>

                    <div class="mt-4 d-flex justify-content-end">
                        <button type="submit" class="btn pms-btn-primary px-4">
                            <i class="bi bi-send me-1"></i> Send Message
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
