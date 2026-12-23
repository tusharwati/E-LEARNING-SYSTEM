<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin.php');

$counts = [
    'users' => (int) $conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc()['total'],
    'courses' => (int) $conn->query("SELECT COUNT(*) AS total FROM courses")->fetch_assoc()['total'],
    'lessons' => (int) $conn->query("SELECT COUNT(*) AS total FROM lessons")->fetch_assoc()['total'],
    'questions' => (int) $conn->query("SELECT COUNT(*) AS total FROM quiz_questions")->fetch_assoc()['total'],
    'enrollments' => (int) $conn->query("SELECT COUNT(*) AS total FROM course_enrollments")->fetch_assoc()['total'],
    'certificates' => (int) $conn->query("SELECT COUNT(*) AS total FROM certificates")->fetch_assoc()['total'],
];

$recent_certs = $conn->query(
    "SELECT cert.id, cert.certificate_code, cert.issued_at, u.name AS user_name, c.title AS course_title
     FROM certificates cert
     JOIN users u ON u.id = cert.user_id
     JOIN courses c ON c.id = cert.course_id
     ORDER BY cert.issued_at DESC
     LIMIT 8"
)->fetch_all(MYSQLI_ASSOC);

$recent_enrollments = $conn->query(
    "SELECT e.enrolled_at, u.name AS user_name, u.email, c.title AS course_title
     FROM course_enrollments e
     JOIN users u ON u.id = e.user_id
     JOIN courses c ON c.id = e.course_id
     ORDER BY e.enrolled_at DESC
     LIMIT 8"
)->fetch_all(MYSQLI_ASSOC);

$flash = get_flash('admin');
render_header('Admin Dashboard', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Admin Dashboard</h1>
    <p>Manage courses, lessons, quizzes, users, and issued certificates from one place.</p>
</div>

<nav class="admin-tabs" aria-label="Admin navigation">
    <a class="is-active" href="admin.php">Overview</a>
    <a href="admin_courses.php">Courses &amp; Lessons</a>
    <a href="admin_quizzes.php">Quizzes</a>
    <a href="admin_users.php">Users</a>
</nav>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<div class="stats-grid admin-stats-grid">
    <div class="stat-card"><span class="stat-label">Users</span><span class="stat-value"><?= $counts['users'] ?></span><a class="text-link-sm" href="admin_users.php">Manage users</a></div>
    <div class="stat-card"><span class="stat-label">Courses</span><span class="stat-value"><?= $counts['courses'] ?></span><a class="text-link-sm" href="admin_courses.php">Manage courses</a></div>
    <div class="stat-card"><span class="stat-label">Lessons</span><span class="stat-value"><?= $counts['lessons'] ?></span><span class="muted">Across all courses</span></div>
    <div class="stat-card"><span class="stat-label">Quiz questions</span><span class="stat-value"><?= $counts['questions'] ?></span><a class="text-link-sm" href="admin_quizzes.php">Manage quizzes</a></div>
    <div class="stat-card"><span class="stat-label">Enrollments</span><span class="stat-value"><?= $counts['enrollments'] ?></span><span class="muted">Total course joins</span></div>
    <div class="stat-card"><span class="stat-label">Certificates</span><span class="stat-value"><?= $counts['certificates'] ?></span><span class="muted">Issued to learners</span></div>
</div>

<div class="dashboard-grid">
    <section class="panel">
        <div class="section-heading">
            <h2>Recent enrollments</h2>
            <a href="admin_users.php">View users</a>
        </div>
        <?php if ($recent_enrollments): ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr><th>Learner</th><th>Course</th><th>Enrolled</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_enrollments as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['user_name'] ?: 'Learner') ?></strong><br><small class="muted"><?= htmlspecialchars($row['email']) ?></small></td>
                                <td><?= htmlspecialchars($row['course_title']) ?></td>
                                <td><?= htmlspecialchars(date('M j, Y', strtotime($row['enrolled_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No enrollments yet.</strong> Student course enrollments will appear here.</div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="section-heading">
            <h2>Recent certificates</h2>
        </div>
        <?php if ($recent_certs): ?>
            <div class="admin-list">
                <?php foreach ($recent_certs as $cert): ?>
                    <div class="admin-list-row">
                        <div>
                            <strong><?= htmlspecialchars($cert['user_name'] ?: 'Learner') ?></strong>
                            <div class="muted"><?= htmlspecialchars($cert['course_title']) ?></div>
                            <small><code><?= htmlspecialchars($cert['certificate_code']) ?></code></small>
                        </div>
                        <a class="button button-quiet button-sm" href="certificate.php?id=<?= (int) $cert['id'] ?>">View</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No certificates issued yet.</strong> Certificates appear automatically when learners complete all lessons in a course.</div>
        <?php endif; ?>
    </section>
</div>
<?php render_footer(); ?>
