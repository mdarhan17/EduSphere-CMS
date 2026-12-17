<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];
$isManager = in_array($user['role'], ['admin', 'instructor'], true);

/* ===================================================================== MANAGER */
if ($isManager) {
    if (is_post()) {
        verify_csrf();
        $action = post('action');
        if ($action === 'save') {
            $course = get_course(int_post('course_id'));
            if (!$course || !can_manage_course($course)) abort(403, 'You cannot add assignments to this course.');
            $data = ['title' => post('title'), 'description' => post('description'), 'due_date' => post('due_date'), 'max_marks' => post('max_marks', '100')];
            $errors = validate($data, ['title' => 'required|min:3|max:180', 'description' => 'required|min:10|max:10000', 'due_date' => 'required|datetime', 'max_marks' => 'required|numeric|between:1,1000'], ['due_date' => 'Due date', 'max_marks' => 'Maximum marks']);
            if ($errors) { flash('error', reset($errors)); back('assignments/index.php'); }
            $existing = int_post('id') ? fetch_one('SELECT * FROM assignments WHERE id = ?', [int_post('id')]) : null;
            if ($existing && !can_manage_course(get_course((int) $existing['course_id']))) abort(403);
            try { $file = upload_file('attachment', ['document', 'image'], 'assignments'); } catch (RuntimeException $ex) { flash('error', $ex->getMessage()); back('assignments/index.php'); }
            $due = date('Y-m-d H:i:s', strtotime($data['due_date']));
            if ($existing) {
                $att = $existing['attachment']; $attName = $existing['attachment_name'];
                if ($file) { delete_upload($att); $att = $file['path']; $attName = $file['name']; }
                if (post('remove_attachment') && !$file) { delete_upload($att); $att = $attName = null; }
                q('UPDATE assignments SET course_id = ?, title = ?, description = ?, due_date = ?, max_marks = ?, allow_late = ?, attachment = ?, attachment_name = ? WHERE id = ?',
                    [$course['id'], $data['title'], $data['description'], $due, (float) $data['max_marks'], post('allow_late') ? 1 : 0, $att, $attName, $existing['id']]);
                audit('assignment_updated', 'assignment', $existing['id'], $data['title']);
                flash('success', 'Assignment updated.');
            } else {
                q('INSERT INTO assignments (course_id, title, description, due_date, max_marks, allow_late, attachment, attachment_name, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$course['id'], $data['title'], $data['description'], $due, (float) $data['max_marks'], post('allow_late') ? 1 : 0, $file['path'] ?? null, $file['name'] ?? null, $uid]);
                $aid = last_id();
                notify_many(course_student_ids((int) $course['id']), 'assignment', 'New assignment: ' . $data['title'], $course['title'] . ' · due ' . fmt_datetime($due), 'assignments/view.php?id=' . $aid);
                audit('assignment_created', 'assignment', $aid, $data['title']);
                flash('success', 'Assignment created and students notified.');
            }
            back('assignments/index.php');
        }
        $a = fetch_one('SELECT * FROM assignments WHERE id = ?', [int_post('id')]) ?? abort(404);
        $course = get_course((int) $a['course_id']);
        if (!can_manage_course($course)) abort(403);
        if ($action === 'delete') {
            delete_upload($a['attachment']);
            foreach (fetch_all('SELECT file_path FROM assignment_submissions WHERE assignment_id = ?', [$a['id']]) as $s) delete_upload($s['file_path']);
            q('DELETE FROM assignments WHERE id = ?', [$a['id']]);
            audit('assignment_deleted', 'assignment', $a['id'], $a['title']);
            flash('success', 'Assignment deleted.');
        } elseif ($action === 'remind') {
            $missing = array_column(fetch_all("SELECT e.user_id FROM enrollments e LEFT JOIN assignment_submissions s ON s.assignment_id = ? AND s.user_id = e.user_id
                WHERE e.course_id = ? AND e.status = 'active' AND s.id IS NULL", [$a['id'], $a['course_id']]), 'user_id');
            notify_many($missing, 'assignment', 'Reminder: ' . $a['title'], 'Due ' . fmt_datetime($a['due_date']) . ' in ' . $course['title'] . '.', 'assignments/view.php?id=' . $a['id']);
            flash('success', 'Reminder sent to ' . count($missing) . ' student(s) who have not submitted.');
        }
        back('assignments/index.php');
    }

    [$scope, $params] = course_scope($user);
    $courseId = int_get('course_id');
    $where = $scope;
    if ($courseId) { $where .= ' AND c.id = ?'; $params[] = $courseId; }
    $rows = fetch_all("SELECT a.*, c.title AS course_title,
        (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = a.course_id AND e.status <> 'dropped') AS students,
        (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id) AS submitted,
        (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id AND s.status = 'submitted') AS to_grade,
        (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id = a.id AND s.is_late = 1) AS late,
        (SELECT ROUND(AVG(s.marks / a.max_marks * 100)) FROM assignment_submissions s WHERE s.assignment_id = a.id AND s.status = 'graded') AS avg_pct
        FROM assignments a JOIN courses c ON c.id = a.course_id WHERE $where ORDER BY a.due_date DESC", $params);
    $stats = ['total' => count($rows), 'to_grade' => array_sum(array_column($rows, 'to_grade')), 'submitted' => array_sum(array_column($rows, 'submitted')), 'late' => array_sum(array_column($rows, 'late'))];

    $pageTitle = 'Assignments';
    $activeNav = 'assignments';
    include __DIR__ . '/../includes/header.php';
    ?>
    <div class="page-header">
      <div><h1>Assignments</h1><p>Create assignments, track submissions and evaluate student work.</p></div>
      <div class="page-actions">
        <form method="get"><select class="form-select" name="course_id" data-autosubmit><option value="">All my courses</option><?= managed_course_options($courseId ?: null) ?></select></form>
        <button class="btn btn-primary" data-modal-open="#asgModal" data-reset data-fill='<?= e(json_encode(['_title' => 'New assignment', 'id' => '', 'course_id' => $courseId ?: '', 'max_marks' => 100, 'allow_late' => 1, 'due_date' => date('Y-m-d\TH:i', strtotime('+7 days 23:59'))])) ?>'><?= icon('circle-plus') ?>New assignment</button>
      </div>
    </div>
    <div class="stats-grid">
      <?= stat_card('clipboard-list', 'Assignments', $stats['total'], 'blue') ?>
      <?= stat_card('inbox', 'Submissions', $stats['submitted'], 'purple') ?>
      <?= stat_card('hourglass', 'Awaiting grading', $stats['to_grade'], 'orange') ?>
      <?= stat_card('alarm-clock', 'Late submissions', $stats['late'], 'red') ?>
    </div>
    <div class="card">
      <?php if (!$rows): ?><?= empty_state('clipboard-list', 'No assignments yet', 'Create an assignment for one of your courses.') ?><?php else: ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Assignment</th><th>Due date</th><th>Submissions</th><th class="num">To grade</th><th class="num">Avg. score</th><th class="text-right">Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $a): $past = strtotime($a['due_date']) < time();
          $fill = ['_title' => 'Edit assignment', 'id' => $a['id'], 'course_id' => $a['course_id'], 'title' => $a['title'], 'description' => $a['description'], 'due_date' => date('Y-m-d\TH:i', strtotime($a['due_date'])), 'max_marks' => (float) $a['max_marks'], 'allow_late' => $a['allow_late']]; ?>
          <tr>
            <td><a href="<?= e(url('assignments/submissions.php?id=' . $a['id'])) ?>" style="color:inherit"><strong><?= e($a['title']) ?></strong></a><div class="small text-soft"><?= e(str_limit($a['course_title'], 45)) ?> · <?= rtrim(rtrim((string) $a['max_marks'], '0'), '.') ?> marks<?= $a['attachment'] ? ' · ' . icon('paperclip', 'icon-sm') : '' ?></div></td>
            <td class="nowrap"><span class="<?= $past ? 'text-muted' : 'fw-600' ?>"><?= fmt_datetime($a['due_date']) ?></span><div class="xsmall <?= $past ? 'text-soft' : 'text-warning' ?>"><?= $past ? 'Closed ' : 'Due ' ?><?= time_ago($a['due_date']) ?></div></td>
            <td style="min-width:160px"><div class="progress-labeled"><?= progress_bar($a['students'] ? $a['submitted'] * 100 / $a['students'] : 0) ?><span class="pl" style="width:auto"><?= (int) $a['submitted'] ?>/<?= (int) $a['students'] ?></span></div><?= $a['late'] ? '<div class="xsmall text-danger">' . (int) $a['late'] . ' late</div>' : '' ?></td>
            <td class="num"><?= $a['to_grade'] ? '<span class="badge badge-warning">' . (int) $a['to_grade'] . '</span>' : '<span class="text-soft">0</span>' ?></td>
            <td class="num"><?= $a['avg_pct'] !== null ? (int) $a['avg_pct'] . '%' : '—' ?></td>
            <td><div class="t-actions">
              <a class="btn btn-soft btn-sm" href="<?= e(url('assignments/submissions.php?id=' . $a['id'])) ?>"><?= icon('check-check') ?>Evaluate</a>
              <div class="dropdown" data-dropdown><button class="btn btn-ghost btn-icon" data-dropdown-toggle><?= icon('ellipsis-vertical') ?></button>
                <div class="dropdown-menu">
                  <button class="dropdown-item" data-modal-open="#asgModal" data-fill='<?= e(json_encode($fill)) ?>'><?= icon('pencil') ?>Edit</button>
                  <?php if (!$past): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="remind"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="dropdown-item"><?= icon('bell-ring') ?>Remind non-submitters</button></form><?php endif; ?>
                  <form method="post" data-confirm="Delete “<?= e($a['title']) ?>” and all its submissions?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="dropdown-item text-danger"><?= icon('trash-2') ?>Delete</button></form>
                </div></div>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>

    <div class="modal" id="asgModal" hidden>
      <div class="modal-dialog modal-lg">
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
          <div class="modal-header"><h3><?= icon('clipboard-list') ?><span data-modal-title>New assignment</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
          <div class="modal-body">
            <div class="form-grid">
              <div class="form-group full"><label class="form-label">Course<span class="req">*</span></label><select class="form-select" name="course_id" required><option value="">Select course</option><?= managed_course_options() ?></select></div>
              <div class="form-group full"><label class="form-label">Title<span class="req">*</span></label><input class="form-control" name="title" required maxlength="180"></div>
              <div class="form-group full"><label class="form-label">Instructions<span class="req">*</span></label><textarea class="form-control" name="description" rows="6" required></textarea></div>
              <div class="form-group"><label class="form-label">Due date &amp; time<span class="req">*</span></label><input class="form-control" type="datetime-local" name="due_date" required></div>
              <div class="form-group"><label class="form-label">Maximum marks<span class="req">*</span></label><input class="form-control" type="number" min="1" max="1000" step="0.5" name="max_marks" value="100" required></div>
              <div class="form-group full"><label class="file-drop"><span class="fd-icon"><?= icon('paperclip') ?></span><span class="fd-text"><strong>Attach brief / resources (optional)</strong><small>PDF, DOC, PPT, ZIP or image</small></span><input type="file" name="attachment"></label></div>
              <div class="form-group full flex gap-4 flex-wrap">
                <label class="switch"><input type="checkbox" name="allow_late" value="1" checked><span class="track"></span>Accept late submissions (flagged as late)</label>
                <label class="check small"><input type="checkbox" name="remove_attachment" value="1"> Remove existing attachment</label>
              </div>
            </div>
          </div>
          <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary"><?= icon('save') ?>Save assignment</button></div>
        </form>
      </div>
    </div>
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

/* ===================================================================== STUDENT */
send_due_reminders($uid);
$rows = fetch_all("SELECT a.*, c.title AS course_title, s.id AS sub_id, s.status AS sub_status, s.submitted_at, s.is_late, s.marks, s.feedback
    FROM assignments a JOIN enrollments e ON e.course_id = a.course_id AND e.user_id = ? AND e.status <> 'dropped'
    JOIN courses c ON c.id = a.course_id
    LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.user_id = ?
    ORDER BY a.due_date ASC", [$uid, $uid]);
$groups = ['upcoming' => [], 'overdue' => [], 'submitted' => [], 'graded' => []];
foreach ($rows as $r) {
    if ($r['sub_status'] === 'graded') $groups['graded'][] = $r;
    elseif ($r['sub_id']) $groups['submitted'][] = $r;
    elseif (strtotime($r['due_date']) < time()) $groups['overdue'][] = $r;
    else $groups['upcoming'][] = $r;
}
$groups['graded'] = array_reverse($groups['graded']);
$tab = array_key_exists(get('tab'), $groups) ? get('tab') : ($groups['upcoming'] ? 'upcoming' : 'graded');
$avg = $groups['graded'] ? round(array_sum(array_map(fn($r) => $r['marks'] / $r['max_marks'] * 100, $groups['graded'])) / count($groups['graded'])) : null;
$meta = ['upcoming' => ['calendar-clock', 'Upcoming'], 'overdue' => ['alarm-clock', 'Overdue'], 'submitted' => ['inbox', 'Submitted'], 'graded' => ['badge-check', 'Graded']];

$pageTitle = 'My Assignments';
$activeNav = 'assignments';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1>My Assignments</h1><p>Track deadlines, submit your work and view instructor feedback.</p></div></div>
<div class="stats-grid">
  <?= stat_card('calendar-clock', 'Upcoming', count($groups['upcoming']), 'blue') ?>
  <?= stat_card('alarm-clock', 'Overdue', count($groups['overdue']), 'red') ?>
  <?= stat_card('inbox', 'Awaiting grade', count($groups['submitted']), 'orange') ?>
  <?= stat_card('badge-check', 'Average score', $avg !== null ? $avg . '%' : '—', 'green', count($groups['graded']) . ' graded') ?>
</div>
<div class="tabs">
  <?php foreach ($meta as $k => [$ic, $lbl]): ?><a href="<?= e(query_url(['tab' => $k])) ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= icon($ic) ?><?= $lbl ?><span class="count"><?= count($groups[$k]) ?></span></a><?php endforeach; ?>
</div>
<?php if (!$groups[$tab]): ?>
  <div class="card"><?= empty_state($meta[$tab][0], 'Nothing here', $tab === 'upcoming' ? 'You have no upcoming assignments. Great job staying on top of things!' : 'No assignments in this category.') ?></div>
<?php else: ?>
  <div class="grid grid-2">
    <?php foreach ($groups[$tab] as $a): $dueTs = strtotime($a['due_date']); $hoursLeft = ($dueTs - time()) / 3600; ?>
      <a class="card card-hover" href="<?= e(url('assignments/view.php?id=' . $a['id'])) ?>" style="color:inherit">
        <div class="card-body">
          <div class="flex-between mb-2"><span class="small text-soft fw-600"><?= e(str_limit($a['course_title'], 40)) ?></span>
            <?php if ($tab === 'graded'): ?><span class="badge badge-success"><?= rtrim(rtrim((string) $a['marks'], '0'), '.') ?>/<?= rtrim(rtrim((string) $a['max_marks'], '0'), '.') ?></span>
            <?php elseif ($tab === 'submitted'): ?><?= $a['is_late'] ? '<span class="badge badge-danger">Late</span>' : '<span class="badge badge-info">Submitted</span>' ?>
            <?php elseif ($tab === 'overdue'): ?><span class="badge badge-danger">Overdue</span>
            <?php else: ?><span class="badge <?= $hoursLeft < 48 ? 'badge-warning' : 'badge-primary' ?>">Due <?= time_ago($a['due_date']) ?></span><?php endif; ?>
          </div>
          <h3 class="mb-1"><?= e($a['title']) ?></h3>
          <p class="small text-muted mb-2"><?= e(str_limit($a['description'], 120)) ?></p>
          <div class="thread-meta"><span><?= icon('calendar') ?><?= fmt_datetime($a['due_date']) ?></span><span><?= icon('target') ?><?= rtrim(rtrim((string) $a['max_marks'], '0'), '.') ?> marks</span>
            <?php if ($a['submitted_at']): ?><span><?= icon('send') ?>Submitted <?= time_ago($a['submitted_at']) ?></span><?php endif; ?></div>
          <?php if ($tab === 'graded' && $a['feedback']): ?><div class="explanation mt-2"><?= icon('message-square-quote', 'icon-sm') ?> <?= e(str_limit($a['feedback'], 120)) ?></div><?php endif; ?>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
