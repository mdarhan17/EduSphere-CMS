<?php
/**
 * Shared POST handler for course materials (upload / update / delete).
 * Used by admin/materials.php and courses/materials.php. Permission: admin or the course instructor.
 */
function handle_material_post(string $returnTo): void
{
    verify_csrf();
    $action = post('action');
    if ($action === 'upload') {
        $course = get_course(int_post('course_id'));
        if (!$course || !can_manage_course($course)) abort(403, 'You cannot add materials to this course.');
        $title = post('title');
        if (mb_strlen($title) < 2 || mb_strlen($title) > 180) { flash('error', 'Please enter a title (2–180 characters).'); redirect($returnTo); }
        try {
            $file = upload_file('file', ['document', 'video', 'image'], 'materials');
            if (!$file) throw new RuntimeException('Please choose a file to upload.');
        } catch (RuntimeException $ex) {
            flash('error', $ex->getMessage());
            redirect($returnTo);
        }
        q('INSERT INTO course_materials (course_id, uploaded_by, title, description, file_path, file_name, file_type, file_size) VALUES (?,?,?,?,?,?,?,?)',
            [$course['id'], user_id(), $title, post('description') ?: null, $file['path'], $file['name'], $file['ext'], $file['size']]);
        $mid = last_id();
        if (post('notify')) {
            notify_many(course_student_ids((int) $course['id']), 'course', 'New learning material', '"' . $title . '" was added to ' . $course['title'] . '.', 'courses/materials.php?course_id=' . $course['id']);
        }
        audit('material_uploaded', 'material', $mid, $title . ' → ' . $course['title']);
        flash('success', 'Material uploaded successfully.');
        redirect($returnTo);
    }

    $m = fetch_one('SELECT * FROM course_materials WHERE id = ?', [int_post('id')]) ?? abort(404, 'Material not found.');
    $course = get_course((int) $m['course_id']);
    if (!can_manage_course($course)) abort(403, 'You cannot modify this material.');
    if ($action === 'delete') {
        delete_upload($m['file_path']);
        q('DELETE FROM course_materials WHERE id = ?', [$m['id']]);
        audit('material_deleted', 'material', $m['id'], $m['title']);
        flash('success', 'Material deleted.');
    } elseif ($action === 'update') {
        $title = post('title');
        if (mb_strlen($title) >= 2) {
            q('UPDATE course_materials SET title = ?, description = ? WHERE id = ?', [mb_substr($title, 0, 180), post('description') ?: null, $m['id']]);
            flash('success', 'Material updated.');
        }
    }
    redirect($returnTo);
}

/** Upload modal markup. $courseOptions = <option> HTML, or a fixed course id. */
function material_upload_modal(string $courseOptions, ?int $fixedCourseId = null): string
{
    ob_start(); ?>
<div class="modal" id="materialModal" hidden>
  <div class="modal-dialog">
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?><input type="hidden" name="action" value="upload">
      <div class="modal-header"><h3><?= icon('upload') ?>Upload learning material</h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <?php if ($fixedCourseId): ?>
          <input type="hidden" name="course_id" value="<?= $fixedCourseId ?>">
        <?php else: ?>
          <div class="form-group"><label class="form-label">Course<span class="req">*</span></label><select class="form-select" name="course_id" required><option value="">Select course</option><?= $courseOptions ?></select></div>
        <?php endif; ?>
        <div class="form-group"><label class="form-label">Title<span class="req">*</span></label><input class="form-control" name="title" required maxlength="180" placeholder="e.g. Module 2 lecture slides"></div>
        <div class="form-group"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="2" maxlength="500"></textarea></div>
        <div class="form-group">
          <label class="file-drop"><span class="fd-icon"><?= icon('file-up') ?></span><span class="fd-text"><strong>Choose or drop a file</strong><small>PDF, DOC, PPT, XLS, ZIP, MP4 · max <?= MAX_UPLOAD_MB ?> MB</small></span>
            <input type="file" name="file" required accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.txt,.zip,.mp4,.webm,.mov,.jpg,.jpeg,.png,.webp"></label>
        </div>
        <label class="switch"><input type="checkbox" name="notify" value="1" checked><span class="track"></span>Notify enrolled students</label>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit"><?= icon('upload') ?>Upload</button></div>
    </form>
  </div>
</div>
<?php
    return ob_get_clean();
}
