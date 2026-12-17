<?php
/**
 * LMS domain logic: course access, progress, certificates, recommendations, streaks, leaderboard.
 */

const COURSE_SELECT = "SELECT c.*, cat.name AS category_name, cat.color AS category_color, cat.icon AS category_icon,
    u.name AS instructor_name, u.avatar AS instructor_avatar, d.name AS department_name,
    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id) AS enrolled_count,
    (SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.course_id = c.id) AS avg_rating,
    (SELECT COUNT(*) FROM reviews r WHERE r.course_id = c.id) AS review_count,
    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count
  FROM courses c
  LEFT JOIN categories cat ON cat.id = c.category_id
  LEFT JOIN departments d ON d.id = c.department_id
  JOIN users u ON u.id = c.instructor_id";

function log_activity(int $userId, string $type, ?int $courseId = null, ?int $refId = null, string $desc = ''): void
{
    try {
        q('INSERT INTO learning_activity (user_id, activity_type, course_id, reference_id, description) VALUES (?,?,?,?,?)',
            [$userId, $type, $courseId, $refId, mb_substr($desc, 0, 255)]);
    } catch (Throwable $e) {
    }
}

function get_course(int $id): ?array
{
    return fetch_one(COURSE_SELECT . ' WHERE c.id = ?', [$id]);
}

function get_enrollment(int $userId, int $courseId): ?array
{
    return fetch_one('SELECT * FROM enrollments WHERE user_id = ? AND course_id = ?', [$userId, $courseId]);
}

/** Can the current user manage (edit) this course? Admin: any; instructor: own. */
function can_manage_course(array $course): bool
{
    $u = current_user();
    if (!$u) return false;
    return $u['role'] === 'admin' || ($u['role'] === 'instructor' && (int) $course['instructor_id'] === (int) $u['id']);
}

/** Load a course the current user may manage, or abort. */
function require_manageable_course(int $courseId): array
{
    require_role('admin', 'instructor');
    $course = get_course($courseId);
    if (!$course) abort(404, 'Course not found.');
    if (!can_manage_course($course)) {
        audit('unauthorized_access', 'course', $courseId, 'Attempted to manage a course owned by another instructor');
        abort(403, 'You can only manage your own courses.');
    }
    return $course;
}

/**
 * Load a course whose content the current user may access.
 * Returns [course, enrollment|null, mode] where mode is 'manage' or 'learn'.
 */
function require_course_access(int $courseId): array
{
    $user = require_login();
    $course = get_course($courseId);
    if (!$course) abort(404, 'Course not found.');
    if (can_manage_course($course)) return [$course, null, 'manage'];
    if ($user['role'] === 'student') {
        $enr = get_enrollment((int) $user['id'], $courseId);
        if ($enr && $enr['status'] !== 'dropped' && in_array($course['status'], ['published', 'archived'], true)) return [$course, $enr, 'learn'];
        flash('info', 'Enroll in this course to access its content.');
        redirect('courses/view.php?id=' . $courseId);
    }
    abort(403, 'You do not have access to this course.');
    return [];
}

/** All lessons of a course in curriculum order, with module info. */
function course_lessons(int $courseId): array
{
    return fetch_all(
        'SELECT l.*, m.title AS module_title, m.sort_order AS module_order
         FROM lessons l JOIN course_modules m ON m.id = l.module_id
         WHERE l.course_id = ? ORDER BY m.sort_order, m.id, l.sort_order, l.id',
        [$courseId]
    );
}

/** Lessons annotated with completed / locked flags for a student (sequential unlocking). */
function lessons_with_state(array $course, int $userId): array
{
    $lessons = course_lessons((int) $course['id']);
    $done = [];
    foreach (fetch_all("SELECT lesson_id FROM lesson_progress WHERE user_id = ? AND course_id = ? AND status = 'completed'", [$userId, $course['id']]) as $r) {
        $done[(int) $r['lesson_id']] = true;
    }
    $firstIncomplete = null;
    foreach ($lessons as $i => $l) {
        if (empty($done[(int) $l['id']])) { $firstIncomplete = $i; break; }
    }
    foreach ($lessons as $i => &$l) {
        $l['completed'] = !empty($done[(int) $l['id']]);
        $l['locked'] = $course['is_sequential'] && !$l['completed'] && $firstIncomplete !== null && $i > $firstIncomplete;
    }
    unset($l);
    return $lessons;
}

