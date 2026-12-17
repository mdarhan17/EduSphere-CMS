<?php
/**
 * Toggle a bookmark (students). POST course_id=N [lesson_id=N]
 * Without lesson_id it toggles the course wishlist entry.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
if (!is_post()) json_response(['ok' => false, 'message' => 'Method not allowed.'], 405);
verify_csrf();

$uid = (int) $user['id'];
$courseId = int_post('course_id');
$lessonId = int_post('lesson_id') ?: null;

if ($lessonId) {
    $lesson = fetch_one('SELECT id, course_id, title FROM lessons WHERE id = ?', [$lessonId]);
    if (!$lesson) json_response(['ok' => false, 'message' => 'Lesson not found.'], 404);
    $courseId = (int) $lesson['course_id'];
    if (!get_enrollment($uid, $courseId)) json_response(['ok' => false, 'message' => 'Enroll in the course to bookmark lessons.'], 403);
}
$course = fetch_one("SELECT id, title, status FROM courses WHERE id = ?", [$courseId]);
if (!$course || ($course['status'] !== 'published' && !$lessonId)) json_response(['ok' => false, 'message' => 'Course not found.'], 404);

$existing = $lessonId
    ? fetch_value('SELECT id FROM bookmarks WHERE user_id = ? AND course_id = ? AND lesson_id = ?', [$uid, $courseId, $lessonId])
    : fetch_value('SELECT id FROM bookmarks WHERE user_id = ? AND course_id = ? AND lesson_id IS NULL', [$uid, $courseId]);

if ($existing) {
    q('DELETE FROM bookmarks WHERE id = ?', [$existing]);
    json_response(['ok' => true, 'bookmarked' => false, 'message' => $lessonId ? 'Lesson bookmark removed.' : 'Removed from your wishlist.']);
}
q('INSERT INTO bookmarks (user_id, course_id, lesson_id) VALUES (?,?,?)', [$uid, $courseId, $lessonId]);
json_response(['ok' => true, 'bookmarked' => true, 'message' => $lessonId ? 'Lesson bookmarked.' : 'Saved to your wishlist.']);
