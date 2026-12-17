<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('instructor');
$uid = (int) $user['id'];
$parts = explode(' ', $user['name']);
$greet = in_array($parts[0], ['Dr.', 'Prof.'], true) ? $parts[0] . ' ' . end($parts) : $parts[0];

$s = fetch_one("SELECT
    (SELECT COUNT(*) FROM courses WHERE instructor_id = ?) AS courses,
    (SELECT COUNT(*) FROM courses WHERE instructor_id = ? AND status = 'published') AS published,
    (SELECT COUNT(DISTINCT e.user_id) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = ?) AS students,
    (SELECT COUNT(*) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = ? AND e.enrolled_at >= NOW() - INTERVAL 30 DAY) AS new_enr,
    (SELECT COUNT(*) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = ? AND e.status = 'completed') AS completions,
    (SELECT ROUND(AVG(r.rating),1) FROM reviews r JOIN courses c ON c.id = r.course_id WHERE c.instructor_id = ?) AS rating,
    (SELECT COUNT(*) FROM reviews r JOIN courses c ON c.id = r.course_id WHERE c.instructor_id = ?) AS reviews,
    (SELECT COUNT(*) FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id WHERE c.instructor_id = ? AND s.status = 'submitted') AS to_grade,
    (SELECT COALESCE(SUM(e.amount_paid),0) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = ?) AS revenue",
    array_fill(0, 9, $uid));

