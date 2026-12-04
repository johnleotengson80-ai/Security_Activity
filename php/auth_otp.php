<?php
$purpose = $page === 'login_otp' ? 'login' : 'reset';
$flow = $_SESSION[$purpose . '_flow'] ?? null;
$start = $purpose === 'login' ? 'login' : 'forgot';
if (!$flow) redirect($start);
$message = $_SESSION['otp_notice'] ?? '';
unset($_SESSION['otp_notice']);
if ($post && formAllowed($flow['name'])) {
    $user = beginAttempt($pdo, $flow['name']);
    if (!$user || !$user['email_verified'] || (int) $user['id'] !== $flow['id'] ||
        $user['password_hash'] !== $flow['hash']) {
        $pdo->rollBack();
        unset($_SESSION[$purpose . '_flow']);
        redirect($start);
    }
    if (lockWait($pdo, $user, $flow['name']) > 0) {
        $errors['otp'] = 'Please wait until the lockout ends.';
    } elseif (isset($_POST['resend'])) {
        $error = issueCode($pdo, $flow['name'], $flow['id'], $user['email'], $purpose);
        $message = $error ?: 'A new OTP was sent.';
    } else {
        $error = verifyCode($pdo, $purpose, input('otp'), $flow['name'], $flow['id']);
        if ($error !== '') {
            $errors['otp'] = $error;
        } else {
            unset($_SESSION[$purpose . '_flow'], $_SESSION['challenge_' . $purpose]);
            if ($purpose === 'reset') {
                $pdo->commit();
                session_regenerate_id(true);
                $_SESSION['reset_grant'] = $flow;
                $_SESSION['reset_grant']['until'] = time() + OTP_LIFETIME_SECONDS;
                redirect('reset_password');
            }
            query($pdo, 'UPDATE users SET failed_login_count = 0, lockout_until = NULL WHERE id = ?', [$flow['id']]);
            logActivity($pdo, 'LOGIN_SUCCESS', $flow['name'], $flow['id']);
            $pdo->commit();
            session_regenerate_id(true);

            $now = time();

            $_SESSION = [
                'logged_in' => true,
                'user_id' => $flow['id'],
                'username' => $user['username'],
                'role' => $user['role'],
                'last_activity' => $now,
                'login_time' => $now
            ];

            redirect('member');
        }
    }
    $pdo->commit();
}
$content = authView('otp', ['title' => $purpose === 'login' ? 'Verify your log-in' : 'Verify your password reset',
    'page' => $page, 'length' => OTP_LENGTH, 'message' => $message, 'wait' => codeWait($pdo, $flow['name'], $purpose)]);
