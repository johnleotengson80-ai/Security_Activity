<?php

declare(strict_types=1);

// Create one PDO connection with native prepared statements.
function getDatabase(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . (defined('DB_PORT') ? DB_PORT : 3307) . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASSWORD, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // All DATETIME values and reports use the gym's Philippine local time.
        $pdo->prepare("SET SESSION time_zone = '+08:00'")->execute();
    }

    return $pdo;
}

