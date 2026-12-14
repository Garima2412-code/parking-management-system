<?php
require_once __DIR__ . '/../includes/auth_check.php';
requireRole('Operator');
require_once __DIR__ . '/../config/db.php';

/**
 * Build a safe internal redirect path back to operator dashboard or filtered bookings list.
 */
function buildOperatorRedirectPath(): string
{
    $returnTo = trim((string) ($_POST['return_to'] ?? ''));
    if ($returnTo === 'dashboard') {
        return 'operator/dashboard.php';
    }

    $rawQuery = trim((string) ($_POST['return_query'] ?? ''));
    if ($rawQuery === '') {
        return 'operator/bookings.php';
    }

    parse_str($rawQuery, $parsed);
    if (!is_array($parsed)) {
        return 'operator/bookings.php';
    }

    $allowedKeys = ['search', 'status', 'payment_status', 'date', 'page'];
    $safeQuery = [];
    foreach ($allowedKeys as $key) {
        if (isset($parsed[$key]) && is_scalar($parsed[$key]) && trim((string) $parsed[$key]) !== '') {
            $safeQuery[$key] = trim((string) $parsed[$key]);
        }
    }

    return empty($safeQuery)
        ? 'operator/bookings.php'
        : 'operator/bookings.php?' . http_build_query($safeQuery);
}

$redirectPath = buildOperatorRedirectPath();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    setFlash('warning', 'Invalid request method for status update.');
    redirectTo($redirectPath);
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Invalid security token. Please refresh the page and try again.');
    redirectTo($redirectPath);
}

$bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
$newStatus = trim((string) ($_POST['new_status'] ?? ''));

$allowedTargetStatuses = ['Confirmed', 'Active', 'Completed'];
if (!$bookingId || $bookingId <= 0 || !in_array($newStatus, $allowedTargetStatuses, true)) {
    setFlash('danger', 'Invalid booking or target status specified.');
    redirectTo($redirectPath);
}

$allowedTransitions = [
    'Pending'   => 'Confirmed',
    'Confirmed' => 'Active',
    'Active'    => 'Completed',
];

// Look up initial slot_id so we lock parking_slots before bookings (consistent with book_slot.php)
$lookupStmt = $conn->prepare('SELECT slot_id FROM bookings WHERE id = ? LIMIT 1');
if (!$lookupStmt) {
    setFlash('danger', 'Unable to look up booking details.');
    redirectTo($redirectPath);
}
$lookupStmt->bind_param('i', $bookingId);
$lookupStmt->execute();
$lookupRow = $lookupStmt->get_result()->fetch_assoc();
$lookupStmt->close();

if (!$lookupRow) {
    setFlash('danger', 'Booking #BK-' . $bookingId . ' was not found.');
    redirectTo($redirectPath);
}

$slotId = (int) $lookupRow['slot_id'];

