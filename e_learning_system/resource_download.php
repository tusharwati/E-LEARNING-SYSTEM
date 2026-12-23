<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';

$resource_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$resource_id || $resource_id < 1) {
    http_response_code(400);
    exit('Invalid resource.');
}

if (is_admin()) {
    require_admin($conn, 'admin_resources.php');
} else {
    require_login('resource_download.php?id=' . $resource_id, 'login.php', $conn);
}

$stmt = $conn->prepare(
    "SELECT course_id, original_name, file_path FROM learning_resources WHERE id = ?"
);
$stmt->bind_param("i", $resource_id);
$stmt->execute();
$resource = $stmt->get_result()->fetch_assoc();
if (!$resource) {
    http_response_code(404);
    exit('Resource not found.');
}

if (!is_admin()) {
    require_course_enrollment(
        $conn,
        (int) $resource['course_id'],
        'resource_download.php?id=' . $resource_id
    );
}

$relative_path = str_replace('\\', '/', (string) $resource['file_path']);
if (
    $relative_path === ''
    || str_starts_with($relative_path, '/')
    || str_contains($relative_path, '..')
    || (!str_starts_with($relative_path, 'notes/') && !str_starts_with($relative_path, 'resources/'))
) {
    http_response_code(404);
    exit('Resource file not found.');
}

$root = realpath(__DIR__);
$file_path = realpath(__DIR__ . '/' . $relative_path);
if (
    $file_path === false
    || $root === false
    || !is_file($file_path)
    || !str_starts_with($file_path, $root . DIRECTORY_SEPARATOR)
) {
    http_response_code(404);
    exit('Resource file not found.');
}

$filename = basename((string) $resource['original_name']);
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename*=UTF-8\'\'' . rawurlencode($filename));
header('Content-Length: ' . filesize($file_path));
header('X-Content-Type-Options: nosniff');
readfile($file_path);
