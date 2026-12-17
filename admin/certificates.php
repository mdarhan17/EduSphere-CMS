<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

if (is_post()) {
    verify_csrf();
    $action = post('action');
    if ($action === 'issue') {
        $enr = fetch_one('SELECT e.*, c.title FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE e.id = ?', [int_post('enrollment_id')]) ?? abort(404, 'Enrollment not found.');
        if ($enr['status'] !== 'completed') {
            q("UPDATE enrollments SET status = 'completed', progress = 100, completed_at = NOW() WHERE id = ?", [$enr['id']]);
        }
        $code = issue_certificate((int) $enr['user_id'], (int) $enr['course_id']);
        audit('certificate_manual_issue', 'certificate', null, $code . ' issued manually');
        flash('success', 'Certificate ' . $code . ' issued.');
    } else {
        $cert = fetch_one('SELECT * FROM certificates WHERE id = ?', [int_post('id')]) ?? abort(404, 'Certificate not found.');
        if ($action === 'revoke' || $action === 'restore') {
            $new = $action === 'revoke' ? 'revoked' : 'valid';
            q('UPDATE certificates SET status = ? WHERE id = ?', [$new, $cert['id']]);
            audit('certificate_' . $action, 'certificate', $cert['id'], $cert['certificate_code']);
            if ($new === 'revoked') notify((int) $cert['user_id'], 'certificate', 'Certificate revoked', 'Certificate ' . $cert['certificate_code'] . ' has been revoked. Contact the administrator for details.');
            flash('success', 'Certificate ' . $cert['certificate_code'] . ($new === 'revoked' ? ' revoked.' : ' restored.'));
        } elseif ($action === 'delete') {
            q('DELETE FROM certificates WHERE id = ?', [$cert['id']]);
            audit('certificate_deleted', 'certificate', $cert['id'], $cert['certificate_code']);
            flash('success', 'Certificate deleted.');
        }
    }
    back('admin/certificates.php');
}

$q = get('q');
$status = get('status');
$courseId = int_get('course_id');
$where = '1=1';
$params = [];
if ($q !== '') { $where .= ' AND (ce.certificate_code LIKE ? OR u.name LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($params, $like, $like); }
if (in_array($status, ['valid', 'revoked'], true)) { $where .= ' AND ce.status = ?'; $params[] = $status; }
if ($courseId) { $where .= ' AND ce.course_id = ?'; $params[] = $courseId; }
$total = (int) fetch_value("SELECT COUNT(*) FROM certificates ce JOIN users u ON u.id = ce.user_id WHERE $where", $params);
$p = paginate($total, 15);
$rows = fetch_all("SELECT ce.*, u.name, u.email, u.avatar, c.title AS course_title, i.name AS instructor FROM certificates ce
    JOIN users u ON u.id = ce.user_id JOIN courses c ON c.id = ce.course_id JOIN users i ON i.id = c.instructor_id
    WHERE $where ORDER BY ce.issued_at DESC LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));
$eligible = fetch_all("SELECT e.id, u.name, c.title, e.progress FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id
    WHERE NOT EXISTS (SELECT 1 FROM certificates ce WHERE ce.user_id = e.user_id AND ce.course_id = e.course_id) AND e.progress >= 50
    ORDER BY e.progress DESC, u.name LIMIT 100");
$counts = array_column(fetch_all('SELECT status, COUNT(*) n FROM certificates GROUP BY status'), 'n', 'status');

$pageTitle = 'Certificates';
$activeNav = 'certificates';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Certificates</h1><p>Certificates are generated automatically when a student completes every lesson of a course.</p></div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?= e(url('certificates/verify.php')) ?>" target="_blank"><?= icon('shield-check') ?>Verification page</a>
    <button class="btn btn-primary" data-modal-open="#issueModal"><?= icon('award') ?>Issue manually</button>
  </div>
</div>
<div class="stats-grid">
  <?= stat_card('award', 'Valid certificates', (int) ($counts['valid'] ?? 0), 'green') ?>
  <?= stat_card('ban', 'Revoked', (int) ($counts['revoked'] ?? 0), 'red') ?>
  <?= stat_card('calendar-check', 'Issued this month', (int) fetch_value("SELECT COUNT(*) FROM certificates WHERE issued_at >= DATE_FORMAT(NOW(), '%Y-%m-01')"), 'blue') ?>
</div>
<div class="card">
  <div class="card-header">
    <div class="pill-tabs">
      <?php foreach (['' => 'All', 'valid' => 'Valid', 'revoked' => 'Revoked'] as $k => $v): ?><a href="<?= e(query_url(['status' => $k, 'page' => null])) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= $v ?></a><?php endforeach; ?>
    </div>
    <form class="filters" method="get">
      <input type="hidden" name="status" value="<?= e($status) ?>">
      <div class="input-icon"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Certificate ID or student…"></div>
      <select class="form-select" name="course_id" data-autosubmit><option value="">All courses</option><?= managed_course_options($courseId ?: null) ?></select>
    </form>
  </div>
  <?php if (!$rows): ?><?= empty_state('award', 'No certificates found') ?><?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Certificate ID</th><th>Student</th><th>Course</th><th>Instructor</th><th>Issued</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><code class="fw-600"><?= e($r['certificate_code']) ?></code></td>
          <td><div class="t-user"><?= avatar_html($r, 'sm') ?><div><strong><?= e($r['name']) ?></strong><small><?= e($r['email']) ?></small></div></div></td>
          <td><?= e(str_limit($r['course_title'], 40)) ?></td>
          <td class="text-muted"><?= e($r['instructor']) ?></td>
          <td class="text-muted nowrap"><?= fmt_date($r['issued_at']) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td><div class="t-actions">
            <a class="btn btn-ghost btn-icon" href="<?= e(url('certificates/view.php?code=' . $r['certificate_code'])) ?>" title="View"><?= icon('eye') ?></a>
            <a class="btn btn-ghost btn-icon" href="<?= e(url('certificates/download.php?code=' . $r['certificate_code'])) ?>" title="Download PDF"><?= icon('file-down') ?></a>
            <form method="post" <?= $r['status'] === 'valid' ? 'data-confirm="Revoke this certificate? Verification will show it as revoked." data-confirm-ok="Revoke"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="<?= $r['status'] === 'valid' ? 'revoke' : 'restore' ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn btn-ghost btn-icon <?= $r['status'] === 'valid' ? 'text-danger' : 'text-success' ?>" title="<?= $r['status'] === 'valid' ? 'Revoke' : 'Restore' ?>"><?= icon($r['status'] === 'valid' ? 'ban' : 'rotate-ccw') ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($p) ?>
  <?php endif; ?>
</div>

<div class="modal" id="issueModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="issue">
      <div class="modal-header"><h3><?= icon('award') ?>Issue certificate manually</h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <p class="small text-muted">Marks the enrollment as completed and generates a certificate. Showing enrollments with ≥ 50% progress and no certificate.</p>
        <div class="form-group mb-0"><label class="form-label">Enrollment</label>
          <select class="form-select" name="enrollment_id" required><option value="">Select student & course</option>
            <?php foreach ($eligible as $el): ?><option value="<?= (int) $el['id'] ?>"><?= e($el['name'] . ' — ' . str_limit($el['title'], 45) . ' (' . $el['progress'] . '%)') ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit"><?= icon('award') ?>Issue certificate</button></div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
