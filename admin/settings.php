<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$fields = [
    'site_name' => ['General', 'Platform name', 'text', 'required|max:60'],
    'site_tagline' => ['General', 'Tagline', 'text', 'max:200'],
    'contact_email' => ['General', 'Support email', 'email', 'email|max:120'],
    'contact_phone' => ['General', 'Support phone', 'text', 'max:30'],
    'currency_symbol' => ['General', 'Currency symbol', 'text', 'required|max:5'],
    'allow_registration' => ['Access', 'Allow new registrations', 'switch', ''],
    'instructor_approval' => ['Access', 'Instructors require admin approval', 'switch', ''],
    'maintenance_mode' => ['Access', 'Maintenance mode (only admins can use the site)', 'switch', ''],
    'default_pass_percentage' => ['Learning', 'Default quiz pass percentage', 'number', 'required|integer|between:0,100'],
    'certificate_requires_quizzes' => ['Learning', 'Certificates also require passing all published quizzes', 'switch', ''],
    'certificate_signatory' => ['Certificates', 'Signatory name', 'text', 'required|max:80'],
    'certificate_signatory_title' => ['Certificates', 'Signatory title', 'text', 'required|max:80'],
];

$errors = [];
if (is_post()) {
    verify_csrf();
    $data = [];
    foreach ($fields as $k => [, , $type]) $data[$k] = $type === 'switch' ? (post($k) ? '1' : '0') : post($k);
    $rules = array_filter(array_map(fn($f) => $f[3], $fields));
    $errors = validate($data, $rules, array_map(fn($f) => $f[1], $fields));
    if (!$errors) {
        foreach ($data as $k => $v) save_setting($k, (string) $v);
        audit('settings_updated', 'settings', null, 'Updated: ' . implode(', ', array_keys($data)));
        flash('success', 'Settings saved successfully.');
        redirect('admin/settings.php');
    }
}

$sections = [];
foreach ($fields as $k => $f) $sections[$f[0]][$k] = $f;
$sysInfo = [
    'PHP version' => PHP_VERSION,
    'Database' => fetch_value('SELECT VERSION()'),
    'Upload limit' => ini_get('upload_max_filesize') . ' (post ' . ini_get('post_max_size') . ')',
    'fileinfo extension' => class_exists('finfo') ? 'Enabled' : 'Missing — enable in php.ini',
    'Environment' => APP_ENV,
    'Base URL' => base_url() ?: '/',
    'Uploads writable' => is_writable(UPLOAD_PATH) ? 'Yes' : 'No — check folder permissions',
];
$icons = ['General' => 'settings', 'Access' => 'lock', 'Learning' => 'graduation-cap', 'Certificates' => 'award'];

$pageTitle = 'Settings';
$activeNav = 'settings';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1>System Settings</h1><p>Configure platform-wide behaviour.</p></div></div>
<div class="grid grid-main-side">
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <?php foreach ($sections as $title => $items): ?>
      <div class="card">
        <div class="card-header"><h3><?= icon($icons[$title] ?? 'settings') ?><?= e($title) ?></h3></div>
        <div class="card-body">
          <div class="form-grid">
            <?php foreach ($items as $k => [, $label, $type]): $v = $_POST[$k] ?? setting($k, ''); ?>
              <?php if ($type === 'switch'): ?>
                <div class="form-group full"><label class="switch"><input type="checkbox" name="<?= e($k) ?>" value="1" <?= (is_post() ? !empty($_POST[$k]) : $v === '1') ? 'checked' : '' ?>><span class="track"></span><?= e($label) ?></label></div>
              <?php else: ?>
                <div class="form-group"><label class="form-label"><?= e($label) ?></label>
                  <input class="form-control<?= isset($errors[$k]) ? ' is-invalid' : '' ?>" type="<?= $type ?>" name="<?= e($k) ?>" value="<?= e($v) ?>"><?= field_error($errors, $k) ?></div>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <div class="form-actions"><button class="btn btn-primary btn-lg" type="submit"><?= icon('save') ?>Save settings</button></div>
  </form>
  <div>
    <div class="card">
      <div class="card-header"><h3><?= icon('server') ?>System information</h3></div>
      <div class="card-body"><dl class="kv"><?php foreach ($sysInfo as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd><?php endforeach; ?></dl></div>
    </div>
    <div class="card">
      <div class="card-header"><h3><?= icon('database') ?>Data overview</h3></div>
      <ul class="list">
        <?php foreach (['users' => 'Users', 'courses' => 'Courses', 'lessons' => 'Lessons', 'enrollments' => 'Enrollments', 'quiz_attempts' => 'Quiz attempts', 'assignment_submissions' => 'Submissions', 'audit_logs' => 'Audit log entries'] as $t => $l): ?>
          <li class="list-item"><span class="li-body"><strong><?= e($l) ?></strong></span><span class="fw-700"><?= number_format((int) fetch_value("SELECT COUNT(*) FROM `$t`")) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
