<?php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
require_admin($conn, 'admin_users.php');

function bind_admin_user_params($stmt, $types, &$params)
{
    $bind = [$types];
    foreach ($params as $key => &$value) {
        $bind[] =& $value;
    }
    call_user_func_array([$stmt, 'bind_param'], $bind);
}

$current_user_id = (int) $_SESSION['user_id'];
$per_page = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$query = trim((string) ($_GET['q'] ?? ''));
$role_filter = (string) ($_GET['role'] ?? '');
$status_filter = (string) ($_GET['status'] ?? '');
$view_user_id = filter_input(INPUT_GET, 'view_user', FILTER_VALIDATE_INT) ?: 0;
$edit_user_id = filter_input(INPUT_GET, 'edit_user', FILTER_VALIDATE_INT) ?: 0;

if (!in_array($role_filter, ['student', 'admin'], true)) {
    $role_filter = '';
}
if (!in_array($status_filter, ['active', 'inactive'], true)) {
    $status_filter = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $target_user_id = (int) ($_POST['user_id'] ?? 0);

    if ($target_user_id <= 0) {
        set_flash('admin', 'Invalid user account.', 'error');
        header('Location: admin_users.php');
        exit;
    }

    if ($target_user_id === $current_user_id) {
        set_flash('admin', 'You cannot modify or delete your currently logged-in admin account.', 'error');
        header('Location: admin_users.php');
        exit;
    }

    if ($action === 'toggle_role') {
        $new_role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'student';
        $stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
        $stmt->bind_param("si", $new_role, $target_user_id);
        $stmt->execute();
        set_flash('admin', 'User role updated to ' . $new_role . '.');
        header('Location: admin_users.php');
        exit;
    }

    if ($action === 'toggle_verified') {
        $new_verified = (int) ($_POST['email_verified'] ?? 0) === 1 ? 1 : 0;
        $stmt = $conn->prepare(
            "UPDATE users
             SET email_verified = ?, verification_token = NULL, verification_expires = NULL
             WHERE id = ?"
        );
        $stmt->bind_param("ii", $new_verified, $target_user_id);
        $stmt->execute();
        set_flash(
            'admin',
            $new_verified ? 'User email marked verified.' : 'User email marked unverified.'
        );
        header('Location: admin_users.php');
        exit;
    }

    if ($action === 'toggle_active') {
        $new_active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
        $stmt = $conn->prepare("UPDATE users SET is_active = ? WHERE id = ?");
        $stmt->bind_param("ii", $new_active, $target_user_id);
        $stmt->execute();
        set_flash(
            'admin',
            $new_active ? 'User account activated.' : 'User account deactivated.'
        );
        header('Location: admin_users.php');
        exit;
    }

    if ($action === 'update_user') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = normalize_email($_POST['email'] ?? '');
        $new_role = (string) ($_POST['role'] ?? '');
        $new_active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;

        if (
            $name === ''
            || strlen($name) > 100
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !in_array($new_role, ['student', 'admin'], true)
        ) {
            set_flash('admin', 'Enter a valid name, email address, and role.', 'error');
            header('Location: admin_users.php?edit_user=' . $target_user_id);
            exit;
        }

        $existing_stmt = $conn->prepare(
            "SELECT name, email FROM users WHERE id = ? LIMIT 1"
        );
        $existing_stmt->bind_param("i", $target_user_id);
        $existing_stmt->execute();
        $existing = $existing_stmt->get_result()->fetch_assoc();
        if (!$existing) {
            set_flash('admin', 'User account not found.', 'error');
            header('Location: admin_users.php');
            exit;
        }

        $unique_stmt = $conn->prepare(
            "SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1"
        );
        $unique_stmt->bind_param("si", $email, $target_user_id);
        $unique_stmt->execute();
        if ($unique_stmt->get_result()->fetch_assoc()) {
            set_flash('admin', 'That email address is already in use.', 'error');
            header('Location: admin_users.php?edit_user=' . $target_user_id);
            exit;
        }

        $email_changed = normalize_email($existing['email']) !== $email;
        if ($email_changed) {
            $token = bin2hex(random_bytes(32));
            $token_hash = hash('sha256', $token);
            $expires = date('Y-m-d H:i:s', time() + 86400);
            $stmt = $conn->prepare(
                "UPDATE users
                 SET name = ?, email = ?, role = ?, is_active = ?,
                     email_verified = 0, verification_token = ?, verification_expires = ?
                 WHERE id = ?"
            );
            $stmt->bind_param(
                "sssissi",
                $name,
                $email,
                $new_role,
                $new_active,
                $token_hash,
                $expires,
                $target_user_id
            );
            if ($stmt->execute()) {
                send_verification_email($email, $name, verification_url($token));
                set_flash(
                    'admin',
                    'User updated. The new email address must be verified before login.'
                );
            } else {
                set_flash('admin', 'Could not update the user.', 'error');
            }
        } else {
            $stmt = $conn->prepare(
                "UPDATE users SET name = ?, email = ?, role = ?, is_active = ? WHERE id = ?"
            );
            $stmt->bind_param("sssii", $name, $email, $new_role, $new_active, $target_user_id);
            if ($stmt->execute()) {
                set_flash('admin', 'User account updated.');
            } else {
                set_flash('admin', 'Could not update the user.', 'error');
            }
        }
        header('Location: admin_users.php');
        exit;
    }

    if ($action === 'delete_user') {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $target_user_id);
        $stmt->execute();
        set_flash('admin', 'User account deleted.');
        header('Location: admin_users.php');
        exit;
    }

    set_flash('admin', 'Unknown user action.', 'error');
    header('Location: admin_users.php');
    exit;
}

