<?php
/**
 * Secure file downloads: every file is authorised against course access before streaming.
 * download.php?type=material|lesson|assignment|submission&id=N[&inline=1]
 */
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$type = get('type');
$id = int_get('id');
$inline = get('inline') === '1';

switch ($type) {
    case 'material':
        $m = fetch_one('SELECT * FROM course_materials WHERE id = ?', [$id]) ?? abort(404, 'Material not found.');
        require_course_access((int) $m['course_id']);
        if (!$inline) q('UPDATE course_materials SET downloads = downloads + 1 WHERE id = ?', [$id]);
        if ($user['role'] === 'student' && !$inline) log_activity((int) $user['id'], 'download', (int) $m['course_id'], $id, 'Downloaded ' . $m['title']);
        send_file($m['file_path'], $m['file_name'], $inline);
        break;

    case 'lesson':
        $l = fetch_one('SELECT * FROM lessons WHERE id = ?', [$id]) ?? abort(404, 'Lesson not found.');
        [$course, $enr, $mode] = require_course_access((int) $l['course_id']);
        if (!$l['file_path']) abort(404, 'This lesson has no attached file.');
        if ($mode === 'learn') {
            foreach (lessons_with_state($course, (int) $user['id']) as $st) {
                if ((int) $st['id'] === $id && $st['locked']) abort(403, 'Complete the previous lessons to unlock this resource.');
            }
        }
        send_file($l['file_path'], $l['file_name'] ?: basename($l['file_path']), $inline);
        break;

    case 'assignment':
        $a = fetch_one('SELECT * FROM assignments WHERE id = ?', [$id]) ?? abort(404, 'Assignment not found.');
        require_course_access((int) $a['course_id']);
        if (!$a['attachment']) abort(404, 'No attachment for this assignment.');
        send_file($a['attachment'], $a['attachment_name'] ?: basename($a['attachment']), $inline);
        break;

    case 'submission':
        $s = fetch_one('SELECT s.*, a.course_id FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id WHERE s.id = ?', [$id]) ?? abort(404, 'Submission not found.');
        $course = get_course((int) $s['course_id']);
        if ((int) $s['user_id'] !== (int) $user['id'] && !can_manage_course($course)) {
            audit('unauthorized_access', 'submission', $id, 'Attempted to download another student\'s submission');
            abort(403, 'You cannot access this submission.');
        }
        if (!$s['file_path']) abort(404, 'No file attached to this submission.');
        send_file($s['file_path'], $s['file_name'] ?: basename($s['file_path']), $inline);
        break;

    default:
        abort(404, 'Unknown download type.');
}
