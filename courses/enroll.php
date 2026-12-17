<?php
/** Enroll in / drop a course (students). POST course_id, action=enroll|drop */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
if (!is_post()) redirect('courses/index.php');
verify_csrf();

$course = get_course(int_post('course_id')) ?? abort(404, 'Course not found.');
$cid = (int) $course['id'];

if (post('action') === 'drop') {
    $enr = get_enrollment((int) $user['id'], $cid);
    if ($enr && $enr['status'] !== 'completed') {
        q("UPDATE enrollments SET status = 'dropped' WHERE id = ?", [$enr['id']]);
        log_activity((int) $user['id'], 'dropped', $cid, null, 'Dropped ' . $course['title']);
        audit('course_dropped', 'course', $cid, 'Student dropped course');
        flash('success', 'You have left "' . $course['title'] . '". You can re-join any time.');
    }
    redirect('student/my_courses.php');
}

// Re-join a previously dropped course
$existing = get_enrollment((int) $user['id'], $cid);
if ($existing && $existing['status'] === 'dropped') {
    q("UPDATE enrollments SET status = 'active' WHERE id = ?", [$existing['id']]);
    flash('success', 'Welcome back! Your previous progress has been restored.');
    redirect('lessons/learn.php?course_id=' . $cid);
}

if ((float) $course['price'] > 0) {
    redirect('courses/checkout.php?course_id=' . $cid);
}

[$ok, $msg] = enroll_student((int) $user['id'], $course);
flash($ok ? 'success' : 'error', $msg);
redirect($ok ? 'lessons/learn.php?course_id=' . $cid : 'courses/view.php?id=' . $cid);
