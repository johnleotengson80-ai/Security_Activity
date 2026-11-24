<?php
declare(strict_types=1);

require_once __DIR__ . '/php/helpers.php';
require_once __DIR__ . '/php/db.php';
require_once __DIR__ . '/php/view.php';

$page = $_GET['page'] ?? 'home';
header('Cache-Control: no-store, max-age=0');
if (!empty($_SESSION['logged_in'])) {
    if (time() - $_SESSION['last_activity'] >= IDLE_TIMEOUT_SECONDS) {
        endSession();
        if ($page === 'dashboard_data') {
            http_response_code(401);
            header('Content-Type: application/json');
            exit(json_encode(['error' => 'Please log in.']));
        }
        redirect('login');
    }
    // A background refresh must not keep an idle administrator signed in.
    if ($page !== 'dashboard_data') $_SESSION['last_activity'] = time();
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
        if (!$loggedIn) {
            $content = view('home');
            break;
        }
        // The signed-in Home link opens the protected member page.
    case 'member':
        if (!$loggedIn) redirect('login');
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

$nav = view('nav_link', ['page' => 'home', 'label' => 'Home']);
if ($loggedIn) {
    $nav .= view('nav_link', ['page' => 'slots', 'label' => 'Book a slot']);
    $nav .= view('nav_link', ['page' => 'my_reservations', 'label' => 'My reservations']);
    if ($_SESSION['role'] === 'admin') {
        $nav .= view('nav_link', ['page' => 'manage_slots', 'label' => 'Manage slots']);
        $nav .= view('nav_link', ['page' => 'all_reservations', 'label' => 'All reservations']);
        $nav .= view('nav_link', ['page' => 'dashboard', 'label' => 'Security dashboard']);
    }
    $nav .= view('logout', ['csrf' => csrfToken()]);
} else {
    if ($page !== 'register') $nav .= view('nav_link', ['page' => 'register', 'label' => 'Register']);
    if ($page !== 'login') $nav .= view('nav_link', ['page' => 'login', 'label' => 'Log-in']);
}
echo view('layout', ['system' => SYSTEM_NAME, 'year' => CURRENT_YEAR, 'owner' => COPYRIGHT_OWNER],
    ['nav' => $nav, 'content' => $content]);
