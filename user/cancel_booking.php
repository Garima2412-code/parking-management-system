<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('User');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlash('warning', 'Invalid request method for booking cancellation.');
    redirectTo('user/my_bookings.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Invalid security token. Please try again.');
    redirectTo('user/my_bookings.php');
}

$userId = (int) currentUserId();
$bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId <= 0) {
    setFlash('danger', 'Invalid booking selected.');
    redirectTo('user/my_bookings.php');
}

// Verify booking exists and belongs to the logged-in user
$stmt = $conn->prepare('SELECT id, status FROM bookings WHERE id = ? AND user_id = ? LIMIT 1');
if (!$stmt) {
    setFlash('danger', 'Unable to process cancellation right now.');
    redirectTo('user/my_bookings.php');
}

$stmt->bind_param('ii', $bookingId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$booking = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$booking) {
    setFlash('danger', 'Booking not found or you do not have permission to cancel it.');
    redirectTo('user/my_bookings.php');
}

if ($booking['status'] === 'Completed') {
    setFlash('danger', 'Completed bookings cannot be cancelled.');
    redirectTo('user/my_bookings.php');
}

if ($booking['status'] === 'Cancelled') {
    setFlash('warning', 'This booking is already cancelled.');
    redirectTo('user/my_bookings.php');
}

// Update booking status to Cancelled without overwriting parking_slots.status
$updateStmt = $conn->prepare("UPDATE bookings SET status = 'Cancelled' WHERE id = ? AND user_id = ?");
if (!$updateStmt) {
    setFlash('danger', 'Unable to cancel booking right now.');
    redirectTo('user/my_bookings.php');
}

$updateStmt->bind_param('ii', $bookingId, $userId);
if ($updateStmt->execute() && $updateStmt->affected_rows >= 0) {
    $updateStmt->close();
    setFlash('success', 'Booking #' . $bookingId . ' has been cancelled successfully.');
} else {
    $updateStmt->close();
    setFlash('danger', 'Failed to cancel booking. Please try again.');
}

redirectTo('user/my_bookings.php');
