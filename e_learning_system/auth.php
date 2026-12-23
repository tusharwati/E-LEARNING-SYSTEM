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

function require_login($return_to = null, $login_page = 'login.php', $conn = null)
{
    if (isset($_SESSION['user_id']) && !empty($_SESSION['email_verified'])) {
        if ($conn instanceof mysqli) {
            $stmt = $conn->prepare(
                "SELECT email_verified, is_active FROM users WHERE id = ? LIMIT 1"
            );
            $stmt->bind_param("i", $_SESSION['user_id']);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if (
                !$row
                || (int) $row['email_verified'] !== 1
                || (int) $row['is_active'] !== 1
            ) {
                unset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['email_verified']);
                $_SESSION['auth_message'] = 'Your account is unavailable. Please log in again.';
                $return_to = safe_return_to($return_to ?: $_SERVER['REQUEST_URI']);
                header('Location: ' . $login_page . '?return_to=' . rawurlencode($return_to));
                exit;
            }
        }
        return;
    }

    $needs_verification = isset($_SESSION['user_id']);
    unset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['email_verified']);
    $return_to = safe_return_to($return_to ?: $_SERVER['REQUEST_URI']);
    $_SESSION['auth_message'] = $needs_verification
        ? 'Verify your email address to continue learning.'
        : 'Log in to continue learning.';
    header('Location: ' . $login_page . '?return_to=' . rawurlencode($return_to));
    exit;
}

function protected_url($path)
{
    return 'login.php?return_to=' . rawurlencode(safe_return_to($path));
}

function require_course_enrollment($conn, $course_id, $return_to = 'courses.php')
{
    require_login($return_to, 'login.php', $conn);

    $course_id = (int) $course_id;
    if (!($conn instanceof mysqli) || $course_id < 1) {
        http_response_code(400);
        exit('Invalid course.');
    }

    $stmt = $conn->prepare(
        "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ? LIMIT 1"
    );
    $stmt->bind_param("ii", $_SESSION['user_id'], $course_id);
    $stmt->execute();

    if ($stmt->get_result()->fetch_assoc()) {
        return;
    }

    http_response_code(403);
    if (function_exists('render_header') && function_exists('render_footer')) {
        render_header('Enrollment required');
        echo '<section class="panel"><span class="eyebrow">Enrollment required</span><h1>Enroll to continue</h1><p class="muted">You must enroll in this course before accessing its lessons, quizzes, or progress.</p><div class="actions"><a class="button button-primary" href="course_detail.php?id=' . $course_id . '">View course and enroll</a></div></section>';
        render_footer();
        exit;
    }
    exit('Enrollment required. Enroll in this course before continuing.');
}

function is_admin()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function require_admin($conn = null, $return_to = 'admin.php')
{
    require_login($return_to, 'admin_login.php', $conn);

    if (!($conn instanceof mysqli)) {
        http_response_code(403);
        exit('Administrator authorization unavailable.');
    }

    $stmt = $conn->prepare(
        "SELECT role, email_verified, is_active FROM users WHERE id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (
        !$row
        || (int) $row['email_verified'] !== 1
        || (int) $row['is_active'] !== 1
    ) {
        unset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['email_verified']);
        $_SESSION['auth_message'] = 'Your administrator account is unavailable. Please log in again.';
        header('Location: admin_login.php?return_to=' . rawurlencode(safe_return_to($return_to)));
        exit;
    }

    $_SESSION['role'] = $row['role'];

    if (!is_admin()) {
        http_response_code(403);
        if (function_exists('render_header') && function_exists('render_footer')) {
            render_header('Access denied');
            echo '<section class="panel"><span class="eyebrow">Restricted</span><h1>Access denied</h1><p class="muted">You need an administrator account to access this page.</p><div class="actions"><a class="button button-primary" href="dashboard.php">Back to dashboard</a></div></section>';
            render_footer();
            exit;
        }
        exit('Access denied. Administrator account required.');
    }
}

function set_flash($key, $message, $type = 'success')
{
    $_SESSION['flash_' . $key] = [
        'message' => (string) $message,
        'type' => $type === 'error' ? 'error' : 'success',
    ];
}

function get_flash($key)
{
    $full_key = 'flash_' . $key;
    if (!isset($_SESSION[$full_key])) {
        return null;
    }
    $flash = $_SESSION[$full_key];
    unset($_SESSION[$full_key]);
    return $flash;
}

function is_safe_url($url)
{
    if ($url === '') {
        return true;
    }
    $parsed = parse_url($url);
    if ($parsed === false) {
        return false;
    }
    if (!isset($parsed['scheme'])) {
        return strpos($url, '//') !== 0 && strpos($url, ':') === false;
    }
    return in_array(strtolower($parsed['scheme']), ['http', 'https'], true);
}

function slugify_label($value)
{
    $slug = strtolower(trim((string) $value));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim((string) $slug, '-');
}
