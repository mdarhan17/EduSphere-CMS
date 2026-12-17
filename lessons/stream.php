<?php
/**
 * Secure video streaming with HTTP Range support (seeking) for uploaded lesson videos.
 * Access: course manager, or an enrolled student for whom the lesson is unlocked.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$lesson = fetch_one('SELECT * FROM lessons WHERE id = ?', [int_get('id')]) ?? abort(404, 'Lesson not found.');
[$course, $enr, $mode] = require_course_access((int) $lesson['course_id']);
if ($mode === 'learn') {
    foreach (lessons_with_state($course, (int) $user['id']) as $st) {
        if ((int) $st['id'] === (int) $lesson['id'] && $st['locked']) abort(403, 'This lesson is locked.');
    }
}
$path = $lesson['file_path'] ? realpath(UPLOAD_PATH . '/' . $lesson['file_path']) : false;
if (!$path || !str_starts_with($path, realpath(UPLOAD_PATH)) || !is_file($path)) abort(404, 'Video file not found.');
session_write_close(); // don't block other requests while streaming

$size = filesize($path);
$mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) { 'webm' => 'video/webm', 'mov' => 'video/quicktime', default => 'video/mp4' };
$start = 0;
$end = $size - 1;
while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: inline');

if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int) $m[2]); }
    else { $start = (int) $m[1]; if ($m[2] !== '') $end = min((int) $m[2], $size - 1); }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
$length = $end - $start + 1;
header('Content-Length: ' . $length);
$fp = fopen($path, 'rb');
fseek($fp, $start);
$chunk = 8192 * 16;
while ($length > 0 && !feof($fp) && !connection_aborted()) {
    $read = min($chunk, $length);
    echo fread($fp, $read);
    flush();
    $length -= $read;
}
fclose($fp);
exit;
