<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';

$token = trim($_GET['token'] ?? '');
$message = 'This verification link is invalid or has expired.';
if ($token !== '') {
    $token_hash = hash('sha256', $token);
    $stmt = $conn->prepare("SELECT id FROM users WHERE verification_token = ? AND verification_expires > NOW() AND email_verified = 0");
    $stmt->bind_param("s", $token_hash);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if ($user) {
        $update = $conn->prepare("UPDATE users SET email_verified = 1, verification_token = NULL, verification_expires = NULL WHERE id = ?");
        $update->bind_param("i", $user['id']);
        if ($update->execute()) {
            $message = 'Your email is verified. You can now log in and continue learning.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Email verification | LearnSpace</title><link rel="stylesheet" href="index.css"></head>
<body class="auth-page">
    <main class="auth-card">
        <a class="brand" href="index.php">LearnSpace</a>
        <span class="eyebrow">Account security</span>
        <h1>Email verification</h1>
        <div class="verification-result <?= strpos($message, 'verified') !== false ? 'is-success' : 'is-error' ?>">
            <span class="verification-icon" aria-hidden="true"><?= strpos($message, 'verified') !== false ? '✓' : '!' ?></span>
            <p><?= htmlspecialchars($message) ?></p>
        </div>
        <a class="button button-primary" href="login.php">Go to login</a>
    </main>
</body>
</html>
