<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
$role = get('role') === 'instructor' ? 'instructor' : 'student';
if (is_post() && in_array(post('role'), ['student', 'instructor'], true)) $role = post('role');
$label = $role === 'student' ? 'Student' : 'Instructor';

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $id = int_post('id');

    if ($action === 'save') {
        $data = $_POST;
        $rules = ['name' => 'required|min:3|max:120', 'email' => 'required|email|max:190', 'phone' => 'max:20', 'status' => 'required|in:active,inactive,pending'];
        if (!$id || post('password') !== '') $rules['password'] = 'required|password';
        $errors = validate($data, $rules);
        $email = strtolower(post('email'));
        if (!isset($errors['email']) && fetch_value('SELECT 1 FROM users WHERE email = ? AND id <> ?', [$email, $id])) $errors['email'] = 'This email is already in use.';
        if ($role === 'student' && post('enrollment_no') !== '' && fetch_value('SELECT 1 FROM student_profiles WHERE enrollment_no = ? AND user_id <> ?', [post('enrollment_no'), $id])) {
            $errors['enrollment_no'] = 'Enrollment number already exists.';
        }
        if ($errors) {
            flash('error', reset($errors));
            back('admin/users.php?role=' . $role);
        }
        $dept = post('department_id') !== '' ? int_post('department_id') : null;
        db()->beginTransaction();
        if ($id) {
            $existing = fetch_one('SELECT * FROM users WHERE id = ? AND role = ?', [$id, $role]) ?? abort(404, 'User not found.');
            q('UPDATE users SET name = ?, email = ?, phone = ?, status = ? WHERE id = ?', [post('name'), $email, post('phone') ?: null, post('status'), $id]);
            if (post('password') !== '') q('UPDATE users SET password = ? WHERE id = ?', [password_hash(post('password'), PASSWORD_DEFAULT), $id]);
            if ($existing['status'] === 'pending' && post('status') === 'active') notify($id, 'account', 'Your account has been approved', 'You can now sign in and start creating courses.', dashboard_url($role));
        } else {
            q('INSERT INTO users (role, name, email, password, phone, status) VALUES (?,?,?,?,?,?)',
                [$role, post('name'), $email, password_hash(post('password'), PASSWORD_DEFAULT), post('phone') ?: null, post('status')]);
            $id = last_id();
            notify($id, 'account', 'Welcome to ' . app_name(), 'An administrator created your account.', dashboard_url($role));
        }
        if ($role === 'student') {
            q('INSERT INTO student_profiles (user_id, department_id, enrollment_no, semester) VALUES (?,?,?,?)
               ON DUPLICATE KEY UPDATE department_id = VALUES(department_id), enrollment_no = VALUES(enrollment_no), semester = VALUES(semester)',
                [$id, $dept, post('enrollment_no') ?: null, post('semester') !== '' ? int_post('semester') : null]);
        } else {
            q('INSERT INTO instructor_profiles (user_id, department_id, designation, qualification) VALUES (?,?,?,?)
               ON DUPLICATE KEY UPDATE department_id = VALUES(department_id), designation = VALUES(designation), qualification = VALUES(qualification)',
                [$id, $dept, post('designation') ?: null, post('qualification') ?: null]);
        }
        db()->commit();
        audit(int_post('id') ? 'user_updated' : 'user_created', 'user', $id, $label . ' ' . post('name'));
        flash('success', $label . (int_post('id') ? ' updated successfully.' : ' account created.'));
        back('admin/users.php?role=' . $role);
    }

    $u = fetch_one('SELECT * FROM users WHERE id = ? AND role <> ?', [$id, 'admin']) ?? abort(404, 'User not found.');
    if ($action === 'delete') {
        if ($u['role'] === 'instructor' && fetch_value('SELECT COUNT(*) FROM courses WHERE instructor_id = ?', [$id])) {
            flash('error', 'This instructor owns courses. Reassign or delete their courses first, or deactivate the account instead.');
        } else {
            delete_upload($u['avatar']);
            q('DELETE FROM users WHERE id = ?', [$id]);
            audit('user_deleted', 'user', $id, $u['name'] . ' (' . $u['email'] . ')');
            flash('success', $u['name'] . ' was deleted.');
        }
    } elseif ($action === 'status') {
        $new = post('status') === 'active' ? 'active' : 'inactive';
        q('UPDATE users SET status = ? WHERE id = ?', [$new, $id]);
        if ($u['status'] === 'pending' && $new === 'active') notify($id, 'account', 'Your account has been approved', 'You can now sign in and start creating courses.', dashboard_url($u['role']));
        audit('user_status_changed', 'user', $id, $u['name'] . ': ' . $u['status'] . ' → ' . $new);
        flash('success', $u['name'] . ($new === 'active' ? ' is now active.' : ' was deactivated.'));
    }
    back('admin/users.php?role=' . $role);
}

