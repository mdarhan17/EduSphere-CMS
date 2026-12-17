<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
$certs = fetch_all('SELECT ce.*, c.title, c.duration_hours, c.level, c.category_id, c.thumbnail, cat.icon AS category_icon, cat.name AS category_name, u.name AS instructor
    FROM certificates ce JOIN courses c ON c.id = ce.course_id LEFT JOIN categories cat ON cat.id = c.category_id JOIN users u ON u.id = c.instructor_id
    WHERE ce.user_id = ? ORDER BY ce.issued_at DESC', [$user['id']]);
$almost = fetch_all("SELECT c.id, c.title, e.progress FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE e.user_id = ? AND e.status = 'active' AND e.progress >= 50 ORDER BY e.progress DESC LIMIT 3", [$user['id']]);

$pageTitle = 'My Certificates';
$activeNav = 'certificates';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1>My Certificates</h1><p>Earned by completing every lesson of a course. Each certificate has a unique, verifiable ID.</p></div></div>
<?php if (!$certs): ?>
  <div class="card mb-section"><?= empty_state('award', 'No certificates yet', 'Complete all lessons in a course to earn your first certificate.', '<a class="btn btn-primary" href="' . e(url('student/my_courses.php')) . '">Go to my courses</a>') ?></div>
<?php else: ?>
  <div class="grid grid-auto mb-section">
    <?php foreach ($certs as $c): ?>
      <div class="card card-hover">
        <div style="position:relative"><?= course_cover_html(['id' => $c['course_id'], 'title' => $c['title'], 'thumbnail' => $c['thumbnail'], 'category_id' => $c['category_id'], 'category_icon' => 'award'], 'cert-cover') ?></div>
        <div class="card-body">
          <div class="flex-between mb-1"><span class="small text-soft fw-600"><?= e($c['category_name']) ?></span><?= status_badge($c['status']) ?></div>
          <h3 class="mb-1"><?= e($c['title']) ?></h3>
          <p class="small text-muted mb-2"><?= e($c['instructor']) ?> · <?= e(rtrim(rtrim((string) $c['duration_hours'], '0'), '.')) ?> hours · issued <?= fmt_date($c['issued_at']) ?></p>
          <code class="small"><?= e($c['certificate_code']) ?></code>
        </div>
        <div class="card-footer flex gap-2">
          <a class="btn btn-soft btn-sm flex-1" href="<?= e(url('certificates/view.php?code=' . $c['certificate_code'])) ?>"><?= icon('eye') ?>View</a>
          <a class="btn btn-primary btn-sm flex-1" href="<?= e(url('certificates/download.php?code=' . $c['certificate_code'])) ?>"><?= icon('file-down') ?>PDF</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php if ($almost): ?>
  <div class="card"><div class="card-header"><h3><?= icon('target') ?>Almost there</h3><p>Finish these courses to earn more certificates</p></div>
    <div class="list"><?php foreach ($almost as $a): ?>
      <a class="list-item" href="<?= e(url('lessons/learn.php?course_id=' . $a['id'])) ?>"><span class="li-body"><strong><?= e($a['title']) ?></strong><small><?= 100 - (int) $a['progress'] ?>% to go</small></span><div style="width:160px"><?= progress_bar($a['progress']) ?></div></a>
    <?php endforeach; ?></div></div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
