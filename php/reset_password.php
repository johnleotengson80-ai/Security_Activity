<?php
$grant = $_SESSION['reset_grant'] ?? null;
if (!$grant || $grant['until'] <= time()) {
    unset($_SESSION['reset_grant']);
    redirect('forgot');
}
if ($post && formAllowed($grant['name'])) {
    $user = beginAttempt($pdo, $grant['name']);
    if (!$user || !$user['email_verified'] || (int) $user['id'] !== $grant['id'] || $user['password_hash'] !== $grant['hash']) {
        $pdo->rollBack();
        unset($_SESSION['reset_grant']);
        redirect('forgot');
    }
    $password = input('password');
    if (lockWait($pdo, $user, $grant['name']) > 0) $errors['form'] = 'Please wait until the lockout ends.';
    if (strlen($password) < PASSWORD_MIN || strlen($password) > PASSWORD_MAX || strpos($password, "\0") !== false) {
        $errors['password'] = 'Use ' . PASSWORD_MIN . ' to ' . PASSWORD_MAX . ' password characters.';
    } elseif (passwordStrength($password) === 'Weak') {
        $errors['password'] = 'Password strength is Weak. Choose a stronger password.';
    }
    if ($password !== input('confirm')) $errors['confirm'] = 'Mismatch Password';
    if (!$errors) {
        $history = query($pdo, 'SELECT password_hash FROM password_history WHERE user_id = ? ORDER BY id DESC LIMIT ?',
            [$grant['id'], PASSWORD_HISTORY_LIMIT])->fetchAll(PDO::FETCH_COLUMN);
        // Directly created accounts may have no history entry yet.
        if (($history[0] ?? '') !== $user['password_hash']) {
            array_unshift($history, $user['password_hash']);
            query($pdo, 'INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)', [$grant['id'], $user['password_hash']]);
        }
        foreach (array_slice($history, 0, PASSWORD_HISTORY_LIMIT) as $previous) {
            if (password_verify($password, $previous)) $errors['password'] = 'You cannot reuse a recent password.';
        }
    }
    if (!$errors) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        query($pdo, 'UPDATE users SET password_hash = ?, failed_login_count = 0, lockout_until = NULL WHERE id = ?', [$hash, $grant['id']]);
        query($pdo, 'INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)', [$grant['id'], $hash]);
        query($pdo, 'UPDATE otps SET cancelled_at = NOW() WHERE user_id = ? AND consumed_at IS NULL AND cancelled_at IS NULL', [$grant['id']]);
        logActivity($pdo, 'PASSWORD_CHANGED', $grant['name'], $grant['id']);
        $pdo->commit();
        $_SESSION = ['notice' => 'Successfully Change Password'];
        session_regenerate_id(true);
        accountAlert($pdo, $user, 'Your password was changed', (int) $user['failed_login_count'], $grant['name']);
        redirect('login');
    }
    $pdo->commit();
}
$content = authView('reset_password', ['min' => PASSWORD_MIN, 'max' => PASSWORD_MAX]);
