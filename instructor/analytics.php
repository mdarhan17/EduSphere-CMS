<?php
/** Course performance analytics (instructor: own courses; admin: any course via course_id). */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('instructor', 'admin');
$courseId = int_get('course_id');
$course = $courseId ? require_manageable_course($courseId) : null;
if ($user['role'] === 'admin' && !$course) redirect('admin/index.php');

$ids = $course ? [(int) $course['id']] : instructor_course_ids((int) $user['id']);
$in = in_placeholders($ids);
$k = $ids ? fetch_one("SELECT COUNT(*) enr, SUM(status = 'completed') done, ROUND(AVG(progress)) avgp,
      SUM(enrolled_at >= NOW() - INTERVAL 30 DAY) recent FROM enrollments WHERE course_id IN ($in)", $ids) : ['enr' => 0, 'done' => 0, 'avgp' => 0, 'recent' => 0];
$quiz = $ids ? fetch_one("SELECT ROUND(AVG(a.percentage)) avgp, ROUND(AVG(a.passed) * 100) pass FROM quiz_attempts a JOIN quizzes qz ON qz.id = a.quiz_id WHERE qz.course_id IN ($in) AND a.status <> 'in_progress'", $ids) : [];
$rating = $ids ? fetch_one("SELECT ROUND(AVG(rating),1) r, COUNT(*) n FROM reviews WHERE course_id IN ($in)", $ids) : [];
$engagement = $ids ? fetch_all("SELECT l.title, COUNT(lp.id) views, SUM(lp.status = 'completed') completed FROM lessons l LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id
      WHERE l.course_id IN ($in) GROUP BY l.id ORDER BY l.course_id, (SELECT sort_order FROM course_modules m WHERE m.id = l.module_id), l.sort_order LIMIT 40", $ids) : [];
$dropoff = $course && $engagement ? [
    'type' => 'line', 'labels' => array_map(fn($i) => 'L' . ($i + 1), array_keys($engagement)),
    'datasets' => [['label' => 'Students completed', 'data' => array_map(fn($e) => (int) $e['completed'], $engagement)], ['label' => 'Students viewed', 'data' => array_map(fn($e) => (int) $e['views'], $engagement), 'color' => '#7c5cf6']],
] : null;
$qs = $courseId ? '&course_id=' . $courseId : '';

$pageTitle = 'Analytics';
$activeNav = $course && $user['role'] === 'admin' ? 'courses' : 'analytics';
$useCharts = true;
$inlineScript = "<script>document.addEventListener('DOMContentLoaded',function(){CMS.loadCharts('api/charts.php?scope=instructor$qs');});</script>";
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1><?= $course ? 'Course analytics' : 'Teaching analytics' ?></h1><p><?= $course ? e($course['title']) : 'Performance across all of your courses' ?></p></div>
  <div class="page-actions">
    <form method="get"><select class="form-select" name="course_id" data-autosubmit><?= $user['role'] === 'instructor' ? '<option value="">All my courses</option>' : '' ?><?= managed_course_options($courseId ?: null) ?></select></form>
    <a class="btn btn-secondary" href="<?= e(url('reports/index.php?type=courses' . $qs)) ?>"><?= icon('file-chart-column') ?>Reports</a>
  </div>
</div>
<div class="stats-grid">
  <?= stat_card('users', 'Enrollments', (int) $k['enr'], 'blue', '+' . (int) $k['recent'] . ' in 30 days') ?>
  <?= stat_card('circle-check', 'Completion rate', $k['enr'] ? round($k['done'] * 100 / $k['enr']) . '%' : '—', 'green', (int) $k['done'] . ' completed') ?>
  <?= stat_card('gauge', 'Avg. progress', (int) $k['avgp'] . '%', 'purple') ?>
  <?= stat_card('list-checks', 'Avg. quiz score', ($quiz['avgp'] ?? null) !== null ? $quiz['avgp'] . '%' : '—', 'orange', ($quiz['pass'] ?? null) !== null ? $quiz['pass'] . '% pass rate' : '') ?>
  <?= stat_card('star', 'Rating', ($rating['r'] ?? null) ?: '—', 'red', (int) ($rating['n'] ?? 0) . ' reviews') ?>
</div>
<div class="grid grid-main-side mb-section">
  <div class="card"><div class="card-header"><h3><?= icon('chart-line') ?>Enrollments &amp; completions</h3></div><div class="card-body"><div class="chart-box"><canvas data-chart="enrollments" data-type="line"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div></div>
  <div class="card"><div class="card-header"><h3><?= icon('award') ?>Assignment grade distribution</h3></div><div class="card-body"><div class="chart-box"><canvas data-chart="grades" data-type="doughnut"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div></div>
</div>
<div class="grid grid-2 mb-section">
  <div class="card"><div class="card-header"><h3><?= icon('target') ?>Progress &amp; completion by course</h3></div><div class="card-body"><div class="chart-box"><canvas data-chart="completion" data-type="bar"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div></div>
  <div class="card"><div class="card-header"><h3><?= icon('list-checks') ?>Quiz performance</h3></div><div class="card-body"><div class="chart-box"><canvas data-chart="quizzes" data-type="bar"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div></div>
</div>
<?php if ($dropoff): ?>
  <div class="card"><div class="card-header"><div><h3><?= icon('trending-down') ?>Lesson engagement funnel</h3><p>How many students view and complete each lesson — spot where learners drop off.</p></div></div>
    <div class="card-body"><div class="chart-box"><canvas id="funnelChart"></canvas></div></div></div>
  <script type="application/json" data-chart-data="funnelChart"><?= json_encode($dropoff) ?></script>
<?php elseif (!$course): ?>
  <div class="alert alert-info"><?= icon('info') ?><div>Select a single course above to see its lesson-by-lesson engagement funnel.</div></div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
