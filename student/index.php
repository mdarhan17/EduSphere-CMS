<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
$uid = (int) $user['id'];
send_due_reminders($uid);

$enrollments = fetch_all("SELECT e.*, c.title, c.category_id, c.thumbnail, c.instructor_id, cat.icon AS category_icon, cat.name AS category_name, u.name AS instructor_name,
    (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count,
    (SELECT MAX(lp.last_viewed_at) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = c.id) AS last_active,
    (SELECT l.title FROM lessons l WHERE l.id = e.last_lesson_id) AS last_lesson
    FROM enrollments e JOIN courses c ON c.id = e.course_id LEFT JOIN categories cat ON cat.id = c.category_id JOIN users u ON u.id = c.instructor_id
    WHERE e.user_id = ? AND e.status <> 'dropped' ORDER BY COALESCE((SELECT MAX(lp.last_viewed_at) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = c.id), e.enrolled_at) DESC", [$uid]);
$active = array_values(array_filter($enrollments, fn($e) => $e['status'] === 'active'));
$completed = array_filter($enrollments, fn($e) => $e['status'] === 'completed');
$certs = (int) fetch_value("SELECT COUNT(*) FROM certificates WHERE user_id = ? AND status = 'valid'", [$uid]);
$quizAvg = fetch_value("SELECT ROUND(AVG(percentage)) FROM quiz_attempts WHERE user_id = ? AND status <> 'in_progress'", [$uid]);
$lessonsDone = (int) fetch_value("SELECT COUNT(*) FROM lesson_progress WHERE user_id = ? AND status = 'completed'", [$uid]);
$streak = learning_streak($uid);
$upcoming = fetch_all("SELECT a.id, a.title, a.due_date, c.title AS course FROM assignments a JOIN enrollments e ON e.course_id = a.course_id AND e.user_id = ? AND e.status = 'active'
    JOIN courses c ON c.id = a.course_id LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.user_id = ?
    WHERE s.id IS NULL AND a.due_date >= NOW() ORDER BY a.due_date LIMIT 5", [$uid, $uid]);
[$as, $ap] = announcement_scope($user);
$announcements = fetch_all("SELECT a.*, c.title AS course_title FROM announcements a LEFT JOIN courses c ON c.id = a.course_id WHERE $as ORDER BY a.is_pinned DESC, a.created_at DESC LIMIT 4", $ap);
$recommended = recommended_courses($uid, 4);
$recent = fetch_all(COURSE_SELECT . ' JOIN course_views v ON v.course_id = c.id AND v.user_id = ? WHERE c.status = \'published\' ORDER BY v.viewed_at DESC LIMIT 4', [$uid]);
$board = leaderboard(100);
$myRank = null;
foreach ($board as $i => $b) if ((int) $b['id'] === $uid) { $myRank = $i + 1; $myPoints = (int) $b['points']; }
$bookmarked = array_flip(array_column(fetch_all('SELECT course_id FROM bookmarks WHERE user_id = ? AND lesson_id IS NULL', [$uid]), 'course_id'));

$days = [];
for ($i = 13; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $days[$d] = 0; }
foreach (fetch_all("SELECT DATE(created_at) d, COUNT(*) n FROM learning_activity WHERE user_id = ? AND activity_type <> 'login' AND created_at >= ? GROUP BY d", [$uid, array_key_first($days)]) as $r) $days[$r['d']] = (int) $r['n'];
$activityChart = ['type' => 'bar', 'labels' => array_map(fn($d) => date('d M', strtotime($d)), array_keys($days)), 'datasets' => [['label' => 'Learning actions', 'data' => array_values($days)]]];
$progressChart = ['type' => 'hbar', 'labels' => array_map(fn($e) => mb_strimwidth($e['title'], 0, 28, '…'), $enrollments), 'datasets' => [['label' => 'Progress %', 'data' => array_map(fn($e) => (int) $e['progress'], $enrollments), 'multicolor' => true]]];
$hour = (int) date('H');

$pageTitle = 'My Dashboard';
$activeNav = 'dashboard';
$useCharts = true;
include __DIR__ . '/../includes/header.php';
?>
<section class="welcome-hero">
  <div>
    <h1>Good <?= $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $user['name'])[0]) ?>! 🚀</h1>
    <p><?= $active ? 'You have ' . count($active) . ' course' . (count($active) > 1 ? 's' : '') . ' in progress. Small steps every day add up — keep going!' : 'Find your next course and start learning today.' ?></p>
    <div class="wh-meta">
      <span class="glass-chip"><?= icon('flame') ?><?= $streak['current'] ?>-day streak</span>
      <span class="glass-chip"><?= icon('trophy') ?><?= $myRank ? 'Rank #' . $myRank . ' · ' . number_format($myPoints) . ' pts' : 'Join the leaderboard' ?></span>
      <span class="glass-chip"><?= icon('circle-check') ?><?= $lessonsDone ?> lessons completed</span>
    </div>
  </div>
  <div class="wh-actions">
    <?php if ($active): ?><a class="btn btn-white" href="<?= e(url('lessons/learn.php?course_id=' . $active[0]['course_id'])) ?>"><?= icon('circle-play') ?>Resume learning</a><?php endif; ?>
    <a class="btn btn-outline-white" href="<?= e(url('courses/index.php')) ?>"><?= icon('compass') ?>Browse courses</a>
  </div>
</section>

<div class="stats-grid">
  <?= stat_card('book-open', 'Enrolled courses', count($enrollments), 'blue', count($active) . ' in progress') ?>
  <?= stat_card('circle-check', 'Completed', count($completed), 'green') ?>
  <?= stat_card('award', 'Certificates', $certs, 'purple') ?>
  <?= stat_card('target', 'Avg. quiz score', $quizAvg !== null ? $quizAvg . '%' : '—', 'orange') ?>
</div>

<div class="grid grid-main-side mb-section">
  <div>
    <div class="flex-between mb-2"><h2 class="mb-0">Continue learning</h2><a class="small fw-600" href="<?= e(url('student/my_courses.php')) ?>">My courses →</a></div>
    <?php if (!$active): ?>
      <div class="card"><?= empty_state('book-open', 'No courses in progress', 'Explore the catalog and enroll in a course to start learning.', '<a class="btn btn-primary" href="' . e(url('courses/index.php')) . '">Browse courses</a>') ?></div>
    <?php endif; ?>
    <?php foreach (array_slice($active, 0, 3) as $e): ?>
      <div class="card mb-2"><div class="continue-card">
        <?= course_cover_html(['id' => $e['course_id'], 'title' => $e['title'], 'thumbnail' => $e['thumbnail'], 'category_id' => $e['category_id'], 'category_icon' => $e['category_icon']]) ?>
        <div class="cc-body">
          <div class="small text-soft fw-600"><?= e($e['category_name']) ?> · <?= e($e['instructor_name']) ?></div>
          <h4><?= e($e['title']) ?></h4>
          <p><?= $e['last_lesson'] ? 'Up next: ' . e($e['last_lesson']) : 'Start with the first lesson' ?><?= $e['last_active'] ? ' · last active ' . time_ago($e['last_active']) : '' ?></p>
          <div class="progress-labeled"><?= progress_bar($e['progress']) ?><span class="pl"><?= (int) $e['progress'] ?>%</span></div>
        </div>
        <a class="btn btn-primary" href="<?= e(url('lessons/learn.php?course_id=' . $e['course_id'])) ?>"><?= icon('play') ?>Resume</a>
      </div></div>
    <?php endforeach; ?>
  </div>
  <div class="card" style="align-self:start">
    <div class="card-header"><h3><?= icon('flame') ?>Learning streak</h3></div>
    <div class="card-body">
      <div class="streak">
        <div class="streak-flame"><?= icon('flame') ?></div>
        <div><div class="big-number"><?= $streak['current'] ?> day<?= $streak['current'] === 1 ? '' : 's' ?></div><div class="small text-muted">Longest streak: <?= $streak['longest'] ?> days</div></div>
      </div>
      <div class="streak-days"><?php foreach ($streak['week'] as $d): ?><div class="streak-day <?= $d['active'] ? 'on' : '' ?>"><i></i><?= e($d['label']) ?></div><?php endforeach; ?></div>
      <p class="small text-muted mt-3 mb-0"><?= $streak['week'][6]['active'] ? 'You\'ve learned today — awesome! 🎉' : 'Complete a lesson today to keep your streak alive.' ?></p>
    </div>
  </div>
</div>

<div class="grid grid-2 mb-section">
  <div class="card"><div class="card-header"><h3><?= icon('chart-bar') ?>Course progress</h3></div>
    <div class="card-body"><div class="chart-box sm"><canvas id="progressChart"></canvas></div></div>
    <script type="application/json" data-chart-data="progressChart"><?= json_encode($progressChart) ?></script></div>
  <div class="card"><div class="card-header"><h3><?= icon('activity') ?>Learning activity (14 days)</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('student/activity.php')) ?>">History</a></div>
    <div class="card-body"><div class="chart-box sm"><canvas id="activityChart"></canvas></div></div>
    <script type="application/json" data-chart-data="activityChart"><?= json_encode($activityChart) ?></script></div>
