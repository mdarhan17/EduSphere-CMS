<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$id = int_get('id');
if (!$id && get('slug') !== '') $id = (int) fetch_value('SELECT id FROM courses WHERE slug = ?', [get('slug')]);
$course = get_course($id) ?? abort(404, 'Course not found.');
$user = current_user();
$canManage = can_manage_course($course);
$enrollment = has_role('student') ? get_enrollment((int) $user['id'], $id) : null;
$dropped = $enrollment && $enrollment['status'] === 'dropped';
if ($dropped) $enrollment = null;
if ($course['status'] !== 'published' && !$canManage && !($enrollment && $course['status'] === 'archived')) {
    abort(404, 'This course is not available.');
}
if (has_role('student')) record_course_view((int) $user['id'], $id);

$lessons = $enrollment ? lessons_with_state($course, (int) $user['id']) : course_lessons($id);
$modules = group_by_module($lessons, $id);
$counts = fetch_one('SELECT
    (SELECT COUNT(*) FROM course_materials WHERE course_id = ?) AS materials,
    (SELECT COUNT(*) FROM quizzes WHERE course_id = ? AND status = \'published\') AS quizzes,
    (SELECT COUNT(*) FROM assignments WHERE course_id = ?) AS assignments,
    (SELECT COALESCE(SUM(duration_minutes),0) FROM lessons WHERE course_id = ?) AS minutes', [$id, $id, $id, $id]);
$instructor = fetch_one('SELECT u.id, u.name, u.avatar, u.bio, ip.designation, ip.qualification, ip.experience_years, ip.expertise,
    (SELECT COUNT(*) FROM courses WHERE instructor_id = u.id AND status = \'published\') AS courses,
    (SELECT COUNT(DISTINCT e.user_id) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = u.id) AS students,
    (SELECT ROUND(AVG(r.rating),1) FROM reviews r JOIN courses c ON c.id = r.course_id WHERE c.instructor_id = u.id) AS rating
    FROM users u LEFT JOIN instructor_profiles ip ON ip.user_id = u.id WHERE u.id = ?', [$course['instructor_id']]);
$reviews = fetch_all('SELECT r.*, u.name, u.avatar FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.course_id = ? ORDER BY r.created_at DESC LIMIT 20', [$id]);
$dist = array_column(fetch_all('SELECT rating, COUNT(*) n FROM reviews WHERE course_id = ? GROUP BY rating', [$id]), 'n', 'rating');
$myReview = $enrollment ? fetch_one('SELECT * FROM reviews WHERE course_id = ? AND user_id = ?', [$id, $user['id']]) : null;
$related = fetch_all(COURSE_SELECT . " WHERE c.status = 'published' AND c.id <> ? AND (c.category_id = ? OR c.instructor_id = ?) ORDER BY c.category_id = ? DESC, enrolled_count DESC LIMIT 4",
    [$id, (int) $course['category_id'], (int) $course['instructor_id'], (int) $course['category_id']]);
$announcements = ($enrollment || $canManage) ? fetch_all('SELECT a.*, u.name FROM announcements a LEFT JOIN users u ON u.id = a.user_id WHERE a.course_id = ? ORDER BY a.is_pinned DESC, a.created_at DESC LIMIT 3', [$id]) : [];
$isBookmarked = has_role('student') && fetch_value('SELECT 1 FROM bookmarks WHERE user_id = ? AND course_id = ? AND lesson_id IS NULL', [$user['id'], $id]);
$seatsLeft = $course['max_students'] ? max(0, (int) $course['max_students'] - (int) $course['enrolled_count']) : null;
$certificate = $enrollment ? fetch_value("SELECT certificate_code FROM certificates WHERE user_id = ? AND course_id = ? AND status = 'valid'", [$user['id'], $id]) : null;
$objectives = array_filter(array_map('trim', explode("\n", (string) $course['objectives'])));
$prereqs = array_filter(array_map('trim', explode("\n", (string) $course['prerequisites'])));
$typeIcon = ['video' => 'circle-play', 'document' => 'file-text', 'text' => 'book-open-text'];

$pageTitle = $course['title'];
$activeNav = $canManage ? 'courses' : 'browse';
$publicNav = 'courses';
$public = !is_logged_in();
include __DIR__ . '/../includes/' . ($public ? 'public_header.php' : 'header.php');
if ($public) echo '<div class="container content-pad">';
?>
<section class="course-hero" style="<?= course_banner_style($course) ?>">
  <div class="breadcrumb"><a href="<?= e(url('courses/index.php')) ?>">Courses</a><?= icon('chevron-right') ?><a href="<?= e(url('courses/index.php?category=' . $course['category_id'])) ?>"><?= e($course['category_name'] ?? 'General') ?></a></div>
  <div class="flex gap-2 flex-wrap mb-2">
    <?= level_badge($course['level']) ?>
    <?php if ($course['is_featured']): ?><span class="badge badge-warning no-dot">★ Featured</span><?php endif; ?>
    <?php if ($course['status'] !== 'published'): ?><?= status_badge($course['status']) ?><?php endif; ?>
  </div>
  <h1><?= e($course['title']) ?></h1>
  <p class="lead"><?= e($course['short_description']) ?></p>
  <div class="course-hero-meta">
    <?php if ($course['review_count']): ?><span><b><?= number_format((float) $course['avg_rating'], 1) ?></b> <?= stars_html($course['avg_rating']) ?> (<?= (int) $course['review_count'] ?> reviews)</span><?php endif; ?>
    <span><?= icon('users') ?><?= (int) $course['enrolled_count'] ?> students</span>
    <span><?= icon('user-round') ?><?= e($course['instructor_name']) ?></span>
    <span><?= icon('clock') ?><?= e(rtrim(rtrim((string) $course['duration_hours'], '0'), '.')) ?> hours</span>
    <span><?= icon('calendar') ?>Updated <?= fmt_date($course['updated_at'] ?: $course['created_at'], 'M Y') ?></span>
  </div>
</section>

<?php if ($canManage): ?>
  <?php if ($course['status'] === 'draft' && $course['rejection_reason']): ?>
    <div class="alert alert-danger"><?= icon('message-square-warning') ?><div><strong>Changes requested by admin:</strong> <?= e($course['rejection_reason']) ?></div></div>
  <?php endif; ?>
  <div class="card mb-section"><div class="card-body flex-between flex-wrap">
    <div class="flex items-center gap-2"><?= icon('wrench', 'text-primary') ?><strong>Course management</strong><span class="text-muted small">Status: <?= status_badge($course['status']) ?></span></div>
    <div class="btn-group">
      <a class="btn btn-secondary btn-sm" href="<?= e(url('courses/form.php?id=' . $id)) ?>"><?= icon('pencil') ?>Edit</a>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('lessons/manage.php?course_id=' . $id)) ?>"><?= icon('layers') ?>Curriculum</a>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('courses/materials.php?course_id=' . $id)) ?>"><?= icon('folder-open') ?>Materials</a>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('instructor/students.php?course_id=' . $id)) ?>"><?= icon('users') ?>Students</a>
      <a class="btn btn-secondary btn-sm" href="<?= e(url('lessons/learn.php?course_id=' . $id)) ?>"><?= icon('eye') ?>Preview</a>
      <?php if (has_role('instructor') && $course['status'] === 'draft'): ?>
        <form method="post" action="<?= e(url('instructor/courses.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="submit"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-primary btn-sm"><?= icon('send') ?>Submit for review</button></form>
      <?php elseif (has_role('admin') && in_array($course['status'], ['pending', 'draft', 'archived'], true)): ?>
        <form method="post" action="<?= e(url('admin/courses.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= $id ?>"><button class="btn btn-success btn-sm"><?= icon('circle-check') ?>Approve &amp; publish</button></form>
      <?php endif; ?>
    </div>
  </div></div>
<?php endif; ?>

<div class="course-layout">
  <div>
    <div class="tabs" data-tabs>
      <button class="active" data-tab="overview"><?= icon('info') ?>Overview</button>
      <button data-tab="curriculum"><?= icon('layers') ?>Curriculum <span class="count"><?= count($lessons) ?></span></button>
      <button data-tab="instructor"><?= icon('user-round') ?>Instructor</button>
      <button data-tab="reviews"><?= icon('star') ?>Reviews <span class="count"><?= (int) $course['review_count'] ?></span></button>
    </div>

    <div data-tab-panel="overview" class="active">
      <?php if ($announcements): ?>
        <div class="card mb-section">
          <div class="card-header"><h3><?= icon('megaphone') ?>Latest announcements</h3><a class="btn btn-ghost btn-sm" href="<?= e(url('announcements.php?course_id=' . $id)) ?>">View all</a></div>
          <div class="list"><?php foreach ($announcements as $a): ?>
            <div class="list-item"><span class="li-icon tone-orange"><?= icon($a['is_pinned'] ? 'pin' : 'megaphone') ?></span><span class="li-body"><strong><?= e($a['title']) ?></strong><small><?= e(str_limit($a['body'], 110)) ?> · <?= time_ago($a['created_at']) ?></small></span></div>
          <?php endforeach; ?></div>
        </div>
      <?php endif; ?>
      <?php if ($objectives): ?>
        <div class="card mb-section"><div class="card-header"><h3><?= icon('target') ?>What you'll learn</h3></div>
          <div class="card-body"><ul class="objectives"><?php foreach ($objectives as $o): ?><li><?= icon('circle-check') ?><span><?= e($o) ?></span></li><?php endforeach; ?></ul></div></div>
      <?php endif; ?>
      <div class="card mb-section"><div class="card-header"><h3><?= icon('align-left') ?>About this course</h3></div><div class="card-body prose"><?= nl2p($course['description']) ?></div></div>
      <?php if ($prereqs): ?>
        <div class="card"><div class="card-header"><h3><?= icon('list-checks') ?>Prerequisites</h3></div>
          <div class="card-body"><ul class="enroll-includes" style="margin:0"><?php foreach ($prereqs as $pr): ?><li><?= icon('chevron-right') ?><?= e($pr) ?></li><?php endforeach; ?></ul></div></div>
      <?php endif; ?>
    </div>

    <div data-tab-panel="curriculum">
      <div class="flex-between mb-2 small text-muted"><span><?= count($modules) ?> modules · <?= count($lessons) ?> lessons · <?= floor($counts['minutes'] / 60) ?>h <?= $counts['minutes'] % 60 ?>m total</span>
        <?php if ($course['is_sequential']): ?><span><?= icon('lock', 'icon-sm') ?> Lessons unlock sequentially</span><?php endif; ?></div>
      <?php if (!$modules): ?><div class="card"><?= empty_state('layers', 'Curriculum coming soon', 'The instructor has not added lessons yet.') ?></div><?php endif; ?>
      <?php foreach ($modules as $mi => $m): ?>
        <div class="accordion-item <?= $mi === 0 ? 'open' : '' ?>">
          <button type="button" class="accordion-head" data-accordion-toggle>
            <span class="stat-icon tone-blue" style="width:34px;height:34px;border-radius:10px"><?= $mi + 1 ?></span>
            <span><strong><?= e($m['title']) ?></strong><br><small><?= count($m['lessons']) ?> lessons · <?= array_sum(array_column($m['lessons'], 'duration_minutes')) ?> min</small></span>
            <?= icon('chevron-down', 'chev') ?>
          </button>
          <div class="accordion-body">
            <?php foreach ($m['lessons'] as $l):
                $state = $enrollment ? ($l['completed'] ? 'is-done' : ($l['locked'] ? 'is-locked' : '')) : '';
                $canOpen = $canManage || ($enrollment && empty($l['locked'])); ?>
              <<?= $canOpen ? 'a href="' . e(url('lessons/learn.php?course_id=' . $id . '&lesson_id=' . $l['id'])) . '"' : 'div' ?> class="lesson-row <?= $state ?>">
                <span class="lr-icon"><?= icon($enrollment && $l['completed'] ? 'check' : ($enrollment && $l['locked'] ? 'lock' : $typeIcon[$l['type']])) ?></span>
                <span class="lr-title"><?= e($l['title']) ?></span>
                <span class="lr-meta"><?= e(ucfirst($l['type'])) ?> · <?= (int) $l['duration_minutes'] ?> min</span>
                <?php if (!$canOpen && !$enrollment): ?><?= icon('lock', 'text-soft icon-sm') ?><?php endif; ?>
              </<?= $canOpen ? 'a' : 'div' ?>>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div data-tab-panel="instructor">
      <div class="card"><div class="card-body">
        <div class="flex items-center gap-3 mb-3">
          <?= avatar_html($instructor, 'lg') ?>
          <div><h3 class="mb-0"><?= e($instructor['name']) ?></h3><div class="text-muted small"><?= e($instructor['designation'] ?? 'Instructor') ?><?= $instructor['qualification'] ? ' · ' . e($instructor['qualification']) : '' ?></div></div>
        </div>
        <div class="flex gap-2 flex-wrap mb-3">
          <span class="tag"><?= icon('star') ?><?= $instructor['rating'] ?: '—' ?> instructor rating</span>
          <span class="tag"><?= icon('users') ?><?= (int) $instructor['students'] ?> students</span>
          <span class="tag"><?= icon('book-open') ?><?= (int) $instructor['courses'] ?> courses</span>
          <?php if ($instructor['experience_years']): ?><span class="tag"><?= icon('briefcase') ?><?= (int) $instructor['experience_years'] ?> years experience</span><?php endif; ?>
        </div>
        <p class="prose mb-2"><?= nl2p($instructor['bio'] ?: 'No biography provided yet.') ?></p>
        <?php if ($instructor['expertise']): ?><p class="small text-muted mb-0"><strong>Expertise:</strong> <?= e($instructor['expertise']) ?></p><?php endif; ?>
      </div></div>
    </div>

    <div data-tab-panel="reviews" id="reviews">
      <div class="card mb-section"><div class="card-body">
        <div class="rating-summary">
          <div class="rating-big"><strong><?= $course['review_count'] ? number_format((float) $course['avg_rating'], 1) : '—' ?></strong><?= stars_html($course['avg_rating'] ?? 0) ?><div class="small text-soft mt-1"><?= (int) $course['review_count'] ?> ratings</div></div>
          <div class="rating-bars"><?php for ($i = 5; $i >= 1; $i--): $n = (int) ($dist[$i] ?? 0); ?>
            <div class="rating-bar"><span><?= $i ?>★</span><?= progress_bar($course['review_count'] ? $n * 100 / $course['review_count'] : 0) ?><span><?= $n ?></span></div>
          <?php endfor; ?></div>
        </div>
      </div></div>
      <?php if ($enrollment): ?>
        <div class="card mb-section">
          <div class="card-header"><h3><?= icon('pen-line') ?><?= $myReview ? 'Your review' : 'Rate this course' ?></h3></div>
          <form method="post" action="<?= e(url('courses/review.php')) ?>" class="card-body">
            <?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $id ?>">
            <div class="rating-input mb-2">
              <?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="rate<?= $i ?>" name="rating" value="<?= $i ?>" <?= (int) ($myReview['rating'] ?? 0) === $i ? 'checked' : '' ?> required><label for="rate<?= $i ?>" title="<?= $i ?> stars">★</label><?php endfor; ?>
            </div>
            <textarea class="form-control" name="comment" rows="3" maxlength="1500" placeholder="Share what you liked and what could be better…"><?= e($myReview['comment'] ?? '') ?></textarea>
            <div class="form-actions">
              <?php if ($myReview): ?><button class="btn btn-ghost text-danger" name="action" value="delete" formnovalidate><?= icon('trash-2') ?>Delete</button><?php endif; ?>
              <button class="btn btn-primary" name="action" value="save"><?= icon('send') ?><?= $myReview ? 'Update review' : 'Submit review' ?></button>
            </div>
          </form>
        </div>
      <?php endif; ?>
      <div class="card"><div class="card-body" style="padding-top:4px;padding-bottom:4px">
        <?php if (!$reviews): ?><?= empty_state('message-square', 'No reviews yet', 'Be the first to share your experience.') ?><?php endif; ?>
        <?php foreach ($reviews as $r): ?>
          <div class="review"><?= avatar_html($r) ?><div class="review-body"><div class="review-head"><strong><?= e($r['name']) ?></strong><?= stars_html($r['rating']) ?><small><?= time_ago($r['created_at']) ?></small></div><p><?= e($r['comment'] ?: '') ?></p></div></div>
        <?php endforeach; ?>
      </div></div>
    </div>
  </div>

  <aside>
    <div class="card enroll-card">
      <?= course_cover_html($course) ?>
      <div class="card-body">
        <div class="flex-between mb-2">
          <span class="price"><?= e(money($course['price'])) ?></span>
          <?php if (has_role('student')): ?>
            <button type="button" class="btn btn-ghost btn-sm bookmark-inline<?= $isBookmarked ? ' is-active' : '' ?>" data-bookmark data-course="<?= $id ?>" data-on="Saved" data-off="Save"><?= icon('heart') ?><span data-bookmark-label><?= $isBookmarked ? 'Saved' : 'Save' ?></span></button>
          <?php endif; ?>
        </div>
        <?php if ($enrollment): ?>
          <div class="mb-3"><div class="flex-between small fw-600 mb-1"><span>Your progress</span><span><?= (int) $enrollment['progress'] ?>%</span></div><?= progress_bar($enrollment['progress']) ?></div>
          <a class="btn btn-primary btn-lg btn-block" href="<?= e(url('lessons/learn.php?course_id=' . $id)) ?>"><?= icon('circle-play') ?><?= $enrollment['progress'] > 0 ? 'Continue learning' : 'Start learning' ?></a>
          <?php if ($certificate): ?><a class="btn btn-success-soft btn-block mt-2" href="<?= e(url('certificates/view.php?code=' . $certificate)) ?>"><?= icon('award') ?>View certificate</a><?php endif; ?>
        <?php elseif ($canManage): ?>
          <a class="btn btn-primary btn-lg btn-block" href="<?= e(url('lessons/manage.php?course_id=' . $id)) ?>"><?= icon('layers') ?>Manage curriculum</a>
        <?php elseif (has_role('student')): ?>
          <?php if ($course['status'] !== 'published'): ?>
            <button class="btn btn-secondary btn-lg btn-block" disabled>Not open for enrollment</button>
          <?php elseif ($seatsLeft === 0): ?>
            <button class="btn btn-secondary btn-lg btn-block" disabled><?= icon('users') ?>Enrollment full</button>
          <?php else: ?>
            <form method="post" action="<?= e(url('courses/enroll.php')) ?>"><?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $id ?>">
              <button class="btn btn-primary btn-lg btn-block"><?= icon($dropped ? 'rotate-ccw' : ((float) $course['price'] > 0 ? 'shopping-cart' : 'circle-plus')) ?><?= $dropped ? 'Re-join course' : ((float) $course['price'] > 0 ? 'Enroll for ' . e(money($course['price'])) : 'Enroll for free') ?></button></form>
          <?php endif; ?>
        <?php elseif (!$user): ?>
          <a class="btn btn-primary btn-lg btn-block" href="<?= e(url('auth/login.php')) ?>"><?= icon('log-in') ?>Sign in to enroll</a>
          <a class="btn btn-secondary btn-block mt-2" href="<?= e(url('auth/register.php')) ?>">Create a free account</a>
        <?php endif; ?>
        <?php if ($seatsLeft !== null && !$enrollment): ?><p class="small text-center mt-2 mb-0 <?= $seatsLeft <= 10 ? 'text-warning' : 'text-muted' ?>"><?= icon('users', 'icon-sm') ?> <?= $seatsLeft ?> of <?= (int) $course['max_students'] ?> seats left</p><?php endif; ?>
        <ul class="enroll-includes">
          <li><?= icon('circle-play') ?><?= count($lessons) ?> lessons · <?= floor($counts['minutes'] / 60) ?>h <?= $counts['minutes'] % 60 ?>m of content</li>
          <li><?= icon('folder-open') ?><?= (int) $counts['materials'] ?> downloadable resources</li>
          <li><?= icon('list-checks') ?><?= (int) $counts['quizzes'] ?> quizzes</li>
          <li><?= icon('clipboard-list') ?><?= (int) $counts['assignments'] ?> assignments</li>
          <li><?= icon('messages-square') ?>Course discussion board</li>
          <li><?= icon('award') ?>Certificate of completion</li>
          <li><?= icon('signal') ?><?= e(ucfirst($course['level'])) ?> level</li>
        </ul>
        <?php if ($enrollment || $canManage): ?>
          <div class="grid grid-2 mt-3" style="gap:8px">
            <a class="btn btn-secondary btn-sm" href="<?= e(url('courses/materials.php?course_id=' . $id)) ?>"><?= icon('folder-open') ?>Materials</a>
            <a class="btn btn-secondary btn-sm" href="<?= e(url('courses/discussion.php?course_id=' . $id)) ?>"><?= icon('messages-square') ?>Discuss</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </aside>
</div>

<?php if ($related): ?>
  <div class="flex-between mt-4 mb-2"><h2 class="mb-0">Related courses</h2><a href="<?= e(url('courses/index.php?category=' . $course['category_id'])) ?>" class="small fw-600">See more →</a></div>
  <div class="grid grid-courses"><?php foreach ($related as $rc) echo course_card_html($rc); ?></div>
<?php endif; ?>
<?php if ($public) echo '</div>'; ?>
<?php include __DIR__ . '/../includes/' . ($public ? 'public_footer.php' : 'footer.php'); ?>