// ---- listing
$q = get('q');
$status = get('status');
$dept = int_get('department');
$where = 'u.role = ?';
$params = [$role];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where .= $role === 'student' ? ' AND (u.name LIKE ? OR u.email LIKE ? OR sp.enrollment_no LIKE ?)' : ' AND (u.name LIKE ? OR u.email LIKE ? OR ip.expertise LIKE ?)';
    array_push($params, $like, $like, $like);
}
if (in_array($status, ['active', 'inactive', 'pending'], true)) { $where .= ' AND u.status = ?'; $params[] = $status; }
if ($dept) { $where .= $role === 'student' ? ' AND sp.department_id = ?' : ' AND ip.department_id = ?'; $params[] = $dept; }

$join = $role === 'student'
    ? 'LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN departments d ON d.id = sp.department_id'
    : 'LEFT JOIN instructor_profiles ip ON ip.user_id = u.id LEFT JOIN departments d ON d.id = ip.department_id';
$extra = $role === 'student'
    ? 'sp.enrollment_no, sp.semester, sp.department_id, (SELECT COUNT(*) FROM enrollments e WHERE e.user_id = u.id) AS n_courses, (SELECT COUNT(*) FROM certificates ce WHERE ce.user_id = u.id) AS n_certs'
    : 'ip.designation, ip.qualification, ip.department_id, (SELECT COUNT(*) FROM courses c WHERE c.instructor_id = u.id) AS n_courses, (SELECT COUNT(*) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = u.id) AS n_students';

$total = (int) fetch_value("SELECT COUNT(*) FROM users u $join WHERE $where", $params);
$p = paginate($total, 12);
$rows = fetch_all("SELECT u.*, d.name AS department, $extra FROM users u $join WHERE $where ORDER BY FIELD(u.status,'pending','active','inactive'), u.created_at DESC LIMIT ? OFFSET ?",
    array_merge($params, [$p['per'], $p['offset']]));
$counts = array_column(fetch_all('SELECT status, COUNT(*) n FROM users WHERE role = ? GROUP BY status', [$role]), 'n', 'status');

$pageTitle = $label . 's';
$activeNav = $role === 'student' ? 'students' : 'instructors';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Manage <?= $label ?>s</h1><p><?= $total ?> <?= strtolower($label) ?>s match your filters · <?= (int) ($counts['active'] ?? 0) ?> active<?= $role === 'instructor' ? ' · ' . (int) ($counts['pending'] ?? 0) . ' pending approval' : '' ?></p></div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?= e(url('reports/index.php?type=' . ($role === 'student' ? 'progress' : 'instructors') . '&export=csv')) ?>"><?= icon('download') ?>Export CSV</a>
    <button class="btn btn-primary" data-modal-open="#userModal" data-reset data-fill='<?= e(json_encode(['_title' => 'Add ' . strtolower($label), 'id' => '', 'status' => 'active'])) ?>'><?= icon('user-plus') ?>Add <?= strtolower($label) ?></button>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <div class="pill-tabs">
      <?php foreach (['' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'inactive' => 'Inactive'] as $k => $v): if ($k === 'pending' && $role === 'student') continue; ?>
        <a href="<?= e(query_url(['status' => $k, 'page' => null])) ?>" class="<?= $status === $k ? 'active' : '' ?>"><?= $v ?><?= $k ? ' (' . (int) ($counts[$k] ?? 0) . ')' : '' ?></a>
      <?php endforeach; ?>
    </div>
    <form class="filters" method="get">
      <input type="hidden" name="role" value="<?= e($role) ?>"><input type="hidden" name="status" value="<?= e($status) ?>">
      <div class="input-icon"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search name, email<?= $role === 'student' ? ', roll no' : '' ?>…"></div>
      <select class="form-select" name="department" data-autosubmit><option value="">All departments</option><?= department_options($dept ?: null) ?></select>
      <button class="btn btn-secondary">Filter</button>
    </form>
  </div>
  <?php if (!$rows): ?>
    <?= empty_state('users', 'No ' . strtolower($label) . 's found', 'Try adjusting the filters or add a new ' . strtolower($label) . '.') ?>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr>
        <th><?= $label ?></th><th>Department</th>
        <?php if ($role === 'student'): ?><th>Roll no.</th><th class="num">Courses</th><th class="num">Certificates</th>
        <?php else: ?><th>Designation</th><th class="num">Courses</th><th class="num">Students</th><?php endif; ?>
        <th>Status</th><th>Last login</th><th class="text-right">Actions</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $u):
        $fill = ['_title' => 'Edit ' . strtolower($label), 'id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'], 'status' => $u['status'],
                 'department_id' => $u['department_id'], 'password' => '', 'enrollment_no' => $u['enrollment_no'] ?? '', 'semester' => $u['semester'] ?? '',
                 'designation' => $u['designation'] ?? '', 'qualification' => $u['qualification'] ?? '']; ?>
        <tr>
          <td><a class="t-user" href="<?= e(url('admin/user_view.php?id=' . $u['id'])) ?>" style="color:inherit"><?= avatar_html($u, 'sm') ?><div><strong><?= e($u['name']) ?></strong><small><?= e($u['email']) ?></small></div></a></td>
          <td class="text-muted"><?= e($u['department'] ?? '—') ?></td>
          <?php if ($role === 'student'): ?>
            <td class="text-muted"><?= e($u['enrollment_no'] ?? '—') ?></td><td class="num"><?= (int) $u['n_courses'] ?></td><td class="num"><?= (int) $u['n_certs'] ?></td>
          <?php else: ?>
            <td class="text-muted"><?= e($u['designation'] ?? '—') ?></td><td class="num"><?= (int) $u['n_courses'] ?></td><td class="num"><?= (int) $u['n_students'] ?></td>
          <?php endif; ?>
          <td>
            <?php if ($u['status'] === 'pending'): ?>
              <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="role" value="<?= e($role) ?>"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="status" value="active"><button class="btn btn-success-soft btn-sm"><?= icon('check') ?>Approve</button></form>
            <?php else: ?>
              <label class="switch" title="Toggle account status"><input type="checkbox" data-user-status="<?= (int) $u['id'] ?>" <?= $u['status'] === 'active' ? 'checked' : '' ?>><span class="track"></span><span class="small" data-status-label><?= $u['status'] === 'active' ? 'Active' : 'Inactive' ?></span></label>
            <?php endif; ?>
          </td>
          <td class="text-muted nowrap small"><?= $u['last_login_at'] ? time_ago($u['last_login_at']) : 'Never' ?></td>
          <td>
            <div class="t-actions">
              <a class="btn btn-ghost btn-icon" href="<?= e(url('admin/user_view.php?id=' . $u['id'])) ?>" title="View"><?= icon('eye') ?></a>
              <button class="btn btn-ghost btn-icon" title="Edit" data-modal-open="#userModal" data-fill='<?= e(json_encode($fill)) ?>'><?= icon('pencil') ?></button>
              <form method="post" data-confirm="Delete <?= e($u['name']) ?>? All of their data will be permanently removed." data-confirm-ok="Delete">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="role" value="<?= e($role) ?>"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <button class="btn btn-ghost btn-icon text-danger" title="Delete"><?= icon('trash-2') ?></button>
              </form>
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

