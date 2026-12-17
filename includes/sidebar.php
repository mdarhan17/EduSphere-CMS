<?php (function () use ($activeNav) {
/** Role-aware sidebar navigation. Uses $activeNav to highlight the current item. */
$role = current_user()['role'] ?? 'student';
$activeNav = $activeNav ?? '';

$navs = [
    'admin' => [
        '' => [
            ['dashboard', 'Dashboard', 'layout-dashboard', 'admin/index.php'],
        ],
        'Academics' => [
            ['courses', 'Courses', 'book-open', 'admin/courses.php'],
            ['categories', 'Categories', 'tags', 'admin/categories.php'],
            ['departments', 'Departments', 'building-2', 'admin/departments.php'],
            ['materials', 'Course Materials', 'folder-open', 'admin/materials.php'],
        ],
        'People' => [
            ['students', 'Students', 'graduation-cap', 'admin/users.php?role=student'],
            ['instructors', 'Instructors', 'presentation', 'admin/users.php?role=instructor'],
            ['progress', 'Student Progress', 'trending-up', 'admin/progress.php'],
        ],
        'Engagement' => [
            ['announcements', 'Announcements', 'megaphone', 'announcements.php'],
            ['reviews', 'Reviews', 'star', 'admin/reviews.php'],
            ['certificates', 'Certificates', 'award', 'admin/certificates.php'],
            ['leaderboard', 'Leaderboard', 'trophy', 'student/leaderboard.php'],
        ],
        'System' => [
            ['reports', 'Reports', 'bar-chart-3', 'reports/index.php'],
            ['audit', 'Audit Logs', 'shield-check', 'admin/audit_logs.php'],
            ['settings', 'Settings', 'settings', 'admin/settings.php'],
        ],
    ],
    'instructor' => [
        '' => [
            ['dashboard', 'Dashboard', 'layout-dashboard', 'instructor/index.php'],
        ],
        'Teaching' => [
            ['courses', 'My Courses', 'book-open', 'instructor/courses.php'],
            ['create', 'Create Course', 'circle-plus', 'courses/form.php'],
            ['assignments', 'Assignments', 'clipboard-list', 'assignments/index.php'],
            ['quizzes', 'Quizzes', 'list-checks', 'quizzes/index.php'],
        ],
        'Students' => [
            ['students', 'My Students', 'users', 'instructor/students.php'],
            ['discussions', 'Discussions', 'messages-square', 'courses/discussions.php'],
            ['announcements', 'Announcements', 'megaphone', 'announcements.php'],
        ],
        'Insights' => [
            ['analytics', 'Analytics', 'chart-line', 'instructor/analytics.php'],
            ['reports', 'Reports', 'bar-chart-3', 'reports/index.php'],
            ['leaderboard', 'Leaderboard', 'trophy', 'student/leaderboard.php'],
        ],
    ],
    'student' => [
        '' => [
            ['dashboard', 'Dashboard', 'layout-dashboard', 'student/index.php'],
        ],
        'Learning' => [
            ['browse', 'Browse Courses', 'compass', 'courses/index.php'],
            ['my_courses', 'My Courses', 'book-open', 'student/my_courses.php'],
            ['assignments', 'Assignments', 'clipboard-list', 'assignments/index.php'],
            ['quizzes', 'Quizzes', 'list-checks', 'quizzes/index.php'],
            ['bookmarks', 'Wishlist & Bookmarks', 'heart', 'student/bookmarks.php'],
        ],
        'Achievements' => [
            ['certificates', 'Certificates', 'award', 'student/certificates.php'],
            ['leaderboard', 'Leaderboard', 'trophy', 'student/leaderboard.php'],
            ['activity', 'Learning Activity', 'activity', 'student/activity.php'],
        ],
        'Community' => [
            ['discussions', 'Discussions', 'messages-square', 'courses/discussions.php'],
            ['announcements', 'Announcements', 'megaphone', 'announcements.php'],
        ],
    ],
];
$pendingCourses = $role === 'admin' ? (int) fetch_value("SELECT COUNT(*) FROM courses WHERE status = 'pending'") : 0;
$pendingGrading = $role === 'instructor' ? (int) fetch_value("SELECT COUNT(*) FROM assignment_submissions s JOIN assignments a ON a.id = s.assignment_id JOIN courses c ON c.id = a.course_id WHERE c.instructor_id = ? AND s.status = 'submitted'", [user_id()]) : 0;
$badges = ['courses' => $pendingCourses, 'assignments' => $pendingGrading];
?>
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
  <div class="sidebar-brand">
    <a href="<?= e(url(dashboard_url())) ?>" class="brand">
      <span class="brand-mark"><?= icon('graduation-cap') ?></span>
      <span class="brand-text"><strong><?= e(app_name()) ?></strong><small>Learning Platform</small></span>
    </a>
    <button class="icon-btn sidebar-close" data-sidebar-close aria-label="Close menu"><?= icon('x') ?></button>
  </div>
  <nav class="sidebar-nav">
    <?php foreach ($navs[$role] as $section => $items): ?>
      <?php if ($section): ?><div class="nav-section"><?= e($section) ?></div><?php endif; ?>
      <?php foreach ($items as [$key, $label, $ic, $href]): ?>
        <a class="nav-link<?= $activeNav === $key ? ' active' : '' ?>" href="<?= e(url($href)) ?>">
          <?= icon($ic) ?><span><?= e($label) ?></span>
          <?php if (!empty($badges[$key])): ?><em class="nav-badge"><?= (int) $badges[$key] ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="sidebar-footer">
    <a class="sidebar-user" href="<?= e(url('profile.php')) ?>">
      <?= avatar_html(current_user(), 'sm') ?>
      <span><strong><?= e(current_user()['name']) ?></strong><small><?= e(ucfirst($role)) ?></small></span>
      <?= icon('chevron-right', 'ml-auto') ?>
    </a>
  </div>
</aside>
<?php })(); ?>
