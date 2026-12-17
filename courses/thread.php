<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$id = int_get('id') ?: int_post('thread_id');
$thread = fetch_one('SELECT d.*, u.name, u.avatar, u.role FROM discussions d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND d.parent_id IS NULL', [$id]) ?? abort(404, 'Thread not found.');
[$course, $enrollment, $mode] = require_course_access((int) $thread['course_id']);
$isManager = $mode === 'manage';

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $back = 'courses/thread.php?id=' . $id;
    if ($action === 'reply') {
        $body = post('body');
        if (mb_strlen($body) < 2 || mb_strlen($body) > 5000) { flash('error', 'Reply must be between 2 and 5000 characters.'); redirect($back); }
        q('INSERT INTO discussions (course_id, user_id, parent_id, body) VALUES (?,?,?,?)', [$thread['course_id'], $user['id'], $id, $body]);
        $rid = last_id();
        $recipients = array_column(fetch_all('SELECT DISTINCT user_id FROM discussions WHERE (id = ? OR parent_id = ?) AND user_id <> ?', [$id, $id, $user['id']]), 'user_id');
        notify_many($recipients, 'discussion', 'New reply: ' . str_limit($thread['title'], 60), $user['name'] . ' replied in the discussion.', $back . '#reply-' . $rid);
        if ($user['role'] === 'student') log_activity((int) $user['id'], 'discussion', (int) $thread['course_id'], $rid, 'Replied to a discussion');
        flash('success', 'Reply posted.');
        redirect($back . '#reply-' . $rid);
    }
    if ($action === 'resolve' && ($isManager || (int) $thread['user_id'] === (int) $user['id'])) {
        q('UPDATE discussions SET is_resolved = 1 - is_resolved WHERE id = ?', [$id]);
        flash('success', $thread['is_resolved'] ? 'Thread reopened.' : 'Thread marked as resolved.');
        redirect($back);
    }
    if ($action === 'pin' && $isManager) {
        q('UPDATE discussions SET is_pinned = 1 - is_pinned WHERE id = ?', [$id]);
        flash('success', $thread['is_pinned'] ? 'Thread unpinned.' : 'Thread pinned.');
        redirect($back);
    }
    if ($action === 'delete') {
        $post = fetch_one('SELECT * FROM discussions WHERE id = ? AND (id = ? OR parent_id = ?)', [int_post('post_id'), $id, $id]) ?? abort(404);
        if (!$isManager && (int) $post['user_id'] !== (int) $user['id']) abort(403, 'You can only delete your own posts.');
        q('DELETE FROM discussions WHERE id = ?', [$post['id']]);
        audit('discussion_deleted', 'discussion', $post['id'], str_limit($post['body'], 80));
        flash('success', $post['parent_id'] ? 'Reply deleted.' : 'Thread deleted.');
        redirect($post['parent_id'] ? $back : 'courses/discussion.php?course_id=' . $thread['course_id']);
    }
    abort(403);
}

$replies = fetch_all('SELECT d.*, u.name, u.avatar, u.role FROM discussions d JOIN users u ON u.id = d.user_id WHERE d.parent_id = ? ORDER BY d.created_at ASC', [$id]);
$roleBadge = function (array $p) use ($course) {
    if ((int) $p['user_id'] === (int) $course['instructor_id']) return '<span class="badge badge-primary no-dot">Instructor</span>';
    if ($p['role'] === 'admin') return '<span class="badge badge-purple no-dot">Admin</span>';
    return '';
};

