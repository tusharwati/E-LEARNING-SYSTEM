<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$token_hash = preg_match('/^[a-f0-9]{64}$/', $token) ? hash('sha256', $token) : '';
$error_message = '';
$success = false;
$user_id = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Your session has expired. Please go back and try again.');
    }
}

if ($token_hash !== '') {
    $lookup = $conn->prepare('SELECT id FROM users WHERE password_reset_token = ? AND password_reset_expires > UTC_TIMESTAMP()');
    $lookup->bind_param('s', $token_hash);
    $lookup->execute();
    $user = $lookup->get_result()->fetch_assoc();
    $user_id = $user['id'] ?? null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user_id === null) {
        $error_message = 'This password reset link is invalid or has expired. Request a new one.';
    } else {
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        if (!validate_password($password)) {
            $error_message = 'Password must be at least 8 characters and include uppercase, lowercase, and a number.';
        } elseif ($password !== $confirm_password) {
            $error_message = 'Passwords do not match.';
        } else {
            $password_hash = password_hash($password, PASSWORD_DEFAULT);
            $update = $conn->prepare('UPDATE users SET password = ?, password_reset_token = NULL, password_reset_expires = NULL WHERE id = ? AND password_reset_token = ? AND password_reset_expires > UTC_TIMESTAMP()');
            $update->bind_param('sis', $password_hash, $user_id, $token_hash);
            if ($update->execute() && $update->affected_rows === 1) {
                $success = true;
            } else {
                $error_message = 'This password reset link is invalid or has expired. Request a new one.';
                $user_id = null;
            }
        }
    }
}

if ($user_id === null && !$success && $error_message === '') {
    $error_message = 'This password reset link is invalid or has expired. Request a new one.';
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Reset password | LearnSpace</title><link rel="stylesheet" href="index.css"></head>
<body class="auth-page">
    <main class="auth-card">
        <a class="brand" href="index.php">LearnSpace</a>
        <span class="eyebrow" style="display:block;margin-top:36px;">Account security</span>
        <h1>Reset password</h1>
        <?php if ($success): ?>
            <div class="notice">Your password has been reset. You can now log in.</div>
            <a class="button button-primary" href="login.php">Back to login</a>
        <?php elseif ($user_id !== null): ?>
            <p class="muted">Choose a new password for your account.</p>
            <?php if ($error_message !== ''): ?><div class="error-message"><?= htmlspecialchars($error_message) ?></div><?php endif; ?>
            <form method="post">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <label>New password<input type="password" name="password" autocomplete="new-password" required></label>
                <label>Confirm new password<input type="password" name="confirm_password" autocomplete="new-password" required></label>
                <button class="button button-primary" type="submit">Save new password</button>
            </form>
        <?php else: ?>
            <div class="error-message"><?= htmlspecialchars($error_message) ?></div>
            <a href="forgot_password.php">Request a new reset link</a>
        <?php endif; ?>
    </main>
</body>
</html>