<?php
// The account ID comes exclusively from the verified session.
$notes = query(getDatabase(), 'SELECT health_notes_encrypted, health_notes_iv, health_notes_tag
    FROM users WHERE id = ?', [$_SESSION['user_id']])->fetch();
$section = '';
if ($notes && $notes['health_notes_encrypted'] !== null) {
    $iv = base64_decode($notes['health_notes_iv'], true);
    $tag = base64_decode($notes['health_notes_tag'], true);
    $ciphertext = base64_decode($notes['health_notes_encrypted'], true);
    if ($ciphertext === false || $iv === false || strlen($iv) !== 12 || $tag === false || strlen($tag) !== 16) {
        throw new RuntimeException('Incomplete encrypted health note.');
    }
    $plain = openssl_decrypt($ciphertext, 'aes-256-gcm',
        hash('sha256', HEALTH_NOTES_ENCRYPTION_KEY, true), OPENSSL_RAW_DATA,
        $iv, $tag);
    if ($plain === false) throw new RuntimeException('Health note authentication failed.');
    $section = view('health_notes', ['notes' => $plain]);
}
$content = view('member', ['username' => $_SESSION['username'], 'warning' => IDLE_WARNING_SECONDS,
    'timeout' => IDLE_TIMEOUT_SECONDS], ['notes' => $section]);
