<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
include __DIR__ . '/certificates.php';
require_login('certificates_list.php', 'login.php', $conn);

$user_id = (int) $_SESSION['user_id'];
sync_user_certificates($conn, $user_id);
$certificates = get_user_certificates($conn, $user_id);

$progress_stmt = $conn->prepare(
    "SELECT c.id, c.title,
            COUNT(l.id) AS total_lessons,
            COUNT(lp.lesson_id) AS completed_lessons,
            cert.id AS certificate_id,
            cert.certificate_code
     FROM course_enrollments e
     JOIN courses c ON c.id = e.course_id
     LEFT JOIN lessons l ON l.course_id = c.id
     LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = e.user_id
     LEFT JOIN certificates cert ON cert.course_id = c.id AND cert.user_id = e.user_id
     WHERE e.user_id = ?
     GROUP BY c.id, c.title, cert.id, cert.certificate_code
     ORDER BY e.enrolled_at DESC"
);
$progress_stmt->bind_param("i", $user_id);
$progress_stmt->execute();
$enrolled_courses = $progress_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

render_header('Certificates', 'certificates');
?>
<div class="page-heading">
    <span class="eyebrow">Achievements</span>
    <h1>Your certificates</h1>
    <p>Complete every lesson in a course to unlock a printable, verifiable Certificate of Completion.</p>
</div>

<section class="panel">
    <div class="section-heading">
        <h2>Earned certificates</h2>
        <span class="badge"><?= count($certificates) ?> earned</span>
    </div>
    <?php if ($certificates): ?>
        <div class="cert-grid">
            <?php foreach ($certificates as $cert): ?>
                <article class="cert-card">
                    <span class="badge badge-success">Verified</span>
                    <h3><?= htmlspecialchars($cert['course_title']) ?></h3>
                    <p class="muted">Issued <?= htmlspecialchars(date('F j, Y', strtotime($cert['issued_at']))) ?></p>
                    <p class="cert-code">Code: <code><?= htmlspecialchars($cert['certificate_code']) ?></code></p>
                    <div class="actions">
                        <a class="button button-primary" href="certificate.php?id=<?= (int) $cert['id'] ?>">View &amp; print</a>
                        <a class="button button-quiet" href="certificate.php?code=<?= rawurlencode($cert['certificate_code']) ?>">Verify link</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <strong>No certificates yet.</strong>
            Finish all lessons in any course to automatically earn your first certificate.
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Course progress</h2>
    <?php if ($enrolled_courses): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Lessons</th>
                        <th>Progress</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($enrolled_courses as $course): ?>
                        <?php
                        $total = (int) $course['total_lessons'];
                        $done = (int) $course['completed_lessons'];
                        $pct = $total > 0 ? (int) round(($done / $total) * 100) : 0;
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($course['title']) ?></strong></td>
                            <td><?= $done ?> / <?= $total ?></td>
                            <td>
                                <div class="progress-track" aria-label="Course progress">
                                    <div class="progress-value" style="width: <?= $pct ?>%;"></div>
                                </div>
                                <small class="muted"><?= $pct ?>%</small>
                            </td>
                            <td>
                                <?php if (!empty($course['certificate_id'])): ?>
                                    <a class="button button-primary button-sm" href="certificate.php?id=<?= (int) $course['certificate_id'] ?>">Certificate</a>
                                <?php else: ?>
                                    <a class="button button-secondary button-sm" href="course_detail.php?id=<?= (int) $course['id'] ?>">Continue</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <strong>Not enrolled in any courses yet.</strong>
            <a href="courses.php">Browse courses</a> to start tracking progress toward a certificate.
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Verify a certificate</h2>
    <p class="muted">Enter a certificate code to verify its authenticity.</p>
    <form class="filter-bar" action="certificate.php" method="get">
        <label class="sr-only" for="verify-code">Certificate code</label>
        <input id="verify-code" type="text" name="code" placeholder="e.g. LS-20261222-A1B2C3D4" required>
        <button class="button button-secondary" type="submit">Verify</button>
    </form>
</section>
<?php render_footer(); ?>
