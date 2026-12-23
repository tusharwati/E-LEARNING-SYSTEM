<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_login('profile.php', 'login.php', $conn);

$user_id = (int) $_SESSION['user_id'];
$stmt_user = $conn->prepare("SELECT name, email, role FROM users WHERE id = ?");
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

render_header('Profile', 'profile');
?>
<div class="page-heading">
    <span class="eyebrow">Account settings</span>
    <h1>Your profile</h1>
    <p>Manage your account details and keep your learning identity up to date.</p>
</div>
<section class="profile-card panel">
    <div class="profile-identity">
        <div class="profile-avatar" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr($user['name'] ?? 'L', 0, 1))) ?></div>
        <div>
            <span class="eyebrow"><?= $user['role'] === 'admin' ? 'Admin account' : 'Learner account' ?></span>
            <h2><?= htmlspecialchars($user['name'] ?? '') ?></h2>
            <p class="muted"><?= htmlspecialchars($user['email'] ?? '') ?></p>
        </div>
    </div>
    <div class="profile-details">
        <div><span class="profile-detail-label">Full name</span><strong><?= htmlspecialchars($user['name'] ?? '') ?></strong></div>
        <div><span class="profile-detail-label">Email address</span><strong><?= htmlspecialchars($user['email'] ?? '') ?></strong></div>
        <div><span class="profile-detail-label">Password</span><strong>••••••••</strong><small>Your password is securely stored.</small></div>
    </div>
    <div class="actions">
        <a class="button button-primary" href="edit_profile.php">Edit profile</a>
        <a class="button button-secondary" href="dashboard.php">Back to dashboard</a>
    </div>
</section>
<?php render_footer(); ?>
