<?php
/** Global search API (topbar autocomplete). GET ?q=term */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/search.php';
$user = require_login();

$term = mb_substr(get('q'), 0, 100);
if (mb_strlen($term) < 2) json_response(['ok' => true, 'results' => []]);
json_response(['ok' => true, 'results' => global_search($user, $term, 4)]);
