<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$iconChoices = ['code-xml', 'terminal', 'chart-line', 'brain-circuit', 'database', 'cloud', 'shield-check', 'palette', 'briefcase', 'book-open', 'calculator',
                'flask-conical', 'globe', 'camera', 'music', 'smartphone', 'cpu', 'languages', 'heart-pulse', 'megaphone'];

if (is_post()) {
    verify_csrf();
    $id = int_post('id');
    if (post('action') === 'save') {
        $data = ['name' => post('name'), 'description' => post('description'), 'icon' => post('icon'), 'color' => post('color')];
        $errors = validate($data, ['name' => 'required|min:2|max:100', 'description' => 'max:500']);
        if (!in_array($data['icon'], $iconChoices, true)) $data['icon'] = 'book-open';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $data['color'])) $data['color'] = '#2f5bea';
        $slug = slugify($data['name']);
        if (!$errors && fetch_value('SELECT 1 FROM categories WHERE (name = ? OR slug = ?) AND id <> ?', [$data['name'], $slug, $id])) $errors['name'] = 'A category with this name already exists.';
        if ($errors) { flash('error', reset($errors)); back('admin/categories.php'); }
        if ($id) {
            q('UPDATE categories SET name = ?, slug = ?, description = ?, icon = ?, color = ? WHERE id = ?', [$data['name'], $slug, $data['description'] ?: null, $data['icon'], $data['color'], $id]);
            audit('category_updated', 'category', $id, $data['name']);
            flash('success', 'Category updated.');
        } else {
            q('INSERT INTO categories (name, slug, description, icon, color) VALUES (?,?,?,?,?)', [$data['name'], $slug, $data['description'] ?: null, $data['icon'], $data['color']]);
            audit('category_created', 'category', last_id(), $data['name']);
            flash('success', 'Category created.');
        }
    } elseif (post('action') === 'delete') {
        $n = (int) fetch_value('SELECT COUNT(*) FROM courses WHERE category_id = ?', [$id]);
        if ($n) {
            flash('error', "This category is used by $n course(s). Move those courses to another category first.");
        } else {
            $name = fetch_value('SELECT name FROM categories WHERE id = ?', [$id]);
            q('DELETE FROM categories WHERE id = ?', [$id]);
            audit('category_deleted', 'category', $id, (string) $name);
            flash('success', 'Category deleted.');
        }
    }
    redirect('admin/categories.php');
}

$cats = fetch_all("SELECT cat.*, COUNT(DISTINCT c.id) AS courses, SUM(c.status = 'published') AS published,
    (SELECT COUNT(*) FROM enrollments e JOIN courses c2 ON c2.id = e.course_id WHERE c2.category_id = cat.id) AS enrollments
    FROM categories cat LEFT JOIN courses c ON c.category_id = cat.id GROUP BY cat.id ORDER BY cat.name");

$pageTitle = 'Categories';
$activeNav = 'categories';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Course Categories</h1><p>Organise the catalog so learners can find the right courses quickly.</p></div>
  <div class="page-actions"><button class="btn btn-primary" data-modal-open="#catModal" data-reset data-fill='<?= e(json_encode(['_title' => 'New category', 'id' => '', 'color' => '#2f5bea', 'icon' => 'book-open'])) ?>'><?= icon('circle-plus') ?>New category</button></div>
</div>

<?php if (!$cats): ?>
  <div class="card"><?= empty_state('tags', 'No categories yet', 'Create your first category to start organising courses.') ?></div>
<?php else: ?>
<div class="grid grid-auto">
  <?php foreach ($cats as $c): ?>
    <div class="card card-hover">
      <div class="card-body">
        <div class="flex items-start gap-3">
          <span class="stat-icon" style="background:<?= e($c['color']) ?>;color:#fff"><?= icon($c['icon']) ?></span>
          <div class="flex-1">
            <h3 class="mb-1"><?= e($c['name']) ?></h3>
            <p class="small text-muted mb-0"><?= e($c['description'] ?: 'No description') ?></p>
          </div>
        </div>
        <div class="flex gap-2 mt-3 flex-wrap">
          <span class="tag"><?= icon('book-open') ?><?= (int) $c['courses'] ?> courses</span>
          <span class="tag"><?= icon('circle-check') ?><?= (int) $c['published'] ?> live</span>
          <span class="tag"><?= icon('users') ?><?= (int) $c['enrollments'] ?> enrollments</span>
        </div>
      </div>
      <div class="card-footer flex-between">
        <a class="small fw-600" href="<?= e(url('courses/index.php?category=' . $c['id'])) ?>">View in catalog →</a>
        <div class="flex gap-1">
          <button class="btn btn-ghost btn-icon" title="Edit" data-modal-open="#catModal" data-fill='<?= e(json_encode(['_title' => 'Edit category', 'id' => $c['id'], 'name' => $c['name'], 'description' => $c['description'], 'icon' => $c['icon'], 'color' => $c['color']])) ?>'><?= icon('pencil') ?></button>
          <form method="post" data-confirm="Delete the category “<?= e($c['name']) ?>”?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete"><?= icon('trash-2') ?></button></form>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="modal" id="catModal" hidden>
  <div class="modal-dialog">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
      <div class="modal-header"><h3><?= icon('tags') ?><span data-modal-title>New category</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-group"><label class="form-label">Name<span class="req">*</span></label><input class="form-control" name="name" required maxlength="100"></div>
        <div class="form-group"><label class="form-label">Description</label><textarea class="form-control" name="description" rows="3" maxlength="500"></textarea></div>
        <div class="form-grid">
          <div class="form-group"><label class="form-label">Icon</label><select class="form-select" name="icon"><?php foreach ($iconChoices as $ic): ?><option value="<?= e($ic) ?>"><?= e($ic) ?></option><?php endforeach; ?></select></div>
          <div class="form-group"><label class="form-label">Colour</label><input class="form-control" type="color" name="color" value="#2f5bea" style="padding:4px"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary" type="submit"><?= icon('save') ?>Save category</button></div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
