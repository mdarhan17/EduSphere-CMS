# EduSphere CMS — Course Management System
### Complete Learning & Academic Management Platform

A full-featured, LMS-style Course Management System built with **PHP 8, MySQL, vanilla JavaScript (ES6+), Chart.js and Lucide icons**. It has three role-based dashboards (Admin, Instructor, Student), a modern SaaS-style interface with light and dark themes, and real database-driven analytics throughout. It's designed as a major-level BCA / MCA final-year project.

> **Quick start:** copy the folder to `C:\xampp\htdocs\cms`, import `database/database.sql` in phpMyAdmin, then open **http://localhost/cms**. The full guide is in [INSTALL.md](INSTALL.md).

---

## Demo login credentials

| Role | Email | Password |
|---|---|---|
| **Admin** | `admin@cms.test` | `Admin@123` |
| **Instructor** | `instructor@cms.test` | `Instructor@123` |
| **Student** | `student@cms.test` | `Student@123` |
| Other demo users (5 instructors, 39 students) | see the *Students / Instructors* pages | `Password@123` |

The login page has one-click **Admin / Instructor / Student** demo buttons.
`lakshmi.p@cms.test` is an instructor waiting for approval, so you can demonstrate the approval workflow with that account.

---

## Feature overview

### Authentication & roles
- Student and instructor registration. Instructors need admin approval, and this can be switched off in Settings.
- Login with bcrypt password hashing, automatic re-hashing and brute-force throttling (5 failed attempts in 15 minutes locks login for that IP).
- Forgot / reset password using a single-use token that expires after 60 minutes and is stored as a SHA-256 hash. In development mode the reset link is shown on screen because XAMPP has no mail server.
- Profile management, profile picture upload, change password and a theme preference.
- Account activation and deactivation (AJAX toggle), session idle timeout, session ID regeneration and a CSRF-protected logout.

### Admin dashboard
- Live statistics: students, instructors, courses, enrollments, active courses, completions, certificates, rating and revenue.
- Charts loaded over AJAX from `api/charts.php`: enrollment trends, monthly registrations, course popularity, category distribution and a 14-day platform activity chart.
- Management screens for **students, instructors, courses (approve / reject with feedback / publish / archive / feature), categories, departments, course materials, announcements, reviews, certificates (revoke / restore / manual issue), student progress, reports, audit logs and system settings** (including maintenance mode).

### Course management
- Title, short and full description, thumbnail and banner, category, department, level, duration, price (free or paid), learning objectives, prerequisites, enrollment limit and sequential unlocking.
- Status workflow: **Draft → Pending review → Published → Archived**.
- Catalog with search, filters (category, level, price, rating), sorting and pagination.
- Ratings and reviews, related courses, a wishlist and recently viewed courses.
- A paid-course checkout that is ready for a payment gateway. Plug your gateway into `process_payment()` in `courses/checkout.php`.

### Instructor dashboard
- Course builder with a **modules → lessons curriculum editor** (reorder, edit, delete).
- Lessons can be **video** (MP4 upload with secure streaming and seeking, or a YouTube / Vimeo / MP4 link), **document** (PDF, DOC, PPT and more) or **rich text** (sanitised HTML with code samples).
- Course materials upload, assignments, quizzes, enrolled students, per-student progress drill-down, grading, announcements, discussions and analytics (enrollment trends, completion, quiz performance, grade distribution and a lesson engagement funnel).

### Student dashboard
- Personalised dashboard: continue learning, a **learning streak** calendar, progress and activity charts, upcoming assignments, announcements, a leaderboard snippet, **recommendations** (based on interests, enrollments, wishlist and views) and recently viewed courses.
- Learning player: sequential unlocking, resume from the last lesson, mark complete over AJAX, completion percentage, lesson bookmarks, downloadable resources, and per-course quizzes and assignments in the sidebar.
- My Courses (in progress / completed), quiz history with a score trend, assignment tracker (upcoming / overdue / submitted / graded), certificates, leaderboard, a learning activity timeline and heat-map, and a wishlist.