$filters = [];
$types = '';
$params = [];
if ($query !== '') {
    $filters[] = "(u.name LIKE ? OR u.email LIKE ?)";
    $types .= 'ss';
    $params[] = '%' . $query . '%';
    $params[] = '%' . $query . '%';
}
if ($role_filter !== '') {
    $filters[] = "u.role = ?";
    $types .= 's';
    $params[] = $role_filter;
}
if ($status_filter !== '') {
    $filters[] = "u.is_active = ?";
    $types .= 'i';
    $params[] = $status_filter === 'active' ? 1 : 0;
}
$where = $filters ? ' WHERE ' . implode(' AND ', $filters) : '';

$count_stmt = $conn->prepare("SELECT COUNT(*) AS total FROM users u" . $where);
if ($params) {
    bind_admin_user_params($count_stmt, $types, $params);
}
$count_stmt->execute();
$total_users = (int) $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, (int) ceil($total_users / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$users_sql =
    "SELECT u.id, u.name, u.email, u.role, u.email_verified, u.is_active, u.created_at,
            (SELECT COUNT(*) FROM course_enrollments e WHERE e.user_id = u.id) AS enrolled_count,
            (SELECT COUNT(*) FROM certificates c WHERE c.user_id = u.id) AS certificate_count
     FROM users u" . $where . "
     ORDER BY u.id DESC
     LIMIT ? OFFSET ?";
$users_params = $params;
$users_types = $types . 'ii';
$users_params[] = $per_page;
$users_params[] = $offset;
$users_stmt = $conn->prepare($users_sql);
bind_admin_user_params($users_stmt, $users_types, $users_params);
$users_stmt->execute();
$users = $users_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$view_user = null;
$view_enrollments = [];
$view_quiz_attempts = [];
$view_progress = [];
if ($view_user_id > 0) {
    $view_stmt = $conn->prepare(
        "SELECT u.id, u.name, u.email, u.role, u.email_verified, u.is_active, u.created_at,
                (SELECT COUNT(*) FROM course_enrollments e WHERE e.user_id = u.id) AS enrolled_count,
                (SELECT COUNT(*) FROM certificates c WHERE c.user_id = u.id) AS certificate_count,
                (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.user_id = u.id) AS quiz_attempt_count,
                (SELECT COUNT(*) FROM lesson_progress lp WHERE lp.user_id = u.id) AS completed_lesson_count
         FROM users u
         WHERE u.id = ?
         LIMIT 1"
    );
    $view_stmt->bind_param("i", $view_user_id);
    $view_stmt->execute();
    $view_user = $view_stmt->get_result()->fetch_assoc();

    if ($view_user) {
        $enroll_stmt = $conn->prepare(
            "SELECT c.title, e.enrolled_at
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = ?
             ORDER BY e.enrolled_at DESC"
        );
        $enroll_stmt->bind_param("i", $view_user_id);
        $enroll_stmt->execute();
        $view_enrollments = $enroll_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $attempt_stmt = $conn->prepare(
            "SELECT c.title, qa.score, qa.total_questions, qa.passed, qa.submitted_at
             FROM quiz_attempts qa
             JOIN courses c ON c.id = qa.course_id
             WHERE qa.user_id = ?
             ORDER BY qa.submitted_at DESC
             LIMIT 10"
        );
        $attempt_stmt->bind_param("i", $view_user_id);
        $attempt_stmt->execute();
        $view_quiz_attempts = $attempt_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $progress_stmt = $conn->prepare(
            "SELECT c.title,
                    COUNT(l.id) AS total_lessons,
                    COUNT(lp.lesson_id) AS completed_lessons
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             LEFT JOIN lessons l ON l.course_id = c.id
             LEFT JOIN lesson_progress lp
               ON lp.lesson_id = l.id AND lp.user_id = e.user_id
             WHERE e.user_id = ?
             GROUP BY c.id, c.title
             ORDER BY c.title"
        );
        $progress_stmt->bind_param("i", $view_user_id);
        $progress_stmt->execute();
        $view_progress = $progress_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

$editing_user = null;
if ($edit_user_id > 0) {
    $edit_stmt = $conn->prepare(
        "SELECT id, name, email, role, email_verified, is_active, created_at
         FROM users WHERE id = ? LIMIT 1"
    );
    $edit_stmt->bind_param("i", $edit_user_id);
    $edit_stmt->execute();
    $editing_user = $edit_stmt->get_result()->fetch_assoc();
}

$flash = get_flash('admin');
render_header('Manage Users', 'admin');
?>
<div class="page-heading">
    <span class="eyebrow">Administration</span>
    <h1>Manage Users</h1>
    <p>Search, review, edit, activate, deactivate, and safely manage learner and admin accounts.</p>
</div>

<?php render_admin_navigation('users'); ?>

<?php if ($flash): ?>
    <div class="<?= $flash['type'] === 'error' ? 'error-message' : 'notice' ?>" role="status">
        <?= htmlspecialchars($flash['message']) ?>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="section-heading">
        <h2>Registered users</h2>
        <span class="badge"><?= $total_users ?> total</span>
    </div>

    <form class="filter-bar admin-user-filter" method="get">
        <label class="sr-only" for="user-search">Search users</label>
        <input id="user-search" type="search" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="Search name or email">
        <label class="sr-only" for="role-filter">Filter by role</label>
        <select id="role-filter" name="role">
            <option value="">All roles</option>
            <option value="student" <?= $role_filter === 'student' ? 'selected' : '' ?>>Learners</option>
            <option value="admin" <?= $role_filter === 'admin' ? 'selected' : '' ?>>Admins</option>
        </select>
        <label class="sr-only" for="status-filter">Filter by status</label>
        <select id="status-filter" name="status">
            <option value="">All statuses</option>
            <option value="active" <?= $status_filter === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $status_filter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
        <button class="button button-primary" type="submit">Apply filters</button>
        <?php if ($query !== '' || $role_filter !== '' || $status_filter !== ''): ?>
            <a class="button button-quiet" href="admin_users.php">Clear</a>
        <?php endif; ?>
    </form>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>User</th>
                    <th>Registered</th>
                    <th>Role</th>
                    <th>Status</th>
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
                        <td><?= (int) $u['id'] ?></td>
                        <td>
                            <strong><?= htmlspecialchars($u['name'] ?: 'Unnamed user') ?></strong>
                            <?php if ($is_self): ?><span class="badge">You</span><?php endif; ?>
                            <br><small class="muted"><?= htmlspecialchars($u['email']) ?></small>
                        </td>
                        <td><?= htmlspecialchars(date('M j, Y', strtotime($u['created_at']))) ?></td>
                        <td>
                            <span class="badge <?= $u['role'] === 'admin' ? 'badge-admin' : '' ?>">
                                <?= htmlspecialchars(ucfirst($u['role'])) ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= !empty($u['is_active']) ? 'badge-success' : 'badge-warn' ?>">
                                <?= !empty($u['is_active']) ? 'Active' : 'Inactive' ?>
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
                                <a class="button button-quiet button-sm" href="admin_users.php?view_user=<?= (int) $u['id'] ?>">View</a>
                                <?php if (!$is_self): ?>
                                    <a class="button button-secondary button-sm" href="admin_users.php?edit_user=<?= (int) $u['id'] ?>">Edit</a>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="toggle_role">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="role" value="<?= $u['role'] === 'admin' ? 'student' : 'admin' ?>">
                                        <button class="button button-secondary button-sm" type="submit">
                                            <?= $u['role'] === 'admin' ? 'Make learner' : 'Make admin' ?>
                                        </button>
                                    </form>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="is_active" value="<?= !empty($u['is_active']) ? '0' : '1' ?>">
                                        <button class="button button-quiet button-sm" type="submit">
                                            <?= !empty($u['is_active']) ? 'Deactivate' : 'Activate' ?>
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
                                    <form method="post" onsubmit="return confirm('Delete this user and all associated learning data?');">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <button class="button button-danger button-sm" type="submit">Delete</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted"><small>Protected current admin</small></span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$users): ?>
                    <tr><td colspan="9"><div class="empty-state"><strong>No users found.</strong> Change the search or filters.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
        <nav class="pagination" aria-label="User pages">
            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <a class="<?= $p === $page ? 'is-active' : '' ?>" href="admin_users.php?<?= htmlspecialchars(http_build_query(['q' => $query, 'role' => $role_filter, 'status' => $status_filter, 'page' => $p])) ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</section>

<?php if ($view_user): ?>
    <section class="panel">
        <div class="section-heading">
            <div>
                <span class="eyebrow">User details</span>
                <h2><?= htmlspecialchars($view_user['name'] ?: 'Unnamed user') ?></h2>
            </div>
            <a class="button button-quiet button-sm" href="admin_users.php">Close details</a>
        </div>
        <div class="stats-grid admin-stats-grid">
            <div class="stat-card"><span class="stat-label">Role</span><span class="stat-value"><?= htmlspecialchars(ucfirst($view_user['role'])) ?></span></div>
            <div class="stat-card"><span class="stat-label">Courses</span><span class="stat-value"><?= (int) $view_user['enrolled_count'] ?></span></div>
            <div class="stat-card"><span class="stat-label">Quiz attempts</span><span class="stat-value"><?= (int) $view_user['quiz_attempt_count'] ?></span></div>
            <div class="stat-card"><span class="stat-label">Completed lessons</span><span class="stat-value"><?= (int) $view_user['completed_lesson_count'] ?></span></div>
            <div class="stat-card"><span class="stat-label">Certificates</span><span class="stat-value"><?= (int) $view_user['certificate_count'] ?></span></div>
            <div class="stat-card"><span class="stat-label">Status</span><span class="stat-value"><?= !empty($view_user['is_active']) ? 'Active' : 'Inactive' ?></span></div>
        </div>
        <p><strong>Email:</strong> <?= htmlspecialchars($view_user['email']) ?></p>
        <p><strong>Registered:</strong> <?= htmlspecialchars(date('M j, Y', strtotime($view_user['created_at']))) ?></p>
        <p><strong>Email status:</strong> <?= !empty($view_user['email_verified']) ? 'Verified' : 'Pending verification' ?></p>

        <div class="dashboard-grid">
            <div>
                <h3>Enrollments</h3>
                <?php if ($view_enrollments): ?>
                    <?php foreach ($view_enrollments as $enrollment): ?>
                        <p><strong><?= htmlspecialchars($enrollment['title']) ?></strong><br><small class="muted"><?= htmlspecialchars(date('M j, Y', strtotime($enrollment['enrolled_at']))) ?></small></p>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="muted">No course enrollments.</p>
                <?php endif; ?>
                <h3>Course progress</h3>
                <?php foreach ($view_progress as $progress): ?>
                    <?php $pct = (int) $progress['total_lessons'] > 0 ? (int) round(((int) $progress['completed_lessons'] / (int) $progress['total_lessons']) * 100) : 0; ?>
                    <p><strong><?= htmlspecialchars($progress['title']) ?></strong> — <?= $pct ?>% (<?= (int) $progress['completed_lessons'] ?>/<?= (int) $progress['total_lessons'] ?> lessons)</p>
                <?php endforeach; ?>
            </div>
            <div>
                <h3>Recent quiz attempts</h3>
                <?php if ($view_quiz_attempts): ?>
                    <?php foreach ($view_quiz_attempts as $attempt): ?>
                        <p><strong><?= htmlspecialchars($attempt['title']) ?></strong><br><?= (int) $attempt['score'] ?>/<?= (int) $attempt['total_questions'] ?> — <?= !empty($attempt['passed']) ? 'Passed' : 'Not passed' ?><br><small class="muted"><?= htmlspecialchars(date('M j, Y', strtotime($attempt['submitted_at']))) ?></small></p>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="muted">No quiz attempts.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<?php if ($editing_user): ?>
    <section class="panel">
        <h2>Edit user</h2>
        <?php if ((int) $editing_user['id'] === $current_user_id): ?>
            <div class="error-message">Your currently logged-in admin account is protected and cannot be modified here.</div>
        <?php else: ?>
            <form class="admin-form" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="user_id" value="<?= (int) $editing_user['id'] ?>">
                <label>Name
                    <input type="text" name="name" value="<?= htmlspecialchars($editing_user['name'] ?? '') ?>" maxlength="100" required>
                </label>
                <label>Email
                    <input type="email" name="email" value="<?= htmlspecialchars($editing_user['email'] ?? '') ?>" required>
                </label>
                <label>Role
                    <select name="role">
                        <option value="student" <?= $editing_user['role'] === 'student' ? 'selected' : '' ?>>Learner</option>
                        <option value="admin" <?= $editing_user['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                </label>
                <label>Status
                    <select name="is_active">
                        <option value="1" <?= !empty($editing_user['is_active']) ? 'selected' : '' ?>>Active</option>
                        <option value="0" <?= empty($editing_user['is_active']) ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </label>
                <div class="actions">
                    <button class="button button-primary" type="submit">Save user</button>
                    <a class="button button-quiet" href="admin_users.php">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php render_footer(); ?>
