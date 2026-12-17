<?php
/** Student assignment page: instructions, submission and feedback. */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$a = fetch_one('SELECT * FROM assignments WHERE id = ?', [int_get('id') ?: int_post('id')]) ?? abort(404, 'Assignment not found.');
[$course, $enrollment, $mode] = require_course_access((int) $a['course_id']);
if ($mode === 'manage') redirect('assignments/submissions.php?id=' . $a['id']);
$uid = (int) $user['id'];
$sub = fetch_one('SELECT * FROM assignment_submissions WHERE assignment_id = ? AND user_id = ?', [$a['id'], $uid]);
$past = strtotime($a['due_date']) < time();
$canSubmit = (!$sub || $sub['status'] !== 'graded') && (!$past || $a['allow_late']);

if (is_post()) {
    verify_csrf();
    if (!$canSubmit) { flash('error', $past ? 'The deadline has passed and late submissions are not accepted.' : 'This submission has already been graded.'); redirect('assignments/view.php?id=' . $a['id']); }
    $text = mb_substr(post('submission_text'), 0, 10000);
    try {
        $file = upload_file('file', ['document', 'image'], 'submissions');
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
        redirect('assignments/view.php?id=' . $a['id']);
    }
    if (!$file && $text === '' && empty($sub['file_path'])) { flash('error', 'Please write a response or attach a file.'); redirect('assignments/view.php?id=' . $a['id']); }
    $isLate = $past ? 1 : 0;
    if ($sub) {
        $fp = $sub['file_path']; $fn = $sub['file_name'];
        if ($file) { delete_upload($fp); $fp = $file['path']; $fn = $file['name']; }
        q("UPDATE assignment_submissions SET submission_text = ?, file_path = ?, file_name = ?, submitted_at = NOW(), is_late = ?, status = 'submitted' WHERE id = ?",
            [$text ?: null, $fp, $fn, $isLate, $sub['id']]);
        $msg = 'Your submission was updated.';
    } else {
        q('INSERT INTO assignment_submissions (assignment_id, user_id, submission_text, file_path, file_name, is_late) VALUES (?,?,?,?,?,?)',
            [$a['id'], $uid, $text ?: null, $file['path'] ?? null, $file['name'] ?? null, $isLate]);
        $msg = $isLate ? 'Submitted — note: this submission is marked as late.' : 'Assignment submitted successfully!';
    }
    notify((int) $course['instructor_id'], 'assignment', 'New submission' . ($isLate ? ' (late)' : ''), $user['name'] . ' submitted "' . $a['title'] . '".', 'assignments/submissions.php?id=' . $a['id']);
    log_activity($uid, 'assignment', (int) $a['course_id'], (int) $a['id'], 'Submitted ' . $a['title']);
    flash('success', $msg);
    redirect('assignments/view.php?id=' . $a['id']);
}

$pageTitle = $a['title'];
$activeNav = 'assignments';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('assignments/index.php')) ?>">Assignments</a><?= icon('chevron-right') ?><a href="<?= e(url('courses/view.php?id=' . $course['id'])) ?>"><?= e($course['title']) ?></a></div>
<div class="page-header">
  <div><h1><?= e($a['title']) ?></h1><p><?= e($course['title']) ?> · <?= rtrim(rtrim((string) $a['max_marks'], '0'), '.') ?> marks</p></div>
  <div class="page-actions">
    <?php if ($sub): ?><?= $sub['status'] === 'graded' ? status_badge('graded') : ($sub['is_late'] ? status_badge('late') : status_badge('submitted')) ?><?php elseif ($past): ?><?= status_badge('overdue') ?><?php else: ?><span class="badge badge-primary">Open</span><?php endif; ?>
  </div>
