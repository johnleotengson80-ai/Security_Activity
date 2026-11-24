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
    $capacity = gymField($input, 'capacity');
    if (!gymDate($date) || $date < date('Y-m-d')) $errors['slot_date'] = 'Choose today or a future date.';
    $timePattern = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
    if (!preg_match($timePattern, $start)) $errors['start_time'] = 'Enter a valid start time.';
    elseif (!$errors && $date . ' ' . $start <= date('Y-m-d H:i')) $errors['start_time'] = 'Choose a future start time.';
    if (!preg_match($timePattern, $end) || $end <= $start) $errors['end_time'] = 'End time must be later than start time on the same day.';
    if (!ctype_digit($capacity) || (int) $capacity < 1 || (int) $capacity > 65535) {
        $errors['capacity'] = 'Enter a whole number from 1 to 65535.';
    }
    return [$date, $start, $end, (int) $capacity];
}

function loadSlot(PDO $pdo, int $id): array
{
    $slot = query($pdo, 'SELECT * FROM time_slots WHERE id = ? FOR UPDATE', [$id])->fetch();
    if (!$slot) throw new DomainException('That time slot no longer exists.');
    return $slot;
}

function bookSlot(PDO $pdo, int $id, int $userId): string
{
    $slot = loadSlot($pdo, $id);
    if (!$slot['active'] || $slot['slot_date'] . ' ' . $slot['start_time'] <= date('Y-m-d H:i:s') ||
        query($pdo, 'SELECT id FROM blocked_dates WHERE blocked_date = ?', [$slot['slot_date']])->fetchColumn()) {
        throw new DomainException('This time slot is closed to bookings.');
    }
    $reservation = query($pdo, 'SELECT id, status FROM reservations WHERE slot_id = ? AND user_id = ?', [$id, $userId])->fetch();
    if ($reservation && $reservation['status'] === 'confirmed') throw new DomainException('You already booked this slot.');
    $used = query($pdo, "SELECT COUNT(*) FROM reservations WHERE slot_id = ? AND status = 'confirmed'", [$id])->fetchColumn();
    if ($used >= $slot['capacity']) throw new DomainException('This slot is full. Please choose another time.');
    $daily = query($pdo, "SELECT COUNT(*) FROM reservations r JOIN time_slots s ON s.id = r.slot_id
        WHERE r.user_id = ? AND s.slot_date = ? AND r.status = 'confirmed'", [$userId, $slot['slot_date']])->fetchColumn();
    if ($daily >= MAX_DAILY_BOOKINGS) throw new DomainException('You have reached the daily limit of ' . MAX_DAILY_BOOKINGS . ' bookings.');

    if ($reservation) {
        query($pdo, "UPDATE reservations SET status = 'confirmed', cancelled_at = NULL, created_at = NOW() WHERE id = ?", [$reservation['id']]);
    } else {
        query($pdo, 'INSERT INTO reservations (user_id, slot_id) VALUES (?, ?)', [$userId, $id]);
    }
    return 'Reservation confirmed.';
}

function cancelBooking(PDO $pdo, int $id, int $userId, bool $admin): string
{
    $row = query($pdo, 'SELECT r.user_id, r.status, TIMESTAMP(s.slot_date, s.start_time) AS starts
        FROM reservations r JOIN time_slots s ON r.slot_id = s.id WHERE r.id = ? FOR UPDATE', [$id])->fetch();
    if (!$row || (!$admin && (int) $row['user_id'] !== $userId)) throw new DomainException('Reservation not found.');
    if ($row['status'] === 'cancelled') return 'Reservation already cancelled.';
    if (!$admin && time() > strtotime($row['starts']) - CANCELLATION_HOURS * 3600) {
        throw new DomainException('Member cancellation closes ' . CANCELLATION_HOURS . ' hours before the start.');
    }
    query($pdo, "UPDATE reservations SET status = 'cancelled', cancelled_at = NOW() WHERE id = ?", [$id]);
    return 'Reservation cancelled.';
}

function saveSlot(PDO $pdo, int $id, array $fields): string
{
    [$date, $start, $end, $capacity] = $fields;
    if ($date . ' ' . $start <= date('Y-m-d H:i')) throw new DomainException('Choose a future start time.');
    if (!$id) {
        query($pdo, 'INSERT INTO time_slots (slot_date, start_time, end_time, capacity) VALUES (?, ?, ?, ?)', $fields);
        return 'Time slot created.';
    }
    $slot = loadSlot($pdo, $id);
    if ($slot['slot_date'] . ' ' . $slot['start_time'] <= date('Y-m-d H:i:s')) throw new DomainException('A slot that has started cannot be rescheduled.');
    $used = query($pdo, "SELECT COUNT(*) FROM reservations WHERE slot_id = ? AND status = 'confirmed'", [$id])->fetchColumn();
    if ($used > $capacity) throw new DomainException('Capacity must cover the ' . $used . ' confirmed bookings.');
    if ($date !== $slot['slot_date']) {
        $overLimit = query($pdo, "SELECT other.user_id FROM reservations booked
            JOIN reservations other ON other.user_id = booked.user_id AND other.status = 'confirmed'
            JOIN time_slots dest ON dest.id = other.slot_id
            WHERE booked.slot_id = ? AND booked.status = 'confirmed' AND dest.slot_date = ?
            GROUP BY other.user_id HAVING COUNT(*) >= ? LIMIT 1", [$id, $date, MAX_DAILY_BOOKINGS])->fetchColumn();
        if ($overLimit) throw new DomainException('Moving this slot would exceed a member’s daily booking limit.');
    }
    query($pdo, 'UPDATE time_slots SET slot_date = ?, start_time = ?, end_time = ?, capacity = ? WHERE id = ?',
        [$date, $start, $end, $capacity, $id]);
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
