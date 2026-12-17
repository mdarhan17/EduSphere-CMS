<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];
$isManager = in_array($user['role'], ['admin', 'instructor'], true);

if ($isManager) {
    if (is_post()) {
        verify_csrf();
        $action = post('action');
        if ($action === 'save') {
            $course = get_course(int_post('course_id'));
            if (!$course || !can_manage_course($course)) abort(403, 'You cannot add quizzes to this course.');
            $data = ['title' => post('title'), 'description' => post('description'), 'time_limit_minutes' => post('time_limit_minutes', '15'), 'pass_percentage' => post('pass_percentage', '50'), 'max_attempts' => post('max_attempts', '3'), 'status' => post('status', 'draft')];
            $errors = validate($data, ['title' => 'required|min:3|max:180', 'description' => 'max:2000', 'time_limit_minutes' => 'required|integer|between:0,600', 'pass_percentage' => 'required|integer|between:0,100', 'max_attempts' => 'required|integer|between:0,50', 'status' => 'in:draft,published'],
                ['time_limit_minutes' => 'Time limit', 'pass_percentage' => 'Pass percentage', 'max_attempts' => 'Max attempts']);
            if ($errors) { flash('error', reset($errors)); back('quizzes/index.php'); }
            $vals = [$course['id'], $data['title'], $data['description'] ?: null, (int) $data['time_limit_minutes'], (int) $data['pass_percentage'], (int) $data['max_attempts'], post('shuffle_questions') ? 1 : 0, $data['status']];
            if ($qid = int_post('id')) {
                $existing = fetch_one('SELECT * FROM quizzes WHERE id = ?', [$qid]) ?? abort(404);
                if (!can_manage_course(get_course((int) $existing['course_id']))) abort(403);
                if ($data['status'] === 'published' && !fetch_value('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ?', [$qid])) { flash('error', 'Add at least one question before publishing.'); back('quizzes/index.php'); }
                q('UPDATE quizzes SET course_id = ?, title = ?, description = ?, time_limit_minutes = ?, pass_percentage = ?, max_attempts = ?, shuffle_questions = ?, status = ? WHERE id = ?', array_merge($vals, [$qid]));
                if ($existing['status'] !== 'published' && $data['status'] === 'published') {
                    notify_many(course_student_ids((int) $course['id']), 'quiz', 'New quiz available', '"' . $data['title'] . '" is now open in ' . $course['title'] . '.', 'quizzes/take.php?id=' . $qid);
                }
                flash('success', 'Quiz updated.');
                back('quizzes/index.php');
            }
            $vals[7] = 'draft';
            q('INSERT INTO quizzes (course_id, title, description, time_limit_minutes, pass_percentage, max_attempts, shuffle_questions, status, created_by) VALUES (?,?,?,?,?,?,?,?,?)', array_merge($vals, [$uid]));
            $qid = last_id();
            audit('quiz_created', 'quiz', $qid, $data['title']);
            flash('success', 'Quiz created. Add questions, then publish it.');
            redirect('quizzes/questions.php?quiz_id=' . $qid);
        }
        $quiz = fetch_one('SELECT * FROM quizzes WHERE id = ?', [int_post('id')]) ?? abort(404);
        if (!can_manage_course(get_course((int) $quiz['course_id']))) abort(403);
        if ($action === 'delete') {
            q('DELETE FROM quizzes WHERE id = ?', [$quiz['id']]);
            audit('quiz_deleted', 'quiz', $quiz['id'], $quiz['title']);
            flash('success', 'Quiz deleted.');
        } elseif ($action === 'toggle') {
            $new = $quiz['status'] === 'published' ? 'draft' : 'published';
            if ($new === 'published' && !fetch_value('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ?', [$quiz['id']])) {
                flash('error', 'Add at least one question before publishing.');
            } else {
                q('UPDATE quizzes SET status = ? WHERE id = ?', [$new, $quiz['id']]);
                if ($new === 'published') notify_many(course_student_ids((int) $quiz['course_id']), 'quiz', 'New quiz available', '"' . $quiz['title'] . '" is now open.', 'quizzes/take.php?id=' . $quiz['id']);
                flash('success', $new === 'published' ? 'Quiz published — students can now attempt it.' : 'Quiz moved to draft.');
            }
        }
        back('quizzes/index.php');
    }

    [$scope, $params] = course_scope($user);
    $courseId = int_get('course_id');
    $where = $scope;
    if ($courseId) { $where .= ' AND c.id = ?'; $params[] = $courseId; }
    $rows = fetch_all("SELECT qz.*, c.title AS course_title,
        (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = qz.id) AS questions,
        (SELECT COALESCE(SUM(points),0) FROM quiz_questions qq WHERE qq.quiz_id = qz.id) AS points,
        (SELECT COUNT(*) FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.status <> 'in_progress') AS attempts,
        (SELECT COUNT(DISTINCT a.user_id) FROM quiz_attempts a WHERE a.quiz_id = qz.id) AS takers,
        (SELECT ROUND(AVG(a.percentage)) FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.status <> 'in_progress') AS avg_pct,
        (SELECT ROUND(AVG(a.passed) * 100) FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.status <> 'in_progress') AS pass_rate
        FROM quizzes qz JOIN courses c ON c.id = qz.course_id WHERE $where ORDER BY qz.created_at DESC", $params);

    $pageTitle = 'Quizzes';
    $activeNav = 'quizzes';
    include __DIR__ . '/../includes/header.php';
    ?>
    <div class="page-header">
      <div><h1>Quizzes &amp; Exams</h1><p>Build timed assessments with automatic evaluation and result analysis.</p></div>
      <div class="page-actions">
        <form method="get"><select class="form-select" name="course_id" data-autosubmit><option value="">All my courses</option><?= managed_course_options($courseId ?: null) ?></select></form>
        <button class="btn btn-primary" data-modal-open="#quizModal" data-reset data-fill='<?= e(json_encode(['_title' => 'New quiz', 'id' => '', 'course_id' => $courseId ?: '', 'time_limit_minutes' => 15, 'pass_percentage' => (int) setting('default_pass_percentage', 50), 'max_attempts' => 3, 'status' => 'draft'])) ?>'><?= icon('circle-plus') ?>New quiz</button>
      </div>
    </div>
    <div class="stats-grid">
      <?= stat_card('list-checks', 'Quizzes', count($rows), 'blue', count(array_filter($rows, fn($r) => $r['status'] === 'published')) . ' published') ?>
      <?= stat_card('circle-help', 'Questions', array_sum(array_column($rows, 'questions')), 'purple') ?>
      <?= stat_card('pencil-line', 'Attempts', array_sum(array_column($rows, 'attempts')), 'cyan') ?>
      <?php $withAtt = array_filter($rows, fn($r) => $r['attempts'] > 0); ?>
      <?= stat_card('target', 'Avg. pass rate', $withAtt ? round(array_sum(array_column($withAtt, 'pass_rate')) / count($withAtt)) . '%' : '—', 'green') ?>
    </div>
    <?php if (!$rows): ?>
      <div class="card"><?= empty_state('list-checks', 'No quizzes yet', 'Create a quiz with multiple-choice and true/false questions.') ?></div>
    <?php else: ?>
    <div class="grid grid-auto">
      <?php foreach ($rows as $qz): $fill = ['_title' => 'Edit quiz', 'id' => $qz['id'], 'course_id' => $qz['course_id'], 'title' => $qz['title'], 'description' => $qz['description'], 'time_limit_minutes' => $qz['time_limit_minutes'], 'pass_percentage' => $qz['pass_percentage'], 'max_attempts' => $qz['max_attempts'], 'shuffle_questions' => $qz['shuffle_questions'], 'status' => $qz['status']]; ?>
        <div class="card card-hover">
          <div class="card-body">
            <div class="flex-between mb-2"><span class="small text-soft fw-600"><?= e(str_limit($qz['course_title'], 36)) ?></span><?= status_badge($qz['status']) ?></div>
            <h3 class="mb-2"><a href="<?= e(url('quizzes/questions.php?quiz_id=' . $qz['id'])) ?>" style="color:inherit"><?= e($qz['title']) ?></a></h3>
            <div class="flex gap-2 flex-wrap mb-3">
              <span class="tag"><?= icon('circle-help') ?><?= (int) $qz['questions'] ?> questions</span>
              <span class="tag"><?= icon('timer') ?><?= $qz['time_limit_minutes'] ? (int) $qz['time_limit_minutes'] . ' min' : 'No limit' ?></span>
              <span class="tag"><?= icon('target') ?>Pass <?= (int) $qz['pass_percentage'] ?>%</span>
            </div>
            <div class="grid grid-3" style="gap:8px;text-align:center">
              <div><div class="fw-700"><?= (int) $qz['takers'] ?></div><div class="xsmall text-soft">Students</div></div>
              <div><div class="fw-700"><?= $qz['avg_pct'] !== null ? (int) $qz['avg_pct'] . '%' : '—' ?></div><div class="xsmall text-soft">Avg score</div></div>
              <div><div class="fw-700"><?= $qz['pass_rate'] !== null ? (int) $qz['pass_rate'] . '%' : '—' ?></div><div class="xsmall text-soft">Pass rate</div></div>
            </div>
          </div>
          <div class="card-footer flex-between">
            <div class="flex gap-1">
              <a class="btn btn-soft btn-sm" href="<?= e(url('quizzes/questions.php?quiz_id=' . $qz['id'])) ?>"><?= icon('list-plus') ?>Questions</a>
              <a class="btn btn-ghost btn-sm" href="<?= e(url('quizzes/attempts.php?quiz_id=' . $qz['id'])) ?>"><?= icon('chart-column') ?>Results</a>
            </div>
            <div class="dropdown" data-dropdown><button class="btn btn-ghost btn-icon" data-dropdown-toggle><?= icon('ellipsis-vertical') ?></button>
              <div class="dropdown-menu">
                <button class="dropdown-item" data-modal-open="#quizModal" data-fill='<?= e(json_encode($fill)) ?>'><?= icon('settings') ?>Settings</button>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $qz['id'] ?>"><button class="dropdown-item"><?= icon($qz['status'] === 'published' ? 'eye-off' : 'send') ?><?= $qz['status'] === 'published' ? 'Unpublish' : 'Publish' ?></button></form>
                <form method="post" data-confirm="Delete “<?= e($qz['title']) ?>” including all attempts?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $qz['id'] ?>"><button class="dropdown-item text-danger"><?= icon('trash-2') ?>Delete</button></form>
              </div></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="modal" id="quizModal" hidden>
      <div class="modal-dialog">
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id">
          <div class="modal-header"><h3><?= icon('list-checks') ?><span data-modal-title>New quiz</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
          <div class="modal-body">
            <div class="form-grid">
              <div class="form-group full"><label class="form-label">Course<span class="req">*</span></label><select class="form-select" name="course_id" required><option value="">Select course</option><?= managed_course_options() ?></select></div>
              <div class="form-group full"><label class="form-label">Quiz title<span class="req">*</span></label><input class="form-control" name="title" required maxlength="180"></div>
              <div class="form-group full"><label class="form-label">Instructions</label><textarea class="form-control" name="description" rows="3"></textarea></div>
              <div class="form-group"><label class="form-label">Time limit (minutes) <span class="form-hint">0 = none</span></label><input class="form-control" type="number" min="0" max="600" name="time_limit_minutes"></div>
              <div class="form-group"><label class="form-label">Pass percentage</label><input class="form-control" type="number" min="0" max="100" name="pass_percentage"></div>
              <div class="form-group"><label class="form-label">Max attempts <span class="form-hint">0 = unlimited</span></label><input class="form-control" type="number" min="0" max="50" name="max_attempts"></div>
              <div class="form-group"><label class="form-label">Status</label><select class="form-select" name="status"><?= select_options(['draft' => 'Draft', 'published' => 'Published']) ?></select></div>
              <div class="form-group full"><label class="switch"><input type="checkbox" name="shuffle_questions" value="1"><span class="track"></span>Shuffle question order for each attempt</label></div>
            </div>
          </div>
          <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary"><?= icon('save') ?>Save quiz</button></div>
        </form>
      </div>
    </div>
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

/* ===================================================================== STUDENT */
$quizzes = fetch_all("SELECT qz.*, c.title AS course_title,
    (SELECT COUNT(*) FROM quiz_questions qq WHERE qq.quiz_id = qz.id) AS questions,
    (SELECT COUNT(*) FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.user_id = ? AND a.status <> 'in_progress') AS used,
    (SELECT MAX(a.percentage) FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.user_id = ? AND a.status <> 'in_progress') AS best,
    (SELECT MAX(a.passed) FROM quiz_attempts a WHERE a.quiz_id = qz.id AND a.user_id = ?) AS passed
    FROM quizzes qz JOIN courses c ON c.id = qz.course_id JOIN enrollments e ON e.course_id = qz.course_id AND e.user_id = ? AND e.status <> 'dropped'
    WHERE qz.status = 'published' ORDER BY passed IS NULL DESC, passed ASC, qz.created_at DESC", [$uid, $uid, $uid, $uid]);
$history = fetch_all("SELECT a.*, qz.title, qz.pass_percentage, c.title AS course_title, TIMESTAMPDIFF(SECOND, a.started_at, a.submitted_at) AS secs
    FROM quiz_attempts a JOIN quizzes qz ON qz.id = a.quiz_id JOIN courses c ON c.id = qz.course_id WHERE a.user_id = ? AND a.status <> 'in_progress' ORDER BY a.submitted_at DESC LIMIT 30", [$uid]);
$attempted = array_filter($quizzes, fn($q) => $q['used'] > 0);
$avg = $history ? round(array_sum(array_column($history, 'percentage')) / count($history)) : null;
$trend = array_reverse(array_slice($history, 0, 12));

$pageTitle = 'My Quizzes';
$activeNav = 'quizzes';
$useCharts = (bool) $trend;
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1>Quizzes</h1><p>Test your knowledge and track your scores over time.</p></div></div>
<div class="stats-grid">
  <?= stat_card('list-checks', 'Available quizzes', count($quizzes), 'blue') ?>
  <?= stat_card('badge-check', 'Passed', count(array_filter($quizzes, fn($q) => $q['passed'])), 'green') ?>
  <?= stat_card('pencil-line', 'Total attempts', count($history), 'purple') ?>
  <?= stat_card('target', 'Average score', $avg !== null ? $avg . '%' : '—', 'orange') ?>
</div>
<div class="grid grid-main-side mb-section">
  <div>
    <?php if (!$quizzes): ?>
      <div class="card"><?= empty_state('list-checks', 'No quizzes available', 'Quizzes from your enrolled courses will appear here.', '<a class="btn btn-primary" href="' . e(url('courses/index.php')) . '">Browse courses</a>') ?></div>
    <?php else: ?>
      <div class="grid grid-2">
        <?php foreach ($quizzes as $qz): $left = $qz['max_attempts'] ? max(0, $qz['max_attempts'] - $qz['used']) : null; ?>
          <div class="card card-hover">
            <div class="card-body">
              <div class="flex-between mb-2"><span class="small text-soft fw-600"><?= e(str_limit($qz['course_title'], 34)) ?></span>
                <?= $qz['passed'] ? '<span class="badge badge-success">Passed</span>' : ($qz['used'] ? '<span class="badge badge-danger">Not passed</span>' : '<span class="badge badge-primary">New</span>') ?></div>
              <h3 class="mb-2"><?= e($qz['title']) ?></h3>
              <div class="flex gap-2 flex-wrap mb-3">
                <span class="tag"><?= icon('circle-help') ?><?= (int) $qz['questions'] ?> Qs</span>
                <span class="tag"><?= icon('timer') ?><?= $qz['time_limit_minutes'] ? (int) $qz['time_limit_minutes'] . ' min' : 'Untimed' ?></span>
                <span class="tag"><?= icon('target') ?><?= (int) $qz['pass_percentage'] ?>% to pass</span>
              </div>
              <?php if ($qz['best'] !== null): ?><div class="flex-between small fw-600 mb-1"><span>Best score</span><span><?= round($qz['best']) ?>%</span></div><?= progress_bar($qz['best']) ?><?php endif; ?>
            </div>
            <div class="card-footer flex-between">
              <small class="text-soft"><?= $left === null ? 'Unlimited attempts' : $left . ' attempt' . ($left === 1 ? '' : 's') . ' left' ?></small>
              <?php if ($left === 0): ?><span class="btn btn-secondary btn-sm disabled">No attempts left</span>
              <?php else: ?><a class="btn btn-primary btn-sm" href="<?= e(url('quizzes/take.php?id=' . $qz['id'])) ?>"><?= icon('play') ?><?= $qz['used'] ? 'Retake' : 'Start quiz' ?></a><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-header"><h3><?= icon('chart-line') ?>Score trend</h3></div>
    <div class="card-body">
      <?php if ($trend): ?>
        <div class="chart-box sm"><canvas id="trendChart"></canvas></div>
        <script type="application/json" data-chart-data="trendChart"><?= json_encode(['type' => 'line', 'labels' => array_map(fn($h) => date('d M', strtotime($h['submitted_at'])), $trend), 'datasets' => [['label' => 'Score %', 'data' => array_map(fn($h) => (float) $h['percentage'], $trend)]]]) ?></script>
      <?php else: ?><?= empty_state('chart-line', 'No attempts yet') ?><?php endif; ?>
    </div>
  </div>
</div>
<div class="card">
  <div class="card-header"><h3><?= icon('history') ?>Quiz history</h3></div>
  <?php if (!$history): ?><?= empty_state('history', 'No quiz attempts yet') ?><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Quiz</th><th>Date</th><th class="num">Score</th><th>Percentage</th><th>Time taken</th><th>Result</th><th></th></tr></thead>
    <tbody><?php foreach ($history as $h): ?>
      <tr>
        <td><strong><?= e($h['title']) ?></strong><div class="small text-soft"><?= e(str_limit($h['course_title'], 40)) ?></div></td>
        <td class="nowrap text-muted"><?= fmt_datetime($h['submitted_at']) ?></td>
        <td class="num"><?= rtrim(rtrim((string) $h['score'], '0'), '.') ?>/<?= rtrim(rtrim((string) $h['total_points'], '0'), '.') ?></td>
        <td><div class="progress-labeled"><?= progress_bar($h['percentage']) ?><span class="pl"><?= round($h['percentage']) ?>%</span></div></td>
        <td class="text-muted"><?= $h['secs'] !== null ? floor($h['secs'] / 60) . 'm ' . ($h['secs'] % 60) . 's' : '—' ?></td>
        <td><?= status_badge($h['passed'] ? 'passed' : 'failed') ?></td>
        <td><a class="btn btn-ghost btn-sm" href="<?= e(url('quizzes/result.php?attempt=' . $h['id'])) ?>">Review</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
