<?php
require_once __DIR__ . '/../includes/bootstrap.php';

if (!is_logged_in()) redirect('auth/login.php');

$token = $_POST['_csrf'] ?? $_GET['_csrf'] ?? '';
if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
    flash('error', 'Sign-out link expired. Please use the Sign out button again.');
    redirect(dashboard_url());
}

audit('logout', 'user', user_id(), 'User signed out');
logout_user();
flash('success', 'You have been signed out securely.');
redirect('auth/login.php');
