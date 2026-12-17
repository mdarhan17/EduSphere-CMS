<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/materials_actions.php';
require_role('admin');

if (is_post()) handle_material_post('admin/materials.php' . (get('course_id') ? '?course_id=' . int_get('course_id') : ''));

$courseId = int_get('course_id');
$type = get('type');
$q = get('q');
$where = '1=1';
$params = [];
if ($courseId) { $where .= ' AND m.course_id = ?'; $params[] = $courseId; }
if ($type !== '') {
    $groups = ['pdf' => ['pdf'], 'doc' => ['doc', 'docx', 'txt'], 'ppt' => ['ppt', 'pptx'], 'video' => ['mp4', 'webm', 'mov'], 'other' => ['xls', 'xlsx', 'zip', 'jpg', 'jpeg', 'png', 'webp', 'gif']];
    if (isset($groups[$type])) { $where .= ' AND m.file_type IN (' . in_placeholders($groups[$type]) . ')'; $params = array_merge($params, $groups[$type]); }
}
if ($q !== '') { $where .= ' AND m.title LIKE ?'; $params[] = '%' . addcslashes($q, '%_\\') . '%'; }

$total = (int) fetch_value("SELECT COUNT(*) FROM course_materials m WHERE $where", $params);
$p = paginate($total, 15);
$rows = fetch_all("SELECT m.*, c.title AS course_title, u.name AS uploader FROM course_materials m JOIN courses c ON c.id = m.course_id LEFT JOIN users u ON u.id = m.uploaded_by
                   WHERE $where ORDER BY m.created_at DESC LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));
$sum = fetch_one('SELECT COUNT(*) n, COALESCE(SUM(file_size),0) size, COALESCE(SUM(downloads),0) dl FROM course_materials');

$pageTitle = 'Course Materials';
$activeNav = 'materials';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Course Materials</h1><p>All downloadable resources across every course.</p></div>
  <div class="page-actions"><button class="btn btn-primary" data-modal-open="#materialModal" data-reset><?= icon('upload') ?>Upload material</button></div>
</div>
<div class="stats-grid">
  <?= stat_card('folder-open', 'Total files', (int) $sum['n'], 'blue') ?>
  <?= stat_card('hard-drive', 'Storage used', format_bytes($sum['size']), 'purple') ?>
  <?= stat_card('download', 'Total downloads', number_format($sum['dl']), 'green') ?>
</div>
<div class="card">
  <div class="card-header">
    <form class="filters" method="get">
      <div class="input-icon"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search materials…"></div>
      <select class="form-select" name="course_id" data-autosubmit><option value="">All courses</option><?= managed_course_options($courseId ?: null) ?></select>
      <select class="form-select" name="type" data-autosubmit><?= select_options(['' => 'All types', 'pdf' => 'PDF', 'doc' => 'Documents', 'ppt' => 'Presentations', 'video' => 'Videos', 'other' => 'Other'], $type) ?></select>
    </form>
  </div>
  <?php if (!$rows): ?><?= empty_state('folder-open', 'No materials found', 'Upload PDFs, slides, documents or videos for your courses.') ?><?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>File</th><th>Course</th><th>Uploaded by</th><th class="num">Size</th><th class="num">Downloads</th><th>Date</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $m): ?>
        <tr>
          <td><div class="t-user"><span class="li-icon tone-blue" style="width:38px;height:38px;border-radius:10px;display:grid;place-items:center"><?= icon(file_icon($m['file_type'])) ?></span><div><strong><?= e($m['title']) ?></strong><small><?= e(strtoupper($m['file_type'])) ?> · <?= e($m['file_name']) ?></small></div></div></td>
          <td><a href="<?= e(url('courses/materials.php?course_id=' . $m['course_id'])) ?>"><?= e(str_limit($m['course_title'], 40)) ?></a></td>
          <td class="text-muted"><?= e($m['uploader'] ?? '—') ?></td>
          <td class="num"><?= format_bytes($m['file_size']) ?></td>
          <td class="num"><?= (int) $m['downloads'] ?></td>
          <td class="text-muted nowrap"><?= fmt_date($m['created_at']) ?></td>
          <td><div class="t-actions">
            <a class="btn btn-ghost btn-icon" href="<?= e(url('download.php?type=material&id=' . $m['id'])) ?>" title="Download"><?= icon('download') ?></a>
            <form method="post" data-confirm="Delete “<?= e($m['title']) ?>”? The file will be removed from the server." data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete"><?= icon('trash-2') ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($p) ?>
  <?php endif; ?>
</div>
<?= material_upload_modal(managed_course_options($courseId ?: null)) ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
