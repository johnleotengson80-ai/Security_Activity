<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/codes.php';

if (empty($_SESSION['registration_otp_ready']) || empty($_SESSION['pending_registration'])) {
    header('Location: ?page=register');
    exit;
}
$pending = $_SESSION['pending_registration'];
$errors = [];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf()) {
        $errors['otp'] = 'Your session form expired. Please try again.';
        logActivity(getDatabase(), 'CSRF_REJECTED', $pending['username'], null);
    } elseif (isset($_POST['resend'])) {
        $pdo = getDatabase();
        $pdo->beginTransaction();
        $message = issueCode($pdo, $pending['username'], null, $pending['email'], 'register') ?: 'A new OTP was sent.';
        $pdo->commit();
    } else {
        $pdo = getDatabase();
        try {
            $pdo->beginTransaction();
            $error = verifyCode($pdo, 'register', (string) ($_POST['otp'] ?? ''), $pending['username'], null);
            if ($error !== '') {
                $errors['otp'] = $error;
                $pdo->commit();
            } else {
                $statement = $pdo->prepare(
                    'INSERT INTO users
                     (id_number, first_name, middle_name, family_name, name_extension, birthdate, age,
                      purok_street, barangay, municipality_city, province, country, zip_code,
                      email, username, password_hash, emergency_contact, fitness_goal, membership_plan,
                      preferred_start_date, health_notes_encrypted, health_notes_iv, health_notes_tag,
                       privacy_consent_at, email_verified)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
                );
                $statement->execute([
                    $pending['id_number'], $pending['first_name'], $pending['middle_name'], $pending['family_name'],
                    $pending['name_extension'], $pending['birthdate'], $pending['age'],
                    $pending['purok_street'], $pending['barangay'], $pending['municipality_city'],
                    $pending['province'], $pending['country'], $pending['zip_code'],
                    $pending['email'], $pending['username'], $pending['password_hash'],
                    $pending['emergency_contact'], $pending['fitness_goal'], $pending['membership_plan'],
                    $pending['preferred_start_date'], $pending['health_notes_encrypted'],
                    $pending['health_notes_iv'], $pending['health_notes_tag'], $pending['privacy_consent_at'],
                ]);
                $userId = (int) $pdo->lastInsertId();
                $answerStatement = $pdo->prepare(
                    'INSERT INTO security_answers (user_id, question_number, answer_hash) VALUES (?, ?, ?)'
                );
                foreach ($pending['questions'] as $index => $questionNumber) {
                    $answerStatement->execute([
                        $userId,
                        $questionNumber,
                        password_hash($pending['answers'][$index], PASSWORD_DEFAULT),
                    ]);
                }
                $pdo->prepare('INSERT INTO password_history (user_id, password_hash) VALUES (?, ?)')
                    ->execute([$userId, $pending['password_hash']]);
                logActivity($pdo, 'REGISTERED', $pending['username'], $userId);
                logActivity($pdo, 'ACCOUNT_VERIFIED', $pending['username'], $userId);
                $pdo->commit();
                unset($_SESSION['pending_registration'], $_SESSION['registration_otp_ready']);
                $_SESSION['registration_success'] = 'Registration completed successfully.';
                header('Location: ?page=login');
                exit;
            }
        } catch (PDOException $error) {
            $pdo->rollBack();
            error_log('Registration OTP insert failed: ' . $error->getMessage());
            $errors['otp'] = 'The account could not be completed. Please try again.';
        }
    }
}
$content = view('otp', ['title' => 'Verify your account', 'page' => 'otp', 'length' => OTP_LENGTH,
    'csrf' => csrfToken(), 'message' => $message, 'error_otp' => $errors['otp'] ?? '',
    'wait' => codeWait(getDatabase(), $pending['username'], 'register')]);
