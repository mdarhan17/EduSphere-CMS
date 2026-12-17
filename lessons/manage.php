<?php
/** Curriculum builder: modules & lessons (admin / owning instructor). */
require_once __DIR__ . '/../includes/bootstrap.php';
$cid = int_get('course_id') ?: int_post('course_id');
$course = require_manageable_course($cid);
$back = 'lessons/manage.php?course_id=' . $cid;

/** Swap an item with its neighbour and renumber sort_order 1..n. */
function move_item(string $table, string $parentCol, int $parentId, int $id, string $dir): void
{
    $ids = array_map('intval', array_column(fetch_all("SELECT id FROM $table WHERE $parentCol = ? ORDER BY sort_order, id", [$parentId]), 'id'));
    $pos = array_search($id, $ids, true);
    if ($pos === false) return;
    $swap = $dir === 'up' ? $pos - 1 : $pos + 1;
    if ($swap < 0 || $swap >= count($ids)) return;
    [$ids[$pos], $ids[$swap]] = [$ids[$swap], $ids[$pos]];
    foreach ($ids as $i => $rid) q("UPDATE $table SET sort_order = ? WHERE id = ?", [$i + 1, $rid]);
}

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $moduleOk = fn($mid) => (bool) fetch_value('SELECT 1 FROM course_modules WHERE id = ? AND course_id = ?', [$mid, $cid]);
    $lessonRow = fn($lid) => fetch_one('SELECT * FROM lessons WHERE id = ? AND course_id = ?', [$lid, $cid]);

    switch ($action) {
        case 'save_module':
            $title = post('title');
            if (mb_strlen($title) < 2 || mb_strlen($title) > 180) { flash('error', 'Module title must be 2–180 characters.'); break; }
            if ($mid = int_post('id')) {
                if (!$moduleOk($mid)) abort(404);
                q('UPDATE course_modules SET title = ?, description = ? WHERE id = ?', [$title, post('description') ?: null, $mid]);
                flash('success', 'Module updated.');
            } else {
                $next = (int) fetch_value('SELECT COALESCE(MAX(sort_order),0) + 1 FROM course_modules WHERE course_id = ?', [$cid]);
                q('INSERT INTO course_modules (course_id, title, description, sort_order) VALUES (?,?,?,?)', [$cid, $title, post('description') ?: null, $next]);
                flash('success', 'Module added. Now add lessons to it.');
            }
            break;
        case 'delete_module':
            $mid = int_post('id');
            if (!$moduleOk($mid)) abort(404);
            foreach (fetch_all('SELECT file_path FROM lessons WHERE module_id = ? AND file_path IS NOT NULL', [$mid]) as $f) delete_upload($f['file_path']);
            q('DELETE FROM course_modules WHERE id = ?', [$mid]);
            audit('module_deleted', 'course', $cid, 'Deleted module #' . $mid);
            flash('success', 'Module and its lessons deleted.');
            break;
        case 'move_module':
            move_item('course_modules', 'course_id', $cid, int_post('id'), post('dir'));
            break;
        case 'save_lesson':
            $mid = int_post('module_id');
            if (!$moduleOk($mid)) { flash('error', 'Choose a valid module.'); break; }
            $data = ['title' => post('title'), 'type' => post('type'), 'duration_minutes' => post('duration_minutes', '10'), 'video_url' => post('video_url')];
            $errors = validate($data, ['title' => 'required|min:2|max:180', 'type' => 'required|in:video,document,text', 'duration_minutes' => 'required|integer|between:1,600', 'video_url' => 'url|max:500'], ['duration_minutes' => 'Duration', 'video_url' => 'Video URL']);
            if ($errors) { flash('error', reset($errors)); break; }
            $existing = int_post('id') ? $lessonRow(int_post('id')) : null;
            if (int_post('id') && !$existing) abort(404);
            $file = null;
            try {
                if ($data['type'] === 'video') $file = upload_file('file', ['video'], 'lessons');
                if ($data['type'] === 'document') $file = upload_file('file', ['document'], 'lessons');
            } catch (RuntimeException $ex) {
                flash('error', $ex->getMessage());
                break;
            }
            if ($data['type'] === 'video' && !$file && !$data['video_url'] && empty($existing['file_path']) && empty($existing['video_url'])) {
                flash('error', 'A video lesson needs an uploaded video file or a video URL (YouTube, Vimeo or .mp4).'); break;
            }
            if ($data['type'] === 'document' && !$file && empty($existing['file_path'])) { flash('error', 'Please upload a document (PDF, DOC, PPT…) for this lesson.'); break; }
            if ($data['type'] === 'text' && mb_strlen(strip_tags(post('content'))) < 10) { flash('error', 'Please write the lesson content (at least 10 characters).'); break; }
            $content = sanitize_html(post('content'));
            $filePath = $existing['file_path'] ?? null;
            $fileName = $existing['file_name'] ?? null;
            if ($file) { delete_upload($filePath); $filePath = $file['path']; $fileName = $file['name']; }
            if ($data['type'] === 'text' && $filePath) { delete_upload($filePath); $filePath = $fileName = null; }
            if ($data['type'] === 'video' && $data['video_url'] && !$file && $filePath && post('prefer_url')) { delete_upload($filePath); $filePath = $fileName = null; }
            $vurl = $data['type'] === 'video' ? ($data['video_url'] ?: null) : null;
            if ($existing) {
                q('UPDATE lessons SET module_id = ?, title = ?, type = ?, content = ?, video_url = ?, file_path = ?, file_name = ?, duration_minutes = ? WHERE id = ?',
                    [$mid, $data['title'], $data['type'], $content, $vurl, $filePath, $fileName, (int) $data['duration_minutes'], $existing['id']]);
                flash('success', 'Lesson updated.');
            } else {
                $next = (int) fetch_value('SELECT COALESCE(MAX(sort_order),0) + 1 FROM lessons WHERE module_id = ?', [$mid]);
                q('INSERT INTO lessons (module_id, course_id, title, type, content, video_url, file_path, file_name, duration_minutes, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [$mid, $cid, $data['title'], $data['type'], $content, $vurl, $filePath, $fileName, (int) $data['duration_minutes'], $next]);
                $lid = last_id();
                audit('lesson_created', 'lesson', $lid, $data['title']);
                if ($course['status'] === 'published') {
                    notify_many(course_student_ids($cid), 'course', 'New lesson added', '"' . $data['title'] . '" was added to ' . $course['title'] . '.', 'lessons/learn.php?course_id=' . $cid . '&lesson_id=' . $lid);
                }
                flash('success', 'Lesson added.');
            }
            break;
        case 'delete_lesson':
            $l = $lessonRow(int_post('id')) ?? abort(404);
            delete_upload($l['file_path']);
            q('DELETE FROM lessons WHERE id = ?', [$l['id']]);
            audit('lesson_deleted', 'lesson', $l['id'], $l['title']);
            flash('success', 'Lesson deleted.');
            break;
        case 'move_lesson':
            $l = $lessonRow(int_post('id')) ?? abort(404);
            move_item('lessons', 'module_id', (int) $l['module_id'], (int) $l['id'], post('dir'));
            break;
    }
    if (in_array($action, ['save_lesson', 'delete_lesson', 'delete_module'], true)) {
        foreach (course_student_ids($cid) as $sid) recalc_progress($sid, $cid);
    }
    redirect($back);
}

