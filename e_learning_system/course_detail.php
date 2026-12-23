<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
include __DIR__ . '/certificates.php';
$course_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$course_id || $course_id < 1) { http_response_code(400); exit('Invalid course.'); }
$course_sql = is_admin()
    ? "SELECT * FROM courses WHERE id = ?"
    : "SELECT * FROM courses WHERE id = ? AND is_published = 1";
$stmt = $conn->prepare($course_sql);
$stmt->bind_param("i", $course_id);
$stmt->execute();
$course = $stmt->get_result()->fetch_assoc();
if (!$course) { http_response_code(404); exit('Course not found.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'submit_feedback') {
        require_login(
            'course_detail.php?id=' . $course_id,
            'login.php',
            $conn
        );
        if (is_admin()) {
            http_response_code(403);
            exit('Administrator accounts cannot submit learner feedback.');
        }

        $rating = (int) ($_POST['rating'] ?? 0);
        $feedback = trim((string) ($_POST['feedback'] ?? ''));
        if ($rating < 1 || $rating > 5 || $feedback === '' || strlen($feedback) > 2000) {
            set_flash('course_feedback', 'Choose a rating from 1 to 5 and enter feedback up to 2000 characters.', 'error');
            header('Location: course_detail.php?id=' . $course_id);
            exit;
        }

        require_course_enrollment(
            $conn,
            $course_id,
            'course_detail.php?id=' . $course_id
        );
        $stmt = $conn->prepare(
            "INSERT INTO course_feedback (course_id, user_id, rating, feedback)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), feedback = VALUES(feedback)"
        );
        $stmt->bind_param("iiis", $course_id, $_SESSION['user_id'], $rating, $feedback);
        $stmt->execute();
        set_flash('course_feedback', 'Course feedback saved.');
        header('Location: course_detail.php?id=' . $course_id);
        exit;
    }
}

$category_stmt = $conn->prepare("SELECT categories.name FROM categories JOIN course_categories ON course_categories.category_id = categories.id WHERE course_categories.course_id = ? ORDER BY categories.name");
$category_stmt->bind_param("i", $course_id);
$category_stmt->execute();
$categories = $category_stmt->get_result();
$lesson_stmt = $conn->prepare("SELECT lessons.id, lessons.title, modules.title AS module_title FROM lessons LEFT JOIN modules ON modules.id = lessons.module_id WHERE lessons.course_id = ? ORDER BY modules.position, lessons.position, lessons.id");
$lesson_stmt->bind_param("i", $course_id);
$lesson_stmt->execute();
$lessons = $lesson_stmt->get_result();
$first_stmt = $conn->prepare("SELECT id FROM lessons WHERE course_id = ? ORDER BY position, id LIMIT 1");
$first_stmt->bind_param("i", $course_id);
$first_stmt->execute();
$first_row = $first_stmt->get_result()->fetch_assoc();
$first_lesson_id = $first_row ? (int) $first_row['id'] : null;
$enrolled = false;
$course_certificate = null;
$existing_feedback = null;
if (isset($_SESSION['user_id'])) {
    $enroll_stmt = $conn->prepare("SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?");
    $enroll_stmt->bind_param("ii", $_SESSION['user_id'], $course_id);
    $enroll_stmt->execute();
    $enrolled = $enroll_stmt->get_result()->num_rows > 0;
    $course_certificate = issue_certificate_if_eligible($conn, (int) $_SESSION['user_id'], $course_id);
    if (!is_admin()) {
        $feedback_stmt = $conn->prepare(
            "SELECT rating, feedback FROM course_feedback
             WHERE course_id = ? AND user_id = ? LIMIT 1"
        );
        $feedback_stmt->bind_param("ii", $course_id, $_SESSION['user_id']);
        $feedback_stmt->execute();
        $existing_feedback = $feedback_stmt->get_result()->fetch_assoc();
    }
}
$feedback_flash = get_flash('course_feedback');
render_header($course['title'], isset($_SESSION['user_id']) ? 'courses' : '');
?>
<div class="course-hero panel">
    <div>
        <div class="tag-row"><?php while ($category = $categories->fetch_assoc()): ?><span class="badge"><?= htmlspecialchars($category['name']) ?></span><?php endwhile; ?></div>
        <h1><?= htmlspecialchars($course['title']) ?></h1>
        <p class="lead"><?= htmlspecialchars($course['description']) ?></p>
        <?php if ($course_certificate): ?><p class="success-text">Course completed! Your certificate is ready.</p><?php elseif ($enrolled): ?><p class="success-text">You are enrolled in this course.</p><?php endif; ?>
        <div class="actions">
            <?php if ($first_lesson_id !== null): ?>
                <?php if ($enrolled): ?>
                    <a class="button button-primary" href="lesson.php?id=<?= (int) $first_lesson_id ?>">Start learning</a>
                <?php elseif (!isset($_SESSION['user_id'])): ?>
                    <a class="button button-primary" href="#" data-auth-open data-return-to="course_detail.php?id=<?= $course_id ?>">Start learning</a>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($course_certificate): ?><a class="button button-secondary" href="certificate.php?id=<?= (int) $course_certificate['id'] ?>">View certificate</a><?php endif; ?>
            <?php if (is_admin()): ?>
                <a class="button button-secondary" href="admin_courses.php?course_id=<?= $course_id ?>">Manage course</a>
            <?php elseif (isset($_SESSION['user_id']) && !$enrolled): ?>
                <form action="enroll.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                    <input type="hidden" name="course_id" value="<?= $course_id ?>">
                    <button class="button button-secondary" type="submit">Enroll in course</button>
                </form>
            <?php elseif (!isset($_SESSION['user_id'])): ?>
                <a class="button button-secondary" href="#" data-auth-open data-return-to="course_detail.php?id=<?= $course_id ?>">Enroll in course</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="course-hero-art"><span><?= strtoupper(substr($course['title'], 0, 1)) ?></span><small>Structured course</small></div>
