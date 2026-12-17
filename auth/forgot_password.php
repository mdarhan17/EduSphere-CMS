<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (is_logged_in()) redirect(dashboard_url());

$errors = [];
$sent = false;
$devLink = null;
$email = '';
if (is_post()) {
    verify_csrf();
    $email = strtolower(post('email'));
    $errors = validate(['email' => $email], ['email' => 'required|email']);
    if (!$errors) {
        $user = fetch_one("SELECT id, name, email FROM users WHERE email = ? AND status <> 'inactive'", [$email]);
        if ($user) {
            // throttle: max 3 requests per hour per user
            $recent = (int) fetch_value('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$user['id']]);
            if ($recent < 3) {
                $token = bin2hex(random_bytes(32));
                q('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL 60 MINUTE)', [$user['id'], hash('sha256', $token)]);
                $link = full_url('auth/reset_password.php?email=' . urlencode($user['email']) . '&token=' . $token);
                $subject = 'Reset your ' . app_name() . ' password';
                $body = "Hello {$user['name']},\n\nWe received a request to reset your password. Use the link below within 60 minutes:\n\n$link\n\nIf you did not request this, you can ignore this email.\n\n— " . app_name();
                @mail($user['email'], $subject, $body, 'From: ' . setting('contact_email', 'no-reply@localhost'));
                audit('password_reset_requested', 'user', $user['id'], 'Password reset link generated', (int) $user['id']);
                if (APP_ENV === 'development') $devLink = $link;
            }
        }
        $sent = true; // same response whether or not the email exists (prevents account enumeration)
    }
}

$pageTitle = 'Forgot password';
$visualTitle = 'Locked out? We\'ll get you back in.';
include __DIR__ . '/../includes/auth_header.php';
?>
<div class="empty-icon" style="width:56px;height:56px;border-radius:16px;display:grid;place-items:center;background:var(--primary-soft);color:var(--primary);margin-bottom:18px"><?= icon('key-round') ?></div>
<h1>Forgot your password?</h1>
<p class="sub">Enter the email linked to your account and we'll send you a secure reset link.</p>

<?php if ($sent): ?>
  <div class="alert alert-success"><?= icon('mail-check') ?><div>If an account exists for <strong><?= e($email) ?></strong>, a password reset link has been sent. The link expires in 60 minutes.</div></div>
  <?php if ($devLink): ?>
    <div class="alert alert-info"><?= icon('info') ?><div><strong>Development mode:</strong> email is usually not configured on XAMPP, so here is the reset link:<br><a href="<?= e($devLink) ?>" style="word-break:break-all"><?= e($devLink) ?></a></div></div>
  <?php endif; ?>
<?php endif; ?>

<form method="post" novalidate>
  <?= csrf_field() ?>
  <div class="form-group">
    <label class="form-label" for="email">Email address</label>
    <div class="input-icon"><?= icon('mail') ?>
      <input class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e($email) ?>" required autofocus>
    </div>
    <?= field_error($errors, 'email') ?>
  </div>
  <button class="btn btn-primary btn-lg btn-block" type="submit"><?= icon('send') ?>Send reset link</button>
</form>
<p class="text-center mt-3 small"><a href="<?= e(url('auth/login.php')) ?>"><?= icon('arrow-left') ?> Back to sign in</a></p>
<?php include __DIR__ . '/../includes/auth_footer.php'; ?>