<div class="modal" id="userModal" hidden>
  <div class="modal-dialog">
    <form method="post" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="role" value="<?= e($role) ?>"><input type="hidden" name="id" value="">
      <div class="modal-header"><h3><?= icon('user-round') ?><span data-modal-title>Add <?= strtolower($label) ?></span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group full"><label class="form-label">Full name<span class="req">*</span></label><input class="form-control" name="name" required></div>
          <div class="form-group"><label class="form-label">Email<span class="req">*</span></label><input class="form-control" type="email" name="email" required></div>
          <div class="form-group"><label class="form-label">Phone</label><input class="form-control" name="phone"></div>
          <div class="form-group"><label class="form-label">Department</label><select class="form-select" name="department_id"><option value="">—</option><?= department_options() ?></select></div>
          <div class="form-group"><label class="form-label">Status</label><select class="form-select" name="status"><?= select_options(['active' => 'Active', 'inactive' => 'Inactive', 'pending' => 'Pending']) ?></select></div>
          <?php if ($role === 'student'): ?>
            <div class="form-group"><label class="form-label">Enrollment no.</label><input class="form-control" name="enrollment_no"></div>
            <div class="form-group"><label class="form-label">Semester</label><input class="form-control" type="number" min="1" max="10" name="semester"></div>
          <?php else: ?>
            <div class="form-group"><label class="form-label">Designation</label><input class="form-control" name="designation"></div>
            <div class="form-group"><label class="form-label">Qualification</label><input class="form-control" name="qualification"></div>
          <?php endif; ?>
          <div class="form-group full"><label class="form-label">Password</label><input class="form-control" type="text" name="password" autocomplete="new-password" placeholder="Min. 8 chars, letters & numbers"><div class="form-hint">Leave blank when editing to keep the current password.</div></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit"><?= icon('save') ?>Save</button></div>
    </form>
  </div>
</div>
<?php
$inlineScript = <<<'HTML'
<script>
document.addEventListener('change', async function (e) {
  var t = e.target.closest('[data-user-status]');
  if (!t) return;
  var status = t.checked ? 'active' : 'inactive';
  var res = await CMS.api('api/user_status.php', { data: { id: t.dataset.userStatus, status: status } });
  if (!res.ok) { t.checked = !t.checked; return CMS.toast(res.message || 'Could not update status', 'error'); }
  t.closest('label').querySelector('[data-status-label]').textContent = t.checked ? 'Active' : 'Inactive';
  CMS.toast(res.message, 'success');
});
</script>
HTML;
include __DIR__ . '/../includes/footer.php';
