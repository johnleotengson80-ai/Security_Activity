<?php

$admin = $page === 'all_reservations';

$sql = 'SELECT
            r.id,
            r.status,
            r.cancellation_reason,
            r.group_name,
            s.slot_date,
            s.start_time,
            s.end_time,
            u.username,
            u.id_number,
            u.first_name,
            u.family_name
        FROM reservations r
        JOIN time_slots s ON s.id = r.slot_id
        JOIN users u ON u.id = r.user_id';

$where = [];
$params = [];

// Administrator reservation status filter.

$allowedStatuses = [
    'pending',
    'confirmed',
    'cancellation_requested',
    'cancelled'
];

$statusFilter = $admin
    ? gymField($_GET, 'status')
    : '';

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

// Members can only see their own reservations.

if (!$admin) {

    $where[] = 'r.user_id = ?';
    $params[] = $userId;

} else {

    if ($date !== '') {
        $where[] = 's.slot_date = ?';
        $params[] = $date;
    }

    if ($search !== '') {

        $where[] = "(
            LOCATE(?, u.username) > 0
            OR LOCATE(
                ?,
                CONCAT_WS(
                    ' ',
                    u.first_name,
                    u.family_name
                )
            ) > 0
            OR u.id_number = ?
        )";

        array_push(
            $params,
            $search,
            $search,
            $search
        );
    }
}

// Apply the status filter only for administrators.

if ($admin && $statusFilter !== '') {

    $where[] = 'r.status = ?';
    $params[] = $statusFilter;
}

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$rows = isset($errors['date'])
    ? []
    : query(
        $pdo,
        $sql . ' ORDER BY
            s.slot_date,
            s.start_time,
            r.id',
        $params
    )->fetchAll();

// ==========================================
// RESERVATION STATISTICS
// ==========================================

$counts = [
    'pending' => 0,
    'confirmed' => 0,
    'cancellation_requested' => 0,
    'cancelled' => 0
];

$statusLabels = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'cancellation_requested' => 'Cancellation requested',
    'cancelled' => 'Cancelled'
];

$statusDescriptions = [
    'pending' => 'Awaiting administrator approval.',
    'confirmed' => 'Your reservation is approved.',
    'cancellation_requested' =>
        'Awaiting cancellation approval. The time slot remains on hold.',
    'cancelled' =>
        'Cancellation confirmed. The reservation has been released.'
];

$upcoming = '';
$past = [];

$upcomingCount = 0;
$pastCount = 0;

// Administrator approval queue.

$approvalQueue = '';
$approvalCount = 0;
$bookingApprovalCount = 0;
$cancellationApprovalCount = 0;

$now = time();

// ==========================================
// PROCESS RESERVATIONS
// ==========================================