$toGrade = fetch_all("SELECT s.id, s.submitted_at, s.is_late, u.name, u.avatar, a.id AS aid, a.title, c.title AS course FROM assignment_submissions s
    JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id JOIN users u ON u.id = s.user_id
    WHERE c.instructor_id = ? AND s.status = 'submitted' ORDER BY s.submitted_at ASC LIMIT 6", [$uid]);
$threads = fetch_all("SELECT d.id, d.title, d.created_at, d.is_resolved, u.name, u.avatar, c.title AS course,
    (SELECT COUNT(*) FROM discussions r WHERE r.parent_id = d.id) replies,
    (SELECT COUNT(*) FROM discussions r WHERE r.parent_id = d.id AND r.user_id = ?) mine
    FROM discussions d JOIN users u ON u.id = d.user_id JOIN courses c ON c.id = d.course_id
    WHERE c.instructor_id = ? AND d.parent_id IS NULL ORDER BY mine ASC, d.created_at DESC LIMIT 5", [$uid, $uid]);
$recentEnr = fetch_all("SELECT e.enrolled_at, e.progress, u.name, u.avatar, c.title FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id
    WHERE c.instructor_id = ? ORDER BY e.enrolled_at DESC LIMIT 6", [$uid]);
$myCourses = fetch_all(COURSE_SELECT . " WHERE c.instructor_id = ? AND c.status = 'published' ORDER BY enrolled_count DESC LIMIT 4", [$uid]);
$upcoming = fetch_all("SELECT a.id, a.title, a.due_date, c.title AS course, (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id) subs,
    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = a.course_id AND e.status <> 'dropped') students
    FROM assignments a JOIN courses c ON c.id = a.course_id WHERE c.instructor_id = ? AND a.due_date >= NOW() ORDER BY a.due_date LIMIT 4", [$uid]);

$pageTitle = 'Instructor Dashboard';
$activeNav = 'dashboard';
$useCharts = true;
$inlineScript = "<script>document.addEventListener('DOMContentLoaded',function(){CMS.loadCharts('api/charts.php?scope=instructor');});</script>";
include __DIR__ . '/../includes/header.php';
?>
<section class="welcome-hero">
  <div>
    <h1>Welcome back, <?= e($greet) ?> 👋</h1>
    <p>You have <?= (int) $s['to_grade'] ?> submission<?= $s['to_grade'] == 1 ? '' : 's' ?> waiting for evaluation and <?= (int) $s['new_enr'] ?> new enrollment<?= $s['new_enr'] == 1 ? '' : 's' ?> this month.</p>
    <div class="wh-meta">
      <span class="glass-chip"><?= icon('star') ?><?= $s['rating'] ?: '—' ?> average rating</span>
      <span class="glass-chip"><?= icon('users') ?><?= (int) $s['students'] ?> learners taught</span>
    </div>
  </div>
  <div class="wh-actions">
    <a class="btn btn-white" href="<?= e(url('courses/form.php')) ?>"><?= icon('circle-plus') ?>New course</a>
    <a class="btn btn-outline-white" href="<?= e(url('assignments/index.php')) ?>"><?= icon('check-check') ?>Grade work</a>
  </div>
</section>

<div class="stats-grid">
  <?= stat_card('book-open', 'My courses', (int) $s['courses'], 'blue', (int) $s['published'] . ' published') ?>
  <?= stat_card('users', 'Total students', (int) $s['students'], 'purple', '+' . (int) $s['new_enr'] . ' in 30 days') ?>
  <?= stat_card('circle-check', 'Completions', (int) $s['completions'], 'green', 'Certificates earned') ?>
  <?= stat_card('star', 'Average rating', $s['rating'] ?: '—', 'orange', (int) $s['reviews'] . ' reviews') ?>
  <?= stat_card('hourglass', 'To grade', (int) $s['to_grade'], 'red', 'Pending submissions') ?>
  <?= stat_card('wallet', 'Course revenue', currency($s['revenue']), 'cyan', 'From paid enrollments') ?>
</div>

<div class="grid grid-main-side mb-section">
  <div class="card">
    <div class="card-header"><div><h3><?= icon('chart-line') ?>Enrollment trends</h3><p>New enrollments and completions in your courses</p></div><a class="btn btn-ghost btn-sm" href="<?= e(url('instructor/analytics.php')) ?>">Full analytics</a></div>
    <div class="card-body"><div class="chart-box"><canvas data-chart="enrollments" data-type="line"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div>
  </div>
  <div class="card">
    <div class="card-header"><div><h3><?= icon('chart-pie') ?>Students by course</h3></div></div>
    <div class="card-body"><div class="chart-box"><canvas data-chart="share" data-type="doughnut"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div>
  </div>
</div>

<div class="grid grid-2 mb-section">
  <div class="card">
    <div class="card-header"><h3><?= icon('inbox') ?>Submissions to grade</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('assignments/index.php')) ?>">All assignments</a></div>
    <?php if (!$toGrade): ?><?= empty_state('check-check', 'All caught up!', 'There are no submissions waiting for evaluation.') ?><?php else: ?>
      <div class="list"><?php foreach ($toGrade as $t): ?>
        <a class="list-item" href="<?= e(url('assignments/submissions.php?id=' . $t['aid'] . '&filter=pending')) ?>">
          <?= avatar_html($t, 'sm') ?><span class="li-body"><strong><?= e($t['name']) ?> · <?= e($t['title']) ?></strong><small><?= e(str_limit($t['course'], 40)) ?> · <?= time_ago($t['submitted_at']) ?></small></span>
          <?= $t['is_late'] ? '<span class="badge badge-danger">Late</span>' : '<span class="badge badge-info">New</span>' ?>
        </a>
      <?php endforeach; ?></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('messages-square') ?>Recent discussions</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('courses/discussions.php')) ?>">All boards</a></div>
    <?php if (!$threads): ?><?= empty_state('message-circle', 'No discussions yet') ?><?php else: ?>
      <div class="list"><?php foreach ($threads as $t): ?>
        <a class="list-item" href="<?= e(url('courses/thread.php?id=' . $t['id'])) ?>">
          <?= avatar_html($t, 'sm') ?><span class="li-body"><strong><?= e($t['title']) ?></strong><small><?= e($t['name']) ?> · <?= e(str_limit($t['course'], 30)) ?> · <?= (int) $t['replies'] ?> replies</small></span>
          <?= !$t['mine'] && !$t['is_resolved'] ? '<span class="badge badge-warning">Needs reply</span>' : ($t['is_resolved'] ? '<span class="badge badge-success">Resolved</span>' : '') ?>
        </a>
      <?php endforeach; ?></div>
    <?php endif; ?>
  </div>
</div>

<div class="grid grid-main-side">
  <div class="card">
    <div class="card-header"><h3><?= icon('trophy') ?>Top courses</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('instructor/courses.php')) ?>">Manage</a></div>
    <?php if (!$myCourses): ?><?= empty_state('book-open', 'No published courses yet', 'Publish a course to start enrolling students.', '<a class="btn btn-primary" href="' . e(url('courses/form.php')) . '">Create a course</a>') ?><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Course</th><th class="num">Students</th><th class="num">Rating</th><th class="text-right"></th></tr></thead>
      <tbody><?php foreach ($myCourses as $c): ?>
        <tr><td><a class="t-course" style="color:inherit" href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>"><?= course_cover_html($c) ?><div><strong><?= e($c['title']) ?></strong><small><?= (int) $c['lesson_count'] ?> lessons · <?= e(money($c['price'])) ?></small></div></a></td>
          <td class="num fw-600"><?= (int) $c['enrolled_count'] ?></td><td class="num"><?= $c['review_count'] ? number_format((float) $c['avg_rating'], 1) . ' ★' : '—' ?></td>
          <td class="text-right"><a class="btn btn-ghost btn-sm" href="<?= e(url('instructor/analytics.php?course_id=' . $c['id'])) ?>"><?= icon('chart-line') ?>Insights</a></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div>
    <div class="card">
      <div class="card-header"><h3><?= icon('user-plus') ?>Latest enrollments</h3></div>
      <?php if (!$recentEnr): ?><?= empty_state('users', 'No enrollments yet') ?><?php else: ?>
        <div class="list"><?php foreach ($recentEnr as $r): ?>
          <div class="list-item"><?= avatar_html($r, 'sm') ?><span class="li-body"><strong><?= e($r['name']) ?></strong><small><?= e(str_limit($r['title'], 34)) ?> · <?= time_ago($r['enrolled_at']) ?></small></span><span class="small fw-600"><?= (int) $r['progress'] ?>%</span></div>
        <?php endforeach; ?></div>
      <?php endif; ?>
    </div>
    <?php if ($upcoming): ?>
    <div class="card">
      <div class="card-header"><h3><?= icon('calendar-clock') ?>Upcoming deadlines</h3></div>
      <div class="list"><?php foreach ($upcoming as $u): ?>
        <a class="list-item" href="<?= e(url('assignments/submissions.php?id=' . $u['id'])) ?>"><span class="li-icon tone-cyan"><?= icon('clipboard-list') ?></span><span class="li-body"><strong><?= e($u['title']) ?></strong><small>Due <?= time_ago($u['due_date']) ?> · <?= (int) $u['subs'] ?>/<?= (int) $u['students'] ?> submitted</small></span></a>
      <?php endforeach; ?></div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
