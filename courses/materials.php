<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/materials_actions.php';
$cid = int_get('course_id') ?: int_post('course_id');
[$course, $enrollment, $mode] = require_course_access($cid);
if (is_post()) {
    if ($mode !== 'manage') abort(403);
    handle_material_post('courses/materials.php?course_id=' . $cid);
}

$materials = fetch_all('SELECT m.*, u.name AS uploader FROM course_materials m LEFT JOIN users u ON u.id = m.uploaded_by WHERE m.course_id = ? ORDER BY m.created_at DESC', [$cid]);
$lessonFiles = fetch_all("SELECT l.id, l.title, l.file_name, l.file_path, m.title AS module FROM lessons l JOIN course_modules m ON m.id = l.module_id
                          WHERE l.course_id = ? AND l.type = 'document' AND l.file_path IS NOT NULL ORDER BY m.sort_order, l.sort_order", [$cid]);
$locked = [];
if ($mode === 'learn') foreach (lessons_with_state($course, user_id()) as $st) if ($st['locked']) $locked[(int) $st['id']] = true;

$pageTitle = 'Materials · ' . $course['title'];
$activeNav = $mode === 'manage' ? 'courses' : 'my_courses';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('courses/view.php?id=' . $cid)) ?>"><?= e($course['title']) ?></a><?= icon('chevron-right') ?><span>Materials</span></div>
<div class="page-header">
  <div><h1>Learning Materials</h1><p><?= count($materials) ?> downloadable resource<?= count($materials) === 1 ? '' : 's' ?> for <?= e($course['title']) ?></p></div>
  <div class="page-actions">
    <?php if ($mode === 'learn'): ?><a class="btn btn-secondary" href="<?= e(url('lessons/learn.php?course_id=' . $cid)) ?>"><?= icon('circle-play') ?>Continue learning</a><?php endif; ?>
    <?php if ($mode === 'manage'): ?><button class="btn btn-primary" data-modal-open="#materialModal" data-reset><?= icon('upload') ?>Upload material</button><?php endif; ?>
  </div>
</div>

<?php if (!$materials): ?>
  <div class="card mb-section"><?= empty_state('folder-open', 'No materials yet', $mode === 'manage' ? 'Upload PDFs, slides, documents or videos for your students.' : 'Your instructor has not uploaded any materials yet.') ?></div>
<?php else: ?>
  <div class="grid grid-auto mb-section">
    <?php foreach ($materials as $m): ?>
      <div class="card card-hover">
        <div class="card-body">
          <div class="flex gap-3 items-start">
            <span class="stat-icon tone-blue"><?= icon(file_icon($m['file_type'])) ?></span>
            <div class="flex-1" style="min-width:0">
              <h4 class="mb-1"><?= e($m['title']) ?></h4>
              <p class="small text-muted mb-0"><?= e($m['description'] ?: $m['file_name']) ?></p>
            </div>
          </div>
          <div class="flex gap-2 mt-3 flex-wrap">
            <span class="tag"><?= e(strtoupper($m['file_type'])) ?></span>
            <span class="tag"><?= format_bytes($m['file_size']) ?></span>
            <span class="tag"><?= icon('download') ?><?= (int) $m['downloads'] ?></span>
          </div>
        </div>
        <div class="card-footer flex-between">
          <small class="text-soft"><?= time_ago($m['created_at']) ?></small>
          <div class="flex gap-1">
            <?php if ($m['file_type'] === 'pdf'): ?><a class="btn btn-ghost btn-sm" target="_blank" href="<?= e(url('download.php?type=material&inline=1&id=' . $m['id'])) ?>"><?= icon('eye') ?>View</a><?php endif; ?>
            <a class="btn btn-soft btn-sm" href="<?= e(url('download.php?type=material&id=' . $m['id'])) ?>"><?= icon('download') ?>Download</a>
            <?php if ($mode === 'manage'): ?>
              <form method="post" data-confirm="Delete “<?= e($m['title']) ?>”?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete"><?= icon('trash-2') ?></button></form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($lessonFiles): ?>
  <div class="card">
    <div class="card-header"><h3><?= icon('file-text') ?>Lesson notes &amp; documents</h3></div>
    <div class="list">
      <?php foreach ($lessonFiles as $lf): $isLocked = isset($locked[(int) $lf['id']]); ?>
        <div class="list-item">
          <span class="li-icon <?= $isLocked ? 'tone-navy' : 'tone-purple' ?>"><?= icon($isLocked ? 'lock' : 'file-text') ?></span>
          <span class="li-body"><strong><?= e($lf['title']) ?></strong><small><?= e($lf['module']) ?> · <?= e($lf['file_name']) ?></small></span>
          <?php if ($isLocked): ?><span class="badge badge-neutral">Locked</span><?php else: ?>
            <a class="btn btn-soft btn-sm" href="<?= e(url('download.php?type=lesson&id=' . $lf['id'])) ?>"><?= icon('download') ?>Download</a><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>
<?php if ($mode === 'manage') echo material_upload_modal('', $cid); ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
