# LearnSpace E-Learning Project Guide

This document explains the project from setup to the complete learner journey.
The project remains a traditional PHP + MySQL application running on Apache
through XAMPP. It does not use Laravel, React, Node.js, Firebase, MongoDB, or
another application framework.

## 1. What the project does

LearnSpace is an online learning platform where visitors can:

- Browse the homepage and course catalog without an account.
- Open public course previews.
- Explore learning categories.
- Create an account or log in when they want to start learning.
- Enroll in courses and complete lessons.
- Attempt quizzes and view attempt history.
- Solve practice problems using safe answer checking.
- Complete daily challenges.
- Earn XP, levels, streaks, and leaderboard rankings.
- Receive rule-based recommendations based on weak topics.

The application uses a same-page authentication modal for normal protected
actions. Full-page login and signup pages remain available as fallback routes.

## 2. Local setup with XAMPP

### Requirements

- XAMPP with Apache and MySQL enabled.
- PHP 8.x.
- A browser.
- The project folder inside the XAMPP `htdocs` directory.

### Start the application

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Create a MySQL database named `e_learning`.
3. Import [`e_learning.sql`](./e_learning.sql) through phpMyAdmin or MySQL.
4. Check the database settings in [`db_config.php`](./e_learning_system/db_config.php).
5. Open:

   `http://localhost/E-LEARNING-SYSTEM.worktrees/run-locally-setup/e_learning_system/`

The current local configuration expects the XAMPP MySQL root account to have
an empty password:

```php
$host = "localhost";
$user = "root";
$password = "";
$dbname = "e_learning";
```

If your MySQL root account has a password, change only the configuration value
in `db_config.php`. Do not commit production passwords to the repository.

### Existing database upgrade files

The full dump already includes the implemented schema. If you are upgrading an
older database instead of importing the full dump, apply these files in order:

1. [`phase2_security_migration.sql`](./phase2_security_migration.sql)
2. [`phase4_course_structure.sql`](./phase4_course_structure.sql)
3. [`phase5_quiz_system.sql`](./phase5_quiz_system.sql)
4. [`phase6_practice.sql`](./phase6_practice.sql)
5. [`phase7_gamification.sql`](./phase7_gamification.sql)
6. [`phase11_email_verification.sql`](./phase11_email_verification.sql)
7. [`phase12_password_reset.sql`](./phase12_password_reset.sql)

## 3. Project structure

The repository root contains:

```text
e_learning.sql
phase2_security_migration.sql
phase4_course_structure.sql
phase5_quiz_system.sql
phase6_practice.sql
phase7_gamification.sql
phase11_email_verification.sql
phase12_password_reset.sql
README.md
PROJECT_GUIDE.md
e_learning_system/
```

The application folder contains:

| File | Purpose |
| --- | --- |
| `index.php` | Public homepage and course discovery entry point |
| `layout.php` | Shared header, navigation, sidebar, footer, and auth modal markup |
| `index.css` | Main shared visual design system and responsive styles |
| `style.css` | Older legacy stylesheet kept for compatibility |
| `db_config.php` | MySQL connection |
| `auth.php` | Sessions, CSRF, password rules, email normalization, verification, and access guards |
| `auth_action.php` | JSON endpoint used by the login/signup modal |
| `auth-modal.js` | Opens the modal, switches tabs, submits auth forms, and handles inline responses |
| `login.php` | Full-page login fallback |
| `signup.php` | Full-page signup fallback |
| `google_auth.php` | Optional real Google OAuth flow |
| `forgot_password_action.php` | Password reset request endpoint |
| `reset_password.php` | One-time password reset form |
| `verify_email.php` | Email verification link endpoint |
| `logout.php` | Destroys the current session |
| `courses.php` | Course catalog with search and category filtering |
| `course_detail.php` | Public course preview, modules, lessons, and enrollment actions |
| `enroll.php` | Creates a course enrollment for a logged-in user |
| `lesson.php` | Protected lesson view |
| `complete_lesson.php` | Marks a lesson complete |
| `dashboard.php` | Protected student dashboard |
| `profile.php` | Protected profile page |
| `edit_profile.php` | Protected profile editing page |
| `quiz_list.php` | Quiz catalog |
| `quiz.php` | Protected quiz attempt and result page |
| `practice.php` | Public practice problem list and filters |
| `problem.php` | Protected problem view, answer submission, and history |
| `daily_challenge.php` | Protected daily challenge attempt page |
| `gamification.php` | XP, level, streak, and gamification calculations |
| `leaderboard.php` | XP leaderboard |
| `recommendations.php` | Weak-topic and recommendation queries |

## 4. Shared layout and page rendering

Most pages include the same files near the top:

