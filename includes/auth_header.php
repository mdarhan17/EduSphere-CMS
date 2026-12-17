<?php
/** Split-screen layout for login / register / password pages. Expects $pageTitle, $visualTitle, $visualText. */
$stats = [
    'courses'  => (int) fetch_value("SELECT COUNT(*) FROM courses WHERE status = 'published'"),
    'students' => (int) fetch_value("SELECT COUNT(*) FROM users WHERE role = 'student'"),
    'certs'    => (int) fetch_value("SELECT COUNT(*) FROM certificates WHERE status = 'valid'"),
];
?><!doctype html>
<html lang="en" data-theme="light" data-theme-source="guest">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(base_url()) ?>">
<title><?= e($pageTitle ?? 'Sign in') ?> · <?= e(app_name()) ?></title>
<link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('vendor/fonts/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script>try{var t=localStorage.getItem('cms-theme');if(t)document.documentElement.setAttribute('data-theme',t);}catch(e){}</script>
</head>
<body class="auth-body">
<div class="auth-layout">
  <aside class="auth-visual">
    <a href="<?= e(url('index.php')) ?>" class="brand brand-light">
      <span class="brand-mark"><?= icon('graduation-cap') ?></span>
      <span class="brand-text"><strong><?= e(app_name()) ?></strong><small>Learning Platform</small></span>
    </a>
    <div>
      <h2><?= e($visualTitle ?? 'Learn, teach and grow — all in one place.') ?></h2>
      <p><?= e($visualText ?? 'Courses, assignments, quizzes, certificates and analytics in a single, beautifully simple platform.') ?></p>
      <div class="auth-float mt-4">
        <div class="glass-card"><span class="gc-icon"><?= icon('book-open') ?></span><div><strong><?= $stats['courses'] ?> published courses</strong><small>Web, data, AI, cloud &amp; more</small></div></div>
        <div class="glass-card"><span class="gc-icon"><?= icon('users') ?></span><div><strong><?= $stats['students'] ?> active learners</strong><small>Learning streaks &amp; leaderboards</small></div></div>
        <div class="glass-card"><span class="gc-icon"><?= icon('award') ?></span><div><strong><?= $stats['certs'] ?> certificates issued</strong><small>Verifiable with a unique ID</small></div></div>
      </div>
    </div>
    <small style="opacity:.6">© <?= date('Y') ?> <?= e(app_name()) ?></small>
  </aside>
  <main class="auth-panel">
    <div class="auth-card">
      <div class="auth-top">
        <a href="<?= e(url('index.php')) ?>" class="btn btn-ghost btn-sm"><?= icon('arrow-left') ?>Back to site</a>
        <button class="icon-btn" data-theme-toggle aria-label="Toggle dark mode">
          <span class="theme-icon-light"><?= icon('moon') ?></span><span class="theme-icon-dark"><?= icon('sun') ?></span>
        </button>
      </div>
