<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/settings.php';

// Real secrets are outside the web root; the sample file is documentation only.
$outsideConfig = dirname(__DIR__, 3) . '/gym_reservation_config.php';
if (!is_readable($outsideConfig)) {
    http_response_code(500);
    exit('Server configuration is missing.');
}
require_once $outsideConfig;
date_default_timezone_set('Asia/Manila');

ini_set('log_errors', '1');
ini_set('error_log', defined('ERROR_LOG_PATH') ? ERROR_LOG_PATH : dirname(__DIR__, 3) . '/gym_reservation_error.log');
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');

set_exception_handler(function (Throwable $error): void {
    error_log((string) $error);
    http_response_code(503);
    $message = 'The service is temporarily unavailable. Please contact the gymnasium administrator.';
    if (($_GET['page'] ?? '') === 'dashboard_data') {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['error' => $message]));
    }
    exit($message);
});

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_secure', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? '1' : '0');
    session_start();
}


// Use a trusted destination in alerts, independent of request headers.
if (!defined('RECOVERY_URL')) define('RECOVERY_URL', 'http://localhost/Gym_Reservation_System/?page=forgot');
