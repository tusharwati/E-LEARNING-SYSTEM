<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';

$error_message = '';
$return_to = safe_return_to($_GET['return_to'] ?? $_POST['return_to'] ?? 'index.php');
$auth_message = $_SESSION['auth_message'] ?? '';
$verification_url = $_SESSION['verification_url'] ?? '';
unset($_SESSION['auth_message']);
unset($_SESSION['verification_url']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $email = normalize_email($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Please enter a valid email address.';
    } elseif ($password === '') {
        $error_message = 'Password is required.';
    }
    $stmt = $conn->prepare(
        "SELECT id, password, role, email_verified, is_active FROM users WHERE email = ?"
    );
    if ($error_message === '') {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
    } else {
        $row = null;
    }
    $valid = $row && password_verify($password, $row['password']);
    $legacy = $row && !$valid && !password_get_info($row['password'])['algo'] && hash_equals($row['password'], $password);
    if (($valid || $legacy) && (int) ($row['is_active'] ?? 0) !== 1) {
        $error_message = 'This account is inactive. Contact an administrator.';
    } elseif (($valid || $legacy) && (int) ($row['email_verified'] ?? 0) !== 1) {
        $error_message = 'Please verify your email address before logging in.';
    } elseif ($valid || $legacy) {
        if ($legacy) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $upgrade = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upgrade->bind_param("si", $hash, $row['id']);
            $upgrade->execute();
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $row['id'];
        $_SESSION['role'] = $row['role'] ?? 'student';
        $_SESSION['email_verified'] = true;
        header('Location: ' . $return_to);
        exit;
    }
    if ($error_message === '') {
        $error_message = 'Invalid email or password.';
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Log in | LearnSpace</title><link rel="stylesheet" href="index.css"></head>
<body class="auth-page">
    <main class="auth-card">
        <a class="brand" href="index.php">LearnSpace</a>
        <span class="eyebrow" style="display:block;margin-top:36px;">Welcome back</span>
        <h1>Continue learning.</h1>
        <p class="muted">Log in to access your courses, progress, quizzes, and practice.</p>
        <?php if ($auth_message): ?><div class="notice"><?= htmlspecialchars($auth_message) ?></div><?php endif; ?>
        <?php if ($verification_url && is_development_environment()): ?>
            <div class="verification-notice">
                <span class="verification-icon" aria-hidden="true">✓</span>
                <div><strong>Development verification link ready</strong><span>SMTP is not configured locally. Use this link to activate your account.</span><a href="<?= htmlspecialchars($verification_url) ?>">Verify email address</a></div>
            </div>
        <?php endif; ?>
        <?php if ($error_message): ?><div class="error-message"><?= htmlspecialchars($error_message) ?></div><?php endif; ?>
        <form method="post">
            <input type="hidden" name="return_to" value="<?= htmlspecialchars($return_to) ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <label>Email<input type="email" name="email" autocomplete="email" required></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <button class="button button-primary" type="submit">Log in</button>
        </form>
        <p class="muted"><a href="forgot_password.php?return_to=<?= rawurlencode($return_to) ?>">Forgot password?</a></p>
        <p class="muted"><a href="admin_login.php">Administrator login</a></p>
    </main>
</body></html>