### Assignments
- Instructions, deadline, maximum marks, attachment, and optional late submissions (flagged as late).
- Text and/or file submission, resubmission before grading, a "return for revision" option, marks and feedback, and reminders (automatic within 48 hours of the deadline, plus a manual "remind non-submitters" button).

### Quiz & examination system
- MCQ and True/False questions, points per question, explanations, time limits (a server-enforced timer with auto-submit), attempt limits, optional shuffling and pass percentage.
- Automatic evaluation, pass/fail, attempt history, a detailed answer review, the class average, and instructor **result analysis** (score distribution and per-question item difficulty).

### Certificates
- Issued automatically when every lesson is completed. They can optionally also require passing all quizzes (a setting).
- Unique ID (`CMS-YYYY-XXXX-XXXX`), student, course, instructor, completion date and signatory.
- A designed HTML certificate (printable), a **real PDF download** made by a built-in dependency-free PDF writer, and a **public verification page**.

### Communication
- Platform-wide and course announcements (pinning, audience, notifications).
- Course discussion boards with threads, replies, pin / resolve and moderation.
- A notification center with a dropdown, read / unread tracking, AJAX polling and "mark all read". Events covered: enrollment, grades, quizzes, certificates, replies, approvals and reminders.

### Analytics & reporting
- Eight report types: enrollments, course performance, instructor activity, student progress, quiz performance, assignment performance, completion statistics and student registrations.
- **Date-range filters**, course filter, quick ranges, visual summaries, and **CSV export** (Excel-friendly UTF-8), **PDF export** and print-friendly layouts.

### Advanced features
- Recommendations, wishlist and bookmarks, learning streaks, leaderboard (points from lessons, quizzes, assignments and certificates), recently viewed courses, progress visualisation, notification center, **global search** with keyboard shortcut `/` and live AJAX results, and **dark / light mode** (remembered per user).

---

## Technology stack

| Layer | Technology |
|---|---|
| Frontend | HTML5, CSS3 (custom design system, no framework), JavaScript ES6+, Fetch API |
| Backend | PHP 8.0+ (tested on 8.3), PDO, sessions |
| Database | MySQL 5.7+ / MariaDB 10.4+ (XAMPP) |
| Charts | Chart.js 4 (bundled locally) |
| Icons | Lucide (bundled locally) |
| Fonts | Inter and Plus Jakarta Sans (self-hosted, so the project works **offline**) |
| Server | Apache (XAMPP) |

No Composer packages, CDNs or build steps are needed. Everything runs offline in a college lab.

---

## Project structure

```
cms/
├── index.php              Landing page (public)
├── dashboard.php          Redirects to the role dashboard
├── profile.php            Profile, avatar, password, theme
├── notifications.php      Notification center
├── announcements.php      Platform & course announcements
├── search.php             Global search results
├── download.php           Secure, permission-checked file downloads
├── config/                config.php (settings), database.php (PDO helpers)
├── includes/              bootstrap, auth, helpers, LMS logic, layout parts, PDF writer
├── auth/                  login, register, logout, forgot / reset password
├── admin/                 dashboard, users, courses, categories, departments, materials,
│                          progress, certificates, reviews, audit logs, settings
├── instructor/            dashboard, my courses, students, analytics
├── student/               dashboard, my courses, bookmarks, certificates, leaderboard, activity
├── courses/               catalog, details, form, enroll, checkout, review, materials, discussions
├── lessons/               learning player, curriculum builder, secure video streaming
├── assignments/           list, student submission, instructor grading
├── quizzes/               list, question manager, take quiz, result, result analysis
├── certificates/          HTML view, PDF download, public verification
├── reports/               reports with CSV / PDF / print export
├── api/                   AJAX endpoints: notifications, search, bookmarks, lesson progress,
│                          charts, theme, user status
├── assets/css|js|images   design system, app scripts, images
├── assets/vendor/         Chart.js, Lucide, fonts (offline)
├── uploads/               avatars, course images, lesson files, materials, assignments, submissions
├── database/              database.sql (schema + demo data), schema.sql (schema only)
└── tests/                 smoke_test.php (automated CLI smoke test)
```

---

## Database

