<?php
/**
 * Global search across courses, lessons, people, announcements and assignments — scoped by role.
 */
function global_search(array $user, string $term, int $limit = 5): array
{
    $like = '%' . addcslashes($term, '%_\\') . '%';
    $role = $user['role'];
    $uid = (int) $user['id'];
    $res = ['courses' => [], 'lessons' => [], 'users' => [], 'announcements' => [], 'assignments' => []];

    // Courses
    $cw = "(c.title LIKE ? OR c.short_description LIKE ? OR cat.name LIKE ?)";
    $cp = [$like, $like, $like];
    if ($role === 'student') $cw .= " AND c.status = 'published'";
    if ($role === 'instructor') { $cw .= " AND (c.status = 'published' OR c.instructor_id = ?)"; $cp[] = $uid; }
    foreach (fetch_all("SELECT c.id, c.title, c.status, cat.name AS cat, u.name AS ins FROM courses c LEFT JOIN categories cat ON cat.id = c.category_id
                        JOIN users u ON u.id = c.instructor_id WHERE $cw ORDER BY c.status = 'published' DESC, c.title LIMIT ?", array_merge($cp, [$limit])) as $r) {
        $res['courses'][] = ['title' => $r['title'], 'sub' => ($r['cat'] ?? 'General') . ' · ' . $r['ins'] . ($r['status'] !== 'published' ? ' · ' . ucfirst($r['status']) : ''), 'url' => 'courses/view.php?id=' . $r['id']];
    }

    // Lessons
    [$scope, $sp] = course_scope($user);
    foreach (fetch_all("SELECT l.id, l.title, l.course_id, c.title AS course FROM lessons l JOIN courses c ON c.id = l.course_id
                        WHERE l.title LIKE ? AND $scope ORDER BY l.title LIMIT ?", array_merge([$like], $sp, [$limit])) as $r) {
        $res['lessons'][] = ['title' => $r['title'], 'sub' => $r['course'],
            'url' => $role === 'student' ? 'lessons/learn.php?course_id=' . $r['course_id'] . '&lesson_id=' . $r['id'] : 'lessons/manage.php?course_id=' . $r['course_id']];
    }

    // People
    if ($role === 'admin') {
        foreach (fetch_all('SELECT id, name, email, role FROM users WHERE name LIKE ? OR email LIKE ? ORDER BY name LIMIT ?', [$like, $like, $limit]) as $r) {
            $res['users'][] = ['title' => $r['name'], 'sub' => ucfirst($r['role']) . ' · ' . $r['email'], 'url' => 'admin/user_view.php?id=' . $r['id']];
        }
    } elseif ($role === 'instructor') {
        foreach (fetch_all("SELECT DISTINCT u.id, u.name, u.email FROM users u JOIN enrollments e ON e.user_id = u.id JOIN courses c ON c.id = e.course_id
                            WHERE c.instructor_id = ? AND (u.name LIKE ? OR u.email LIKE ?) ORDER BY u.name LIMIT ?", [$uid, $like, $like, $limit]) as $r) {
            $res['users'][] = ['title' => $r['name'], 'sub' => 'Student · ' . $r['email'], 'url' => 'instructor/students.php?q=' . urlencode($r['email'])];
        }
    }

    // Announcements
    [$as, $ap] = announcement_scope($user);
    foreach (fetch_all("SELECT a.id, a.title, a.course_id, a.created_at FROM announcements a WHERE (a.title LIKE ? OR a.body LIKE ?) AND $as ORDER BY a.created_at DESC LIMIT ?",
        array_merge([$like, $like], $ap, [$limit])) as $r) {
        $res['announcements'][] = ['title' => $r['title'], 'sub' => time_ago($r['created_at']), 'url' => 'announcements.php' . ($r['course_id'] ? '?course_id=' . $r['course_id'] : '')];
    }

    // Assignments
    foreach (fetch_all("SELECT a.id, a.title, a.due_date, c.title AS course FROM assignments a JOIN courses c ON c.id = a.course_id
                        WHERE a.title LIKE ? AND $scope ORDER BY a.due_date DESC LIMIT ?", array_merge([$like], $sp, [$limit])) as $r) {
        $res['assignments'][] = ['title' => $r['title'], 'sub' => $r['course'] . ' · due ' . fmt_date($r['due_date']),
            'url' => $role === 'student' ? 'assignments/view.php?id=' . $r['id'] : 'assignments/submissions.php?id=' . $r['id']];
    }
    return $res;
}
