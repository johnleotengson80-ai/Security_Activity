
<?php
$flow = $_SESSION['recovery'] ?? null;

if (!$flow) redirect('forgot');

$typed = $flow['name'];
$selected = '';

if ($post && formAllowed($typed, true)) {
    $user = beginAttempt($pdo, $typed);

    $selected = trim(input('question_number'));

    $allowedQuestions = array_map('strval', $flow['questions']);

    $hashes = query(
        $pdo,
        'SELECT question_number, answer_hash FROM security_answers WHERE user_id = ?',
        [$flow['id']]
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    $answer = strtolower(trim(input('answer')));
    $repeat = strtolower(trim(input('repeat_answer')));

    // Validate the selected question.
    if (!in_array($selected, $allowedQuestions, true)) {
        $errors['question_number'] = 'Please select a valid security question.';
    }

    // Validate the answer.
    if (
        strlen($answer) < ANSWER_MIN ||
        strlen($answer) > ANSWER_MAX ||
        !preg_match('/^[a-z]+(?: [a-z]+)*$/D', $answer)
    ) {
        $errors['answer'] = 'Enter ' . ANSWER_MIN . ' to ' .
            ANSWER_MAX . ' letters with single spaces.';
    }

    // Confirm that both answers match.
    if ($answer !== $repeat) {
        $errors['repeat_answer'] = 'Answers do not match.';
    }

    // Verify only the selected security question.
    $matches = password_verify(
        $answer,
        $hashes[$selected] ?? DUMMY_PASSWORD_HASH
    );

    $correct = $user &&
        $user['email_verified'] &&
        (int) $user['id'] === (int) $flow['id'] &&
        in_array($selected, $allowedQuestions, true) &&
        isset($hashes[$selected]) &&
        $matches;

    if ($errors) {
        $pdo->commit();

    } elseif (lockWait($pdo, $user, $typed) > 0) {
        $errors['form'] = 'Unable to verify your answer. Please try again later.';
        $pdo->commit();

    } elseif (!$correct) {
        recordFailure(
            $pdo,
            $user,
            $typed,
            'Recovery answer check'
        );

        $errors['form'] = 'Unable to verify your answer. Please try again later.';

    } else {
        $_SESSION['reset_flow'] = [
            'id' => $flow['id'],
            'name' => $typed,
            'hash' => $user['password_hash']
        ];

        unset(
            $_SESSION['recovery'],
            $_SESSION['challenge_reset']
        );

        $_SESSION['otp_notice'] = issueCode(
            $pdo,
            $typed,
            $flow['id'],
            $user['email'],
            'reset'
        );

        $pdo->commit();

        redirect('reset_otp');
    }
}

// Generate dropdown options.
$options = '';

foreach ($flow['questions'] as $number) {
    $value = htmlspecialchars(
        (string) $number,
        ENT_QUOTES,
        'UTF-8'
    );

    $question = htmlspecialchars(
        SECURITY_QUESTION_BANK[$number],
        ENT_QUOTES,
        'UTF-8'
    );

    $isSelected = (string) $number === $selected
        ? ' selected'
        : '';

    $options .= '<option value="' . $value . '"' .
        $isSelected . '>' . $question . '</option>';
}

// Generate a single answer form.
$fields = view('answer', [
    'min' => ANSWER_MIN,
    'max' => ANSWER_MAX,
    'error' => $errors['answer'] ?? '',
    'repeat_error' => $errors['repeat_answer'] ?? ''
]);

$content = authView(
    'questions',
    [
        'error_question' => $errors['question_number'] ?? ''
    ],
    [
        'options' => $options,
        'fields' => $fields
    ]
);
