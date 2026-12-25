# LearnSpace E-Learning Platform

LearnSpace is a full-stack PHP + MySQL e-learning platform designed for
XAMPP/Apache. Visitors can browse courses without an account, while protected
actions open a same-page login/signup modal.

The project uses traditional server-rendered PHP and does not require Laravel,
React, Node.js, Firebase, MongoDB, or another framework.

## Features

- Public homepage, course catalog, categories, and course previews
- Secure login, signup, email verification, and password reset
- Optional real Google OAuth login
- Course enrollment and lesson progress tracking
- MCQ quizzes with scores, explanations, and attempt history
- Practice problems with topic, difficulty, and tag filters
- Daily challenges, XP, levels, streaks, and leaderboard
- Rule-based topic recommendations
- Course completion certificates
- Protected admin dashboard for courses, lessons, quizzes, users, resources,
  enrollments, reports, feedback, and certificates
- Responsive desktop, tablet, and mobile UI

## Technology

- PHP 8.x
- MySQL
- Apache through XAMPP
- HTML5, CSS3, and JavaScript
- PHP sessions and CSRF tokens
- Prepared SQL statements
- Google OAuth 2.0 when configured

## Local setup

1. Copy the repository into your XAMPP `htdocs` folder.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Create a database named `e_learning`.
4. Import `e_learning.sql`.
5. Apply `phase13_certificates.sql` after importing the full dump.
6. If upgrading an older database, apply migrations in this order:

   ```text
   phase2_security_migration.sql
   phase4_course_structure.sql
   phase5_quiz_system.sql
   phase6_practice.sql
   phase7_gamification.sql
   phase11_email_verification.sql
   phase12_password_reset.sql
   phase13_certificates.sql
   phase14_admin_upgrade.sql
   ```

7. Check `e_learning_system/db_config.php`. The default XAMPP settings are:

   ```php
   $host = "localhost";
   $user = "root";
   $password = "";
   $dbname = "e_learning";
   ```

8. Open:

   `http://localhost/E-LEARNING-SYSTEM/e_learning_system/`

   Replace `E-LEARNING-SYSTEM` if your repository folder has a different name.

## Optional Google OAuth

Set these Apache/PHP environment variables:

```text
GOOGLE_CLIENT_ID
GOOGLE_CLIENT_SECRET
```

Register this callback URL in Google Cloud Console:

```text
http://localhost/E-LEARNING-SYSTEM/e_learning_system/google_auth.php
```

If credentials are unavailable, the application displays:

`Google login setup required.`

## Security

- Prepared statements
- `password_hash()` and `password_verify()`
- Server-side email and password validation
- Email verification before protected access
- CSRF protection
- Secure PHP sessions and session regeneration
- Server-side student/admin role checks
- Safe return URL validation
- Escaped dynamic output
- Server-side score, XP, user ID, and role handling
- No arbitrary user-code execution

## Main files

- `e_learning_system/index.php` — public homepage
- `e_learning_system/auth.php` — authentication and security helpers
- `e_learning_system/auth_action.php` — modal login/signup endpoint
- `e_learning_system/layout.php` — shared layout and authentication modal
- `e_learning_system/dashboard.php` — student dashboard
- `e_learning_system/course_detail.php` — course preview
- `e_learning_system/lesson.php` — protected lesson view
- `e_learning_system/quiz.php` — quiz attempt
- `e_learning_system/practice.php` — practice problem catalog
- `e_learning_system/problem.php` — practice problem
- `e_learning_system/admin.php` — admin dashboard
- `e_learning.sql` — complete database dump
- `PROJECT_GUIDE.md` — detailed architecture and feature guide

## Email delivery

Email verification and password reset use PHP `mail()`. Local development
without SMTP logs and may display development-only links. Production should
use a configured SMTP provider or mail service.

## Testing

Before release, test public browsing, modal signup/login, email verification,
password reset, protected routes, course progress, quizzes, practice
submissions, daily challenges, leaderboard calculations, admin access, and
mobile layouts.
