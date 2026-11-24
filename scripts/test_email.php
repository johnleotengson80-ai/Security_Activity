<?php

declare(strict_types=1);

// Command line only: opens no web page and proves SMTP settings work.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Page Not Found');
}

require_once dirname(__DIR__) . '/php/bootstrap.php';
require_once dirname(__DIR__) . '/php/mailer.php';

$recipient = $argv[1] ?? '';
if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php scripts/test_email.php recipient@example.com\n");
    exit(1);
}

$sent = sendSystemEmail(
    $recipient,
    SYSTEM_NAME . ' - PHPMailer Test',
    '<p>This test confirms SMTP email is working for ' . htmlspecialchars(SYSTEM_NAME) . '.</p>'
);

echo $sent ? "Test email sent.\n" : "Test email failed. Check the error log.\n";
exit($sent ? 0 : 1);

