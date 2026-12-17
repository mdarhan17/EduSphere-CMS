<?php (function () {
/** Top navigation bar: menu toggle, global search, theme, notifications, user menu. */
$u = current_user();
$unread = unread_notification_count();
?>
<header class="topbar">
  <button class="icon-btn menu-toggle" data-sidebar-toggle aria-label="Open menu"><?= icon('menu') ?></button>
  <form class="global-search" action="<?= e(url('search.php')) ?>" method="get" role="search" data-global-search>
    <?= icon('search') ?>
    <input type="search" name="q" placeholder="Search courses, lessons, people…" autocomplete="off" aria-label="Global search" value="<?= e(get('q')) ?>">
    <kbd>/</kbd>
    <div class="search-results" data-search-results></div>
  </form>
  <div class="topbar-actions">
    <button class="icon-btn" data-theme-toggle aria-label="Toggle dark mode" title="Toggle theme">
      <span class="theme-icon-light"><?= icon('moon') ?></span><span class="theme-icon-dark"><?= icon('sun') ?></span>
    </button>
    <div class="dropdown" data-dropdown data-notifications>
      <button class="icon-btn" data-dropdown-toggle aria-label="Notifications" title="Notifications">
        <?= icon('bell') ?><span class="count-dot" data-notif-count<?= $unread ? '' : ' hidden' ?>><?= $unread > 99 ? '99+' : $unread ?></span>
      </button>
      <div class="dropdown-menu dropdown-notifs">
        <div class="dropdown-head"><strong>Notifications</strong><button type="button" class="link-btn" data-notif-readall>Mark all read</button></div>
        <div class="notif-list" data-notif-list>
          <div class="skeleton-row"></div><div class="skeleton-row"></div><div class="skeleton-row"></div>
        </div>
        <a class="dropdown-foot" href="<?= e(url('notifications.php')) ?>">View all notifications</a>
      </div>
    </div>
    <div class="dropdown" data-dropdown>
      <button class="user-chip" data-dropdown-toggle aria-label="Account menu">
        <?= avatar_html($u, 'sm') ?>
        <span class="user-chip-text"><strong><?= e($u['name']) ?></strong><small><?= e(ucfirst($u['role'])) ?></small></span>
        <?= icon('chevron-down', 'chev') ?>
      </button>
      <div class="dropdown-menu dropdown-right">
        <div class="dropdown-user"><?= avatar_html($u) ?><div><strong><?= e($u['name']) ?></strong><small><?= e($u['email']) ?></small></div></div>
        <a href="<?= e(url(dashboard_url())) ?>"><?= icon('layout-dashboard') ?>Dashboard</a>
        <a href="<?= e(url('profile.php')) ?>"><?= icon('user-round') ?>My Profile</a>
        <a href="<?= e(url('profile.php#security')) ?>"><?= icon('key-round') ?>Change Password</a>
        <a href="<?= e(url('notifications.php')) ?>"><?= icon('bell') ?>Notifications</a>
        <a href="<?= e(url('index.php')) ?>"><?= icon('globe') ?>Public Site</a>
        <div class="dropdown-divider"></div>
        <a href="<?= e(url('auth/logout.php?_csrf=' . csrf_token())) ?>" class="text-danger"><?= icon('log-out') ?>Sign out</a>
      </div>
    </div>
  </div>
</header>
<?php })(); ?>
