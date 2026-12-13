<?php
/**
 * Member 3: Shared Parking Slot, Schedule, Pricing, and Overlap Helpers
 */

if (!function_exists('getFixedTimeBoundaries')) {
    /**
     * Hourly schedule boundaries from 08:00 to 21:00.
     *
     * @return array<int, string>
     */
    function getFixedTimeBoundaries(): array
    {
        return [
            '08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00',
            '15:00', '16:00', '17:00', '18:00', '19:00', '20:00', '21:00',
        ];
    }
}

if (!function_exists('getFixedTimeSlots')) {
    /**
     * Standard 1-hour fixed time slots for quick selection and availability display.
     *
     * @return array<int, array{start: string, end: string, label: string}>
     */
    function getFixedTimeSlots(): array
    {
        $boundaries = getFixedTimeBoundaries();
        $slots = [];
        $count = count($boundaries);

        for ($i = 0; $i < $count - 1; $i++) {
            $start = $boundaries[$i];
            $end   = $boundaries[$i + 1];
            $slots[] = [
                'start' => $start,
                'end'   => $end,
                'label' => $start . ' - ' . $end,
            ];
        }

        return $slots;
    }
}

if (!function_exists('getHourlyRateForVehicleType')) {
    /**
     * Return hourly parking charge based on slot vehicle type.
     */
    function getHourlyRateForVehicleType(string $vehicleType): float
    {
        $normalized = strtolower(trim($vehicleType));

        if (in_array($normalized, ['motorcycle', 'bike', 'two-wheeler', 'two wheeler', 'scooter'], true)) {
            return 20.00;
        }
        if (in_array($normalized, ['electric', 'ev'], true)) {
            return 40.00;
        }
        if (in_array($normalized, ['suv', 'van'], true)) {
            return 60.00;
        }
        if (in_array($normalized, ['truck', 'bus', 'heavy'], true)) {
            return 100.00;
        }

        // Default rate for Car / Four-Wheeler / standard slots
        return 50.00;
    }
}

if (!function_exists('normalizeTimeToHis')) {
    /**
     * Normalize HH:MM or HH:MM:SS into HH:MM:SS, or return null if invalid.
     */
    function normalizeTimeToHis(?string $time): ?string
    {
        $trimmed = trim((string) $time);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $trimmed)) {
            return $trimmed . ':00';
        }
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $trimmed)) {
            return $trimmed;
        }

        return null;
    }
}

if (!function_exists('calculateBookingDurationHours')) {
    /**
     * Calculate duration in hours between start_time and end_time.
     */
    function calculateBookingDurationHours(string $startTime, string $endTime): float
    {
        $startHis = normalizeTimeToHis($startTime);
        $endHis   = normalizeTimeToHis($endTime);
        if ($startHis === null || $endHis === null) {
            return 0.0;
        }

        $startTs = strtotime('1970-01-01 ' . $startHis . ' UTC');
        $endTs   = strtotime('1970-01-01 ' . $endHis . ' UTC');
        if ($startTs === false || $endTs === false || $endTs <= $startTs) {
            return 0.0;
        }

        return round(($endTs - $startTs) / 3600, 2);
    }
}

if (!function_exists('calculateBookingAmount')) {
    /**
     * Calculate total parking amount server-side from vehicle type and duration.
     */
    function calculateBookingAmount(string $vehicleType, string $startTime, string $endTime): float
    {
        $hours = calculateBookingDurationHours($startTime, $endTime);
        if ($hours <= 0) {
            return 0.00;
        }

        $rate = getHourlyRateForVehicleType($vehicleType);
        return round($hours * $rate, 2);
    }
}

if (!function_exists('isValidBookingDate')) {
    /**
     * Check whether a string is a valid calendar date in Y-m-d format.
     */
    function isValidBookingDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $dt !== false && $dt->format('Y-m-d') === $date;
    }
}

if (!function_exists('validateBookingDateTime')) {
    /**
     * Validate booking date, start time, and end time against past dates, past times,
     * operating hours, and schedule boundaries.
     *
     * @return array<int, string> Validation error messages (empty when valid)
     */
    function validateBookingDateTime(string $bookingDate, string $startTime, string $endTime): array
    {
        $errors = [];
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');

        if ($bookingDate === '') {
            $errors[] = 'Booking date is required.';
        } elseif (!isValidBookingDate($bookingDate)) {
            $errors[] = 'Please select a valid booking date.';
        } elseif ($bookingDate < $today) {
            $errors[] = 'Past dates cannot be booked. Please select today or a future date.';
        }

        $startHis = normalizeTimeToHis($startTime);
        $endHis   = normalizeTimeToHis($endTime);

        if ($startHis === null) {
            $errors[] = 'Please select a valid start time.';
        }
        if ($endHis === null) {
            $errors[] = 'Please select a valid end time.';
        }

        if ($startHis !== null && $endHis !== null) {
            $boundaries = getFixedTimeBoundaries();
            $startShort = substr($startHis, 0, 5);
            $endShort   = substr($endHis, 0, 5);

            if (!in_array($startShort, $boundaries, true) || !in_array($endShort, $boundaries, true)) {
                $errors[] = 'Please choose start and end times from the fixed parking schedule (08:00 to 21:00).';
            }

            if ($endHis <= $startHis) {
                $errors[] = 'End time must be later than start time.';
            }

            if (empty($errors) && $bookingDate === $today && $startHis <= $nowTime) {
                $errors[] = 'Past time slots cannot be booked for today. Please choose an upcoming time.';
            }
        }

        return $errors;
    }
}

