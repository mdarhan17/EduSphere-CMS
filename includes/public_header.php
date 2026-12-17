<?php
/** Public (marketing) layout header. Page variables: $pageTitle, $bodyClass, $publicNav */
$pageTitle = $pageTitle ?? app_name();
$publicNav = $publicNav ?? '';
?><!doctype html>
<html lang="en" data-theme="<?= e(current_user()['theme'] ?? 'light') ?>" data-theme-source="<?= is_logged_in() ? 'user' : 'guest' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(base_url()) ?>">
<meta name="description" content="<?= e(setting('site_tagline', 'Complete learning & academic management platform')) ?>">
<title><?= e($pageTitle) ?> · <?= e(app_name()) ?></title>
<link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('vendor/fonts/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script>
(function(){try{var r=document.documentElement;if(r.getAttribute('data-theme-source')==='guest'){var t=localStorage.getItem('cms-theme');if(t)r.setAttribute('data-theme',t);}}catch(e){}})();
</script>
</head>
<body class="public-body <?= e($bodyClass ?? '') ?>">
<header class="public-nav">
  <div class="container public-nav-inner">
    <a href="<?= e(url('index.php')) ?>" class="brand">
      <span class="brand-mark"><?= icon('graduation-cap') ?></span>
      <span class="brand-text"><strong><?= e(app_name()) ?></strong><small>Learning Platform</small></span>
    </a>
    <nav class="public-links" data-public-links>
      <a href="<?= e(url('index.php')) ?>" class="<?= $publicNav === 'home' ? 'active' : '' ?>">Home</a>
      <a href="<?= e(url('courses/index.php')) ?>" class="<?= $publicNav === 'courses' ? 'active' : '' ?>">Courses</a>
      <a href="<?= e(url('index.php#features')) ?>">Features</a>
      <a href="<?= e(url('certificates/verify.php')) ?>" class="<?= $publicNav === 'verify' ? 'active' : '' ?>">Verify Certificate</a>
    </nav>
    <div class="public-actions">
      <button class="icon-btn" data-theme-toggle aria-label="Toggle dark mode">
        <span class="theme-icon-light"><?= icon('moon') ?></span><span class="theme-icon-dark"><?= icon('sun') ?></span>
      </button>
      <?php if (is_logged_in()): ?>
        <a class="btn btn-primary" href="<?= e(url(dashboard_url())) ?>"><?= icon('layout-dashboard') ?>Dashboard</a>
      <?php else: ?>
        <a class="btn btn-ghost hide-sm" href="<?= e(url('auth/login.php')) ?>">Sign in</a>
        <a class="btn btn-primary" href="<?= e(url('auth/register.php')) ?>">Get started</a>
      <?php endif; ?>
      <button class="icon-btn public-menu-toggle" data-public-menu aria-label="Open menu"><?= icon('menu') ?></button>
    </div>
  </div>
</header>
<main class="public-main" id="content">
