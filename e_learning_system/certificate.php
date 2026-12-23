<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
include __DIR__ . '/certificates.php';

$code = trim((string) ($_GET['code'] ?? ''));
$cert_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$certificate = null;
$is_public_verify = false;

if ($code !== '') {
    $is_public_verify = true;
    $certificate = get_certificate_by_code($conn, $code);
} elseif ($cert_id && $cert_id > 0) {
    require_login('certificate.php?id=' . $cert_id, 'login.php', $conn);
    $found = get_certificate_by_id($conn, $cert_id);
    if ($found && ((int) $found['user_id'] === (int) $_SESSION['user_id'] || is_admin())) {
        $certificate = $found;
    } elseif ($found) {
        http_response_code(403);
        render_header('Access denied', 'certificates');
        echo '<section class="panel"><h1>Access denied</h1><p class="muted">You do not have permission to view this certificate.</p><div class="actions"><a class="button button-primary" href="certificates_list.php">Back to certificates</a></div></section>';
        render_footer();
        exit;
    }
} else {
    http_response_code(400);
    render_header('Certificate', 'certificates');
    echo '<section class="panel"><h1>Certificate not specified</h1><p class="muted">Provide a valid certificate ID or verification code.</p><div class="actions"><a class="button button-primary" href="courses.php">Browse courses</a></div></section>';
    render_footer();
    exit;
}

if (!$certificate) {
    http_response_code(404);
    render_header('Certificate not found', 'certificates');
    echo '<section class="panel"><span class="eyebrow">Verification</span><h1>Certificate not found</h1><p class="muted">No matching certificate was found for that code or ID.</p><div class="actions"><a class="button button-primary" href="courses.php">Browse courses</a></div></section>';
    render_footer();
    exit;
}

$issued_display = date('F j, Y', strtotime($certificate['issued_at']));
$learner_name = $certificate['learner_name'] ?: 'LearnSpace Learner';
render_header('Certificate - ' . $certificate['course_title'], 'certificates');
?>
<div class="cert-actions no-print">
    <?php if (isset($_SESSION['user_id'])): ?>
        <a class="button button-quiet" href="certificates_list.php">&larr; Back to certificates</a>
    <?php else: ?>
        <a class="button button-quiet" href="courses.php">&larr; Browse courses</a>
    <?php endif; ?>
    <button class="button button-primary" type="button" onclick="window.print()">Print / Save as PDF</button>
</div>

<?php if ($is_public_verify): ?>
    <div class="verification-notice no-print">
        <span class="verification-icon" aria-hidden="true">&#10003;</span>
        <div>
            <strong>Valid LearnSpace Certificate</strong>
            <span>Verification code <code><?= htmlspecialchars($certificate['certificate_code']) ?></code> issued on <?= htmlspecialchars($issued_display) ?>.</span>
        </div>
    </div>
<?php endif; ?>

<article class="certificate-sheet">
    <div class="certificate-border">
        <div class="certificate-brand">LearnSpace</div>
        <p class="certificate-eyebrow">Certificate of Completion</p>
        <p class="certificate-intro">This certifies that</p>
        <h1 class="certificate-recipient"><?= htmlspecialchars($learner_name) ?></h1>
        <p class="certificate-intro">has successfully completed all lessons in</p>
        <h2 class="certificate-course"><?= htmlspecialchars($certificate['course_title']) ?></h2>
        <div class="certificate-meta">
            <div>
                <span class="certificate-meta-label">Issued on</span>
                <strong><?= htmlspecialchars($issued_display) ?></strong>
            </div>
            <div>
                <span class="certificate-meta-label">Verification code</span>
                <strong><code><?= htmlspecialchars($certificate['certificate_code']) ?></code></strong>
            </div>
            <div>
                <span class="certificate-meta-label">Issued by</span>
                <strong>LearnSpace Platform</strong>
            </div>
        </div>
    </div>
</article>
<?php render_footer(); ?>
