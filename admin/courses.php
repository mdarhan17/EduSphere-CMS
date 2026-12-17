<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');

if (is_post()) {
    verify_csrf();
    $course = get_course(int_post('id')) ?? abort(404, 'Course not found.');
    $cid = (int) $course['id'];
    $insId = (int) $course['instructor_id'];
    switch (post('action')) {
        case 'approve':
            if (!(int) $course['lesson_count']) { flash('error', 'A course needs at least one lesson before it can be published.'); break; }
            q("UPDATE courses SET status = 'published', rejection_reason = NULL, published_at = COALESCE(published_at, NOW()) WHERE id = ?", [$cid]);
            notify($insId, 'course', 'Course approved & published 🎉', '"' . $course['title'] . '" is now live in the catalog.', 'courses/view.php?id=' . $cid);
            audit('course_approved', 'course', $cid, 'Published ' . $course['title']);
            flash('success', '"' . $course['title'] . '" has been published.');
            break;
        case 'reject':
            $reason = post('reason');
            if (mb_strlen($reason) < 5) { flash('error', 'Please provide a reason (at least 5 characters) so the instructor can improve the course.'); break; }
            q("UPDATE courses SET status = 'draft', rejection_reason = ? WHERE id = ?", [mb_substr($reason, 0, 500), $cid]);
            notify($insId, 'course', 'Course needs changes', '"' . $course['title'] . '" was returned: ' . mb_substr($reason, 0, 160), 'courses/form.php?id=' . $cid);
            audit('course_rejected', 'course', $cid, 'Rejected: ' . $reason);
            flash('success', 'Course returned to the instructor with your feedback.');
            break;
        case 'archive':
            q("UPDATE courses SET status = 'archived' WHERE id = ?", [$cid]);
            audit('course_archived', 'course', $cid, 'Archived ' . $course['title']);
            flash('success', 'Course archived. Enrolled students keep access, but it is hidden from the catalog.');
            break;
        case 'unpublish':
            q("UPDATE courses SET status = 'draft' WHERE id = ?", [$cid]);
            audit('course_unpublished', 'course', $cid, 'Moved to draft');
            flash('success', 'Course moved back to draft.');
            break;
        case 'feature':
            q('UPDATE courses SET is_featured = 1 - is_featured WHERE id = ?', [$cid]);
            flash('success', $course['is_featured'] ? 'Removed from featured courses.' : 'Course is now featured on the home page.');
            break;
        case 'delete':
            foreach ([$course['thumbnail'], $course['banner']] as $f) delete_upload($f);
            foreach (fetch_all('SELECT file_path FROM course_materials WHERE course_id = ?', [$cid]) as $m) delete_upload($m['file_path']);
            foreach (fetch_all('SELECT file_path FROM lessons WHERE course_id = ? AND file_path IS NOT NULL', [$cid]) as $l) delete_upload($l['file_path']);
            q('DELETE FROM courses WHERE id = ?', [$cid]);
            audit('course_deleted', 'course', $cid, 'Deleted ' . $course['title'] . ' (' . $course['enrolled_count'] . ' enrollments)');
            flash('success', 'Course deleted permanently.');
            break;
    }
    back('admin/courses.php');
}

