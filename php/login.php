<?php
$message = $_SESSION['registration_success'] ?? $_SESSION['notice'] ?? '';
unset($_SESSION['registration_success'], $_SESSION['notice']);
if ($post) {
    $typed = input('username');
    if (strlen($typed) > USERNAME_MAX) $errors['username'] = 'Invalid username or password.';
    elseif (formAllowed($typed, true)) {
        $_SESSION['attempt_name'] = $typed;
        $user = beginAttempt($pdo, $typed);
        $wait = lockWait($pdo, $user, $typed);
        $valid = strpos(input('password'), "\0") === false && password_verify(input('password'), $user['password_hash'] ?? DUMMY_PASSWORD_HASH);
        if ($wait > 0) {
            $_SESSION['locked_until'] = time() + $wait;
            $pdo->commit();
        } elseif ($valid && $user && $user['email_verified']) {
            if (($_SESSION['login_flow']['id'] ?? null) !== (int) $user['id'] ||
                ($_SESSION['login_flow']['hash'] ?? '') !== $user['password_hash']) {
                unset($_SESSION['challenge_login']);
            }
            $_SESSION['login_flow'] = ['id' => (int) $user['id'], 'name' => $typed, 'hash' => $user['password_hash']];
            $_SESSION['otp_notice'] = issueCode($pdo, $typed, (int) $user['id'], $user['email'], 'login');
            $pdo->commit();
            redirect('login_otp');
        } else {
            recordFailure($pdo, $user, $typed, 'Password check');
        }
        $errors['username'] = 'Invalid username or password.';
    }
}
$wait = max(ipWait($pdo), ($_SESSION['locked_until'] ?? 0) - time(), 0);
$content = authView('login', ['username' => $typed, 'max' => USERNAME_MAX, 'message' => $message,
    'wait' => $wait, 'disabled' => $wait ? 'disabled' : '', 'lock_message' => $wait ? 'Try again in ' . $wait . ' seconds.' : '',
    'forgot_hidden' => ($_SESSION['attempt_count'] ?? 0) >= FAILED_LOGIN_ALERT_LINK_AFTER ? '' : 'hidden'],
    ['register_attribute' => $wait ? 'aria-disabled="true"' : 'href="?page=register"']);