$lessons = course_lessons($cid);
$modules = group_by_module($lessons, $cid);
$quizCount = (int) fetch_value('SELECT COUNT(*) FROM quizzes WHERE course_id = ?', [$cid]);
$asgCount = (int) fetch_value('SELECT COUNT(*) FROM assignments WHERE course_id = ?', [$cid]);
$matCount = (int) fetch_value('SELECT COUNT(*) FROM course_materials WHERE course_id = ?', [$cid]);
$checklist = [
    ['Course description written', mb_strlen((string) $course['description']) >= 30],
    ['At least one module', count($modules) > 0],
    ['At least 3 lessons', count($lessons) >= 3],
    ['Learning objectives listed', trim((string) $course['objectives']) !== ''],
    ['At least one quiz', $quizCount > 0],
    ['Downloadable materials', $matCount > 0],
];
$typeIcon = ['video' => 'circle-play', 'document' => 'file-text', 'text' => 'book-open-text'];
$typeTone = ['video' => 'tone-red', 'document' => 'tone-purple', 'text' => 'tone-blue'];

$pageTitle = 'Curriculum · ' . $course['title'];
$activeNav = 'courses';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url(has_role('admin') ? 'admin/courses.php' : 'instructor/courses.php')) ?>">Courses</a><?= icon('chevron-right') ?><a href="<?= e(url('courses/view.php?id=' . $cid)) ?>"><?= e($course['title']) ?></a><?= icon('chevron-right') ?><span>Curriculum</span></div>
<div class="page-header">
  <div><h1>Curriculum builder</h1><p><?= count($modules) ?> modules · <?= count($lessons) ?> lessons · <?= array_sum(array_column($lessons, 'duration_minutes')) ?> minutes · <?= status_badge($course['status']) ?></p></div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?= e(url('lessons/learn.php?course_id=' . $cid)) ?>"><?= icon('eye') ?>Preview as student</a>
    <button class="btn btn-primary" data-modal-open="#moduleModal" data-reset data-fill='<?= e(json_encode(['_title' => 'Add module', 'id' => ''])) ?>'><?= icon('folder-plus') ?>Add module</button>
  </div>
