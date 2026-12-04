<?php
$admin = $page === 'manage_slots';
require_once __DIR__ . '/schedule.php';
$selected = isset($errors['date']) ? new DateTimeImmutable('today') : new DateTimeImmutable($date);
$week = scheduleWeek($selected);
$slots = [];
$blocked = false;
$slotRows = '';
if (!isset($errors['date'])) {
    $blocked = (bool) query($pdo, 'SELECT id FROM blocked_dates WHERE blocked_date = ?', [$date])->fetchColumn();
    $sql = "SELECT s.*, b.id IS NOT NULL AS closed, " . VENUE_HOLD . " AS booked,
        (SELECT r.status FROM reservations r WHERE r.slot_id = s.id AND r.user_id = ? AND r.status <> 'cancelled' LIMIT 1) AS mine
        FROM time_slots s LEFT JOIN blocked_dates b ON b.blocked_date = s.slot_date
        WHERE s.slot_date BETWEEN ? AND ?";
    if (!$admin) $sql .= ' AND s.active = 1 AND TIMESTAMP(s.slot_date, s.start_time) > NOW()';
    $slots = query($pdo, $sql . ' ORDER BY s.start_time, s.id', [$userId, $week->format('Y-m-d'), $week->modify('+6 days')->format('Y-m-d')])->fetchAll();
    foreach ($slots as $slot) {
        if ($slot['slot_date'] !== $date) continue;
        $id = (int) $slot['id'];
        $state = venueStatus($slot);
        $actionHtml = '';
        if ($admin) {
            $state .= $slot['active'] ? ' · Active' : ' · Inactive';
            if ($slot['slot_date'] . ' ' . $slot['start_time'] > date('Y-m-d H:i:s')) {
                $actionHtml = view('slot_edit_link', ['date' => $date, 'id' => $id]);
                $actionHtml .= gymButton($slot['active'] ? 'close_slot' : 'open_slot', $id, $slot['active'] ? 'Deactivate' : 'Activate');
            }
        } elseif ($role !== 'admin' && !$slot['booked'] && !$blocked) {
            $actionHtml = view('group_booking', ['csrf' => csrfToken(), 'id' => $id,
                'group' => ($_POST['id'] ?? '') === (string) $id ? gymField($_POST, 'group_name') : '']);
        }
        $slotRows .= view('schedule_item', ['id' => $id, 'tone' => scheduleTone($slot),
            'time' => gymTime($slot['start_time']) . ' - ' . gymTime($slot['end_time']), 'state' => $state], ['actions' => $actionHtml]);
    }
}
$values['page'] = $page;
$values['date_status'] = $blocked ? 'This date is closed to new bookings.' : '';
$controls = view('slot_date_filter', $values);
if ($admin && gymDate($date) && $date >= date('Y-m-d')) {
    $controls .= gymButton($blocked ? 'unblock_date' : 'block_date', 0, $blocked ? 'Reopen date' : 'Block date', $date);
}
$fragments = ['board' => scheduleBoard($page, $selected, $slots, $slotRows, $controls, $values['date_status'])];
if (!$admin) {
    $content = view('slots', $values, $fragments);
    return;
}

// ==========================================
// ADMIN WEEKLY SLOT STATISTICS
// ==========================================

$weeklyStats = [
    'total' => 0,
    'available' => 0,
    'reserved' => 0,
    'closed' => 0
];

$now = date('Y-m-d H:i:s');

foreach ($slots as $slot) {

    $weeklyStats['total']++;

    $slotStart =
        $slot['slot_date'] . ' ' . $slot['start_time'];

    if (!empty($slot['booked'])) {

        $weeklyStats['reserved']++;

    } elseif (
        !$slot['active'] ||
        !empty($slot['closed']) ||
        $slotStart <= $now
    ) {

        $weeklyStats['closed']++;

    } else {

        $weeklyStats['available']++;
    }
}

$values['total_slots'] = $weeklyStats['total'];

$values['available_slots'] = $weeklyStats['available'];

$values['reserved_slots'] = $weeklyStats['reserved'];

$values['closed_slots'] = $weeklyStats['closed'];

$form = ['slot_date' => $date, 'start_time' => '', 'end_time' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['create', 'edit'], true)) {
    foreach (array_keys($form) as $field) $form[$field] = gymField($_POST, $field);
} elseif ($editing) {
    $existing = query($pdo, 'SELECT * FROM time_slots WHERE id = ?', [$editing])->fetch();
    if ($existing) {
        $form = ['slot_date' => $existing['slot_date'], 'start_time' => substr($existing['start_time'], 0, 5),
            'end_time' => substr($existing['end_time'], 0, 5)];
    } else {
        $values['error'] = 'That slot no longer exists.';
        $editing = 0;
    }
}
foreach ($form as $key => $value) {
    $values[$key] = $value;
    $values[$key . '_error'] = $errors[$key] ?? '';
}
$values['id'] = $editing;
$values['action'] = $editing ? 'edit' : 'create';
$values['form_title'] = $editing ? 'Edit slot' : 'Create slot';
$fragments['cancel_edit'] = $editing ? view('slot_cancel_edit', ['date' => $date]) : '';
$content = view('manage_slots', $values, $fragments);
