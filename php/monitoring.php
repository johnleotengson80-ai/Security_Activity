<?php
declare(strict_types=1);

function monitoringFindings(PDO $pdo, string $start, string $end): array
{
    $findings = [];
    $groups = [
        'IP_FAILURES' => ['ip_address', 'COUNT(*)', IP_FAILURE_LIMIT, 'failed log-ins'],
        'USERNAME_MULTIPLE_IPS' => ['LOWER(username_typed)', 'COUNT(DISTINCT ip_address)', MONITOR_USERNAME_IPS, 'distinct IP addresses'],
    ];
    foreach ($groups as $pattern => [$target, $count, $minimum, $description]) {
        $rows = query($pdo, "SELECT $target AS target, $count AS total, DATE(MAX(created_at)) AS day
            FROM activity_log WHERE event_type = 'LOGIN_FAILED' AND created_at > ? AND created_at <= ?
            GROUP BY $target HAVING $count >= ?", [$start, $end, $minimum]);
        foreach ($rows as $row) {
            if ($row['target'] === null || $row['target'] === '') continue;
            $findings[] = [$pattern, $row['target'], $row['day'], $row['total'] . ' ' . $description . ' in 24 hours.'];
        }
    }

    // Look at the latest five attempts for each account. This also catches bursts across an hour or midnight.
    $rows = query($pdo, "SELECT user_id, LOWER(username_typed) AS name, created_at FROM activity_log
        WHERE event_type = 'OTP_FAILED' AND created_at > ? AND created_at <= ?
        ORDER BY created_at, id", [$start, $end]);
    $recent = [];
    $bursts = [];
    foreach ($rows as $row) {
        if ($row['user_id'] === null && !$row['name']) continue;
        $account = $row['user_id'] === null ? 'username ' . $row['name'] : 'user ID ' . $row['user_id'];
        $times = $recent[$account] ?? [];
        $times[] = strtotime($row['created_at']);
        if (count($times) > MONITOR_OTP_FAILURES) array_shift($times);
        $recent[$account] = $times;
        if (count($times) === MONITOR_OTP_FAILURES && end($times) - $times[0] <= MONITOR_OTP_WINDOW_SECONDS) {
            $day = substr($row['created_at'], 0, 10);
            $bursts[$account . '/' . $day] = ['OTP_FAILURE_BURST', $account, $day,
                MONITOR_OTP_FAILURES . ' OTP failures within ' . (MONITOR_OTP_WINDOW_SECONDS / 60) . ' minutes.'];
        }
    }
    $rows = query($pdo, "SELECT LOWER(username_typed) AS target, DATE(created_at) AS day, MIN(TIME(created_at)) AS first_login
        FROM activity_log WHERE event_type = 'LOGIN_SUCCESS' AND created_at > ? AND created_at <= ?
        AND HOUR(created_at) < ? GROUP BY LOWER(username_typed), DATE(created_at)", [$start, $end, MONITOR_NIGHT_END_HOUR]);
    foreach ($rows as $row) {
        $findings[] = ['EARLY_LOGIN', $row['target'], $row['day'], 'Successful log-in at ' . $row['first_login'] . ' Philippine time.'];
    }
    return array_merge($findings, array_values($bursts));
}
