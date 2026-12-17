<?php
/** Quiz question manager (MCQ & True/False). */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin', 'instructor');
$quiz = fetch_one('SELECT * FROM quizzes WHERE id = ?', [int_get('quiz_id') ?: int_post('quiz_id')]) ?? abort(404, 'Quiz not found.');
$course = require_manageable_course((int) $quiz['course_id']);
$qid = (int) $quiz['id'];
$back = 'quizzes/questions.php?quiz_id=' . $qid;

if (is_post()) {
    verify_csrf();
    $action = post('action');
    if ($action === 'save_question') {
        $type = post('type') === 'true_false' ? 'true_false' : 'mcq';
        $text = post('question');
        $points = int_post('points', 1);
        if (mb_strlen($text) < 5) { flash('error', 'Question text must be at least 5 characters.'); redirect($back); }
        if ($points < 1 || $points > 100) { flash('error', 'Points must be between 1 and 100.'); redirect($back); }
        if ($type === 'mcq') {
            $opts = array_values(array_filter(array_map('trim', (array) ($_POST['options'] ?? [])), fn($o) => $o !== ''));
            $rawOpts = array_map('trim', (array) ($_POST['options'] ?? []));
            $correctIdx = int_post('correct', -1);
            if (count($opts) < 2) { flash('error', 'Multiple-choice questions need at least two options.'); redirect($back); }
            if (!isset($rawOpts[$correctIdx]) || $rawOpts[$correctIdx] === '') { flash('error', 'Mark which option is correct.'); redirect($back); }
            $options = [];
            foreach ($rawOpts as $i => $o) if ($o !== '') $options[] = [mb_substr($o, 0, 500), (int) ($i === $correctIdx)];
        } else {
            $isTrue = post('tf_correct', 'true') === 'true';
            $options = [['True', (int) $isTrue], ['False', (int) !$isTrue]];
        }
        db()->beginTransaction();
        if ($questionId = int_post('id')) {
            fetch_value('SELECT 1 FROM quiz_questions WHERE id = ? AND quiz_id = ?', [$questionId, $qid]) ?: abort(404);
            q('UPDATE quiz_questions SET question = ?, type = ?, points = ?, explanation = ? WHERE id = ?', [$text, $type, $points, post('explanation') ?: null, $questionId]);
            $existing = array_column(fetch_all('SELECT id FROM quiz_options WHERE question_id = ? ORDER BY sort_order, id', [$questionId]), 'id');
            foreach ($options as $i => [$ot, $corr]) {
                if (isset($existing[$i])) q('UPDATE quiz_options SET option_text = ?, is_correct = ?, sort_order = ? WHERE id = ?', [$ot, $corr, $i + 1, $existing[$i]]);
                else q('INSERT INTO quiz_options (question_id, option_text, is_correct, sort_order) VALUES (?,?,?,?)', [$questionId, $ot, $corr, $i + 1]);
            }
            foreach (array_slice($existing, count($options)) as $oldId) q('DELETE FROM quiz_options WHERE id = ?', [$oldId]);
            $msg = 'Question updated.';
        } else {
            $next = (int) fetch_value('SELECT COALESCE(MAX(sort_order),0) + 1 FROM quiz_questions WHERE quiz_id = ?', [$qid]);
            q('INSERT INTO quiz_questions (quiz_id, question, type, points, explanation, sort_order) VALUES (?,?,?,?,?,?)', [$qid, $text, $type, $points, post('explanation') ?: null, $next]);
            $questionId = last_id();
            foreach ($options as $i => [$ot, $corr]) q('INSERT INTO quiz_options (question_id, option_text, is_correct, sort_order) VALUES (?,?,?,?)', [$questionId, $ot, $corr, $i + 1]);
            $msg = 'Question added.';
        }
        db()->commit();
        flash('success', $msg);
    } elseif ($action === 'delete_question') {
        q('DELETE FROM quiz_questions WHERE id = ? AND quiz_id = ?', [int_post('id'), $qid]);
        flash('success', 'Question deleted.');
    } elseif ($action === 'publish') {
        if (!fetch_value('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ?', [$qid])) { flash('error', 'Add at least one question first.'); redirect($back); }
        $new = $quiz['status'] === 'published' ? 'draft' : 'published';
        q('UPDATE quizzes SET status = ? WHERE id = ?', [$new, $qid]);
        if ($new === 'published') notify_many(course_student_ids((int) $course['id']), 'quiz', 'New quiz available', '"' . $quiz['title'] . '" is now open in ' . $course['title'] . '.', 'quizzes/take.php?id=' . $qid);
        flash('success', $new === 'published' ? 'Quiz published.' : 'Quiz unpublished.');
    }
    redirect($back);
}

