<?php
/**
 * Analytics datasets for Chart.js — built live from MySQL.
 * GET ?scope=admin | instructor[&course_id=N]
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('admin', 'instructor');
$scope = get('scope', $user['role']);
if ($scope === 'admin' && $user['role'] !== 'admin') json_response(['ok' => false, 'message' => 'Forbidden.'], 403);

/** Build N month buckets ending this month. */
function month_buckets(int $n): array
{
    $out = [];
    for ($i = $n - 1; $i >= 0; $i--) {
        $ts = strtotime(date('Y-m-01') . " -$i month");
        $out[date('Y-m', $ts)] = date('M y', $ts);
    }
    return $out;
}

function series(array $buckets, array $rows, string $keyCol = 'm', string $valCol = 'n'): array
{
    $map = array_column($rows, $valCol, $keyCol);
    return array_map(fn($k) => (int) ($map[$k] ?? 0), array_keys($buckets));
}

$charts = [];
$months = month_buckets(12);
$from = array_key_first($months) . '-01';

if ($scope === 'admin') {
    $charts['registrations'] = [
        'labels' => array_values($months),
        'datasets' => [
            ['label' => 'Students', 'data' => series($months, fetch_all("SELECT DATE_FORMAT(created_at,'%Y-%m') m, COUNT(*) n FROM users WHERE role='student' AND created_at >= ? GROUP BY m", [$from]))],
            ['label' => 'Instructors', 'data' => series($months, fetch_all("SELECT DATE_FORMAT(created_at,'%Y-%m') m, COUNT(*) n FROM users WHERE role='instructor' AND created_at >= ? GROUP BY m", [$from])), 'color' => '#7c5cf6'],
        ],
    ];
    $charts['enrollments'] = [
        'labels' => array_values($months),
        'datasets' => [
            ['label' => 'Enrollments', 'data' => series($months, fetch_all("SELECT DATE_FORMAT(enrolled_at,'%Y-%m') m, COUNT(*) n FROM enrollments WHERE enrolled_at >= ? GROUP BY m", [$from]))],
            ['label' => 'Completions', 'data' => series($months, fetch_all("SELECT DATE_FORMAT(completed_at,'%Y-%m') m, COUNT(*) n FROM enrollments WHERE completed_at >= ? GROUP BY m", [$from])), 'color' => '#12a05c'],
        ],
    ];
    $pop = fetch_all("SELECT c.title, COUNT(e.id) n FROM courses c LEFT JOIN enrollments e ON e.course_id = c.id WHERE c.status = 'published' GROUP BY c.id ORDER BY n DESC LIMIT 8");
    $charts['popularity'] = [
        'labels' => array_map(fn($r) => mb_strimwidth($r['title'], 0, 34, '…'), $pop),
        'datasets' => [['label' => 'Students enrolled', 'data' => array_map('intval', array_column($pop, 'n')), 'multicolor' => true]],
    ];
    $cats = fetch_all('SELECT cat.name, COUNT(e.id) n FROM categories cat JOIN courses c ON c.category_id = cat.id JOIN enrollments e ON e.course_id = c.id GROUP BY cat.id ORDER BY n DESC');
    $charts['categories'] = ['labels' => array_column($cats, 'name'), 'datasets' => [['label' => 'Enrollments', 'data' => array_map('intval', array_column($cats, 'n'))]]];

    $days = [];
    for ($i = 13; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $days[$d] = date('d M', strtotime($d)); }
    $act = fetch_all("SELECT DATE(created_at) m, COUNT(*) n FROM learning_activity WHERE created_at >= ? AND activity_type <> 'login' GROUP BY m", [array_key_first($days)]);
    $quiz = fetch_all("SELECT DATE(submitted_at) m, COUNT(*) n FROM quiz_attempts WHERE submitted_at >= ? GROUP BY m", [array_key_first($days)]);
    $charts['activity'] = [
        'labels' => array_values($days),
        'datasets' => [
            ['label' => 'Learning actions', 'data' => series($days, $act)],
            ['label' => 'Quiz attempts', 'data' => series($days, $quiz), 'color' => '#f59e0b'],
        ],
    ];
} else {
    $ids = $user['role'] === 'admin' && int_get('instructor_id') ? instructor_course_ids(int_get('instructor_id')) : instructor_course_ids((int) $user['id']);
    if (int_get('course_id')) {
        $ids = in_array(int_get('course_id'), $ids, true) || $user['role'] === 'admin' ? [int_get('course_id')] : [];
    }
    $in = in_placeholders($ids);
    $charts['enrollments'] = [
        'labels' => array_values($months),
        'datasets' => [
            ['label' => 'New enrollments', 'data' => series($months, $ids ? fetch_all("SELECT DATE_FORMAT(enrolled_at,'%Y-%m') m, COUNT(*) n FROM enrollments WHERE course_id IN ($in) AND enrolled_at >= ? GROUP BY m", array_merge($ids, [$from])) : [])],
            ['label' => 'Completions', 'data' => series($months, $ids ? fetch_all("SELECT DATE_FORMAT(completed_at,'%Y-%m') m, COUNT(*) n FROM enrollments WHERE course_id IN ($in) AND completed_at >= ? GROUP BY m", array_merge($ids, [$from])) : []), 'color' => '#12a05c'],
        ],
    ];
    $comp = $ids ? fetch_all("SELECT c.title, COUNT(e.id) total, SUM(e.status = 'completed') done, ROUND(AVG(e.progress)) avgp
                              FROM courses c LEFT JOIN enrollments e ON e.course_id = c.id WHERE c.id IN ($in) GROUP BY c.id ORDER BY total DESC", $ids) : [];
    $charts['completion'] = [
        'labels' => array_map(fn($r) => mb_strimwidth($r['title'], 0, 28, '…'), $comp),
        'datasets' => [
            ['label' => 'Avg. progress %', 'data' => array_map(fn($r) => (int) $r['avgp'], $comp)],
            ['label' => 'Completion rate %', 'data' => array_map(fn($r) => $r['total'] ? (int) round($r['done'] * 100 / $r['total']) : 0, $comp), 'color' => '#12a05c'],
        ],
    ];
    $quiz = $ids ? fetch_all("SELECT qz.title, ROUND(AVG(a.percentage)) avgp, ROUND(AVG(a.passed) * 100) passp FROM quizzes qz JOIN quiz_attempts a ON a.quiz_id = qz.id
                              WHERE qz.course_id IN ($in) AND a.status = 'submitted' GROUP BY qz.id ORDER BY qz.id", $ids) : [];
    $charts['quizzes'] = [
        'labels' => array_map(fn($r) => mb_strimwidth($r['title'], 0, 30, '…'), $quiz),
        'datasets' => [
            ['label' => 'Average score %', 'data' => array_map(fn($r) => (int) $r['avgp'], $quiz), 'color' => '#7c5cf6'],
            ['label' => 'Pass rate %', 'data' => array_map(fn($r) => (int) $r['passp'], $quiz), 'color' => '#0ea5b7'],
        ],
    ];
    $share = $ids ? fetch_all("SELECT c.title, COUNT(e.id) n FROM courses c LEFT JOIN enrollments e ON e.course_id = c.id WHERE c.id IN ($in) GROUP BY c.id HAVING n > 0 ORDER BY n DESC", $ids) : [];
    $charts['share'] = ['labels' => array_map(fn($r) => mb_strimwidth($r['title'], 0, 30, '…'), $share), 'datasets' => [['label' => 'Students', 'data' => array_map('intval', array_column($share, 'n'))]]];
    $grades = $ids ? fetch_all("SELECT CASE WHEN s.marks / a.max_marks >= .9 THEN 'A (90%+)' WHEN s.marks / a.max_marks >= .75 THEN 'B (75–89%)'
                                       WHEN s.marks / a.max_marks >= .6 THEN 'C (60–74%)' WHEN s.marks / a.max_marks >= .4 THEN 'D (40–59%)' ELSE 'F (<40%)' END g, COUNT(*) n
                                FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id WHERE a.course_id IN ($in) AND s.status = 'graded' GROUP BY g ORDER BY g", $ids) : [];
    $charts['grades'] = ['labels' => array_column($grades, 'g'), 'datasets' => [['label' => 'Submissions', 'data' => array_map('intval', array_column($grades, 'n')), 'multicolor' => true]]];
}

json_response(['ok' => true, 'charts' => $charts]);
