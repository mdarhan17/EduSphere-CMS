<?php
/** Standalone error page (403 / 404 / 419 / 500 / 503). Expects $errorCode, $errorTitle, $errorMessage. */
$errorCode = $errorCode ?? 500;
?><!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($errorTitle ?? 'Error') ?> · <?= e(app_name()) ?></title>
<link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script>try{var t=localStorage.getItem('cms-theme');if(t)document.documentElement.setAttribute('data-theme',t);}catch(e){}</script>
</head>
<body class="error-body">
  <main class="error-wrap">
    <div class="error-card">
      <div class="error-code"><?= (int) $errorCode ?></div>
      <h1><?= e($errorTitle ?? 'Error') ?></h1>
      <p><?= e($errorMessage ?? '') ?></p>
      <div class="error-actions">
        <a class="btn btn-secondary" href="javascript:history.back()">Go back</a>
        <a class="btn btn-primary" href="<?= e(url(is_logged_in() ? dashboard_url() : 'index.php')) ?>"><?= is_logged_in() ? 'Go to dashboard' : 'Go to home' ?></a>
      </div>
    </div>
  </main>
</body>
</html>