/** Group a flat lesson list by module. */
function group_by_module(array $lessons, int $courseId): array
{
    $modules = [];
    foreach (fetch_all('SELECT * FROM course_modules WHERE course_id = ? ORDER BY sort_order, id', [$courseId]) as $m) {
        $m['lessons'] = [];
        $modules[(int) $m['id']] = $m;
    }
    foreach ($lessons as $l) {
        if (isset($modules[(int) $l['module_id']])) $modules[(int) $l['module_id']]['lessons'][] = $l;
    }
    return array_values($modules);
}

/**
 * Recalculate a student's course progress; completes the course and issues a certificate when done.
 * @return array{progress:int, completed:bool, certificate:?string, newly_completed:bool}
 */
function recalc_progress(int $userId, int $courseId): array
{
    $enr = get_enrollment($userId, $courseId);
    if (!$enr) return ['progress' => 0, 'completed' => false, 'certificate' => null, 'newly_completed' => false];

    $total = (int) fetch_value('SELECT COUNT(*) FROM lessons WHERE course_id = ?', [$courseId]);
    $done = (int) fetch_value("SELECT COUNT(*) FROM lesson_progress lp JOIN lessons l ON l.id = lp.lesson_id
                               WHERE lp.user_id = ? AND lp.course_id = ? AND lp.status = 'completed'", [$userId, $courseId]);
    $pct = $total > 0 ? (int) floor($done * 100 / $total) : 0;

    $quizzesOk = true;
    if (setting('certificate_requires_quizzes', '0') === '1') {
        $pending = (int) fetch_value(
            "SELECT COUNT(*) FROM quizzes qz WHERE qz.course_id = ? AND qz.status = 'published'
             AND NOT EXISTS (SELECT 1 FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.user_id = ? AND a.passed = 1)",
            [$courseId, $userId]
        );
        $quizzesOk = $pending === 0;
    }

    $complete = $total > 0 && $done >= $total && $quizzesOk;
    $newly = false;
    $code = null;
    if ($complete && $enr['status'] !== 'completed') {
        q("UPDATE enrollments SET progress = 100, status = 'completed', completed_at = NOW() WHERE id = ?", [$enr['id']]);
        $newly = true;
        $course = fetch_one('SELECT title FROM courses WHERE id = ?', [$courseId]);
        log_activity($userId, 'course_completed', $courseId, null, 'Completed course: ' . ($course['title'] ?? ''));
        notify($userId, 'course', 'Course completed! 🎉', 'Congratulations on completing "' . ($course['title'] ?? '') . '".', 'student/certificates.php');
    } elseif (!$complete && $enr['status'] === 'completed') {
        // new lessons were added after completion: keep completion but reflect real progress
        q('UPDATE enrollments SET progress = ? WHERE id = ?', [min($pct, 100), $enr['id']]);
    } elseif (!$complete) {
        q('UPDATE enrollments SET progress = ? WHERE id = ?', [min($pct, 99), $enr['id']]);
    }
    if ($complete) $code = issue_certificate($userId, $courseId);

    return ['progress' => $complete ? 100 : min($pct, 99), 'completed' => $complete, 'certificate' => $code, 'newly_completed' => $newly];
}

function generate_certificate_code(): string
{
    do {
        $code = 'CMS-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 4) . '-' . substr(bin2hex(random_bytes(4)), 0, 4));
    } while (fetch_value('SELECT 1 FROM certificates WHERE certificate_code = ?', [$code]));
    return $code;
}

/** Issue (or return existing) certificate; returns the certificate code. */
function issue_certificate(int $userId, int $courseId): string
{
    $existing = fetch_one('SELECT certificate_code FROM certificates WHERE user_id = ? AND course_id = ?', [$userId, $courseId]);
    if ($existing) return $existing['certificate_code'];
    $enr = get_enrollment($userId, $courseId);
    $code = generate_certificate_code();
    q('INSERT INTO certificates (certificate_code, user_id, course_id, enrollment_id, issued_at) VALUES (?,?,?,?,NOW())',
        [$code, $userId, $courseId, $enr['id'] ?? null]);
    $course = fetch_one('SELECT title FROM courses WHERE id = ?', [$courseId]);
    notify($userId, 'certificate', 'Certificate issued', 'Your certificate for "' . ($course['title'] ?? '') . '" is ready to download.', 'certificates/view.php?code=' . $code);
    log_activity($userId, 'certificate', $courseId, null, 'Earned certificate ' . $code);
    audit('certificate_issued', 'certificate', null, $code . ' for user #' . $userId, $userId);
    return $code;
}

/** Enrol a student (validations included). Returns [ok, message]. */
function enroll_student(int $userId, array $course, string $paymentStatus = 'free', float $amount = 0, ?string $ref = null): array
{
    if ($course['status'] !== 'published') return [false, 'This course is not open for enrollment.'];
    if (get_enrollment($userId, (int) $course['id'])) return [false, 'You are already enrolled in this course.'];
    if ((int) $course['max_students'] > 0 && (int) fetch_value('SELECT COUNT(*) FROM enrollments WHERE course_id = ?', [$course['id']]) >= (int) $course['max_students']) {
        return [false, 'Sorry, this course has reached its enrollment limit.'];
    }
    q('INSERT INTO enrollments (user_id, course_id, payment_status, amount_paid, payment_ref) VALUES (?,?,?,?,?)',
        [$userId, $course['id'], $paymentStatus, $amount, $ref]);
    $student = fetch_one('SELECT name FROM users WHERE id = ?', [$userId]);
    notify($userId, 'enrollment', 'Enrollment confirmed', 'You are now enrolled in "' . $course['title'] . '". Happy learning!', 'lessons/learn.php?course_id=' . $course['id']);
    notify((int) $course['instructor_id'], 'enrollment', 'New student enrolled', ($student['name'] ?? 'A student') . ' enrolled in "' . $course['title'] . '".', 'instructor/students.php?course_id=' . $course['id']);
    log_activity($userId, 'enrolled', (int) $course['id'], null, 'Enrolled in ' . $course['title']);
    audit('enroll', 'course', $course['id'], 'Student #' . $userId . ' enrolled', $userId);
    return [true, 'You are now enrolled in "' . $course['title'] . '".'];
}

/** Record a course page view (recently viewed). */
function record_course_view(int $userId, int $courseId): void
{
    q('INSERT INTO course_views (user_id, course_id, viewed_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE viewed_at = NOW(), view_count = view_count + 1', [$userId, $courseId]);
}

/** Personalised recommendations based on interests, enrollments, bookmarks and views. */
function recommended_courses(int $userId, int $limit = 4): array
{
    $scores = [];
    $add = function ($catId, $pts) use (&$scores) {
        if ($catId) $scores[(int) $catId] = ($scores[(int) $catId] ?? 0) + $pts;
    };
    foreach (fetch_all('SELECT c.category_id, COUNT(*) n FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE e.user_id = ? GROUP BY c.category_id', [$userId]) as $r) $add($r['category_id'], 3 * $r['n']);
    foreach (fetch_all('SELECT c.category_id, COUNT(*) n FROM bookmarks b JOIN courses c ON c.id = b.course_id WHERE b.user_id = ? GROUP BY c.category_id', [$userId]) as $r) $add($r['category_id'], 2 * $r['n']);
    foreach (fetch_all('SELECT c.category_id, SUM(v.view_count) n FROM course_views v JOIN courses c ON c.id = v.course_id WHERE v.user_id = ? GROUP BY c.category_id', [$userId]) as $r) $add($r['category_id'], min(5, (int) $r['n']));
    $interests = (string) fetch_value('SELECT interests FROM student_profiles WHERE user_id = ?', [$userId]);
    foreach (array_filter(array_map('intval', explode(',', $interests))) as $cid) $add($cid, 4);

    $courses = fetch_all(COURSE_SELECT . " WHERE c.status = 'published' AND c.id NOT IN (SELECT course_id FROM enrollments WHERE user_id = ?)", [$userId]);
    foreach ($courses as &$c) {
        $c['_score'] = ($scores[(int) $c['category_id']] ?? 0) * 10 + (int) $c['enrolled_count'] + (float) $c['avg_rating'];
        $c['_reason'] = isset($scores[(int) $c['category_id']]) ? 'Based on your interest in ' . $c['category_name'] : 'Popular with learners';
    }
    unset($c);
    usort($courses, fn($a, $b) => $b['_score'] <=> $a['_score']);
    return array_slice($courses, 0, $limit);
}

/** Current and longest learning streak (consecutive days with learning activity). */
function learning_streak(int $userId): array
{
    $dates = array_column(fetch_all("SELECT DISTINCT DATE(created_at) d FROM learning_activity WHERE user_id = ? AND activity_type <> 'login' ORDER BY d DESC LIMIT 400", [$userId]), 'd');
    $current = 0;
    $longest = 0;
    if ($dates) {
        $today = new DateTime('today');
        $first = new DateTime($dates[0]);
        $gap = (int) $today->diff($first)->days;
        if ($gap <= 1) {
            $expect = clone $first;
            foreach ($dates as $d) {
                if ($d === $expect->format('Y-m-d')) { $current++; $expect->modify('-1 day'); } else break;
            }
        }
        $run = 1;
        $longest = 1;
        for ($i = 1; $i < count($dates); $i++) {
            $diff = (int) (new DateTime($dates[$i - 1]))->diff(new DateTime($dates[$i]))->days;
            $run = $diff === 1 ? $run + 1 : 1;
            $longest = max($longest, $run);
        }
    }
    $week = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i day"));
        $week[] = ['date' => $d, 'label' => date('D', strtotime($d)), 'active' => in_array($d, $dates, true)];
    }
    return ['current' => $current, 'longest' => max($longest, $current), 'week' => $week];
}