foreach ($rows as $row) {

    $starts = strtotime(
        $row['slot_date'] . ' ' . $row['start_time']
    );

    $status = $row['status'];

    if (isset($counts[$status])) {
        $counts[$status]++;
    }

    $actions = '';

    // Administrator booking approval.

    if (
        $admin &&
        $status === 'pending' &&
        $starts > $now
    ) {

        $actions = gymButton(
            'confirm_booking',
            (int) $row['id'],
            'Confirm reservation'
        );

    // Administrator cancellation approval.

    } elseif (
        $admin &&
        $status === 'cancellation_requested'
    ) {

        $actions = gymButton(
            'confirm_cancellation',
            (int) $row['id'],
            'Confirm cancellation'
        );

    // Member cancellation request.

    } elseif (
        !$admin &&
        $role !== 'admin' &&
        $starts > $now &&
        in_array(
            $status,
            ['confirmed', 'pending'],
            true
        )
    ) {

        $actions = view(
            'request_cancellation',
            [
                'csrf' => csrfToken(),
                'id' => $row['id'],

                'reason' =>
                    ($_POST['id'] ?? '') ===
                    (string) $row['id']
                        ? gymField($_POST, 'reason')
                        : ''
            ]
        );
    }

    $organizer = $admin
        ? $row['first_name'] . ' '
            . $row['family_name'] . ' ('
            . $row['username'] . ')'
        : '';

    $reason = $row['cancellation_reason'] ?? '';

    $description = $statusDescriptions[$status]
        ?? 'Review reservation details.';

    if ($admin && $status === 'confirmed') {
        $description = 'Reservation approved.';
    }

    $html = view(
        'reservation_row',
        [
            'id' => $row['id'],

            'group' => $row['group_name']
                ?: 'Gymnasium reservation',

            'date_label' => date(
                'l, F j, Y',
                strtotime($row['slot_date'])
            ),

            'time_label' =>
                gymTime($row['start_time'])
                . ' - '
                . gymTime($row['end_time']),

            'status_class' => isset($statusLabels[$status])
                ? $status
                : 'unknown',

            'status_label' =>
                $statusLabels[$status] ?? 'Unknown',

            'status_description' => $description,

            'organizer' => $organizer,

            'cancellation_reason' => $reason,

            'organizer_hidden' =>
                $admin ? '' : 'hidden',

            'reason_hidden' =>
                $reason !== '' ? '' : 'hidden',

            'actions_hidden' =>
                $actions !== '' ? '' : 'hidden'
        ],
        [
            'actions' => $actions
        ]
    );

    // Preserve the existing date-based grouping.

    // Prioritize administrator approval requests.

$needsApproval = $admin && (
    ($status === 'pending' && $starts > $now) ||
    $status === 'cancellation_requested'
);

if ($needsApproval) {

    $approvalQueue .= $html;
    $approvalCount++;

    if ($status === 'pending') {
        $bookingApprovalCount++;
    }

    if ($status === 'cancellation_requested') {
        $cancellationApprovalCount++;
    }

} elseif ($starts > $now) {

    $upcoming .= $html;
    $upcomingCount++;

} else {

    $past[] = $html;
    $pastCount++;
}
}

// ==========================================
// PAGE INFORMATION
// ==========================================

$values['title'] = $admin
    ? 'All reservations'
    : 'My reservations';

$values['instructions'] = $admin
    ? 'Review group booking requests and cancellation reasons.'
    : 'Track your reservation requests, approvals and cancellations.';

$values['page_label'] = $admin
    ? 'ADMINISTRATION'
    : 'MEMBER PORTAL';

$values['member_only_hidden'] = $admin
    ? 'hidden'
    : '';

$values['admin_only_hidden'] = $admin
    ? ''
    : 'hidden';

$values['pending_count'] = $counts['pending'];

$values['confirmed_count'] = $counts['confirmed'];

$values['cancellation_count'] =
    $counts['cancellation_requested'];

$values['cancelled_count'] = $counts['cancelled'];

$values['upcoming_count'] = $upcomingCount;

$values['past_count'] = $pastCount;

$values['upcoming_hidden'] =
    $upcomingCount > 0 ? 'hidden' : '';

$values['past_hidden'] =
    $pastCount > 0 ? 'hidden' : '';

$values['upcoming_empty'] = $admin
    ? 'No upcoming reservations match your selection.'
    : 'You have no upcoming reservation records.';

$values['past_empty'] =
    'No past reservation records to display.';

    // Administrator approval queue values.

$values['approval_count'] = $approvalCount;

$values['booking_approval_count'] =
    $bookingApprovalCount;

$values['cancellation_approval_count'] =
    $cancellationApprovalCount;

$values['approval_empty_hidden'] =
    $approvalCount > 0 ? 'hidden' : '';

$values['reservation_page_class'] =
    $admin ? 'admin-reservations' : 'member-reservations';

// Preserve selected status in the dropdown.

$values['status_all_selected'] =
    $statusFilter === '' ? 'selected' : '';

$values['status_pending_selected'] =
    $statusFilter === 'pending' ? 'selected' : '';

$values['status_confirmed_selected'] =
    $statusFilter === 'confirmed' ? 'selected' : '';

$values['status_requested_selected'] =
    $statusFilter === 'cancellation_requested'
        ? 'selected'
        : '';

$values['status_cancelled_selected'] =
    $statusFilter === 'cancelled' ? 'selected' : '';

// ==========================================
// RENDER PAGE
// ==========================================

$content = view(
    'reservations',
    $values,
    [
        'approval_queue' => $approvalQueue,

        'upcoming' => $upcoming,

        'past' => implode(
            '',
            array_reverse($past)
        ),

        'filters' => $admin
            ? view('reservation_filters', $values)
            : ''
    ]
);