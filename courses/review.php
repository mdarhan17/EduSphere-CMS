<?php
/** Create / update / delete a course review (enrolled students). */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
if (!is_post()) redirect('courses/index.php');
verify_csrf();

$cid = int_post('course_id');
$course = get_course($cid) ?? abort(404, 'Course not found.');
$enr = get_enrollment((int) $user['id'], $cid);
if (!$enr) abort(403, 'Only enrolled students can review this course.');

if (post('action') === 'delete') {
    q('DELETE FROM reviews WHERE course_id = ? AND user_id = ?', [$cid, $user['id']]);
    flash('success', 'Your review was deleted.');
    redirect('courses/view.php?id=' . $cid . '#reviews');
}

$rating = int_post('rating');
$comment = mb_substr(post('comment'), 0, 1500);
if ($rating < 1 || $rating > 5) {
    flash('error', 'Please select a rating between 1 and 5 stars.');
    redirect('courses/view.php?id=' . $cid . '#reviews');
}
$exists = fetch_value('SELECT id FROM reviews WHERE course_id = ? AND user_id = ?', [$cid, $user['id']]);
q('INSERT INTO reviews (course_id, user_id, rating, comment) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)',
    [$cid, $user['id'], $rating, $comment ?: null]);
if (!$exists) {
    notify((int) $course['instructor_id'], 'review', 'New ' . $rating . '-star review', $user['name'] . ' reviewed "' . $course['title'] . '".', 'courses/view.php?id=' . $cid . '#reviews');
    log_activity((int) $user['id'], 'review', $cid, null, 'Reviewed ' . $course['title']);
}
flash('success', $exists ? 'Your review was updated.' : 'Thanks for your review!');
redirect('courses/view.php?id=' . $cid . '#reviews');
