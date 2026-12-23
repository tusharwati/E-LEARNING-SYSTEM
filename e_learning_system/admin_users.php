<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_users.php');

$current_user_id = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $target_user_id = (int) ($_POST['user_id'] ?? 0);

    if ($target_user_id > 0 && $action === 'toggle_role') {
        $new_role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'student';
        if ($target_user_id === $current_user_id && $new_role !== 'admin') {
            set_flash('admin', 'You cannot remove admin access from your own account.', 'error');
        } else {
            $stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
            $stmt->bind_param("si", $new_role, $target_user_id);
            $stmt->execute();
            set_flash('admin', 'User role updated to ' . $new_role . '.');
        }
        header('Location: admin_users.php');
        exit;
    }

    if ($target_user_id > 0 && $action === 'toggle_verified') {
        $new_verified = (int) ($_POST['email_verified'] ?? 0) === 1 ? 1 : 0;
        if ($target_user_id === $current_user_id && $new_verified === 0) {
            set_flash('admin', 'You cannot unverify your own active admin account.', 'error');
        } else {
            $stmt = $conn->prepare("UPDATE users SET email_verified = ?, verification_token = NULL, verification_expires = NULL WHERE id = ?");
            $stmt->bind_param("ii", $new_verified, $target_user_id);
            $stmt->execute();
            set_flash('admin', $new_verified ? 'User email marked verified.' : 'User email marked unverified.');
        }
        header('Location: admin_users.php');
        exit;
    }
}

$users = $conn->query(
    "SELECT u.id, u.name, u.email, u.role, u.email_verified,
            (SELECT COUNT(*) FROM course_enrollments e WHERE e.user_id = u.id) AS enrolled_count,
            (SELECT COUNT(*) FROM certificates c WHERE c.user_id = u.id) AS certificate_count
     FROM users u
     ORDER BY u.role DESC, u.id DESC"
)->fetch_all(MYSQLI_ASSOC);

$flash = get_flash('admin');
render_header('Manage Users', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Manage Users</h1>
    <p>Review accounts, verification status, roles, enrollments, and earned certificates.</p>
</div>

<nav class="admin-tabs" aria-label="Admin navigation">
    <a href="admin.php">Overview</a>
    <a href="admin_courses.php">Courses &amp; Lessons</a>
    <a href="admin_quizzes.php">Quizzes</a>
    <a class="is-active" href="admin_users.php">Users</a>
</nav>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="section-heading">
        <h2>Registered users</h2>
        <span class="badge"><?= count($users) ?> total</span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Verified</th>
                    <th>Courses</th>
                    <th>Certificates</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <?php $is_self = (int) $u['id'] === $current_user_id; ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($u['name'] ?: 'Unnamed user') ?></strong>
                            <?php if ($is_self): ?><span class="badge">You</span><?php endif; ?>
                            <br><small class="muted"><?= htmlspecialchars($u['email']) ?></small>
                        </td>
                        <td>
                            <span class="badge <?= $u['role'] === 'admin' ? 'badge-admin' : '' ?>">
                                <?= htmlspecialchars(ucfirst($u['role'])) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= !empty($u['email_verified']) ? 'badge-success' : 'badge-warn' ?>">
                                <?= !empty($u['email_verified']) ? 'Verified' : 'Pending' ?>
                            </span>
                        </td>
                        <td><?= (int) $u['enrolled_count'] ?></td>
                        <td><?= (int) $u['certificate_count'] ?></td>
                        <td>
                            <div class="inline-actions">
                                <?php if (!$is_self): ?>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="toggle_role">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="role" value="<?= $u['role'] === 'admin' ? 'student' : 'admin' ?>">
                                        <button class="button button-secondary button-sm" type="submit">
                                            <?= $u['role'] === 'admin' ? 'Make student' : 'Make admin' ?>
                                        </button>
                                    </form>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="toggle_verified">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="email_verified" value="<?= !empty($u['email_verified']) ? '0' : '1' ?>">
                                        <button class="button button-quiet button-sm" type="submit">
                                            <?= !empty($u['email_verified']) ? 'Unverify' : 'Verify' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted"><small>Current session</small></span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php render_footer(); ?>
