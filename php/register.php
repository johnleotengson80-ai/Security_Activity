<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/codes.php';

$errors = [];
$old = [];

function nameError(string $field, string $value): string
{
    $value = trim($value);
    if ($value === '') return 'Please enter ' . $field . '.';
    if (preg_match('/\d/', $value)) return 'Numbers are not allowed in ' . $field . '.';
    if (preg_match('/[^A-Za-z\s]/', $value)) return 'Special characters are not allowed in ' . $field . '.';
    if (strpos($value, '  ') !== false) return 'Double space is not allowed.';
    if (strlen($value) < NAME_MIN || strlen($value) > NAME_MAX) return $field . ' must be 2 to 50 characters.';
    if (strtoupper($value) === $value) return 'Do not use all capital letters.';
    if (preg_match('/(.)\1\1/i', str_replace(' ', '', $value))) return 'Three consecutive identical letters are not allowed.';
    foreach (explode(' ', $value) as $word) {
        if ($word !== '' && $word !== ucfirst(strtolower($word))) {
            return 'First letter of ' . $field . ' must be capital.';
        }
    }
    return '';
}

function addressError(string $field, string $value): string
{
    $value = trim($value);
    if (strlen($value) < 2 || strlen($value) > 50) return $field . ' must be 2 to 50 characters.';
    if (!preg_match('/^[A-Za-z\s]+$/', $value)) return $field . ' may contain letters and spaces only.';
    if (strpos($value, '  ') !== false) return 'Double space is not allowed.';
    foreach (explode(' ', $value) as $word) {
        if ($word !== '' && $word !== ucfirst(strtolower($word))) return 'First letter of ' . $field . ' must be capital.';
    }
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = $_POST;
    if (!verifyCsrf()) {
        $errors['csrf'] = 'Your session form expired. Please try again.';
        logActivity(getDatabase(), 'CSRF_REJECTED', trim((string) ($_POST['username'] ?? '')), null);
    } elseif (($old['website'] ?? '') !== '') {
        http_response_code(400);
        exit;
    } else {
        $expectedCaptcha = $_SESSION['captcha_code'] ?? '';
        unset($_SESSION['captcha_code']);
        $captcha = trim((string) ($_POST['captcha'] ?? ''));
        if ($captcha === '' || !hash_equals($expectedCaptcha, $captcha)) {
            $errors['captcha'] = 'The CAPTCHA code is incorrect.';
            logActivity(getDatabase(), 'CAPTCHA_FAILED', trim((string) ($_POST['username'] ?? '')), null);
        }

        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $middleName = trim((string) ($_POST['middle_name'] ?? ''));
        $familyName = trim((string) ($_POST['family_name'] ?? ''));
        $nameExtension = trim((string) ($_POST['name_extension'] ?? ''));
        $otherExtension = trim((string) ($_POST['other_extension'] ?? ''));

        $error = nameError('First Name', $firstName);
        if ($error !== '') $errors['first_name'] = $error;
        if ($middleName !== '') {
            $error = nameError('Middle Name', $middleName);
            if ($error !== '') $errors['middle_name'] = $error;
        }
        $error = nameError('Family Name', $familyName);
        if ($error !== '') $errors['family_name'] = $error;

        if (!preg_match('/^[0-9]{4}-[0-9]{4}$/', (string) ($_POST['id_number'] ?? ''))) {
            $errors['id_number'] = 'ID Number must follow the format xxxx-xxxx.';
        }

        $birthdate = (string) ($_POST['birthdate'] ?? '');
        $date = DateTimeImmutable::createFromFormat('Y-m-d', $birthdate);
        $validDate = $date && $date->format('Y-m-d') === $birthdate;
        if (!$validDate) {
            $errors['birthdate'] = 'Please enter a valid birthdate.';
        } elseif ($date > new DateTimeImmutable('today')) {
            $errors['birthdate'] = 'Birthdate cannot be in the future.';
        } elseif ((new DateTimeImmutable('today'))->diff($date)->y < 18) {
            $errors['birthdate'] = 'You must be at least 18 years old to register.';
        }

        foreach ([
            'barangay' => 'Barangay',
            'municipality_city' => 'Municipality/City',
            'province' => 'Province',
            'country' => 'Country',
        ] as $field => $label) {
            $error = addressError($label, trim((string) ($_POST[$field] ?? '')));
            if ($error !== '') $errors[$field] = $error;
        }

        $purok = trim((string) ($_POST['purok_street'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9 ]{3,50}$/', $purok) || strpos($purok, '  ') !== false) {
            $errors['purok_street'] = 'Purok/Street must be 3 to 50 characters using letters, digits and spaces.';
        }
        if (!preg_match('/^[0-9]{4}$/', (string) ($_POST['zip_code'] ?? ''))) {
            $errors['zip_code'] = 'ZIP must contain exactly 4 digits.';
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strpos($email, ' ') !== false) {
            $errors['email'] = 'Please enter a valid email address.';
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]{5,19}$/', $username)) {
            $errors['username'] = 'Username must be 6 to 20 characters, start with a letter, and contain letters and digits only.';
        }

        $password = (string) ($_POST['password'] ?? '');
        $repassword = (string) ($_POST['re_password'] ?? '');
        if (strlen($password) < PASSWORD_MIN || strlen($password) > PASSWORD_MAX) {
            $errors['password'] = 'Password must be 8 to 64 characters.';
        } elseif (passwordStrength($password) === 'Weak') {
            $errors['password'] = 'Password strength is Weak. Choose a stronger password.';
        }
        if (!hash_equals($password, $repassword)) $errors['re_password'] = 'Passwords do not match.';

        $questionIds = [];
        $answerValues = [];
        for ($number = 1; $number <= 3; $number++) {
            $questionId = filter_var($_POST['question_' . $number] ?? null, FILTER_VALIDATE_INT);
            $answer = strtolower(trim((string) ($_POST['answer_' . $number] ?? '')));
            if ($questionId === false || !array_key_exists((int) $questionId, SECURITY_QUESTION_BANK)) {
                $errors['question_' . $number] = 'Please select a valid security question.';
            }
            if (!preg_match('/^[A-Za-z ]{2,50}$/', $answer) || strpos($answer, '  ') !== false) {
                $errors['answer_' . $number] = 'Answer must be 2 to 50 letters and spaces only, with no double spaces.';
            }
            $questionIds[] = (int) $questionId;
            $answerValues[] = $answer;
        }
        if (count(array_unique($questionIds)) !== 3) $errors['questions'] = 'Choose three different security questions.';

        $contact = (string) ($_POST['emergency_contact'] ?? '');
        if (!preg_match('/^09[0-9]{9}$/', $contact)) {
            $errors['emergency_contact'] = 'Contact number must be 11 digits and start with 09.';
        }
        if (!in_array($_POST['fitness_goal'] ?? '', ['Weight Loss', 'Muscle Gain', 'Endurance', 'General Fitness'], true)) {
            $errors['fitness_goal'] = 'Please select a valid fitness goal.';
        }
        if (!in_array($_POST['membership_plan'] ?? '', ['Monthly', 'Quarterly', 'Annual'], true)) {
            $errors['membership_plan'] = 'Please select a valid membership plan.';
        }
        $startDate = (string) ($_POST['preferred_start_date'] ?? '');
        $start = DateTimeImmutable::createFromFormat('Y-m-d', $startDate);
        if (!$start || $start->format('Y-m-d') !== $startDate || $start < new DateTimeImmutable('today')) {
            $errors['preferred_start_date'] = 'Start date cannot be in the past.';
        }
        $healthNotes = trim((string) ($_POST['health_notes'] ?? ''));
        if (($healthNotes !== '' && !preg_match('/^[A-Za-z, ]{1,150}$/', $healthNotes)) || strpos($healthNotes, '  ') !== false) {
            $errors['health_notes'] = 'Health notes may contain letters, commas and spaces only.';
        }
        if (($old['privacy_consent'] ?? '') !== '1') {
            $errors['privacy_consent'] = 'You must agree to the Privacy Notice to register.';
        }
        if ($nameExtension === 'Other') {
            $nameExtension = $otherExtension;
            if (!preg_match('/^[A-Za-z.]{1,10}$/', $nameExtension)) {
                $errors['other_extension'] = 'Name extension may contain letters only.';
            }
        } elseif (!in_array($nameExtension, ['', 'Jr.', 'Sr.'], true)) {
            $errors['name_extension'] = 'Please select a valid name extension.';
        }

        if (empty($errors)) {
            $pdo = getDatabase();
            $checkFields = [
                ['SELECT id FROM users WHERE id_number = ?', (string) $_POST['id_number'], 'id_number', 'This ID Number is already registered.'],
                ['SELECT id FROM users WHERE email = ?', $email, 'email', 'This email is already registered.'],
                ['SELECT id FROM users WHERE username = ?', $username, 'username', 'This username is already taken.'],
            ];
            foreach ($checkFields as [$sql, $value, $field, $message]) {
                $statement = $pdo->prepare($sql);
                $statement->execute([$value]);
                if ($statement->fetch()) $errors[$field] = $message;
            }
        }

        if (empty($errors)) {
            $encryptedNotes = null;
            $notesIv = null;
            $notesTag = null;
            if ($healthNotes !== '') {
                $key = hash('sha256', HEALTH_NOTES_ENCRYPTION_KEY, true);
                $notesIv = random_bytes(12);
                $tag = '';
                $encryptedNotes = openssl_encrypt($healthNotes, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $notesIv, $tag);
                if ($encryptedNotes === false) throw new RuntimeException('Could not encrypt health notes.');
                $notesIv = base64_encode($notesIv);
                $notesTag = base64_encode($tag);
            }
            $_SESSION['pending_registration'] = [
                'id_number' => (string) $_POST['id_number'],
                'first_name' => $firstName,
                'middle_name' => $middleName !== '' ? $middleName : null,
                'family_name' => $familyName,
                'name_extension' => $nameExtension !== '' ? $nameExtension : null,
                'birthdate' => $birthdate,
                'age' => (new DateTimeImmutable('today'))->diff($date)->y,
                'purok_street' => $purok,
                'barangay' => (string) $_POST['barangay'],
                'municipality_city' => (string) $_POST['municipality_city'],
                'province' => (string) $_POST['province'],
                'country' => (string) $_POST['country'],
                'zip_code' => (string) $_POST['zip_code'],
                'email' => $email,
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'emergency_contact' => $contact,
                'fitness_goal' => (string) $_POST['fitness_goal'],
                'membership_plan' => (string) $_POST['membership_plan'],
                'preferred_start_date' => $startDate,
                'health_notes_encrypted' => $encryptedNotes !== null ? base64_encode($encryptedNotes) : null,
                'health_notes_iv' => $notesIv,
                'health_notes_tag' => $notesTag,
                'questions' => $questionIds,
                'answers' => $answerValues,
                'privacy_consent_at' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            ];
            $pdo = getDatabase();
            $pdo->beginTransaction();
            $error = issueCode($pdo, $username, null, $email, 'register');
            $pdo->commit();
            if ($error === '') {
                $_SESSION['registration_otp_ready'] = true;
                redirect('otp');
            }
            unset($_SESSION['pending_registration'], $_SESSION['registration_otp_ready']);
            $errors['email'] = $error;
        }
    }
}

$values = ['csrf' => csrfToken(), 'consent' => ($old['privacy_consent'] ?? '') === '1' ? 'checked' : ''];
foreach ($old as $key => $value) {
    if (is_string($value)) $values['old_' . $key] = $value;
}
foreach ($errors as $key => $message) $values['error_' . $key] = $message;
$values['error_name_extension'] = $errors['name_extension'] ?? $errors['other_extension'] ?? '';
$fields = '';
for ($number = 1; $number <= 3; $number++) {
    $fields .= view('register_question', ['number' => $number, 'question_error' => $errors['question_' . $number] ?? '',
        'answer_error' => $errors['answer_' . $number] ?? '', 'answer' => $old['answer_' . $number] ?? ''],
        ['options' => options(SECURITY_QUESTION_BANK, (string) ($old['question_' . $number] ?? ''))]);
}
$goals = ['Weight Loss', 'Muscle Gain', 'Endurance', 'General Fitness'];
$plans = ['Monthly', 'Quarterly', 'Annual'];
$content = view('register', $values, ['question_fields' => $fields,
    'goals' => options(array_combine($goals, $goals), $old['fitness_goal'] ?? ''),
    'plans' => options(array_combine($plans, $plans), $old['membership_plan'] ?? '')]);
