<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$q = mb_substr(get('q'), 0, 100);
$category = int_get('category');
$level = get('level');
$price = get('price');
$rating = int_get('rating');
$sort = get('sort', 'popular');

$where = "c.status = 'published'";
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where .= ' AND (c.title LIKE ? OR c.short_description LIKE ? OR u.name LIKE ? OR cat.name LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
if ($category) { $where .= ' AND c.category_id = ?'; $params[] = $category; }
if (in_array($level, ['beginner', 'intermediate', 'advanced'], true)) { $where .= ' AND c.level = ?'; $params[] = $level; }
if ($price === 'free') $where .= ' AND c.price = 0';
if ($price === 'paid') $where .= ' AND c.price > 0';
if ($rating) { $where .= ' AND (SELECT AVG(r.rating) FROM reviews r WHERE r.course_id = c.id) >= ?'; $params[] = $rating; }

$order = match ($sort) {
    'newest'     => 'c.published_at DESC',
    'rating'     => 'avg_rating IS NULL, avg_rating DESC, review_count DESC',
    'price_low'  => 'c.price ASC, enrolled_count DESC',
    'price_high' => 'c.price DESC',
    'title'      => 'c.title ASC',
    default      => 'c.is_featured DESC, enrolled_count DESC',
};
$countSql = "SELECT COUNT(*) FROM courses c LEFT JOIN categories cat ON cat.id = c.category_id JOIN users u ON u.id = c.instructor_id WHERE $where";
$total = (int) fetch_value($countSql, $params);
$p = paginate($total, 12);
$courses = fetch_all(COURSE_SELECT . " WHERE $where ORDER BY $order LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));

$cats = fetch_all("SELECT cat.id, cat.name, cat.color, (SELECT COUNT(*) FROM courses c WHERE c.category_id = cat.id AND c.status = 'published') n FROM categories cat ORDER BY cat.name");
$levelCounts = array_column(fetch_all("SELECT level, COUNT(*) n FROM courses WHERE status = 'published' GROUP BY level"), 'n', 'level');
$freeCount = (int) fetch_value("SELECT COUNT(*) FROM courses WHERE status = 'published' AND price = 0");
$paidCount = (int) fetch_value("SELECT COUNT(*) FROM courses WHERE status = 'published' AND price > 0");

$bookmarked = $enrolled = [];
if (has_role('student')) {
    $bookmarked = array_flip(array_column(fetch_all('SELECT course_id FROM bookmarks WHERE user_id = ? AND lesson_id IS NULL', [user_id()]), 'course_id'));
    $enrolled = array_column(fetch_all('SELECT course_id, progress FROM enrollments WHERE user_id = ?', [user_id()]), 'progress', 'course_id');
}
$hasFilters = $q !== '' || $category || $level || $price || $rating;

$pageTitle = 'Course Catalog';
$activeNav = 'browse';
$publicNav = 'courses';
$public = !is_logged_in();
include __DIR__ . '/../includes/' . ($public ? 'public_header.php' : 'header.php');
?>
<?php if ($public): ?>
<section class="page-banner"><div class="container"><h1>Explore our course catalog</h1><p><?= $total ?> course<?= $total === 1 ? '' : 's' ?> available · learn at your own pace and earn verifiable certificates</p></div></section>
<div class="container content-pad">
<?php else: ?>
<div class="page-header">
  <div><h1>Browse Courses</h1><p>Discover <?= (int) fetch_value("SELECT COUNT(*) FROM courses WHERE status = 'published'") ?> courses across <?= count(array_filter($cats, fn($c) => $c['n'] > 0)) ?> categories.</p></div>
</div>
<?php endif; ?>

<div class="catalog-layout">
  <form method="get" class="card filter-panel" id="filterForm">
    <div class="filter-group">
      <div class="input-icon"><?= icon('search') ?><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Search courses…"></div>
    </div>
    <div class="filter-group">
      <h4>Category</h4>
      <label class="check"><input type="radio" name="category" value="" <?= !$category ? 'checked' : '' ?> data-autosubmit> All categories</label>
      <?php foreach ($cats as $c): if (!$c['n']) continue; ?>
        <label class="check"><input type="radio" name="category" value="<?= (int) $c['id'] ?>" <?= $category === (int) $c['id'] ? 'checked' : '' ?> data-autosubmit><span class="dot" style="background:<?= e($c['color']) ?>"></span><?= e($c['name']) ?><span class="count"><?= (int) $c['n'] ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="filter-group">
      <h4>Level</h4>
      <label class="check"><input type="radio" name="level" value="" <?= !$level ? 'checked' : '' ?> data-autosubmit> Any level</label>
      <?php foreach (['beginner', 'intermediate', 'advanced'] as $lv): ?>
        <label class="check"><input type="radio" name="level" value="<?= $lv ?>" <?= $level === $lv ? 'checked' : '' ?> data-autosubmit><?= ucfirst($lv) ?><span class="count"><?= (int) ($levelCounts[$lv] ?? 0) ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="filter-group">
      <h4>Price</h4>
      <label class="check"><input type="radio" name="price" value="" <?= !$price ? 'checked' : '' ?> data-autosubmit> All</label>
      <label class="check"><input type="radio" name="price" value="free" <?= $price === 'free' ? 'checked' : '' ?> data-autosubmit> Free<span class="count"><?= $freeCount ?></span></label>
      <label class="check"><input type="radio" name="price" value="paid" <?= $price === 'paid' ? 'checked' : '' ?> data-autosubmit> Paid<span class="count"><?= $paidCount ?></span></label>
    </div>
    <div class="filter-group">
      <h4>Rating</h4>
      <label class="check"><input type="radio" name="rating" value="" <?= !$rating ? 'checked' : '' ?> data-autosubmit> Any rating</label>
      <?php foreach ([4, 3] as $r): ?><label class="check"><input type="radio" name="rating" value="<?= $r ?>" <?= $rating === $r ? 'checked' : '' ?> data-autosubmit><?= stars_html($r) ?> &amp; up</label><?php endforeach; ?>
    </div>
    <input type="hidden" name="sort" value="<?= e($sort) ?>">
    <div class="filter-group flex gap-2">
      <button class="btn btn-primary btn-sm flex-1">Apply</button>
      <?php if ($hasFilters): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('courses/index.php')) ?>">Clear</a><?php endif; ?>
    </div>
  </form>

  <div>
    <div class="catalog-bar">
      <div class="text-muted small">
        Showing <strong><?= $total ?></strong> course<?= $total === 1 ? '' : 's' ?><?= $q !== '' ? ' for “' . e($q) . '”' : '' ?>
      </div>
      <form method="get" class="flex items-center gap-2">
        <?php foreach (['q' => $q, 'category' => $category ?: '', 'level' => $level, 'price' => $price, 'rating' => $rating ?: ''] as $k => $v): if ($v === '' || $v === 0) continue; ?>
          <input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>">
        <?php endforeach; ?>
        <label class="small text-muted nowrap" for="sort">Sort by</label>
        <select class="form-select" id="sort" name="sort" data-autosubmit style="height:38px;width:auto">
          <?= select_options(['popular' => 'Most popular', 'newest' => 'Newest', 'rating' => 'Highest rated', 'price_low' => 'Price: low to high', 'price_high' => 'Price: high to low', 'title' => 'Title A–Z'], $sort) ?>
        </select>
      </form>
    </div>
    <?php if (!$courses): ?>
      <div class="card"><?= empty_state('search-x', 'No courses match your filters', 'Try removing some filters or searching for something else.', '<a class="btn btn-primary" href="' . e(url('courses/index.php')) . '">Reset filters</a>') ?></div>
    <?php else: ?>
      <div class="grid grid-courses">
        <?php foreach ($courses as $c) echo course_card_html($c, ['bookmarked' => isset($bookmarked[$c['id']]), 'progress' => $enrolled[$c['id']] ?? null]); ?>
      </div>
      <?php if ($p['pages'] > 1): ?><div class="card mt-4"><?= pagination_links($p) ?></div><?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<?php if ($public): ?></div><?php endif; ?>
<?php include __DIR__ . '/../includes/' . ($public ? 'public_footer.php' : 'footer.php'); ?>
