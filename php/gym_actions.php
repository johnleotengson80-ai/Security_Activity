<?php
declare(strict_types=1);

function gymDate(string $value): bool
{
    if (!preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)) return false;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function gymField(array $input, string $key): string
{
    return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
}

function slotFields(array $input, array &$errors): array
{
    $date = gymField($input, 'slot_date');
    $start = gymField($input, 'start_time');
    $end = gymField($input, 'end_time');
    if (!gymDate($date) || $date < date('Y-m-d')) $errors['slot_date'] = 'Choose today or a future date.';
    $timePattern = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
    if (!preg_match($timePattern, $start)) $errors['start_time'] = 'Enter a valid start time.';
    elseif (!$errors && $date . ' ' . $start <= date('Y-m-d H:i')) $errors['start_time'] = 'Choose a future start time.';
    if (!preg_match($timePattern, $end) || $end <= $start) $errors['end_time'] = 'End time must be later than start time on the same day.';
    return [$date, $start, $end];
}

function loadSlot(PDO $pdo, int $id): array
{
    $slot = query($pdo, 'SELECT * FROM time_slots WHERE id = ? FOR UPDATE', [$id])->fetch();
    if (!$slot) throw new DomainException('That time slot no longer exists.');
    return $slot;
}

// Outer alias s is the candidate slot. Adjacent intervals may be reserved independently.
const VENUE_HOLD = "(SELECT r.status FROM reservations r JOIN time_slots t ON t.id = r.slot_id
    WHERE r.status <> 'cancelled' AND t.slot_date = s.slot_date
    AND t.start_time < s.end_time AND t.end_time > s.start_time ORDER BY r.id LIMIT 1)";

