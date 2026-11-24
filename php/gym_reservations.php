<?php
$admin = $page === 'all_reservations';
$sql = 'SELECT r.id, r.status, s.slot_date, s.start_time, s.end_time, u.username, u.id_number, u.first_name, u.family_name
    FROM reservations r JOIN time_slots s ON s.id = r.slot_id JOIN users u ON u.id = r.user_id';
$where = [];
$params = [];
if (!$admin) {
    $where[] = 'r.user_id = ?';
    $params[] = $userId;
} else {
    if ($date !== '') {
        $where[] = 's.slot_date = ?';
        $params[] = $date;
    }
    if ($search !== '') {
        $where[] = "(LOCATE(?, u.username) > 0 OR LOCATE(?, CONCAT_WS(' ', u.first_name, u.family_name)) > 0 OR u.id_number = ?)";
        array_push($params, $search, $search, $search);
    }
}
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$rows = isset($errors['date']) ? [] : query($pdo, $sql . ' ORDER BY s.slot_date, s.start_time, r.id', $params)->fetchAll();
$upcoming = '';
$past = [];
foreach ($rows as $row) {
    $starts = strtotime($row['slot_date'] . ' ' . $row['start_time']);
    $confirmed = $row['status'] === 'confirmed';
    $detail = ucfirst($row['status']);
    if ($admin) $detail .= ' · ' . $row['first_name'] . ' ' . $row['family_name'] . ' (' . $row['username'] . ')';
    $cancel = '';
    if ($confirmed && ($admin || time() <= $starts - CANCELLATION_HOURS * 3600)) {
        $cancel = gymButton('cancel', (int) $row['id'], 'Cancel reservation');
    } elseif ($confirmed && $starts > time()) {
        $detail .= ' · Cancellation closed';
    }
    $html = view('gym_row', ['title' => $row['slot_date'] . ' · ' . gymTime($row['start_time']) . ' – ' . gymTime($row['end_time']),
        'detail' => $detail], ['actions' => $cancel]);
    if ($starts > time()) $upcoming .= $html;
    else $past[] = $html;
}
$values['title'] = $admin ? 'All reservations' : 'My reservations';
$values['upcoming_empty'] = $upcoming === '' ? 'No upcoming reservations.' : '';
$values['past_empty'] = !$past ? 'No past reservations.' : '';
$content = view('reservations', $values, ['upcoming' => $upcoming, 'past' => implode('', array_reverse($past)),
    'filters' => $admin ? view('reservation_filters', $values) : '']);
