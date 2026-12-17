<?php
/** Save the user's theme preference. POST theme=light|dark */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
if (!is_post()) json_response(['ok' => false, 'message' => 'Method not allowed.'], 405);
verify_csrf();
$theme = post('theme') === 'dark' ? 'dark' : 'light';
q('UPDATE users SET theme = ? WHERE id = ?', [$theme, $user['id']]);
json_response(['ok' => true, 'theme' => $theme]);
