<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_courses.php');

function bind_admin_course_params($stmt, $types, &$params)
{
    $bind = [$types];
    foreach ($params as $key => &$value) {
        $bind[] =& $value;
    }
    call_user_func_array([$stmt, 'bind_param'], $bind);
}

function upload_course_thumbnail($file)
{
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['filename' => null, 'error' => ''];
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['filename' => null, 'error' => 'The thumbnail upload failed.'];
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        return ['filename' => null, 'error' => 'Thumbnail files must be 2 MB or smaller.'];
    }

    $tmp_name = (string) ($file['tmp_name'] ?? '');
    $image_info = @getimagesize($tmp_name);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp_name);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if ($image_info === false || !isset($allowed[$mime])) {
        return ['filename' => null, 'error' => 'Use a valid JPG, PNG, or WebP thumbnail.'];
    }

    $directory = __DIR__ . '/thumbnails';
    if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
        return ['filename' => null, 'error' => 'The thumbnail directory is unavailable.'];
    }
    $filename = 'course-' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($tmp_name, $directory . '/' . $filename)) {
        return ['filename' => null, 'error' => 'Could not store the thumbnail.'];
    }

    return ['filename' => $filename, 'error' => ''];
}

$selected_course_id = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT) ?: 0;
$edit_course_id = filter_input(INPUT_GET, 'edit_course', FILTER_VALIDATE_INT) ?: 0;
$edit_lesson_id = filter_input(INPUT_GET, 'edit_lesson', FILTER_VALIDATE_INT) ?: 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_category') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = slugify_label($name);
        if ($name === '' || $slug === '') {
            set_flash('admin', 'Please enter a valid category name.', 'error');
        } else {
            $stmt = $conn->prepare("INSERT IGNORE INTO categories (name, slug) VALUES (?, ?)");
            $stmt->bind_param("ss", $name, $slug);
            $stmt->execute();
            set_flash('admin', $stmt->affected_rows > 0 ? 'Category created.' : 'Category already exists.');
        }
        header('Location: admin_courses.php' . ($selected_course_id ? '?course_id=' . $selected_course_id : ''));
        exit;
    }

    if ($action === 'create_course' || $action === 'update_course') {
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $difficulty = (string) ($_POST['difficulty'] ?? 'Beginner');
        $is_published = (int) ($_POST['is_published'] ?? 0) === 1 ? 1 : 0;
        $category_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['category_ids'] ?? [])), function ($id) {
            return $id > 0;
        })));

        if (
            $title === ''
            || $description === ''
            || !in_array($difficulty, ['Beginner', 'Intermediate', 'Advanced'], true)
        ) {
            set_flash('admin', 'Course title, description, and difficulty are required.', 'error');
            header('Location: admin_courses.php' . ($course_id > 0 ? '?edit_course=' . $course_id : ''));
            exit;
        }

        $old_thumbnail = 'default.jpg';
        if ($action === 'update_course') {
            $existing_stmt = $conn->prepare("SELECT thumbnail FROM courses WHERE id = ?");
            $existing_stmt->bind_param("i", $course_id);
            $existing_stmt->execute();
            $existing_course = $existing_stmt->get_result()->fetch_assoc();
            if (!$existing_course) {
                set_flash('admin', 'Course not found.', 'error');
                header('Location: admin_courses.php');
                exit;
            }
            $old_thumbnail = $existing_course['thumbnail'] ?: 'default.jpg';
        }

        $upload = upload_course_thumbnail($_FILES['thumbnail'] ?? null);
        if ($upload['error'] !== '') {
            set_flash('admin', $upload['error'], 'error');
            header('Location: admin_courses.php' . ($course_id > 0 ? '?edit_course=' . $course_id : ''));
            exit;
        }
        $thumbnail = $upload['filename'] ?: $old_thumbnail;

        $conn->begin_transaction();
        try {
            if ($action === 'create_course') {
                $stmt = $conn->prepare(
                    "INSERT INTO courses
                     (title, description, thumbnail, is_published, difficulty)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $stmt->bind_param("sssis", $title, $description, $thumbnail, $is_published, $difficulty);
                $stmt->execute();
                $course_id = (int) $conn->insert_id;
                $quiz_stmt = $conn->prepare(
                    "INSERT INTO course_quizzes
                     (course_id, title, passing_marks, is_active)
                     VALUES (?, ?, 0, 1)"
                );
                $quiz_stmt->bind_param("is", $course_id, $title);
                $quiz_stmt->execute();
                $msg = 'Course created.';
            } else {
                $stmt = $conn->prepare(
                    "UPDATE courses
                     SET title = ?, description = ?, thumbnail = ?, is_published = ?, difficulty = ?
                     WHERE id = ?"
                );
                $stmt->bind_param(
                    "sssisi",
                    $title,
                    $description,
                    $thumbnail,
                    $is_published,
                    $difficulty,
                    $course_id
                );
                $stmt->execute();
                $msg = 'Course updated.';
            }

            $del_cat = $conn->prepare("DELETE FROM course_categories WHERE course_id = ?");
            $del_cat->bind_param("i", $course_id);
            $del_cat->execute();

            if ($category_ids) {
                $ins_cat = $conn->prepare("INSERT IGNORE INTO course_categories (course_id, category_id) VALUES (?, ?)");
                foreach ($category_ids as $cat_id) {
                    $ins_cat->bind_param("ii", $course_id, $cat_id);
                    $ins_cat->execute();
                }
            }

            $conn->commit();
            if (
                $upload['filename']
                && $old_thumbnail !== 'default.jpg'
                && $old_thumbnail !== $thumbnail
            ) {
                $old_path = __DIR__ . '/thumbnails/' . basename($old_thumbnail);
                if (is_file($old_path)) {
                    unlink($old_path);
                }
            }
            set_flash('admin', $msg);
            header('Location: admin_courses.php?course_id=' . $course_id);
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            if ($upload['filename']) {
                $uploaded_path = __DIR__ . '/thumbnails/' . $upload['filename'];
                if (is_file($uploaded_path)) {
                    unlink($uploaded_path);
                }
            }
            set_flash('admin', 'Could not save course. Please check your input.', 'error');
            header('Location: admin_courses.php');
            exit;
        }

        if ($action === 'toggle_published') {
            $course_id = (int) ($_POST['course_id'] ?? 0);
            $is_published = (int) ($_POST['is_published'] ?? 0) === 1 ? 1 : 0;
            if ($course_id > 0) {
                $stmt = $conn->prepare("UPDATE courses SET is_published = ? WHERE id = ?");
                $stmt->bind_param("ii", $is_published, $course_id);
                $stmt->execute();
                set_flash(
                    'admin',
                    $is_published ? 'Course published.' : 'Course unpublished.'
                );
            }
            header('Location: admin_courses.php');
            exit;
        }
    }

    if ($action === 'delete_course') {
        $course_id = (int) ($_POST['course_id'] ?? 0);
        if ($course_id > 0) {
            $thumbnail_stmt = $conn->prepare("SELECT thumbnail FROM courses WHERE id = ?");
            $thumbnail_stmt->bind_param("i", $course_id);
            $thumbnail_stmt->execute();
            $course_to_delete = $thumbnail_stmt->get_result()->fetch_assoc();
            $stmt = $conn->prepare("DELETE FROM courses WHERE id = ?");
            $stmt->bind_param("i", $course_id);
            $stmt->execute();
            if (
                $course_to_delete
                && $course_to_delete['thumbnail'] !== 'default.jpg'
            ) {
                $thumbnail_path = __DIR__ . '/thumbnails/' . basename($course_to_delete['thumbnail']);
                if (is_file($thumbnail_path)) {
                    unlink($thumbnail_path);
                }
            }
            set_flash('admin', 'Course deleted.');
        }
        header('Location: admin_courses.php');
        exit;
    }

    if ($action === 'create_module') {
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $position = max(1, (int) ($_POST['position'] ?? 1));
        if ($course_id > 0 && $title !== '') {
            $stmt = $conn->prepare("INSERT INTO modules (course_id, title, position) VALUES (?, ?, ?)");
            $stmt->bind_param("isi", $course_id, $title, $position);
            $stmt->execute();
            set_flash('admin', 'Module added.');
        } else {
            set_flash('admin', 'Module title is required.', 'error');
        }
        header('Location: admin_courses.php?course_id=' . $course_id);
        exit;
    }

    if ($action === 'delete_module') {
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $module_id = (int) ($_POST['module_id'] ?? 0);
        if ($module_id > 0) {
            $stmt = $conn->prepare("DELETE FROM modules WHERE id = ? AND course_id = ?");
            $stmt->bind_param("ii", $module_id, $course_id);
            $stmt->execute();
            set_flash('admin', 'Module deleted. Lessons inside it remain in the course.');
        }
        header('Location: admin_courses.php?course_id=' . $course_id);
        exit;
    }

    if ($action === 'create_lesson' || $action === 'update_lesson') {
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $lesson_id = (int) ($_POST['lesson_id'] ?? 0);
        $module_raw = (int) ($_POST['module_id'] ?? 0);
        $module_id = $module_raw > 0 ? $module_raw : null;
        $title = trim((string) ($_POST['title'] ?? ''));
        $position = max(1, (int) ($_POST['position'] ?? 1));
        $content = trim((string) ($_POST['content'] ?? ''));
        $video_url = trim((string) ($_POST['video_url'] ?? ''));
        $file_path = trim((string) ($_POST['file_path'] ?? ''));

        if ($course_id <= 0 || $title === '' || $content === '') {
            set_flash('admin', 'Lesson title and content are required.', 'error');
            header('Location: admin_courses.php?course_id=' . $course_id);
            exit;
        }
        if (!is_safe_url($video_url) || !is_safe_url($file_path)) {
            set_flash('admin', 'Video URL and file path must be safe http/https or relative paths.', 'error');
            header('Location: admin_courses.php?course_id=' . $course_id);
            exit;
        }

        if ($module_id !== null) {
            $mod_check = $conn->prepare("SELECT id FROM modules WHERE id = ? AND course_id = ?");
            $mod_check->bind_param("ii", $module_id, $course_id);
            $mod_check->execute();
            if ($mod_check->get_result()->num_rows === 0) {
                $module_id = null;
            }
        }

        if ($action === 'create_lesson') {
            $stmt = $conn->prepare(
                "INSERT INTO lessons (course_id, module_id, title, position, content, video_url, file_path)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("iisisss", $course_id, $module_id, $title, $position, $content, $video_url, $file_path);
            $stmt->execute();
            set_flash('admin', 'Lesson added.');
        } else {
            $stmt = $conn->prepare(
                "UPDATE lessons
                 SET module_id = ?, title = ?, position = ?, content = ?, video_url = ?, file_path = ?
                 WHERE id = ? AND course_id = ?"
            );
            $stmt->bind_param("isisssii", $module_id, $title, $position, $content, $video_url, $file_path, $lesson_id, $course_id);
            $stmt->execute();
            set_flash('admin', 'Lesson updated.');
        }
        header('Location: admin_courses.php?course_id=' . $course_id);
        exit;
    }

    if ($action === 'delete_lesson') {
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $lesson_id = (int) ($_POST['lesson_id'] ?? 0);
        if ($lesson_id > 0) {
            $stmt = $conn->prepare("DELETE FROM lessons WHERE id = ? AND course_id = ?");
            $stmt->bind_param("ii", $lesson_id, $course_id);
            $stmt->execute();
            set_flash('admin', 'Lesson deleted.');
        }
        header('Location: admin_courses.php?course_id=' . $course_id);
        exit;
    }
}

