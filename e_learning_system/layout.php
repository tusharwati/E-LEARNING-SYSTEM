<?php

function render_header($title, $active = '')
{
    $user_is_logged_in = isset($_SESSION['user_id']) && !empty($_SESSION['email_verified']);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= htmlspecialchars($title) ?> | E-Learning</title>
        <link rel="stylesheet" href="index.css">
    </head>
    <body>
    <div class="app-shell">
        <header class="topbar">
            <a class="brand" href="index.php">LearnSpace</a>
            <form class="nav-search" action="courses.php" method="get">
                <label class="sr-only" for="global-search">Search courses and topics</label>
                <input id="global-search" type="search" name="q" placeholder="Search courses and topics">
                <button type="submit" aria-label="Search">Search</button>
            </form>
            <nav class="topbar-actions" aria-label="Account navigation">
                <?php if ($user_is_logged_in): ?>
                    <a href="dashboard.php">Dashboard</a>
                    <a href="profile.php">Profile</a>
                    <a class="button button-quiet" href="logout.php">Log out</a>
                <?php else: ?>
                    <a href="#" data-auth-open data-return-to="dashboard.php">Dashboard</a>
                    <a href="#" data-auth-open data-return-to="profile.php">Profile</a>
                    <a href="#" data-auth-open data-return-to="dashboard.php">Log in</a>
                <?php endif; ?>
            </nav>
        </header>
        <div class="page-layout">
            <?php if ($user_is_logged_in): ?>
                <aside class="sidebar">
                    <?php if (is_admin()): ?>
                        <p class="sidebar-label">Admin</p>
                        <a class="<?= $active === 'admin' ? 'is-active' : '' ?>" href="admin.php">Admin dashboard</a>
                        <a href="admin_users.php">User Management</a>
                        <a href="admin_courses.php">Course Management</a>
                        <a href="admin_resources.php">Notes &amp; Resources</a>
                        <a href="admin_quizzes.php">Quiz Management</a>
                        <a href="admin_enrollments.php">Enrollments</a>
                        <a href="admin_progress.php">Learner Progress</a>
                        <a href="admin_feedback.php">Feedback</a>
                        <a href="admin_reports.php">Reports</a>
                        <p class="sidebar-label">Account</p>
                        <a class="<?= $active === 'profile' ? 'is-active' : '' ?>" href="profile.php">Profile settings</a>
                        <a href="logout.php">Logout</a>
                    <?php else: ?>
                        <p class="sidebar-label">Workspace</p>
                        <a class="<?= $active === 'dashboard' ? 'is-active' : '' ?>" href="dashboard.php">Overview</a>
                        <a class="<?= $active === 'courses' ? 'is-active' : '' ?>" href="courses.php">Courses</a>
                        <a class="<?= $active === 'practice' ? 'is-active' : '' ?>" href="quiz_list.php">Practice & quizzes</a>
                        <a class="<?= $active === 'problems' ? 'is-active' : '' ?>" href="practice.php">Problems</a>
                        <a class="<?= $active === 'challenge' ? 'is-active' : '' ?>" href="daily_challenge.php">Daily challenge</a>
                        <a class="<?= $active === 'leaderboard' ? 'is-active' : '' ?>" href="leaderboard.php">Leaderboard</a>
                        <a class="<?= $active === 'certificates' ? 'is-active' : '' ?>" href="certificates_list.php">Certificates</a>
                        <p class="sidebar-label">Account</p>
                        <a class="<?= $active === 'profile' ? 'is-active' : '' ?>" href="profile.php">Profile settings</a>
                    <?php endif; ?>
                </aside>
            <?php endif; ?>
            <main class="page-content<?= $user_is_logged_in ? '' : ' page-content-public' ?>">
    <?php
}

