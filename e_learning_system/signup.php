<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
$return_to = safe_return_to($_GET['return_to'] ?? $_POST['return_to'] ?? 'index.php');
$error_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $name = trim($_POST['name'] ?? '');
    $email = normalize_email($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($name === '') {
        $error_message = 'Name is required.';
    } elseif (strlen($name) > 100) {
        $error_message = 'Name must be 100 characters or fewer.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Please enter a valid email address.';
    } elseif (!validate_password($password)) {
        $error_message = 'Password must be at least 8 characters and include uppercase, lowercase, and a number.';
    } else {
        $existing = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $existing->bind_param("s", $email);
        $existing->execute();
        if ($existing->get_result()->fetch_assoc()) {
            $error_message = 'An account with that email already exists.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $token = bin2hex(random_bytes(32));
            $token_hash = hash('sha256', $token);
            $expires = date('Y-m-d H:i:s', time() + 86400);
            $stmt = $conn->prepare("INSERT INTO users (name, email, password, email_verified, verification_token, verification_expires) VALUES (?, ?, ?, 0, ?, ?)");
            $stmt->bind_param("sssss", $name, $email, $hash, $token_hash, $expires);
        }
        if ($error_message === '' && $stmt->execute()) {
            $url = verification_url($token);
            send_verification_email($email, $name, $url);
            $_SESSION['auth_message'] = 'Account created. Check your email to verify your account before logging in.';
            if (is_development_environment()) {
                $_SESSION['verification_url'] = $url;
            }
            header('Location: login.php?return_to=' . rawurlencode($return_to));
            exit;
        }
        if ($error_message === '') {
            $error_message = $stmt->errno === 1062 ? 'An account with that email already exists.' : 'Unable to create the account. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Create account | LearnSpace</title><link rel="stylesheet" href="index.css"></head>
<body class="auth-page">
    <main class="auth-card">
        <a class="brand" href="index.php">LearnSpace</a>
        <span class="eyebrow" style="display:block;margin-top:36px;">Start your path</span>
        <h1>Create your account.</h1>
        <p class="muted">Save your progress and build a consistent learning habit.</p>
        <?php if ($error_message): ?><div class="error-message"><?= htmlspecialchars($error_message) ?></div><?php endif; ?>
        <form method="post">
            <input type="hidden" name="return_to" value="<?= htmlspecialchars($return_to) ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <label>Name<input type="text" name="name" autocomplete="name" required></label>
            <label>Email<input type="email" name="email" autocomplete="email" required></label>
            <label>Password<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
            <button class="button button-primary" type="submit">Create account</button>
        </form>
        <p class="muted">Already have an account? <a href="login.php?return_to=<?= rawurlencode($return_to) ?>">Log in</a></p>
    </main>
</body></html>
