<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_feedback.php');

function bind_admin_feedback_params($stmt, $types, &$params)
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
$rating_filter = (int) ($_GET['rating'] ?? 0);
$view_feedback_id = filter_input(INPUT_GET, 'view_feedback', FILTER_VALIDATE_INT) ?: 0;

if ($rating_filter < 1 || $rating_filter > 5) {
    $rating_filter = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $feedback_id = (int) ($_POST['feedback_id'] ?? 0);
    if ($action === 'delete_feedback' && $feedback_id > 0) {
        $stmt = $conn->prepare("DELETE FROM course_feedback WHERE id = ?");
        $stmt->bind_param("i", $feedback_id);
        $stmt->execute();
        set_flash('admin', 'Feedback removed.');
        header('Location: admin_feedback.php');
        exit;
    }
    set_flash('admin', 'Unknown feedback action.', 'error');
    header('Location: admin_feedback.php');
    exit;
}

$courses = $conn->query("SELECT id, title FROM courses ORDER BY title")->fetch_all(MYSQLI_ASSOC);

$filters = [];
$types = '';
$params = [];
if ($query !== '') {
    $filters[] = "(u.name LIKE ? OR u.email LIKE ? OR f.feedback LIKE ?)";
    $types .= 'sss';
    $params[] = '%' . $query . '%';
    $params[] = '%' . $query . '%';
    $params[] = '%' . $query . '%';
}
if ($course_filter > 0) {
    $filters[] = "f.course_id = ?";
    $types .= 'i';
    $params[] = $course_filter;
}
if ($rating_filter > 0) {
    $filters[] = "f.rating = ?";
    $types .= 'i';
    $params[] = $rating_filter;
}
$where = $filters ? ' WHERE ' . implode(' AND ', $filters) : '';

$count_stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM course_feedback f
     JOIN users u ON u.id = f.user_id
     JOIN courses c ON c.id = f.course_id" . $where
);
if ($params) {
    bind_admin_feedback_params($count_stmt, $types, $params);
}
$count_stmt->execute();
$total_feedback = (int) $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, (int) ceil($total_feedback / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$sql =
    "SELECT f.id, f.rating, f.feedback, f.created_at, f.updated_at,
            u.name, u.email, c.title AS course_title
     FROM course_feedback f
     JOIN users u ON u.id = f.user_id
     JOIN courses c ON c.id = f.course_id" . $where . "
     ORDER BY f.updated_at DESC, f.id DESC
     LIMIT ? OFFSET ?";
$list_params = $params;
$list_types = $types . 'ii';
$list_params[] = $per_page;
$list_params[] = $offset;
$list_stmt = $conn->prepare($sql);
bind_admin_feedback_params($list_stmt, $list_types, $list_params);
$list_stmt->execute();
$feedback_rows = $list_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$view_feedback = null;
if ($view_feedback_id > 0) {
    $view_stmt = $conn->prepare(
        "SELECT f.id, f.rating, f.feedback, f.created_at, f.updated_at,
                u.name, u.email, c.title AS course_title
         FROM course_feedback f
         JOIN users u ON u.id = f.user_id
         JOIN courses c ON c.id = f.course_id
         WHERE f.id = ?
         LIMIT 1"
    );
    $view_stmt->bind_param("i", $view_feedback_id);
    $view_stmt->execute();
    $view_feedback = $view_stmt->get_result()->fetch_assoc();
}

$flash = get_flash('admin');
render_header('Manage Feedback', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Course Feedback</h1>
    <p>Review learner ratings and feedback, filter by course or score, and remove inappropriate entries.</p>
</div>

<?php render_admin_navigation('feedback'); ?>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="section-heading">
        <h2>Learner feedback</h2>
        <span class="badge"><?= $total_feedback ?> total</span>
    </div>
    <form class="filter-bar admin-user-filter" method="get">
        <label class="sr-only" for="feedback-search">Search feedback</label>
        <input id="feedback-search" type="search" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="Search learner or feedback">
        <label class="sr-only" for="feedback-course">Filter by course</label>
        <select id="feedback-course" name="course_id">
            <option value="">All courses</option>
            <?php foreach ($courses as $course): ?>
                <option value="<?= (int) $course['id'] ?>" <?= $course_filter === (int) $course['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($course['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <label class="sr-only" for="feedback-rating">Filter by rating</label>
        <select id="feedback-rating" name="rating">
            <option value="">All ratings</option>
            <?php for ($rating = 1; $rating <= 5; $rating++): ?>
                <option value="<?= $rating ?>" <?= $rating_filter === $rating ? 'selected' : '' ?>><?= $rating ?> / 5</option>
            <?php endfor; ?>
        </select>
        <button class="button button-primary" type="submit">Apply filters</button>
        <?php if ($query !== '' || $course_filter > 0 || $rating_filter > 0): ?>
            <a class="button button-quiet" href="admin_feedback.php">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Learner</th>
                    <th>Course</th>
                    <th>Rating</th>
                    <th>Feedback</th>
                    <th>Updated</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($feedback_rows as $feedback): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($feedback['name'] ?: 'Learner') ?></strong><br><small class="muted"><?= htmlspecialchars($feedback['email']) ?></small></td>
                        <td><?= htmlspecialchars($feedback['course_title']) ?></td>
                        <td><span class="badge"><?= (int) $feedback['rating'] ?> / 5</span></td>
                        <td><?= htmlspecialchars(mb_strimwidth($feedback['feedback'], 0, 90, '...')) ?></td>
                        <td><?= htmlspecialchars(date('M j, Y', strtotime($feedback['updated_at']))) ?></td>
                        <td>
                            <div class="inline-actions">
                                <a class="button button-quiet button-sm" href="admin_feedback.php?view_feedback=<?= (int) $feedback['id'] ?>">View</a>
                                <form method="post" onsubmit="return confirm('Remove this feedback?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_feedback">
                                    <input type="hidden" name="feedback_id" value="<?= (int) $feedback['id'] ?>">
                                    <button class="button button-danger button-sm" type="submit">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$feedback_rows): ?>
                    <tr><td colspan="6"><div class="empty-state"><strong>No feedback found.</strong> Change the search or filters.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
        <nav class="pagination" aria-label="Feedback pages">
            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <a class="<?= $p === $page ? 'is-active' : '' ?>" href="admin_feedback.php?<?= htmlspecialchars(http_build_query(['q' => $query, 'course_id' => $course_filter, 'rating' => $rating_filter, 'page' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>

<?php if ($view_feedback): ?>
    <section class="panel">
        <div class="section-heading">
            <div>
                <span class="eyebrow">Feedback details</span>
                <h2><?= htmlspecialchars($view_feedback['course_title']) ?></h2>
            </div>
            <a class="button button-quiet button-sm" href="admin_feedback.php">Close details</a>
        </div>
        <p><strong>Learner:</strong> <?= htmlspecialchars($view_feedback['name'] ?: 'Learner') ?> (<?= htmlspecialchars($view_feedback['email']) ?>)</p>
        <p><strong>Rating:</strong> <?= (int) $view_feedback['rating'] ?> / 5</p>
        <p><strong>Submitted:</strong> <?= htmlspecialchars(date('M j, Y', strtotime($view_feedback['created_at']))) ?></p>
        <p><strong>Updated:</strong> <?= htmlspecialchars(date('M j, Y', strtotime($view_feedback['updated_at']))) ?></p>
        <div class="empty-state"><?= nl2br(htmlspecialchars($view_feedback['feedback'])) ?></div>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