</div>
<section class="panel lesson-outline">
    <div class="section-heading"><div><span class="eyebrow">Course outline</span><h2>Lessons and modules</h2></div><span class="muted">Preview the curriculum</span></div>
    <?php $current_module = null; while ($lesson = $lessons->fetch_assoc()):
        if ($current_module !== $lesson['module_title']):
            $current_module = $lesson['module_title']; ?><h3 class="module-heading"><?= htmlspecialchars($current_module ?: 'Lessons') ?></h3><?php
        endif;
        if ($enrolled): ?>
            <a class="lesson-row" href="lesson.php?id=<?= (int) $lesson['id'] ?>">
        <?php elseif (!isset($_SESSION['user_id'])): ?>
            <a class="lesson-row" href="#" data-auth-open data-return-to="course_detail.php?id=<?= $course_id ?>">
        <?php else: ?>
            <a class="lesson-row" href="course_detail.php?id=<?= $course_id ?>">
        <?php endif; ?>
            <span class="lesson-number"><?= (int) $lesson['id'] ?></span>
            <span><?= htmlspecialchars($lesson['title']) ?></span>
            <span class="lesson-arrow">-&gt;</span>
        </a>
    <?php endwhile; ?>
</section>
<?php if ($enrolled && !is_admin()): ?>
    <section class="panel">
        <h2>Course feedback</h2>
        <?php if ($feedback_flash): ?>
            <div class="<?= $feedback_flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
                <?= htmlspecialchars($feedback_flash['message']) ?>
            </div>
        <?php endif; ?>
        <form class="admin-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="submit_feedback">
            <label>Rating
                <select name="rating" required>
                    <?php for ($rating = 1; $rating <= 5; $rating++): ?>
                        <option value="<?= $rating ?>" <?= (int) ($existing_feedback['rating'] ?? 0) === $rating ? 'selected' : '' ?>>
                            <?= $rating ?> / 5
                        </option>
                    <?php endfor; ?>
                </select>
            </label>
            <label>Your feedback
                <textarea name="feedback" rows="4" maxlength="2000" required><?= htmlspecialchars($existing_feedback['feedback'] ?? '') ?></textarea>
            </label>
            <button class="button button-primary" type="submit">Save feedback</button>
        </form>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