</div>

<div class="grid grid-main-side">
  <div>
    <?php if (!$modules): ?>
      <div class="card"><?= empty_state('layers', 'Start building your curriculum', 'Courses are organised into modules, and modules contain lessons (video, document or text).', '<button class="btn btn-primary" data-modal-open="#moduleModal" data-reset>Add your first module</button>') ?></div>
    <?php endif; ?>
    <?php foreach ($modules as $mi => $m): ?>
      <div class="builder-module">
        <div class="builder-module-head">
          <span class="bm-num"><?= $mi + 1 ?></span>
          <div class="flex-1"><strong><?= e($m['title']) ?></strong><div class="xsmall text-soft"><?= count($m['lessons']) ?> lessons<?= $m['description'] ? ' · ' . e(str_limit($m['description'], 80)) : '' ?></div></div>
          <div class="flex gap-1">
            <?php foreach (['up' => 'arrow-up', 'down' => 'arrow-down'] as $dir => $ic): ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>"><input type="hidden" name="action" value="move_module"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="dir" value="<?= $dir ?>"><button class="btn btn-ghost btn-icon" title="Move <?= $dir ?>" <?= ($dir === 'up' && $mi === 0) || ($dir === 'down' && $mi === count($modules) - 1) ? 'disabled' : '' ?>><?= icon($ic) ?></button></form>
            <?php endforeach; ?>
            <button class="btn btn-soft btn-sm" data-modal-open="#lessonModal" data-reset data-fill='<?= e(json_encode(['_title' => 'Add lesson', 'id' => '', 'module_id' => $m['id'], 'type' => 'text', 'duration_minutes' => 10])) ?>'><?= icon('plus') ?>Lesson</button>
            <button class="btn btn-ghost btn-icon" title="Edit module" data-modal-open="#moduleModal" data-fill='<?= e(json_encode(['_title' => 'Edit module', 'id' => $m['id'], 'title' => $m['title'], 'description' => $m['description']])) ?>'><?= icon('pencil') ?></button>
            <form method="post" data-confirm="Delete module “<?= e($m['title']) ?>” and its <?= count($m['lessons']) ?> lessons?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>"><input type="hidden" name="action" value="delete_module"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete module"><?= icon('trash-2') ?></button></form>
          </div>
        </div>
        <?php if (!$m['lessons']): ?><div class="builder-lesson text-muted small"><?= icon('info') ?>No lessons yet — click “Lesson” to add one.</div><?php endif; ?>
        <?php foreach ($m['lessons'] as $li => $l): ?>
          <div class="builder-lesson">
            <span class="li-icon <?= $typeTone[$l['type']] ?>" style="width:36px;height:36px;border-radius:10px;display:grid;place-items:center"><?= icon($typeIcon[$l['type']]) ?></span>
            <div class="bl-body">
              <strong class="small"><?= ($mi + 1) . '.' . ($li + 1) ?> &nbsp;<?= e($l['title']) ?></strong>
              <small><?= ucfirst($l['type']) ?> · <?= (int) $l['duration_minutes'] ?> min<?= $l['file_name'] ? ' · ' . icon('paperclip', 'icon-sm') . ' ' . e($l['file_name']) : '' ?><?= $l['video_url'] ? ' · ' . icon('link', 'icon-sm') . ' external video' : '' ?></small>
            </div>
            <div class="flex gap-1">
              <?php foreach (['up' => 'arrow-up', 'down' => 'arrow-down'] as $dir => $ic): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>"><input type="hidden" name="action" value="move_lesson"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><input type="hidden" name="dir" value="<?= $dir ?>"><button class="btn btn-ghost btn-icon" title="Move <?= $dir ?>" <?= ($dir === 'up' && $li === 0) || ($dir === 'down' && $li === count($m['lessons']) - 1) ? 'disabled' : '' ?>><?= icon($ic) ?></button></form>
              <?php endforeach; ?>
              <a class="btn btn-ghost btn-icon" title="Preview" href="<?= e(url('lessons/learn.php?course_id=' . $cid . '&lesson_id=' . $l['id'])) ?>"><?= icon('eye') ?></a>
              <button class="btn btn-ghost btn-icon" title="Edit lesson" data-modal-open="#lessonModal" data-fill='<?= e(json_encode(['_title' => 'Edit lesson', 'id' => $l['id'], 'module_id' => $l['module_id'], 'title' => $l['title'], 'type' => $l['type'], 'duration_minutes' => $l['duration_minutes'], 'video_url' => $l['video_url'], 'content' => $l['content']], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'><?= icon('pencil') ?></button>
              <form method="post" data-confirm="Delete lesson “<?= e($l['title']) ?>”? Student progress for it will be removed." data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>"><input type="hidden" name="action" value="delete_lesson"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete"><?= icon('trash-2') ?></button></form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h3><?= icon('list-checks') ?>Publishing checklist</h3></div>
      <ul class="list">
        <?php foreach ($checklist as [$label, $ok]): ?>
          <li class="list-item"><span class="li-icon <?= $ok ? 'tone-green' : 'tone-navy' ?>" style="width:30px;height:30px"><?= icon($ok ? 'check' : 'circle-dashed') ?></span><span class="li-body"><strong class="small" style="font-weight:<?= $ok ? 500 : 600 ?>"><?= e($label) ?></strong></span></li>
        <?php endforeach; ?>
      </ul>
      <?php if (has_role('instructor') && $course['status'] === 'draft'): ?>
        <div class="card-footer"><form method="post" action="<?= e(url('instructor/courses.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><input type="hidden" name="id" value="<?= $cid ?>"><button class="btn btn-primary btn-block" <?= count($lessons) ? '' : 'disabled' ?>><?= icon('send') ?>Submit for review</button></form></div>
      <?php endif; ?>
    </div>
    <div class="card">
      <div class="card-header"><h3><?= icon('blocks') ?>Course content</h3></div>
      <div class="list">
        <a class="list-item" href="<?= e(url('quizzes/index.php?course_id=' . $cid)) ?>"><span class="li-icon tone-purple"><?= icon('list-checks') ?></span><span class="li-body"><strong>Quizzes</strong><small><?= $quizCount ?> created</small></span><?= icon('chevron-right', 'text-soft') ?></a>
        <a class="list-item" href="<?= e(url('assignments/index.php?course_id=' . $cid)) ?>"><span class="li-icon tone-cyan"><?= icon('clipboard-list') ?></span><span class="li-body"><strong>Assignments</strong><small><?= $asgCount ?> created</small></span><?= icon('chevron-right', 'text-soft') ?></a>
        <a class="list-item" href="<?= e(url('courses/materials.php?course_id=' . $cid)) ?>"><span class="li-icon tone-orange"><?= icon('folder-open') ?></span><span class="li-body"><strong>Materials</strong><small><?= $matCount ?> files</small></span><?= icon('chevron-right', 'text-soft') ?></a>
        <a class="list-item" href="<?= e(url('courses/form.php?id=' . $cid)) ?>"><span class="li-icon tone-blue"><?= icon('settings') ?></span><span class="li-body"><strong>Course settings</strong><small>Details, pricing &amp; media</small></span><?= icon('chevron-right', 'text-soft') ?></a>
      </div>
    </div>
  </div>
