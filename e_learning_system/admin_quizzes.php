<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_quizzes.php');

$selected_quiz_id = filter_input(INPUT_GET, 'quiz_id', FILTER_VALIDATE_INT) ?: 0;
$selected_course_id = filter_input(INPUT_GET, 'course_id', FILTER_VALIDATE_INT) ?: 0;
$edit_question_id = filter_input(INPUT_GET, 'edit_question', FILTER_VALIDATE_INT) ?: 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_quiz') {
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $passing_marks = max(0, (int) ($_POST['passing_marks'] ?? 0));
        $is_active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;

        if ($course_id < 1 || $title === '' || strlen($title) > 255) {
            set_flash('admin', 'Select a course and enter a valid quiz title.', 'error');
            header('Location: admin_quizzes.php');
            exit;
        }

        $stmt = $conn->prepare(
            "INSERT INTO course_quizzes
             (course_id, title, description, passing_marks, is_active)
             VALUES (?, ?, ?, ?, ?)"
        );
        $description_value = $description !== '' ? $description : null;
        $stmt->bind_param("issii", $course_id, $title, $description_value, $passing_marks, $is_active);
        if ($stmt->execute()) {
            set_flash('admin', 'Quiz created.');
        } else {
            set_flash('admin', 'A quiz already exists for that course.', 'error');
        }
        header('Location: admin_quizzes.php');
        exit;
    }

    if ($action === 'update_quiz') {
        $quiz_id = (int) ($_POST['quiz_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $passing_marks = max(0, (int) ($_POST['passing_marks'] ?? 0));
        $is_active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;

        if ($quiz_id < 1 || $title === '' || strlen($title) > 255) {
            set_flash('admin', 'Enter a valid quiz title.', 'error');
            header('Location: admin_quizzes.php');
            exit;
        }

        $description_value = $description !== '' ? $description : null;
        $stmt = $conn->prepare(
            "UPDATE course_quizzes
             SET title = ?, description = ?, passing_marks = ?, is_active = ?
             WHERE id = ?"
        );
        $stmt->bind_param("ssiii", $title, $description_value, $passing_marks, $is_active, $quiz_id);
        $stmt->execute();
        set_flash('admin', 'Quiz settings updated.');
        header('Location: admin_quizzes.php?quiz_id=' . $quiz_id);
        exit;
    }

    if ($action === 'toggle_quiz_active') {
        $quiz_id = (int) ($_POST['quiz_id'] ?? 0);
        $is_active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
        if ($quiz_id > 0) {
            $stmt = $conn->prepare("UPDATE course_quizzes SET is_active = ? WHERE id = ?");
            $stmt->bind_param("ii", $is_active, $quiz_id);
            $stmt->execute();
            set_flash('admin', $is_active ? 'Quiz activated.' : 'Quiz deactivated.');
        }
        header('Location: admin_quizzes.php');
        exit;
    }

    if ($action === 'delete_quiz') {
        $quiz_id = (int) ($_POST['quiz_id'] ?? 0);
        if ($quiz_id > 0) {
            $stmt = $conn->prepare("DELETE FROM course_quizzes WHERE id = ?");
            $stmt->bind_param("i", $quiz_id);
            $stmt->execute();
            set_flash('admin', 'Quiz deleted.');
        }
        header('Location: admin_quizzes.php');
        exit;
    }

    if ($action === 'create_question' || $action === 'update_question') {
        $quiz_id = (int) ($_POST['quiz_id'] ?? 0);
        $course_id = (int) ($_POST['course_id'] ?? 0);
        $question_id = (int) ($_POST['question_id'] ?? 0);
        $question = trim((string) ($_POST['question'] ?? ''));
        $topic = trim((string) ($_POST['topic'] ?? ''));
        $explanation = trim((string) ($_POST['explanation'] ?? ''));
        $marks = max(1, (int) ($_POST['marks'] ?? 1));
        $correct_index = (int) ($_POST['correct_option'] ?? -1);
        $options_raw = (array) ($_POST['options'] ?? []);
        $option_ids_raw = (array) ($_POST['option_ids'] ?? []);

        $options = [];
        foreach ($options_raw as $idx => $text) {
            $clean = trim((string) $text);
            if ($clean !== '') {
                $options[(int) $idx] = [
                    'text' => $clean,
                    'id' => (int) ($option_ids_raw[$idx] ?? 0),
                ];
            }
        }

        if (
            $quiz_id < 1
            || $course_id < 1
            || $question === ''
            || count($options) < 2
            || !isset($options[$correct_index])
        ) {
            set_flash('admin', 'Provide a question, at least two options, marks, and a correct option.', 'error');
            header('Location: admin_quizzes.php?quiz_id=' . $quiz_id);
            exit;
        }

        $quiz_stmt = $conn->prepare(
            "SELECT id FROM course_quizzes WHERE id = ? AND course_id = ? LIMIT 1"
        );
        $quiz_stmt->bind_param("ii", $quiz_id, $course_id);
        $quiz_stmt->execute();
        if (!$quiz_stmt->get_result()->fetch_assoc()) {
            set_flash('admin', 'Quiz and course do not match.', 'error');
            header('Location: admin_quizzes.php');
            exit;
        }

        $conn->begin_transaction();
        try {
            if ($action === 'create_question') {
                $pos_stmt = $conn->prepare(
                    "SELECT COALESCE(MAX(position), 0) + 1 AS next_pos
                     FROM quiz_questions WHERE quiz_id = ?"
                );
                $pos_stmt->bind_param("i", $quiz_id);
                $pos_stmt->execute();
                $next_pos = (int) $pos_stmt->get_result()->fetch_assoc()['next_pos'];
                $q_stmt = $conn->prepare(
                    "INSERT INTO quiz_questions
                     (course_id, quiz_id, question, explanation, topic, position, marks)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                $topic_value = $topic !== '' ? $topic : null;
                $explanation_value = $explanation !== '' ? $explanation : null;
                $q_stmt->bind_param(
                    "iisssii",
                    $course_id,
                    $quiz_id,
                    $question,
                    $explanation_value,
                    $topic_value,
                    $next_pos,
                    $marks
                );
                $q_stmt->execute();
                $question_id = (int) $conn->insert_id;
            } else {
                $q_stmt = $conn->prepare(
                    "UPDATE quiz_questions
                     SET question = ?, explanation = ?, topic = ?, marks = ?
                     WHERE id = ? AND quiz_id = ? AND course_id = ?"
                );
                $topic_value = $topic !== '' ? $topic : null;
                $explanation_value = $explanation !== '' ? $explanation : null;
                $q_stmt->bind_param(
                    "sssiiii",
                    $question,
                    $explanation_value,
                    $topic_value,
                    $marks,
                    $question_id,
                    $quiz_id,
                    $course_id
                );
                $q_stmt->execute();
                if ($q_stmt->affected_rows === 0) {
                    $check_stmt = $conn->prepare(
                        "SELECT id FROM quiz_questions
                         WHERE id = ? AND quiz_id = ? AND course_id = ?"
                    );
                    $check_stmt->bind_param("iii", $question_id, $quiz_id, $course_id);
                    $check_stmt->execute();
                    if (!$check_stmt->get_result()->fetch_assoc()) {
                        throw new RuntimeException('Question not found.');
                    }
                }
            }

            $submitted_option_ids = [];
            $position = 1;
            foreach ($options as $idx => $option) {
                $is_correct = $idx === $correct_index ? 1 : 0;
                if ($option['id'] > 0) {
                    $opt_stmt = $conn->prepare(
                        "UPDATE quiz_options
                         SET option_text = ?, is_correct = ?, position = ?
                         WHERE id = ? AND question_id = ?"
                    );
                    $opt_stmt->bind_param(
                        "siiii",
                        $option['text'],
                        $is_correct,
                        $position,
                        $option['id'],
                        $question_id
                    );
                    $opt_stmt->execute();
                    $submitted_option_ids[] = $option['id'];
                } else {
                    $opt_stmt = $conn->prepare(
                        "INSERT INTO quiz_options
                         (question_id, option_text, is_correct, position)
                         VALUES (?, ?, ?, ?)"
                    );
                    $opt_stmt->bind_param(
                        "isii",
                        $question_id,
                        $option['text'],
                        $is_correct,
                        $position
                    );
                    $opt_stmt->execute();
                    $submitted_option_ids[] = (int) $conn->insert_id;
                }
                $position++;
            }

            if ($action === 'update_question') {
                $existing_stmt = $conn->prepare(
                    "SELECT id FROM quiz_options WHERE question_id = ?"
                );
                $existing_stmt->bind_param("i", $question_id);
                $existing_stmt->execute();
                foreach ($existing_stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $existing_option) {
                    if (!in_array((int) $existing_option['id'], $submitted_option_ids, true)) {
                        $delete_opt = $conn->prepare(
                            "DELETE FROM quiz_options WHERE id = ? AND question_id = ?"
                        );
                        $delete_opt->bind_param("ii", $existing_option['id'], $question_id);
                        $delete_opt->execute();
                    }
                }
            }

            $conn->commit();
            set_flash(
                'admin',
                $action === 'create_question' ? 'Quiz question added.' : 'Quiz question updated.'
            );
        } catch (Throwable $e) {
            $conn->rollback();
            set_flash('admin', 'Could not save the quiz question.', 'error');
        }
        header('Location: admin_quizzes.php?quiz_id=' . $quiz_id);
        exit;
    }

    if ($action === 'delete_question') {
        $quiz_id = (int) ($_POST['quiz_id'] ?? 0);
        $question_id = (int) ($_POST['question_id'] ?? 0);
        if ($quiz_id > 0 && $question_id > 0) {
            $stmt = $conn->prepare(
                "DELETE FROM quiz_questions WHERE id = ? AND quiz_id = ?"
            );
            $stmt->bind_param("ii", $question_id, $quiz_id);
            $stmt->execute();
            set_flash('admin', 'Quiz question deleted.');
        }
        header('Location: admin_quizzes.php?quiz_id=' . $quiz_id);
        exit;
    }

    set_flash('admin', 'Unknown quiz action.', 'error');
    header('Location: admin_quizzes.php');
    exit;
}

$courses = $conn->query("SELECT id, title FROM courses ORDER BY title")->fetch_all(MYSQLI_ASSOC);
$courses_without_quiz = $conn->query(
    "SELECT c.id, c.title
     FROM courses c
     LEFT JOIN course_quizzes cq ON cq.course_id = c.id
     WHERE cq.id IS NULL
     ORDER BY c.title"
)->fetch_all(MYSQLI_ASSOC);
$quizzes = $conn->query(
    "SELECT cq.*, c.title AS course_title,
            (SELECT COUNT(*) FROM quiz_questions q WHERE q.quiz_id = cq.id) AS question_count
     FROM course_quizzes cq
     JOIN courses c ON c.id = cq.course_id
     ORDER BY c.title, cq.title"
)->fetch_all(MYSQLI_ASSOC);

if ($selected_quiz_id < 1 && $selected_course_id > 0) {
    foreach ($quizzes as $quiz) {
        if ((int) $quiz['course_id'] === $selected_course_id) {
            $selected_quiz_id = (int) $quiz['id'];
            break;
        }
    }
}
if ($selected_quiz_id < 1 && $quizzes) {
    $selected_quiz_id = (int) $quizzes[0]['id'];
}

$selected_quiz = null;
foreach ($quizzes as $quiz) {
    if ((int) $quiz['id'] === $selected_quiz_id) {
        $selected_quiz = $quiz;
        break;
    }
}

$questions = [];
$options_by_question = [];
$editing_question = null;
if ($selected_quiz) {
    $q_stmt = $conn->prepare(
        "SELECT * FROM quiz_questions
         WHERE quiz_id = ? AND course_id = ?
         ORDER BY position, id"
    );
    $q_stmt->bind_param("ii", $selected_quiz_id, $selected_quiz['course_id']);
    $q_stmt->execute();
    $questions = $q_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $option_stmt = $conn->prepare(
        "SELECT * FROM quiz_options
         WHERE question_id = ?
         ORDER BY position, id"
    );
    foreach ($questions as $question) {
        $option_stmt->bind_param("i", $question['id']);
        $option_stmt->execute();
        $options_by_question[(int) $question['id']] =
            $option_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if ((int) $question['id'] === $edit_question_id) {
            $editing_question = $question;
        }
    }

    $attempt_stmt = $conn->prepare(
        "SELECT qa.id, u.name, u.email, qa.score, qa.total_questions,
                qa.passed, qa.submitted_at
         FROM quiz_attempts qa
         JOIN users u ON u.id = qa.user_id
         WHERE qa.quiz_id = ?
         ORDER BY qa.submitted_at DESC
         LIMIT 50"
    );
    $attempt_stmt->bind_param("i", $selected_quiz_id);
    $attempt_stmt->execute();
    $attempts = $attempt_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
} else {
    $attempts = [];
}

$flash = get_flash('admin');
render_header('Manage Quizzes', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Manage Quizzes</h1>
    <p>Create course quizzes, manage MCQ questions and marks, and review learner results.</p>
</div>

<?php render_admin_navigation('quizzes'); ?>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="section-heading">
        <h2>Course quizzes</h2>
        <span class="badge"><?= count($quizzes) ?> total</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Quiz</th>
                    <th>Course</th>
                    <th>Status</th>
                    <th>Questions</th>
                    <th>Passing marks</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($quizzes as $quiz): ?>
                    <tr class="<?= (int) $quiz['id'] === $selected_quiz_id ? 'is-highlighted' : '' ?>">
                        <td><strong><?= htmlspecialchars($quiz['title']) ?></strong></td>
                        <td><?= htmlspecialchars($quiz['course_title']) ?></td>
                        <td>
                            <span class="badge <?= !empty($quiz['is_active']) ? 'badge-success' : 'badge-warn' ?>">
                                <?= !empty($quiz['is_active']) ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                        <td><?= (int) $quiz['question_count'] ?></td>
                        <td><?= (int) $quiz['passing_marks'] ?></td>
                        <td>
                            <div class="inline-actions">
                                <a class="button button-primary button-sm" href="admin_quizzes.php?quiz_id=<?= (int) $quiz['id'] ?>">Manage</a>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle_quiz_active">
                                    <input type="hidden" name="quiz_id" value="<?= (int) $quiz['id'] ?>">
                                    <input type="hidden" name="is_active" value="<?= !empty($quiz['is_active']) ? '0' : '1' ?>">
                                    <button class="button button-quiet button-sm" type="submit">
                                        <?= !empty($quiz['is_active']) ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>
                                <form method="post" onsubmit="return confirm('Delete this quiz and all its questions and attempts?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_quiz">
                                    <input type="hidden" name="quiz_id" value="<?= (int) $quiz['id'] ?>">
                                    <button class="button button-danger button-sm" type="submit">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$quizzes): ?>
                    <tr><td colspan="6"><div class="empty-state"><strong>No quizzes yet.</strong> Create one below.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($courses_without_quiz): ?>
    <section class="panel">
        <h2>Create quiz for a course</h2>
        <form class="admin-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_quiz">
            <label>Course
                <select name="course_id" required>
                    <?php foreach ($courses_without_quiz as $course): ?>
                        <option value="<?= (int) $course['id'] ?>"><?= htmlspecialchars($course['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Quiz title
                <input type="text" name="title" maxlength="255" required>
            </label>
            <label>Description
                <textarea name="description" rows="3"></textarea>
            </label>
            <label>Passing marks
                <input type="number" name="passing_marks" min="0" value="0">
            </label>
            <label>Status
                <select name="is_active">
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </label>
            <button class="button button-primary" type="submit">Create quiz</button>
        </form>
    </section>
<?php endif; ?>

<?php if ($selected_quiz): ?>
    <div class="dashboard-grid admin-form-grid">
        <section class="panel">
            <h2>Quiz settings</h2>
            <form class="admin-form" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_quiz">
                <input type="hidden" name="quiz_id" value="<?= (int) $selected_quiz['id'] ?>">
                <label>Quiz title
                    <input type="text" name="title" value="<?= htmlspecialchars($selected_quiz['title']) ?>" maxlength="255" required>
                </label>
                <label>Description
                    <textarea name="description" rows="3"><?= htmlspecialchars($selected_quiz['description'] ?? '') ?></textarea>
                </label>
                <label>Passing marks
                    <input type="number" name="passing_marks" min="0" value="<?= (int) $selected_quiz['passing_marks'] ?>">
                </label>
                <label>Status
                    <select name="is_active">
                        <option value="1" <?= !empty($selected_quiz['is_active']) ? 'selected' : '' ?>>Active</option>
                        <option value="0" <?= empty($selected_quiz['is_active']) ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </label>
                <button class="button button-primary" type="submit">Save quiz settings</button>
            </form>
        </section>

        <section class="panel">
            <h2>Question form</h2>
            <form class="admin-form" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="action" value="<?= $editing_question ? 'update_question' : 'create_question' ?>">
                <input type="hidden" name="quiz_id" value="<?= (int) $selected_quiz['id'] ?>">
                <input type="hidden" name="course_id" value="<?= (int) $selected_quiz['course_id'] ?>">
                <?php if ($editing_question): ?>
                    <input type="hidden" name="question_id" value="<?= (int) $editing_question['id'] ?>">
                <?php endif; ?>
                <label>Question
                    <textarea name="question" rows="3" required><?= htmlspecialchars($editing_question['question'] ?? '') ?></textarea>
                </label>
                <label>Topic
                    <input type="text" name="topic" value="<?= htmlspecialchars($editing_question['topic'] ?? '') ?>">
                </label>
                <label>Marks
                    <input type="number" name="marks" min="1" value="<?= (int) ($editing_question['marks'] ?? 1) ?>">
                </label>
                <fieldset class="admin-fieldset">
                    <legend>Answer options</legend>
                    <?php
                    $editing_options = $editing_question
                        ? ($options_by_question[(int) $editing_question['id']] ?? [])
                        : [];
                    for ($i = 0; $i < 4; $i++):
                        $option = $editing_options[$i] ?? null;
                    ?>
                        <div class="option-input-row">
                            <input type="radio" name="correct_option" value="<?= $i ?>" <?= $option && !empty($option['is_correct']) ? 'checked' : ($i === 0 && !$editing_question ? 'checked' : '') ?>>
                            <input type="hidden" name="option_ids[<?= $i ?>]" value="<?= (int) ($option['id'] ?? 0) ?>">
                            <input type="text" name="options[<?= $i ?>]" value="<?= htmlspecialchars($option['option_text'] ?? '') ?>" placeholder="Option <?= $i + 1 ?>" <?= $i < 2 ? 'required' : '' ?>>
                        </div>
                    <?php endfor; ?>
                </fieldset>
                <label>Explanation
                    <textarea name="explanation" rows="2"><?= htmlspecialchars($editing_question['explanation'] ?? '') ?></textarea>
                </label>
                <div class="actions">
                    <button class="button button-primary" type="submit"><?= $editing_question ? 'Save question' : 'Add question' ?></button>
                    <?php if ($editing_question): ?>
                        <a class="button button-quiet" href="admin_quizzes.php?quiz_id=<?= (int) $selected_quiz['id'] ?>">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    </div>

    <section class="panel">
        <div class="section-heading">
            <h2>Questions</h2>
            <span class="badge"><?= count($questions) ?> total</span>
        </div>
        <?php if ($questions): ?>
            <div class="admin-list">
                <?php foreach ($questions as $question): ?>
                    <article class="quiz-admin-card">
                        <div class="section-heading" style="margin-bottom: 8px;">
                            <div>
                                <span class="badge"><?= (int) $question['marks'] ?> marks</span>
                                <?php if (!empty($question['topic'])): ?>
                                    <span class="badge"><?= htmlspecialchars($question['topic']) ?></span>
                                <?php endif; ?>
                                <h3 style="margin-top: 6px;"><?= htmlspecialchars($question['question']) ?></h3>
                            </div>
                            <div class="inline-actions">
                                <a class="button button-secondary button-sm" href="admin_quizzes.php?quiz_id=<?= (int) $selected_quiz['id'] ?>&amp;edit_question=<?= (int) $question['id'] ?>">Edit</a>
                                <form method="post" onsubmit="return confirm('Delete this question?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_question">
                                    <input type="hidden" name="quiz_id" value="<?= (int) $selected_quiz['id'] ?>">
                                    <input type="hidden" name="question_id" value="<?= (int) $question['id'] ?>">
                                    <button class="button button-danger button-sm" type="submit">Delete</button>
                                </form>
                            </div>
                        </div>
                        <ul class="admin-option-list">
                            <?php foreach ($options_by_question[(int) $question['id']] ?? [] as $option): ?>
                                <li class="<?= !empty($option['is_correct']) ? 'is-correct' : '' ?>">
                                    <?= htmlspecialchars($option['option_text']) ?>
                                    <?php if (!empty($option['is_correct'])): ?>
                                        <span class="badge badge-success">Correct</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if (!empty($question['explanation'])): ?>
                            <p class="muted"><small>Explanation: <?= htmlspecialchars($question['explanation']) ?></small></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No questions yet.</strong> Add the first question using the form.</div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="section-heading">
            <h2>Learner attempts</h2>
            <span class="badge"><?= count($attempts) ?> recent</span>
        </div>
        <?php if ($attempts): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Learner</th><th>Score</th><th>Result</th><th>Submitted</th></tr></thead>
                    <tbody>
                        <?php foreach ($attempts as $attempt): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($attempt['name'] ?: 'Learner') ?></strong><br><small class="muted"><?= htmlspecialchars($attempt['email']) ?></small></td>
                                <td><?= (int) $attempt['score'] ?>/<?= (int) $attempt['total_questions'] ?></td>
                                <td><span class="badge <?= !empty($attempt['passed']) ? 'badge-success' : 'badge-warn' ?>"><?= !empty($attempt['passed']) ? 'Passed' : 'Not passed' ?></span></td>
                                <td><?= htmlspecialchars(date('M j, Y', strtotime($attempt['submitted_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No attempts yet.</strong> Learner quiz results will appear here.</div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
