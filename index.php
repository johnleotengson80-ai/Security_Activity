<?php
declare(strict_types=1);

require_once __DIR__ . '/php/helpers.php';
require_once __DIR__ . '/php/db.php';
require_once __DIR__ . '/php/view.php';

$page = $_GET['page'] ?? 'home';
header('Cache-Control: no-store, max-age=0');
// Enforce idle and absolute session timeouts.
if (!empty($_SESSION['logged_in'])) {
    $now = time();

    $loginTime = (int) ($_SESSION['login_time'] ?? 0);
    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);

    // Absolute timeout: expires regardless of user activity.
    $absoluteExpired =
        $loginTime <= 0 ||
        ($now - $loginTime) >= SESSION_TIMEOUT_SECONDS;

    // Idle timeout: expires after inactivity.
    $idleExpired =
        $lastActivity <= 0 ||
        ($now - $lastActivity) >= IDLE_TIMEOUT_SECONDS;

    // End the session if either timeout is reached.
    if ($absoluteExpired || $idleExpired) {
        endSession();

        if ($page === 'dashboard_data') {
            http_response_code(401);
            header('Content-Type: application/json');

            exit(json_encode([
                'error' => 'Your session has expired. Please log in again.'
            ]));
        }

        redirect('login');
    }

    // Background refresh must not extend the idle session.
    if ($page !== 'dashboard_data') {
        $_SESSION['last_activity'] = $now;
    }
}
if ($page === 'captcha') {
    require __DIR__ . '/php/captcha.php';
    exit;
}
if ($page === 'check_username') {
    header('Content-Type: application/json');
    $name = $_GET['username'] ?? '';
    $available = false;
    if (is_string($name) && validUsername($name)) {
        $available = !query(getDatabase(), 'SELECT id FROM users WHERE username = ?', [$name])->fetch();
    }
    echo json_encode(['available' => $available]);
    exit;
}
$loggedIn = !empty($_SESSION['logged_in']);
$isAdmin = $loggedIn && $_SESSION['role'] === 'admin';
if ($page === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf()) {
        endSession();
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        logActivity(getDatabase(), 'CSRF_REJECTED', $_SESSION['username'] ?? null, $_SESSION['user_id'] ?? null);
    }
    redirect('home');
}
if ($loggedIn && !in_array($page, ['home', 'member', 'dashboard', 'dashboard_data', 'slots', 'my_reservations', 'manage_slots', 'all_reservations'], true)) redirect('member');

switch ($page) {
    case 'home':
    case 'member':
        if (!$loggedIn) redirect('login');
        if ($isAdmin) redirect('manage_slots');
        require __DIR__ . '/php/member.php';
        break;
    case 'slots':
    case 'my_reservations':
    case 'manage_slots':
    case 'all_reservations':
        require __DIR__ . '/php/gym.php';
        break;
    case 'dashboard':
    case 'dashboard_data':
        require __DIR__ . '/php/dashboard.php';
        break;
    case 'privacy':
        $content = view('privacy');
        break;
    case 'register':
    case 'otp':
        require __DIR__ . '/php/' . $page . '.php';
        break;
    case 'login':
    case 'forgot':
    case 'questions':
    case 'login_otp':
    case 'reset_otp':
    case 'reset_password':
        require_once __DIR__ . '/php/auth.php';
        require __DIR__ . '/php/' . (in_array($page, ['login_otp', 'reset_otp']) ? 'auth_otp' : $page) . '.php';
        break;
    default:
        http_response_code(404);
        exit('Page Not Found');
}

$links = [];
if ($isAdmin) {
    $links = ['manage_slots' => 'Manage slots', 'all_reservations' => 'All reservations', 'dashboard' => 'Security dashboard'];
} elseif ($loggedIn) {
    $links = ['slots' => 'Bookings', 'my_reservations' => 'My reservations'];
}
$nav = '';
foreach ($links as $route => $label) {
    $active = $page === $route;
    $nav .= view('nav_link', ['page' => $route, 'label' => $label, 'current' => $active ? 'page' : 'false']);
}
$account = $loggedIn ? view('logout', ['csrf' => csrfToken()]) :
    view('nav_link', ['page' => 'login', 'label' => 'Log-in', 'current' => $page === 'login' ? 'page' : 'false']);
echo view('layout', ['system' => SYSTEM_NAME, 'year' => CURRENT_YEAR, 'owner' => COPYRIGHT_OWNER,
    'auth_version' => filemtime(__DIR__ . '/js/auth.js')],
    ['nav' => $nav, 'account' => $account, 'content' => $content]);
