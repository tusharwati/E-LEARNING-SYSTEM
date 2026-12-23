<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_enrollments.php');

function bind_admin_enrollment_params($stmt, $types, &$params)
{
    $bind = [$types];
    foreach ($params as $key => &$value) {
        $bind[] =& $value;
    }
    call_user_func_array([$stmt, 'bind_param'], $bind);
}

$per_page = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$query = trim((string) ($_GET['q'] ?? ''));
$course_filter = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT) ?: 0;
$view_enrollment_id = filter_input(INPUT_GET, 'view_enrollment', FILTER_VALIDATE_INT) ?: 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $enrollment_id = (int) ($_POST['enrollment_id'] ?? 0);

    if ($action === 'delete_enrollment' && $enrollment_id > 0) {
        $stmt = $conn->prepare("DELETE FROM course_enrollments WHERE id = ?");
        $stmt->bind_param("i", $enrollment_id);
        $stmt->execute();
        set_flash('admin', 'Enrollment removed.');
        header('Location: admin_enrollments.php');
        exit;
    }

    set_flash('admin', 'Unknown enrollment action.', 'error');
    header('Location: admin_enrollments.php');
    exit;
}

$courses = $conn->query("SELECT id, title FROM courses ORDER BY title")->fetch_all(MYSQLI_ASSOC);

$filters = [];
$types = '';
$params = [];
if ($query !== '') {
    $filters[] = "(u.name LIKE ? OR u.email LIKE ?)";
    $types .= 'ss';
    $params[] = '%' . $query . '%';
    $params[] = '%' . $query . '%';
}
if ($course_filter > 0) {
    $filters[] = "e.course_id = ?";
    $types .= 'i';
    $params[] = $course_filter;
}
$where = $filters ? ' WHERE ' . implode(' AND ', $filters) : '';

$count_stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM course_enrollments e
     JOIN users u ON u.id = e.user_id
     JOIN courses c ON c.id = e.course_id" . $where
);
if ($params) {
    bind_admin_enrollment_params($count_stmt, $types, $params);
}
$count_stmt->execute();
$total_enrollments = (int) $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, (int) ceil($total_enrollments / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$sql =
    "SELECT e.id, e.enrolled_at, u.id AS user_id, u.name, u.email,
            c.id AS course_id, c.title AS course_title
     FROM course_enrollments e
     JOIN users u ON u.id = e.user_id
     JOIN courses c ON c.id = e.course_id" . $where . "
     ORDER BY e.enrolled_at DESC, e.id DESC
     LIMIT ? OFFSET ?";
$list_params = $params;
$list_types = $types . 'ii';
$list_params[] = $per_page;
$list_params[] = $offset;
$list_stmt = $conn->prepare($sql);
bind_admin_enrollment_params($list_stmt, $list_types, $list_params);
$list_stmt->execute();
$enrollments = $list_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$view_enrollment = null;
if ($view_enrollment_id > 0) {
    $view_stmt = $conn->prepare(
        "SELECT e.id, e.enrolled_at, u.id AS user_id, u.name, u.email,
                c.id AS course_id, c.title AS course_title,
                (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS total_lessons,
                (SELECT COUNT(*) FROM lesson_progress lp
                 JOIN lessons l ON l.id = lp.lesson_id
                 WHERE lp.user_id = u.id AND l.course_id = c.id) AS completed_lessons,
                (SELECT COUNT(*) FROM quiz_attempts qa
                 WHERE qa.user_id = u.id AND qa.course_id = c.id) AS quiz_attempt_count
         FROM course_enrollments e
         JOIN users u ON u.id = e.user_id
         JOIN courses c ON c.id = e.course_id
         WHERE e.id = ?
         LIMIT 1"
    );
    $view_stmt->bind_param("i", $view_enrollment_id);
    $view_stmt->execute();
    $view_enrollment = $view_stmt->get_result()->fetch_assoc();
}

$flash = get_flash('admin');
render_header('Manage Enrollments', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Enrollment Management</h1>
    <p>Review learner-course enrollments, dates, and participation details.</p>
</div>

<?php render_admin_navigation('enrollments'); ?>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="section-heading">
        <h2>All enrollments</h2>
        <span class="badge"><?= $total_enrollments ?> total</span>
    </div>
    <form class="filter-bar admin-user-filter" method="get">
        <label class="sr-only" for="enrollment-search">Search learners</label>
        <input id="enrollment-search" type="search" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="Search learner name or email">
        <label class="sr-only" for="enrollment-course">Filter by course</label>
        <select id="enrollment-course" name="course_id">
            <option value="">All courses</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= (int) $course['id'] ?>" <?= $course_filter === (int) $course['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($course['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="button button-primary" type="submit">Apply filters</button>
        <?php if ($query !== '' || $course_filter > 0): ?>
            <a class="button button-quiet" href="admin_enrollments.php">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Learner</th>
                    <th>Course</th>
                    <th>Enrolled</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($enrollments as $enrollment): ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($enrollment['name'] ?: 'Learner') ?></strong><br>
                            <small class="muted"><?= htmlspecialchars($enrollment['email']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($enrollment['course_title']) ?></td>
                        <td><?= htmlspecialchars(date('M j, Y', strtotime($enrollment['enrolled_at']))) ?></td>
                        <td>
                            <div class="inline-actions">
                                <a class="button button-quiet button-sm" href="admin_enrollments.php?view_enrollment=<?= (int) $enrollment['id'] ?>">View</a>
                                <form method="post" onsubmit="return confirm('Remove this learner enrollment?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_enrollment">
                                    <input type="hidden" name="enrollment_id" value="<?= (int) $enrollment['id'] ?>">
                                    <button class="button button-danger button-sm" type="submit">Remove</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$enrollments): ?>
                    <tr><td colspan="4"><div class="empty-state"><strong>No enrollments found.</strong> Change the search or filters.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
        <nav class="pagination" aria-label="Enrollment pages">
            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <a class="<?= $p === $page ? 'is-active' : '' ?>" href="admin_enrollments.php?<?= htmlspecialchars(http_build_query(['q' => $query, 'course_id' => $course_filter, 'page' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>

<?php if ($view_enrollment): ?>
    <section class="panel">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Enrollment details</span>
                <h2><?= htmlspecialchars($view_enrollment['name'] ?: 'Learner') ?> — <?= htmlspecialchars($view_enrollment['course_title']) ?></h2>
            </div>
            <a class="button button-quiet button-sm" href="admin_enrollments.php">Close details</a>
        </div>
        <p><strong>Email:</strong> <?= htmlspecialchars($view_enrollment['email']) ?></p>
        <p><strong>Enrolled:</strong> <?= htmlspecialchars(date('M j, Y', strtotime($view_enrollment['enrolled_at']))) ?></p>
        <div class="stats-grid admin-stats-grid">
            <div class="stat-card"><span class="stat-label">Total lessons</span><span class="stat-value"><?= (int) $view_enrollment['total_lessons'] ?></span></div>
            <div class="stat-card"><span class="stat-label">Completed lessons</span><span class="stat-value"><?= (int) $view_enrollment['completed_lessons'] ?></span></div>
            <div class="stat-card"><span class="stat-label">Quiz attempts</span><span class="stat-value"><?= (int) $view_enrollment['quiz_attempt_count'] ?></span></div>
        </div>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