</div>

<div class="grid grid-3 mb-section">
  <div class="card">
    <div class="card-header"><h3><?= icon('calendar-clock') ?>Upcoming assignments</h3></div>
    <?php if (!$upcoming): ?><?= empty_state('party-popper', 'Nothing due', 'You have no pending assignments.') ?><?php else: ?>
      <div class="list"><?php foreach ($upcoming as $a): $h = (strtotime($a['due_date']) - time()) / 3600; ?>
        <a class="list-item" href="<?= e(url('assignments/view.php?id=' . $a['id'])) ?>"><span class="li-icon <?= $h < 48 ? 'tone-red' : 'tone-cyan' ?>"><?= icon('clipboard-list') ?></span><span class="li-body"><strong><?= e($a['title']) ?></strong><small><?= e(str_limit($a['course'], 28)) ?> · due <?= time_ago($a['due_date']) ?></small></span></a>
      <?php endforeach; ?></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('megaphone') ?>Announcements</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('announcements.php')) ?>">All</a></div>
    <?php if (!$announcements): ?><?= empty_state('megaphone', 'No announcements') ?><?php else: ?>
      <div class="list"><?php foreach ($announcements as $a): ?>
        <a class="list-item" href="<?= e(url('announcements.php' . ($a['course_id'] ? '?course_id=' . $a['course_id'] : ''))) ?>"><span class="li-icon <?= $a['course_id'] ? 'tone-orange' : 'tone-purple' ?>"><?= icon($a['is_pinned'] ? 'pin' : 'megaphone') ?></span><span class="li-body"><strong><?= e($a['title']) ?></strong><small><?= e($a['course_title'] ? str_limit($a['course_title'], 26) : 'Platform') ?> · <?= time_ago($a['created_at']) ?></small></span></a>
      <?php endforeach; ?></div>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('trophy') ?>Leaderboard</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('student/leaderboard.php')) ?>">View</a></div>
    <div class="list">
      <?php foreach (array_slice($board, 0, 4) as $i => $b): ?>
        <div class="list-item" style="<?= (int) $b['id'] === $uid ? 'background:var(--primary-soft)' : '' ?>"><span class="rank-num <?= $i < 3 ? 'rank-' . ($i + 1) : '' ?>" style="<?= $i < 3 ? 'color:#fff' : '' ?>"><?= $i + 1 ?></span><?= avatar_html($b, 'sm') ?><span class="li-body"><strong><?= e($b['name']) ?></strong><small><?= (int) $b['certificates'] ?> certificates</small></span><span class="fw-700 text-primary"><?= number_format((int) $b['points']) ?></span></div>
      <?php endforeach; ?>
      <?php if ($myRank && $myRank > 4): ?><div class="list-item" style="background:var(--primary-soft)"><span class="rank-num"><?= $myRank ?></span><?= avatar_html($user, 'sm') ?><span class="li-body"><strong>You</strong><small>Keep learning to climb!</small></span><span class="fw-700 text-primary"><?= number_format($myPoints) ?></span></div><?php endif; ?>
    </div>
  </div>
</div>

<?php if ($recommended): ?>
  <div class="flex-between mb-2"><h2 class="mb-0"><?= icon('sparkles', 'text-primary') ?> Recommended for you</h2><a class="small fw-600" href="<?= e(url('courses/index.php')) ?>">Explore more →</a></div>
  <div class="grid grid-courses mb-section"><?php foreach ($recommended as $c) echo course_card_html($c, ['reason' => $c['_reason'], 'bookmarked' => isset($bookmarked[$c['id']])]); ?></div>
<?php endif; ?>

<?php if ($recent): ?>
  <div class="card">
    <div class="card-header"><h3><?= icon('history') ?>Recently viewed</h3></div>
    <div class="card-body grid grid-4" style="gap:14px">
      <?php foreach ($recent as $c): ?>
        <a class="flex items-center gap-2" href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>" style="color:inherit">
          <div class="t-course" style="min-width:0"><?= course_cover_html($c) ?><div><strong class="small truncate" style="display:block;max-width:150px"><?= e($c['title']) ?></strong><small><?= e(money($c['price'])) ?></small></div></div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
