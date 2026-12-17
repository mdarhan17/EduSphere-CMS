<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');

$s = fetch_one("SELECT
    (SELECT COUNT(*) FROM users WHERE role = 'student') AS students,
    (SELECT COUNT(*) FROM users WHERE role = 'student' AND created_at >= NOW() - INTERVAL 30 DAY) AS students_30,
    (SELECT COUNT(*) FROM users WHERE role = 'instructor') AS instructors,
    (SELECT COUNT(*) FROM users WHERE role = 'instructor' AND status = 'pending') AS instructors_pending,
    (SELECT COUNT(*) FROM courses) AS courses,
    (SELECT COUNT(*) FROM courses WHERE status = 'published') AS active_courses,
    (SELECT COUNT(*) FROM courses WHERE status = 'pending') AS pending_courses,
    (SELECT COUNT(*) FROM enrollments) AS enrollments,
    (SELECT COUNT(*) FROM enrollments WHERE enrolled_at >= NOW() - INTERVAL 30 DAY) AS enrollments_30,
    (SELECT COUNT(*) FROM enrollments WHERE status = 'completed') AS completions,
    (SELECT COUNT(*) FROM certificates WHERE status = 'valid') AS certificates,
    (SELECT COALESCE(SUM(amount_paid),0) FROM enrollments WHERE payment_status = 'paid') AS revenue,
    (SELECT ROUND(AVG(rating),1) FROM reviews) AS avg_rating");
$completionRate = $s['enrollments'] ? round($s['completions'] * 100 / $s['enrollments']) : 0;

$recentUsers = fetch_all("SELECT u.*, COALESCE(d1.name, d2.name) AS department FROM users u
    LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN departments d1 ON d1.id = sp.department_id
    LEFT JOIN instructor_profiles ip ON ip.user_id = u.id LEFT JOIN departments d2 ON d2.id = ip.department_id
    WHERE u.role <> 'admin' ORDER BY u.created_at DESC LIMIT 6");
$pending = fetch_all(COURSE_SELECT . " WHERE c.status = 'pending' ORDER BY c.updated_at DESC, c.created_at DESC LIMIT 5");
$pendingIns = fetch_all("SELECT id, name, email, created_at FROM users WHERE role = 'instructor' AND status = 'pending' ORDER BY created_at DESC LIMIT 5");
$logs = fetch_all('SELECT a.*, u.name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.created_at DESC, a.id DESC LIMIT 7');
$topCourses = fetch_all(COURSE_SELECT . " WHERE c.status = 'published' ORDER BY enrolled_count DESC LIMIT 5");
$logIcons = ['login' => 'log-in', 'logout' => 'log-out', 'course_approved' => 'badge-check', 'course_created' => 'circle-plus', 'register' => 'user-plus',
    'enroll' => 'user-plus', 'login_failed' => 'shield-alert', 'certificate_issued' => 'award', 'user_status_changed' => 'user-cog', 'course_rejected' => 'circle-x'];

$pageTitle = 'Admin Dashboard';
$activeNav = 'dashboard';
$useCharts = true;
$inlineScript = "<script>document.addEventListener('DOMContentLoaded',function(){CMS.loadCharts('api/charts.php?scope=admin');});</script>";
include __DIR__ . '/../includes/header.php';
?>
<section class="welcome-hero">
  <div>
    <h1>Good <?= date('H') < 12 ? 'morning' : (date('H') < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $admin['name'])[0]) ?> 👋</h1>
    <p>Here's what's happening across <?= e(app_name()) ?> today, <?= date('l, d F Y') ?>.</p>
    <div class="wh-meta">
      <span class="glass-chip"><?= icon('user-plus') ?><?= (int) $s['students_30'] ?> new students this month</span>
      <span class="glass-chip"><?= icon('trending-up') ?><?= (int) $s['enrollments_30'] ?> enrollments in 30 days</span>
      <?php if ($s['pending_courses'] + $s['instructors_pending']): ?><span class="glass-chip"><?= icon('clock') ?><?= $s['pending_courses'] + $s['instructors_pending'] ?> items need review</span><?php endif; ?>
    </div>
  </div>
  <div class="wh-actions">
    <a class="btn btn-white" href="<?= e(url('courses/form.php')) ?>"><?= icon('circle-plus') ?>New course</a>
    <a class="btn btn-outline-white" href="<?= e(url('reports/index.php')) ?>"><?= icon('file-chart-column') ?>Reports</a>
  </div>
</section>

<div class="stats-grid">
  <?= stat_card('graduation-cap', 'Total students', number_format($s['students']), 'blue', '+' . (int) $s['students_30'] . ' in last 30 days') ?>
  <?= stat_card('presentation', 'Total instructors', number_format($s['instructors']), 'purple', (int) $s['instructors_pending'] . ' awaiting approval') ?>
  <?= stat_card('book-open', 'Total courses', number_format($s['courses']), 'cyan', (int) $s['pending_courses'] . ' pending review') ?>
  <?= stat_card('users', 'Total enrollments', number_format($s['enrollments']), 'orange', '+' . (int) $s['enrollments_30'] . ' this month') ?>
  <?= stat_card('circle-play', 'Active courses', number_format($s['active_courses']), 'green', 'Published & open') ?>
  <?= stat_card('circle-check', 'Completed courses', number_format($s['completions']), 'navy', $completionRate . '% completion rate') ?>
  <?= stat_card('award', 'Certificates issued', number_format($s['certificates']), 'red', 'Verifiable online') ?>
  <?= stat_card('star', 'Average rating', $s['avg_rating'] ?: '—', 'orange', currency($s['revenue']) . ' course revenue') ?>
</div>

<div class="grid grid-main-side mb-section">
  <div class="card">
    <div class="card-header"><div><h3><?= icon('chart-line') ?>Student enrollment trends</h3><p>Enrollments vs. completions — last 12 months</p></div></div>
    <div class="card-body"><div class="chart-box"><canvas data-chart="enrollments" data-type="line"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div>
  </div>
  <div class="card">
    <div class="card-header"><div><h3><?= icon('chart-pie') ?>Enrollments by category</h3><p>Where learners are focusing</p></div></div>
    <div class="card-body"><div class="chart-box"><canvas data-chart="categories" data-type="doughnut"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div>
  </div>
</div>

<div class="grid grid-2 mb-section">
  <div class="card">
    <div class="card-header"><div><h3><?= icon('user-plus') ?>Monthly registrations</h3><p>New students and instructors</p></div></div>
    <div class="card-body"><div class="chart-box"><canvas data-chart="registrations" data-type="bar"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div>
  </div>
  <div class="card">
    <div class="card-header"><div><h3><?= icon('flame') ?>Course popularity</h3><p>Top courses by enrollment</p></div></div>
    <div class="card-body"><div class="chart-box"><canvas data-chart="popularity" data-type="hbar"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div>
  </div>
</div>

<div class="grid grid-main-side mb-section">
  <div class="card">
    <div class="card-header"><div><h3><?= icon('activity') ?>Platform activity overview</h3><p>Learning actions and quiz attempts — last 14 days</p></div></div>
    <div class="card-body"><div class="chart-box sm"><canvas data-chart="activity" data-type="bar"></canvas><div class="chart-loading"><span class="spinner"></span></div></div></div>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('clipboard-check') ?>Pending approvals</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/courses.php?status=pending')) ?>">View all</a></div>
    <?php if (!$pending && !$pendingIns): ?>
      <?= empty_state('check-check', 'All caught up', 'No courses or instructors are waiting for review.') ?>
    <?php else: ?>
      <div class="list">
        <?php foreach ($pending as $c): ?>
          <a class="list-item" href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>"><span class="li-icon tone-orange"><?= icon('book-open') ?></span>
            <span class="li-body"><strong><?= e($c['title']) ?></strong><small>Course · by <?= e($c['instructor_name']) ?></small></span><span class="badge badge-warning">Review</span></a>
        <?php endforeach; ?>
        <?php foreach ($pendingIns as $pi): ?>
          <a class="list-item" href="<?= e(url('admin/user_view.php?id=' . $pi['id'])) ?>"><span class="li-icon tone-purple"><?= icon('user-round') ?></span>
            <span class="li-body"><strong><?= e($pi['name']) ?></strong><small>Instructor · registered <?= time_ago($pi['created_at']) ?></small></span><span class="badge badge-warning">Approve</span></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="grid grid-main-side">
  <div class="card">
    <div class="card-header"><h3><?= icon('users') ?>Recent registrations</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/users.php?role=student')) ?>">Manage users</a></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>User</th><th>Role</th><th>Department</th><th>Status</th><th>Joined</th></tr></thead>
        <tbody>
        <?php foreach ($recentUsers as $u): ?>
          <tr>
            <td><a class="t-user" href="<?= e(url('admin/user_view.php?id=' . $u['id'])) ?>" style="color:inherit"><?= avatar_html($u, 'sm') ?><div><strong><?= e($u['name']) ?></strong><small><?= e($u['email']) ?></small></div></a></td>
            <td><?= e(ucfirst($u['role'])) ?></td>
            <td class="text-muted"><?= e($u['department'] ?? '—') ?></td>
            <td><?= status_badge($u['status']) ?></td>
            <td class="text-muted nowrap"><?= time_ago($u['created_at']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('shield-check') ?>Recent activity</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/audit_logs.php')) ?>">Audit log</a></div>
    <div class="card-body">
      <ul class="timeline">
        <?php foreach ($logs as $l): ?>
          <li><span class="tl-dot"><?= icon($logIcons[$l['action']] ?? 'circle-dot') ?></span>
            <strong><?= e(ucwords(str_replace('_', ' ', $l['action']))) ?></strong>
            <small><?= e($l['name'] ?? 'System') ?> · <?= time_ago($l['created_at']) ?></small></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>

<div class="card mt-4">
  <div class="card-header"><h3><?= icon('trophy') ?>Top performing courses</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('reports/index.php?type=courses')) ?>">Full report</a></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Course</th><th>Instructor</th><th class="num">Students</th><th class="num">Rating</th><th>Avg. progress</th></tr></thead>
      <tbody>
      <?php foreach ($topCourses as $c): $avg = (int) fetch_value('SELECT ROUND(AVG(progress)) FROM enrollments WHERE course_id = ?', [$c['id']]); ?>
        <tr>
          <td><a class="t-course" href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>" style="color:inherit"><?= course_cover_html($c) ?><div><strong><?= e($c['title']) ?></strong><small><?= e($c['category_name']) ?></small></div></a></td>
          <td class="text-muted"><?= e($c['instructor_name']) ?></td>
          <td class="num fw-600"><?= (int) $c['enrolled_count'] ?></td>
          <td class="num"><?= $c['review_count'] ? number_format((float) $c['avg_rating'], 1) . ' ★' : '—' ?></td>
          <td><div class="progress-labeled"><?= progress_bar($avg) ?><span class="pl"><?= $avg ?>%</span></div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
