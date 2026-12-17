<?php
/**
 * Lesson progress API (students).
 * POST action=complete&lesson_id=N -> marks complete, recalculates course progress, may issue certificate
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
if (!is_post()) json_response(['ok' => false, 'message' => 'Method not allowed.'], 405);
verify_csrf();

$uid = (int) $user['id'];
$lesson = fetch_one('SELECT * FROM lessons WHERE id = ?', [int_post('lesson_id')]);
if (!$lesson) json_response(['ok' => false, 'message' => 'Lesson not found.'], 404);
$courseId = (int) $lesson['course_id'];
$course = get_course($courseId);
$enr = get_enrollment($uid, $courseId);
if (!$enr || $enr['status'] === 'dropped') json_response(['ok' => false, 'message' => 'You are not enrolled in this course.'], 403);

$states = lessons_with_state($course, $uid);
$idx = null;
foreach ($states as $i => $s) if ((int) $s['id'] === (int) $lesson['id']) $idx = $i;
if ($idx === null) json_response(['ok' => false, 'message' => 'Lesson not found.'], 404);
if ($states[$idx]['locked']) json_response(['ok' => false, 'message' => 'Complete the previous lessons first.'], 403);

if (post('action', 'complete') === 'complete') {
    $already = $states[$idx]['completed'];
    q("INSERT INTO lesson_progress (user_id, lesson_id, course_id, status, completed_at, last_viewed_at) VALUES (?,?,?, 'completed', NOW(), NOW())
       ON DUPLICATE KEY UPDATE status = 'completed', completed_at = COALESCE(completed_at, NOW()), last_viewed_at = NOW()",
        [$uid, $lesson['id'], $courseId]);
    if (!$already) log_activity($uid, 'lesson_completed', $courseId, (int) $lesson['id'], 'Completed lesson: ' . $lesson['title']);
    $next = $states[$idx + 1] ?? null;
    q('UPDATE enrollments SET last_lesson_id = ? WHERE id = ?', [$next['id'] ?? $lesson['id'], $enr['id']]);
    $result = recalc_progress($uid, $courseId);
    json_response([
        'ok' => true,
        'message' => $result['newly_completed'] ? 'Congratulations! You completed the course 🎉' : 'Lesson marked as complete.',
        'progress' => $result['progress'],
        'completed' => $result['completed'],
        'newly_completed' => $result['newly_completed'],
        'certificate' => $result['certificate'],
        'certificate_url' => $result['certificate'] ? url('certificates/view.php?code=' . $result['certificate']) : null,
        'next_url' => $next ? url('lessons/learn.php?course_id=' . $courseId . '&lesson_id=' . $next['id']) : null,
    ]);
}
json_response(['ok' => false, 'message' => 'Unknown action.'], 422);
