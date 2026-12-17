<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/search.php';
$user = require_login();

$term = mb_substr(get('q'), 0, 100);
$results = mb_strlen($term) >= 2 ? global_search($user, $term, 25) : null;
$groups = ['courses' => ['Courses', 'book-open'], 'lessons' => ['Lessons', 'play-circle'], 'users' => ['People', 'user-round'],
           'announcements' => ['Announcements', 'megaphone'], 'assignments' => ['Assignments', 'clipboard-list']];
$total = $results ? array_sum(array_map('count', $results)) : 0;

$pageTitle = 'Search';
include __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div>
    <h1>Search</h1>
    <p><?= $results === null ? 'Type at least 2 characters to search across the platform.' : $total . ' result' . ($total === 1 ? '' : 's') . ' for “' . e($term) . '”' ?></p>
  </div>
</div>
<form method="get" class="card mb-section"><div class="card-body flex gap-2">
  <div class="input-icon flex-1"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($term) ?>" placeholder="Search courses, lessons, people, announcements…" autofocus></div>
  <button class="btn btn-primary">Search</button>
</div></form>

<?php if ($results !== null): ?>
  <?php if (!$total): ?>
    <div class="card"><?= empty_state('search-x', 'No matches found', 'Try a different keyword or browse the course catalog.', '<a class="btn btn-primary" href="' . e(url('courses/index.php')) . '">Browse courses</a>') ?></div>
  <?php endif; ?>
  <div class="grid grid-2">
    <?php foreach ($groups as $key => [$label, $ic]): if (empty($results[$key])) continue; ?>
      <div class="card">
        <div class="card-header"><h3><?= icon($ic) ?><?= e($label) ?></h3><span class="badge badge-neutral no-dot"><?= count($results[$key]) ?></span></div>
        <div class="list">
          <?php foreach ($results[$key] as $r): ?>
            <a class="list-item" href="<?= e(url($r['url'])) ?>"><span class="li-icon tone-blue"><?= icon($ic) ?></span><span class="li-body"><strong><?= e($r['title']) ?></strong><small><?= e($r['sub']) ?></small></span><?= icon('chevron-right', 'text-soft') ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
