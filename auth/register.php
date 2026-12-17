<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) redirect(dashboard_url());
$registrationOpen = setting('allow_registration', '1') === '1';

$errors = [];
$role = in_array(get('role'), ['student', 'instructor'], true) ? get('role') : 'student';

if (is_post() && $registrationOpen) {
    verify_csrf();
    $data = [
        'role' => post('role'), 'name' => post('name'), 'email' => strtolower(post('email')), 'phone' => post('phone'),
        'department_id' => post('department_id'), 'password' => (string) ($_POST['password'] ?? ''),
        'password_confirm' => (string) ($_POST['password_confirm'] ?? ''), 'enrollment_no' => post('enrollment_no'),
        'designation' => post('designation'), 'qualification' => post('qualification'), 'terms' => post('terms'),
    ];
    $role = in_array($data['role'], ['student', 'instructor'], true) ? $data['role'] : 'student';
    $errors = validate($data, [
        'role' => 'required|in:student,instructor',
        'name' => 'required|min:3|max:120',
        'email' => 'required|email|max:190',
        'phone' => 'max:20',
        'password' => 'required|password',
        'password_confirm' => 'required|same:password',
        'enrollment_no' => 'max:40',
        'designation' => 'max:100',
        'qualification' => 'max:150',
    ], ['password_confirm' => 'Password confirmation', 'department_id' => 'Department']);
    if ($data['phone'] !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $data['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    if (!$data['terms']) $errors['terms'] = 'You must accept the terms to continue.';
    if (empty($errors['email']) && fetch_value('SELECT 1 FROM users WHERE email = ?', [$data['email']])) $errors['email'] = 'An account with this email already exists.';
    if ($role === 'student' && $data['enrollment_no'] !== '' && fetch_value('SELECT 1 FROM student_profiles WHERE enrollment_no = ?', [$data['enrollment_no']])) {
        $errors['enrollment_no'] = 'This enrollment number is already registered.';
    }
    $deptId = $data['department_id'] !== '' && fetch_value('SELECT 1 FROM departments WHERE id = ?', [(int) $data['department_id']]) ? (int) $data['department_id'] : null;

    if (!$errors) {
        $status = ($role === 'instructor' && setting('instructor_approval', '1') === '1') ? 'pending' : 'active';
        db()->beginTransaction();
        try {
            q('INSERT INTO users (role, name, email, password, phone, status) VALUES (?,?,?,?,?,?)',
                [$role, $data['name'], $data['email'], password_hash($data['password'], PASSWORD_DEFAULT), $data['phone'] ?: null, $status]);
            $newId = last_id();
            if ($role === 'student') {
                q('INSERT INTO student_profiles (user_id, department_id, enrollment_no) VALUES (?,?,?)', [$newId, $deptId, $data['enrollment_no'] ?: null]);
            } else {
                q('INSERT INTO instructor_profiles (user_id, department_id, designation, qualification) VALUES (?,?,?,?)',
                    [$newId, $deptId, $data['designation'] ?: null, $data['qualification'] ?: null]);
            }
            db()->commit();
        } catch (Throwable $ex) {
            db()->rollBack();
            throw $ex;
        }
        audit('register', 'user', $newId, ucfirst($role) . ' registration', $newId);
        $admins = array_column(fetch_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'"), 'id');
        if ($role === 'instructor') {
            notify_many($admins, 'account', 'New instructor registration', $data['name'] . ' registered as an instructor' . ($status === 'pending' ? ' and is awaiting approval.' : '.'), 'admin/users.php?role=instructor&status=pending');
        }
        clear_old();
        if ($status === 'pending') {
            flash('success', 'Registration successful! Your instructor account will be activated after admin approval.');
            redirect('auth/login.php');
        }
        $user = fetch_one('SELECT * FROM users WHERE id = ?', [$newId]);
        notify($newId, 'account', 'Welcome to ' . app_name() . '!', 'Your account is ready. Explore the catalog and enroll in your first course.', 'courses/index.php');
        login_user($user);
        flash('success', 'Welcome aboard, ' . explode(' ', $user['name'])[0] . '! Your account has been created.');
        redirect(dashboard_url($role));
    }
    set_old($data);
}

$pageTitle = 'Create account';
$visualTitle = 'Start your learning journey today.';
$visualText = 'Join as a student to learn new skills, or as an instructor to share your expertise with learners everywhere.';
include __DIR__ . '/../includes/auth_header.php';
$o = fn($k, $d = '') => e(old($k, $d));
?>
<h1>Create your account</h1>
<p class="sub">It only takes a minute. Already registered? <a href="<?= e(url('auth/login.php')) ?>" class="fw-600">Sign in</a></p>

<?php if (!$registrationOpen): ?>
  <div class="alert alert-warning"><?= icon('lock') ?><div>New registrations are currently closed by the administrator.</div></div>
<?php else: ?>
<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="role-picker">
    <div class="role-option">
      <input type="radio" name="role" id="r-student" value="student" <?= $role === 'student' ? 'checked' : '' ?>>
      <label for="r-student"><strong><?= icon('graduation-cap') ?>Student</strong><small>Enroll in courses and earn certificates</small></label>
    </div>
    <div class="role-option">
      <input type="radio" name="role" id="r-instructor" value="instructor" <?= $role === 'instructor' ? 'checked' : '' ?>>
      <label for="r-instructor"><strong><?= icon('presentation') ?>Instructor</strong><small>Create courses (requires approval)</small></label>
    </div>
  </div>

  <div class="form-grid">
    <div class="form-group full">
      <label class="form-label" for="name">Full name<span class="req">*</span></label>
      <input class="form-control<?= isset($errors['name']) ? ' is-invalid' : '' ?>" id="name" name="name" value="<?= $o('name') ?>" required autocomplete="name">
      <?= field_error($errors, 'name') ?>
    </div>
    <div class="form-group">
      <label class="form-label" for="email">Email<span class="req">*</span></label>
      <input class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= $o('email') ?>" required autocomplete="email">
      <?= field_error($errors, 'email') ?>
    </div>
    <div class="form-group">
      <label class="form-label" for="phone">Phone</label>
      <input class="form-control<?= isset($errors['phone']) ? ' is-invalid' : '' ?>" id="phone" name="phone" value="<?= $o('phone') ?>" autocomplete="tel">
      <?= field_error($errors, 'phone') ?>
    </div>
    <div class="form-group">
      <label class="form-label" for="department_id">Department</label>
      <select class="form-select" id="department_id" name="department_id"><option value="">Select department</option><?= department_options(old('department_id')) ?></select>
    </div>
    <div class="form-group" data-role-field="student">
      <label class="form-label" for="enrollment_no">Enrollment / Roll no.</label>
      <input class="form-control<?= isset($errors['enrollment_no']) ? ' is-invalid' : '' ?>" id="enrollment_no" name="enrollment_no" value="<?= $o('enrollment_no') ?>">
      <?= field_error($errors, 'enrollment_no') ?>
    </div>
    <div class="form-group" data-role-field="instructor">
      <label class="form-label" for="designation">Designation</label>
      <input class="form-control" id="designation" name="designation" value="<?= $o('designation') ?>" placeholder="e.g. Assistant Professor">
    </div>
    <div class="form-group full" data-role-field="instructor">
      <label class="form-label" for="qualification">Highest qualification</label>
      <input class="form-control" id="qualification" name="qualification" value="<?= $o('qualification') ?>" placeholder="e.g. M.Tech Computer Science">
    </div>
    <div class="form-group">
      <label class="form-label" for="password">Password<span class="req">*</span></label>
      <div class="input-icon"><?= icon('lock') ?>
        <input class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" type="password" id="password" name="password" required autocomplete="new-password">
        <button type="button" class="icon-btn pw-toggle" data-password-toggle aria-label="Show password"><?= icon('eye') ?></button>
      </div>
      <?= field_error($errors, 'password') ?: '<div class="form-hint">Min. 8 characters with letters &amp; numbers</div>' ?>
    </div>
    <div class="form-group">
      <label class="form-label" for="password_confirm">Confirm password<span class="req">*</span></label>
      <input class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>" type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password">
      <?= field_error($errors, 'password_confirm') ?>
    </div>
    <div class="form-group full">
      <label class="check"><input type="checkbox" name="terms" value="1" <?= old('terms') ? 'checked' : '' ?>> I agree to the terms of use and privacy policy</label>
      <?= field_error($errors, 'terms') ?>
    </div>
  </div>
  <button class="btn btn-primary btn-lg btn-block mt-3" type="submit"><?= icon('user-plus') ?>Create account</button>
</form>
<?php endif; ?>
<?php
clear_old();
$inlineScript = <<<HTML
<script>
(function () {
  function sync() {
    var role = document.querySelector('input[name=role]:checked').value;
    document.querySelectorAll('[data-role-field]').forEach(function (el) { el.hidden = el.dataset.roleField !== role; });
  }
  document.querySelectorAll('input[name=role]').forEach(function (r) { r.addEventListener('change', sync); });
  if (document.querySelector('input[name=role]')) sync();
})();
</script>
HTML;
include __DIR__ . '/../includes/auth_footer.php';
