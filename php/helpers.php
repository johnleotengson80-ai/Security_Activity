<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        return false;
    }
    return true;
}

function clientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function logActivity(PDO $pdo, string $eventType, ?string $username, ?int $userId, string $details = ''): void
{
    $statement = $pdo->prepare(
        'INSERT INTO activity_log
         (event_type, username_typed, user_id, ip_address, user_agent, details)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([
        $eventType,
        $username,
        $userId,
        clientIp(),
        substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        $details,
    ]);
}

function passwordStrength(string $password): string
{
    if (strlen($password) < PASSWORD_MIN) {
        return 'Weak';
    }

    $types = 0;
    if (preg_match('/[A-Z]/', $password)) {
        $types++;
    }
    if (preg_match('/[a-z]/', $password)) {
        $types++;
    }
    if (preg_match('/\d/', $password)) {
        $types++;
    }
    if (preg_match('/[^A-Za-z0-9]/', $password)) {
        $types++;
    }

    if (strlen($password) >= 12 && $types === 4) {
        return 'Strong';
    }
    if ($types >= 3) {
        return 'Medium';
    }
    return 'Weak';
}

function redirect(string $page): void
{
    header('Location: ?page=' . $page, true, 303);
    exit;
}

function endSession(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $cookie['path'], $cookie['domain'], $cookie['secure'], true);
    session_destroy();
}

function validUsername(string $name): bool
{
    return strlen($name) >= USERNAME_MIN && strlen($name) <= USERNAME_MAX
        && preg_match('/^[A-Za-z][A-Za-z0-9]*$/D', $name);
}

function query(PDO $pdo, string $sql, array $values = []): PDOStatement
{
    $statement = $pdo->prepare($sql);
    $statement->execute($values);
    return $statement;
}
