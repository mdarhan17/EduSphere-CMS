<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
$uid = (int) $user['id'];

$tab = in_array(get('tab'), ['active', 'completed', 'all'], true) ? get('tab') : 'active';
$all = fetch_all(COURSE_SELECT . " JOIN enrollments en ON en.course_id = c.id AND en.user_id = ? AND en.status <> 'dropped'
    ORDER BY COALESCE((SELECT MAX(lp.last_viewed_at) FROM lesson_progress lp WHERE lp.user_id = en.user_id AND lp.course_id = c.id), en.enrolled_at) DESC", [$uid]);
$enr = array_column(fetch_all('SELECT * FROM enrollments WHERE user_id = ?', [$uid]), null, 'course_id');
$certs = array_column(fetch_all("SELECT course_id, certificate_code FROM certificates WHERE user_id = ? AND status = 'valid'", [$uid]), 'certificate_code', 'course_id');
$groups = ['active' => [], 'completed' => [], 'all' => $all];
foreach ($all as $c) $groups[$enr[$c['id']]['status'] === 'completed' ? 'completed' : 'active'][] = $c;
$dropped = fetch_all("SELECT c.id, c.title FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE e.user_id = ? AND e.status = 'dropped'", [$uid]);

$pageTitle = 'My Courses';
$activeNav = 'my_courses';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>My Courses</h1><p><?= count($all) ?> enrolled · <?= count($groups['completed']) ?> completed · <?= count($certs) ?> certificates earned</p></div>
  <div class="page-actions"><a class="btn btn-primary" href="<?= e(url('courses/index.php')) ?>"><?= icon('compass') ?>Find more courses</a></div>
</div>
<div class="tabs">
  <?php foreach (['active' => ['circle-play', 'In progress'], 'completed' => ['circle-check', 'Completed'], 'all' => ['layout-grid', 'All courses']] as $k => [$ic, $lbl]): ?>
    <a href="<?= e(query_url(['tab' => $k])) ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= icon($ic) ?><?= $lbl ?><span class="count"><?= count($groups[$k]) ?></span></a>
  <?php endforeach; ?>
</div>
<?php if (!$groups[$tab]): ?>
  <div class="card"><?= empty_state($tab === 'completed' ? 'trophy' : 'book-open', $tab === 'completed' ? 'No completed courses yet' : 'No courses here', $tab === 'completed' ? 'Finish all lessons in a course to complete it and earn a certificate.' : 'Enroll in a course to start learning.', '<a class="btn btn-primary" href="' . e(url('courses/index.php')) . '">Browse courses</a>') ?></div>
<?php else: ?>
  <div class="grid grid-courses">
    <?php foreach ($groups[$tab] as $c): $e = $enr[$c['id']]; ?>
      <article class="course-card">
        <a class="course-card-cover" href="<?= e(url('lessons/learn.php?course_id=' . $c['id'])) ?>"><?= course_cover_html($c) ?><span class="chip chip-level"><?= e(ucfirst($c['level'])) ?></span></a>
        <div class="course-card-body">
          <div class="course-card-top"><span class="course-card-cat" style="--cat:<?= e($c['category_color'] ?? '#2f5bea') ?>"><?= e($c['category_name']) ?></span><?= $e['status'] === 'completed' ? status_badge('completed') : '' ?></div>
          <h3 class="course-card-title"><a href="<?= e(url('lessons/learn.php?course_id=' . $c['id'])) ?>"><?= e($c['title']) ?></a></h3>
          <div class="course-card-meta"><span><?= icon('user-round') ?><?= e($c['instructor_name']) ?></span><span><?= icon('play-circle') ?><?= (int) $c['lesson_count'] ?> lessons</span></div>
        </div>
        <div class="course-card-progress"><div class="flex-between"><span><?= (int) $e['progress'] ?>% complete</span><span class="text-soft">Enrolled <?= fmt_date($e['enrolled_at'], 'd M Y') ?></span></div><?= progress_bar($e['progress']) ?></div>
        <div class="course-card-footer">
          <a class="btn btn-primary btn-sm" href="<?= e(url('lessons/learn.php?course_id=' . $c['id'])) ?>"><?= icon($e['progress'] > 0 ? 'play' : 'circle-play') ?><?= $e['status'] === 'completed' ? 'Review' : ($e['progress'] > 0 ? 'Continue' : 'Start') ?></a>
          <div class="flex gap-1">
            <?php if (isset($certs[$c['id']])): ?><a class="btn btn-success-soft btn-icon" title="Certificate" href="<?= e(url('certificates/view.php?code=' . $certs[$c['id']])) ?>"><?= icon('award') ?></a><?php endif; ?>
            <a class="btn btn-ghost btn-icon" title="Materials" href="<?= e(url('courses/materials.php?course_id=' . $c['id'])) ?>"><?= icon('folder-open') ?></a>
            <div class="dropdown" data-dropdown><button class="btn btn-ghost btn-icon" data-dropdown-toggle aria-label="More"><?= icon('ellipsis-vertical') ?></button>
              <div class="dropdown-menu">
                <a href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>"><?= icon('info') ?>Course details</a>
                <a href="<?= e(url('courses/discussion.php?course_id=' . $c['id'])) ?>"><?= icon('messages-square') ?>Discussion board</a>
                <a href="<?= e(url('announcements.php?course_id=' . $c['id'])) ?>"><?= icon('megaphone') ?>Announcements</a>
                <a href="<?= e(url('courses/view.php?id=' . $c['id'] . '#reviews')) ?>"><?= icon('star') ?>Rate this course</a>
                <?php if ($e['status'] !== 'completed'): ?>
                  <div class="dropdown-divider"></div>
                  <form method="post" action="<?= e(url('courses/enroll.php')) ?>" data-confirm="Leave “<?= e($c['title']) ?>”? Your progress is kept if you re-join later." data-confirm-ok="Leave course"><?= csrf_field() ?><input type="hidden" name="action" value="drop"><input type="hidden" name="course_id" value="<?= (int) $c['id'] ?>"><button class="dropdown-item text-danger"><?= icon('log-out') ?>Leave course</button></form>
                <?php endif; ?>
              </div></div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php if ($dropped && $tab === 'all'): ?>
  <div class="card mt-4"><div class="card-header"><h3><?= icon('archive') ?>Courses you left</h3></div><div class="list">
    <?php foreach ($dropped as $d): ?><div class="list-item"><span class="li-body"><strong><?= e($d['title']) ?></strong></span><form method="post" action="<?= e(url('courses/enroll.php')) ?>"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= (int) $d['id'] ?>"><button class="btn btn-soft btn-sm"><?= icon('rotate-ccw') ?>Re-join</button></form></div><?php endforeach; ?>
  </div></div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