function render_admin_navigation($active = '')
{
    ?>
    <nav class="admin-tabs" aria-label="Admin navigation">
        <a class="<?= $active === 'dashboard' ? 'is-active' : '' ?>" href="admin.php">Dashboard</a>
        <a class="<?= $active === 'users' ? 'is-active' : '' ?>" href="admin_users.php">User Management</a>
        <a class="<?= $active === 'courses' ? 'is-active' : '' ?>" href="admin_courses.php">Course Management</a>
        <a class="<?= $active === 'courses' ? 'is-active' : '' ?>" href="admin_courses.php?section=lectures#lectures">Lecture Management</a>
        <a class="<?= $active === 'resources' ? 'is-active' : '' ?>" href="admin_resources.php">Notes &amp; Resources</a>
        <a class="<?= $active === 'quizzes' ? 'is-active' : '' ?>" href="admin_quizzes.php">Quiz Management</a>
        <a class="<?= $active === 'enrollments' ? 'is-active' : '' ?>" href="admin_enrollments.php">Enrollments</a>
        <a class="<?= $active === 'progress' ? 'is-active' : '' ?>" href="admin_progress.php">Learner Progress</a>
        <a class="<?= $active === 'feedback' ? 'is-active' : '' ?>" href="admin_feedback.php">Feedback</a>
        <a class="<?= $active === 'reports' ? 'is-active' : '' ?>" href="admin_reports.php">Reports</a>
        <a href="profile.php">Profile / Account Settings</a>
        <a href="logout.php">Logout</a>
    </nav>
    <?php
}

function render_footer()
{
    $user_is_logged_in = isset($_SESSION['user_id']) && !empty($_SESSION['email_verified']);
    ?>
            </main>
        </div>
        <footer class="site-footer">
            <div><strong>LearnSpace</strong><span>Practical learning for curious people.</span></div>
            <nav aria-label="Footer navigation"><a href="courses.php">Courses</a><a href="practice.php">Practice</a><a href="quiz_list.php">Quizzes</a></nav>
            <small>&copy; <?= date('Y') ?> LearnSpace. Learn at your own pace.</small>
        </footer>
        <?php if (!$user_is_logged_in): ?>
        <div id="auth-modal" class="auth-modal" hidden>
            <div class="auth-modal-backdrop"></div>
            <section class="auth-modal-card" role="dialog" aria-modal="true" aria-labelledby="auth-modal-title">
                <button class="auth-modal-close" type="button" aria-label="Close" data-auth-close>&times;</button>
                <div class="auth-modal-brand">LearnSpace</div>
                <h2 id="auth-modal-title" data-auth-title>Welcome back</h2>
                <div data-auth-view="login">
                <p class="muted" data-auth-subtitle>Log in to continue to your learning destination.</p>
                <div class="auth-modal-message" data-auth-message hidden></div>
                <form data-auth-form>
                    <input type="hidden" name="mode" value="login">
                    <input type="hidden" name="return_to" value="index.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                    <div data-auth-fields="login">
                        <label>Email<input type="email" name="email" autocomplete="email" required></label>
                        <label>Password<span class="password-field"><input id="modal-login-password" type="password" name="password" autocomplete="current-password" required><button type="button" data-password-toggle="modal-login-password">Show</button></span></label>
                        <div class="auth-options"><label class="checkbox-label"><input type="checkbox" name="remember"> Remember me</label><a href="forgot_password.php" data-auth-forgot>Forgot password?</a></div>
                    </div>
                    <button class="button button-primary auth-submit" type="submit">Log in</button>
                </form>
                <div class="social-login"><button type="button" data-social-login="google">Continue with Google</button></div>
                <div class="auth-divider"><span>or continue with email</span></div>
                <p class="auth-modal-footnote">Google login activates when OAuth credentials are configured.</p>
                </div>
                <div data-auth-view="reset" hidden>
                    <p class="muted">Please enter the email address for your account.</p>
                    <form data-auth-reset-form>
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                        <label class="sr-only" for="reset-email">Email address</label>
                        <input id="reset-email" type="email" name="email" placeholder="Email address" autocomplete="email" required>
                        <a href="#" data-auth-back-to-login>Back to login</a>
                        <button class="button button-primary" type="submit">Reset Password</button>
                    </form>
                    <div class="auth-modal-message" data-auth-reset-message role="status" hidden></div>
                </div>
            </section>
        </div>
        <?php endif; ?>
    </div>
    <script src="auth-modal.js"></script>
    </body>
    </html>
    <?php
}
