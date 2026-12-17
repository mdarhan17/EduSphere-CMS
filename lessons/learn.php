<?php
/** Learning player: video / document / text lessons with progress tracking and sequential unlocking. */
require_once __DIR__ . '/../includes/bootstrap.php';
$cid = int_get('course_id');
[$course, $enrollment, $mode] = require_course_access($cid);
$user = current_user();
$uid = (int) $user['id'];
$learning = $mode === 'learn';

if ($learning) recalc_progress($uid, $cid);
$enrollment = $learning ? get_enrollment($uid, $cid) : null;
$lessons = $learning ? lessons_with_state($course, $uid) : array_map(fn($l) => $l + ['completed' => false, 'locked' => false], course_lessons($cid));
if (!$lessons) {
    flash('info', 'This course has no lessons yet.');
    redirect($mode === 'manage' ? 'lessons/manage.php?course_id=' . $cid : 'courses/view.php?id=' . $cid);
}

// choose lesson: explicit > resume (last viewed) > first incomplete > first
$lessonId = int_get('lesson_id');
$idx = null;
foreach ($lessons as $i => $l) if ((int) $l['id'] === $lessonId) $idx = $i;
if ($idx === null && $learning && $enrollment['last_lesson_id']) foreach ($lessons as $i => $l) if ((int) $l['id'] === (int) $enrollment['last_lesson_id']) $idx = $i;
if ($idx === null) foreach ($lessons as $i => $l) if (!$l['completed'] && !$l['locked']) { $idx = $i; break; }
$idx = $idx ?? 0;
$lesson = $lessons[$idx];
$prev = $lessons[$idx - 1] ?? null;
$next = $lessons[$idx + 1] ?? null;
$locked = $lesson['locked'];

