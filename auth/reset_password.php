<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$email = strtolower(get('email') ?: post('email'));
$token = get('token') ?: post('token');
$reset = null;
if ($email && $token && ctype_xdigit($token)) {
    $reset = fetch_one(
        'SELECT pr.*, u.name FROM password_resets pr JOIN users u ON u.id = pr.user_id
         WHERE u.email = ? AND pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW()',
        [$email, hash('sha256', $token)]
    );
}

$errors = [];
if (is_post() && $reset) {
    verify_csrf();
    $data = ['password' => (string) ($_POST['password'] ?? ''), 'password_confirm' => (string) ($_POST['password_confirm'] ?? '')];
    $errors = validate($data, ['password' => 'required|password', 'password_confirm' => 'required|same:password'], ['password_confirm' => 'Password confirmation']);
    if (!$errors) {
        q('UPDATE users SET password = ? WHERE id = ?', [password_hash($data['password'], PASSWORD_DEFAULT), $reset['user_id']]);
        q('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$reset['user_id']]);
        audit('password_reset', 'user', $reset['user_id'], 'Password reset via email link', (int) $reset['user_id']);
        notify((int) $reset['user_id'], 'account', 'Password changed', 'Your password was reset successfully. If this was not you, contact support immediately.');
        flash('success', 'Your password has been reset. Please sign in with your new password.');
        redirect('auth/login.php');
    }
}

$pageTitle = 'Reset password';
$visualTitle = 'Choose a strong new password.';
include __DIR__ . '/../includes/auth_header.php';
?>
<?php if (!$reset): ?>
  <h1>Link invalid or expired</h1>
  <p class="sub">This password reset link is invalid, has already been used, or has expired.</p>
  <a class="btn btn-primary btn-block btn-lg" href="<?= e(url('auth/forgot_password.php')) ?>"><?= icon('refresh-cw') ?>Request a new link</a>
<?php else: ?>
  <h1>Set a new password</h1>
  <p class="sub">Hi <?= e($reset['name']) ?>, enter a new password for <strong><?= e($email) ?></strong>.</p>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="email" value="<?= e($email) ?>">
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div class="form-group">
      <label class="form-label" for="password">New password</label>
      <div class="input-icon"><?= icon('lock') ?>
        <input class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" type="password" id="password" name="password" required autofocus autocomplete="new-password">
        <button type="button" class="icon-btn pw-toggle" data-password-toggle aria-label="Show password"><?= icon('eye') ?></button>
      </div>
      <?= field_error($errors, 'password') ?: '<div class="form-hint">Min. 8 characters with letters &amp; numbers</div>' ?>
    </div>
    <div class="form-group">
      <label class="form-label" for="password_confirm">Confirm new password</label>
      <input class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>" type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password">
      <?= field_error($errors, 'password_confirm') ?>
    </div>
    <button class="btn btn-primary btn-lg btn-block" type="submit"><?= icon('check') ?>Reset password</button>
  </form>
<?php endif; ?>
<?php include __DIR__ . '/../includes/auth_footer.php'; ?>
