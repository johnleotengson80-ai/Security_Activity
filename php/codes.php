<?php
// The session holds the exact challenge ID. A replacement code belongs only to its issuing flow.
function codeWait(PDO $pdo, string $name, string $purpose): int
{
    $row = query($pdo, 'SELECT TIMESTAMPDIFF(SECOND, MAX(last_sent_at), NOW()) AS age FROM otps
        WHERE username_typed = ? AND purpose = ?', [$name, $purpose])->fetch();
    $wait = $row['age'] === null ? 0 : max(0, OTP_RESEND_COOLDOWN_SECONDS - (int) $row['age']);
    $recent = query($pdo, 'SELECT COUNT(*) AS total, TIMESTAMPDIFF(SECOND, MIN(last_sent_at), NOW()) AS age
        FROM otps WHERE username_typed = ? AND purpose = ? AND resend_count > 0
        AND last_sent_at > DATE_SUB(NOW(), INTERVAL ? SECOND)', [$name, $purpose, OTP_RESEND_WINDOW_SECONDS])->fetch();
    if ($recent['total'] >= OTP_RESEND_MAX) $wait = max($wait, OTP_RESEND_WINDOW_SECONDS - (int) $recent['age']);
    return $wait;
}

function issueCode(PDO $pdo, string $name, ?int $id, string $email, string $purpose): string
{
    // Pending registrations have no user row to lock while two browsers request a code.
    if ($purpose === 'register') {
        $locked = query($pdo, 'SELECT GET_LOCK(?, 10)', ['gym.register.' . strtolower($name)])->fetchColumn();
        if ((int) $locked !== 1) return 'Please try again in a moment.';
    }
    if (codeWait($pdo, $name, $purpose) > 0) return 'Please wait before requesting another OTP.';
    $previous = query($pdo, 'SELECT id FROM otps WHERE username_typed = ? AND purpose = ?
        AND consumed_at IS NULL AND last_sent_at > DATE_SUB(NOW(), INTERVAL ? SECOND) LIMIT 1',
        [$name, $purpose, OTP_RESEND_WINDOW_SECONDS])->fetchColumn();
    $code = str_pad((string) random_int(0, 10 ** OTP_LENGTH - 1), OTP_LENGTH, '0', STR_PAD_LEFT);
    query($pdo, 'UPDATE otps SET cancelled_at = NOW() WHERE username_typed = ? AND purpose = ?
        AND cancelled_at IS NULL AND consumed_at IS NULL', [$name, $purpose]);
    query($pdo, 'INSERT INTO otps (user_id, username_typed, purpose, code_hash, expires_at, last_sent_at, resend_count)
        VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), NOW(), ?)',
        [$id, $name, $purpose, password_hash($code, PASSWORD_DEFAULT), OTP_LIFETIME_SECONDS, $previous ? 1 : 0]);
    $challenge = (int) $pdo->lastInsertId();
    $titles = ['login' => 'Your log-in code', 'reset' => 'Password reset code', 'register' => 'Verify your account'];
    $body = view('otp_email', ['system' => SYSTEM_NAME, 'purpose' => $titles[$purpose], 'code' => $code,
        'expiry' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))
            ->modify('+' . OTP_LIFETIME_SECONDS . ' seconds')->format('Y-m-d h:i:s A')]);
    if (!sendSystemEmail($email, SYSTEM_NAME . ' - ' . $titles[$purpose], $body)) {
        query($pdo, 'UPDATE otps SET cancelled_at = NOW() WHERE id = ?', [$challenge]);
        return 'The email could not be sent. Please try again later.';
    }
    $_SESSION['challenge_' . $purpose] = $challenge;
    logActivity($pdo, 'OTP_SENT', $name, $id, $titles[$purpose]);
    return '';
}

function verifyCode(PDO $pdo, string $purpose, string $entered, string $name, ?int $id): string
{
    $challenge = $_SESSION['challenge_' . $purpose] ?? 0;
    $row = query($pdo, 'SELECT *, expires_at > NOW() AS current_code FROM otps WHERE id = ? AND purpose = ?
        AND username_typed = ? AND user_id <=> ? FOR UPDATE', [$challenge, $purpose, $name, $id])->fetch();
    if (!$row || !$row['current_code'] || $row['consumed_at'] || $row['cancelled_at']) {
        $error = 'This OTP has expired or is no longer active. Request another code.';
    } elseif (strlen($entered) !== OTP_LENGTH || !ctype_digit($entered) || !password_verify($entered, $row['code_hash'])) {
        $attempts = (int) $row['attempt_count'] + 1;
        query($pdo, 'UPDATE otps SET attempt_count = ?, cancelled_at = IF(? >= ?, NOW(), NULL) WHERE id = ?',
            [$attempts, $attempts, OTP_MAX_ATTEMPTS, $challenge]);
        $error = $attempts >= OTP_MAX_ATTEMPTS ? 'OTP cancelled. Request another code.' : 'The OTP code is incorrect.';
    } else {
        query($pdo, 'UPDATE otps SET consumed_at = NOW() WHERE id = ?', [$challenge]);
        return '';
    }
    logActivity($pdo, 'OTP_FAILED', $name, $id, $purpose);
    return $error;
}
