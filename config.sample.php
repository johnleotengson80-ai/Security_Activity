<?php

// Copy this file to config.php outside the web root, replace all fake values,
// and never commit the real file.

define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3307); // Match the port in XAMPP's mysql/bin/my.ini.
define('DB_NAME', 'gym_reservation');
define('DB_USER', 'gym_app');
define('DB_PASSWORD', 'replace-with-a-strong-password');

define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your-account@example.com');
define('SMTP_PASSWORD', 'replace-with-an-app-password');
define('SMTP_FROM_EMAIL', 'your-account@example.com');
define('SMTP_FROM_NAME', 'Gym Reservation');

define('CAPTCHA_SECRET_KEY', 'replace-with-your-captcha-secret');
define('HEALTH_NOTES_ENCRYPTION_KEY', 'replace-with-32-random-ascii-characters');
define('ERROR_LOG_PATH', 'C:/xampp/gym_reservation_error.log');


// Set the public address used by recipients of security alerts.
define('RECOVERY_URL', 'http://localhost/Gym_Reservation_System/?page=forgot');
