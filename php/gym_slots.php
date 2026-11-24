<?php
$admin = $page === 'manage_slots';
$blocked = false;
$slotRows = '';
if (!isset($errors['date'])) {
    $blocked = (bool) query($pdo, 'SELECT id FROM blocked_dates WHERE blocked_date = ?', [$date])->fetchColumn();
    $sql = "SELECT s.*, (SELECT COUNT(*) FROM reservations r WHERE r.slot_id = s.id AND r.status = 'confirmed') AS booked,
        EXISTS(SELECT 1 FROM reservations r WHERE r.slot_id = s.id AND r.user_id = ? AND r.status = 'confirmed') AS mine
        FROM time_slots s WHERE s.slot_date = ?";
    if (!$admin) $sql .= ' AND s.active = 1 AND TIMESTAMP(s.slot_date, s.start_time) > NOW()';
    $slots = query($pdo, $sql . ' ORDER BY s.start_time, s.id', [$userId, $date])->fetchAll();
    foreach ($slots as $slot) {
        $id = (int) $slot['id'];
        $left = max(0, $slot['capacity'] - $slot['booked']);
        $actionHtml = '';
        $state = $left . ' of ' . $slot['capacity'] . ' spots left';
        if ($admin) {
            $state .= $slot['active'] ? ' · Active' : ' · Inactive';
            if ($slot['slot_date'] . ' ' . $slot['start_time'] > date('Y-m-d H:i:s')) {
                $actionHtml = view('slot_edit_link', ['date' => $date, 'id' => $id]);
                $actionHtml .= gymButton($slot['active'] ? 'close_slot' : 'open_slot', $id, $slot['active'] ? 'Deactivate' : 'Activate');
            }
        } elseif ($slot['mine']) {
            $state .= ' · You are booked';
        } elseif (!$left) {
            $state .= ' · Full';
        } elseif (!$blocked) {
            $actionHtml = gymButton('book', $id, 'Book slot');
        }
        $slotRows .= view('gym_row', ['title' => gymTime($slot['start_time']) . ' – ' . gymTime($slot['end_time']),
            'detail' => $state], ['actions' => $actionHtml]);
    }
}
$values['page'] = $page;
$values['date_status'] = $blocked ? 'This date is closed to new bookings.' : '';
$values['empty'] = !$slotRows && !isset($errors['date']) ? 'No time slots for this date.' : '';
$fragments = ['rows' => $slotRows, 'date_filter' => view('slot_date_filter', $values)];
if (!$admin) {
    $content = view('slots', $values, $fragments);
    return;
}
$form = ['slot_date' => $date, 'start_time' => '', 'end_time' => '', 'capacity' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['create', 'edit'], true)) {
    foreach (array_keys($form) as $field) $form[$field] = gymField($_POST, $field);
} elseif ($editing) {
    $existing = query($pdo, 'SELECT * FROM time_slots WHERE id = ?', [$editing])->fetch();
    if ($existing) {
        $form = ['slot_date' => $existing['slot_date'], 'start_time' => substr($existing['start_time'], 0, 5),
            'end_time' => substr($existing['end_time'], 0, 5), 'capacity' => $existing['capacity']];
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
$fragments['close_date'] = gymDate($date) && $date >= date('Y-m-d')
    ? gymButton($blocked ? 'unblock_date' : 'block_date', 0, $blocked ? 'Reopen date' : 'Block date', $date) : '';
$fragments['cancel_edit'] = $editing ? view('slot_cancel_edit', ['date' => $date]) : '';
$content = view('manage_slots', $values, $fragments);
