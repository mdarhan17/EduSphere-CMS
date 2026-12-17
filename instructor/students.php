<?php
/** Enrolled students and progress tracking (instructor: own courses; admin: any course). */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('instructor', 'admin');
$isAdmin = $user['role'] === 'admin';
$courseId = int_get('course_id') ?: int_post('course_id');
if ($courseId) require_manageable_course($courseId);
$scopeIds = $isAdmin ? null : instructor_course_ids((int) $user['id']);

if (is_post()) {
    verify_csrf();
    if (post('action') === 'message') {
        $sid = int_post('student_id');
        $course = require_manageable_course($courseId);
        if (!get_enrollment($sid, $courseId)) abort(404, 'Student is not enrolled in this course.');
        $msg = mb_substr(post('message'), 0, 450);
        if (mb_strlen($msg) < 3) { flash('error', 'Please write a message.'); back('instructor/students.php'); }
        notify($sid, 'course', 'Message from ' . $user['name'], $msg, 'courses/view.php?id=' . $courseId);
        flash('success', 'Message sent as a notification.');
    }
    back('instructor/students.php');
}

// --- detail view for one student in one course
$detailId = int_get('student');
if ($detailId && $courseId) {
    $course = get_course($courseId);
    $student = fetch_one('SELECT u.*, sp.enrollment_no, d.name AS dept FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN departments d ON d.id = sp.department_id WHERE u.id = ?', [$detailId]) ?? abort(404);
    $enr = get_enrollment($detailId, $courseId) ?? abort(404, 'This student is not enrolled in the course.');
    $lessons = lessons_with_state($course, $detailId);
    $lpTimes = array_column(fetch_all('SELECT lesson_id, completed_at FROM lesson_progress WHERE user_id = ? AND course_id = ?', [$detailId, $courseId]), 'completed_at', 'lesson_id');
    $attempts = fetch_all("SELECT a.*, qz.title FROM quiz_attempts a JOIN quizzes qz ON qz.id = a.quiz_id WHERE a.user_id = ? AND qz.course_id = ? AND a.status <> 'in_progress' ORDER BY a.submitted_at DESC", [$detailId, $courseId]);
    $subs = fetch_all('SELECT a.id AS aid, a.title, a.max_marks, a.due_date, s.* FROM assignments a LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.user_id = ? WHERE a.course_id = ? ORDER BY a.due_date', [$detailId, $courseId]);

    $pageTitle = $student['name'] . ' · ' . $course['title'];
    $activeNav = 'students';
    include __DIR__ . '/../includes/header.php';
    ?>
    <div class="breadcrumb"><a href="<?= e(url('instructor/students.php?course_id=' . $courseId)) ?>">Students</a><?= icon('chevron-right') ?><span><?= e($student['name']) ?></span></div>
    <div class="page-header">
      <div class="flex items-center gap-3"><?= avatar_html($student, 'lg') ?><div><h1 class="mb-0"><?= e($student['name']) ?></h1><p class="mt-0"><?= e($student['email']) ?> · <?= e($course['title']) ?></p></div></div>
      <div class="page-actions"><button class="btn btn-secondary" data-modal-open="#msgModal" data-fill='<?= e(json_encode(['student_id' => $detailId, '_title' => 'Message ' . $student['name']])) ?>'><?= icon('send') ?>Send message</button></div>
    </div>
    <div class="stats-grid">
      <?= stat_card('gauge', 'Progress', (int) $enr['progress'] . '%', 'blue', ucfirst($enr['status'])) ?>
      <?= stat_card('circle-play', 'Lessons completed', count(array_filter($lessons, fn($l) => $l['completed'])) . '/' . count($lessons), 'green') ?>
      <?= stat_card('list-checks', 'Quiz attempts', count($attempts), 'purple', $attempts ? 'Best ' . round(max(array_column($attempts, 'percentage'))) . '%' : '') ?>
      <?= stat_card('clipboard-list', 'Assignments', count(array_filter($subs, fn($s) => $s['id'])) . '/' . count($subs), 'orange', 'submitted') ?>
    </div>
    <div class="grid grid-2">
      <div class="card"><div class="card-header"><h3><?= icon('layers') ?>Lesson progress</h3></div>
        <?php foreach ($lessons as $l): ?>
          <div class="lesson-row <?= $l['completed'] ? 'is-done' : ($l['locked'] ? 'is-locked' : '') ?>"><span class="lr-icon"><?= icon($l['completed'] ? 'check' : ($l['locked'] ? 'lock' : 'circle')) ?></span><span class="lr-title"><?= e($l['title']) ?></span><span class="lr-meta"><?= $l['completed'] && !empty($lpTimes[$l['id']]) ? fmt_date($lpTimes[$l['id']]) : '' ?></span></div>
        <?php endforeach; ?>
      </div>
      <div>
        <div class="card"><div class="card-header"><h3><?= icon('list-checks') ?>Quiz attempts</h3></div>
          <?php if (!$attempts): ?><?= empty_state('list-checks', 'No attempts yet') ?><?php else: ?><div class="list"><?php foreach ($attempts as $a): ?>
            <a class="list-item" href="<?= e(url('quizzes/result.php?attempt=' . $a['id'])) ?>"><span class="li-body"><strong><?= e($a['title']) ?></strong><small><?= fmt_datetime($a['submitted_at']) ?></small></span><span class="fw-700"><?= round($a['percentage']) ?>%</span><?= status_badge($a['passed'] ? 'passed' : 'failed') ?></a>
          <?php endforeach; ?></div><?php endif; ?>
        </div>
        <div class="card"><div class="card-header"><h3><?= icon('clipboard-list') ?>Assignments</h3></div>
          <?php if (!$subs): ?><?= empty_state('clipboard-list', 'No assignments in this course') ?><?php else: ?><div class="list"><?php foreach ($subs as $s): ?>
            <a class="list-item" href="<?= e(url('assignments/submissions.php?id=' . $s['aid'])) ?>"><span class="li-body"><strong><?= e($s['title']) ?></strong><small>Due <?= fmt_date($s['due_date']) ?><?= $s['submitted_at'] ? ' · submitted ' . fmt_date($s['submitted_at']) : '' ?></small></span>
              <?= $s['status'] === 'graded' ? '<span class="fw-700">' . rtrim(rtrim((string) $s['marks'], '0'), '.') . '/' . rtrim(rtrim((string) $s['max_marks'], '0'), '.') . '</span>' : ($s['id'] ? status_badge($s['is_late'] ? 'late' : 'submitted') : '<span class="badge badge-neutral">Missing</span>') ?></a>
          <?php endforeach; ?></div><?php endif; ?>
        </div>
      </div>
    </div>
    <?php
} else {
    // --- list view
    $q = get('q');
    $status = get('status');
    $where = "e.status <> 'dropped'";
    $params = [];
    if ($courseId) { $where .= ' AND e.course_id = ?'; $params[] = $courseId; }
    elseif ($scopeIds !== null) { $where .= $scopeIds ? ' AND e.course_id IN (' . in_placeholders($scopeIds) . ')' : ' AND 0'; $params = array_merge($params, $scopeIds); }
    if ($q !== '') { $where .= ' AND (u.name LIKE ? OR u.email LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($params, $like, $like); }
    if ($status === 'completed') $where .= " AND e.status = 'completed'";
    if ($status === 'active') $where .= " AND e.status = 'active'";
    if ($status === 'inactive') $where .= " AND e.status = 'active' AND COALESCE((SELECT MAX(lp.last_viewed_at) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = e.course_id), e.enrolled_at) < NOW() - INTERVAL 14 DAY";
    $total = (int) fetch_value("SELECT COUNT(*) FROM enrollments e JOIN users u ON u.id = e.user_id WHERE $where", $params);
    $p = paginate($total, 15);
    $rows = fetch_all("SELECT e.*, u.name, u.email, u.avatar, c.title AS course_title,
        (SELECT COUNT(*) FROM lessons l WHERE l.course_id = e.course_id) AS total_lessons,
        (SELECT COUNT(*) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = e.course_id AND lp.status = 'completed') AS done_lessons,
        (SELECT ROUND(AVG(a.percentage)) FROM quiz_attempts a JOIN quizzes qz ON qz.id = a.quiz_id WHERE qz.course_id = e.course_id AND a.user_id = e.user_id AND a.status <> 'in_progress') AS quiz_avg,
        (SELECT COUNT(*) FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id WHERE a.course_id = e.course_id AND s.user_id = e.user_id) AS subs,
        (SELECT MAX(lp.last_viewed_at) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = e.course_id) AS last_active
        FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id
        WHERE $where ORDER BY e.enrolled_at DESC LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));
    $sum = fetch_one("SELECT COUNT(DISTINCT e.user_id) students, ROUND(AVG(e.progress)) avgp, SUM(e.status = 'completed') done FROM enrollments e JOIN users u ON u.id = e.user_id WHERE $where", $params);

    $pageTitle = 'My Students';
    $activeNav = 'students';
    include __DIR__ . '/../includes/header.php';
    ?>
    <div class="page-header">
      <div><h1>Students</h1><p>Track enrolled learners and their progress<?= $courseId ? ' in ' . e(fetch_value('SELECT title FROM courses WHERE id = ?', [$courseId])) : '' ?>.</p></div>
      <div class="page-actions"><a class="btn btn-secondary" href="<?= e(url('reports/index.php?type=progress&export=csv' . ($courseId ? '&course_id=' . $courseId : ''))) ?>"><?= icon('download') ?>Export CSV</a></div>
    </div>
    <div class="stats-grid">
      <?= stat_card('users', 'Students', (int) $sum['students'], 'blue', $total . ' enrollments') ?>
      <?= stat_card('gauge', 'Average progress', (int) $sum['avgp'] . '%', 'purple') ?>
      <?= stat_card('circle-check', 'Completed', (int) $sum['done'], 'green') ?>
    </div>
    <div class="card">
      <div class="card-header">
        <div class="pill-tabs"><?php foreach (['' => 'All', 'active' => 'In progress', 'completed' => 'Completed', 'inactive' => 'Inactive 14d+'] as $k => $v): ?><a href="<?= e(query_url(['status' => $k, 'page' => null])) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= $v ?></a><?php endforeach; ?></div>
        <form class="filters" method="get"><input type="hidden" name="status" value="<?= e($status) ?>">
          <div class="input-icon"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search students…"></div>
          <select class="form-select" name="course_id" data-autosubmit><option value="">All courses</option><?= managed_course_options($courseId ?: null) ?></select>
        </form>
      </div>
      <?php if (!$rows): ?><?= empty_state('users', 'No students found', 'Students appear here once they enroll in your courses.') ?><?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Student</th><th>Course</th><th>Progress</th><th class="num">Lessons</th><th class="num">Quiz avg</th><th class="num">Submissions</th><th>Last active</th><th class="text-right"></th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?>
          <tr>
            <td><div class="t-user"><?= avatar_html($r, 'sm') ?><div><strong><?= e($r['name']) ?></strong><small><?= e($r['email']) ?></small></div></div></td>
            <td class="small"><?= e(str_limit($r['course_title'], 34)) ?><div class="xsmall text-soft">Enrolled <?= fmt_date($r['enrolled_at']) ?></div></td>
            <td><div class="progress-labeled"><?= progress_bar($r['progress']) ?><span class="pl"><?= (int) $r['progress'] ?>%</span></div></td>
            <td class="num"><?= (int) $r['done_lessons'] ?>/<?= (int) $r['total_lessons'] ?></td>
            <td class="num"><?= $r['quiz_avg'] !== null ? (int) $r['quiz_avg'] . '%' : '—' ?></td>
            <td class="num"><?= (int) $r['subs'] ?></td>
            <td class="small text-muted nowrap"><?= $r['last_active'] ? time_ago($r['last_active']) : 'Not started' ?></td>
            <td><div class="t-actions">
              <a class="btn btn-soft btn-sm" href="<?= e(url('instructor/students.php?course_id=' . $r['course_id'] . '&student=' . $r['user_id'])) ?>"><?= icon('chart-no-axes-column') ?>Details</a>
              <button class="btn btn-ghost btn-icon" title="Message" data-modal-open="#msgModal" data-fill='<?= e(json_encode(['student_id' => $r['user_id'], 'course_id' => $r['course_id'], '_title' => 'Message ' . $r['name']])) ?>'><?= icon('send') ?></button>
            </div></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?= pagination_links($p) ?>
      <?php endif; ?>
    </div>
    <?php
}
?>
<div class="modal" id="msgModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="message"><input type="hidden" name="student_id"><input type="hidden" name="course_id" value="<?= (int) $courseId ?>">
      <div class="modal-header"><h3><?= icon('send') ?><span data-modal-title>Send message</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body"><p class="small text-muted">The student receives this as a notification.</p><textarea class="form-control" name="message" rows="4" maxlength="450" required placeholder="e.g. Great progress! Don't forget to attempt the module quiz."></textarea></div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary"><?= icon('send') ?>Send</button></div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