$questions = fetch_all('SELECT * FROM quiz_questions WHERE quiz_id = ? ORDER BY sort_order, id', [$qid]);
$options = [];
if ($questions) {
    $ids = array_column($questions, 'id');
    foreach (fetch_all('SELECT * FROM quiz_options WHERE question_id IN (' . in_placeholders($ids) . ') ORDER BY sort_order, id', $ids) as $o) $options[$o['question_id']][] = $o;
}
$totalPoints = array_sum(array_column($questions, 'points'));

$pageTitle = 'Questions · ' . $quiz['title'];
$activeNav = 'quizzes';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('quizzes/index.php')) ?>">Quizzes</a><?= icon('chevron-right') ?><a href="<?= e(url('courses/view.php?id=' . $course['id'])) ?>"><?= e($course['title']) ?></a></div>
<div class="page-header">
  <div><h1><?= e($quiz['title']) ?></h1><p><?= count($questions) ?> questions · <?= $totalPoints ?> points · <?= $quiz['time_limit_minutes'] ? (int) $quiz['time_limit_minutes'] . ' min' : 'untimed' ?> · pass <?= (int) $quiz['pass_percentage'] ?>% · <?= status_badge($quiz['status']) ?></p></div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?= e(url('quizzes/attempts.php?quiz_id=' . $qid)) ?>"><?= icon('chart-column') ?>Results</a>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="quiz_id" value="<?= $qid ?>"><input type="hidden" name="action" value="publish"><button class="btn <?= $quiz['status'] === 'published' ? 'btn-secondary' : 'btn-success' ?>"><?= icon($quiz['status'] === 'published' ? 'eye-off' : 'send') ?><?= $quiz['status'] === 'published' ? 'Unpublish' : 'Publish quiz' ?></button></form>
    <button class="btn btn-primary" data-modal-open="#qModal" data-reset data-fill='<?= e(json_encode(['_title' => 'Add question', 'id' => '', 'type' => 'mcq', 'points' => 1, 'correct' => '0', 'tf_correct' => 'true'])) ?>'><?= icon('plus') ?>Add question</button>
  </div>
</div>

<?php if (!$questions): ?>
  <div class="card"><?= empty_state('circle-help', 'No questions yet', 'Add multiple-choice or true/false questions. Scoring is automatic.', '<button class="btn btn-primary" data-modal-open="#qModal" data-reset>Add first question</button>') ?></div>
