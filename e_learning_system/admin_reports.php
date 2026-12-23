<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_reports.php');

$summary = [
    'learners' => (int) $conn->query(
        "SELECT COUNT(*) AS total FROM users WHERE role = 'student'"
    )->fetch_assoc()['total'],
    'published_courses' => (int) $conn->query(
        "SELECT COUNT(*) AS total FROM courses WHERE is_published = 1"
    )->fetch_assoc()['total'],
    'enrollments' => (int) $conn->query(
        "SELECT COUNT(*) AS total FROM course_enrollments"
    )->fetch_assoc()['total'],
    'completed_courses' => (int) $conn->query(
        "SELECT COUNT(*) AS total FROM certificates"
    )->fetch_assoc()['total'],
];

$course_stats = $conn->query(
    "SELECT c.id, c.title,
            (SELECT COUNT(*) FROM course_enrollments e WHERE e.course_id = c.id) AS enrollment_count,
            (SELECT COUNT(*) FROM certificates cert WHERE cert.course_id = c.id) AS completion_count,
            (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.course_id = c.id) AS quiz_attempt_count,
            COALESCE((SELECT AVG(qa.score) FROM quiz_attempts qa WHERE qa.course_id = c.id), 0) AS average_quiz_score,
            (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.course_id = c.id AND qa.passed = 1) AS passed_attempt_count
     FROM courses c
     ORDER BY enrollment_count DESC, c.title"
)->fetch_all(MYSQLI_ASSOC);

$registration_trends = $conn->query(
    "SELECT DATE(created_at) AS registration_date, COUNT(*) AS learner_count
     FROM users
     WHERE role = 'student'
       AND created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY)
     GROUP BY DATE(created_at)
     ORDER BY registration_date DESC"
)->fetch_all(MYSQLI_ASSOC);

$quiz_performance = $conn->query(
    "SELECT cq.id, cq.title AS quiz_title, c.title AS course_title,
            COUNT(qa.id) AS attempt_count,
            COALESCE(AVG(qa.score), 0) AS average_score,
            SUM(CASE WHEN qa.passed = 1 THEN 1 ELSE 0 END) AS passed_count
     FROM course_quizzes cq
     JOIN courses c ON c.id = cq.course_id
     LEFT JOIN quiz_attempts qa ON qa.quiz_id = cq.id
     GROUP BY cq.id, cq.title, c.title
     ORDER BY attempt_count DESC, c.title"
)->fetch_all(MYSQLI_ASSOC);

render_header('Admin Reports', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Reports &amp; Analytics</h1>
    <p>Simple database-driven reports for enrollment, completion, quiz performance, and registrations.</p>
</div>

<?php render_admin_navigation('reports'); ?>

<div class="stats-grid admin-stats-grid">
    <div class="stat-card"><span class="stat-label">Registered learners</span><span class="stat-value"><?= $summary['learners'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Published courses</span><span class="stat-value"><?= $summary['published_courses'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Enrollments</span><span class="stat-value"><?= $summary['enrollments'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Completed courses</span><span class="stat-value"><?= $summary['completed_courses'] ?></span></div>
</div>

<section class="panel">
    <div class="section-heading">
        <h2>Course-wise enrollment and completion</h2>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Course</th>
                    <th>Enrollments</th>
                    <th>Completed</th>
                    <th>Completion rate</th>
                    <th>Quiz attempts</th>
                    <th>Average quiz score</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($course_stats as $course): ?>
                    <?php
                    $enrollment_count = (int) $course['enrollment_count'];
                    $completion_count = (int) $course['completion_count'];
                    $completion_rate = $enrollment_count > 0
                        ? (int) round(($completion_count / $enrollment_count) * 100)
                        : 0;
                    ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($course['title']) ?></strong></td>
                        <td><?= $enrollment_count ?></td>
                        <td><?= $completion_count ?></td>
                        <td><?= $completion_rate ?>%</td>
                        <td><?= (int) $course['quiz_attempt_count'] ?></td>
                        <td><?= number_format((float) $course['average_quiz_score'], 1) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<div class="dashboard-grid admin-form-grid">
    <section class="panel">
        <h2>Recent registration trend</h2>
        <?php if ($registration_trends): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Date</th><th>New learners</th></tr></thead>
                    <tbody>
                        <?php foreach ($registration_trends as $trend): ?>
                            <tr>
                                <td><?= htmlspecialchars(date('M j, Y', strtotime($trend['registration_date']))) ?></td>
                                <td><?= (int) $trend['learner_count'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No registrations in the last 30 days.</strong></div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <h2>Quiz performance</h2>
        <?php if ($quiz_performance): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Quiz</th><th>Attempts</th><th>Average score</th><th>Passed</th></tr></thead>
                    <tbody>
                        <?php foreach ($quiz_performance as $quiz): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($quiz['quiz_title']) ?></strong><br><small class="muted"><?= htmlspecialchars($quiz['course_title']) ?></small></td>
                                <td><?= (int) $quiz['attempt_count'] ?></td>
                                <td><?= number_format((float) $quiz['average_score'], 1) ?></td>
                                <td><?= (int) $quiz['passed_count'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No quiz attempts yet.</strong></div>
        <?php endif; ?>
    </section>
</div>
<?php render_footer(); ?>
