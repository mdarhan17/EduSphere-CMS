<?php
require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];
$canPost = in_array($user['role'], ['admin', 'instructor'], true);

/** May the current user modify this announcement? */
function can_edit_announcement(array $a, array $user): bool
{
    if ($user['role'] === 'admin') return true;
    if ($user['role'] !== 'instructor' || !$a['course_id']) return false;
    return (int) fetch_value('SELECT instructor_id FROM courses WHERE id = ?', [$a['course_id']]) === (int) $user['id'];
}

if (is_post()) {
    verify_csrf();
    if (!$canPost) abort(403);
    $action = post('action');

    if ($action === 'create') {
        $data = ['title' => post('title'), 'body' => post('body'), 'course_id' => post('course_id'), 'audience' => post('audience', 'all')];
        $errors = validate($data, ['title' => 'required|min:3|max:180', 'body' => 'required|min:5|max:5000', 'audience' => 'in:all,students,instructors']);
        $courseId = $data['course_id'] !== '' ? (int) $data['course_id'] : null;
        if ($courseId) {
            $course = get_course($courseId);
            if (!$course || !can_manage_course($course)) $errors['course_id'] = 'Invalid course selected.';
        } elseif ($user['role'] !== 'admin') {
            $errors['course_id'] = 'Please choose one of your courses.';
        }
        if ($errors) {
            flash('error', reset($errors));
            back('announcements.php');
        }
        $audience = $courseId ? 'students' : $data['audience'];
        q('INSERT INTO announcements (course_id, user_id, title, body, audience, is_pinned) VALUES (?,?,?,?,?,?)',
            [$courseId, $uid, $data['title'], $data['body'], $audience, post('is_pinned') ? 1 : 0]);
        $annId = last_id();
        if (post('notify', '1')) {
            if ($courseId) {
                $recipients = course_student_ids($courseId);
                $msg = $user['name'] . ' posted in ' . $course['title'];
                $link = 'announcements.php?course_id=' . $courseId;
            } else {
                $roles = ['all' => "'student','instructor'", 'students' => "'student'", 'instructors' => "'instructor'"][$audience];
                $recipients = array_column(fetch_all("SELECT id FROM users WHERE status = 'active' AND role IN ($roles) AND id <> ?", [$uid]), 'id');
                $msg = 'New platform announcement';
                $link = 'announcements.php';
            }
            notify_many($recipients, 'announcement', $data['title'], $msg, $link);
        }
        audit('announcement_created', 'announcement', $annId, $data['title']);
        flash('success', 'Announcement published' . (post('notify', '1') ? ' and recipients notified.' : '.'));
        redirect('announcements.php' . ($courseId ? '?course_id=' . $courseId : ''));
    }

    $ann = fetch_one('SELECT * FROM announcements WHERE id = ?', [int_post('id')]);
    if (!$ann) abort(404, 'Announcement not found.');
    if (!can_edit_announcement($ann, $user)) abort(403, 'You cannot modify this announcement.');

    if ($action === 'delete') {
        q('DELETE FROM announcements WHERE id = ?', [$ann['id']]);
        audit('announcement_deleted', 'announcement', $ann['id'], $ann['title']);
        flash('success', 'Announcement deleted.');
    } elseif ($action === 'pin') {
        q('UPDATE announcements SET is_pinned = 1 - is_pinned WHERE id = ?', [$ann['id']]);
        flash('success', $ann['is_pinned'] ? 'Announcement unpinned.' : 'Announcement pinned to the top.');
    }
    back('announcements.php');
}

[$scope, $params] = announcement_scope($user);
$where = $scope;
$courseFilter = int_get('course_id');
if ($courseFilter) { $where .= ' AND a.course_id = ?'; $params[] = $courseFilter; }
if (get('type') === 'global') $where .= ' AND a.course_id IS NULL';
$total = (int) fetch_value("SELECT COUNT(*) FROM announcements a WHERE $where", $params);
$p = paginate($total, 10);
$items = fetch_all(
    "SELECT a.*, u.name AS author, u.avatar AS author_avatar, u.role AS author_role, c.title AS course_title
     FROM announcements a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN courses c ON c.id = a.course_id
     WHERE $where ORDER BY a.is_pinned DESC, a.created_at DESC LIMIT ? OFFSET ?",
    array_merge($params, [$p['per'], $p['offset']])
);
[$cs, $cp] = course_scope($user);
$filterCourses = fetch_all("SELECT c.id, c.title FROM courses c WHERE $cs ORDER BY c.title", $cp);

