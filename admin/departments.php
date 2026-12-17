<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

if (is_post()) {
    verify_csrf();
    $id = int_post('id');
    if (post('action') === 'save') {
        $data = ['name' => post('name'), 'code' => strtoupper(post('code')), 'description' => post('description')];
        $errors = validate($data, ['name' => 'required|min:2|max:120', 'code' => 'required|max:20', 'description' => 'max:500']);
        if (!preg_match('/^[A-Z0-9\-]+$/', $data['code'])) $errors['code'] = 'Code may contain only letters, numbers and dashes.';
        if (!$errors && fetch_value('SELECT 1 FROM departments WHERE (code = ? OR name = ?) AND id <> ?', [$data['code'], $data['name'], $id])) $errors['code'] = 'A department with this name or code already exists.';
        if ($errors) { flash('error', reset($errors)); back('admin/departments.php'); }
        if ($id) {
            q('UPDATE departments SET name = ?, code = ?, description = ? WHERE id = ?', [$data['name'], $data['code'], $data['description'] ?: null, $id]);
            audit('department_updated', 'department', $id, $data['name']);
            flash('success', 'Department updated.');
        } else {
            q('INSERT INTO departments (name, code, description) VALUES (?,?,?)', [$data['name'], $data['code'], $data['description'] ?: null]);
            audit('department_created', 'department', last_id(), $data['name']);
            flash('success', 'Department created.');
        }
    } elseif (post('action') === 'delete') {
        $name = fetch_value('SELECT name FROM departments WHERE id = ?', [$id]);
        q('DELETE FROM departments WHERE id = ?', [$id]);   // FKs set related profiles/courses to NULL
        audit('department_deleted', 'department', $id, (string) $name);
        flash('success', 'Department deleted. Linked users and courses were unassigned.');
    }
    redirect('admin/departments.php');
}

$rows = fetch_all('SELECT d.*,
    (SELECT COUNT(*) FROM student_profiles sp WHERE sp.department_id = d.id) AS students,
    (SELECT COUNT(*) FROM instructor_profiles ip WHERE ip.department_id = d.id) AS instructors,
    (SELECT COUNT(*) FROM courses c WHERE c.department_id = d.id) AS courses
    FROM departments d ORDER BY d.name');

$pageTitle = 'Departments';
$activeNav = 'departments';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Departments</h1><p>Academic departments used to group students, instructors and courses.</p></div>
  <div class="page-actions"><button class="btn btn-primary" data-modal-open="#deptModal" data-reset data-fill='<?= e(json_encode(['_title' => 'New department', 'id' => ''])) ?>'><?= icon('circle-plus') ?>New department</button></div>
</div>
<div class="card">
  <?php if (!$rows): ?><?= empty_state('building-2', 'No departments yet', 'Add departments to organise your institution.') ?><?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Department</th><th>Code</th><th class="num">Students</th><th class="num">Instructors</th><th class="num">Courses</th><th>Created</th><th class="text-right">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $d): ?>
        <tr>
          <td><div class="t-user"><span class="li-icon tone-navy" style="width:38px;height:38px;border-radius:11px;display:grid;place-items:center"><?= icon('building-2') ?></span><div><strong><?= e($d['name']) ?></strong><small><?= e(str_limit($d['description'], 70) ?: '—') ?></small></div></div></td>
          <td><span class="badge badge-primary no-dot"><?= e($d['code']) ?></span></td>
          <td class="num"><?= (int) $d['students'] ?></td><td class="num"><?= (int) $d['instructors'] ?></td><td class="num"><?= (int) $d['courses'] ?></td>
          <td class="text-muted"><?= fmt_date($d['created_at']) ?></td>
          <td><div class="t-actions">
            <button class="btn btn-ghost btn-icon" title="Edit" data-modal-open="#deptModal" data-fill='<?= e(json_encode(['_title' => 'Edit department', 'id' => $d['id'], 'name' => $d['name'], 'code' => $d['code'], 'description' => $d['description']])) ?>'><?= icon('pencil') ?></button>
            <form method="post" data-confirm="Delete <?= e($d['name']) ?>? Linked students, instructors and courses will be unassigned." data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete"><?= icon('trash-2') ?></button></form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="modal" id="deptModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
      <div class="modal-header"><h3><?= icon('building-2') ?><span data-modal-title>New department</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Name<span class="req">*</span></label><input class="form-control" name="name" required maxlength="120"></div>
          <div class="form-group"><label class="form-label">Code<span class="req">*</span></label><input class="form-control" name="code" required maxlength="20" placeholder="e.g. CSE" style="text-transform:uppercase"></div>
          <div class="form-group full"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="3" maxlength="500"></textarea></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit"><?= icon('save') ?>Save</button></div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
