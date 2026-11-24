<?php
if ($post) {
    $typed = input('username');
    if (!validUsername($typed)) {
        $errors['username'] = 'Enter a username starting with a letter, using ' . USERNAME_MIN . ' to ' . USERNAME_MAX . ' letters and digits.';
    } elseif (formAllowed($typed, true)) {
        $user = beginAttempt($pdo, $typed);
        $id = $user && $user['email_verified'] ? (int) $user['id'] : null;
        logActivity($pdo, 'RESET_REQUESTED', $typed, $id);
        $ids = query($pdo, 'SELECT question_number FROM security_answers WHERE user_id = ? ORDER BY question_number',
            [$id])->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) !== 3) {
            // A keyed order gives each unknown name a stable, believable set of questions.
            $ids = array_keys(SECURITY_QUESTION_BANK);
            $rank = function ($number) use ($typed) {
                return hash_hmac('sha256', strtolower($typed) . '/' . $number, CAPTCHA_SECRET_KEY);
            };
            usort($ids, function ($a, $b) use ($rank) { return strcmp($rank($a), $rank($b)); });
            $ids = array_slice($ids, 0, 3);
            sort($ids);
            $id = null;
        }
        unset($_SESSION['reset_flow'], $_SESSION['reset_grant'], $_SESSION['challenge_reset']);
        $_SESSION['recovery'] = ['name' => $typed, 'id' => $id, 'questions' => $ids];
        $pdo->commit();
        redirect('questions');
    }
}
$content = authView('forgot', ['username' => $typed, 'min' => USERNAME_MIN, 'max' => USERNAME_MAX]);
