<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$id = int_get('id');
$member = fetch_one('SELECT * FROM users WHERE id = ?', [$id]) ?? abort(404, 'User not found.');
$isStudent = $member['role'] === 'student';
$isInstructor = $member['role'] === 'instructor';
$profile = $isStudent
    ? fetch_one('SELECT sp.*, d.name AS department FROM student_profiles sp LEFT JOIN departments d ON d.id = sp.department_id WHERE sp.user_id = ?', [$id])
    : ($isInstructor ? fetch_one('SELECT ip.*, d.name AS department FROM instructor_profiles ip LEFT JOIN departments d ON d.id = ip.department_id WHERE ip.user_id = ?', [$id]) : null);
$profile = $profile ?? [];

if ($isStudent) {
    $enrollments = fetch_all('SELECT e.*, c.title, c.id AS cid, c.category_id, c.thumbnail, cat.name AS category_name, cat.icon AS category_icon,
        (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS lesson_count
        FROM enrollments e JOIN courses c ON c.id = e.course_id LEFT JOIN categories cat ON cat.id = c.category_id WHERE e.user_id = ? ORDER BY e.enrolled_at DESC', [$id]);
    $quizStats = fetch_one("SELECT COUNT(*) attempts, ROUND(AVG(percentage)) avgp, SUM(passed) passed FROM quiz_attempts WHERE user_id = ? AND status = 'submitted'", [$id]);
    $subs = fetch_one("SELECT COUNT(*) n, SUM(status = 'graded') graded, SUM(is_late) late FROM assignment_submissions WHERE user_id = ?", [$id]);
    $certs = fetch_all('SELECT ce.*, c.title FROM certificates ce JOIN courses c ON c.id = ce.course_id WHERE ce.user_id = ? ORDER BY ce.issued_at DESC', [$id]);
    $activity = fetch_all('SELECT * FROM learning_activity WHERE user_id = ? ORDER BY created_at DESC LIMIT 10', [$id]);
    $streak = learning_streak($id);
}
if ($isInstructor) {
    $courses = fetch_all(COURSE_SELECT . ' WHERE c.instructor_id = ? ORDER BY c.created_at DESC', [$id]);
}
$logs = fetch_all('SELECT * FROM audit_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 8', [$id]);

$pageTitle = $member['name'];
$activeNav = $isStudent ? 'students' : 'instructors';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('admin/users.php?role=' . $member['role'])) ?>"><?= e(ucfirst($member['role'])) ?>s</a><?= icon('chevron-right') ?><span><?= e($member['name']) ?></span></div>

<div class="card mb-section">
  <div class="profile-cover" style="height:110px"></div>
  <div class="profile-head">
    <?= avatar_html($member, 'xl') ?>
    <div class="ph-text flex-1">
      <h2><?= e($member['name']) ?> <?= status_badge($member['status']) ?></h2>
      <p><?= e($member['email']) ?> · <?= e(ucfirst($member['role'])) ?><?= !empty($profile['department']) ? ' · ' . e($profile['department']) : '' ?></p>
    </div>
    <div class="flex gap-2 flex-wrap" style="padding-bottom:6px">
      <?php if ($member['role'] !== 'admin'): ?>
        <form method="post" action="<?= e(url('admin/users.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="role" value="<?= e($member['role']) ?>"><input type="hidden" name="id" value="<?= (int) $id ?>">
          <?php if ($member['status'] === 'active'): ?>
            <input type="hidden" name="status" value="inactive"><button class="btn btn-danger-soft"><?= icon('user-x') ?>Deactivate</button>
          <?php else: ?>
            <input type="hidden" name="status" value="active"><button class="btn btn-success"><?= icon('user-check') ?><?= $member['status'] === 'pending' ? 'Approve instructor' : 'Activate' ?></button>
          <?php endif; ?>
        </form>
      <?php endif; ?>
      <a class="btn btn-secondary" href="mailto:<?= e($member['email']) ?>"><?= icon('mail') ?>Email</a>
    </div>
  </div>
</div>

<?php if ($isStudent): ?>
<div class="stats-grid">
  <?= stat_card('book-open', 'Enrolled courses', count($enrollments), 'blue') ?>
  <?= stat_card('circle-check', 'Completed', count(array_filter($enrollments, fn($e) => $e['status'] === 'completed')), 'green') ?>
  <?= stat_card('list-checks', 'Avg. quiz score', ($quizStats['avgp'] ?? null) !== null ? $quizStats['avgp'] . '%' : '—', 'purple', (int) $quizStats['attempts'] . ' attempts') ?>
  <?= stat_card('clipboard-list', 'Assignments', (int) $subs['n'], 'cyan', (int) $subs['graded'] . ' graded · ' . (int) $subs['late'] . ' late') ?>
  <?= stat_card('flame', 'Learning streak', $streak['current'] . ' days', 'orange', 'Longest ' . $streak['longest'] . ' days') ?>
</div>
<?php endif; ?>

<div class="grid grid-main-side">
  <div>
    <?php if ($isStudent): ?>
      <div class="card">
        <div class="card-header"><h3><?= icon('trending-up') ?>Course progress</h3></div>
        <?php if (!$enrollments): ?><?= empty_state('book-open', 'Not enrolled in any course yet') ?><?php else: ?>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>Course</th><th>Enrolled</th><th>Progress</th><th>Status</th><th>Payment</th></tr></thead>
          <tbody>
          <?php foreach ($enrollments as $en): ?>
            <tr>
              <td><a class="t-course" style="color:inherit" href="<?= e(url('courses/view.php?id=' . $en['cid'])) ?>"><?= course_cover_html(['id' => $en['cid'], 'title' => $en['title'], 'thumbnail' => $en['thumbnail'], 'category_id' => $en['category_id'], 'category_icon' => $en['category_icon']]) ?><div><strong><?= e($en['title']) ?></strong><small><?= e($en['category_name']) ?> · <?= (int) $en['lesson_count'] ?> lessons</small></div></a></td>
              <td class="text-muted nowrap"><?= fmt_date($en['enrolled_at']) ?></td>
              <td><div class="progress-labeled"><?= progress_bar($en['progress']) ?><span class="pl"><?= (int) $en['progress'] ?>%</span></div></td>
              <td><?= status_badge($en['status']) ?></td>
              <td><?= status_badge($en['payment_status']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
        <?php endif; ?>
      </div>
      <div class="card">
        <div class="card-header"><h3><?= icon('award') ?>Certificates</h3></div>
        <?php if (!$certs): ?><?= empty_state('award', 'No certificates yet') ?><?php else: ?>
          <div class="list"><?php foreach ($certs as $ce): ?>
            <a class="list-item" href="<?= e(url('certificates/view.php?code=' . $ce['certificate_code'])) ?>"><span class="li-icon tone-green"><?= icon('award') ?></span><span class="li-body"><strong><?= e($ce['title']) ?></strong><small><?= e($ce['certificate_code']) ?> · <?= fmt_date($ce['issued_at']) ?></small></span><?= status_badge($ce['status']) ?></a>
          <?php endforeach; ?></div>
        <?php endif; ?>
      </div>
    <?php elseif ($isInstructor): ?>
      <div class="card">
        <div class="card-header"><h3><?= icon('book-open') ?>Courses by <?= e($member['name']) ?></h3></div>
        <?php if (!$courses): ?><?= empty_state('book-open', 'No courses created yet') ?><?php else: ?>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>Course</th><th>Status</th><th class="num">Students</th><th class="num">Rating</th><th>Created</th></tr></thead>
          <tbody><?php foreach ($courses as $c): ?>
            <tr>
              <td><a class="t-course" style="color:inherit" href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>"><?= course_cover_html($c) ?><div><strong><?= e($c['title']) ?></strong><small><?= e($c['category_name']) ?></small></div></a></td>
              <td><?= status_badge($c['status']) ?></td><td class="num"><?= (int) $c['enrolled_count'] ?></td>
              <td class="num"><?= $c['review_count'] ? number_format((float) $c['avg_rating'], 1) . ' ★' : '—' ?></td><td class="text-muted"><?= fmt_date($c['created_at']) ?></td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h3><?= icon('id-card') ?>Profile</h3></div>
      <div class="card-body">
        <dl class="kv">
          <dt>Phone</dt><dd><?= e($member['phone'] ?: '—') ?></dd>
          <?php if ($isStudent): ?>
            <dt>Roll no.</dt><dd><?= e($profile['enrollment_no'] ?? '—') ?></dd>
            <dt>Semester</dt><dd><?= e($profile['semester'] ?? '—') ?></dd>
            <dt>City</dt><dd><?= e($profile['address'] ?? '—') ?></dd>
          <?php elseif ($isInstructor): ?>
            <dt>Designation</dt><dd><?= e($profile['designation'] ?? '—') ?></dd>
            <dt>Qualification</dt><dd><?= e($profile['qualification'] ?? '—') ?></dd>
            <dt>Experience</dt><dd><?= isset($profile['experience_years']) ? (int) $profile['experience_years'] . ' years' : '—' ?></dd>
            <dt>Expertise</dt><dd><?= e($profile['expertise'] ?? '—') ?></dd>
          <?php endif; ?>
          <dt>Joined</dt><dd><?= fmt_date($member['created_at']) ?></dd>
          <dt>Last login</dt><dd><?= $member['last_login_at'] ? time_ago($member['last_login_at']) : 'Never' ?></dd>
        </dl>
        <?php if ($member['bio']): ?><hr><p class="small text-muted mb-0"><?= nl2p($member['bio']) ?></p><?php endif; ?>
      </div>
    </div>
    <?php if ($isStudent && $activity): ?>
      <div class="card">
        <div class="card-header"><h3><?= icon('activity') ?>Recent learning activity</h3></div>
        <div class="card-body"><ul class="timeline">
          <?php foreach ($activity as $a): ?><li><span class="tl-dot"><?= icon('circle-dot') ?></span><strong><?= e($a['description'] ?: $a['activity_type']) ?></strong><small><?= time_ago($a['created_at']) ?></small></li><?php endforeach; ?>
        </ul></div>
      </div>
    <?php endif; ?>
    <div class="card">
      <div class="card-header"><h3><?= icon('shield-check') ?>Security log</h3></div>
      <?php if (!$logs): ?><?= empty_state('shield-check', 'No audit entries') ?><?php else: ?>
        <div class="list"><?php foreach ($logs as $l): ?>
          <div class="list-item"><span class="li-body"><strong><?= e(ucwords(str_replace('_', ' ', $l['action']))) ?></strong><small><?= e($l['ip_address']) ?> · <?= time_ago($l['created_at']) ?></small></span></div>
        <?php endforeach; ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
