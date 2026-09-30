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

$email = normalize_email($_POST['email'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
    exit;
}

$response = [
    'success' => true,
    'message' => 'If an account exists for that email, a reset link has been sent.',
];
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
    if (!$update->execute()) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Unable to request a password reset. Please try again.']);
        exit;
    }

    $reset_url = password_reset_url($token);
    send_password_reset_email($email, $user['name'], $reset_url);
    if (is_development_environment()) {
        $response['reset_url'] = $reset_url;
    }
}

echo json_encode($response);