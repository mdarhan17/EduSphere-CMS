<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
[$scope, $params] = course_scope($user);

$boards = fetch_all("SELECT c.id, c.title, c.category_id, c.thumbnail, cat.icon AS category_icon,
    (SELECT COUNT(*) FROM discussions d WHERE d.course_id = c.id AND d.parent_id IS NULL) AS threads,
    (SELECT COUNT(*) FROM discussions d WHERE d.course_id = c.id AND d.parent_id IS NOT NULL) AS replies,
    (SELECT MAX(d.created_at) FROM discussions d WHERE d.course_id = c.id) AS last_post
    FROM courses c LEFT JOIN categories cat ON cat.id = c.category_id WHERE $scope ORDER BY last_post IS NULL, last_post DESC, c.title", $params);
$recent = fetch_all("SELECT d.*, u.name, u.avatar, u.role, c.title AS course_title,
    (SELECT COUNT(*) FROM discussions r WHERE r.parent_id = d.id) AS reply_count
    FROM discussions d JOIN users u ON u.id = d.user_id JOIN courses c ON c.id = d.course_id
    WHERE d.parent_id IS NULL AND $scope ORDER BY d.created_at DESC LIMIT 10", $params);

$pageTitle = 'Discussions';
$activeNav = 'discussions';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1>Discussions</h1><p>Ask questions, share ideas and learn together in course discussion boards.</p></div></div>
<?php if (!$boards): ?>
  <div class="card"><?= empty_state('messages-square', 'No discussion boards yet', has_role('student') ? 'Enroll in a course to join its discussion board.' : 'Boards appear for each of your courses.', has_role('student') ? '<a class="btn btn-primary" href="' . e(url('courses/index.php')) . '">Browse courses</a>' : '') ?></div>
<?php else: ?>
<div class="grid grid-main-side">
  <div class="card">
    <div class="card-header"><h3><?= icon('clock') ?>Recent threads</h3></div>
    <?php if (!$recent): ?><?= empty_state('message-circle', 'No threads yet', 'Start the first conversation in one of your course boards.') ?><?php endif; ?>
    <?php foreach ($recent as $t): ?>
      <div class="thread">
        <?= avatar_html($t) ?>
        <div class="thread-body">
          <a class="thread-title" href="<?= e(url('courses/thread.php?id=' . $t['id'])) ?>"><?= $t['is_pinned'] ? icon('pin', 'text-warning icon-sm') : '' ?><?= e($t['title']) ?></a>
          <?php if ($t['is_resolved']): ?> <span class="badge badge-success">Resolved</span><?php endif; ?>
          <p class="small text-muted mb-0 mt-1"><?= e(str_limit($t['body'], 140)) ?></p>
          <div class="thread-meta"><span><?= icon('book-open') ?><?= e(str_limit($t['course_title'], 40)) ?></span><span><?= icon('user-round') ?><?= e($t['name']) ?><?= $t['role'] === 'instructor' ? ' (Instructor)' : '' ?></span><span><?= icon('message-circle') ?><?= (int) $t['reply_count'] ?> replies</span><span><?= icon('clock') ?><?= time_ago($t['created_at']) ?></span></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('layout-list') ?>Course boards</h3></div>
    <div class="list">
      <?php foreach ($boards as $b): ?>
        <a class="list-item" href="<?= e(url('courses/discussion.php?course_id=' . $b['id'])) ?>">
          <span class="li-icon tone-blue"><?= icon($b['category_icon'] ?: 'messages-square') ?></span>
          <span class="li-body"><strong><?= e($b['title']) ?></strong><small><?= (int) $b['threads'] ?> threads · <?= (int) $b['replies'] ?> replies<?= $b['last_post'] ? ' · ' . time_ago($b['last_post']) : '' ?></small></span>
          <?= icon('chevron-right', 'text-soft') ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
