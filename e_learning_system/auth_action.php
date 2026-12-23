<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Request method not allowed.']);
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
    exit;
}

$mode = $_POST['mode'] ?? '';
$return_to = safe_return_to($_POST['return_to'] ?? 'index.php');

if ($mode === 'login') {
    $email = normalize_email($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
        exit;
    }
    if ($password === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Password is required.']);
        exit;
    }

    $stmt = $conn->prepare(
        "SELECT id, password, role, email_verified, is_active FROM users WHERE email = ?"
    );
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $valid = $row && password_verify($password, $row['password']);
    $legacy = $row && !$valid && !password_get_info($row['password'])['algo']
        && hash_equals($row['password'], $password);
    if (!$valid && !$legacy) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
        exit;
    }
    if ((int) ($row['is_active'] ?? 0) !== 1) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'This account is inactive. Contact an administrator.']);
        exit;
    }
    if ((int) ($row['email_verified'] ?? 0) !== 1) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Please verify your email address before logging in.']);
        exit;
    }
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
    echo json_encode(['success' => true, 'redirect' => $return_to]);
    exit;
}

if ($mode === 'signup') {
    $name = trim($_POST['name'] ?? '');
    $email = normalize_email($_POST['signup_email'] ?? $_POST['email'] ?? '');
    $password = $_POST['signup_password'] ?? $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    if ($name === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Name is required.']);
        exit;
    }
    if (strlen($name) > 100) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Name must be 100 characters or fewer.']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
        exit;
    }
    if (!validate_password($password)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters and include uppercase, lowercase, and a number.']);
        exit;
    }
    if ($password !== $confirm_password) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
        exit;
    }
    $existing = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $existing->bind_param("s", $email);
    $existing->execute();
    if ($existing->get_result()->fetch_assoc()) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'An account with that email already exists.']);
        exit;
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $token = bin2hex(random_bytes(32));
    $token_hash = hash('sha256', $token);
    $expires = date('Y-m-d H:i:s', time() + 86400);
    $stmt = $conn->prepare("INSERT INTO users (name, email, password, email_verified, verification_token, verification_expires) VALUES (?, ?, ?, 0, ?, ?)");
    $stmt->bind_param("sssss", $name, $email, $hash, $token_hash, $expires);
    if (!$stmt->execute()) {
        http_response_code($stmt->errno === 1062 ? 409 : 500);
        echo json_encode([
            'success' => false,
            'message' => $stmt->errno === 1062
                ? 'An account with that email already exists.'
                : 'Unable to create the account. Please try again.',
        ]);
        exit;
    }
    $url = verification_url($token);
    send_verification_email($email, $name, $url);
    $response = ['success' => true, 'message' => 'Account created. Check your email to verify your account before logging in.'];
    if (is_development_environment()) {
        $response['verification_url'] = $url;
    }
    echo json_encode($response);
    exit;
}

http_response_code(422);
echo json_encode(['success' => false, 'message' => 'Choose a valid authentication action.']);
