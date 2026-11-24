<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Page Not Found');
}
require_once dirname(__DIR__) . '/php/helpers.php';
require_once dirname(__DIR__) . '/php/db.php';
require_once dirname(__DIR__) . '/php/monitoring.php';

try {
    $pdo = getDatabase();
    $now = new DateTimeImmutable();
    $findings = monitoringFindings($pdo, $now->modify('-24 hours')->format('Y-m-d H:i:s'), $now->format('Y-m-d H:i:s'));
    echo 'Security monitor | 24 hours ending ' . $now->format('Y-m-d H:i:s') . " PHT\n";
    $new = 0;
    // The unique database key also protects concurrent monitor runs.
    $insert = $pdo->prepare('INSERT INTO security_flags (pattern_type, target, flag_date, details) VALUES (?, ?, ?, ?)');
    foreach ($findings as $finding) {
        try {
            $insert->execute($finding);
            $new++;
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? 0) !== 1062) throw $error;
        }
        echo json_encode($finding, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . PHP_EOL;
    }
    echo count($findings) . " findings, $new new flags.\n";
} catch (Throwable $error) {
    error_log((string) $error);
    fwrite(STDERR, "Monitoring failed. Check the configured error log.\n");
    exit(1);
}