if ($learning && !$locked) {
    q("INSERT INTO lesson_progress (user_id, lesson_id, course_id, status, last_viewed_at) VALUES (?,?,?, 'started', NOW())
       ON DUPLICATE KEY UPDATE last_viewed_at = NOW()", [$uid, $lesson['id'], $cid]);
    q('UPDATE enrollments SET last_lesson_id = ? WHERE id = ?', [$lesson['id'], $enrollment['id']]);
}
$modules = group_by_module($lessons, $cid);
$done = count(array_filter($lessons, fn($l) => $l['completed']));
$progress = $learning ? (int) $enrollment['progress'] : 0;
$certificate = $learning ? fetch_value("SELECT certificate_code FROM certificates WHERE user_id = ? AND course_id = ? AND status = 'valid'", [$uid, $cid]) : null;
$isBookmarked = $learning && fetch_value('SELECT 1 FROM bookmarks WHERE user_id = ? AND lesson_id = ?', [$uid, $lesson['id']]);
$quizzes = fetch_all("SELECT qz.id, qz.title, (SELECT MAX(a.percentage) FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.user_id = ? AND a.status = 'submitted') AS best,
    (SELECT MAX(a.passed) FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.user_id = ?) AS passed FROM quizzes qz WHERE qz.course_id = ? AND qz.status = 'published' ORDER BY qz.id", [$uid, $uid, $cid]);
$assignments = fetch_all('SELECT a.id, a.title, a.due_date, s.status AS sub_status FROM assignments a LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.user_id = ? WHERE a.course_id = ? ORDER BY a.due_date', [$uid, $cid]);
$embed = video_embed_url($lesson['video_url']);
$typeIcon = ['video' => 'circle-play', 'document' => 'file-text', 'text' => 'book-open-text'];
$ext = strtolower(pathinfo((string) $lesson['file_path'], PATHINFO_EXTENSION));
$firstOpen = null;
foreach ($lessons as $l) if (!$l['completed'] && !$l['locked']) { $firstOpen = $l; break; }

$pageTitle = $lesson['title'];
$activeNav = $learning ? 'my_courses' : 'courses';
$bodyClass = 'player-body';
$pageScripts = ['learn.js'];
include __DIR__ . '/../includes/header.php';
?>
<div class="player" data-course="<?= $cid ?>">
  <div class="player-main">
    <div class="breadcrumb">
      <a href="<?= e(url($learning ? 'student/my_courses.php' : 'lessons/manage.php?course_id=' . $cid)) ?>"><?= $learning ? 'My Courses' : 'Curriculum' ?></a><?= icon('chevron-right') ?>
      <a href="<?= e(url('courses/view.php?id=' . $cid)) ?>"><?= e($course['title']) ?></a><?= icon('chevron-right') ?><span><?= e($lesson['module_title']) ?></span>
    </div>
    <?php if (!$learning): ?>
      <div class="alert alert-info"><?= icon('eye') ?><div><strong>Preview mode.</strong> You are viewing this course as its <?= has_role('admin') ? 'administrator' : 'instructor' ?>; progress is not tracked.</div></div>
    <?php endif; ?>
    <?php if ($learning && $enrollment['status'] === 'completed'): ?>
      <div class="complete-banner">
        <span class="stat-icon tone-green"><?= icon('trophy') ?></span>
        <div class="flex-1"><strong>You've completed this course!</strong><div class="small text-muted">Great work. Revisit any lesson at any time.</div></div>
        <?php if ($certificate): ?><a class="btn btn-success" href="<?= e(url('certificates/view.php?code=' . $certificate)) ?>"><?= icon('award') ?>View certificate</a><?php endif; ?>
        <a class="btn btn-secondary" href="<?= e(url('courses/view.php?id=' . $cid . '#reviews')) ?>"><?= icon('star') ?>Rate course</a>
      </div>
    <?php endif; ?>

    <?php if ($locked): ?>
      <div class="locked-stage">
        <div class="empty-state">
          <div class="empty-icon"><?= icon('lock') ?></div>
          <h4>This lesson is locked</h4>
          <p>Lessons in this course unlock in order. Complete the previous lessons to continue.</p>
          <?php if ($firstOpen): ?><a class="btn btn-primary" href="<?= e(url('lessons/learn.php?course_id=' . $cid . '&lesson_id=' . $firstOpen['id'])) ?>"><?= icon('circle-play') ?>Go to “<?= e(str_limit($firstOpen['title'], 40)) ?>”</a><?php endif; ?>
        </div>
      </div>
    <?php elseif ($lesson['type'] === 'video'): ?>
      <div class="player-stage">
        <?php if ($lesson['file_path']): ?>
          <video controls preload="metadata" playsinline controlslist="nodownload" src="<?= e(url('lessons/stream.php?id=' . $lesson['id'])) ?>"></video>
        <?php elseif ($embed): ?>
          <iframe src="<?= e($embed) ?>" title="<?= e($lesson['title']) ?>" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
        <?php elseif ($lesson['video_url']): ?>
          <video controls preload="metadata" playsinline src="<?= e($lesson['video_url']) ?>"></video>
        <?php endif; ?>
      </div>
    <?php elseif ($lesson['type'] === 'document'): ?>
      <?php if ($ext === 'pdf'): ?>
        <div class="doc-stage"><iframe src="<?= e(url('download.php?type=lesson&inline=1&id=' . $lesson['id'])) ?>" title="<?= e($lesson['title']) ?>"></iframe></div>
      <?php else: ?>
        <div class="doc-card">
          <span class="stat-icon tone-purple"><?= icon(file_icon($ext)) ?></span>
          <div class="flex-1"><strong><?= e($lesson['file_name']) ?></strong><div class="small text-muted"><?= strtoupper(e($ext)) ?> document · download to view</div></div>
          <a class="btn btn-primary" href="<?= e(url('download.php?type=lesson&id=' . $lesson['id'])) ?>"><?= icon('download') ?>Download</a>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <div class="lesson-toolbar">
      <div>
        <div class="small text-soft fw-600 mb-1"><?= icon($typeIcon[$lesson['type']], 'icon-sm') ?> Lesson <?= $idx + 1 ?> of <?= count($lessons) ?> · <?= (int) $lesson['duration_minutes'] ?> min</div>
        <h1><?= e($lesson['title']) ?></h1>
      </div>
      <?php if (!$locked): ?>
      <div class="flex gap-2 flex-wrap">
        <?php if ($lesson['type'] === 'document' && $lesson['file_path']): ?><a class="btn btn-secondary" href="<?= e(url('download.php?type=lesson&id=' . $lesson['id'])) ?>"><?= icon('download') ?>Download</a><?php endif; ?>
        <?php if ($learning): ?>
          <button type="button" class="btn btn-secondary bookmark-inline<?= $isBookmarked ? ' is-active' : '' ?>" data-bookmark data-lesson="<?= (int) $lesson['id'] ?>" data-on="Bookmarked" data-off="Bookmark"><?= icon('bookmark') ?><span data-bookmark-label><?= $isBookmarked ? 'Bookmarked' : 'Bookmark' ?></span></button>
          <?php if ($lesson['completed']): ?>
            <button type="button" class="btn btn-success-soft" disabled><?= icon('circle-check') ?>Completed</button>
          <?php else: ?>
            <button type="button" class="btn btn-success" data-complete-lesson="<?= (int) $lesson['id'] ?>"><?= icon('check') ?>Mark as complete</button>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <?php if (!$locked && trim(strip_tags((string) $lesson['content'])) !== ''): ?>
      <div class="card"><div class="card-body prose"><?= sanitize_html($lesson['content']) ?></div></div>
    <?php endif; ?>

    <div class="lesson-nav">
      <?php if ($prev): ?><a class="btn btn-secondary" href="<?= e(url('lessons/learn.php?course_id=' . $cid . '&lesson_id=' . $prev['id'])) ?>"><?= icon('arrow-left') ?>Previous: <?= e(str_limit($prev['title'], 30)) ?></a><?php else: ?><span></span><?php endif; ?>
      <?php if ($next): ?>
        <a class="btn btn-primary<?= $next['locked'] && !$lesson['completed'] ? ' disabled' : '' ?>" data-next-lesson href="<?= e(url('lessons/learn.php?course_id=' . $cid . '&lesson_id=' . $next['id'])) ?>">Next: <?= e(str_limit($next['title'], 30)) ?><?= icon('arrow-right') ?></a>
      <?php elseif ($learning): ?>
        <a class="btn btn-primary" href="<?= e(url('courses/view.php?id=' . $cid)) ?>"><?= icon('flag') ?>Finish &amp; return to course</a>
      <?php endif; ?>
    </div>
  </div>

  <aside class="player-side">
    <div class="player-side-head">
      <h4><?= e($course['title']) ?></h4>
      <?php if ($learning): ?>
        <div class="flex-between small fw-600 mb-1"><span data-progress-label><?= $progress ?>% complete</span><span class="text-soft"><span data-done-count><?= $done ?></span>/<?= count($lessons) ?> lessons</span></div>
        <div class="progress" data-progress-bar><span style="width:<?= $progress ?>%"></span></div>
      <?php else: ?>
        <span class="badge badge-info">Instructor preview</span>
      <?php endif; ?>
    </div>
    <?php foreach ($modules as $mi => $m): $open = in_array((int) $lesson['id'], array_map('intval', array_column($m['lessons'], 'id')), true); ?>
      <div class="accordion-item <?= $open ? 'open' : '' ?>">
        <button type="button" class="accordion-head" data-accordion-toggle>
          <span><strong><?= $mi + 1 ?>. <?= e($m['title']) ?></strong><br><small><?= count(array_filter($m['lessons'], fn($l) => $l['completed'])) ?>/<?= count($m['lessons']) ?> completed</small></span>
          <?= icon('chevron-down', 'chev') ?>
        </button>
        <div class="accordion-body">
          <?php foreach ($m['lessons'] as $l):
              $cls = ((int) $l['id'] === (int) $lesson['id'] ? 'is-current ' : '') . ($l['completed'] ? 'is-done' : ($l['locked'] ? 'is-locked' : '')); ?>
            <a class="lesson-row <?= $cls ?>" data-lesson-row="<?= (int) $l['id'] ?>" href="<?= e(url('lessons/learn.php?course_id=' . $cid . '&lesson_id=' . $l['id'])) ?>">
              <span class="lr-icon"><?= icon($l['completed'] ? 'check' : ($l['locked'] ? 'lock' : $typeIcon[$l['type']])) ?></span>
              <span class="lr-title"><?= e($l['title']) ?></span>
              <span class="lr-meta"><?= (int) $l['duration_minutes'] ?>m</span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <div class="card-body">
      <?php if ($quizzes): ?>
        <div class="nav-section" style="color:var(--text-soft);padding:0 0 8px">Quizzes</div>
        <?php foreach ($quizzes as $qz): ?>
          <a class="lesson-row" style="border:1px solid var(--border);border-radius:10px;margin-bottom:8px" href="<?= e(url($mode === 'manage' ? 'quizzes/questions.php?quiz_id=' . $qz['id'] : 'quizzes/take.php?id=' . $qz['id'])) ?>">
            <span class="lr-icon" style="<?= $qz['passed'] ? 'background:var(--success-soft);color:var(--success)' : '' ?>"><?= icon($qz['passed'] ? 'badge-check' : 'list-checks') ?></span>
            <span class="lr-title"><?= e($qz['title']) ?></span><span class="lr-meta"><?= $qz['best'] !== null ? round($qz['best']) . '%' : 'Start' ?></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
      <?php if ($assignments): ?>
        <div class="nav-section" style="color:var(--text-soft);padding:8px 0">Assignments</div>
        <?php foreach ($assignments as $as): ?>
          <a class="lesson-row" style="border:1px solid var(--border);border-radius:10px;margin-bottom:8px" href="<?= e(url($mode === 'manage' ? 'assignments/submissions.php?id=' . $as['id'] : 'assignments/view.php?id=' . $as['id'])) ?>">
            <span class="lr-icon"><?= icon('clipboard-list') ?></span><span class="lr-title"><?= e($as['title']) ?></span>
            <span class="lr-meta"><?= $as['sub_status'] ? ucfirst($as['sub_status']) : 'Due ' . fmt_date($as['due_date'], 'd M') ?></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
      <div class="grid grid-2 mt-2" style="gap:8px">
        <a class="btn btn-secondary btn-sm" href="<?= e(url('courses/materials.php?course_id=' . $cid)) ?>"><?= icon('folder-open') ?>Materials</a>
        <a class="btn btn-secondary btn-sm" href="<?= e(url('courses/discussion.php?course_id=' . $cid)) ?>"><?= icon('messages-square') ?>Discuss</a>
      </div>
    </div>
  </aside>
</div>

<div class="modal" id="celebrateModal" hidden>
  <div class="modal-dialog modal-sm">
    <div class="modal-body confirm-body">
      <div class="confirm-icon" style="background:var(--success-soft);color:var(--success)"><?= icon('trophy') ?></div>
      <h3>Course completed! 🎉</h3>
      <p>Congratulations — you finished every lesson. Your certificate is ready.</p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Keep exploring</button><a class="btn btn-success" data-cert-link href="#"><?= icon('award') ?>View certificate</a></div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
