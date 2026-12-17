<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$dept = int_get('department');
$rows = leaderboard(50, $dept ?: null);
$top = array_slice($rows, 0, 3);
$myRank = null;
foreach ($rows as $i => $r) if ((int) $r['id'] === (int) $user['id']) $myRank = $i + 1;

$pageTitle = 'Leaderboard';
$activeNav = 'leaderboard';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Student Leaderboard</h1><p>Points: 10 per lesson · up to 50 per quiz (best score ÷ 2) · up to 30 per graded assignment · 100 per certificate.</p></div>
  <div class="page-actions"><form method="get"><select class="form-select" name="department" data-autosubmit><option value="">All departments</option><?= department_options($dept ?: null) ?></select></form></div>
</div>
<?php if ($myRank): ?><div class="alert alert-info"><?= icon('trophy') ?><div>You are ranked <strong>#<?= $myRank ?></strong> with <strong><?= number_format((int) $rows[$myRank - 1]['points']) ?> points</strong>. Keep learning to climb higher!</div></div><?php endif; ?>
<?php if (!$rows): ?>
  <div class="card"><?= empty_state('trophy', 'No rankings yet', 'Points appear as students complete lessons, quizzes and assignments.') ?></div>
<?php else: ?>
  <?php if (count($top) === 3): ?>
  <div class="podium">
    <?php foreach ([1, 0, 2] as $pos): $r = $top[$pos]; ?>
      <div class="podium-item <?= $pos === 0 ? 'first' : '' ?>">
        <span class="podium-rank rank-<?= $pos + 1 ?>"><?= $pos + 1 ?></span>
        <?= avatar_html($r, $pos === 0 ? 'xl' : 'lg') ?>
        <h3 class="mb-0"><?= e($r['name']) ?></h3>
        <div class="small text-soft mb-2"><?= e($r['department'] ?? '—') ?></div>
        <div class="podium-points"><?= number_format((int) $r['points']) ?> <small class="text-soft" style="font-size:.8rem">pts</small></div>
        <div class="xsmall text-muted mt-1"><?= (int) $r['lessons'] ?> lessons · <?= (int) $r['quizzes'] ?> quizzes · <?= (int) $r['certificates'] ?> certs</div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="card">
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Rank</th><th>Student</th><th>Department</th><th class="num">Lessons</th><th class="num">Quizzes</th><th class="num">Certificates</th><th class="num">Points</th></tr></thead>
      <tbody><?php foreach ($rows as $i => $r): ?>
        <tr class="<?= (int) $r['id'] === (int) $user['id'] ? 'is-me' : '' ?>">
          <td><span class="rank-num <?= $i < 3 ? 'rank-' . ($i + 1) : '' ?>" style="<?= $i < 3 ? 'color:#fff' : '' ?>"><?= $i + 1 ?></span></td>
          <td><div class="t-user"><?= avatar_html($r, 'sm') ?><div><strong><?= e($r['name']) ?><?= (int) $r['id'] === (int) $user['id'] ? ' (you)' : '' ?></strong></div></div></td>
          <td class="text-muted"><?= e($r['department'] ?? '—') ?></td>
          <td class="num"><?= (int) $r['lessons'] ?></td><td class="num"><?= (int) $r['quizzes'] ?></td><td class="num"><?= (int) $r['certificates'] ?></td>
          <td class="num fw-700 text-primary"><?= number_format((int) $r['points']) ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
