<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$cid = int_get('course_id') ?: int_post('course_id');
[$course, $enrollment, $mode] = require_course_access($cid);
$user = current_user();

if (is_post()) {
    verify_csrf();
    $title = post('title');
    $body = post('body');
    $errors = validate(['title' => $title, 'body' => $body], ['title' => 'required|min:5|max:180', 'body' => 'required|min:10|max:5000'], ['body' => 'Message']);
    if ($errors) { flash('error', reset($errors)); redirect('courses/discussion.php?course_id=' . $cid); }
    q('INSERT INTO discussions (course_id, user_id, title, body) VALUES (?,?,?,?)', [$cid, $user['id'], $title, $body]);
    $tid = last_id();
    if ((int) $course['instructor_id'] !== (int) $user['id']) {
        notify((int) $course['instructor_id'], 'discussion', 'New discussion thread', $user['name'] . ' asked: ' . str_limit($title, 80), 'courses/thread.php?id=' . $tid);
    } else {
        notify_many(course_student_ids($cid), 'discussion', 'Instructor started a discussion', str_limit($title, 100), 'courses/thread.php?id=' . $tid);
    }
    if ($user['role'] === 'student') log_activity((int) $user['id'], 'discussion', $cid, $tid, 'Started a discussion');
    flash('success', 'Your thread has been posted.');
    redirect('courses/thread.php?id=' . $tid);
}

$filter = get('filter');
$q = get('q');
$where = 'd.course_id = ? AND d.parent_id IS NULL';
$params = [$cid];
if ($filter === 'unresolved') $where .= ' AND d.is_resolved = 0';
if ($filter === 'mine') { $where .= ' AND d.user_id = ?'; $params[] = (int) $user['id']; }
if ($q !== '') { $where .= ' AND (d.title LIKE ? OR d.body LIKE ?)'; $like = '%' . addcslashes($q, '%_\\') . '%'; array_push($params, $like, $like); }
$total = (int) fetch_value("SELECT COUNT(*) FROM discussions d WHERE $where", $params);
$p = paginate($total, 12);
$threads = fetch_all("SELECT d.*, u.name, u.avatar, u.role,
    (SELECT COUNT(*) FROM discussions r WHERE r.parent_id = d.id) AS reply_count,
    (SELECT MAX(r.created_at) FROM discussions r WHERE r.parent_id = d.id) AS last_reply
    FROM discussions d JOIN users u ON u.id = d.user_id WHERE $where ORDER BY d.is_pinned DESC, COALESCE((SELECT MAX(r.created_at) FROM discussions r WHERE r.parent_id = d.id), d.created_at) DESC LIMIT ? OFFSET ?",
    array_merge($params, [$p['per'], $p['offset']]));

$pageTitle = 'Discussion · ' . $course['title'];
$activeNav = 'discussions';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('courses/discussions.php')) ?>">Discussions</a><?= icon('chevron-right') ?><a href="<?= e(url('courses/view.php?id=' . $cid)) ?>"><?= e($course['title']) ?></a></div>
<div class="page-header">
  <div><h1>Discussion board</h1><p><?= e($course['title']) ?> · <?= $total ?> thread<?= $total === 1 ? '' : 's' ?></p></div>
  <div class="page-actions"><button class="btn btn-primary" data-modal-open="#threadModal" data-reset><?= icon('message-square-plus') ?>New thread</button></div>
</div>
<div class="card">
  <div class="card-header">
    <div class="pill-tabs">
      <?php foreach (['' => 'All threads', 'unresolved' => 'Unresolved', 'mine' => 'My threads'] as $k => $v): ?><a href="<?= e(query_url(['filter' => $k, 'page' => null])) ?>" class="<?= $filter === $k ? 'active' : '' ?>"><?= $v ?></a><?php endforeach; ?>
    </div>
    <form class="filters" method="get"><input type="hidden" name="course_id" value="<?= $cid ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>">
      <div class="input-icon"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search threads…"></div></form>
  </div>
  <?php if (!$threads): ?>
    <?= empty_state('messages-square', 'No threads here yet', 'Ask a question or start a conversation with your classmates.', '<button class="btn btn-primary" data-modal-open="#threadModal">Start a thread</button>') ?>
  <?php endif; ?>
  <?php foreach ($threads as $t): ?>
    <div class="thread">
      <?= avatar_html($t) ?>
      <div class="thread-body">
        <a class="thread-title" href="<?= e(url('courses/thread.php?id=' . $t['id'])) ?>"><?= $t['is_pinned'] ? icon('pin', 'text-warning icon-sm') : '' ?><?= e($t['title']) ?></a>
        <?php if ($t['is_resolved']): ?> <span class="badge badge-success">Resolved</span><?php endif; ?>
        <p class="small text-muted mb-0 mt-1"><?= e(str_limit($t['body'], 160)) ?></p>
        <div class="thread-meta">
          <span><?= icon('user-round') ?><?= e($t['name']) ?><?= $t['role'] !== 'student' ? ' · ' . ucfirst($t['role']) : '' ?></span>
          <span><?= icon('clock') ?><?= time_ago($t['created_at']) ?></span>
          <span><?= icon('message-circle') ?><?= (int) $t['reply_count'] ?> repl<?= $t['reply_count'] == 1 ? 'y' : 'ies' ?></span>
          <?php if ($t['last_reply']): ?><span><?= icon('corner-down-right') ?>Last reply <?= time_ago($t['last_reply']) ?></span><?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  <?= pagination_links($p) ?>
</div>

<div class="modal" id="threadModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>">
      <div class="modal-header"><h3><?= icon('message-square-plus') ?>Start a new thread</h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Title<span class="req">*</span></label><input class="form-control" name="title" required minlength="5" maxlength="180" placeholder="Summarise your question"></div>
        <div class="form-group mb-0"><label class="form-label">Details<span class="req">*</span></label><textarea class="form-control" name="body" rows="6" required minlength="10" placeholder="Describe your question or idea. Include what you tried and any error messages."></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit"><?= icon('send') ?>Post thread</button></div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
