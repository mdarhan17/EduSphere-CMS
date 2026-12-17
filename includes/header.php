<?php
/**
 * App shell header (authenticated pages).
 * Page variables: $pageTitle, $activeNav, $useCharts, $bodyClass, $pageScripts
 */
$__u = current_user();
$activeNav = $activeNav ?? '';
$pageTitle = $pageTitle ?? 'Dashboard';
?><!doctype html>
<html lang="en" data-theme="<?= e($__u['theme'] ?? 'light') ?>" data-theme-source="<?= $__u ? 'user' : 'guest' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-url" content="<?= e(base_url()) ?>">
<title><?= e($pageTitle) ?> · <?= e(app_name()) ?></title>
<link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('vendor/fonts/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<script>
(function(){try{var r=document.documentElement;if(r.getAttribute('data-theme-source')==='guest'){var t=localStorage.getItem('cms-theme');if(t)r.setAttribute('data-theme',t);}else{localStorage.setItem('cms-theme',r.getAttribute('data-theme'));}}catch(e){}})();
</script>
</head>
<body class="app-body <?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#content">Skip to content</a>
<div class="app">
  <?php include __DIR__ . '/sidebar.php'; ?>
  <div class="sidebar-overlay" data-sidebar-close></div>
  <div class="main">
    <?php include __DIR__ . '/navbar.php'; ?>
    <main class="content" id="content">