`database/database.sql` creates the **`cms_lms`** database with **29 normalised InnoDB tables**. They have primary and foreign keys (`CASCADE` / `SET NULL` / `RESTRICT` as appropriate), unique constraints, indexes (including FULLTEXT on courses) and CHECK constraints.

`users, student_profiles, instructor_profiles, password_resets, departments, categories, courses, course_modules, lessons, lesson_progress, enrollments, course_materials, assignments, assignment_submissions, quizzes, quiz_questions, quiz_options, quiz_attempts, quiz_answers, certificates, reviews, announcements, notifications, discussions, bookmarks, course_views, learning_activity, audit_logs, settings`

The demo data includes 47 users, 15 courses, 135 lessons, 132 enrollments, 823 lesson-progress records, quizzes with attempts, assignments with graded submissions, certificates, reviews, discussions and notifications. **All demo timestamps are relative to `NOW()`**, so charts, streaks and deadlines look current whenever you import the database.

---

## Configuration

Edit `config/config.php`:

| Constant | Purpose |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Database connection (XAMPP default: root with no password) |
| `APP_ENV` | `development` shows reset links and errors; use `production` on a live server |
| `APP_TIMEZONE` | Default `Asia/Kolkata` |
| `BASE_URL_OVERRIDE` | Leave empty; the base URL is auto-detected for any sub-folder |
| `SESSION_IDLE_TIMEOUT`, `LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCK_MINUTES` | Session and brute-force settings |
| `MAX_UPLOAD_MB`, `MAX_IMAGE_MB` | Upload size limits (also raise `upload_max_filesize` / `post_max_size` in php.ini) |

Platform name, tagline, currency, registration rules, maintenance mode, the quiz pass mark and the certificate signatory are managed in **Admin → Settings**.

---

## Security

- **PDO prepared statements** everywhere, with typed parameter binding and emulation off.
- **Password hashing** with `password_hash` / `password_verify` and automatic re-hashing.
- **CSRF tokens** on every POST form and AJAX call (`X-CSRF-Token` header).
- **XSS prevention**: all output is escaped with `htmlspecialchars`, and instructor lesson HTML goes through a DOM-based whitelist sanitiser.
- **Validated uploads**: extension whitelist, MIME check with `finfo`, image verification, size limits, random file names, script execution disabled in `/uploads`, and private folders served only through `download.php` / `stream.php` after an access check.
- **Role-based authorization** on every page and endpoint, plus **ownership checks**. Instructors can only manage their own courses, and students only see content for courses they're enrolled in. Unauthorized attempts are written to the audit log.
- **Secure sessions**: HttpOnly, SameSite=Lax, strict mode, ID regeneration on login, idle timeout and an account-status re-check on every request.
- Login throttling, security headers (X-Frame-Options, nosniff, Referrer-Policy), `.htaccess` deny rules for `config/`, `includes/` and `database/`, and a full **audit log**.

---

## Testing

See **[TESTING.md](TESTING.md)** for the automated smoke test (`php tests/smoke_test.php http://localhost/cms`) and a step-by-step manual test plan for each role.

---

## Customisation notes

- **Email:** password reset calls PHP `mail()`. To send real mail, configure SMTP (for example sendmail in XAMPP, or PHPMailer) and set `APP_ENV` to `production`.
- **Payments:** replace `process_payment()` in `courses/checkout.php` with Razorpay, Stripe, PayU or similar.
- **Branding:** change the platform name in Settings and the palette variables at the top of `assets/css/app.css`.

## Troubleshooting

| Problem | Fix |
|---|---|
| "Cannot connect to the database" | Start MySQL in XAMPP, import `database/database.sql`, and check the credentials in `config/config.php` |
| Uploads fail for large videos | Raise `upload_max_filesize` and `post_max_size` in `C:\xampp\php\php.ini`, then restart Apache |
| "File content does not match its extension" | Enable `extension=fileinfo` in php.ini (it's on by default in XAMPP) |
| Icons or charts are missing | Check that `assets/vendor/` was copied fully |
| Styles look stale after an update | Hard refresh (Ctrl + F5) |

## Credits

Chart.js (MIT), Lucide icons (ISC), and the Inter and Plus Jakarta Sans fonts (SIL Open Font License). The demo video and PDF content was generated for this project.
