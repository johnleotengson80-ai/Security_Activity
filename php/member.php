<?php

$next = query(
    getDatabase(),
    "SELECT s.slot_date, s.start_time, s.end_time
     FROM reservations r
     JOIN time_slots s ON s.id = r.slot_id
     WHERE r.user_id = ?
       AND r.status IN (
           'confirmed',
           'cancellation_requested'
       )
       AND TIMESTAMP(
           s.slot_date,
           s.start_time
       ) > NOW()
     ORDER BY s.slot_date, s.start_time
     LIMIT 1",
    [$_SESSION['user_id']]
)->fetch();

$summary = $next
    ? date('l, F j', strtotime($next['slot_date']))
    : 'No upcoming reservations';

$detail = $next
    ? date('g:i A', strtotime($next['start_time']))
        . ' - '
        . date('g:i A', strtotime($next['end_time']))
        . ' | Philippine time'
    : 'Choose a time slot from the gymnasium schedule.';

// Preserve absolute session expiration.

$elapsed = time() - (int) $_SESSION['login_time'];

$content = view('member', [
    'summary' => $summary,
    'detail' => $detail,
    'username' => $_SESSION['username'],

    'warning' => max(
        0,
        SESSION_WARNING_SECONDS - $elapsed
    ),

    'timeout' => max(
        0,
        SESSION_TIMEOUT_SECONDS - $elapsed
    )
]);