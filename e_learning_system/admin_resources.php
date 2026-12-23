<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_resources.php');

function bind_admin_resource_params($stmt, $types, &$params)
{
    $bind = [$types];
    foreach ($params as $key => &$value) {
        $bind[] =& $value;
    }
    call_user_func_array([$stmt, 'bind_param'], $bind);
}

function upload_resource_pdf($file)
{
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['filename' => null, 'error' => 'Choose a PDF file to upload.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['filename' => null, 'error' => 'The PDF upload failed.'];
    }
    if (($file['size'] ?? 0) > 10 * 1024 * 1024) {
        return ['filename' => null, 'error' => 'PDF files must be 10 MB or smaller.'];
    }

    $tmp_name = (string) ($file['tmp_name'] ?? '');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp_name);
    $handle = fopen($tmp_name, 'rb');
    $signature = $handle ? fread($handle, 5) : '';
    if ($handle) {
        fclose($handle);
    }
    if ($mime !== 'application/pdf' || $signature !== '%PDF-') {
        return ['filename' => null, 'error' => 'Only valid PDF files are supported.'];
    }

    $directory = __DIR__ . '/resources';
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        return ['filename' => null, 'error' => 'The resource directory is unavailable.'];
    }
    $filename = 'resource-' . bin2hex(random_bytes(12)) . '.pdf';
    if (!move_uploaded_file($tmp_name, $directory . '/' . $filename)) {
        return ['filename' => null, 'error' => 'Could not store the PDF file.'];
    }

    return ['filename' => $filename, 'error' => ''];
}

function lesson_belongs_to_course($conn, $lesson_id, $course_id)
{
    if ($lesson_id < 1) {
        return true;
    }
    $stmt = $conn->prepare(
        "SELECT id FROM lessons WHERE id = ? AND course_id = ? LIMIT 1"
    );
    $stmt->bind_param("ii", $lesson_id, $course_id);
    $stmt->execute();
    return (bool) $stmt->get_result()->fetch_assoc();
}

