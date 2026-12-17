<?php
/** Instructor quiz result analysis: attempts, score distribution and per-question item analysis. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin', 'instructor');
$quiz = fetch_one('SELECT * FROM quizzes WHERE id = ?', [int_get('quiz_id')]) ?? abort(404, 'Quiz not found.');
$course = require_manageable_course((int) $quiz['course_id']);
$qid = (int) $quiz['id'];

$attempts = fetch_all("SELECT a.*, u.name, u.email, u.avatar, TIMESTAMPDIFF(SECOND, a.started_at, a.submitted_at) AS secs FROM quiz_attempts a JOIN users u ON u.id = a.user_id
    WHERE a.quiz_id = ? AND a.status <> 'in_progress' ORDER BY a.submitted_at DESC", [$qid]);
$stats = fetch_one("SELECT COUNT(*) n, COUNT(DISTINCT user_id) students, ROUND(AVG(percentage),1) avgp, MAX(percentage) maxp, MIN(percentage) minp, ROUND(AVG(passed)*100) pass_rate,
    ROUND(AVG(TIMESTAMPDIFF(SECOND, started_at, submitted_at))) avg_secs FROM quiz_attempts WHERE quiz_id = ? AND status <> 'in_progress'", [$qid]);
$items = fetch_all("SELECT qq.id, qq.question, qq.type, COUNT(ans.id) answered, SUM(ans.is_correct) correct FROM quiz_questions qq
    LEFT JOIN quiz_answers ans ON ans.question_id = qq.id LEFT JOIN quiz_attempts a ON a.id = ans.attempt_id AND a.status <> 'in_progress'
    WHERE qq.quiz_id = ? GROUP BY qq.id ORDER BY qq.sort_order, qq.id", [$qid]);
$buckets = ['0–39%' => 0, '40–59%' => 0, '60–74%' => 0, '75–89%' => 0, '90–100%' => 0];
foreach ($attempts as $a) {
    $p = (float) $a['percentage'];
    $k = $p < 40 ? '0–39%' : ($p < 60 ? '40–59%' : ($p < 75 ? '60–74%' : ($p < 90 ? '75–89%' : '90–100%')));
    $buckets[$k]++;
}

$pageTitle = 'Results · ' . $quiz['title'];
$activeNav = 'quizzes';
$useCharts = true;
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('quizzes/index.php')) ?>">Quizzes</a><?= icon('chevron-right') ?><a href="<?= e(url('quizzes/questions.php?quiz_id=' . $qid)) ?>"><?= e($quiz['title']) ?></a><?= icon('chevron-right') ?><span>Results</span></div>
<div class="page-header">
  <div><h1>Result analysis</h1><p><?= e($quiz['title']) ?> · <?= e($course['title']) ?></p></div>
  <div class="page-actions"><a class="btn btn-secondary" href="<?= e(url('reports/index.php?type=quizzes&course_id=' . $course['id'] . '&export=csv')) ?>"><?= icon('download') ?>Export CSV</a></div>
</div>
<div class="stats-grid">
  <?= stat_card('users', 'Students attempted', (int) $stats['students'], 'blue', (int) $stats['n'] . ' total attempts') ?>
  <?= stat_card('gauge', 'Average score', $stats['avgp'] !== null ? $stats['avgp'] . '%' : '—', 'purple') ?>
  <?= stat_card('target', 'Pass rate', $stats['pass_rate'] !== null ? (int) $stats['pass_rate'] . '%' : '—', 'green', 'Pass mark ' . (int) $quiz['pass_percentage'] . '%') ?>
  <?= stat_card('trophy', 'Highest / lowest', $stats['maxp'] !== null ? round($stats['maxp']) . '% / ' . round($stats['minp']) . '%' : '—', 'orange') ?>
  <?= stat_card('timer', 'Avg. time', $stats['avg_secs'] ? floor($stats['avg_secs'] / 60) . 'm ' . ($stats['avg_secs'] % 60) . 's' : '—', 'cyan') ?>
</div>
<div class="grid grid-2 mb-section">
  <div class="card"><div class="card-header"><h3><?= icon('chart-column') ?>Score distribution</h3></div>
    <div class="card-body"><div class="chart-box sm"><canvas id="distChart"></canvas></div></div>
    <script type="application/json" data-chart-data="distChart"><?= json_encode(['type' => 'bar', 'labels' => array_keys($buckets), 'datasets' => [['label' => 'Attempts', 'data' => array_values($buckets), 'multicolor' => true]]]) ?></script>
  </div>
  <div class="card"><div class="card-header"><h3><?= icon('microscope') ?>Question difficulty (% correct)</h3></div>
    <div class="card-body"><div class="chart-box sm"><canvas id="itemChart"></canvas></div></div>
    <script type="application/json" data-chart-data="itemChart"><?= json_encode(['type' => 'bar', 'labels' => array_map(fn($i, $k) => 'Q' . ($k + 1), $items, array_keys($items)), 'datasets' => [['label' => '% correct', 'data' => array_map(fn($i) => $i['answered'] ? round($i['correct'] * 100 / $i['answered']) : 0, $items), 'color' => '#12a05c']]]) ?></script>
  </div>
</div>
<div class="grid grid-main-side">
  <div class="card">
    <div class="card-header"><h3><?= icon('history') ?>All attempts</h3></div>
    <?php if (!$attempts): ?><?= empty_state('history', 'No attempts yet', 'Results appear once students take this quiz.') ?><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Student</th><th>Submitted</th><th class="num">Score</th><th>Percentage</th><th>Time</th><th>Result</th><th></th></tr></thead>
      <tbody><?php foreach ($attempts as $a): ?>
        <tr>
          <td><div class="t-user"><?= avatar_html($a, 'sm') ?><div><strong><?= e($a['name']) ?></strong><small><?= e($a['email']) ?></small></div></div></td>
          <td class="text-muted nowrap small"><?= fmt_datetime($a['submitted_at']) ?></td>
          <td class="num"><?= rtrim(rtrim((string) $a['score'], '0'), '.') ?>/<?= rtrim(rtrim((string) $a['total_points'], '0'), '.') ?></td>
          <td><div class="progress-labeled"><?= progress_bar($a['percentage']) ?><span class="pl"><?= round($a['percentage']) ?>%</span></div></td>
          <td class="text-muted small"><?= floor($a['secs'] / 60) ?>m <?= $a['secs'] % 60 ?>s</td>
          <td><?= status_badge($a['passed'] ? 'passed' : 'failed') ?></td>
          <td><a class="btn btn-ghost btn-sm" href="<?= e(url('quizzes/result.php?attempt=' . $a['id'])) ?>">Review</a></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('list-ordered') ?>Item analysis</h3></div>
    <div class="list">
      <?php foreach ($items as $k => $it): $rate = $it['answered'] ? round($it['correct'] * 100 / $it['answered']) : null; ?>
        <div class="list-item">
          <span class="li-icon <?= $rate === null ? 'tone-navy' : ($rate >= 70 ? 'tone-green' : ($rate >= 40 ? 'tone-orange' : 'tone-red')) ?>" style="font-weight:700">Q<?= $k + 1 ?></span>
          <span class="li-body"><strong class="small" style="white-space:normal"><?= e(str_limit($it['question'], 80)) ?></strong><small><?= $rate === null ? 'No answers yet' : $rate . '% correct · ' . (int) $it['answered'] . ' answers · ' . ($rate >= 70 ? 'Easy' : ($rate >= 40 ? 'Moderate' : 'Difficult')) ?></small></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