function bookSlot(PDO $pdo, int $id, int $userId, string $group): string
{
    $group = trim($group);
    if (!preg_match('/\A[^\p{Cc}]{1,100}\z/u', $group) || $group === '') {
        throw new DomainException('Enter a group name of up to 100 characters.');
    }
    $slot = loadSlot($pdo, $id);
    if (!$slot['active'] || $slot['slot_date'] . ' ' . $slot['start_time'] <= date('Y-m-d H:i:s') ||
        query($pdo, 'SELECT id FROM blocked_dates WHERE blocked_date = ?', [$slot['slot_date']])->fetchColumn()) {
        throw new DomainException('This time slot is closed to bookings.');
    }
    if (query($pdo, 'SELECT ' . VENUE_HOLD . ' FROM time_slots s WHERE s.id = ?', [$id])->fetchColumn()) {
        throw new DomainException('Another request or reservation already holds this time.');
    }
    $daily = query($pdo, "SELECT COUNT(*) FROM reservations r JOIN time_slots s ON s.id = r.slot_id
        WHERE r.user_id = ? AND s.slot_date = ? AND r.status <> 'cancelled'", [$userId, $slot['slot_date']])->fetchColumn();
    if ($daily >= MAX_DAILY_BOOKINGS) throw new DomainException('You have reached the daily limit of ' . MAX_DAILY_BOOKINGS . ' bookings.');

    query($pdo, "INSERT INTO reservations (user_id, slot_id, group_name, status) VALUES (?, ?, ?, 'pending')", [$userId, $id, $group]);
    return 'Reservation request submitted for admin confirmation.';
}

function requestCancellation(PDO $pdo, int $id, int $userId, string $reason): string
{
    $reason = trim($reason);
    if (!preg_match('/\A(?=.*\S).{1,500}\z/us', $reason)) throw new DomainException('Enter a cancellation reason of up to 500 characters.');
    $changed = query($pdo, "UPDATE reservations r JOIN time_slots s ON s.id = r.slot_id
        SET r.status = 'cancellation_requested', r.cancellation_reason = ?
        WHERE r.id = ? AND r.user_id = ? AND r.status IN ('pending','confirmed')
        AND TIMESTAMP(s.slot_date, s.start_time) > NOW()", [$reason, $id, $userId])->rowCount();
    if (!$changed) throw new DomainException('You can request cancellation only for your own upcoming booking or request.');
    return 'Cancellation sent to the admin. The slot stays on hold until confirmed.';
}

function confirmReservationAction(PDO $pdo, int $id, string $action): string
{
    if ($action === 'confirm_cancellation') {
        $changed = query($pdo, "UPDATE reservations SET status = 'cancelled', cancelled_at = NOW()
            WHERE id = ? AND status = 'cancellation_requested'", [$id])->rowCount();
        if (!$changed) throw new DomainException('There is no pending cancellation to confirm.');
        return 'Cancellation confirmed. The reservation hold has been released.';
    }
    $changed = query($pdo, "UPDATE reservations r JOIN time_slots s ON s.id = r.slot_id
        LEFT JOIN blocked_dates b ON b.blocked_date = s.slot_date
        SET r.status = 'confirmed' WHERE r.id = ? AND r.status = 'pending' AND s.active = 1
        AND b.id IS NULL AND TIMESTAMP(s.slot_date, s.start_time) > NOW()", [$id])->rowCount();
    if (!$changed) throw new DomainException('Only a pending request for an open, upcoming time slot can be confirmed.');
    return 'Reservation confirmed for the group.';
}

function saveSlot(PDO $pdo, int $id, array $fields): string
{
    [$date, $start, $end] = $fields;
    if ($date . ' ' . $start <= date('Y-m-d H:i')) throw new DomainException('Choose a future start time.');
    if (query($pdo, 'SELECT id FROM time_slots WHERE slot_date = ? AND start_time < ? AND end_time > ? AND id <> ? LIMIT 1',
        [$date, $end, $start, $id])->fetchColumn()) {
        throw new DomainException('Choose a time that does not overlap another gymnasium slot.');
    }
    if (!$id) {
        query($pdo, 'INSERT INTO time_slots (slot_date, start_time, end_time, capacity) VALUES (?, ?, ?, 1)', $fields);
        return 'Time slot created.';
    }
    $slot = loadSlot($pdo, $id);
    if ($slot['slot_date'] . ' ' . $slot['start_time'] <= date('Y-m-d H:i:s')) throw new DomainException('A slot that has started cannot be rescheduled.');
    if ($date !== $slot['slot_date']) {
        $overLimit = query($pdo, "SELECT other.user_id FROM reservations booked
            JOIN reservations other ON other.user_id = booked.user_id AND other.status <> 'cancelled'
            JOIN time_slots dest ON dest.id = other.slot_id
            WHERE booked.slot_id = ? AND booked.status <> 'cancelled' AND dest.slot_date = ?
            GROUP BY other.user_id HAVING COUNT(*) >= ? LIMIT 1", [$id, $date, MAX_DAILY_BOOKINGS])->fetchColumn();
        if ($overLimit) throw new DomainException('Moving this slot would exceed a member’s daily booking limit.');
    }
    query($pdo, 'UPDATE time_slots SET slot_date = ?, start_time = ?, end_time = ?, capacity = 1 WHERE id = ?',
        [$date, $start, $end, $id]);
    return 'Time slot updated.';
}

function manageSchedule(PDO $pdo, string $action, int $id, string $date): string
{
    if ($action === 'open_slot' || $action === 'close_slot') {
        loadSlot($pdo, $id);
        query($pdo, 'UPDATE time_slots SET active = ? WHERE id = ?', [(int) ($action === 'open_slot'), $id]);
        return $action === 'open_slot' ? 'Slot opened.' : 'Slot closed to new bookings.';
    }
    if (!gymDate($date) || $date < date('Y-m-d')) throw new DomainException('Select today or a future date.');
    if ($action === 'block_date') {
        if (!query($pdo, 'SELECT id FROM blocked_dates WHERE blocked_date = ?', [$date])->fetchColumn()) {
            query($pdo, 'INSERT INTO blocked_dates (blocked_date) VALUES (?)', [$date]);
        }
        return 'Date closed to new bookings.';
    }
    query($pdo, 'DELETE FROM blocked_dates WHERE blocked_date = ?', [$date]);
    return 'Date reopened.';
}
