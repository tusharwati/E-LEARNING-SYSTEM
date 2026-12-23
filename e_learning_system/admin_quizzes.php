<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_quizzes.php');

$courses = $conn->query("SELECT id, title FROM courses ORDER BY title")->fetch_all(MYSQLI_ASSOC);
$selected_course_id = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT) ?: (isset($courses[0]) ? (int) $courses[0]['id'] : 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $course_id = (int) ($_POST['course_id'] ?? 0);

    if ($action === 'create_question') {
        $question = trim((string) ($_POST['question'] ?? ''));
        $topic = trim((string) ($_POST['topic'] ?? ''));
        $explanation = trim((string) ($_POST['explanation'] ?? ''));
        $options_raw = (array) ($_POST['options'] ?? []);
        $correct_index = (int) ($_POST['correct_option'] ?? 0);

        $options = [];
        foreach ($options_raw as $idx => $text) {
            $clean = trim((string) $text);
            if ($clean !== '') {
                $options[(int) $idx] = $clean;
            }
        }

        if ($course_id <= 0 || $question === '' || count($options) < 2 || !isset($options[$correct_index])) {
            set_flash('admin', 'Provide a question, at least 2 options, and mark a non-empty correct option.', 'error');
            header('Location: admin_quizzes.php?course_id=' . $course_id);
            exit;
        }

        $pos_stmt = $conn->prepare("SELECT COALESCE(MAX(position), 0) + 1 AS next_pos FROM quiz_questions WHERE course_id = ?");
        $pos_stmt->bind_param("i", $course_id);
        $pos_stmt->execute();
        $next_pos = (int) $pos_stmt->get_result()->fetch_assoc()['next_pos'];

        $conn->begin_transaction();
        try {
            $q_stmt = $conn->prepare(
                "INSERT INTO quiz_questions (course_id, question, explanation, topic, position)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $topic_val = $topic !== '' ? $topic : null;
            $exp_val = $explanation !== '' ? $explanation : null;
            $q_stmt->bind_param("isssi", $course_id, $question, $exp_val, $topic_val, $next_pos);
            $q_stmt->execute();
            $question_id = (int) $conn->insert_id;

            $opt_stmt = $conn->prepare(
                "INSERT INTO quiz_options (question_id, option_text, is_correct, position)
                 VALUES (?, ?, ?, ?)"
            );
            $position = 1;
            foreach ($options as $idx => $opt_text) {
                $is_correct = ($idx === $correct_index) ? 1 : 0;
                $opt_stmt->bind_param("isii", $question_id, $opt_text, $is_correct, $position);
                $opt_stmt->execute();
                $position++;
            }

            $conn->commit();
            set_flash('admin', 'Quiz question added.');
        } catch (Throwable $e) {
            $conn->rollback();
            set_flash('admin', 'Could not save quiz question.', 'error');
        }
        header('Location: admin_quizzes.php?course_id=' . $course_id);
        exit;
    }

    if ($action === 'delete_question') {
        $question_id = (int) ($_POST['question_id'] ?? 0);
        if ($question_id > 0) {
            $stmt = $conn->prepare("DELETE FROM quiz_questions WHERE id = ? AND course_id = ?");
            $stmt->bind_param("ii", $question_id, $course_id);
            $stmt->execute();
            set_flash('admin', 'Quiz question deleted.');
        }
        header('Location: admin_quizzes.php?course_id=' . $course_id);
        exit;
    }
}

$questions = [];
$options_by_question = [];
if ($selected_course_id > 0) {
    $q_stmt = $conn->prepare("SELECT * FROM quiz_questions WHERE course_id = ? ORDER BY position, id");
    $q_stmt->bind_param("i", $selected_course_id);
    $q_stmt->execute();
    $questions = $q_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    if ($questions) {
        $ids = array_map('intval', array_column($questions, 'id'));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $o_stmt = $conn->prepare("SELECT * FROM quiz_options WHERE question_id IN ($placeholders) ORDER BY position, id");
        $bind = [$types];
        foreach ($ids as $k => $v) {
            $bind[] = &$ids[$k];
        }
        call_user_func_array([$o_stmt, 'bind_param'], $bind);
        $o_stmt->execute();
        foreach ($o_stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $opt) {
            $options_by_question[(int) $opt['question_id']][] = $opt;
        }
    }
}

$flash = get_flash('admin');
render_header('Manage Quizzes', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Manage Quizzes</h1>
    <p>Add or remove multiple-choice questions for each course.</p>
</div>

<nav class="admin-tabs" aria-label="Admin navigation">
    <a href="admin.php">Overview</a>
    <a href="admin_courses.php">Courses &amp; Lessons</a>
    <a class="is-active" href="admin_quizzes.php">Quizzes</a>
    <a href="admin_users.php">Users</a>
</nav>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<?php if ($courses): ?>
    <form class="filter-bar" method="get" action="admin_quizzes.php">
        <label class="sr-only" for="quiz-course-select">Select course</label>
        <select id="quiz-course-select" name="course_id" onchange="this.form.submit()">
            <?php foreach ($courses as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $selected_course_id ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="button button-secondary" type="submit">Load quiz</button>
    </form>

    <div class="dashboard-grid">
        <section class="panel">
            <div class="section-heading">
                <h2>Existing questions</h2>
                <span class="badge"><?= count($questions) ?> total</span>
            </div>
            <?php if ($questions): ?>
                <div class="admin-list">
                    <?php foreach ($questions as $q): ?>
                        <article class="quiz-admin-card">
                            <div class="section-heading" style="margin-bottom: 8px;">
                                <div>
                                    <?php if (!empty($q['topic'])): ?>
                                        <span class="badge"><?= htmlspecialchars($q['topic']) ?></span>
                                    <?php endif; ?>
                                    <h3 style="margin-top: 6px;"><?= htmlspecialchars($q['question']) ?></h3>
                                </div>
                                <form method="post" onsubmit="return confirm('Delete this question?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_question">
                                    <input type="hidden" name="course_id" value="<?= $selected_course_id ?>">
                                    <input type="hidden" name="question_id" value="<?= (int) $q['id'] ?>">
                                    <button class="button button-danger button-sm" type="submit">Delete</button>
                                </form>
                            </div>
                            <ul class="admin-option-list">
                                <?php foreach ($options_by_question[(int) $q['id']] ?? [] as $opt): ?>
                                    <li class="<?= !empty($opt['is_correct']) ? 'is-correct' : '' ?>">
                                        <?= htmlspecialchars($opt['option_text']) ?>
                                        <?php if (!empty($opt['is_correct'])): ?>
                                            <span class="badge badge-success">Correct</span>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if (!empty($q['explanation'])): ?>
                                <p class="muted"><small>Explanation: <?= htmlspecialchars($q['explanation']) ?></small></p>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state"><strong>No quiz questions for this course yet.</strong> Add one using the form.</div>
            <?php endif; ?>
        </section>

        <section class="panel" style="align-self: start;">
            <h2>Add MCQ question</h2>
            <form class="admin-form" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="action" value="create_question">
                <input type="hidden" name="course_id" value="<?= $selected_course_id ?>">
                <label>Question
                    <textarea name="question" rows="3" required></textarea>
                </label>
                <label>Topic (used for recommendations)
                    <input type="text" name="topic" placeholder="e.g. HTML Basics">
                </label>
                <fieldset class="admin-fieldset">
                    <legend>Answer options (select the correct one)</legend>
                    <?php for ($i = 0; $i < 4; $i++): ?>
                        <div class="option-input-row">
                            <input type="radio" name="correct_option" value="<?= $i ?>" <?= $i === 0 ? 'checked' : '' ?> aria-label="Mark option <?= $i + 1 ?> as correct">
                            <input type="text" name="options[<?= $i ?>]" placeholder="Option <?= $i + 1 ?>" <?= $i < 2 ? 'required' : '' ?>>
                        </div>
                    <?php endfor; ?>
                </fieldset>
                <label>Explanation (optional)
                    <textarea name="explanation" rows="2" placeholder="Why this answer is correct"></textarea>
                </label>
                <button class="button button-primary" type="submit">Add question</button>
            </form>
        </section>
    </div>
<?php else: ?>
    <section class="panel">
        <div class="empty-state"><strong>No courses found.</strong> <a href="admin_courses.php">Create a course</a> before adding quiz questions.</div>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
