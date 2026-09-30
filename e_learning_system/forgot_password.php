<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
$return_to = safe_return_to($_GET['return_to'] ?? 'index.php');
$message = '';
$reset_url = '';
$error_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Your session has expired. Please go back and try again.');
    }
    $email = normalize_email($_POST['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Please enter a valid email address.';
    } else {
        $lookup = $conn->prepare('SELECT id, name FROM users WHERE email = ?');
        $lookup->bind_param('s', $email);
        $lookup->execute();
        $user = $lookup->get_result()->fetch_assoc();
        if ($user) {
            $token = bin2hex(random_bytes(32));
            $token_hash = hash('sha256', $token);
            $expires = date('Y-m-d H:i:s', time() + 3600);
            $update = $conn->prepare('UPDATE users SET password_reset_token = ?, password_reset_expires = ? WHERE id = ?');
            $update->bind_param('ssi', $token_hash, $expires, $user['id']);
            if ($update->execute()) {
                $reset_url = password_reset_url($token);
                send_password_reset_email($email, $user['name'], $reset_url);
            } else {
                $error_message = 'Unable to request a password reset. Please try again.';
            }
        }
        if ($error_message === '') {
            $message = 'If an account exists for that email, a reset link has been sent.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Forgot password | LearnSpace</title><link rel="stylesheet" href="index.css"></head>
<body class="auth-page">
    <main class="auth-card">
        <a class="brand" href="index.php">LearnSpace</a>
        <span class="eyebrow" style="display:block;margin-top:36px;">Account security</span>
        <h1>Reset password</h1>
        <p class="muted">Please enter the email address for your account.</p>
        <?php if ($error_message !== ''): ?><div class="error-message"><?= htmlspecialchars($error_message) ?></div><?php endif; ?>
        <?php if ($message !== ''): ?>
            <div class="notice"><?= htmlspecialchars($message) ?></div>
            <?php if ($reset_url !== '' && is_development_environment()): ?><p><a href="<?= htmlspecialchars($reset_url) ?>">Open development password reset link</a></p><?php endif; ?>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <label>Email address<input type="email" name="email" placeholder="Email address" autocomplete="email" required></label>
                <a href="login.php?return_to=<?= rawurlencode($return_to) ?>">Back to login</a>
                <button class="button button-primary" type="submit">Reset Password</button>
            </form>
        <?php endif; ?>
    </main>
</body>
</html>