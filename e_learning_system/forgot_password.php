<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/layout.php';
$return_to = safe_return_to($_GET['return_to'] ?? 'index.php');
render_header('Forgot password');
?>
<section class="page-heading">
    <span class="eyebrow">Account security</span>
    <h1>Reset your password</h1>
    <p>Enter your account email to receive a password reset link.</p>
</section>
<a class="button button-secondary" href="login.php?return_to=<?= rawurlencode($return_to) ?>">Back to login</a>
<?php render_footer(); ?>