</div>
<div class="grid grid-main-side">
  <div>
    <div class="card">
      <div class="card-header"><h3><?= icon('file-text') ?>Instructions</h3></div>
      <div class="card-body">
        <div class="prose"><?= nl2p($a['description']) ?></div>
        <?php if ($a['attachment']): ?>
          <div class="doc-card mt-3"><span class="stat-icon tone-purple"><?= icon('paperclip') ?></span><div class="flex-1"><strong><?= e($a['attachment_name'] ?: 'Attachment') ?></strong><div class="small text-muted">Assignment resource</div></div><a class="btn btn-soft btn-sm" href="<?= e(url('download.php?type=assignment&id=' . $a['id'])) ?>"><?= icon('download') ?>Download</a></div>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($sub && $sub['status'] === 'graded'): ?>
      <div class="card">
        <div class="card-header"><h3><?= icon('badge-check') ?>Your grade</h3></div>
        <div class="card-body flex gap-4 items-center flex-wrap">
          <?php $pct = round($sub['marks'] / $a['max_marks'] * 100); ?>
          <div class="ring" style="--p:<?= $pct ?>;--size:120px"><div><strong><?= rtrim(rtrim((string) $sub['marks'], '0'), '.') ?></strong><small>of <?= rtrim(rtrim((string) $a['max_marks'], '0'), '.') ?></small></div></div>
          <div class="flex-1">
            <div class="big-number" style="font-size:1.5rem"><?= $pct ?>%</div>
            <p class="small text-muted mb-2">Graded <?= time_ago($sub['graded_at']) ?><?= $sub['is_late'] ? ' · submitted late' : '' ?></p>
            <?php if ($sub['feedback']): ?><div class="explanation"><strong>Instructor feedback:</strong><br><?= nl2p($sub['feedback']) ?></div><?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-header"><h3><?= icon('send') ?><?= $sub ? 'Your submission' : 'Submit your work' ?></h3><?php if ($sub): ?><span class="small text-soft">Submitted <?= fmt_datetime($sub['submitted_at']) ?></span><?php endif; ?></div>
      <div class="card-body">
        <?php if ($sub): ?>
          <?php if ($sub['submission_text']): ?><div class="prose mb-3" style="background:var(--surface-2);padding:14px 16px;border-radius:12px;border:1px solid var(--border)"><?= nl2p($sub['submission_text']) ?></div><?php endif; ?>
          <?php if ($sub['file_path']): ?><div class="doc-card mb-3"><span class="stat-icon tone-blue"><?= icon('file-check') ?></span><div class="flex-1"><strong><?= e($sub['file_name']) ?></strong><div class="small text-muted">Your uploaded file</div></div><a class="btn btn-soft btn-sm" href="<?= e(url('download.php?type=submission&id=' . $sub['id'])) ?>"><?= icon('download') ?>Download</a></div><?php endif; ?>
        <?php endif; ?>
        <?php if ($canSubmit): ?>
          <?php if ($past): ?><div class="alert alert-warning"><?= icon('alarm-clock') ?><div>The deadline has passed. Your submission will be marked as <strong>late</strong>.</div></div><?php endif; ?>
          <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
            <div class="form-group"><label class="form-label"><?= $sub ? 'Update your response' : 'Your response' ?></label><textarea class="form-control" name="submission_text" rows="6" placeholder="Write your answer, notes or a summary of your work…"><?= e($sub['submission_text'] ?? '') ?></textarea></div>
            <div class="form-group"><label class="file-drop"><span class="fd-icon"><?= icon('file-up') ?></span><span class="fd-text"><strong><?= $sub && $sub['file_path'] ? 'Replace uploaded file' : 'Attach a file' ?></strong><small>PDF, DOC, PPT, ZIP or image · max <?= MAX_UPLOAD_MB ?> MB</small></span><input type="file" name="file" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.zip,.jpg,.jpeg,.png"></label></div>
            <div class="form-actions"><button class="btn btn-primary btn-lg"><?= icon('send') ?><?= $sub ? 'Resubmit' : 'Submit assignment' ?></button></div>
          </form>
        <?php elseif (!$sub): ?>
          <div class="alert alert-danger mb-0"><?= icon('lock') ?><div>The deadline has passed and this assignment no longer accepts submissions.</div></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div>
    <div class="card">
      <div class="card-header"><h3><?= icon('info') ?>Details</h3></div>
      <div class="card-body">
        <dl class="kv">
          <dt>Due</dt><dd><?= fmt_datetime($a['due_date']) ?><br><small class="<?= $past ? 'text-danger' : 'text-warning' ?>"><?= $past ? 'Closed ' : 'Due ' ?><?= time_ago($a['due_date']) ?></small></dd>
          <dt>Max marks</dt><dd><?= rtrim(rtrim((string) $a['max_marks'], '0'), '.') ?></dd>
          <dt>Late work</dt><dd><?= $a['allow_late'] ? 'Accepted (flagged)' : 'Not accepted' ?></dd>
          <dt>Status</dt><dd><?= $sub ? ucfirst($sub['status']) . ($sub['is_late'] ? ' · late' : '') : 'Not submitted' ?></dd>
        </dl>
      </div>
    </div>
    <a class="btn btn-secondary btn-block" href="<?= e(url('lessons/learn.php?course_id=' . $course['id'])) ?>"><?= icon('circle-play') ?>Back to course</a>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
