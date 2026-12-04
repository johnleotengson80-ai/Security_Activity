<?php
declare(strict_types=1);
require_once __DIR__ . '/gym_actions.php';

if (!$loggedIn) redirect('login');
$pdo = getDatabase();
$userId = (int) $_SESSION['user_id'];
$adminPage = in_array($page, ['manage_slots', 'all_reservations'], true);
$role = query($pdo, 'SELECT role FROM users WHERE id = ? AND email_verified = 1', [$userId])->fetchColumn();
if (!$role) {
    endSession();
    redirect('login');
}
if ($adminPage && $role !== 'admin') {
    http_response_code(403);
    logActivity($pdo, 'ADMIN_ACCESS_DENIED', $_SESSION['username'], $userId, $page);
    $content = view('access_denied');
    return;
}

$errors = [];
$notice = $_SESSION['gym_notice'] ?? '';
unset($_SESSION['gym_notice']);
$date = gymField($_GET, 'date');
if ($date === '' && $page !== 'all_reservations') $date = date('Y-m-d');
if ($date !== '' && !gymDate($date)) $errors['date'] = 'Choose a valid calendar date.';
$search = gymField($_GET, 'user');
$editing = filter_var($_GET['edit'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = gymField($_POST, 'action');
    $allowed = ['slots' => ['book'], 'my_reservations' => ['request_cancellation'], 'all_reservations' => ['confirm_booking', 'confirm_cancellation'],
        'manage_slots' => ['create', 'edit', 'open_slot', 'close_slot', 'block_date', 'unblock_date']];
    $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    if (!verifyCsrf()) {
        logActivity($pdo, 'CSRF_REJECTED', $_SESSION['username'], $userId, $page);
        $errors['action'] = 'Your form expired. Reload the page and try again.';
    } elseif (!in_array($action, $allowed[$page], true)) {
        $errors['action'] = 'Choose an action available on this page.';
    } elseif (in_array($action, ['book', 'request_cancellation', 'confirm_booking', 'confirm_cancellation', 'edit', 'open_slot', 'close_slot'], true) && !$id) {
        $errors['action'] = 'Choose a valid slot or reservation.';
    } elseif ($action === 'create' || $action === 'edit') {
        $fields = slotFields($_POST, $errors);
        $editing = $action === 'edit' ? $id : 0;
    }

    if (!$errors) {
        // One short write queue keeps capacity, member limits and schedule changes consistent
        // across browser sessions. Reads never need this lock.
        $lock = 'gym.schedule.' . substr(hash('sha256', DB_NAME), 0, 32);
        if ((int) query($pdo, 'SELECT GET_LOCK(?, 5)', [$lock])->fetchColumn() !== 1) {
            $errors['action'] = 'The schedule is busy. Please try again.';
        } else {
            try {
                $pdo->beginTransaction();
                $currentRole = query($pdo, 'SELECT role FROM users WHERE id = ? AND email_verified = 1 FOR UPDATE', [$userId])->fetchColumn();
                if (!$currentRole || ($adminPage && $currentRole !== 'admin')) throw new DomainException('Access denied.');
                switch ($action) {
                    case 'book':
                        if ($currentRole === 'admin') throw new DomainException('Only members can request a reservation.');
                        $notice = bookSlot($pdo, $id, $userId, gymField($_POST, 'group_name'));
                        break;
                    case 'request_cancellation':
                        if ($currentRole === 'admin') throw new DomainException('Only the member can request cancellation.');
                        $notice = requestCancellation($pdo, $id, $userId, gymField($_POST, 'reason'));
                        break;
                    case 'confirm_booking':
                    case 'confirm_cancellation':
                        $notice = confirmReservationAction($pdo, $id, $action);
                        break;
                    case 'create':
                    case 'edit':
                        $notice = saveSlot($pdo, $editing, $fields);
                        $date = $fields[0];
                        break;
                    default:
                        $targetDate = gymField($_POST, 'target_date');
                        $notice = manageSchedule($pdo, $action, $id, $targetDate);
                }
                $pdo->commit();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if (!$error instanceof DomainException) throw $error;
                $errors['action'] = $error->getMessage();
            } finally {
                query($pdo, 'SELECT RELEASE_LOCK(?)', [$lock]);
            }
            if (!$errors) {
                $_SESSION['gym_notice'] = $notice;
                $filters = [
    'date' => $date,
    'user' => $search
];

if ($page === 'all_reservations') {

    $selectedStatus = gymField($_GET, 'status');

    if (in_array(
        $selectedStatus,
        [
            'pending',
            'confirmed',
            'cancellation_requested',
            'cancelled'
        ],
        true
    )) {
        $filters['status'] = $selectedStatus;
    }
}

$filters = array_filter($filters, 'strlen');
                redirect($page . ($filters ? '&' . http_build_query($filters) : ''));
            }
        }
    }
}
$elapsed = time() - (int) $_SESSION['login_time'];

$values = [
    'date' => $date,
    'today' => date('Y-m-d'),
    'search' => $search,
    'notice' => $notice,
    'error' => $errors['action'] ?? '',
    'date_error' => $errors['date'] ?? '',
    'csrf' => csrfToken(),
    'warning' => max(0, SESSION_WARNING_SECONDS - $elapsed),
    'timeout' => max(0, SESSION_TIMEOUT_SECONDS - $elapsed),
    'limit' => MAX_DAILY_BOOKINGS
];

function gymButton(string $action, int $id, string $label, string $targetDate = ''): string
{
    return view('gym_button', ['csrf' => csrfToken(), 'action' => $action, 'id' => $id, 'label' => $label, 'target_date' => $targetDate]);
}

function gymTime(string $value): string
{
    return date('g:i A', strtotime($value));
}

if ($page === 'slots' || $page === 'manage_slots') {
    require __DIR__ . '/gym_slots.php';
} else {
    require __DIR__ . '/gym_reservations.php';
}