/** Leaderboard rows: points from lessons, quizzes, assignments and certificates. */
function leaderboard(int $limit = 20, ?int $departmentId = null): array
{
    $params = [];
    $where = "u.role = 'student' AND u.status = 'active'";
    if ($departmentId) { $where .= ' AND sp.department_id = ?'; $params[] = $departmentId; }
    $params[] = $limit;
    return fetch_all(
        "SELECT u.id, u.name, u.avatar, d.name AS department,
            COALESCE(lp.cnt,0) AS lessons, COALESCE(cert.cnt,0) AS certificates, COALESCE(qz.cnt,0) AS quizzes,
            ROUND(COALESCE(lp.cnt,0) * 10 + COALESCE(qz.pts,0) + COALESCE(asg.pts,0) + COALESCE(cert.cnt,0) * 100) AS points
         FROM users u
         LEFT JOIN student_profiles sp ON sp.user_id = u.id
         LEFT JOIN departments d ON d.id = sp.department_id
         LEFT JOIN (SELECT user_id, COUNT(*) cnt FROM lesson_progress WHERE status = 'completed' GROUP BY user_id) lp ON lp.user_id = u.id
         LEFT JOIN (SELECT user_id, SUM(best) / 2 pts, COUNT(*) cnt FROM
                      (SELECT user_id, quiz_id, MAX(percentage) best FROM quiz_attempts WHERE status = 'submitted' GROUP BY user_id, quiz_id) t
                    GROUP BY user_id) qz ON qz.user_id = u.id
         LEFT JOIN (SELECT s.user_id, SUM(s.marks / a.max_marks * 30) pts FROM assignment_submissions s
                      JOIN assignments a ON a.id = s.assignment_id WHERE s.status = 'graded' GROUP BY s.user_id) asg ON asg.user_id = u.id
         LEFT JOIN (SELECT user_id, COUNT(*) cnt FROM certificates WHERE status = 'valid' GROUP BY user_id) cert ON cert.user_id = u.id
         WHERE $where
         ORDER BY points DESC, u.name ASC
         LIMIT ?",
        $params
    );
}

