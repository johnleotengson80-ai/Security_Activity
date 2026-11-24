<?php
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/codes.php';

$pdo = getDatabase();
$errors = [];
$typed = $_SESSION['attempt_name'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

function input(string $name): string
{
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}

function formAllowed(string $username, bool $needsCaptcha = false): bool
{
    global $pdo, $errors;
    if (!verifyCsrf()) {
        $errors['form'] = 'Your session form expired. Please try again.';
        logActivity($pdo, 'CSRF_REJECTED', $username, null);
        return false;
    }
    if ($needsCaptcha) {
        $expected = $_SESSION['captcha_code'] ?? '';
        unset($_SESSION['captcha_code']);
        if ($expected === '' || !hash_equals($expected, input('captcha'))) {
            $errors['captcha'] = 'The CAPTCHA code is incorrect.';
            logActivity($pdo, 'CAPTCHA_FAILED', $username, null);
            return false;
        }
    }
    return true;
}

// Serialize submissions from an IP, then lock the account row across different IPs.
// MySQL releases the named lock when this request's PDO connection closes.
function beginAttempt(PDO $pdo, string $name): ?array
{
    $locked = query($pdo, 'SELECT GET_LOCK(?, 10)', ['gym.auth.' . clientIp()])->fetchColumn();
    if ((int) $locked !== 1) throw new RuntimeException('Authentication request timed out.');
    $pdo->beginTransaction();
    $user = query($pdo, 'SELECT *, GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), lockout_until)) AS wait_seconds
        FROM users WHERE username = ? FOR UPDATE', [$name])->fetch();
    return $user ?: null;
}

function ipWait(PDO $pdo): int
{
    return max(0, (int) query($pdo, 'SELECT TIMESTAMPDIFF(SECOND, NOW(), MAX(blocked_until))
        FROM ip_blocks WHERE ip_address = ?', [clientIp()])->fetchColumn());
}

function lockTier(int $count): array
{
    $tiers = [LOCKOUT_TIER_1_FAILURES => [1, LOCKOUT_TIER_1_SECONDS],
        LOCKOUT_TIER_2_FAILURES => [2, LOCKOUT_TIER_2_SECONDS],
        LOCKOUT_TIER_3_FAILURES => [3, LOCKOUT_TIER_3_SECONDS]];
    return $tiers[$count] ?? [0, $count > LOCKOUT_TIER_3_FAILURES ? LOCKOUT_TIER_3_SECONDS : 0];
}

function lockWait(PDO $pdo, ?array $user, string $name): int
{
    $accountWait = (int) ($user['wait_seconds'] ?? 0);
    if (!$user) {
        // Unknown names follow the same visible countdown, even in a new session.
        $past = query($pdo, 'SELECT COUNT(*) AS failures, TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS age
            FROM login_failures WHERE username_typed = ? AND user_id IS NULL', [$name])->fetch();
        [, $seconds] = lockTier((int) $past['failures']);
        $accountWait = $seconds - (int) $past['age'];
    }
    return max(ipWait($pdo), $accountWait, ($_SESSION['locked_until'] ?? 0) - time(), 0);
}

function accountAlert(PDO $pdo, array $user, string $title, int $count, string $typed): void
{
    $date = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    $body = view('alert_email', ['title' => $title, 'count' => $count,
        'date' => $date->format('Y-m-d h:i:s A'), 'ip' => clientIp(),
        'browser' => $_SERVER['HTTP_USER_AGENT'] ?? '', 'url' => RECOVERY_URL]);
    if (sendSystemEmail($user['email'], SYSTEM_NAME . ' - ' . $title, $body)) {
        logActivity($pdo, 'ALERT_EMAIL_SENT', $typed, (int) $user['id'], $title);
    }
}

function recordFailure(PDO $pdo, ?array $user, string $typed, string $reason): void
{
    $id = $user ? (int) $user['id'] : null;
    query($pdo, 'INSERT INTO login_failures (ip_address, username_typed, user_id) VALUES (?, ?, ?)',
        [clientIp(), $typed, $id]);
    logActivity($pdo, 'LOGIN_FAILED', $typed, $id, $reason);
    // Mirror visible thresholds for unknown usernames.
    $count = $user ? (int) $user['failed_login_count'] + 1 :
        (int) query($pdo, 'SELECT COUNT(*) FROM login_failures WHERE username_typed = ? AND user_id IS NULL', [$typed])->fetchColumn();
    [$tier, $seconds] = lockTier($count);
    if ($user) {
        query($pdo, 'UPDATE users SET failed_login_count = ?, lockout_until = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?',
            [$count, $seconds, $id]);
        if ($tier) logActivity($pdo, 'LOCKOUT_TIER_' . $tier, $typed, $id);
    }
    $recent = query($pdo, 'SELECT COUNT(*) FROM login_failures WHERE ip_address = ?
        AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)', [clientIp(), IP_FAILURE_WINDOW_SECONDS])->fetchColumn();
    if ($recent >= IP_FAILURE_LIMIT) {
        query($pdo, 'INSERT INTO ip_blocks (ip_address, blocked_until, reason) VALUES (?, DATE_ADD(NOW(), INTERVAL ? SECOND), ?)',
            [clientIp(), IP_BLOCK_SECONDS, 'Repeated authentication failures']);
        logActivity($pdo, 'IP_BLOCKED', $typed, $id);
        $seconds = max($seconds, IP_BLOCK_SECONDS);
    }
    $pdo->commit();
    $_SESSION['locked_until'] = time() + $seconds;
    $_SESSION['attempt_count'] = $count;
    if ($user && $tier) accountAlert($pdo, $user, 'Account lockout alert', $count, $typed);
}

function authView(string $name, array $values = [], array $fragments = []): string
{
    global $errors;
    foreach ($errors as $field => $error) $values['error_' . $field] = $error;
    $values['csrf'] = csrfToken();
    return view($name, $values, $fragments);
}
