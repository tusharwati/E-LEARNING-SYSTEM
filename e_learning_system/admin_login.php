<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';

$error_message = '';
$return_to = safe_return_to($_GET['return_to'] ?? $_POST['return_to'] ?? 'admin.php', 'admin.php');

if (
    isset($_SESSION['user_id'])
    && !empty($_SESSION['email_verified'])
    && ($_SESSION['role'] ?? '') === 'admin'
) {
    header('Location: ' . $return_to);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $email = normalize_email($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Please enter a valid email address.';
    } elseif ($password === '') {
        $error_message = 'Password is required.';
    }

    $row = null;
    if ($error_message === '') {
        $stmt = $conn->prepare(
            "SELECT id, password, role, email_verified, is_active FROM users WHERE email = ?"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
    }

    $valid = $row && password_verify($password, $row['password']);
    $legacy = $row && !$valid && !password_get_info($row['password'])['algo']
        && hash_equals($row['password'], $password);

    if (!$valid && !$legacy) {
        $error_message = 'Invalid admin email or password.';
    } elseif ((int) ($row['is_active'] ?? 0) !== 1) {
        $error_message = 'This administrator account is inactive.';
    } elseif ((int) ($row['email_verified'] ?? 0) !== 1) {
        $error_message = 'Please verify your email address before logging in.';
    } elseif (($row['role'] ?? 'student') !== 'admin') {
        $error_message = 'This account does not have administrator access.';
    } else {
        if ($legacy) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $upgrade = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upgrade->bind_param("si", $hash, $row['id']);
            $upgrade->execute();
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $row['id'];
        $_SESSION['role'] = 'admin';
        $_SESSION['email_verified'] = true;
        header('Location: ' . $return_to);
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin login | LearnSpace</title>
    <link rel="stylesheet" href="index.css">
</head>
<body class="auth-page">
    <main class="auth-card">
        <a class="brand" href="index.php">LearnSpace</a>
        <span class="eyebrow" style="display:block;margin-top:36px;">Administration</span>
        <h1>Admin login.</h1>
        <p class="muted">Sign in with an administrator account to manage the platform.</p>
        <?php if ($error_message): ?>
            <div class="error-message"><?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="return_to" value="<?= htmlspecialchars($return_to) ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <label>Email<input type="email" name="email" autocomplete="username" required></label>
            <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
            <button class="button button-primary" type="submit">Log in as admin</button>
        </form>
        <p class="muted"><a href="login.php">Regular user login</a></p>
    </main>
</body>
</html>