/** Instructor course id list (for scoping queries). */
function instructor_course_ids(int $instructorId): array
{
    return array_map('intval', array_column(fetch_all('SELECT id FROM courses WHERE instructor_id = ?', [$instructorId]), 'id'));
}

/** Build "IN (?,?,?)" placeholder string. */
function in_placeholders(array $items): string
{
    return $items ? implode(',', array_fill(0, count($items), '?')) : 'NULL';
}

/** Student ids enrolled in a course (active or completed). */
function course_student_ids(int $courseId): array
{
    return array_map('intval', array_column(fetch_all("SELECT user_id FROM enrollments WHERE course_id = ? AND status <> 'dropped'", [$courseId]), 'user_id'));
}

/** Convert a YouTube / Vimeo URL to an embeddable URL; null for direct video files. */
function video_embed_url(?string $url): ?string
{
    if (!$url) return null;
    if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([\w-]{11})~', $url, $m)) {
        return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?rel=0';
    }
    if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) return 'https://player.vimeo.com/video/' . $m[1];
    return null;
}

/** WHERE clause + params selecting announcements (alias a) visible to a user. */
function announcement_scope(array $user): array
{
    return match ($user['role']) {
        'admin' => ['1=1', []],
        'instructor' => ["((a.course_id IS NULL AND a.audience IN ('all','instructors')) OR a.course_id IN (SELECT id FROM courses WHERE instructor_id = ?))", [(int) $user['id']]],
        default => ["((a.course_id IS NULL AND a.audience IN ('all','students')) OR a.course_id IN (SELECT course_id FROM enrollments WHERE user_id = ? AND status <> 'dropped'))", [(int) $user['id']]],
    };
}