$status = get('status');
$cat = int_get('category');
$ins = int_get('instructor');
$q = get('q');
$where = '1=1';
$params = [];
if (in_array($status, ['draft', 'pending', 'published', 'archived'], true)) { $where .= ' AND c.status = ?'; $params[] = $status; }
if ($cat) { $where .= ' AND c.category_id = ?'; $params[] = $cat; }
if ($ins) { $where .= ' AND c.instructor_id = ?'; $params[] = $ins; }
if ($q !== '') { $where .= ' AND (c.title LIKE ? OR c.short_description LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($params, $like, $like); }

$total = (int) fetch_value("SELECT COUNT(*) FROM courses c WHERE $where", $params);
$p = paginate($total, 10);
$courses = fetch_all(COURSE_SELECT . " WHERE $where ORDER BY FIELD(c.status,'pending','published','draft','archived'), c.created_at DESC LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));
$counts = array_column(fetch_all('SELECT status, COUNT(*) n FROM courses GROUP BY status'), 'n', 'status');
$instructors = fetch_all("SELECT id, name FROM users WHERE role = 'instructor' ORDER BY name");

$pageTitle = 'Courses';
$activeNav = 'courses';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Course Management</h1><p>Create, review, publish and archive courses across the platform.</p></div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?= e(url('reports/index.php?type=courses')) ?>"><?= icon('file-chart-column') ?>Course report</a>
    <a class="btn btn-primary" href="<?= e(url('courses/form.php')) ?>"><?= icon('circle-plus') ?>Add course</a>
  </div>
</div>

<?php if (!empty($counts['pending'])): ?>
  <div class="alert alert-warning"><?= icon('clock') ?><div><strong><?= (int) $counts['pending'] ?> course<?= $counts['pending'] > 1 ? 's are' : ' is' ?> awaiting your review.</strong> Approve to publish, or reject with feedback for the instructor. <a href="<?= e(query_url(['status' => 'pending', 'page' => null])) ?>">Show pending</a></div></div>
<?php endif; ?>

<div class="card">
  <div class="card-header">
    <div class="pill-tabs">
      <?php foreach (['' => 'All', 'pending' => 'Pending', 'published' => 'Published', 'draft' => 'Draft', 'archived' => 'Archived'] as $k => $v): ?>
        <a href="<?= e(query_url(['status' => $k, 'page' => null])) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= $v ?> <?= $k ? '(' . (int) ($counts[$k] ?? 0) . ')' : '(' . array_sum($counts) . ')' ?></a>
      <?php endforeach; ?>
    </div>
    <form class="filters" method="get">
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <div class="input-icon"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search courses…"></div>
      <select class="form-select" name="category" data-autosubmit><option value="">All categories</option><?= category_options($cat ?: null) ?></select>
      <select class="form-select" name="instructor" data-autosubmit><option value="">All instructors</option>
        <?php foreach ($instructors as $i): ?><option value="<?= (int) $i['id'] ?>" <?= $ins === (int) $i['id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?>
      </select>
    </form>
  </div>
  <?php if (!$courses): ?>
    <?= empty_state('book-open', 'No courses found', 'Adjust your filters or create a new course.', '<a class="btn btn-primary" href="' . e(url('courses/form.php')) . '">Create course</a>') ?>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Course</th><th>Instructor</th><th>Level</th><th>Status</th><th class="num">Lessons</th><th class="num">Students</th><th class="num">Price</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($courses as $c): ?>
        <tr>
          <td><a class="t-course" style="color:inherit" href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>"><?= course_cover_html($c) ?><div><strong><?= e($c['title']) ?><?= $c['is_featured'] ? ' <span title="Featured" class="text-warning">★</span>' : '' ?></strong><small><?= e($c['category_name'] ?? 'Uncategorised') ?> · <?= fmt_date($c['created_at']) ?></small></div></a></td>
          <td class="text-muted nowrap"><?= e($c['instructor_name']) ?></td>
          <td><?= level_badge($c['level']) ?></td>
          <td><?= status_badge($c['status']) ?><?php if ($c['rejection_reason'] && $c['status'] === 'draft'): ?><div class="xsmall text-danger mt-1" title="<?= e($c['rejection_reason']) ?>">Returned with feedback</div><?php endif; ?></td>
          <td class="num"><?= (int) $c['lesson_count'] ?></td>
          <td class="num"><?= (int) $c['enrolled_count'] ?><?= $c['max_students'] ? '<span class="text-soft">/' . (int) $c['max_students'] . '</span>' : '' ?></td>
          <td class="num"><?= e(money($c['price'])) ?></td>
          <td>
            <div class="t-actions">
              <?php if ($c['status'] === 'pending'): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-success-soft btn-icon" title="Approve & publish"><?= icon('check') ?></button></form>
                <button class="btn btn-danger-soft btn-icon" title="Reject with feedback" data-modal-open="#rejectModal" data-fill='<?= e(json_encode(['id' => $c['id'], '_title' => 'Reject: ' . $c['title'], 'reason' => ''])) ?>'><?= icon('x') ?></button>
              <?php endif; ?>
              <div class="dropdown" data-dropdown>
                <button class="btn btn-ghost btn-icon" data-dropdown-toggle aria-label="More actions"><?= icon('ellipsis-vertical') ?></button>
                <div class="dropdown-menu">
                  <a href="<?= e(url('courses/view.php?id=' . $c['id'])) ?>"><?= icon('eye') ?>View course page</a>
                  <a href="<?= e(url('courses/form.php?id=' . $c['id'])) ?>"><?= icon('pencil') ?>Edit details</a>
                  <a href="<?= e(url('lessons/manage.php?course_id=' . $c['id'])) ?>"><?= icon('layers') ?>Curriculum</a>
                  <a href="<?= e(url('courses/materials.php?course_id=' . $c['id'])) ?>"><?= icon('folder-open') ?>Materials</a>
                  <a href="<?= e(url('instructor/students.php?course_id=' . $c['id'])) ?>"><?= icon('users') ?>Students</a>
                  <a href="<?= e(url('instructor/analytics.php?course_id=' . $c['id'])) ?>"><?= icon('chart-line') ?>Analytics</a>
                  <div class="dropdown-divider"></div>
                  <?php foreach (array_filter([
                      $c['status'] !== 'published' && $c['status'] !== 'pending' ? ['approve', 'circle-check', 'Publish'] : null,
                      $c['status'] === 'published' ? ['unpublish', 'eye-off', 'Move to draft'] : null,
                      $c['status'] !== 'archived' ? ['archive', 'archive', 'Archive'] : null,
                      ['feature', 'star', $c['is_featured'] ? 'Unfeature' : 'Feature on home page'],
                  ]) as [$act, $ic, $lbl]): ?>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="dropdown-item"><?= icon($ic) ?><?= e($lbl) ?></button></form>
                  <?php endforeach; ?>
                  <form method="post" data-confirm="Permanently delete “<?= e($c['title']) ?>”? <?= (int) $c['enrolled_count'] ?> enrollments, lessons, quizzes and certificates will be removed." data-confirm-ok="Delete course">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="dropdown-item text-danger"><?= icon('trash-2') ?>Delete</button>
                  </form>
                </div>
              </div>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($p) ?>
  <?php endif; ?>
</div>

<div class="modal" id="rejectModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="id">
      <div class="modal-header"><h3><?= icon('message-square-warning') ?><span data-modal-title>Reject course</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <p class="text-muted small">The course returns to <strong>Draft</strong> and the instructor is notified with your feedback.</p>
        <div class="form-group mb-0"><label class="form-label">Feedback for the instructor<span class="req">*</span></label><textarea class="form-control" name="reason" rows="4" required placeholder="e.g. Please add at least one quiz and improve the course description."></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-danger" type="submit"><?= icon('send') ?>Send feedback</button></div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
