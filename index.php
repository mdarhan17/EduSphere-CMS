<?php
require_once __DIR__ . '/includes/bootstrap.php';

$stats = [
    'courses'     => (int) fetch_value("SELECT COUNT(*) FROM courses WHERE status = 'published'"),
    'students'    => (int) fetch_value("SELECT COUNT(*) FROM users WHERE role = 'student' AND status = 'active'"),
    'instructors' => (int) fetch_value("SELECT COUNT(*) FROM users WHERE role = 'instructor' AND status = 'active'"),
    'certs'       => (int) fetch_value("SELECT COUNT(*) FROM certificates WHERE status = 'valid'"),
];
$featured = fetch_all(COURSE_SELECT . " WHERE c.status = 'published' ORDER BY c.is_featured DESC, enrolled_count DESC LIMIT 8");
$categories = fetch_all("SELECT cat.*, (SELECT COUNT(*) FROM courses c WHERE c.category_id = cat.id AND c.status = 'published') AS n FROM categories cat ORDER BY n DESC, cat.name LIMIT 8");
$topReview = fetch_all("SELECT r.rating, r.comment, u.name, u.avatar, c.title FROM reviews r JOIN users u ON u.id = r.user_id JOIN courses c ON c.id = r.course_id WHERE r.rating = 5 AND r.comment IS NOT NULL ORDER BY r.created_at DESC LIMIT 3");
$bookmarked = [];
if (has_role('student')) $bookmarked = array_flip(array_column(fetch_all('SELECT course_id FROM bookmarks WHERE user_id = ? AND lesson_id IS NULL', [user_id()]), 'course_id'));

$pageTitle = 'Learn without limits';
$publicNav = 'home';
include __DIR__ . '/includes/public_header.php';
?>
<section class="hero">
  <div class="container hero-grid">
    <div>
      <span class="hero-eyebrow"><?= icon('sparkles') ?> Complete Learning &amp; Academic Management Platform</span>
      <h1>Learn, teach &amp; track progress — <em>all in one place.</em></h1>
      <p class="lead"><?= e(setting('site_tagline', 'Courses, assignments, quizzes, certificates and analytics for modern institutions.')) ?> Structured lessons, smart assessments and verifiable certificates.</p>
      <form class="hero-search" action="<?= e(url('courses/index.php')) ?>" method="get">
        <input name="q" placeholder="What do you want to learn today?" aria-label="Search courses">
        <button class="btn btn-primary btn-lg"><?= icon('search') ?>Search</button>
      </form>
      <div class="hero-stats">
        <div><strong data-countup="<?= $stats['courses'] ?>">0</strong><span>Published courses</span></div>
        <div><strong data-countup="<?= $stats['students'] ?>">0</strong><span>Active learners</span></div>
        <div><strong data-countup="<?= $stats['instructors'] ?>">0</strong><span>Expert instructors</span></div>
        <div><strong data-countup="<?= $stats['certs'] ?>">0</strong><span>Certificates issued</span></div>
      </div>
    </div>
    <div class="hero-visual">
      <div class="hero-panel">
        <?php foreach (array_slice($featured, 0, 3) as $i => $c): $pct = [72, 45, 100][$i] ?? 30; ?>
          <div class="hp-row">
            <span class="hp-ic cover-g<?= ($c['category_id'] + $c['id']) % 8 ?>"><?= icon($c['category_icon'] ?: 'book-open') ?></span>
            <div class="hp-text"><strong><?= e(str_limit($c['title'], 38)) ?></strong><small><?= e($c['instructor_name']) ?> · <?= $pct ?>% complete</small><?= progress_bar($pct, 'progress-sm') ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="hero-badge b1"><span class="stat-icon tone-green" style="width:38px;height:38px"><?= icon('award') ?></span><div>Certificate earned<small>Verified · just now</small></div></div>
      <div class="hero-badge b2"><span class="stat-icon tone-orange" style="width:38px;height:38px"><?= icon('flame') ?></span><div>7-day streak<small>Keep it going!</small></div></div>
    </div>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="section-head">
      <span class="eyebrow">Featured courses</span>
      <h2>Start learning with our most popular courses</h2>
      <p>Hand-picked, industry-relevant courses taught by experienced instructors.</p>
    </div>
    <?php if ($featured): ?>
      <div class="grid grid-courses">
        <?php foreach ($featured as $c) echo course_card_html($c, ['bookmarked' => isset($bookmarked[$c['id']])]); ?>
      </div>
    <?php else: ?>
      <div class="card"><?= empty_state('book-open', 'No courses published yet', 'Check back soon — new courses are on the way.') ?></div>
    <?php endif; ?>
    <div class="text-center mt-4"><a class="btn btn-secondary btn-lg" href="<?= e(url('courses/index.php')) ?>">Browse all courses <?= icon('arrow-right') ?></a></div>
  </div>
