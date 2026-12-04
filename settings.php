<?php

declare(strict_types=1);

// Fixed project rules belong here so every page uses the same values.
define('SYSTEM_NAME', 'Gymnasium Reservation');
define('COPYRIGHT_OWNER', 'John Leo M. Tengson');
define('CURRENT_YEAR', 2026);

define('USERNAME_MIN', 6);
define('USERNAME_MAX', 20);
define('PASSWORD_MIN', 8);
define('PASSWORD_MAX', 64);
define('NAME_MIN', 2);
define('NAME_MAX', 50);

define('LOCKOUT_TIER_1_FAILURES', 3);
define('LOCKOUT_TIER_1_SECONDS', 15);
define('LOCKOUT_TIER_2_FAILURES', 6);
define('LOCKOUT_TIER_2_SECONDS', 30);
define('LOCKOUT_TIER_3_FAILURES', 9);
define('LOCKOUT_TIER_3_SECONDS', 60);
define('FAILED_LOGIN_ALERT_LINK_AFTER', 2);

define('OTP_LENGTH', 6);
define('OTP_LIFETIME_SECONDS', 300);
define('OTP_MAX_ATTEMPTS', 3);
define('OTP_RESEND_COOLDOWN_SECONDS', 60);
define('OTP_RESEND_MAX', 3);
define('OTP_RESEND_WINDOW_SECONDS', 900);

define('IDLE_TIMEOUT_SECONDS', 900);
define('IDLE_WARNING_SECONDS', 840);

define('SESSION_TIMEOUT_SECONDS', 60);
define('SESSION_WARNING_SECONDS', 45);

define('IP_FAILURE_LIMIT', 10);
define('IP_FAILURE_WINDOW_SECONDS', 600);
define('IP_BLOCK_SECONDS', 600);

define('SECURITY_QUESTION_BANK', [
    1 => 'First pet',
    2 => 'Best friend in elementary',
    3 => 'Favorite high school teacher',
    4 => "Mother's maiden first name",
    5 => 'Street lived on in Grade 1',
    6 => 'First song learned by heart',
    7 => 'Elementary school name',
    8 => 'First dish cooked',
]);

define('ANSWER_MIN', 2);    
define('ANSWER_MAX', 50);


define('PASSWORD_HISTORY_LIMIT', 3);
// Fixed dummy hash keeps unknown-account checks comparable in cost.
define('DUMMY_PASSWORD_HASH', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');

define('DASHBOARD_REFRESH_SECONDS', 60);
define('MONITOR_USERNAME_IPS', 3);
define('MONITOR_OTP_FAILURES', 5);
define('MONITOR_OTP_WINDOW_SECONDS', 600);
define('MONITOR_NIGHT_END_HOUR', 5);
define('ACTIVITY_EVENTS', [
    'REGISTERED', 'ACCOUNT_VERIFIED', 'LOGIN_SUCCESS', 'LOGIN_FAILED', 'OTP_SENT', 'OTP_FAILED',
    'LOCKOUT_TIER_1', 'LOCKOUT_TIER_2', 'LOCKOUT_TIER_3', 'IP_BLOCKED', 'ALERT_EMAIL_SENT',
    'RESET_REQUESTED', 'PASSWORD_CHANGED', 'CAPTCHA_FAILED', 'CSRF_REJECTED',
    'ADMIN_VIEWED_DASHBOARD', 'ADMIN_ACCESS_DENIED',
]);

define('MAX_DAILY_BOOKINGS', 2);
