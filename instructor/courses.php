<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('instructor', 'admin');
if ($user['role'] === 'admin' && !is_post()) redirect('admin/courses.php');
$uid = (int) $user['id'];

if (is_post()) {
    verify_csrf();
    $course = require_manageable_course(int_post('id'));
    $cid = (int) $course['id'];
    switch (post('action')) {
        case 'submit':
            if ($course['status'] !== 'draft') { flash('error', 'Only draft courses can be submitted for review.'); break; }
            if (!(int) $course['lesson_count']) { flash('error', 'Add at least one lesson before submitting the course for review.'); break; }
            q("UPDATE courses SET status = 'pending', rejection_reason = NULL WHERE id = ?", [$cid]);
            $admins = array_column(fetch_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'"), 'id');
            notify_many($admins, 'course', 'Course pending approval', '"' . $course['title'] . '" was submitted by ' . $user['name'] . '.', 'admin/courses.php?status=pending');
            audit('course_submitted', 'course', $cid, 'Submitted for review');
            flash('success', 'Course submitted! An administrator will review it shortly.');
            break;
        case 'withdraw':
            if ($course['status'] === 'pending') {
                q("UPDATE courses SET status = 'draft' WHERE id = ?", [$cid]);
                flash('success', 'Submission withdrawn — the course is back in draft.');
            }
            break;
    }
    back('instructor/courses.php');
}

$status = get('status');
$where = 'c.instructor_id = ?';
$params = [$uid];
if (in_array($status, ['draft', 'pending', 'published', 'archived'], true)) { $where .= ' AND c.status = ?'; $params[] = $status; }
$courses = fetch_all(COURSE_SELECT . " WHERE $where ORDER BY FIELD(c.status,'published','pending','draft','archived'), c.created_at DESC", $params);
$counts = array_column(fetch_all('SELECT status, COUNT(*) n FROM courses WHERE instructor_id = ? GROUP BY status', [$uid]), 'n', 'status');
$avgProg = array_column(fetch_all('SELECT e.course_id, ROUND(AVG(e.progress)) p, SUM(e.status = \'completed\') done FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = ? GROUP BY e.course_id', [$uid]), null, 'course_id');

$pageTitle = 'My Courses';
$activeNav = 'courses';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>My Courses</h1><p>Create, manage and track the performance of your courses.</p></div>
  <div class="page-actions"><a class="btn btn-primary" href="<?= e(url('courses/form.php')) ?>"><?= icon('circle-plus') ?>Create course</a></div>
</div>
<div class="pill-tabs mb-3">
  <?php foreach (['' => 'All', 'published' => 'Published', 'pending' => 'In review', 'draft' => 'Drafts', 'archived' => 'Archived'] as $k => $v): ?>
    <a href="<?= e(query_url(['status' => $k])) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= $v ?> (<?= $k ? (int) ($counts[$k] ?? 0) : array_sum($counts) ?>)</a>
  <?php endforeach; ?>
</div>
<?php if (!$courses): ?>
  <div class="card"><?= empty_state('book-open', 'No courses here yet', 'Create your first course, add lessons and submit it for review.', '<a class="btn btn-primary" href="' . e(url('courses/form.php')) . '">Create a course</a>') ?></div>
<?php else: ?>
<div class="grid grid-courses">
  <?php foreach ($courses as $c): $ap = $avgProg[$c['id']] ?? null; ?>
    <article class="course-card">
      <a class="course-card-cover" href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>"><?= course_cover_html($c) ?><span class="chip chip-level"><?= e(ucfirst($c['level'])) ?></span><span class="chip chip-price<?= (float) $c['price'] <= 0 ? ' is-free' : '' ?>"><?= e(money($c['price'])) ?></span></a>
      <div class="course-card-body">
        <div class="course-card-top"><span class="course-card-cat" style="--cat:<?= e($c['category_color'] ?? '#2f5bea') ?>"><?= e($c['category_name'] ?? 'General') ?></span><?= status_badge($c['status']) ?></div>
        <h3 class="course-card-title"><a href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>"><?= e($c['title']) ?></a></h3>
        <?php if ($c['status'] === 'draft' && $c['rejection_reason']): ?><p class="small text-danger mb-2"><?= icon('message-square-warning', 'icon-sm') ?> Changes requested: <?= e(str_limit($c['rejection_reason'], 70)) ?></p><?php endif; ?>
        <div class="grid grid-3" style="gap:6px;text-align:center;margin:6px 0 10px">
          <div><div class="fw-700"><?= (int) $c['enrolled_count'] ?></div><div class="xsmall text-soft">Students</div></div>
          <div><div class="fw-700"><?= (int) $c['lesson_count'] ?></div><div class="xsmall text-soft">Lessons</div></div>
          <div><div class="fw-700"><?= $c['review_count'] ? number_format((float) $c['avg_rating'], 1) . '★' : '—' ?></div><div class="xsmall text-soft">Rating</div></div>
        </div>
        <?php if ($ap): ?><div class="flex-between xsmall text-muted fw-600 mb-1"><span>Avg. student progress</span><span><?= (int) $ap['p'] ?>%</span></div><?= progress_bar($ap['p'], 'progress-sm') ?><?php endif; ?>
      </div>
      <div class="course-card-footer">
        <div class="btn-group">
          <a class="btn btn-soft btn-sm" href="<?= e(url('lessons/manage.php?course_id=' . $c['id'])) ?>"><?= icon('layers') ?>Curriculum</a>
          <a class="btn btn-ghost btn-icon" title="Edit" href="<?= e(url('courses/form.php?id=' . $c['id'])) ?>"><?= icon('pencil') ?></a>
          <a class="btn btn-ghost btn-icon" title="Analytics" href="<?= e(url('instructor/analytics.php?course_id=' . $c['id'])) ?>"><?= icon('chart-line') ?></a>
        </div>
        <?php if ($c['status'] === 'draft'): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-primary btn-sm"><?= icon('send') ?>Submit</button></form>
        <?php elseif ($c['status'] === 'pending'): ?>
          <form method="post" data-confirm="Withdraw this course from review?" data-confirm-ok="Withdraw" data-confirm-tone="primary"><?= csrf_field() ?><input type="hidden" name="action" value="withdraw"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-ghost btn-sm">Withdraw</button></form>
        <?php else: ?>
          <a class="btn btn-ghost btn-sm" href="<?= e(url('instructor/students.php?course_id=' . $c['id'])) ?>"><?= icon('users') ?>Students</a>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
