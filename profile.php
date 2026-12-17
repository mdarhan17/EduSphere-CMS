<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];
$errors = [];
$tab = 'details';

if (is_post()) {
    verify_csrf();
    $action = post('action');

    if ($action === 'avatar') {
        try {
            $file = upload_file('avatar', ['image'], 'avatars');
            if (!$file) throw new RuntimeException('Please choose an image to upload.');
            delete_upload($user['avatar']);
            q('UPDATE users SET avatar = ? WHERE id = ?', [$file['path'], $uid]);
            audit('avatar_updated', 'user', $uid, 'Profile picture updated');
            flash('success', 'Profile picture updated.');
        } catch (RuntimeException $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('profile.php');
    }

    if ($action === 'remove_avatar') {
        delete_upload($user['avatar']);
        q('UPDATE users SET avatar = NULL WHERE id = ?', [$uid]);
        flash('success', 'Profile picture removed.');
        redirect('profile.php');
    }

    if ($action === 'profile') {
        $data = $_POST;
        $rules = ['name' => 'required|min:3|max:120', 'phone' => 'max:20', 'bio' => 'max:1000'];
        if ($user['role'] === 'student') $rules += ['semester' => 'integer|between:1,10', 'date_of_birth' => 'date', 'address' => 'max:255', 'enrollment_no' => 'max:40'];
        if ($user['role'] === 'instructor') $rules += ['designation' => 'max:100', 'qualification' => 'max:150', 'experience_years' => 'integer|between:0,60', 'expertise' => 'max:255', 'website' => 'url|max:255'];
        $errors = validate($data, $rules, ['date_of_birth' => 'Date of birth', 'experience_years' => 'Experience']);
        if (post('phone') !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', post('phone'))) $errors['phone'] = 'Enter a valid phone number.';
        if ($user['role'] === 'student' && post('enrollment_no') !== '' &&
            fetch_value('SELECT 1 FROM student_profiles WHERE enrollment_no = ? AND user_id <> ?', [post('enrollment_no'), $uid])) {
            $errors['enrollment_no'] = 'This enrollment number belongs to another student.';
        }
        if (!$errors) {
            $dept = post('department_id') !== '' && fetch_value('SELECT 1 FROM departments WHERE id = ?', [int_post('department_id')]) ? int_post('department_id') : null;
            q('UPDATE users SET name = ?, phone = ?, bio = ? WHERE id = ?', [post('name'), post('phone') ?: null, post('bio') ?: null, $uid]);
            if ($user['role'] === 'student') {
                $interests = implode(',', array_map('intval', (array) ($_POST['interests'] ?? [])));
                q('INSERT INTO student_profiles (user_id, department_id, enrollment_no, semester, date_of_birth, interests, address) VALUES (?,?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE department_id = VALUES(department_id), enrollment_no = VALUES(enrollment_no), semester = VALUES(semester),
                   date_of_birth = VALUES(date_of_birth), interests = VALUES(interests), address = VALUES(address)',
                    [$uid, $dept, post('enrollment_no') ?: null, post('semester') !== '' ? int_post('semester') : null, post('date_of_birth') ?: null, $interests, post('address') ?: null]);
            } elseif ($user['role'] === 'instructor') {
                q('INSERT INTO instructor_profiles (user_id, department_id, designation, qualification, experience_years, expertise, website) VALUES (?,?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE department_id = VALUES(department_id), designation = VALUES(designation), qualification = VALUES(qualification),
                   experience_years = VALUES(experience_years), expertise = VALUES(expertise), website = VALUES(website)',
                    [$uid, $dept, post('designation') ?: null, post('qualification') ?: null, post('experience_years') !== '' ? int_post('experience_years') : null, post('expertise') ?: null, post('website') ?: null]);
            }
            audit('profile_updated', 'user', $uid, 'Profile details updated');
            flash('success', 'Your profile has been updated.');
            redirect('profile.php');
        }
    }

    if ($action === 'password') {
        $tab = 'security';
        $data = ['current_password' => (string) ($_POST['current_password'] ?? ''), 'password' => (string) ($_POST['password'] ?? ''), 'password_confirm' => (string) ($_POST['password_confirm'] ?? '')];
        $errors = validate($data, ['current_password' => 'required', 'password' => 'required|password', 'password_confirm' => 'required|same:password'],
            ['current_password' => 'Current password', 'password' => 'New password', 'password_confirm' => 'Password confirmation']);
        if (!$errors && !password_verify($data['current_password'], $user['password'])) $errors['current_password'] = 'Your current password is incorrect.';
        if (!$errors && password_verify($data['password'], $user['password'])) $errors['password'] = 'The new password must be different from the current one.';
        if (!$errors) {
            q('UPDATE users SET password = ? WHERE id = ?', [password_hash($data['password'], PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            audit('password_changed', 'user', $uid, 'Password changed from profile');
            notify($uid, 'account', 'Password changed', 'Your account password was changed successfully.');
            flash('success', 'Password changed successfully.');
            redirect('profile.php#security');
        }
    }

    if ($action === 'preferences') {
        $theme = post('theme') === 'dark' ? 'dark' : 'light';
        q('UPDATE users SET theme = ? WHERE id = ?', [$theme, $uid]);
        flash('success', 'Preferences saved.');
        redirect('profile.php#preferences');
    }
}

$user = fetch_one('SELECT * FROM users WHERE id = ?', [$uid]);
$profile = [];
if ($user['role'] === 'student') $profile = fetch_one('SELECT sp.*, d.name AS department FROM student_profiles sp LEFT JOIN departments d ON d.id = sp.department_id WHERE user_id = ?', [$uid]) ?? [];
if ($user['role'] === 'instructor') $profile = fetch_one('SELECT ip.*, d.name AS department FROM instructor_profiles ip LEFT JOIN departments d ON d.id = ip.department_id WHERE user_id = ?', [$uid]) ?? [];
$val = fn($k) => e($_POST[$k] ?? ($profile[$k] ?? ($user[$k] ?? '')));

$stats = match ($user['role']) {
    'student' => [
        ['book-open', 'Enrolled', (int) fetch_value('SELECT COUNT(*) FROM enrollments WHERE user_id = ?', [$uid])],
        ['circle-check', 'Completed', (int) fetch_value("SELECT COUNT(*) FROM enrollments WHERE user_id = ? AND status = 'completed'", [$uid])],
        ['award', 'Certificates', (int) fetch_value("SELECT COUNT(*) FROM certificates WHERE user_id = ? AND status = 'valid'", [$uid])],
    ],
    'instructor' => [
        ['book-open', 'Courses', (int) fetch_value('SELECT COUNT(*) FROM courses WHERE instructor_id = ?', [$uid])],
        ['users', 'Students', (int) fetch_value('SELECT COUNT(DISTINCT e.user_id) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = ?', [$uid])],
        ['star', 'Avg rating', number_format((float) fetch_value('SELECT AVG(r.rating) FROM reviews r JOIN courses c ON c.id = r.course_id WHERE c.instructor_id = ?', [$uid]), 1)],
    ],
    default => [
        ['users', 'Users', (int) fetch_value('SELECT COUNT(*) FROM users')],
        ['book-open', 'Courses', (int) fetch_value('SELECT COUNT(*) FROM courses')],
        ['shield-check', 'Audit events', (int) fetch_value('SELECT COUNT(*) FROM audit_logs WHERE user_id = ?', [$uid])],
    ],
};
$interestIds = array_filter(explode(',', (string) ($profile['interests'] ?? '')));

$pageTitle = 'My Profile';
$activeNav = '';
include __DIR__ . '/includes/header.php';
?>
<div class="card mb-section">
  <div class="profile-cover"></div>
  <div class="profile-head">
    <form method="post" enctype="multipart/form-data" class="avatar-upload">
      <?= csrf_field() ?><input type="hidden" name="action" value="avatar">
      <span id="avatarPreview"><?= avatar_html($user, 'xl') ?></span>
      <label title="Change photo"><?= icon('camera') ?><input type="file" name="avatar" accept="image/*" data-preview="#avatarPreview" data-autosubmit></label>
    </form>
    <div class="ph-text flex-1">
      <h2><?= e($user['name']) ?></h2>
      <p><?= e($user['email']) ?> · <?= e(ucfirst($user['role'])) ?><?= !empty($profile['department']) ? ' · ' . e($profile['department']) : '' ?></p>
    </div>
    <div class="flex gap-2 flex-wrap" style="padding-bottom:6px">
      <?php if ($user['avatar']): ?>
        <form method="post" data-confirm="Remove your profile picture?" data-confirm-ok="Remove"><?= csrf_field() ?><input type="hidden" name="action" value="remove_avatar"><button class="btn btn-secondary btn-sm"><?= icon('trash-2') ?>Remove photo</button></form>
      <?php endif; ?>
      <span class="tag"><?= icon('calendar') ?>Member since <?= fmt_date($user['created_at'], 'M Y') ?></span>
    </div>
  </div>
</div>

<div class="grid grid-main-side">
  <div>
    <div class="tabs" data-tabs>
      <button class="<?= $tab === 'details' ? 'active' : '' ?>" data-tab="details"><?= icon('user-round') ?>Profile details</button>
      <button class="<?= $tab === 'security' ? 'active' : '' ?>" data-tab="security"><?= icon('shield-check') ?>Security</button>
      <button data-tab="preferences"><?= icon('sliders-horizontal') ?>Preferences</button>
    </div>

    <div class="card <?= $tab === 'details' ? 'active' : '' ?>" data-tab-panel="details">
      <div class="card-header"><h3><?= icon('user-round') ?>Personal information</h3></div>
      <form method="post" class="card-body" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="profile">
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Full name<span class="req">*</span></label><input class="form-control" name="name" value="<?= $val('name') ?>" required><?= field_error($errors, 'name') ?></div>
          <div class="form-group"><label class="form-label">Email</label><input class="form-control" value="<?= e($user['email']) ?>" readonly><div class="form-hint">Contact an administrator to change your email.</div></div>
          <div class="form-group"><label class="form-label">Phone</label><input class="form-control" name="phone" value="<?= $val('phone') ?>"><?= field_error($errors, 'phone') ?></div>
          <?php if ($user['role'] !== 'admin'): ?>
            <div class="form-group"><label class="form-label">Department</label><select class="form-select" name="department_id"><option value="">—</option><?= department_options($_POST['department_id'] ?? ($profile['department_id'] ?? '')) ?></select></div>
          <?php endif; ?>
          <?php if ($user['role'] === 'student'): ?>
            <div class="form-group"><label class="form-label">Enrollment no.</label><input class="form-control" name="enrollment_no" value="<?= $val('enrollment_no') ?>"><?= field_error($errors, 'enrollment_no') ?></div>
            <div class="form-group"><label class="form-label">Semester</label><input class="form-control" type="number" min="1" max="10" name="semester" value="<?= $val('semester') ?>"><?= field_error($errors, 'semester') ?></div>
            <div class="form-group"><label class="form-label">Date of birth</label><input class="form-control" type="date" name="date_of_birth" value="<?= $val('date_of_birth') ?>"><?= field_error($errors, 'date_of_birth') ?></div>
            <div class="form-group"><label class="form-label">City / Address</label><input class="form-control" name="address" value="<?= $val('address') ?>"></div>
            <div class="form-group full">
              <label class="form-label">Learning interests <span class="form-hint">Used for personalised course recommendations</span></label>
              <div class="flex flex-wrap gap-2">
                <?php foreach (fetch_all('SELECT id, name FROM categories ORDER BY name') as $cat): ?>
                  <label class="tag check"><input type="checkbox" name="interests[]" value="<?= (int) $cat['id'] ?>" <?= in_array((string) $cat['id'], $interestIds, true) ? 'checked' : '' ?>><?= e($cat['name']) ?></label>
                <?php endforeach; ?>
              </div>
            </div>
          <?php elseif ($user['role'] === 'instructor'): ?>
            <div class="form-group"><label class="form-label">Designation</label><input class="form-control" name="designation" value="<?= $val('designation') ?>"></div>
            <div class="form-group"><label class="form-label">Qualification</label><input class="form-control" name="qualification" value="<?= $val('qualification') ?>"></div>
            <div class="form-group"><label class="form-label">Experience (years)</label><input class="form-control" type="number" min="0" max="60" name="experience_years" value="<?= $val('experience_years') ?>"><?= field_error($errors, 'experience_years') ?></div>
            <div class="form-group"><label class="form-label">Website / LinkedIn</label><input class="form-control" name="website" value="<?= $val('website') ?>" placeholder="https://"><?= field_error($errors, 'website') ?></div>
            <div class="form-group full"><label class="form-label">Areas of expertise</label><input class="form-control" name="expertise" value="<?= $val('expertise') ?>" placeholder="e.g. PHP, MySQL, Cloud"></div>
          <?php endif; ?>
          <div class="form-group full"><label class="form-label">Bio</label><textarea class="form-control" name="bio" rows="4" placeholder="Tell others a little about yourself"><?= $val('bio') ?></textarea><?= field_error($errors, 'bio') ?></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('save') ?>Save changes</button></div>
      </form>
    </div>

    <div class="card <?= $tab === 'security' ? 'active' : '' ?>" data-tab-panel="security" id="security">
      <div class="card-header"><h3><?= icon('key-round') ?>Change password</h3><p>Use at least 8 characters with a mix of letters and numbers.</p></div>
      <form method="post" class="card-body" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="form-group"><label class="form-label">Current password</label><input class="form-control" type="password" name="current_password" autocomplete="current-password"><?= field_error($errors, 'current_password') ?></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">New password</label><input class="form-control" type="password" name="password" autocomplete="new-password"><?= field_error($errors, 'password') ?></div>
          <div class="form-group"><label class="form-label">Confirm new password</label><input class="form-control" type="password" name="password_confirm" autocomplete="new-password"><?= field_error($errors, 'password_confirm') ?></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('shield-check') ?>Update password</button></div>
      </form>
      <div class="card-footer small text-muted"><?= icon('clock', 'icon-sm') ?> Last sign-in: <?= fmt_datetime($user['last_login_at']) ?></div>
    </div>

    <div class="card" data-tab-panel="preferences" id="preferences">
      <div class="card-header"><h3><?= icon('palette') ?>Appearance</h3></div>
      <form method="post" class="card-body">
        <?= csrf_field() ?><input type="hidden" name="action" value="preferences">
        <div class="role-picker" style="max-width:460px">
          <div class="role-option"><input type="radio" name="theme" id="t-light" value="light" <?= $user['theme'] === 'light' ? 'checked' : '' ?>><label for="t-light"><strong><?= icon('sun') ?>Light</strong><small>Bright and clean</small></label></div>
          <div class="role-option"><input type="radio" name="theme" id="t-dark" value="dark" <?= $user['theme'] === 'dark' ? 'checked' : '' ?>><label for="t-dark"><strong><?= icon('moon') ?>Dark</strong><small>Easy on the eyes</small></label></div>
        </div>
        <button class="btn btn-primary" type="submit"><?= icon('save') ?>Save preferences</button>
      </form>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="card-header"><h3><?= icon('chart-pie') ?>Overview</h3></div>
      <ul class="list">
        <?php foreach ($stats as [$ic, $label, $v]): ?>
          <li class="list-item"><span class="li-icon tone-blue"><?= icon($ic) ?></span><span class="li-body"><small><?= e($label) ?></small><strong><?= e((string) $v) ?></strong></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="card">
      <div class="card-header"><h3><?= icon('id-card') ?>Account</h3></div>
      <div class="card-body">
        <dl class="kv">
          <dt>Role</dt><dd><?= e(ucfirst($user['role'])) ?></dd>
          <dt>Status</dt><dd><?= status_badge($user['status']) ?></dd>
          <dt>Joined</dt><dd><?= fmt_date($user['created_at']) ?></dd>
          <dt>Last login</dt><dd><?= time_ago($user['last_login_at']) ?></dd>
        </dl>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
