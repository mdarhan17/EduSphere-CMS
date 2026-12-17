<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) redirect(dashboard_url());

$errors = [];
$email = '';
if (is_post()) {
    verify_csrf();
    $email = strtolower(post('email'));
    $password = (string) ($_POST['password'] ?? '');
    $errors = validate(['email' => $email, 'password' => $password], ['email' => 'required|email', 'password' => 'required']);

    if (!$errors && login_throttled()) {
        $errors['general'] = 'Too many failed attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes and try again.';
    }
    if (!$errors) {
        $user = fetch_one('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$user || !password_verify($password, $user['password'])) {
            audit('login_failed', 'user', $user['id'] ?? null, 'Failed login for ' . $email, $user['id'] ?? null);
            $errors['general'] = 'Invalid email or password.';
        } elseif ($user['status'] === 'pending') {
            $errors['general'] = 'Your instructor account is awaiting administrator approval. You will be notified once it is activated.';
        } elseif ($user['status'] === 'inactive') {
            $errors['general'] = 'Your account has been deactivated. Please contact the administrator.';
        } else {
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                q('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            login_user($user);
            flash('success', 'Welcome back, ' . explode(' ', $user['name'])[0] . '!');
            redirect_after_login($user);
        }
    }
}

$pageTitle = 'Sign in';
$visualTitle = 'Welcome back! Continue where you left off.';
include __DIR__ . '/../includes/auth_header.php';
?>
<h1>Sign in to your account</h1>
<p class="sub">Enter your credentials to access your dashboard.</p>

<?php if (!empty($errors['general'])): ?>
  <div class="alert alert-danger"><?= icon('circle-alert') ?><div><?= e($errors['general']) ?></div></div>
<?php endif; ?>

<form method="post" novalidate id="loginForm">
  <?= csrf_field() ?>
  <div class="form-group">
    <label class="form-label" for="email">Email address</label>
    <div class="input-icon"><?= icon('mail') ?>
      <input class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="you@example.com" required autofocus autocomplete="username">
    </div>
    <?= field_error($errors, 'email') ?>
  </div>
  <div class="form-group">
    <label class="form-label" for="password">Password <a href="<?= e(url('auth/forgot_password.php')) ?>" class="small">Forgot password?</a></label>
    <div class="input-icon"><?= icon('lock') ?>
      <input class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" type="password" id="password" name="password" placeholder="••••••••" required autocomplete="current-password">
      <button type="button" class="icon-btn pw-toggle" data-password-toggle aria-label="Show password"><?= icon('eye') ?></button>
    </div>
    <?= field_error($errors, 'password') ?>
  </div>
  <button class="btn btn-primary btn-lg btn-block mt-2" type="submit"><?= icon('log-in') ?>Sign in</button>
</form>

<p class="text-center mt-3 text-muted small">New here? <a href="<?= e(url('auth/register.php')) ?>" class="fw-600">Create an account</a></p>

<div class="demo-logins">
  <p>Demo accounts — click to fill</p>
  <div class="btn-group">
    <button type="button" class="btn btn-secondary btn-sm" data-demo="admin@cms.test|Admin@123"><?= icon('shield-check') ?>Admin</button>
    <button type="button" class="btn btn-secondary btn-sm" data-demo="instructor@cms.test|Instructor@123"><?= icon('presentation') ?>Instructor</button>
    <button type="button" class="btn btn-secondary btn-sm" data-demo="student@cms.test|Student@123"><?= icon('graduation-cap') ?>Student</button>
  </div>
</div>
<?php
$inlineScript = <<<HTML
<script>
document.querySelectorAll('[data-demo]').forEach(function (b) {
  b.addEventListener('click', function () {
    var p = b.dataset.demo.split('|');
    document.getElementById('email').value = p[0];
    document.getElementById('password').value = p[1];
    document.getElementById('loginForm').requestSubmit();
  });
});
</script>
HTML;
include __DIR__ . '/../includes/auth_footer.php';