$categories = $conn->query("SELECT id, name FROM categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);
$course_query = trim((string) ($_GET['q'] ?? ''));
$course_status = (string) ($_GET['status'] ?? '');
$course_difficulty = (string) ($_GET['difficulty'] ?? '');
$course_page = max(1, (int) ($_GET['page'] ?? 1));
$course_per_page = 10;

if (!in_array($course_status, ['published', 'unpublished'], true)) {
    $course_status = '';
}
if (!in_array($course_difficulty, ['Beginner', 'Intermediate', 'Advanced'], true)) {
    $course_difficulty = '';
}

$course_filters = [];
$course_types = '';
$course_params = [];
if ($course_query !== '') {
    $course_filters[] = "(c.title LIKE ? OR c.description LIKE ?)";
    $course_types .= 'ss';
    $course_params[] = '%' . $course_query . '%';
    $course_params[] = '%' . $course_query . '%';
}
if ($course_status !== '') {
    $course_filters[] = "c.is_published = ?";
    $course_types .= 'i';
    $course_params[] = $course_status === 'published' ? 1 : 0;
}
if ($course_difficulty !== '') {
    $course_filters[] = "c.difficulty = ?";
    $course_types .= 's';
    $course_params[] = $course_difficulty;
}
$course_where = $course_filters ? ' WHERE ' . implode(' AND ', $course_filters) : '';

$course_count_stmt = $conn->prepare("SELECT COUNT(*) AS total FROM courses c" . $course_where);
if ($course_params) {
    bind_admin_course_params($course_count_stmt, $course_types, $course_params);
}
$course_count_stmt->execute();
$total_courses = (int) $course_count_stmt->get_result()->fetch_assoc()['total'];
$course_total_pages = max(1, (int) ceil($total_courses / $course_per_page));
$course_page = min($course_page, $course_total_pages);
$course_offset = ($course_page - 1) * $course_per_page;

$course_sql =
    "SELECT c.id, c.title, c.description, c.thumbnail, c.is_published, c.difficulty, c.created_at,
            (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
            (SELECT COUNT(*) FROM modules m WHERE m.course_id = c.id) AS module_count,
            (SELECT COUNT(*) FROM course_enrollments e WHERE e.course_id = c.id) AS enrollment_count
     FROM courses c" . $course_where . "
     ORDER BY c.id DESC
     LIMIT ? OFFSET ?";
$course_users_params = $course_params;
$course_users_types = $course_types . 'ii';
$course_users_params[] = $course_per_page;
$course_users_params[] = $course_offset;
$course_stmt = $conn->prepare($course_sql);
bind_admin_course_params($course_stmt, $course_users_types, $course_users_params);
$course_stmt->execute();
$courses = $course_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$editing_course = null;
$editing_course_categories = [];
if ($edit_course_id > 0) {
    $ec_stmt = $conn->prepare("SELECT * FROM courses WHERE id = ?");
    $ec_stmt->bind_param("i", $edit_course_id);
    $ec_stmt->execute();
    $editing_course = $ec_stmt->get_result()->fetch_assoc();
    if ($editing_course) {
        $cat_stmt = $conn->prepare("SELECT category_id FROM course_categories WHERE course_id = ?");
        $cat_stmt->bind_param("i", $edit_course_id);
        $cat_stmt->execute();
        foreach ($cat_stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $editing_course_categories[] = (int) $row['category_id'];
        }
    }
}

$selected_course = null;
$modules = [];
$lessons = [];
$editing_lesson = null;
if ($selected_course_id > 0) {
    $sc_stmt = $conn->prepare("SELECT * FROM courses WHERE id = ?");
    $sc_stmt->bind_param("i", $selected_course_id);
    $sc_stmt->execute();
    $selected_course = $sc_stmt->get_result()->fetch_assoc();
    if ($selected_course) {
        $mod_stmt = $conn->prepare("SELECT * FROM modules WHERE course_id = ? ORDER BY position, id");
        $mod_stmt->bind_param("i", $selected_course_id);
        $mod_stmt->execute();
        $modules = $mod_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $les_stmt = $conn->prepare(
            "SELECT l.*, m.title AS module_title
             FROM lessons l
             LEFT JOIN modules m ON m.id = l.module_id
             WHERE l.course_id = ?
             ORDER BY COALESCE(m.position, 999), l.position, l.id"
        );
        $les_stmt->bind_param("i", $selected_course_id);
        $les_stmt->execute();
        $lessons = $les_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        if ($edit_lesson_id > 0) {
            foreach ($lessons as $l) {
                if ((int) $l['id'] === $edit_lesson_id) {
                    $editing_lesson = $l;
                    break;
                }
            }
        }
    }
}

$flash = get_flash('admin');
render_header('Manage Courses', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Courses &amp; Lessons</h1>
    <p>Create courses, organize modules, add lessons, and assign categories.</p>
</div>

<?php render_admin_navigation('courses'); ?>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="section-heading">
        <h2>All courses</h2>
        <span class="badge"><?= $total_courses ?> total</span>
    </div>
    <form class="filter-bar admin-user-filter" method="get">
        <label class="sr-only" for="course-search">Search courses</label>
        <input id="course-search" type="search" name="q" value="<?= htmlspecialchars($course_query) ?>" placeholder="Search title or description">
        <label class="sr-only" for="course-status">Filter by status</label>
        <select id="course-status" name="status">
            <option value="">All statuses</option>
            <option value="published" <?= $course_status === 'published' ? 'selected' : '' ?>>Published</option>
            <option value="unpublished" <?= $course_status === 'unpublished' ? 'selected' : '' ?>>Unpublished</option>
        </select>
        <label class="sr-only" for="course-difficulty">Filter by difficulty</label>
        <select id="course-difficulty" name="difficulty">
            <option value="">All difficulty levels</option>
            <?php foreach (['Beginner', 'Intermediate', 'Advanced'] as $level): ?>
                <option value="<?= $level ?>" <?= $course_difficulty === $level ? 'selected' : '' ?>><?= $level ?></option>
            <?php endforeach; ?>
        </select>
        <button class="button button-primary" type="submit">Apply filters</button>
        <?php if ($course_query !== '' || $course_status !== '' || $course_difficulty !== ''): ?>
            <a class="button button-quiet" href="admin_courses.php">Clear</a>
        <?php endif; ?>
    </form>
    <?php if ($courses): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Status</th>
                        <th>Difficulty</th>
                        <th>Created</th>
                        <th>Modules</th>
                        <th>Lessons</th>
                        <th>Enrollments</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($courses as $course): ?>
                        <tr class="<?= (int) $course['id'] === $selected_course_id ? 'is-highlighted' : '' ?>">
                            <td>
                                <strong><?= htmlspecialchars($course['title']) ?></strong><br>
                                <small class="muted"><?= htmlspecialchars(mb_strimwidth($course['description'], 0, 80, '...')) ?></small>
                            </td>
                            <td>
                                <span class="badge <?= !empty($course['is_published']) ? 'badge-success' : 'badge-warn' ?>">
                                    <?= !empty($course['is_published']) ? 'Published' : 'Unpublished' ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($course['difficulty']) ?></td>
                            <td><?= htmlspecialchars(date('M j, Y', strtotime($course['created_at']))) ?></td>
                            <td><?= (int) $course['module_count'] ?></td>
                            <td><?= (int) $course['lesson_count'] ?></td>
                            <td><?= (int) $course['enrollment_count'] ?></td>
                            <td>
                                <div class="inline-actions">
                                    <a class="button button-primary button-sm" href="admin_courses.php?course_id=<?= (int) $course['id'] ?>">Lessons</a>
                                    <a class="button button-secondary button-sm" href="admin_courses.php?edit_course=<?= (int) $course['id'] ?>">Edit</a>
                                    <a class="button button-quiet button-sm" href="admin_quizzes.php?course_id=<?= (int) $course['id'] ?>">Quizzes</a>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="toggle_published">
                                        <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">
                                        <input type="hidden" name="is_published" value="<?= !empty($course['is_published']) ? '0' : '1' ?>">
                                        <button class="button button-quiet button-sm" type="submit">
                                            <?= !empty($course['is_published']) ? 'Unpublish' : 'Publish' ?>
                                        </button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('Delete this course and all its modules, lessons, and quizzes?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_course">
                                        <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">
                                        <button class="button button-danger button-sm" type="submit">Delete</button>
                                    </form>
                                </div>
                                <?php if ($course_total_pages > 1): ?>
                                    <nav class="pagination" aria-label="Course pages">
                                        <?php for ($p = 1; $p <= $course_total_pages; $p++): ?>
                                            <a class="<?= $p === $course_page ? 'is-active' : '' ?>" href="admin_courses.php?<?= htmlspecialchars(http_build_query(['q' => $course_query, 'status' => $course_status, 'difficulty' => $course_difficulty, 'page' => $p])) ?>"><?= $p ?></a>
                                        <?php endfor; ?>
                                    </nav>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state"><strong>No courses yet.</strong> Create your first course below.</div>
    <?php endif; ?>
</section>

<div class="dashboard-grid admin-form-grid">
    <section class="panel">
        <h2><?= $editing_course ? 'Edit course' : 'Add new course' ?></h2>
        <form class="admin-form" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="<?= $editing_course ? 'update_course' : 'create_course' ?>">
            <?php if ($editing_course): ?>
                <input type="hidden" name="course_id" value="<?= (int) $editing_course['id'] ?>">
            <?php endif; ?>
            <label>Course title
                <input type="text" name="title" value="<?= htmlspecialchars($editing_course['title'] ?? '') ?>" required>
            </label>
            <label>Description
                <textarea name="description" rows="4" required><?= htmlspecialchars($editing_course['description'] ?? '') ?></textarea>
            </label>
            <label>Difficulty
                <select name="difficulty">
                    <?php foreach (['Beginner', 'Intermediate', 'Advanced'] as $level): ?>
                        <option value="<?= $level ?>" <?= ($editing_course['difficulty'] ?? 'Beginner') === $level ? 'selected' : '' ?>><?= $level ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Status
                <select name="is_published">
                    <option value="1" <?= (int) ($editing_course['is_published'] ?? 1) === 1 ? 'selected' : '' ?>>Published</option>
                    <option value="0" <?= (int) ($editing_course['is_published'] ?? 1) === 0 ? 'selected' : '' ?>>Unpublished</option>
                </select>
            </label>
            <label>Thumbnail (JPG, PNG, or WebP; up to 2 MB)
                <input type="file" name="thumbnail" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
            </label>
            <?php if ($editing_course && !empty($editing_course['thumbnail'])): ?>
                <p class="muted"><small>Current thumbnail: <?= htmlspecialchars($editing_course['thumbnail']) ?></small></p>
            <?php endif; ?>
            <?php if ($categories): ?>
                <fieldset class="admin-fieldset">
                    <legend>Categories</legend>
                    <div class="checkbox-grid">
                        <?php foreach ($categories as $cat): ?>
                            <label class="checkbox-label">
                                <input type="checkbox" name="category_ids[]" value="<?= (int) $cat['id'] ?>" <?= in_array((int) $cat['id'], $editing_course_categories, true) ? 'checked' : '' ?>>
                                <?= htmlspecialchars($cat['name']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endif; ?>
            <div class="actions">
                <button class="button button-primary" type="submit"><?= $editing_course ? 'Save changes' : 'Create course' ?></button>
                <?php if ($editing_course): ?>
                    <a class="button button-quiet" href="admin_courses.php">Cancel</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Categories</h2>
        <p class="muted">Group courses so learners can filter the catalog.</p>
        <div class="tag-row" style="margin-bottom: 16px;">
            <?php foreach ($categories as $cat): ?>
                <span class="badge"><?= htmlspecialchars($cat['name']) ?></span>
            <?php endforeach; ?>
        </div>
        <form class="admin-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_category">
            <label>New category name
                <input type="text" name="name" placeholder="e.g. Data Science" required>
            </label>
            <button class="button button-secondary" type="submit">Add category</button>
        </form>
    </section>
</div>

<?php if ($selected_course): ?>
    <section class="panel">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Managing course</span>
                <h2><?= htmlspecialchars($selected_course['title']) ?></h2>
            </div>
            <a class="button button-quiet button-sm" href="course_detail.php?id=<?= (int) $selected_course['id'] ?>">Preview course</a>
        </div>

        <div class="dashboard-grid">
            <div>
                <h3>Modules</h3>
                <?php if ($modules): ?>
                    <div class="admin-list" style="margin-bottom: 16px;">
                        <?php foreach ($modules as $mod): ?>
                            <div class="admin-list-row">
                                <div><strong>#<?= (int) $mod['position'] ?> <?= htmlspecialchars($mod['title']) ?></strong></div>
                                <form method="post" onsubmit="return confirm('Delete this module?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_module">
                                    <input type="hidden" name="course_id" value="<?= (int) $selected_course['id'] ?>">
                                    <input type="hidden" name="module_id" value="<?= (int) $mod['id'] ?>">
                                    <button class="button button-danger button-sm" type="submit">Delete</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="muted">No modules yet. Lessons can still be added without a module.</p>
                <?php endif; ?>

                <form class="admin-form admin-subpanel" method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                    <input type="hidden" name="action" value="create_module">
                    <input type="hidden" name="course_id" value="<?= (int) $selected_course['id'] ?>">
                    <label>New module title
                        <input type="text" name="title" placeholder="e.g. Getting Started" required>
                    </label>
                    <label>Position
                        <input type="number" name="position" min="1" value="<?= count($modules) + 1 ?>">
                    </label>
                    <button class="button button-secondary" type="submit">Add module</button>
                </form>

                <h3 style="margin-top: 28px;">Lessons</h3>
                <?php if ($lessons): ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr><th>Pos</th><th>Title</th><th>Module</th><th>Actions</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($lessons as $lesson): ?>
                                    <tr>
                                        <td><?= (int) $lesson['position'] ?></td>
                                        <td><strong><?= htmlspecialchars($lesson['title']) ?></strong></td>
                                        <td><?= htmlspecialchars($lesson['module_title'] ?: 'General') ?></td>
                                        <td>
                                            <div class="inline-actions">
                                                <a class="button button-secondary button-sm" href="admin_courses.php?course_id=<?= (int) $selected_course['id'] ?>&amp;edit_lesson=<?= (int) $lesson['id'] ?>">Edit</a>
                                                <form method="post" onsubmit="return confirm('Delete this lesson?');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="delete_lesson">
                                                    <input type="hidden" name="course_id" value="<?= (int) $selected_course['id'] ?>">
                                                    <input type="hidden" name="lesson_id" value="<?= (int) $lesson['id'] ?>">
                                                    <button class="button button-danger button-sm" type="submit">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state"><strong>No lessons yet.</strong> Add the first lesson using the form.</div>
                <?php endif; ?>
            </div>

            <div class="admin-subpanel">
                <h3><?= $editing_lesson ? 'Edit lesson' : 'Add lesson' ?></h3>
                <form class="admin-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                    <input type="hidden" name="action" value="<?= $editing_lesson ? 'update_lesson' : 'create_lesson' ?>">
                    <input type="hidden" name="course_id" value="<?= (int) $selected_course['id'] ?>">
                    <?php if ($editing_lesson): ?>
                        <input type="hidden" name="lesson_id" value="<?= (int) $editing_lesson['id'] ?>">
                    <?php endif; ?>
                    <label>Module
                        <select name="module_id">
                            <option value="0">General (no module)</option>
                            <?php foreach ($modules as $mod): ?>
                                <option value="<?= (int) $mod['id'] ?>" <?= (int) ($editing_lesson['module_id'] ?? 0) === (int) $mod['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($mod['title']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Lesson title
                        <input type="text" name="title" value="<?= htmlspecialchars($editing_lesson['title'] ?? '') ?>" required>
                    </label>
                    <label>Position
                        <input type="number" name="position" min="1" value="<?= (int) ($editing_lesson['position'] ?? (count($lessons) + 1)) ?>">
                    </label>
                    <label>Lesson notes / content
                        <textarea name="content" rows="5" required><?= htmlspecialchars($editing_lesson['content'] ?? '') ?></textarea>
                    </label>
                    <label>Video embed URL
                        <input type="text" name="video_url" value="<?= htmlspecialchars($editing_lesson['video_url'] ?? '') ?>" placeholder="https://www.youtube.com/embed/...">
                    </label>
                    <label>Notes file path (optional)
                        <input type="text" name="file_path" value="<?= htmlspecialchars($editing_lesson['file_path'] ?? '') ?>" placeholder="notes/guide.pdf">
                    </label>
                    <div class="actions">
                        <button class="button button-primary" type="submit"><?= $editing_lesson ? 'Save lesson' : 'Add lesson' ?></button>
                        <?php if ($editing_lesson): ?>
                            <a class="button button-quiet" href="admin_courses.php?course_id=<?= (int) $selected_course['id'] ?>">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
