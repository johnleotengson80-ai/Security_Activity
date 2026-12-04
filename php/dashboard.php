<?php
declare(strict_types=1);

$json = $page === 'dashboard_data';
if ($json) header('Content-Type: application/json; charset=utf-8');
if (!$loggedIn) {
    if (!$json) redirect('login');
    http_response_code(401);
    echo json_encode(['error' => 'Please log in.']);
    exit;
}

$pdo = getDatabase();
// Recheck the stored role on every request so revocation takes effect on the next refresh.
$role = query($pdo, 'SELECT role FROM users WHERE id = ? AND email_verified = 1',
    [$_SESSION['user_id']])->fetchColumn();
if ($role !== 'admin') {
    logActivity($pdo, 'ADMIN_ACCESS_DENIED', $_SESSION['username'], $_SESSION['user_id'], $page);
    http_response_code(403);
    if ($json) {
        echo json_encode(['error' => 'Access denied']);
        exit;
    }
    $content = view('access_denied');
    return;
}
if ($json) {
    require_once __DIR__ . '/dashboard_data.php';
    try {
        $filters = eventFilters($_GET);
        echo json_encode(dashboardData($pdo, $filters), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (InvalidArgumentException $error) {
        http_response_code(422);
        echo json_encode(['error' => $error->getMessage()]);
    }
    exit;
}
logActivity($pdo, 'ADMIN_VIEWED_DASHBOARD', $_SESSION['username'], $_SESSION['user_id']);
$elapsed = time() - (int) $_SESSION['login_time'];

$content = view('dashboard', [
    'warning' => max(0, SESSION_WARNING_SECONDS - $elapsed),
    'timeout' => max(0, SESSION_TIMEOUT_SECONDS - $elapsed),
    'refresh' => DASHBOARD_REFRESH_SECONDS,
    'max_name' => USERNAME_MAX
], [
    'event_options' => options(array_combine(ACTIVITY_EVENTS, ACTIVITY_EVENTS))
]);
