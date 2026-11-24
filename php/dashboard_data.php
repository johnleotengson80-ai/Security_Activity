<?php
declare(strict_types=1);

function eventFilters(array $input): array
{
    $filters = [];
    foreach (['from', 'to', 'event', 'username', 'ip'] as $key) {
        $value = $input[$key] ?? '';
        if (!is_string($value)) throw new InvalidArgumentException("Enter one value for $key.");
        $filters[$key] = trim($value);
    }
    foreach (['from', 'to'] as $key) {
        $value = $filters[$key];
        if ($value === '') continue;
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
            throw new InvalidArgumentException("Choose a valid $key date.");
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException("Choose a valid $key date.");
        }
    }
    if ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to']) {
        throw new InvalidArgumentException('The end date must be on or after the start date.');
    }
    if ($filters['ip'] !== '' && !filter_var($filters['ip'], FILTER_VALIDATE_IP)) {
        throw new InvalidArgumentException('Enter a valid IPv4 or IPv6 address.');
    }
    if (strlen($filters['username']) > USERNAME_MAX || strlen($filters['event']) > 50) {
        throw new InvalidArgumentException('The username or event type is too long.');
    }
    return $filters;
}

function latestEvents(PDO $pdo, array $filters): array
{
    // Only these fixed SQL fragments enter the query. All filter values are bound separately.
    $conditions = ['from' => 'created_at >= ?', 'to' => 'created_at < DATE_ADD(?, INTERVAL 1 DAY)',
        'event' => 'event_type = ?', 'username' => 'username_typed = ?', 'ip' => 'ip_address = ?'];
    $where = [];
    $values = [];
    foreach ($conditions as $key => $condition) {
        if ($filters[$key] !== '') {
            $where[] = $condition;
            $values[] = $filters[$key];
        }
    }
    $sql = 'SELECT id, created_at, event_type, username_typed, user_id, ip_address, user_agent, details FROM activity_log';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    return query($pdo, $sql . ' ORDER BY created_at DESC, id DESC LIMIT 50', $values)->fetchAll();
}

function dashboardData(PDO $pdo, array $filters): array
{
    $now = new DateTimeImmutable();
    $end = $now->format('Y-m-d H:i:s');
    $start = $now->modify('-24 hours')->format('Y-m-d H:i:s');
    $counts = query($pdo, 'SELECT event_type, COUNT(*) FROM activity_log WHERE created_at BETWEEN ? AND ?
        GROUP BY event_type', [$now->format('Y-m-d 00:00:00'), $end])->fetchAll(PDO::FETCH_KEY_PAIR);
    $summary = [];
    foreach (['LOGIN_SUCCESS', 'LOGIN_FAILED', 'OTP_SENT', 'OTP_FAILED', 'ALERT_EMAIL_SENT'] as $event) {
        $summary[$event] = (int) ($counts[$event] ?? 0);
    }
    $summary['locked'] = (int) query($pdo, 'SELECT COUNT(*) FROM users WHERE lockout_until > ?', [$end])->fetchColumn();
    $summary['blocked'] = (int) query($pdo, 'SELECT COUNT(DISTINCT ip_address) FROM ip_blocks WHERE blocked_until > ?', [$end])->fetchColumn();

    // Each bar covers one hour. Include quiet hours so the time axis stays continuous.
    $buckets = query($pdo, "SELECT FLOOR((TIMESTAMPDIFF(SECOND, ?, created_at) - 1) / 3600) AS bucket, COUNT(*)
        FROM activity_log WHERE event_type = 'LOGIN_FAILED' AND created_at > ? AND created_at <= ?
        GROUP BY bucket", [$start, $start, $end])->fetchAll(PDO::FETCH_KEY_PAIR);
    $hours = [];
    for ($i = 0; $i < 24; $i++) {
        $hours[] = ['start' => $now->modify('-' . (24 - $i) . ' hours')->format('m-d H:i'),
            'failures' => (int) ($buckets[$i] ?? 0)];
    }
    $ips = query($pdo, "SELECT a.ip_address, COUNT(*) AS failures,
        EXISTS(SELECT 1 FROM ip_blocks b WHERE b.ip_address = a.ip_address AND b.blocked_until > ?) AS blocked
        FROM activity_log a WHERE a.event_type = 'LOGIN_FAILED' AND a.created_at > ? AND a.created_at <= ?
        GROUP BY a.ip_address ORDER BY failures DESC, a.ip_address LIMIT 5", [$end, $start, $end])->fetchAll();
    $flags = query($pdo, 'SELECT flag_date, pattern_type, target, details FROM security_flags
        ORDER BY flag_date DESC, id DESC LIMIT 50')->fetchAll();

    return ['updated' => $end, 'summary' => $summary, 'hours' => $hours, 'ips' => $ips, 'flags' => $flags,
        'events' => latestEvents($pdo, $filters)];
}
