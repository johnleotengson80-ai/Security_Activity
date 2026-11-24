<?php
$flow = $_SESSION['recovery'] ?? null;
if (!$flow) redirect('forgot');
$typed = $flow['name'];
if ($post && formAllowed($typed)) {
    $user = beginAttempt($pdo, $typed);
    $hashes = query($pdo, 'SELECT question_number, answer_hash FROM security_answers WHERE user_id = ?',
        [$flow['id']])->fetchAll(PDO::FETCH_KEY_PAIR);
    $correct = $user && $user['email_verified'] && (int) $user['id'] === $flow['id'];
    foreach ($flow['questions'] as $number) {
        $answer = strtolower(trim(input('answer_' . $number)));
        if (strlen($answer) < ANSWER_MIN || strlen($answer) > ANSWER_MAX ||
            !preg_match('/^[a-z]+(?: [a-z]+)*$/D', $answer)) {
            $errors['answer_' . $number] = 'Enter ' . ANSWER_MIN . ' to ' . ANSWER_MAX . ' letters with single spaces.';
        }
        if ($answer !== strtolower(trim(input('repeat_' . $number)))) {
            $errors['repeat_' . $number] = 'Answers do not match.';
        }
        $matches = password_verify($answer, $hashes[$number] ?? DUMMY_PASSWORD_HASH);
        $correct = $correct && $matches;
    }
    if ($errors) {
        $pdo->commit();
    } elseif (lockWait($pdo, $user, $typed) > 0) {
        $errors['form'] = 'Unable to verify your answers. Please try again later.';
        $pdo->commit();
    } elseif (!$correct) {
        recordFailure($pdo, $user, $typed, 'Recovery answer check');
        $errors['form'] = 'Unable to verify your answers. Please try again later.';
    } else {
        $_SESSION['reset_flow'] = ['id' => $flow['id'], 'name' => $typed, 'hash' => $user['password_hash']];
        unset($_SESSION['recovery'], $_SESSION['challenge_reset']);
        $_SESSION['otp_notice'] = issueCode($pdo, $typed, $flow['id'], $user['email'], 'reset');
        $pdo->commit();
        redirect('reset_otp');
    }
}
$fields = '';
foreach ($flow['questions'] as $number) {
    $fields .= view('answer', ['number' => $number, 'question' => SECURITY_QUESTION_BANK[$number],
        'min' => ANSWER_MIN, 'max' => ANSWER_MAX, 'error' => $errors['answer_' . $number] ?? '',
        'repeat_error' => $errors['repeat_' . $number] ?? '']);
}
$content = authView('questions', [], ['fields' => $fields]);
