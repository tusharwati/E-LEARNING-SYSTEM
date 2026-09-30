<?php

function start_secure_session()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token)
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function require_valid_csrf()
{
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        http_response_code(419);
        exit('Your session has expired. Please go back and try again.');
    }
}

function validate_password($password)
{
    return is_string($password)
        && strlen($password) >= 8
        && preg_match('/[a-z]/', $password)
        && preg_match('/[A-Z]/', $password)
        && preg_match('/\d/', $password);
}

function normalize_email($email)
{
    return strtolower(trim((string) $email));
}

function is_development_environment()
{
    $environment = getenv('APP_ENV');
    if ($environment !== false) {
        return strtolower($environment) !== 'production';
    }

    return in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true);
}

function verification_url($token)
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $directory = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $directory . '/verify_email.php?token=' . rawurlencode($token);
}

function send_verification_email($email, $name, $url)
{
    $subject = 'Verify your LearnSpace email address';
    $body = "Hello " . $name . ",\n\n"
        . "Verify your email address to activate your LearnSpace account:\n" . $url . "\n\n"
        . "This link expires in 24 hours.";
    $headers = "From: no-reply@learnspace.local\r\n";
    $sent = @mail($email, $subject, $body, $headers);

    if (is_development_environment()) {
        error_log('LearnSpace verification link for ' . $email . ': ' . $url);
    }

    return $sent;
}

function password_reset_url($token)
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $directory = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . $directory . '/reset_password.php?token=' . rawurlencode($token);
}

function send_password_reset_email($email, $name, $url)
{
    $subject = 'Reset your LearnSpace password';
    $body = "Hello " . ($name ?: 'learner') . ",\n\n"
        . "Use this link to reset your LearnSpace password:\n" . $url . "\n\n"
        . "This link expires in one hour. If you did not request a reset, you can ignore this email.";
    $headers = "From: no-reply@learnspace.local\r\n";
    $sent = @mail($email, $subject, $body, $headers);

    if (is_development_environment()) {
        error_log('LearnSpace password reset link for ' . $email . ': ' . $url);
    }

    return $sent;
}

function safe_return_to($value, $fallback = 'index.php')
{
    if (!is_string($value) || $value === '' || $value[0] === '/' && substr($value, 0, 2) !== '//') {
        return $fallback;
    }

    $parsed = parse_url($value);
    if ($parsed === false || isset($parsed['scheme']) || isset($parsed['host'])) {
        return $fallback;
    }

    return ltrim($value, '/');
}

function require_login($return_to = null)
{
    if (isset($_SESSION['user_id']) && !empty($_SESSION['email_verified'])) {
        return;
    }

    $needs_verification = isset($_SESSION['user_id']);
    unset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['email_verified']);
    $return_to = safe_return_to($return_to ?: $_SERVER['REQUEST_URI']);
    $_SESSION['auth_message'] = $needs_verification
        ? 'Verify your email address to continue learning.'
        : 'Create an account to continue learning.';
    header('Location: login.php?return_to=' . rawurlencode($return_to));
    exit;
}

function protected_url($path)
{
    return 'login.php?return_to=' . rawurlencode(safe_return_to($path));
}

function is_admin()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}