<?php endif; ?>
<?php foreach ($questions as $i => $qq):
    $opts = $options[$qq['id']] ?? [];
    $fill = ['_title' => 'Edit question', 'id' => $qq['id'], 'question' => $qq['question'], 'type' => $qq['type'], 'points' => $qq['points'], 'explanation' => $qq['explanation']];
    if ($qq['type'] === 'mcq') { foreach ($opts as $oi => $o) { $fill["options[$oi]"] = $o['option_text']; if ($o['is_correct']) $fill['correct'] = (string) $oi; } }
    else { foreach ($opts as $o) if ($o['is_correct']) $fill['tf_correct'] = strtolower($o['option_text']) === 'true' ? 'true' : 'false'; } ?>
  <div class="card question-card">
    <div class="question-num"><span>Question <?= $i + 1 ?> · <?= $qq['type'] === 'mcq' ? 'Multiple choice' : 'True / False' ?></span><span><?= (int) $qq['points'] ?> pt<?= $qq['points'] > 1 ? 's' : '' ?></span></div>
    <div class="flex-between items-start gap-3">
      <div class="question-text flex-1"><?= nl2p($qq['question']) ?></div>
      <div class="flex gap-1">
        <button class="btn btn-ghost btn-icon" title="Edit" data-modal-open="#qModal" data-reset data-fill='<?= e(json_encode($fill)) ?>'><?= icon('pencil') ?></button>
        <form method="post" data-confirm="Delete this question?" data-confirm-ok="Delete"><?= csrf_field() ?><input type="hidden" name="quiz_id" value="<?= $qid ?>"><input type="hidden" name="action" value="delete_question"><input type="hidden" name="id" value="<?= (int) $qq['id'] ?>"><button class="btn btn-ghost btn-icon text-danger" title="Delete"><?= icon('trash-2') ?></button></form>
      </div>
    </div>
    <?php foreach ($opts as $o): ?>
      <div class="option <?= $o['is_correct'] ? 'correct' : '' ?>" style="cursor:default"><?= icon($o['is_correct'] ? 'circle-check' : 'circle', $o['is_correct'] ? 'text-success' : 'text-soft') ?><span><?= e($o['option_text']) ?></span><?php if ($o['is_correct']): ?><span class="opt-mark">Correct answer</span><?php endif; ?></div>
    <?php endforeach; ?>
    <?php if ($qq['explanation']): ?><div class="explanation"><?= icon('lightbulb', 'icon-sm') ?> <?= e($qq['explanation']) ?></div><?php endif; ?>
  </div>
<?php endforeach; ?>

<div class="modal" id="qModal" hidden>
  <div class="modal-dialog modal-lg">
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="quiz_id" value="<?= $qid ?>"><input type="hidden" name="action" value="save_question"><input type="hidden" name="id">
      <div class="modal-header"><h3><?= icon('circle-help') ?><span data-modal-title>Add question</span></h3><button type="button" class="icon-btn" data-modal-close><?= icon('x') ?></button></div>
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group full"><label class="form-label">Question<span class="req">*</span></label><textarea class="form-control" name="question" rows="3" required></textarea></div>
          <div class="form-group"><label class="form-label">Type</label><select class="form-select" name="type"><?= select_options(['mcq' => 'Multiple choice', 'true_false' => 'True / False']) ?></select></div>
          <div class="form-group"><label class="form-label">Points</label><input class="form-control" type="number" min="1" max="100" name="points" value="1"></div>
          <div class="form-group full" data-qt="mcq">
            <label class="form-label">Options <span class="form-hint">Select the radio button of the correct answer</span></label>
            <?php for ($i = 0; $i < 4; $i++): ?>
              <div class="option-row"><input type="radio" name="correct" value="<?= $i ?>" <?= $i === 0 ? 'checked' : '' ?> style="width:18px;height:18px;accent-color:var(--success)" title="Correct answer"><input class="form-control" name="options[<?= $i ?>]" placeholder="Option <?= chr(65 + $i) ?><?= $i < 2 ? ' (required)' : ' (optional)' ?>"></div>
            <?php endfor; ?>
          </div>
          <div class="form-group full" data-qt="true_false">
            <label class="form-label">Correct answer</label>
            <div class="flex gap-3"><label class="check"><input type="radio" name="tf_correct" value="true" checked> True</label><label class="check"><input type="radio" name="tf_correct" value="false"> False</label></div>
          </div>
          <div class="form-group full"><label class="form-label">Explanation <span class="form-hint">Shown to students after they submit</span></label><textarea class="form-control" name="explanation" rows="2"></textarea></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-secondary" data-modal-close>Cancel</button><button class="btn btn-primary"><?= icon('save') ?>Save question</button></div>
    </form>
  </div>
</div>
<?php
$inlineScript = <<<'HTML'
<script>
(function () {
  var m = document.getElementById('qModal');
  function sync() { var t = m.querySelector('[name=type]').value; m.querySelectorAll('[data-qt]').forEach(function (el) { el.hidden = el.dataset.qt !== t; }); }
  m.addEventListener('change', function (e) { if (e.target.name === 'type') sync(); });
  document.addEventListener('click', function (e) { if (e.target.closest('[data-modal-open="#qModal"]')) setTimeout(sync, 20); });
  sync();
})();
</script>
HTML;
include __DIR__ . '/../includes/footer.php';
