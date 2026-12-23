<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin.php');

$counts = [
    'learners' => (int) $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'student'")->fetch_assoc()['total'],
    'published_courses' => (int) $conn->query("SELECT COUNT(*) AS total FROM courses WHERE is_published = 1")->fetch_assoc()['total'],
    'unpublished_courses' => (int) $conn->query("SELECT COUNT(*) AS total FROM courses WHERE is_published = 0")->fetch_assoc()['total'],
    'lessons' => (int) $conn->query("SELECT COUNT(*) AS total FROM lessons")->fetch_assoc()['total'],
    'quizzes' => (int) $conn->query("SELECT COUNT(*) AS total FROM course_quizzes")->fetch_assoc()['total'],
    'enrollments' => (int) $conn->query("SELECT COUNT(*) AS total FROM course_enrollments")->fetch_assoc()['total'],
    'completed_courses' => (int) $conn->query("SELECT COUNT(*) AS total FROM certificates")->fetch_assoc()['total'],
];

$recent_registrations = $conn->query(
    "SELECT id, name, email, created_at
     FROM users
     WHERE role = 'student'
     ORDER BY created_at DESC, id DESC
     LIMIT 8"
)->fetch_all(MYSQLI_ASSOC);

$recent_courses = $conn->query(
    "SELECT id, title, is_published, created_at
     FROM courses
     ORDER BY created_at DESC, id DESC
     LIMIT 8"
)->fetch_all(MYSQLI_ASSOC);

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

<?php render_admin_navigation('dashboard'); ?>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<div class="stats-grid admin-stats-grid">
    <div class="stat-card"><span class="stat-label">Registered learners</span><span class="stat-value"><?= $counts['learners'] ?></span><a class="text-link-sm" href="admin_users.php">Manage users</a></div>
    <div class="stat-card"><span class="stat-label">Published courses</span><span class="stat-value"><?= $counts['published_courses'] ?></span><a class="text-link-sm" href="admin_courses.php?status=published">View published</a></div>
    <div class="stat-card"><span class="stat-label">Unpublished courses</span><span class="stat-value"><?= $counts['unpublished_courses'] ?></span><a class="text-link-sm" href="admin_courses.php?status=unpublished">View unpublished</a></div>
    <div class="stat-card"><span class="stat-label">Lectures</span><span class="stat-value"><?= $counts['lessons'] ?></span><span class="muted">Across all courses</span></div>
    <div class="stat-card"><span class="stat-label">Quizzes</span><span class="stat-value"><?= $counts['quizzes'] ?></span><a class="text-link-sm" href="admin_quizzes.php">Manage quizzes</a></div>
    <div class="stat-card"><span class="stat-label">Enrollments</span><span class="stat-value"><?= $counts['enrollments'] ?></span><span class="muted">Total course joins</span></div>
    <div class="stat-card"><span class="stat-label">Completed courses</span><span class="stat-value"><?= $counts['completed_courses'] ?></span><span class="muted">Certificates issued</span></div>
</div>

<div class="dashboard-grid">
    <section class="panel">
        <div class="section-heading">
            <h2>Recent learner registrations</h2>
            <a href="admin_users.php">View users</a>
        </div>
        <?php if ($recent_registrations): ?>
            <div class="admin-list">
                <?php foreach ($recent_registrations as $row): ?>
                    <div class="admin-list-row">
                        <div>
                            <strong><?= htmlspecialchars($row['name'] ?: 'Learner') ?></strong>
                            <div class="muted"><?= htmlspecialchars($row['email']) ?></div>
                        </div>
                        <small class="muted"><?= htmlspecialchars(date('M j, Y', strtotime($row['created_at']))) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No learner registrations yet.</strong></div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="section-heading">
            <h2>Recently added courses</h2>
            <a href="admin_courses.php">View courses</a>
        </div>
        <?php if ($recent_courses): ?>
            <div class="admin-list">
                <?php foreach ($recent_courses as $course): ?>
                    <div class="admin-list-row">
                        <div>
                            <strong><?= htmlspecialchars($course['title']) ?></strong>
                            <div class="muted"><?= !empty($course['is_published']) ? 'Published' : 'Unpublished' ?></div>
                        </div>
                        <small class="muted"><?= htmlspecialchars(date('M j, Y', strtotime($course['created_at']))) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state"><strong>No courses added yet.</strong></div>
        <?php endif; ?>
    </section>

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