if (!function_exists('hasTimeOverlap')) {
    /**
     * Determine whether two [start, end) time intervals overlap.
     */
    function hasTimeOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA < $endB && $endA > $startB;
    }
}

if (!function_exists('getSlotBookedRanges')) {
    /**
     * Fetch active/reserved time ranges for a slot on a specific date.
     *
     * @return array<int, array{id: int, start_time: string, end_time: string, status: string}>
     */
    function getSlotBookedRanges(mysqli $conn, int $slotId, string $bookingDate): array
    {
        $ranges = [];
        $stmt = $conn->prepare(
            "SELECT id, start_time, end_time, status
             FROM bookings
             WHERE slot_id = ?
               AND booking_date = ?
               AND status IN ('Pending', 'Confirmed', 'Active')
             ORDER BY start_time ASC"
        );
        if ($stmt) {
            $stmt->bind_param('is', $slotId, $bookingDate);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $ranges[] = [
                    'id'         => (int) $row['id'],
                    'start_time' => (string) $row['start_time'],
                    'end_time'   => (string) $row['end_time'],
                    'status'     => (string) $row['status'],
                ];
            }
            $stmt->close();
        }
        return $ranges;
    }
}

if (!function_exists('buildSlotTimeMatrix')) {
    /**
     * Build availability status for every fixed 1-hour slot on a given date.
     *
     * @param array<int, array{start_time: string, end_time: string, status: string}> $bookedRanges
     * @return array<int, array{start: string, end: string, label: string, state: string, selectable: bool}>
     */
    function buildSlotTimeMatrix(string $slotStatus, string $bookingDate, array $bookedRanges): array
    {
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');
        $matrix = [];

        foreach (getFixedTimeSlots() as $fixed) {
            $slotStartHis = $fixed['start'] . ':00';
            $slotEndHis   = $fixed['end'] . ':00';

            $state = 'available';
            $selectable = true;

            if ($slotStatus !== 'Available') {
                $state = strtolower($slotStatus);
                $selectable = false;
            } elseif ($bookingDate < $today || ($bookingDate === $today && $slotStartHis <= $nowTime)) {
                $state = 'past';
                $selectable = false;
            } else {
                foreach ($bookedRanges as $range) {
                    if (hasTimeOverlap($slotStartHis, $slotEndHis, $range['start_time'], $range['end_time'])) {
                        $state = 'booked';
                        $selectable = false;
                        break;
                    }
                }
            }

            $matrix[] = [
                'start'      => $fixed['start'],
                'end'        => $fixed['end'],
                'label'      => $fixed['label'],
                'state'      => $state,
                'selectable' => $selectable,
            ];
        }

        return $matrix;
    }
}

if (!function_exists('slotStatusBadgeClass')) {
    /**
     * Map parking_slots.status to Bootstrap badge classes.
     */
    function slotStatusBadgeClass(string $status): string
    {
        switch ($status) {
            case 'Available':
                return 'success';
            case 'Occupied':
                return 'danger';
            case 'Maintenance':
                return 'warning text-dark';
            default:
                return 'secondary';
        }
    }
}

if (!function_exists('bookingStatusBadgeClass')) {
    /**
     * Map bookings.status to Bootstrap badge classes.
     */
    function bookingStatusBadgeClass(string $status): string
    {
        switch ($status) {
            case 'Pending':
                return 'warning text-dark';
            case 'Confirmed':
                return 'primary';
            case 'Active':
                return 'info text-dark';
            case 'Completed':
                return 'success';
            case 'Cancelled':
                return 'secondary';
            default:
                return 'light text-dark';
        }
    }
}

if (!function_exists('getAllowedPaymentMethods')) {
    /**
     * Return supported payment methods for the checkout page.
     *
     * @return array<string, array{label: string, icon: string, description: string}>
     */
    function getAllowedPaymentMethods(): array
    {
        return [
            'UPI' => [
                'label'       => 'UPI',
                'icon'        => 'bi-phone',
                'description' => 'Pay instantly via GPay, PhonePe, Paytm, or BHIM UPI.',
            ],
            'Credit Card' => [
                'label'       => 'Credit Card',
                'icon'        => 'bi-credit-card',
                'description' => 'Visa, Mastercard, or RuPay credit cards.',
            ],
            'Debit Card' => [
                'label'       => 'Debit Card',
                'icon'        => 'bi-credit-card-2-front',
                'description' => 'Pay securely with your bank debit card.',
            ],
            'Net Banking' => [
                'label'       => 'Net Banking',
                'icon'        => 'bi-bank',
                'description' => 'Direct payment through supported internet banking portals.',
            ],
            'Digital Wallet' => [
                'label'       => 'Digital Wallet',
                'icon'        => 'bi-wallet2',
                'description' => 'Pay using ParkSmart / mobile wallet balance.',
            ],
        ];
    }
}