</section>

<section class="section section-alt">
  <div class="container">
    <div class="section-head">
      <span class="eyebrow">Categories</span>
      <h2>Explore by topic</h2>
      <p>From web development to machine learning — find the right path for your goals.</p>
    </div>
    <div class="grid grid-4">
      <?php foreach ($categories as $cat): ?>
        <a class="card card-hover cat-card" href="<?= e(url('courses/index.php?category=' . $cat['id'])) ?>">
          <span class="cc-icon" style="background:<?= e($cat['color']) ?>"><?= icon($cat['icon'] ?: 'book-open') ?></span>
          <span><strong><?= e($cat['name']) ?></strong><small><?= (int) $cat['n'] ?> course<?= $cat['n'] == 1 ? '' : 's' ?></small></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section" id="features">
  <div class="container">
    <div class="section-head">
      <span class="eyebrow">Platform features</span>
      <h2>Everything an institution needs</h2>
      <p>Purpose-built dashboards for administrators, instructors and students.</p>
    </div>
    <div class="grid grid-3">
      <?php foreach ([
        ['layers', 'tone-blue', 'Structured learning', 'Modules and lessons with video, documents and rich text, sequential unlocking and resume-where-you-left-off.'],
        ['list-checks', 'tone-purple', 'Quizzes & exams', 'Timed MCQ and true/false quizzes with automatic evaluation, pass/fail rules and detailed result analysis.'],
        ['clipboard-list', 'tone-cyan', 'Assignments', 'Deadlines, file submissions, late tracking and instructor grading with marks and feedback.'],
        ['award', 'tone-green', 'Verifiable certificates', 'Auto-generated PDF certificates with unique IDs and a public verification page.'],
        ['chart-line', 'tone-orange', 'Analytics & reports', 'Real-time charts plus exportable CSV/PDF reports on enrollments, progress and performance.'],
        ['sparkles', 'tone-red', 'Personalised experience', 'Recommendations, wishlists, learning streaks, leaderboards and a full notification center.'],
      ] as [$ic, $tone, $t, $d]): ?>
        <div class="card card-hover feature-card">
          <div class="fc-icon <?= $tone ?>"><?= icon($ic) ?></div>
          <h3><?= e($t) ?></h3>
          <p><?= e($d) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($topReview): ?>
<section class="section section-alt">
  <div class="container">
    <div class="section-head"><span class="eyebrow">Testimonials</span><h2>Loved by learners</h2></div>
    <div class="grid grid-3">
      <?php foreach ($topReview as $r): ?>
        <div class="card feature-card">
          <?= stars_html($r['rating']) ?>
          <p class="mt-2" style="color:var(--text)">“<?= e($r['comment']) ?>”</p>
          <div class="flex items-center gap-2 mt-3"><?= avatar_html($r, 'sm') ?><div><strong class="small"><?= e($r['name']) ?></strong><div class="xsmall text-soft"><?= e(str_limit($r['title'], 40)) ?></div></div></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="container">
    <div class="cta">
      <h2>Ready to start your learning journey?</h2>
      <p>Create a free account in seconds. Enroll in courses, track your progress and earn certificates you can share.</p>
      <div class="flex gap-2" style="justify-content:center;flex-wrap:wrap">
        <a class="btn btn-white btn-lg" href="<?= e(url(is_logged_in() ? dashboard_url() : 'auth/register.php')) ?>"><?= icon('rocket') ?><?= is_logged_in() ? 'Go to dashboard' : 'Create free account' ?></a>
        <a class="btn btn-outline-white btn-lg" href="<?= e(url('auth/register.php?role=instructor')) ?>"><?= icon('presentation') ?>Become an instructor</a>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/public_footer.php'; ?>