```php
include __DIR__ . '/auth.php';
start_secure_session();
include __DIR__ . '/db_config.php';
include __DIR__ . '/layout.php';
```

Pages then call:

```php
render_header('Page title', 'active-sidebar-item');
```

and finish with:

```php
render_footer();
```

[`layout.php`](./e_learning_system/layout.php) provides:

- Sticky top navigation.
- Brand link.
- Course/topic search form.
- Logged-in dashboard/profile/logout links.
- Logged-out modal triggers.
- Logged-in sidebar navigation.
- Shared footer.
- The HTML for the authentication modal.

The modal is rendered only for visitors who are not logged in.

## 5. Public visitor flow

The public flow is intentionally not authentication-first.

```text
Visitor opens site
    |
    +--> Homepage
    +--> Course catalog
    +--> Course detail preview
    +--> Categories
    +--> Practice list preview
    |
    +--> Clicks a protected action
             |
             +--> Same-page auth modal opens
```

Visitors can browse course information before creating an account. The
application does not force signup on the homepage.

Protected actions include:

- Start learning.
- Enroll in a course.
- Attempt a quiz.
- Solve a practice problem.
- Open the dashboard.
- Open the profile.
- Open progress or other learner workspace pages.

Protected links are marked with attributes such as:

```html
data-auth-open
data-return-to="lesson.php?id=12"
```

[`auth-modal.js`](./e_learning_system/auth-modal.js) intercepts those links,
prevents the immediate navigation, and opens the modal.

## 6. Authentication modal flow

### Modal behavior

The modal contains:

- Login and signup tabs.
- Email/password login.
- Signup name, email, password, and confirmation fields.
- Password visibility controls.
- Remember-me UI.
- Continue with Google.
- Inline success and error messages.
- Close button and Escape-key support.

Microsoft login was removed. Google is not faked:

- If Google credentials are configured, real OAuth starts.
- If credentials are missing, the modal displays:

  `Google login setup required.`

### Login request

1. The visitor submits the modal form.
2. JavaScript sends `FormData` to `auth_action.php`.
3. The endpoint checks the HTTP method and CSRF token.
4. The email is trimmed and lowercased.
5. PHP validates the email with `FILTER_VALIDATE_EMAIL`.
6. The user is loaded with a prepared statement.
7. The password is checked with `password_verify()`.
8. Legacy plaintext passwords are temporarily supported and upgraded after a
   successful login.
9. The account must have `email_verified = 1`.
10. The session ID is regenerated.
11. The user ID, role, and verification state are stored in the session.
12. The browser redirects to the sanitized original destination.

Login error messages include:

- `Please enter a valid email address.`
- `Password is required.`
- `Invalid email or password.`
- `Please verify your email address before logging in.`

### Signup request

1. The visitor switches to the signup tab.
2. The browser submits to `auth_action.php`.
3. PHP validates the name and strong password.
4. PHP trims and lowercases the email.
5. PHP validates the email with:

   ```php
   filter_var($email, FILTER_VALIDATE_EMAIL)
   ```

6. A prepared `SELECT` checks whether the email already exists.
7. The password is hashed with `password_hash()`.
8. A random verification token is generated.
9. Only the SHA-256 token hash is stored in MySQL.
10. The new account is inserted with `email_verified = 0`.
11. A verification link is sent with PHP `mail()` when available.
12. In local development, the verification URL is logged and returned for
    testing because local SMTP is usually unavailable.
13. The user is not automatically logged in.

This prevents fake or unverified accounts from using protected learning
features.

### Email verification

The account fields are:

```text
email_verified       TINYINT(1)
verification_token   VARCHAR(255)
verification_expires DATETIME
```

The link points to `verify_email.php?token=...`.

The endpoint:

1. Hashes the received token.
2. Searches for a matching unverified account.
3. Requires the expiration time to be in the future.
4. Marks the account verified.
5. Clears the token and expiration.
6. Shows a success or invalid-link screen.

## 7. Session and access protection

[`auth.php`](./e_learning_system/auth.php) is the central security helper.

### Secure sessions

`start_secure_session()` configures:

- HttpOnly cookies.
- SameSite `Lax`.
- Secure cookies when HTTPS is enabled.
- PHP session startup.

### CSRF protection

Forms include a generated CSRF token:

```php
csrf_token()
```

POST endpoints verify it with:

```php
verify_csrf_token(...)
```

Important forms protected by CSRF include login, signup, enrollment, lesson
completion, quiz submissions, practice submissions, and profile updates.

### Login guard

Protected pages call:

```php
require_login('the-original-page.php');
```

The guard requires both:

- A valid session user ID.
- `email_verified` set in the session.

