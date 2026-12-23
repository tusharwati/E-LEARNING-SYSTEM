<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_progress.php');

function bind_admin_progress_params($stmt, $types, &$params)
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
$view_enrollment_id = filter_input(INPUT_GET, 'view_progress', FILTER_VALIDATE_INT) ?: 0;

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
    bind_admin_progress_params($count_stmt, $types, $params);
}
$count_stmt->execute();
$total_progress_rows = (int) $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, (int) ceil($total_progress_rows / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$progress_sql =
    "SELECT e.id AS enrollment_id, e.user_id, e.course_id,
            u.name, u.email, c.title AS course_title,
            (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS total_lessons,
            (SELECT COUNT(*) FROM lesson_progress lp
             JOIN lessons l ON l.id = lp.lesson_id
             WHERE lp.user_id = u.id AND l.course_id = c.id) AS completed_lessons,
            (SELECT COUNT(*) FROM quiz_attempts qa
             WHERE qa.user_id = u.id AND qa.course_id = c.id) AS quiz_attempt_count,
            (SELECT qa.score FROM quiz_attempts qa
             WHERE qa.user_id = u.id AND qa.course_id = c.id
             ORDER BY qa.submitted_at DESC LIMIT 1) AS latest_score,
            (SELECT qa.passed FROM quiz_attempts qa
             WHERE qa.user_id = u.id AND qa.course_id = c.id
             ORDER BY qa.submitted_at DESC LIMIT 1) AS latest_passed,
            (SELECT MAX(lp.completed_at) FROM lesson_progress lp
             JOIN lessons l ON l.id = lp.lesson_id
             WHERE lp.user_id = u.id AND l.course_id = c.id) AS last_lesson_activity,
            (SELECT MAX(qa.submitted_at) FROM quiz_attempts qa
             WHERE qa.user_id = u.id AND qa.course_id = c.id) AS last_quiz_activity
     FROM course_enrollments e
     JOIN users u ON u.id = e.user_id
     JOIN courses c ON c.id = e.course_id" . $where . "
     ORDER BY e.enrolled_at DESC, e.id DESC
     LIMIT ? OFFSET ?";
$progress_params = $params;
$progress_types = $types . 'ii';
$progress_params[] = $per_page;
$progress_params[] = $offset;
$progress_stmt = $conn->prepare($progress_sql);
bind_admin_progress_params($progress_stmt, $progress_types, $progress_params);
$progress_stmt->execute();
$progress_rows = $progress_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$view_progress = null;
$view_attempts = [];
if ($view_enrollment_id > 0) {
    $view_stmt = $conn->prepare(
        "SELECT e.id AS enrollment_id, e.user_id, e.course_id,
                u.name, u.email, c.title AS course_title,
                (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS total_lessons,
                (SELECT COUNT(*) FROM lesson_progress lp
                 JOIN lessons l ON l.id = lp.lesson_id
                 WHERE lp.user_id = u.id AND l.course_id = c.id) AS completed_lessons
         FROM course_enrollments e
         JOIN users u ON u.id = e.user_id
         JOIN courses c ON c.id = e.course_id
         WHERE e.id = ?
         LIMIT 1"
    );
    $view_stmt->bind_param("i", $view_enrollment_id);
    $view_stmt->execute();
    $view_progress = $view_stmt->get_result()->fetch_assoc();

    if ($view_progress) {
        $attempt_stmt = $conn->prepare(
            "SELECT score, total_questions, passed, submitted_at
             FROM quiz_attempts
             WHERE user_id = ? AND course_id = ?
             ORDER BY submitted_at DESC
             LIMIT 20"
        );
        $attempt_stmt->bind_param("ii", $view_progress['user_id'], $view_progress['course_id']);
        $attempt_stmt->execute();
        $view_attempts = $attempt_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

render_header('Learner Progress', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Learner Progress</h1>
    <p>Monitor course completion, quiz attempts, latest scores, and recent learning activity.</p>
</div>

<?php render_admin_navigation('progress'); ?>

<section class="panel">
    <div class="section-heading">
        <h2>Enrollment progress</h2>
        <span class="badge"><?= $total_progress_rows ?> total</span>
    </div>
    <form class="filter-bar admin-user-filter" method="get">
        <label class="sr-only" for="progress-search">Search learners</label>
        <input id="progress-search" type="search" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="Search learner name or email">
        <label class="sr-only" for="progress-course">Filter by course</label>
        <select id="progress-course" name="course_id">
            <option value="">All courses</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= (int) $course['id'] ?>" <?= $course_filter === (int) $course['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($course['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="button button-primary" type="submit">Apply filters</button>
        <?php if ($query !== '' || $course_filter > 0): ?>
            <a class="button button-quiet" href="admin_progress.php">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Learner</th>
                    <th>Course</th>
                    <th>Lessons</th>
                    <th>Progress</th>
                    <th>Quiz attempts</th>
                    <th>Latest score</th>
                    <th>Last activity</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($progress_rows as $progress): ?>
                    <?php
                    $total = (int) $progress['total_lessons'];
                    $completed = (int) $progress['completed_lessons'];
                    $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
                    $last_activity = '';
                    if (!empty($progress['last_lesson_activity'])) {
                        $last_activity = $progress['last_lesson_activity'];
                    }
                    if (
                        !empty($progress['last_quiz_activity'])
                        && ($last_activity === '' || strtotime($progress['last_quiz_activity']) > strtotime($last_activity))
                    ) {
                        $last_activity = $progress['last_quiz_activity'];
                    }
                    ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($progress['name'] ?: 'Learner') ?></strong><br><small class="muted"><?= htmlspecialchars($progress['email']) ?></small></td>
                        <td><?= htmlspecialchars($progress['course_title']) ?></td>
                        <td><?= $completed ?> / <?= $total ?></td>
                        <td>
                            <div class="progress-track" aria-label="Course progress">
                                <div class="progress-value" style="width: <?= $percent ?>%;"></div>
                            </div>
                            <small class="muted"><?= $percent ?>%</small>
                        </td>
                        <td><?= (int) $progress['quiz_attempt_count'] ?></td>
                        <td>
                            <?php if ($progress['latest_score'] !== null): ?>
                                <?= (int) $progress['latest_score'] ?> marks
                                <span class="badge <?= !empty($progress['latest_passed']) ? 'badge-success' : 'badge-warn' ?>">
                                    <?= !empty($progress['latest_passed']) ? 'Passed' : 'Not passed' ?>
                                </span>
                            <?php else: ?>
                                <span class="muted">No attempts</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $last_activity !== '' ? htmlspecialchars(date('M j, Y', strtotime($last_activity))) : '<span class="muted">No activity</span>' ?></td>
                        <td><a class="button button-quiet button-sm" href="admin_progress.php?view_progress=<?= (int) $progress['enrollment_id'] ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$progress_rows): ?>
                    <tr><td colspan="8"><div class="empty-state"><strong>No progress records found.</strong> Change the search or filters.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
        <nav class="pagination" aria-label="Progress pages">
            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <a class="<?= $p === $page ? 'is-active' : '' ?>" href="admin_progress.php?<?= htmlspecialchars(http_build_query(['q' => $query, 'course_id' => $course_filter, 'page' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>

<?php if ($view_progress): ?>
    <?php
    $total = (int) $view_progress['total_lessons'];
    $completed = (int) $view_progress['completed_lessons'];
    $percent = $total > 0 ? (int) round(($completed / $total) * 100) : 0;
    ?>
    <section class="panel">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Learner progress details</span>
                <h2><?= htmlspecialchars($view_progress['name'] ?: 'Learner') ?> — <?= htmlspecialchars($view_progress['course_title']) ?></h2>
            </div>
            <a class="button button-quiet button-sm" href="admin_progress.php">Close details</a>
        </div>
        <p><strong>Email:</strong> <?= htmlspecialchars($view_progress['email']) ?></p>
        <div class="stats-grid admin-stats-grid">
            <div class="stat-card"><span class="stat-label">Completed lessons</span><span class="stat-value"><?= $completed ?> / <?= $total ?></span></div>
            <div class="stat-card"><span class="stat-label">Completion</span><span class="stat-value"><?= $percent ?>%</span></div>
            <div class="stat-card"><span class="stat-label">Quiz attempts</span><span class="stat-value"><?= count($view_attempts) ?></span></div>
        </div>
        <?php if ($view_attempts): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Score</th><th>Result</th><th>Submitted</th></tr></thead>
                    <tbody>
                        <?php foreach ($view_attempts as $attempt): ?>
                            <tr>
                                <td><?= (int) $attempt['score'] ?> marks</td>
                                <td><span class="badge <?= !empty($attempt['passed']) ? 'badge-success' : 'badge-warn' ?>"><?= !empty($attempt['passed']) ? 'Passed' : 'Not passed' ?></span></td>
                                <td><?= htmlspecialchars(date('M j, Y', strtotime($attempt['submitted_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No quiz attempts.</strong></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
