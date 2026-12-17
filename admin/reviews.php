<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

if (is_post()) {
    verify_csrf();
    $r = fetch_one('SELECT r.*, c.title FROM reviews r JOIN courses c ON c.id = r.course_id WHERE r.id = ?', [int_post('id')]) ?? abort(404, 'Review not found.');
    if (post('action') === 'delete') {
        q('DELETE FROM reviews WHERE id = ?', [$r['id']]);
        audit('review_deleted', 'review', $r['id'], 'Removed ' . $r['rating'] . '★ review on ' . $r['title']);
        notify((int) $r['user_id'], 'review', 'Review removed', 'Your review on "' . $r['title'] . '" was removed by a moderator.');
        flash('success', 'Review removed.');
    }
    back('admin/reviews.php');
}

$rating = int_get('rating');
$courseId = int_get('course_id');
$where = '1=1';
$params = [];
if ($rating >= 1 && $rating <= 5) { $where .= ' AND r.rating = ?'; $params[] = $rating; }
if ($courseId) { $where .= ' AND r.course_id = ?'; $params[] = $courseId; }
$total = (int) fetch_value("SELECT COUNT(*) FROM reviews r WHERE $where", $params);
$p = paginate($total, 12);
$rows = fetch_all("SELECT r.*, u.name, u.avatar, c.title AS course_title FROM reviews r JOIN users u ON u.id = r.user_id JOIN courses c ON c.id = r.course_id
                   WHERE $where ORDER BY r.created_at DESC LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));
$dist = array_column(fetch_all('SELECT rating, COUNT(*) n FROM reviews GROUP BY rating'), 'n', 'rating');
$all = array_sum($dist);
$avg = $all ? array_sum(array_map(fn($k, $v) => $k * $v, array_keys($dist), $dist)) / $all : 0;

$pageTitle = 'Reviews';
$activeNav = 'reviews';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1>Ratings &amp; Reviews</h1><p>Moderate learner feedback across all courses.</p></div></div>
<div class="grid grid-side-main">
  <div class="card">
    <div class="card-body">
      <div class="rating-big mb-3"><strong><?= number_format($avg, 1) ?></strong><?= stars_html($avg) ?><div class="small text-soft mt-1"><?= $all ?> reviews</div></div>
      <div class="rating-bars">
        <?php for ($i = 5; $i >= 1; $i--): $n = (int) ($dist[$i] ?? 0); ?>
          <a class="rating-bar" href="<?= e(query_url(['rating' => $rating === $i ? null : $i, 'page' => null])) ?>" style="<?= $rating === $i ? 'font-weight:700;color:var(--primary)' : '' ?>"><span><?= $i ?>★</span><?= progress_bar($all ? $n * 100 / $all : 0) ?><span><?= $n ?></span></a>
        <?php endfor; ?>
      </div>
      <hr>
      <form method="get"><input type="hidden" name="rating" value="<?= $rating ?: '' ?>">
        <label class="form-label">Course</label><select class="form-select" name="course_id" data-autosubmit><option value="">All courses</option><?= managed_course_options($courseId ?: null) ?></select>
      </form>
    </div>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('message-square-quote') ?>Reviews <?= $rating ? '· ' . $rating . ' stars' : '' ?></h3></div>
    <?php if (!$rows): ?><?= empty_state('star', 'No reviews found') ?><?php else: ?>
      <div class="card-body" style="padding-top:0;padding-bottom:0">
        <?php foreach ($rows as $r): ?>
          <div class="review">
            <?= avatar_html($r) ?>
            <div class="review-body">
              <div class="review-head"><strong><?= e($r['name']) ?></strong><?= stars_html($r['rating']) ?><small><?= time_ago($r['created_at']) ?></small></div>
              <a class="small" href="<?= e(url('courses/view.php?id=' . $r['course_id'] . '#reviews')) ?>"><?= e($r['course_title']) ?></a>
              <p><?= e($r['comment'] ?: '(no comment)') ?></p>
            </div>
            <form method="post" data-confirm="Remove this review? The student will be notified." data-confirm-ok="Remove"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Remove"><?= icon('trash-2') ?></button></form>
          </div>
        <?php endforeach; ?>
      </div>
      <?= pagination_links($p) ?>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