Visitors are redirected to the fallback login route with a safe return target.
The modal is the normal visitor-facing flow; the server guard remains
necessary because frontend protection alone is not security.

### Safe return URLs

`safe_return_to()` rejects URLs containing an external scheme or host. This
prevents an attacker from using login as an open redirect.

## 8. Course and lesson flow

```text
courses.php
    |
    +--> course_detail.php?id=...
              |
              +--> Public module and lesson preview
              +--> Start learning
              +--> Enroll in course
              +--> Lesson links
                            |
                            +--> Auth modal for visitors
                            +--> lesson.php for verified users
```

Course details show:

- Course title and description.
- Category.
- Modules.
- Ordered lessons.
- Enrollment state.
- Start-learning action.

When a verified learner enrolls:

1. `enroll.php` validates CSRF.
2. The server uses the session user ID, not a frontend user ID.
3. A prepared statement inserts the enrollment.
4. A unique database key prevents duplicate enrollments.

When a lesson is completed:

1. `complete_lesson.php` validates the logged-in session.
2. The lesson ID is validated server-side.
3. A prepared statement records the completion.
4. Dashboard progress can use that record.

## 9. Quiz flow

The normalized quiz system stores:

- Quiz questions.
- Quiz options.
- Correct answer flags.
- Quiz attempts.
- Submitted answers.

Flow:

```text
quiz_list.php
    |
    +--> quiz.php?id=...
              |
              +--> Load questions and options
              +--> Submit selected option IDs
              +--> Validate answers on the server
              +--> Calculate score on the server
              +--> Store attempt and answers
              +--> Display explanations and history
```

The browser never decides the final score. The server loads the correct
answers from MySQL and persists the result.

## 10. Practice problem flow

Practice problems are intentionally not executed as arbitrary user code.

```text
practice.php
    |
    +--> Filter by topic and difficulty
    +--> problem.php?id=...
              |
              +--> Read statement, examples, constraints, and hints
              +--> Submit a text answer
              +--> Compare answer server-side
              +--> Store submission history
```

The practice schema supports:

- Topics.
- Problems.
- Difficulty.
- Tags.
- Problem/tag relationships.
- Submission history.

There is no server-side compiler or code runner. A secure sandbox would be
required before executing arbitrary submitted code.

## 11. Daily challenge and gamification

The daily challenge system provides one challenge per date.

Flow:

1. A verified learner opens `daily_challenge.php`.
2. The challenge for the current date is loaded.
3. The learner submits an answer.
4. The server checks the answer.
5. A unique user/challenge key prevents duplicate attempts.
6. XP is awarded in a transaction when appropriate.
7. Streak data is updated.
8. The result and explanation are displayed.

Gamification includes:

- XP transactions.
- Level calculation.
- Current streak.
- Longest streak.
- Daily challenge rewards.
- Practice and quiz-related activity.
- Leaderboard rankings.

XP, scores, user IDs, and roles are always calculated or loaded server-side.

## 12. Dashboard and recommendations

[`dashboard.php`](./e_learning_system/dashboard.php) combines the learner's
stored data into one workspace:

- Welcome message.
- Enrolled courses.
- Lesson progress.
- XP.
- Level.
- Streak.
- Daily challenge.
- Recent activity.
- Recommended topics.
- Weak topics.

[`recommendations.php`](./e_learning_system/recommendations.php) uses
rule-based personalization, not artificial intelligence. It identifies weak
topics from incorrect quiz and practice activity, then recommends relevant
content that has not already been solved correctly.

## 13. Database overview

The main tables are:

| Table | Stores |
| --- | --- |
| `users` | Accounts, passwords, roles, and email verification state |
| `courses` | Course titles, descriptions, and thumbnails |
| `categories` | Course categories |
| `course_categories` | Course/category relationships |
| `modules` | Ordered course modules |
| `lessons` | Lesson content, videos, and notes |
| `course_enrollments` | User course enrollments |
| `lesson_progress` | Completed lessons |
| `quizzes` | Legacy quiz compatibility data |
| `quiz_questions` | Normalized quiz questions |
| `quiz_options` | Options and correct-answer flags |
| `quiz_attempts` | Quiz scores and attempt metadata |
| `quiz_attempt_answers` | Answers selected during attempts |
| `practice_topics` | Practice topic list |
| `practice_problems` | Problem statements and expected answers |
| `practice_tags` | Problem tags |
| `practice_problem_tags` | Problem/tag relationships |
| `practice_submissions` | Practice answer history |
| `daily_challenges` | Challenge questions and dates |
| `daily_challenge_options` | Challenge answer options |
| `daily_challenge_attempts` | User challenge attempts |
| `xp_transactions` | Server-created XP events |
| `user_learning_stats` | XP, level, and streak state |