/** WHERE clause + params selecting courses (alias c) whose content a user may see. */
function course_scope(array $user): array
{
    return match ($user['role']) {
        'admin' => ['1=1', []],
        'instructor' => ['c.instructor_id = ?', [(int) $user['id']]],
        default => ["c.id IN (SELECT course_id FROM enrollments WHERE user_id = ? AND status <> 'dropped')", [(int) $user['id']]],
    };
}

/** Create "due soon" reminders (once per assignment) for unsubmitted work due within 48 hours. */
function send_due_reminders(int $userId): void
{
    $due = fetch_all("SELECT a.id, a.title, a.due_date, c.title AS course FROM assignments a
        JOIN enrollments e ON e.course_id = a.course_id AND e.user_id = ? AND e.status = 'active'
        JOIN courses c ON c.id = a.course_id
        LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.user_id = ?
        WHERE s.id IS NULL AND a.due_date BETWEEN NOW() AND NOW() + INTERVAL 48 HOUR", [$userId, $userId]);
    foreach ($due as $a) {
        $link = 'assignments/view.php?id=' . $a['id'];
        if (!fetch_value("SELECT 1 FROM notifications WHERE user_id = ? AND type = 'assignment' AND link = ? AND title LIKE 'Reminder%'", [$userId, $link])) {
            notify($userId, 'assignment', 'Reminder: assignment due soon', '"' . $a['title'] . '" (' . $a['course'] . ') is due ' . time_ago($a['due_date']) . '.', $link);
        }
    }
}

function unread_notification_count(): int
{
    return is_logged_in() ? (int) fetch_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [user_id()]) : 0;
}