</div>

<div class="modal" id="moduleModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>"><input type="hidden" name="action" value="save_module"><input type="hidden" name="id">
      <div class="modal-header"><h3><?= icon('folder') ?><span data-modal-title>Add module</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Module title<span class="req">*</span></label><input class="form-control" name="title" required maxlength="180" placeholder="e.g. Getting started"></div>
        <div class="form-group mb-0"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="3" maxlength="500"></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary"><?= icon('save') ?>Save module</button></div>
    </form>
  </div>
</div>

<div class="modal" id="lessonModal" hidden>
  <div class="modal-dialog modal-lg">
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>"><input type="hidden" name="action" value="save_lesson"><input type="hidden" name="id">
      <div class="modal-header"><h3><?= icon('file-plus') ?><span data-modal-title>Add lesson</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group full"><label class="form-label">Lesson title<span class="req">*</span></label><input class="form-control" name="title" required maxlength="180"></div>
          <div class="form-group"><label class="form-label">Module</label><select class="form-select" name="module_id"><?php foreach ($modules as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['title']) ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label class="form-label">Duration (minutes)</label><input class="form-control" type="number" min="1" max="600" name="duration_minutes" value="10"></div>
          <div class="form-group full">
            <label class="form-label">Lesson type</label>
            <div class="role-picker" style="grid-template-columns:repeat(3,1fr);margin-bottom:0">
              <?php foreach (['text' => ['book-open-text', 'Text / article', 'Rich text with code samples'], 'video' => ['circle-play', 'Video', 'Upload MP4 or YouTube / Vimeo link'], 'document' => ['file-text', 'Document', 'PDF, DOC, PPT…']] as $k => [$ic, $t, $d]): ?>
                <div class="role-option"><input type="radio" name="type" id="lt-<?= $k ?>" value="<?= $k ?>" <?= $k === 'text' ? 'checked' : '' ?>><label for="lt-<?= $k ?>"><strong><?= icon($ic) ?><?= $t ?></strong><small><?= $d ?></small></label></div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="form-group full" data-lt="video"><label class="form-label">Video URL <span class="form-hint">YouTube, Vimeo or direct .mp4 link</span></label><input class="form-control" name="video_url" placeholder="https://www.youtube.com/watch?v=…"></div>
          <div class="form-group full" data-lt="video document">
            <label class="file-drop"><span class="fd-icon"><?= icon('upload') ?></span><span class="fd-text"><strong>Upload file</strong><small data-lt-hint>Video: MP4/WebM · Document: PDF, DOC, PPT · max <?= MAX_UPLOAD_MB ?> MB</small></span><input type="file" name="file"></label>
            <div class="form-hint">When editing, leave empty to keep the current file.</div>
          </div>
          <div class="form-group full"><label class="form-label">Content / notes <span class="form-hint">Basic HTML allowed: &lt;h2&gt; &lt;p&gt; &lt;ul&gt; &lt;pre&gt;&lt;code&gt; &lt;blockquote&gt; &lt;a&gt;</span></label><textarea class="form-control" name="content" rows="10" style="font-family:ui-monospace,Consolas,monospace;font-size:.84rem"></textarea></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary"><?= icon('save') ?>Save lesson</button></div>
    </form>
  </div>
</div>
<?php
$inlineScript = <<<'HTML'
<script>
(function () {
  var modal = document.getElementById('lessonModal');
  function sync() {
    var t = (modal.querySelector('input[name=type]:checked') || {}).value || 'text';
    modal.querySelectorAll('[data-lt]').forEach(function (el) { el.hidden = el.dataset.lt.split(' ').indexOf(t) === -1; });
    var f = modal.querySelector('input[type=file]');
    f.accept = t === 'video' ? '.mp4,.webm,.mov' : '.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.zip';
  }
  modal.addEventListener('change', function (e) { if (e.target.name === 'type') sync(); });
  document.addEventListener('click', function (e) { if (e.target.closest('[data-modal-open="#lessonModal"]')) setTimeout(sync, 20); });
  sync();
})();
</script>
HTML;
include __DIR__ . '/../includes/footer.php';