Important database rules:

- User email is unique.
- Verification tokens are unique.
- Enrollment pairs are unique.
- A user can only have one daily challenge attempt per challenge.
- Foreign keys protect related course, lesson, and practice data.

## 14. Google OAuth

Google login is optional. The application reads:

```text
GOOGLE_CLIENT_ID
GOOGLE_CLIENT_SECRET
```

These must be configured in the Apache/PHP environment, not committed to the
repository.

The callback URL for the current local installation is:

```text
http://localhost/E-LEARNING-SYSTEM.worktrees/run-locally-setup/e_learning_system/google_auth.php
```

The OAuth flow:

1. The modal requests an OAuth start URL.
2. A random state value is stored in the PHP session.
3. The browser goes to Google.
4. Google returns an authorization code.
5. PHP exchanges the code for a token.
6. PHP requests verified user information.
7. The email is normalized and checked.
8. Existing users are logged in, or a verified Google user is created.

If credentials are not configured, no fake login occurs. The user receives
`Google login setup required.`

## 15. Security checklist

Already implemented:

- Prepared MySQL statements.
- `password_hash()` for new passwords.
- `password_verify()` for hashed passwords.
- Temporary legacy plaintext-password migration.
- Server-side email validation.
- Email normalization.
- Duplicate-email checks.
- CSRF tokens.
- Secure session cookie settings.
- Session ID regeneration after login.
- Server-side protected-page checks.
- Email verification before protected access.
- Safe return URL validation.
- Escaped dynamic HTML output.
- No arbitrary user-code execution.
- Generic database failure messages.
- Server-side XP, score, role, and user ID handling.

When extending the project:

- Never trust hidden form fields for user IDs or roles.
- Never calculate scores only in JavaScript.
- Never print raw SQL errors to visitors.
- Never place OAuth secrets in PHP source or SQL dumps.
- Escape every value printed into HTML.
- Validate all input again on the server.

## 16. How to test manually

### Public browsing

1. Open the homepage while logged out.
2. Open `courses.php`.
3. Open a course detail page.
4. Confirm the pages work without signup.

### Modal signup

1. Click **Create account** or a protected action.
2. Select **Sign up**.
3. Submit an invalid email such as `fake`.
4. Confirm the server displays:

   `Please enter a valid email address.`

5. Submit a valid new email.
6. Confirm the account is created as unverified.
7. Open the development verification link.
8. Confirm the account becomes verified.
9. Log in and confirm the original page opens.

### Login

1. Try an invalid email.
2. Try an empty password.
3. Try a wrong password.
4. Confirm the modal stays open and shows an error.
5. Log in with a verified account.
6. Confirm the requested protected destination opens.

### Protected pages

Test:

- `dashboard.php`
- `profile.php`
- `lesson.php?id=...`
- `quiz.php?id=...`
- `problem.php?id=...`
- `daily_challenge.php`

Each must reject unauthenticated or unverified access.

### Responsive UI

Check the homepage, modal, profile, course detail, and dashboard at:

- Desktop width.
- Tablet width.
- Mobile width.

Confirm there is no horizontal overflow and all buttons remain usable.

## 17. Current limitations and future work

The following items are not fully implemented yet:

- A complete admin management dashboard.
- Persistent remember-me cookie behavior.
- A full password reset flow.
- Production SMTP provider integration.
- A secure sandbox for executing coding submissions.
- Company-specific interview preparation.
- Certificate generation.
- Discussion forums.

The admin role exists in the database and helper functions, but content
management screens still need to be built.

## 18. Recommended development order

For future changes, use this order:

1. Inspect the relevant page and database tables.
2. Reuse helpers from `auth.php` and shared layout components.
3. Add or update the SQL migration.
4. Implement server-side behavior first.
5. Add the HTML/UI changes.
6. Add JavaScript only for interaction and convenience.
7. Escape output and validate all inputs.
8. Run PHP syntax checks.
9. Test logged-out, logged-in, invalid-input, and mobile states.
10. Update this guide when the architecture changes.

## 19. Quick mental model

When debugging a feature, follow this chain:

```text
Browser page
    |
    +--> PHP page/controller
            |
            +--> auth.php session and access rules
            +--> db_config.php MySQL connection
            +--> prepared SQL query
            +--> HTML response
                    |
                    +--> index.css visual styles
                    +--> auth-modal.js interactions
```

For a protected action:

```text
Visitor click
    -> auth-modal.js
    -> auth_action.php
    -> auth.php validation/session
    -> MySQL users table
    -> verification check
    -> safe return URL
    -> requested learning page
```

