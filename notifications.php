<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];

// Open a notification: mark as read and jump to its link
if ($openId = int_get('open')) {
    $n = fetch_one('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [$openId, $uid]);
    if ($n) {
        q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$openId]);
        redirect($n['link'] ?: 'notifications.php');
    }
    redirect('notifications.php');
}

if (is_post()) {
    verify_csrf();
    $action = post('action');
    if ($action === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]);
        flash('success', 'All notifications marked as read.');
    } elseif ($action === 'read') {
        q('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [int_post('id'), $uid]);
    } elseif ($action === 'delete') {
        q('DELETE FROM notifications WHERE id = ? AND user_id = ?', [int_post('id'), $uid]);
        flash('success', 'Notification deleted.');
    } elseif ($action === 'clear_read') {
        q('DELETE FROM notifications WHERE user_id = ? AND is_read = 1', [$uid]);
        flash('success', 'Read notifications cleared.');
    }
    back('notifications.php');
}

$filter = get('filter') === 'unread' ? 'unread' : 'all';
$where = 'user_id = ?' . ($filter === 'unread' ? ' AND is_read = 0' : '');
$total = (int) fetch_value("SELECT COUNT(*) FROM notifications WHERE $where", [$uid]);
$p = paginate($total, 15);
$items = fetch_all("SELECT * FROM notifications WHERE $where ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?", [$uid, $p['per'], $p['offset']]);
$unread = (int) fetch_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$uid]);
$icons = ['enrollment' => 'user-plus', 'assignment' => 'clipboard-list', 'quiz' => 'list-checks', 'certificate' => 'award', 'announcement' => 'megaphone',
          'discussion' => 'messages-square', 'course' => 'book-open', 'grade' => 'badge-check', 'system' => 'bell', 'review' => 'star', 'account' => 'user-round'];

$pageTitle = 'Notifications';
include __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div><h1>Notification Center</h1><p>You have <?= $unread ?> unread notification<?= $unread === 1 ? '' : 's' ?>.</p></div>
  <div class="page-actions">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-secondary" <?= $unread ? '' : 'disabled' ?>><?= icon('check-check') ?>Mark all as read</button></form>
    <form method="post" data-confirm="Delete all read notifications?" data-confirm-ok="Clear"><?= csrf_field() ?><input type="hidden" name="action" value="clear_read"><button class="btn btn-ghost"><?= icon('trash-2') ?>Clear read</button></form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <div class="pill-tabs">
      <a href="<?= e(query_url(['filter' => null, 'page' => null])) ?>" class="<?= $filter === 'all' ? 'active' : '' ?>">All</a>
      <a href="<?= e(query_url(['filter' => 'unread', 'page' => null])) ?>" class="<?= $filter === 'unread' ? 'active' : '' ?>">Unread (<?= $unread ?>)</a>
    </div>
  </div>
  <?php if (!$items): ?>
    <?= empty_state('bell-off', $filter === 'unread' ? 'No unread notifications' : 'No notifications yet', 'Updates about your courses, grades and announcements will show up here.') ?>
  <?php else: ?>
    <div>
      <?php foreach ($items as $n): ?>
        <div class="notif-item<?= $n['is_read'] ? '' : ' unread' ?>" style="cursor:default">
          <span class="notif-icon"><?= icon($icons[$n['type']] ?? 'bell') ?></span>
          <div class="notif-body">
            <strong><?= e($n['title']) ?></strong>
            <?php if ($n['message']): ?><p><?= e($n['message']) ?></p><?php endif; ?>
            <small><?= time_ago($n['created_at']) ?> · <?= fmt_datetime($n['created_at']) ?></small>
          </div>
          <div class="flex gap-1 items-center" style="margin-right:18px">
            <?php if ($n['link']): ?><a class="btn btn-soft btn-sm" href="<?= e(url('notifications.php?open=' . $n['id'])) ?>">Open</a><?php endif; ?>
            <?php if (!$n['is_read']): ?>
              <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><button class="btn btn-ghost btn-icon" title="Mark as read"><?= icon('check') ?></button></form>
            <?php endif; ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><button class="btn btn-ghost btn-icon" title="Delete"><?= icon('x') ?></button></form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?= pagination_links($p) ?>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