try {
    $conn->begin_transaction();

    // Lock slot row first
    $slotStmt = $conn->prepare('SELECT id, slot_number, status FROM parking_slots WHERE id = ? LIMIT 1 FOR UPDATE');
    if (!$slotStmt) {
        throw new RuntimeException('Unable to lock parking slot.');
    }
    $slotStmt->bind_param('i', $slotId);
    $slotStmt->execute();
    $lockedSlot = $slotStmt->get_result()->fetch_assoc();
    $slotStmt->close();

    // Lock booking row second
    $bookingStmt = $conn->prepare('SELECT id, slot_id, status FROM bookings WHERE id = ? LIMIT 1 FOR UPDATE');
    if (!$bookingStmt) {
        throw new RuntimeException('Unable to lock booking record.');
    }
    $bookingStmt->bind_param('i', $bookingId);
    $bookingStmt->execute();
    $lockedBooking = $bookingStmt->get_result()->fetch_assoc();
    $bookingStmt->close();

    if (!$lockedBooking || !$lockedSlot || (int) $lockedBooking['slot_id'] !== (int) $lockedSlot['id']) {
        $conn->rollback();
        setFlash('danger', 'Booking or associated parking slot could not be verified.');
        redirectTo($redirectPath);
    }

    $currentStatus = (string) $lockedBooking['status'];
    $slotNumber    = (string) $lockedSlot['slot_number'];
    $slotStatus    = (string) $lockedSlot['status'];

    if (!isset($allowedTransitions[$currentStatus]) || $allowedTransitions[$currentStatus] !== $newStatus) {
        $conn->rollback();
        setFlash(
            'danger',
            'Invalid status transition from "' . $currentStatus . '" to "' . $newStatus . '" for Booking #BK-' . $bookingId . '.'
        );
        redirectTo($redirectPath);
    }

    if ($newStatus === 'Confirmed') {
        if ($slotStatus === 'Maintenance') {
            $conn->rollback();
            setFlash(
                'warning',
                'Cannot confirm Booking #BK-' . $bookingId . ': Slot ' . $slotNumber . ' is currently under Maintenance.'
            );
            redirectTo($redirectPath);
        }

        $updBooking = $conn->prepare("UPDATE bookings SET status = 'Confirmed' WHERE id = ? AND status = 'Pending'");
        if (!$updBooking) {
            throw new RuntimeException('Unable to update booking status.');
        }
        $updBooking->bind_param('i', $bookingId);
        $updBooking->execute();
        $affected = $updBooking->affected_rows;
        $updBooking->close();

        if ($affected !== 1) {
            $conn->rollback();
            setFlash('warning', 'Booking #BK-' . $bookingId . ' was already updated by another session.');
            redirectTo($redirectPath);
        }

        $conn->commit();
        setFlash('success', 'Booking #BK-' . $bookingId . ' has been Confirmed.');
        redirectTo($redirectPath);
    }

    if ($newStatus === 'Active') {
        if ($slotStatus === 'Maintenance') {
            $conn->rollback();
            setFlash(
                'danger',
                'Cannot park vehicle for #BK-' . $bookingId . ': Slot ' . $slotNumber . ' is currently under Maintenance.'
            );
            redirectTo($redirectPath);
        }

        if ($slotStatus === 'Occupied') {
            $conn->rollback();
            setFlash(
                'danger',
                'Cannot park vehicle for #BK-' . $bookingId . ': Slot ' . $slotNumber . ' is already Occupied.'
            );
            redirectTo($redirectPath);
        }

        // Ensure no other booking is concurrently Active on the same slot
        $activeCheck = $conn->prepare(
            "SELECT id FROM bookings WHERE slot_id = ? AND status = 'Active' AND id != ? LIMIT 1 FOR UPDATE"
        );
        if (!$activeCheck) {
            throw new RuntimeException('Unable to check active bookings for slot.');
        }
        $activeCheck->bind_param('ii', $slotId, $bookingId);
        $activeCheck->execute();
        $existingActive = $activeCheck->get_result()->fetch_assoc();
        $activeCheck->close();

        if ($existingActive) {
            $conn->rollback();
            setFlash(
                'danger',
                'Cannot park vehicle: Slot ' . $slotNumber . ' already has active booking #BK-' . (int) $existingActive['id'] . '.'
            );
            redirectTo($redirectPath);
        }

        $updBooking = $conn->prepare("UPDATE bookings SET status = 'Active' WHERE id = ? AND status = 'Confirmed'");
        if (!$updBooking) {
            throw new RuntimeException('Unable to activate booking.');
        }
        $updBooking->bind_param('i', $bookingId);
        $updBooking->execute();
        $affected = $updBooking->affected_rows;
        $updBooking->close();

        if ($affected !== 1) {
            $conn->rollback();
            setFlash('warning', 'Booking #BK-' . $bookingId . ' was already updated by another session.');
            redirectTo($redirectPath);
        }

        $updSlot = $conn->prepare("UPDATE parking_slots SET status = 'Occupied' WHERE id = ? AND status = 'Available'");
        if (!$updSlot) {
            throw new RuntimeException('Unable to update parking slot status.');
        }
        $updSlot->bind_param('i', $slotId);
        $updSlot->execute();
        $slotAffected = $updSlot->affected_rows;
        $updSlot->close();

        if ($slotAffected !== 1) {
            $conn->rollback();
            setFlash('danger', 'Unable to mark Slot ' . $slotNumber . ' as Occupied.');
            redirectTo($redirectPath);
        }

        $conn->commit();
        setFlash(
            'success',
            'Vehicle parked! Booking #BK-' . $bookingId . ' is now Active and Slot ' . $slotNumber . ' is Occupied.'
        );
        redirectTo($redirectPath);
    }

    if ($newStatus === 'Completed') {
        $updBooking = $conn->prepare("UPDATE bookings SET status = 'Completed' WHERE id = ? AND status = 'Active'");
        if (!$updBooking) {
            throw new RuntimeException('Unable to complete booking.');
        }
        $updBooking->bind_param('i', $bookingId);
        $updBooking->execute();
        $affected = $updBooking->affected_rows;
        $updBooking->close();

        if ($affected !== 1) {
            $conn->rollback();
            setFlash('warning', 'Booking #BK-' . $bookingId . ' was already updated by another session.');
            redirectTo($redirectPath);
        }

        // Never automatically release Maintenance slots
        if ($slotStatus === 'Maintenance') {
            $conn->commit();
            setFlash(
                'success',
                'Booking #BK-' . $bookingId . ' marked Completed. Slot ' . $slotNumber . ' remains under Maintenance.'
            );
            redirectTo($redirectPath);
        }

        // Check whether any other Active booking still requires this slot
        $otherActiveStmt = $conn->prepare(
            "SELECT COUNT(*) AS cnt FROM bookings WHERE slot_id = ? AND id != ? AND status = 'Active' FOR UPDATE"
        );
        if (!$otherActiveStmt) {
            throw new RuntimeException('Unable to verify remaining active bookings.');
        }
        $otherActiveStmt->bind_param('ii', $slotId, $bookingId);
        $otherActiveStmt->execute();
        $otherActiveRow = $otherActiveStmt->get_result()->fetch_assoc();
        $otherActiveStmt->close();

        $otherActiveCount = (int) ($otherActiveRow['cnt'] ?? 0);

        if ($otherActiveCount > 0) {
            $conn->commit();
            setFlash(
                'success',
                'Booking #BK-' . $bookingId . ' marked Completed. Slot ' . $slotNumber . ' remains Occupied for another active booking.'
            );
            redirectTo($redirectPath);
        }

        $releaseSlot = $conn->prepare(
            "UPDATE parking_slots SET status = 'Available' WHERE id = ? AND status != 'Maintenance'"
        );
        if (!$releaseSlot) {
            throw new RuntimeException('Unable to release parking slot.');
        }
        $releaseSlot->bind_param('i', $slotId);
        $releaseSlot->execute();
        $releaseSlot->close();

        $conn->commit();
        setFlash(
            'success',
            'Booking #BK-' . $bookingId . ' marked Completed and Slot ' . $slotNumber . ' is now Available.'
        );
        redirectTo($redirectPath);
    }

    $conn->rollback();
    setFlash('danger', 'Unsupported status update requested.');
    redirectTo($redirectPath);
} catch (Throwable $e) {
    $conn->rollback();
    setFlash('danger', 'Unable to update booking status right now. Please try again.');
    redirectTo($redirectPath);
}
