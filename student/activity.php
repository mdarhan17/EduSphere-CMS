<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
$uid = (int) $user['id'];
$type = get('type');
$where = "a.user_id = ? AND a.activity_type <> 'login'";
$params = [$uid];
if ($type !== '') { $where .= ' AND a.activity_type = ?'; $params[] = $type; }
$total = (int) fetch_value("SELECT COUNT(*) FROM learning_activity a WHERE $where", $params);
$p = paginate($total, 25);
$rows = fetch_all("SELECT a.*, c.title AS course_title FROM learning_activity a LEFT JOIN courses c ON c.id = a.course_id WHERE $where ORDER BY a.created_at DESC, a.id DESC LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));
$byType = array_column(fetch_all("SELECT activity_type, COUNT(*) n FROM learning_activity WHERE user_id = ? AND activity_type <> 'login' GROUP BY activity_type", [$uid]), 'n', 'activity_type');
$streak = learning_streak($uid);

// heat-map style calendar for the last 12 weeks
$cal = [];
foreach (fetch_all("SELECT DATE(created_at) d, COUNT(*) n FROM learning_activity WHERE user_id = ? AND activity_type <> 'login' AND created_at >= NOW() - INTERVAL 84 DAY GROUP BY d", [$uid]) as $r) $cal[$r['d']] = (int) $r['n'];
$icons = ['lesson_completed' => ['circle-check', 'tone-green', 'Lesson completed'], 'enrolled' => ['user-plus', 'tone-blue', 'Enrolled'], 'quiz' => ['list-checks', 'tone-purple', 'Quiz'],
          'assignment' => ['clipboard-list', 'tone-cyan', 'Assignment'], 'certificate' => ['award', 'tone-orange', 'Certificate'], 'course_completed' => ['trophy', 'tone-orange', 'Course completed'],
          'review' => ['star', 'tone-orange', 'Review'], 'discussion' => ['messages-square', 'tone-blue', 'Discussion'], 'download' => ['download', 'tone-navy', 'Download'], 'dropped' => ['log-out', 'tone-red', 'Left course']];

$pageTitle = 'Learning Activity';
$activeNav = 'activity';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1>Learning Activity</h1><p>Your complete learning history — <?= number_format($total) ?> events.</p></div></div>
<div class="stats-grid">
  <?= stat_card('flame', 'Current streak', $streak['current'] . ' days', 'orange', 'Longest ' . $streak['longest'] . ' days') ?>
  <?= stat_card('circle-check', 'Lessons completed', (int) ($byType['lesson_completed'] ?? 0), 'green') ?>
  <?= stat_card('list-checks', 'Quiz attempts', (int) ($byType['quiz'] ?? 0), 'purple') ?>
  <?= stat_card('clipboard-list', 'Assignments submitted', (int) ($byType['assignment'] ?? 0), 'cyan') ?>
</div>
<div class="card mb-section">
  <div class="card-header"><h3><?= icon('calendar-days') ?>Last 12 weeks</h3><span class="small text-soft">Each square is a day — darker means more learning</span></div>
  <div class="card-body" style="overflow-x:auto">
    <div style="display:grid;grid-template-rows:repeat(7,14px);grid-auto-flow:column;gap:4px;width:max-content">
      <?php $start = strtotime('-83 days'); $start -= ((int) date('N', $start) - 1) * 86400;
      for ($t = $start; $t <= time(); $t += 86400): $d = date('Y-m-d', $t); $n = $cal[$d] ?? 0;
        $alpha = $n === 0 ? 0 : min(1, .25 + $n * .15); ?>
        <span title="<?= e(date('D, d M Y', $t) . ': ' . $n . ' action' . ($n === 1 ? '' : 's')) ?>" style="width:14px;height:14px;border-radius:3px;background:<?= $n ? 'rgba(47,91,234,' . $alpha . ')' : 'var(--surface-3)' ?>;border:1px solid var(--border)"></span>
      <?php endfor; ?>
    </div>
  </div>
</div>
<div class="card">
  <div class="card-header">
    <h3><?= icon('history') ?>Timeline</h3>
    <form method="get"><select class="form-select" name="type" data-autosubmit style="height:36px"><option value="">All activity</option><?php foreach ($icons as $k => [, , $lbl]): if (empty($byType[$k])) continue; ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= $lbl ?> (<?= (int) $byType[$k] ?>)</option><?php endforeach; ?></select></form>
  </div>
  <?php if (!$rows): ?><?= empty_state('activity', 'No activity yet', 'Your learning actions will be recorded here.') ?><?php else: ?>
    <div class="card-body"><ul class="timeline">
      <?php $lastDay = null; foreach ($rows as $r): [$ic, $tone, $lbl] = $icons[$r['activity_type']] ?? ['circle-dot', 'tone-blue', ucfirst($r['activity_type'])];
        $day = fmt_date($r['created_at'], 'l, d F Y'); ?>
        <?php if ($day !== $lastDay): $lastDay = $day; ?><li style="padding-bottom:10px"><span class="tl-dot" style="background:var(--surface-3);color:var(--text-soft)"><?= icon('calendar') ?></span><strong class="text-muted small"><?= e($day) ?></strong></li><?php endif; ?>
        <li><span class="tl-dot <?= $tone ?>"><?= icon($ic) ?></span><strong><?= e($r['description'] ?: $lbl) ?></strong><small><?= e($r['course_title'] ?? '') ?><?= $r['course_title'] ? ' · ' : '' ?><?= fmt_date($r['created_at'], 'h:i A') ?></small></li>
      <?php endforeach; ?>
    </ul></div>
    <?= pagination_links($p) ?>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