$per_page = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$query = trim((string) ($_GET['q'] ?? ''));
$course_filter = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT) ?: 0;
$edit_resource_id = filter_input(INPUT_GET, 'edit_resource', FILTER_VALIDATE_INT) ?: 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'upload_resource') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $lesson_id = (int) ($_POST['lesson_id'] ?? 0);
        $file = $_FILES['resource'] ?? null;

        if ($title === '' || strlen($title) > 255 || $course_id < 1) {
            set_flash('admin', 'Enter a resource title and select a course.', 'error');
            header('Location: admin_resources.php');
            exit;
        }

        $course_stmt = $conn->prepare("SELECT id FROM courses WHERE id = ?");
        $course_stmt->bind_param("i", $course_id);
        $course_stmt->execute();
        if (!$course_stmt->get_result()->fetch_assoc()) {
            set_flash('admin', 'Course not found.', 'error');
            header('Location: admin_resources.php');
            exit;
        }
        if (!lesson_belongs_to_course($conn, $lesson_id, $course_id)) {
            set_flash('admin', 'The selected lesson does not belong to that course.', 'error');
            header('Location: admin_resources.php');
            exit;
        }

        $upload = upload_resource_pdf($file);
        if ($upload['error'] !== '') {
            set_flash('admin', $upload['error'], 'error');
            header('Location: admin_resources.php');
            exit;
        }

        $file_path = 'resources/' . $upload['filename'];
        $original_name = basename((string) ($file['name'] ?? 'resource.pdf'));
        $mime_type = 'application/pdf';
        $file_size = (int) ($file['size'] ?? 0);
        $lesson_value = $lesson_id > 0 ? $lesson_id : null;
        $stmt = $conn->prepare(
            "INSERT INTO learning_resources
             (course_id, lesson_id, title, original_name, file_path, mime_type, file_size)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "iissssi",
            $course_id,
            $lesson_value,
            $title,
            $original_name,
            $file_path,
            $mime_type,
            $file_size
        );
        if ($stmt->execute()) {
            set_flash('admin', 'PDF resource uploaded.');
        } else {
            $uploaded_path = __DIR__ . '/' . $file_path;
            if (is_file($uploaded_path)) {
                unlink($uploaded_path);
            }
            set_flash('admin', 'Could not save the resource.', 'error');
        }
        header('Location: admin_resources.php');
        exit;
    }

    if ($action === 'update_resource') {
        $resource_id = (int) ($_POST['resource_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $lesson_id = (int) ($_POST['lesson_id'] ?? 0);

        if ($resource_id < 1 || $title === '' || strlen($title) > 255 || $course_id < 1) {
            set_flash('admin', 'Enter valid resource details.', 'error');
            header('Location: admin_resources.php');
            exit;
        }
        if (!lesson_belongs_to_course($conn, $lesson_id, $course_id)) {
            set_flash('admin', 'The selected lesson does not belong to that course.', 'error');
            header('Location: admin_resources.php?edit_resource=' . $resource_id);
            exit;
        }

        $lesson_value = $lesson_id > 0 ? $lesson_id : null;
        $stmt = $conn->prepare(
            "UPDATE learning_resources
             SET title = ?, course_id = ?, lesson_id = ?
             WHERE id = ?"
        );
        $stmt->bind_param("siii", $title, $course_id, $lesson_value, $resource_id);
        $stmt->execute();
        set_flash('admin', 'Resource details updated.');
        header('Location: admin_resources.php');
        exit;
    }

    if ($action === 'delete_resource') {
        $resource_id = (int) ($_POST['resource_id'] ?? 0);
        if ($resource_id > 0) {
            $find_stmt = $conn->prepare(
                "SELECT file_path FROM learning_resources WHERE id = ?"
            );
            $find_stmt->bind_param("i", $resource_id);
            $find_stmt->execute();
            $resource = $find_stmt->get_result()->fetch_assoc();
            $delete_stmt = $conn->prepare("DELETE FROM learning_resources WHERE id = ?");
            $delete_stmt->bind_param("i", $resource_id);
            $delete_stmt->execute();
            if (
                $resource
                && str_starts_with(str_replace('\\', '/', $resource['file_path']), 'resources/')
            ) {
                $file_path = __DIR__ . '/' . str_replace('\\', '/', $resource['file_path']);
                if (is_file($file_path)) {
                    unlink($file_path);
                }
            }
            set_flash('admin', 'Resource deleted.');
        }
        header('Location: admin_resources.php');
        exit;
    }

    set_flash('admin', 'Unknown resource action.', 'error');
    header('Location: admin_resources.php');
    exit;
}

$courses = $conn->query("SELECT id, title FROM courses ORDER BY title")->fetch_all(MYSQLI_ASSOC);
$lessons = $conn->query(
    "SELECT l.id, l.title, l.course_id, c.title AS course_title
     FROM lessons l
     JOIN courses c ON c.id = l.course_id
     ORDER BY c.title, l.position, l.id"
)->fetch_all(MYSQLI_ASSOC);

$filters = [];
$types = '';
$params = [];
if ($query !== '') {
    $filters[] = "(r.title LIKE ? OR r.original_name LIKE ?)";
    $types .= 'ss';
    $params[] = '%' . $query . '%';
    $params[] = '%' . $query . '%';
}
if ($course_filter > 0) {
    $filters[] = "r.course_id = ?";
    $types .= 'i';
    $params[] = $course_filter;
}
$where = $filters ? ' WHERE ' . implode(' AND ', $filters) : '';

$count_stmt = $conn->prepare("SELECT COUNT(*) AS total FROM learning_resources r" . $where);
if ($params) {
    bind_admin_resource_params($count_stmt, $types, $params);
}
$count_stmt->execute();
$total_resources = (int) $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, (int) ceil($total_resources / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$sql =
    "SELECT r.*, c.title AS course_title, l.title AS lesson_title
     FROM learning_resources r
     JOIN courses c ON c.id = r.course_id
     LEFT JOIN lessons l ON l.id = r.lesson_id" . $where . "
     ORDER BY r.uploaded_at DESC, r.id DESC
     LIMIT ? OFFSET ?";
$resource_params = $params;
$resource_types = $types . 'ii';
$resource_params[] = $per_page;
$resource_params[] = $offset;
$resource_stmt = $conn->prepare($sql);
bind_admin_resource_params($resource_stmt, $resource_types, $resource_params);
$resource_stmt->execute();
$resources = $resource_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$editing_resource = null;
if ($edit_resource_id > 0) {
    $edit_stmt = $conn->prepare(
        "SELECT * FROM learning_resources WHERE id = ? LIMIT 1"
    );
    $edit_stmt->bind_param("i", $edit_resource_id);
    $edit_stmt->execute();
    $editing_resource = $edit_stmt->get_result()->fetch_assoc();
}

$flash = get_flash('admin');
render_header('Manage Notes & Resources', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Notes &amp; Resources</h1>
    <p>Upload PDF notes, associate them with a course or lecture, and manage existing resources.</p>
</div>

<?php render_admin_navigation('resources'); ?>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<div class="dashboard-grid admin-form-grid">
    <section class="panel">
        <h2>Upload PDF resource</h2>
        <form class="admin-form" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="upload_resource">
            <label>Resource title
                <input type="text" name="title" maxlength="255" required>
            </label>
            <label>Course
                <select name="course_id" required>
                    <option value="">Select a course</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= (int) $course['id'] ?>"><?= htmlspecialchars($course['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Lecture (optional)
                <select name="lesson_id">
                    <option value="0">Course-level resource</option>
                    <?php foreach ($lessons as $lesson): ?>
                        <option value="<?= (int) $lesson['id'] ?>">
                            <?= htmlspecialchars($lesson['course_title'] . ' — ' . $lesson['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>PDF file (up to 10 MB)
                <input type="file" name="resource" accept=".pdf,application/pdf" required>
            </label>
            <button class="button button-primary" type="submit">Upload resource</button>
        </form>
    </section>

    <section class="panel">
        <h2>Resource rules</h2>
        <p class="muted">Only valid PDF files are accepted. Files are stored with generated names and served through protected download links.</p>
        <p class="muted">Learners can download resources only after enrolling in the associated course.</p>
    </section>
</div>

<section class="panel">
    <div class="section-heading">
        <h2>Uploaded resources</h2>
        <span class="badge"><?= $total_resources ?> total</span>
    </div>
    <form class="filter-bar admin-user-filter" method="get">
        <label class="sr-only" for="resource-search">Search resources</label>
        <input id="resource-search" type="search" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="Search title or filename">
        <label class="sr-only" for="resource-course">Filter by course</label>
        <select id="resource-course" name="course_id">
            <option value="">All courses</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= (int) $course['id'] ?>" <?= $course_filter === (int) $course['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($course['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="button button-primary" type="submit">Apply filters</button>
        <?php if ($query !== '' || $course_filter > 0): ?>
            <a class="button button-quiet" href="admin_resources.php">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Resource</th>
                    <th>Course</th>
                    <th>Lecture</th>
                    <th>File</th>
                    <th>Uploaded</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($resources as $resource): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($resource['title']) ?></strong></td>
                        <td><?= htmlspecialchars($resource['course_title']) ?></td>
                        <td><?= htmlspecialchars($resource['lesson_title'] ?: 'Course-level') ?></td>
                        <td>
                            <?= htmlspecialchars($resource['original_name']) ?><br>
                            <small class="muted"><?= (int) round($resource['file_size'] / 1024) ?> KB</small>
                        </td>
                        <td><?= htmlspecialchars(date('M j, Y', strtotime($resource['uploaded_at']))) ?></td>
                        <td>
                            <div class="inline-actions">
                                <a class="button button-quiet button-sm" href="resource_download.php?id=<?= (int) $resource['id'] ?>">Download</a>
                                <a class="button button-secondary button-sm" href="admin_resources.php?edit_resource=<?= (int) $resource['id'] ?>">Edit</a>
                                <form method="post" onsubmit="return confirm('Delete this resource?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_resource">
                                    <input type="hidden" name="resource_id" value="<?= (int) $resource['id'] ?>">
                                    <button class="button button-danger button-sm" type="submit">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$resources): ?>
                    <tr><td colspan="6"><div class="empty-state"><strong>No resources found.</strong> Upload a PDF or change the filters.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($total_pages > 1): ?>
        <nav class="pagination" aria-label="Resource pages">
            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <a class="<?= $p === $page ? 'is-active' : '' ?>" href="admin_resources.php?<?= htmlspecialchars(http_build_query(['q' => $query, 'course_id' => $course_filter, 'page' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>

<?php if ($editing_resource): ?>
    <section class="panel">
        <h2>Edit resource details</h2>
        <form class="admin-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="update_resource">
            <input type="hidden" name="resource_id" value="<?= (int) $editing_resource['id'] ?>">
            <label>Resource title
                <input type="text" name="title" value="<?= htmlspecialchars($editing_resource['title']) ?>" maxlength="255" required>
            </label>
            <label>Course
                <select name="course_id" required>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= (int) $course['id'] ?>" <?= (int) $editing_resource['course_id'] === (int) $course['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($course['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Lecture
                <select name="lesson_id">
                    <option value="0" <?= empty($editing_resource['lesson_id']) ? 'selected' : '' ?>>Course-level resource</option>
                    <?php foreach ($lessons as $lesson): ?>
                        <option value="<?= (int) $lesson['id'] ?>" <?= (int) ($editing_resource['lesson_id'] ?? 0) === (int) $lesson['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($lesson['course_title'] . ' — ' . $lesson['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="actions">
                <button class="button button-primary" type="submit">Save resource</button>
                <a class="button button-quiet" href="admin_resources.php">Cancel</a>
            </div>
        </form>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
