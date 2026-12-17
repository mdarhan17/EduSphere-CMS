<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$courseId = int_get('course_id');
$dept = int_get('department');
$status = get('status');
$q = get('q');
$where = "u.role = 'student'";
$params = [];
if ($courseId) { $where .= ' AND e.course_id = ?'; $params[] = $courseId; }
if ($dept) { $where .= ' AND sp.department_id = ?'; $params[] = $dept; }
if ($status === 'completed') $where .= " AND e.status = 'completed'";
elseif ($status === 'in_progress') $where .= " AND e.status = 'active' AND e.progress > 0";
elseif ($status === 'not_started') $where .= " AND e.status = 'active' AND e.progress = 0";
elseif ($status === 'at_risk') $where .= " AND e.status = 'active' AND e.progress < 25 AND e.enrolled_at < NOW() - INTERVAL 14 DAY";
if ($q !== '') { $where .= ' AND (u.name LIKE ? OR u.email LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($params, $like, $like); }

$base = "FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id LEFT JOIN student_profiles sp ON sp.user_id = u.id WHERE $where";
$summary = fetch_one("SELECT COUNT(*) n, ROUND(AVG(e.progress)) avgp, SUM(e.status = 'completed') done,
    SUM(e.status = 'active' AND e.progress < 25 AND e.enrolled_at < NOW() - INTERVAL 14 DAY) risk $base", $params);
$p = paginate((int) $summary['n'], 15);
$rows = fetch_all("SELECT e.*, u.name, u.email, u.avatar, c.title AS course_title,
    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = e.course_id) AS total_lessons,
    (SELECT COUNT(*) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = e.course_id AND lp.status = 'completed') AS done_lessons,
    (SELECT MAX(lp.last_viewed_at) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = e.course_id) AS last_active,
    (SELECT ROUND(AVG(a.percentage)) FROM quiz_attempts a JOIN quizzes qz ON qz.id = a.quiz_id WHERE a.user_id = e.user_id AND qz.course_id = e.course_id AND a.status = 'submitted') AS quiz_avg
    $base ORDER BY e.enrolled_at DESC LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));

$pageTitle = 'Student Progress';
$activeNav = 'progress';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Student Progress</h1><p>Track every learner's progress across all courses.</p></div>
  <div class="page-actions"><a class="btn btn-secondary" href="<?= e(url('reports/index.php?type=progress&export=csv' . ($courseId ? '&course_id=' . $courseId : ''))) ?>"><?= icon('download') ?>Export CSV</a></div>
</div>
<div class="stats-grid">
  <?= stat_card('users', 'Enrollments', (int) $summary['n'], 'blue') ?>
  <?= stat_card('gauge', 'Average progress', (int) $summary['avgp'] . '%', 'purple') ?>
  <?= stat_card('circle-check', 'Completed', (int) $summary['done'], 'green', $summary['n'] ? round($summary['done'] * 100 / $summary['n']) . '% completion rate' : '') ?>
  <?= stat_card('triangle-alert', 'At-risk learners', (int) $summary['risk'], 'red', '<25% after 2 weeks') ?>
</div>
<div class="card">
  <div class="card-header">
    <div class="pill-tabs">
      <?php foreach (['' => 'All', 'in_progress' => 'In progress', 'completed' => 'Completed', 'not_started' => 'Not started', 'at_risk' => 'At risk'] as $k => $v): ?>
        <a href="<?= e(query_url(['status' => $k, 'page' => null])) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </div>
    <form class="filters" method="get">
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <div class="input-icon"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search students…"></div>
      <select class="form-select" name="course_id" data-autosubmit><option value="">All courses</option><?= managed_course_options($courseId ?: null) ?></select>
      <select class="form-select" name="department" data-autosubmit><option value="">All departments</option><?= department_options($dept ?: null) ?></select>
    </form>
  </div>
  <?php if (!$rows): ?><?= empty_state('trending-up', 'No matching enrollments') ?><?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Student</th><th>Course</th><th>Progress</th><th class="num">Lessons</th><th class="num">Quiz avg.</th><th>Last active</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a class="t-user" style="color:inherit" href="<?= e(url('admin/user_view.php?id=' . $r['user_id'])) ?>"><?= avatar_html($r, 'sm') ?><div><strong><?= e($r['name']) ?></strong><small><?= e($r['email']) ?></small></div></a></td>
          <td><a href="<?= e(url('courses/view.php?id=' . $r['course_id'])) ?>"><?= e(str_limit($r['course_title'], 38)) ?></a><div class="xsmall text-soft">Enrolled <?= fmt_date($r['enrolled_at']) ?></div></td>
          <td><div class="progress-labeled"><?= progress_bar($r['progress']) ?><span class="pl"><?= (int) $r['progress'] ?>%</span></div></td>
          <td class="num"><?= (int) $r['done_lessons'] ?>/<?= (int) $r['total_lessons'] ?></td>
          <td class="num"><?= $r['quiz_avg'] !== null ? (int) $r['quiz_avg'] . '%' : '—' ?></td>
          <td class="text-muted nowrap small"><?= $r['last_active'] ? time_ago($r['last_active']) : '—' ?></td>
          <td><?= status_badge($r['status'] === 'active' ? ($r['progress'] > 0 ? 'in_progress' : 'pending') : $r['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($p) ?>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
