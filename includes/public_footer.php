<?php /** Public layout footer. */ ?>
</main>
<footer class="public-footer">
  <div class="container public-footer-grid">
    <div>
      <a href="<?= e(url('index.php')) ?>" class="brand brand-light">
        <span class="brand-mark"><?= icon('graduation-cap') ?></span>
        <span class="brand-text"><strong><?= e(app_name()) ?></strong><small>Learning Platform</small></span>
      </a>
      <p><?= e(setting('site_tagline', 'A complete learning & academic management platform for modern institutions.')) ?></p>
    </div>
    <div>
      <h4>Platform</h4>
      <a href="<?= e(url('courses/index.php')) ?>">Course catalog</a>
      <a href="<?= e(url('certificates/verify.php')) ?>">Verify a certificate</a>
      <a href="<?= e(url('auth/register.php?role=instructor')) ?>">Teach with us</a>
    </div>
    <div>
      <h4>Account</h4>
      <a href="<?= e(url('auth/login.php')) ?>">Sign in</a>
      <a href="<?= e(url('auth/register.php')) ?>">Create account</a>
      <a href="<?= e(url('auth/forgot_password.php')) ?>">Reset password</a>
    </div>
    <div>
      <h4>Contact</h4>
      <span><?= e(setting('contact_email', 'support@edusphere.test')) ?></span>
      <span><?= e(setting('contact_phone', '+91 98765 43210')) ?></span>
    </div>
  </div>
  <div class="container public-footer-bottom">
    <span>© <?= date('Y') ?> <?= e(app_name()) ?>. All rights reserved.</span>
    <span>Built with PHP 8, MySQL &amp; Chart.js</span>
  </div>
</footer>
<?php include __DIR__ . '/ui_shared.php'; ?>
<?php foreach ($pageScripts ?? [] as $script): ?>
<script src="<?= e(asset('js/' . $script)) ?>"></script>
<?php endforeach; ?>
<?= $inlineScript ?? '' ?>
</body>
</html>
