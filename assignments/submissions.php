<?php
/** Instructor / admin: view submissions for an assignment and grade them. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin', 'instructor');
$a = fetch_one('SELECT * FROM assignments WHERE id = ?', [int_get('id') ?: int_post('assignment_id')]) ?? abort(404, 'Assignment not found.');
$course = require_manageable_course((int) $a['course_id']);
$aid = (int) $a['id'];

if (is_post()) {
    verify_csrf();
    $sub = fetch_one('SELECT * FROM assignment_submissions WHERE id = ? AND assignment_id = ?', [int_post('submission_id'), $aid]) ?? abort(404, 'Submission not found.');
    if (post('action') === 'grade') {
        $marks = post('marks');
        if (!is_numeric($marks) || $marks < 0 || $marks > $a['max_marks']) {
            flash('error', 'Marks must be between 0 and ' . rtrim(rtrim((string) $a['max_marks'], '0'), '.') . '.');
        } else {
            q("UPDATE assignment_submissions SET marks = ?, feedback = ?, status = 'graded', graded_by = ?, graded_at = NOW() WHERE id = ?",
                [round((float) $marks, 2), mb_substr(post('feedback'), 0, 3000) ?: null, user_id(), $sub['id']]);
            notify((int) $sub['user_id'], 'grade', 'Assignment graded', '"' . $a['title'] . '": ' . $marks . '/' . rtrim(rtrim((string) $a['max_marks'], '0'), '.'), 'assignments/view.php?id=' . $aid);
            audit('assignment_graded', 'submission', $sub['id'], $a['title'] . ' → ' . $marks);
            flash('success', 'Grade saved and student notified.');
        }
    } elseif (post('action') === 'return') {
        q("UPDATE assignment_submissions SET status = 'returned', feedback = ? WHERE id = ?", [mb_substr(post('feedback'), 0, 3000) ?: 'Please revise and resubmit.', $sub['id']]);
        notify((int) $sub['user_id'], 'assignment', 'Submission returned for revision', '"' . $a['title'] . '" needs changes. Please resubmit.', 'assignments/view.php?id=' . $aid);
        flash('success', 'Submission returned to the student for revision.');
    }
    redirect('assignments/submissions.php?id=' . $aid . (get('filter') ? '&filter=' . urlencode(get('filter')) : ''));
}

$rows = fetch_all("SELECT u.id AS uid, u.name, u.email, u.avatar, e.progress, s.*
    FROM enrollments e JOIN users u ON u.id = e.user_id
    LEFT JOIN assignment_submissions s ON s.assignment_id = ? AND s.user_id = e.user_id
    WHERE e.course_id = ? AND e.status <> 'dropped' ORDER BY s.status = 'submitted' DESC, s.submitted_at IS NULL, s.submitted_at DESC, u.name", [$aid, $a['course_id']]);
$filter = get('filter');
$filtered = array_filter($rows, fn($r) => match ($filter) {
    'pending' => $r['status'] === 'submitted', 'graded' => $r['status'] === 'graded', 'late' => (int) $r['is_late'] === 1, 'missing' => !$r['id'], default => true,
});
$graded = array_filter($rows, fn($r) => $r['status'] === 'graded');
$avg = $graded ? round(array_sum(array_map(fn($r) => $r['marks'], $graded)) / count($graded), 1) : null;
$counts = ['pending' => count(array_filter($rows, fn($r) => $r['status'] === 'submitted')), 'graded' => count($graded),
           'late' => count(array_filter($rows, fn($r) => (int) $r['is_late'] === 1)), 'missing' => count(array_filter($rows, fn($r) => !$r['id']))];
$max = rtrim(rtrim((string) $a['max_marks'], '0'), '.');

$pageTitle = 'Submissions · ' . $a['title'];
$activeNav = 'assignments';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('assignments/index.php')) ?>">Assignments</a><?= icon('chevron-right') ?><a href="<?= e(url('courses/view.php?id=' . $course['id'])) ?>"><?= e($course['title']) ?></a></div>
<div class="page-header">
  <div><h1><?= e($a['title']) ?></h1><p>Due <?= fmt_datetime($a['due_date']) ?> (<?= time_ago($a['due_date']) ?>) · <?= $max ?> marks · <?= $a['allow_late'] ? 'late submissions accepted' : 'no late submissions' ?></p></div>
  <div class="page-actions"><a class="btn btn-secondary" href="<?= e(url('reports/index.php?type=assignments&course_id=' . $course['id'])) ?>"><?= icon('file-chart-column') ?>Assignment report</a></div>
</div>
<div class="stats-grid">
  <?= stat_card('users', 'Students', count($rows), 'blue') ?>
  <?= stat_card('inbox', 'Submitted', count($rows) - $counts['missing'], 'purple', $counts['missing'] . ' missing') ?>
  <?= stat_card('hourglass', 'To grade', $counts['pending'], 'orange') ?>
  <?= stat_card('badge-check', 'Average marks', $avg !== null ? $avg . ' / ' . $max : '—', 'green', $counts['late'] . ' late submissions') ?>
</div>
<div class="card">
  <div class="card-header">
    <div class="pill-tabs">
      <?php foreach (['' => 'All (' . count($rows) . ')', 'pending' => 'To grade (' . $counts['pending'] . ')', 'graded' => 'Graded (' . $counts['graded'] . ')', 'late' => 'Late (' . $counts['late'] . ')', 'missing' => 'Missing (' . $counts['missing'] . ')'] as $k => $v): ?>
        <a href="<?= e(query_url(['filter' => $k])) ?>" class="<?= $filter === $k ? 'active' : '' ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php if (!$filtered): ?><?= empty_state('inbox', 'No submissions in this view') ?><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Student</th><th>Submitted</th><th>Submission</th><th>Status</th><th class="num">Marks</th><th class="text-right">Action</th></tr></thead>
    <tbody>
    <?php foreach ($filtered as $r): ?>
      <tr>
        <td><div class="t-user"><?= avatar_html($r, 'sm') ?><div><strong><?= e($r['name']) ?></strong><small><?= e($r['email']) ?> · <?= (int) $r['progress'] ?>% course progress</small></div></div></td>
        <td class="nowrap small"><?= $r['submitted_at'] ? fmt_datetime($r['submitted_at']) . ($r['is_late'] ? '<div class="text-danger xsmall fw-600">Late</div>' : '<div class="text-success xsmall">On time</div>') : '<span class="text-soft">—</span>' ?></td>
        <td style="max-width:300px">
          <?php if ($r['id']): ?>
            <?php if ($r['submission_text']): ?><div class="small text-muted"><?= e(str_limit($r['submission_text'], 90)) ?></div><?php endif; ?>
            <?php if ($r['file_path']): ?><a class="small fw-600" href="<?= e(url('download.php?type=submission&id=' . $r['id'])) ?>"><?= icon('paperclip', 'icon-sm') ?> <?= e(str_limit($r['file_name'], 32)) ?></a><?php endif; ?>
          <?php else: ?><span class="text-soft small">Not submitted</span><?php endif; ?>
        </td>
        <td><?= $r['id'] ? status_badge($r['status']) : status_badge('pending') ?></td>
        <td class="num fw-600"><?= $r['status'] === 'graded' ? rtrim(rtrim((string) $r['marks'], '0'), '.') . '<span class="text-soft">/' . $max . '</span>' : '—' ?></td>
        <td class="text-right">
          <?php if ($r['id']): ?>
            <button class="btn <?= $r['status'] === 'graded' ? 'btn-ghost' : 'btn-primary' ?> btn-sm" data-modal-open="#gradeModal"
              data-fill='<?= e(json_encode(['submission_id' => $r['id'], 'marks' => $r['marks'] !== null ? (float) $r['marks'] : '', 'feedback' => $r['feedback'] ?? '', '_title' => 'Evaluate: ' . $r['name'], 'sub_text' => $r['submission_text'] ?? ''])) ?>'>
              <?= icon($r['status'] === 'graded' ? 'pencil' : 'check-check') ?><?= $r['status'] === 'graded' ? 'Edit grade' : 'Grade' ?></button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="modal" id="gradeModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="assignment_id" value="<?= $aid ?>"><input type="hidden" name="submission_id">
      <div class="modal-header"><h3><?= icon('badge-check') ?><span data-modal-title>Evaluate submission</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Student response</label><textarea class="form-control" name="sub_text" rows="4" readonly></textarea></div>
        <div class="form-group"><label class="form-label">Marks (out of <?= $max ?>)<span class="req">*</span></label><input class="form-control" type="number" name="marks" min="0" max="<?= e($a['max_marks']) ?>" step="0.5" required></div>
        <div class="form-group mb-0"><label class="form-label">Feedback</label><textarea class="form-control" name="feedback" rows="4" placeholder="What went well and what can be improved?"></textarea></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-ghost" name="action" value="return" formnovalidate><?= icon('undo-2') ?>Return for revision</button>
        <button class="btn btn-primary" name="action" value="grade"><?= icon('save') ?>Save grade</button>
      </div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