$pageTitle = 'Announcements';
$activeNav = 'announcements';
include __DIR__ . '/includes/header.php';
?>
<div class="page-header">
  <div><h1>Announcements</h1><p>Platform news and course updates from your instructors.</p></div>
  <div class="page-actions">
    <form method="get" class="filters">
      <select class="form-select" name="course_id" data-autosubmit>
        <option value="">All announcements</option>
        <?php foreach ($filterCourses as $fc): ?><option value="<?= (int) $fc['id'] ?>" <?= $courseFilter === (int) $fc['id'] ? 'selected' : '' ?>><?= e($fc['title']) ?></option><?php endforeach; ?>
      </select>
    </form>
    <?php if ($canPost): ?><button class="btn btn-primary" data-modal-open="#annModal" data-reset><?= icon('megaphone') ?>New announcement</button><?php endif; ?>
  </div>
</div>

<?php if (!$items): ?>
  <div class="card"><?= empty_state('megaphone', 'No announcements yet', 'When instructors or administrators post updates, they will appear here.') ?></div>
<?php else: ?>
  <div class="grid" style="gap:16px">
    <?php foreach ($items as $a): ?>
      <article class="card card-hover">
        <div class="card-body">
          <div class="flex items-start gap-3">
            <?= avatar_html(['name' => $a['author'] ?? 'System', 'avatar' => $a['author_avatar']]) ?>
            <div class="flex-1">
              <div class="flex-between flex-wrap">
                <div class="flex items-center gap-2 flex-wrap">
                  <h3 class="mb-0"><?= e($a['title']) ?></h3>
                  <?php if ($a['is_pinned']): ?><span class="badge badge-warning no-dot"><?= icon('pin', 'icon-sm') ?> Pinned</span><?php endif; ?>
                </div>
                <?php if (can_edit_announcement($a, $user)): ?>
                  <div class="flex gap-1">
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pin"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-ghost btn-icon" title="<?= $a['is_pinned'] ? 'Unpin' : 'Pin' ?>"><?= icon($a['is_pinned'] ? 'pin-off' : 'pin') ?></button></form>
                    <form method="post" data-confirm="Delete this announcement?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete"><?= icon('trash-2') ?></button></form>
                  </div>
                <?php endif; ?>
              </div>
              <div class="thread-meta mb-2">
                <span><?= icon('user-round') ?><?= e($a['author'] ?? 'System') ?></span>
                <span><?= icon('clock') ?><?= time_ago($a['created_at']) ?></span>
                <?php if ($a['course_title']): ?>
                  <a href="<?= e(url('courses/view.php?id=' . $a['course_id'])) ?>" class="badge badge-primary no-dot"><?= icon('book-open', 'icon-sm') ?> <?= e($a['course_title']) ?></a>
                <?php else: ?>
                  <span class="badge badge-purple no-dot"><?= icon('globe', 'icon-sm') ?> Platform · <?= e(ucfirst($a['audience'])) ?></span>
                <?php endif; ?>
              </div>
              <div class="prose"><?= nl2p($a['body']) ?></div>
            </div>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
  <div class="card mt-3"><?= pagination_links($p) ?></div>
<?php endif; ?>

<?php if ($canPost): ?>
<div class="modal" id="annModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="modal-header"><h3><?= icon('megaphone') ?>New announcement</h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-group">
          <label class="form-label">Post to</label>
          <select class="form-select" name="course_id" id="annCourse" <?= $user['role'] === 'instructor' ? 'required' : '' ?>>
            <?php if ($user['role'] === 'admin'): ?><option value="">Entire platform (global)</option><?php else: ?><option value="">Select a course</option><?php endif; ?>
            <?= managed_course_options($courseFilter ?: null) ?>
          </select>
        </div>
        <?php if ($user['role'] === 'admin'): ?>
          <div class="form-group" id="annAudience">
            <label class="form-label">Audience (global only)</label>
            <select class="form-select" name="audience"><?= select_options(['all' => 'Everyone', 'students' => 'Students only', 'instructors' => 'Instructors only']) ?></select>
          </div>
        <?php endif; ?>
        <div class="form-group"><label class="form-label">Title<span class="req">*</span></label><input class="form-control" name="title" maxlength="180" required></div>
        <div class="form-group"><label class="form-label">Message<span class="req">*</span></label><textarea class="form-control" name="body" rows="6" required></textarea></div>
        <div class="flex gap-4 flex-wrap">
          <label class="switch"><input type="checkbox" name="is_pinned" value="1"><span class="track"></span>Pin to top</label>
          <input type="hidden" name="notify" value="0"><label class="switch"><input type="checkbox" name="notify" value="1" checked><span class="track"></span>Send notifications</label>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit"><?= icon('send') ?>Publish</button></div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
