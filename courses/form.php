<?php
/** Create / edit a course (admin or the owning instructor). */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('admin', 'instructor');
$isAdmin = $user['role'] === 'admin';
$id = int_get('id') ?: int_post('id');
$course = $id ? require_manageable_course($id) : null;
$errors = [];

if (is_post()) {
    verify_csrf();
    $data = [
        'title' => post('title'), 'short_description' => post('short_description'), 'description' => post('description'),
        'category_id' => post('category_id'), 'department_id' => post('department_id'), 'level' => post('level'),
        'duration_hours' => post('duration_hours'), 'price' => post('price', '0'), 'max_students' => post('max_students', '0'),
        'objectives' => post('objectives'), 'prerequisites' => post('prerequisites'),
    ];
    $errors = validate($data, [
        'title' => 'required|min:5|max:180', 'short_description' => 'required|min:10|max:300', 'description' => 'required|min:30|max:20000',
        'category_id' => 'required|integer', 'level' => 'required|in:beginner,intermediate,advanced',
        'duration_hours' => 'required|numeric|between:0.5,999', 'price' => 'required|numeric|between:0,999999', 'max_students' => 'integer|between:0,100000',
        'objectives' => 'max:5000', 'prerequisites' => 'max:3000',
    ], ['category_id' => 'Category', 'short_description' => 'Short description', 'duration_hours' => 'Duration', 'max_students' => 'Enrollment limit']);
    if (empty($errors['category_id']) && !fetch_value('SELECT 1 FROM categories WHERE id = ?', [(int) $data['category_id']])) $errors['category_id'] = 'Choose a valid category.';
    $instructorId = $course ? (int) $course['instructor_id'] : (int) $user['id'];
    if ($isAdmin) {
        $instructorId = int_post('instructor_id');
        if (!fetch_value("SELECT 1 FROM users WHERE id = ? AND role = 'instructor'", [$instructorId])) $errors['instructor_id'] = 'Choose an instructor for this course.';
    }

    $uploads = [];
    if (!$errors) {
        try {
            foreach (['thumbnail', 'banner'] as $f) {
                $up = upload_file($f, ['image'], 'courses');
                if ($up) $uploads[$f] = $up['path'];
            }
        } catch (RuntimeException $ex) {
            $errors['thumbnail'] = $ex->getMessage();
            foreach ($uploads as $pth) delete_upload($pth);
            $uploads = [];
        }
    }

    if (!$errors) {
        // status
        $intent = post('intent', 'save');
        if ($isAdmin) {
            $status = in_array(post('status'), ['draft', 'pending', 'published', 'archived'], true) ? post('status') : 'draft';
        } else {
            $status = $course['status'] ?? 'draft';
            if ($intent === 'submit' && in_array($status, ['draft'], true)) $status = 'pending';
        }
        $slug = slugify($data['title']);
        $base = $slug;
        $n = 2;
        while (fetch_value('SELECT 1 FROM courses WHERE slug = ? AND id <> ?', [$slug, $id])) $slug = $base . '-' . $n++;
        $vals = [
            $data['title'], $slug, $data['short_description'], $data['description'], (int) $data['category_id'],
            $data['department_id'] !== '' ? (int) $data['department_id'] : null, $instructorId, $data['level'], (float) $data['duration_hours'],
            round((float) $data['price'], 2), $data['objectives'] ?: null, $data['prerequisites'] ?: null, (int) $data['max_students'], $status,
            post('is_sequential') ? 1 : 0, $isAdmin ? (post('is_featured') ? 1 : 0) : (int) ($course['is_featured'] ?? 0),
        ];
        if ($course) {
            q('UPDATE courses SET title=?, slug=?, short_description=?, description=?, category_id=?, department_id=?, instructor_id=?, level=?, duration_hours=?,
               price=?, objectives=?, prerequisites=?, max_students=?, status=?, is_sequential=?, is_featured=?,
               published_at = IF(? = \'published\', COALESCE(published_at, NOW()), published_at),
               rejection_reason = IF(? = \'pending\', NULL, rejection_reason) WHERE id = ?',
                array_merge($vals, [$status, $status, $id]));
            foreach ($uploads as $col => $pth) {
                delete_upload($course[$col]);
                q("UPDATE courses SET $col = ? WHERE id = ?", [$pth, $id]);
            }
            foreach (['thumbnail', 'banner'] as $col) {
                if (post('remove_' . $col) && empty($uploads[$col])) { delete_upload($course[$col]); q("UPDATE courses SET $col = NULL WHERE id = ?", [$id]); }
            }
            audit('course_updated', 'course', $id, $data['title']);
        } else {
            q('INSERT INTO courses (title, slug, short_description, description, category_id, department_id, instructor_id, level, duration_hours, price,
               objectives, prerequisites, max_students, status, is_sequential, is_featured, thumbnail, banner, published_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, IF(? = \'published\', NOW(), NULL))',
                array_merge($vals, [$uploads['thumbnail'] ?? null, $uploads['banner'] ?? null, $status]));
            $id = last_id();
            audit('course_created', 'course', $id, $data['title']);
        }
        if ($status === 'pending' && ($course['status'] ?? '') !== 'pending') {
            $admins = array_column(fetch_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'"), 'id');
            notify_many($admins, 'course', 'Course pending approval', '"' . $data['title'] . '" was submitted by ' . $user['name'] . '.', 'admin/courses.php?status=pending');
            audit('course_submitted', 'course', $id, 'Submitted for review');
        }
        if ($isAdmin && $instructorId !== (int) $user['id'] && !$course) {
            notify($instructorId, 'course', 'You were assigned a course', 'An administrator assigned "' . $data['title'] . '" to you.', 'lessons/manage.php?course_id=' . $id);
        }
        flash('success', $course ? 'Course updated successfully.' : 'Course created! Now add modules and lessons to build the curriculum.');
        if ($status === 'pending' && !$isAdmin) flash('info', 'Your course was submitted for admin review.');
        redirect($course ? 'courses/view.php?id=' . $id : 'lessons/manage.php?course_id=' . $id);
    }
}

$v = fn($k, $d = '') => e($_POST[$k] ?? ($course[$k] ?? $d));
$checked = fn($k, $d = 1) => (is_post() ? !empty($_POST[$k]) : (bool) ($course[$k] ?? $d)) ? 'checked' : '';
$instructors = $isAdmin ? fetch_all("SELECT id, name FROM users WHERE role = 'instructor' AND status <> 'inactive' ORDER BY name") : [];

$pageTitle = $course ? 'Edit course' : 'Create course';
$activeNav = $course ? 'courses' : ($isAdmin ? 'courses' : 'create');
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url($isAdmin ? 'admin/courses.php' : 'instructor/courses.php')) ?>">Courses</a><?= icon('chevron-right') ?><span><?= $course ? e($course['title']) : 'New course' ?></span></div>
<div class="page-header">
  <div><h1><?= $course ? 'Edit course' : 'Create a new course' ?></h1><p><?= $course ? 'Update course details, pricing and media.' : 'Start with the essentials — you can add modules, lessons, quizzes and assignments next.' ?></p></div>
  <?php if ($course): ?><div class="page-actions"><a class="btn btn-secondary" href="<?= e(url('lessons/manage.php?course_id=' . $id)) ?>"><?= icon('layers') ?>Curriculum</a><a class="btn btn-secondary" href="<?= e(url('courses/view.php?id=' . $id)) ?>"><?= icon('eye') ?>View</a></div><?php endif; ?>
</div>
<?php if ($course && $course['rejection_reason'] && $course['status'] === 'draft'): ?>
  <div class="alert alert-danger"><?= icon('message-square-warning') ?><div><strong>Admin feedback:</strong> <?= e($course['rejection_reason']) ?></div></div>
<?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><?= icon('circle-alert') ?><div>Please fix the highlighted fields below.</div></div><?php endif; ?>

<form method="post" enctype="multipart/form-data" novalidate>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $id ?>">
  <div class="grid grid-main-side">
    <div>
      <div class="card">
        <div class="card-header"><h3><?= icon('file-text') ?>Basic information</h3></div>
        <div class="card-body">
          <div class="form-group"><label class="form-label">Course title<span class="req">*</span></label><input class="form-control<?= isset($errors['title']) ? ' is-invalid' : '' ?>" name="title" value="<?= $v('title') ?>" maxlength="180" placeholder="e.g. Full-Stack Web Development with PHP"><?= field_error($errors, 'title') ?></div>
          <div class="form-group"><label class="form-label">Short description<span class="req">*</span> <span class="form-hint">Shown on course cards (max 300)</span></label><input class="form-control<?= isset($errors['short_description']) ? ' is-invalid' : '' ?>" name="short_description" value="<?= $v('short_description') ?>" maxlength="300"><?= field_error($errors, 'short_description') ?></div>
          <div class="form-group"><label class="form-label">Full description<span class="req">*</span></label><textarea class="form-control<?= isset($errors['description']) ? ' is-invalid' : '' ?>" name="description" rows="8"><?= $v('description') ?></textarea><?= field_error($errors, 'description') ?></div>
          <div class="form-grid">
            <div class="form-group"><label class="form-label">Learning objectives <span class="form-hint">One per line</span></label><textarea class="form-control" name="objectives" rows="6" placeholder="Build REST APIs&#10;Design normalised databases"><?= $v('objectives') ?></textarea><?= field_error($errors, 'objectives') ?></div>
            <div class="form-group"><label class="form-label">Prerequisites <span class="form-hint">One per line</span></label><textarea class="form-control" name="prerequisites" rows="6" placeholder="Basic HTML&#10;Any programming language"><?= $v('prerequisites') ?></textarea></div>
          </div>
        </div>
      </div>
      <div class="card">
        <div class="card-header"><h3><?= icon('image') ?>Media</h3></div>
        <div class="card-body">
          <div class="form-grid">
            <?php foreach (['thumbnail' => ['Thumbnail', '16:9 image shown on cards · max ' . MAX_IMAGE_MB . ' MB'], 'banner' => ['Banner', 'Wide image for the course page header']] as $f => [$lbl, $hint]): ?>
              <div class="form-group">
                <label class="form-label"><?= $lbl ?></label>
                <?php if (!empty($course[$f])): ?><img src="<?= e(upload_url($course[$f])) ?>" alt="" style="border-radius:10px;aspect-ratio:16/9;object-fit:cover;margin-bottom:8px"><label class="check small mb-1"><input type="checkbox" name="remove_<?= $f ?>" value="1"> Remove current <?= strtolower($lbl) ?></label><?php endif; ?>
                <label class="file-drop"><span class="fd-icon"><?= icon('image-up') ?></span><span class="fd-text"><strong>Upload <?= strtolower($lbl) ?></strong><small><?= e($hint) ?></small></span><input type="file" name="<?= $f ?>" accept="image/*"></label>
              </div>
            <?php endforeach; ?>
          </div>
          <?= field_error($errors, 'thumbnail') ?>
          <p class="form-hint mb-0">No image? A beautiful cover is generated automatically from the category.</p>
        </div>
      </div>
    </div>

    <div>
      <div class="card">
        <div class="card-header"><h3><?= icon('sliders-horizontal') ?>Course settings</h3></div>
        <div class="card-body">
          <?php if ($isAdmin): ?>
            <div class="form-group"><label class="form-label">Instructor<span class="req">*</span></label>
              <select class="form-select<?= isset($errors['instructor_id']) ? ' is-invalid' : '' ?>" name="instructor_id"><option value="">Assign instructor</option>
                <?php foreach ($instructors as $i): ?><option value="<?= (int) $i['id'] ?>" <?= (string) ($_POST['instructor_id'] ?? ($course['instructor_id'] ?? '')) === (string) $i['id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?>
              </select><?= field_error($errors, 'instructor_id') ?></div>
          <?php endif; ?>
          <div class="form-group"><label class="form-label">Category<span class="req">*</span></label><select class="form-select<?= isset($errors['category_id']) ? ' is-invalid' : '' ?>" name="category_id"><option value="">Select category</option><?= category_options($_POST['category_id'] ?? ($course['category_id'] ?? '')) ?></select><?= field_error($errors, 'category_id') ?></div>
          <div class="form-group"><label class="form-label">Department</label><select class="form-select" name="department_id"><option value="">—</option><?= department_options($_POST['department_id'] ?? ($course['department_id'] ?? '')) ?></select></div>
          <div class="form-group"><label class="form-label">Level<span class="req">*</span></label><select class="form-select" name="level"><?= select_options(['beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced'], $_POST['level'] ?? ($course['level'] ?? 'beginner')) ?></select></div>
          <div class="form-grid">
            <div class="form-group"><label class="form-label">Duration (hours)<span class="req">*</span></label><input class="form-control<?= isset($errors['duration_hours']) ? ' is-invalid' : '' ?>" type="number" step="0.5" min="0.5" name="duration_hours" value="<?= $v('duration_hours', '10') ?>"><?= field_error($errors, 'duration_hours') ?></div>
            <div class="form-group"><label class="form-label">Price (<?= e(setting('currency_symbol', '₹')) ?>)</label><input class="form-control<?= isset($errors['price']) ? ' is-invalid' : '' ?>" type="number" step="1" min="0" name="price" value="<?= $v('price', '0') ?>"><?= field_error($errors, 'price') ?></div>
          </div>
          <div class="form-group"><label class="form-label">Enrollment limit <span class="form-hint">0 = unlimited</span></label><input class="form-control" type="number" min="0" name="max_students" value="<?= $v('max_students', '0') ?>"><?= field_error($errors, 'max_students') ?></div>
          <div class="form-group"><label class="switch"><input type="checkbox" name="is_sequential" value="1" <?= $checked('is_sequential') ?>><span class="track"></span>Sequential lesson unlocking</label></div>
          <?php if ($isAdmin): ?>
            <div class="form-group"><label class="switch"><input type="checkbox" name="is_featured" value="1" <?= $checked('is_featured', 0) ?>><span class="track"></span>Feature on home page</label></div>
            <div class="form-group mb-0"><label class="form-label">Status</label><select class="form-select" name="status"><?= select_options(['draft' => 'Draft', 'pending' => 'Pending review', 'published' => 'Published', 'archived' => 'Archived'], $_POST['status'] ?? ($course['status'] ?? 'draft')) ?></select></div>
          <?php else: ?>
            <div class="alert alert-info mb-0"><?= icon('info') ?><div>Current status: <?= status_badge($course['status'] ?? 'draft') ?>. Courses are published after admin approval.</div></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="card">
        <div class="card-body flex-col gap-2">
          <button class="btn btn-primary btn-lg btn-block" name="intent" value="save"><?= icon('save') ?><?= $course ? 'Save changes' : 'Create course' ?></button>
          <?php if (!$isAdmin && ($course['status'] ?? 'draft') === 'draft'): ?>
            <button class="btn btn-secondary btn-block" name="intent" value="submit"><?= icon('send') ?>Save &amp; submit for review</button>
          <?php endif; ?>
          <a class="btn btn-ghost btn-block" href="<?= e(url($course ? 'courses/view.php?id=' . $id : ($isAdmin ? 'admin/courses.php' : 'instructor/courses.php'))) ?>">Cancel</a>
        </div>
      </div>
    </div>
  </div>
</form>
<?php include __DIR__ . '/../includes/footer.php'; ?>
