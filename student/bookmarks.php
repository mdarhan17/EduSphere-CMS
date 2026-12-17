<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
$uid = (int) $user['id'];

$wishlist = fetch_all(COURSE_SELECT . ' JOIN bookmarks b ON b.course_id = c.id AND b.user_id = ? AND b.lesson_id IS NULL ORDER BY b.created_at DESC', [$uid]);
$lessonMarks = fetch_all('SELECT b.id AS bid, b.created_at, l.id, l.title, l.type, l.duration_minutes, l.course_id, c.title AS course_title, m.title AS module
    FROM bookmarks b JOIN lessons l ON l.id = b.lesson_id JOIN courses c ON c.id = l.course_id JOIN course_modules m ON m.id = l.module_id
    WHERE b.user_id = ? ORDER BY b.created_at DESC', [$uid]);
$enrolled = array_column(fetch_all('SELECT course_id, progress FROM enrollments WHERE user_id = ?', [$uid]), 'progress', 'course_id');
$typeIcon = ['video' => 'circle-play', 'document' => 'file-text', 'text' => 'book-open-text'];

$pageTitle = 'Wishlist & Bookmarks';
$activeNav = 'bookmarks';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1>Wishlist &amp; Bookmarks</h1><p>Courses you saved for later and lessons you bookmarked for quick revision.</p></div></div>
<div class="tabs" data-tabs>
  <button class="active" data-tab="wishlist"><?= icon('heart') ?>Course wishlist <span class="count"><?= count($wishlist) ?></span></button>
  <button data-tab="lessons"><?= icon('bookmark') ?>Bookmarked lessons <span class="count"><?= count($lessonMarks) ?></span></button>
</div>
<div>
  <div data-tab-panel="wishlist" class="active">
    <?php if (!$wishlist): ?>
      <div class="card"><?= empty_state('heart', 'Your wishlist is empty', 'Tap the heart on any course card to save it here.', '<a class="btn btn-primary" href="' . e(url('courses/index.php')) . '">Browse courses</a>') ?></div>
    <?php else: ?>
      <div class="grid grid-courses">
        <?php foreach ($wishlist as $c): ?>
          <div style="position:relative"><?= str_replace('data-bookmark ', 'data-bookmark data-remove-on-unbookmark ', course_card_html($c, ['bookmarked' => true, 'progress' => $enrolled[$c['id']] ?? null])) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div data-tab-panel="lessons">
    <?php if (!$lessonMarks): ?>
      <div class="card"><?= empty_state('bookmark', 'No bookmarked lessons', 'Use the Bookmark button inside a lesson to save it for revision.') ?></div>
    <?php else: ?>
      <div class="card"><div class="list">
        <?php foreach ($lessonMarks as $l): ?>
          <div class="list-item">
            <span class="li-icon tone-blue"><?= icon($typeIcon[$l['type']]) ?></span>
            <a class="li-body" href="<?= e(url('lessons/learn.php?course_id=' . $l['course_id'] . '&lesson_id=' . $l['id'])) ?>" style="color:inherit"><strong><?= e($l['title']) ?></strong><small><?= e($l['course_title']) ?> · <?= e($l['module']) ?> · <?= (int) $l['duration_minutes'] ?> min · saved <?= time_ago($l['created_at']) ?></small></a>
            <a class="btn btn-soft btn-sm" href="<?= e(url('lessons/learn.php?course_id=' . $l['course_id'] . '&lesson_id=' . $l['id'])) ?>"><?= icon('play') ?>Open</a>
            <button class="btn btn-ghost btn-icon is-active" title="Remove bookmark" data-bookmark data-lesson="<?= (int) $l['id'] ?>" data-remove-on-unbookmark=".list-item"><?= icon('x') ?></button>
          </div>
        <?php endforeach; ?>
      </div></div>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