$pageTitle = $thread['title'];
$activeNav = 'discussions';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('courses/discussions.php')) ?>">Discussions</a><?= icon('chevron-right') ?><a href="<?= e(url('courses/discussion.php?course_id=' . $thread['course_id'])) ?>"><?= e($course['title']) ?></a></div>
<div class="grid grid-main-side">
  <div>
    <div class="card mb-section">
      <div class="card-body">
        <div class="flex-between flex-wrap mb-2">
          <div class="flex items-center gap-2 flex-wrap">
            <h2 class="mb-0"><?= e($thread['title']) ?></h2>
            <?php if ($thread['is_pinned']): ?><span class="badge badge-warning no-dot"><?= icon('pin', 'icon-sm') ?> Pinned</span><?php endif; ?>
            <?= $thread['is_resolved'] ? '<span class="badge badge-success">Resolved</span>' : '<span class="badge badge-info">Open</span>' ?>
          </div>
          <div class="flex gap-1">
            <?php if ($isManager || (int) $thread['user_id'] === (int) $user['id']): ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="thread_id" value="<?= $id ?>"><input type="hidden" name="action" value="resolve"><button class="btn btn-secondary btn-sm"><?= icon($thread['is_resolved'] ? 'rotate-ccw' : 'circle-check') ?><?= $thread['is_resolved'] ? 'Reopen' : 'Mark resolved' ?></button></form>
            <?php endif; ?>
            <?php if ($isManager): ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="thread_id" value="<?= $id ?>"><input type="hidden" name="action" value="pin"><button class="btn btn-ghost btn-icon" title="Pin"><?= icon($thread['is_pinned'] ? 'pin-off' : 'pin') ?></button></form>
            <?php endif; ?>
            <?php if ($isManager || (int) $thread['user_id'] === (int) $user['id']): ?>
              <form method="post" data-confirm="Delete this thread and all replies?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="thread_id" value="<?= $id ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="post_id" value="<?= $id ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete thread"><?= icon('trash-2') ?></button></form>
            <?php endif; ?>
          </div>
        </div>
        <div class="flex items-center gap-2 mb-3"><?= avatar_html($thread, 'sm') ?><strong class="small"><?= e($thread['name']) ?></strong><?= $roleBadge($thread) ?><span class="small text-soft">· <?= time_ago($thread['created_at']) ?></span></div>
        <div class="prose"><?= nl2p($thread['body']) ?></div>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h3><?= icon('messages-square') ?><?= count($replies) ?> repl<?= count($replies) === 1 ? 'y' : 'ies' ?></h3></div>
      <div class="card-body" style="padding-top:4px;padding-bottom:4px">
        <?php if (!$replies): ?><?= empty_state('message-circle', 'No replies yet', 'Be the first to help out.') ?><?php endif; ?>
        <?php foreach ($replies as $r): ?>
          <div class="reply <?= (int) $r['user_id'] === (int) $course['instructor_id'] ? 'is-instructor' : '' ?>" id="reply-<?= (int) $r['id'] ?>">
            <?= avatar_html($r, 'sm') ?>
            <div class="reply-bubble">
              <div class="flex-between"><div class="flex items-center gap-2"><strong class="small"><?= e($r['name']) ?></strong><?= $roleBadge($r) ?><span class="xsmall text-soft"><?= time_ago($r['created_at']) ?></span></div>
                <?php if ($isManager || (int) $r['user_id'] === (int) $user['id']): ?>
                  <form method="post" data-confirm="Delete this reply?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="thread_id" value="<?= $id ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="post_id" value="<?= (int) $r['id'] ?>"><button class="btn btn-ghost btn-icon" title="Delete" style="width:28px;height:28px"><?= icon('x') ?></button></form>
                <?php endif; ?>
              </div>
              <p><?= e($r['body']) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <form method="post" class="card-footer">
        <?= csrf_field() ?><input type="hidden" name="thread_id" value="<?= $id ?>"><input type="hidden" name="action" value="reply">
        <div class="flex gap-2 items-start">
          <?= avatar_html($user, 'sm') ?>
          <textarea class="form-control" name="body" rows="3" required placeholder="Write a helpful reply…" style="min-height:80px"></textarea>
        </div>
        <div class="form-actions"><button class="btn btn-primary"><?= icon('send') ?>Post reply</button></div>
      </form>
    </div>
  </div>
  <div>
    <div class="card">
      <?= course_cover_html($course) ?>
      <div class="card-body">
        <h4><?= e($course['title']) ?></h4>
        <p class="small text-muted"><?= e($course['instructor_name']) ?></p>
        <div class="flex gap-2 flex-wrap">
          <a class="btn btn-secondary btn-sm" href="<?= e(url('courses/discussion.php?course_id=' . $course['id'])) ?>"><?= icon('arrow-left') ?>All threads</a>
          <a class="btn btn-secondary btn-sm" href="<?= e(url('courses/view.php?id=' . $course['id'])) ?>"><?= icon('book-open') ?>Course</a>
        </div>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><h3><?= icon('lightbulb') ?>Etiquette</h3></div>
      <div class="card-body small text-muted">
        <ul style="padding-left:18px;margin:0">
          <li>Search before posting a new question.</li>
          <li>Be specific and include what you tried.</li>
          <li>Mark the thread resolved when you get an answer.</li>
          <li>Be kind and respectful to everyone.</li>
        </ul>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
