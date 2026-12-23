<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';

function google_credentials()
{
    return [
        'client_id' => getenv('GOOGLE_CLIENT_ID') ?: '',
        'client_secret' => getenv('GOOGLE_CLIENT_SECRET') ?: '',
    ];
}

function google_redirect_uri()
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/google_auth.php';
}

$credentials = google_credentials();
$return_to = safe_return_to($_GET['return_to'] ?? $_SESSION['google_return_to'] ?? 'index.php');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_GET['code'])) {
    if ($credentials['client_id'] === '' || $credentials['client_secret'] === '') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Google login setup required.']);
        exit;
    }
    $_SESSION['google_state'] = bin2hex(random_bytes(32));
    $_SESSION['google_return_to'] = $return_to;
    $query = http_build_query([
        'client_id' => $credentials['client_id'],
        'redirect_uri' => google_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $_SESSION['google_state'],
        'access_type' => 'online',
        'prompt' => 'select_account',
    ]);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'redirect' => 'https://accounts.google.com/o/oauth2/v2/auth?' . $query,
    ]);
    exit;
}

$state = $_GET['state'] ?? '';
if (!isset($_SESSION['google_state']) || !is_string($state)
    || !hash_equals($_SESSION['google_state'], $state)) {
    http_response_code(400);
    exit('Invalid Google login state.');
}
unset($_SESSION['google_state']);

$code = $_GET['code'] ?? '';
if ($code === '' || $credentials['client_id'] === '' || $credentials['client_secret'] === '') {
    $_SESSION['auth_message'] = 'Google login setup required.';
    header('Location: login.php?return_to=' . rawurlencode($return_to));
    exit;
}

$token_handle = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($token_handle, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'code' => $code,
        'client_id' => $credentials['client_id'],
        'client_secret' => $credentials['client_secret'],
        'redirect_uri' => google_redirect_uri(),
        'grant_type' => 'authorization_code',
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
]);
$token_response = curl_exec($token_handle);
$token_status = curl_getinfo($token_handle, CURLINFO_HTTP_CODE);
curl_close($token_handle);
$token_data = json_decode($token_response ?: '', true);
if ($token_status !== 200 || empty($token_data['access_token'])) {
    $_SESSION['auth_message'] = 'Google login could not be completed. Please try again.';
    header('Location: login.php?return_to=' . rawurlencode($return_to));
    exit;
}

$profile_handle = curl_init('https://openidconnect.googleapis.com/v1/userinfo');
curl_setopt_array($profile_handle, [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token_data['access_token']],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
]);
$profile_response = curl_exec($profile_handle);
$profile_status = curl_getinfo($profile_handle, CURLINFO_HTTP_CODE);
curl_close($profile_handle);
$profile = json_decode($profile_response ?: '', true);
$email = normalize_email($profile['email'] ?? '');
if ($profile_status !== 200 || !filter_var($email, FILTER_VALIDATE_EMAIL) || empty($profile['email_verified'])) {
    $_SESSION['auth_message'] = 'Google did not return a verified email address.';
    header('Location: login.php?return_to=' . rawurlencode($return_to));
    exit;
}

$user_stmt = $conn->prepare("SELECT id, role, is_active FROM users WHERE email = ?");
$user_stmt->bind_param("s", $email);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();
if (!$user) {
    $name = trim($profile['name'] ?? $email);
    $unusable_password = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $insert_stmt = $conn->prepare("INSERT INTO users (name, email, password, email_verified) VALUES (?, ?, ?, 1)");
    $insert_stmt->bind_param("sss", $name, $email, $unusable_password);
    if (!$insert_stmt->execute()) {
        $_SESSION['auth_message'] = 'Unable to create your Google account. Please try again.';
        header('Location: login.php?return_to=' . rawurlencode($return_to));
        exit;
    }
    $user = ['id' => $conn->insert_id, 'role' => 'student', 'is_active' => 1];
}

if ((int) ($user['is_active'] ?? 0) !== 1) {
    $_SESSION['auth_message'] = 'This account is inactive. Contact an administrator.';
    header('Location: login.php?return_to=' . rawurlencode($return_to));
    exit;
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['role'] = $user['role'] ?? 'student';
$_SESSION['email_verified'] = true;
header('Location: ' . $return_to);
exit;
