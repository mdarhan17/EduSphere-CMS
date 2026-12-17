<?php
/** Take a quiz: start screen, timed attempt, automatic evaluation. */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$quiz = fetch_one('SELECT * FROM quizzes WHERE id = ?', [int_get('id') ?: int_post('quiz_id')]) ?? abort(404, 'Quiz not found.');
[$course, $enrollment, $mode] = require_course_access((int) $quiz['course_id']);
if ($mode === 'manage') redirect('quizzes/questions.php?quiz_id=' . $quiz['id']);
if ($quiz['status'] !== 'published') abort(404, 'This quiz is not available.');
$uid = (int) $user['id'];
$qid = (int) $quiz['id'];
$limit = (int) $quiz['time_limit_minutes'] * 60;
$self = 'quizzes/take.php?id=' . $qid;

$questions = fetch_all('SELECT * FROM quiz_questions WHERE quiz_id = ? ORDER BY sort_order, id', [$qid]);
$options = [];
if ($questions) {
    $ids = array_column($questions, 'id');
    foreach (fetch_all('SELECT id, question_id, option_text, is_correct FROM quiz_options WHERE question_id IN (' . in_placeholders($ids) . ') ORDER BY sort_order, id', $ids) as $o) $options[$o['question_id']][] = $o;
}

/** Grade an attempt from submitted answers and finalise it. */
function finalise_attempt(array $attempt, array $quiz, array $questions, array $options, array $answers, int $limit): array
{
    $score = $total = 0;
    $st = db()->prepare('INSERT INTO quiz_answers (attempt_id, question_id, option_id, is_correct, points_awarded) VALUES (?,?,?,?,?)
                         ON DUPLICATE KEY UPDATE option_id = VALUES(option_id), is_correct = VALUES(is_correct), points_awarded = VALUES(points_awarded)');
    foreach ($questions as $qq) {
        $total += (int) $qq['points'];
        $chosen = isset($answers[$qq['id']]) ? (int) $answers[$qq['id']] : null;
        $valid = null;
        $correct = false;
        foreach ($options[$qq['id']] ?? [] as $o) {
            if ((int) $o['id'] === $chosen) { $valid = $chosen; $correct = (bool) $o['is_correct']; }
        }
        $pts = $correct ? (int) $qq['points'] : 0;
        $score += $pts;
        $st->execute([$attempt['id'], $qq['id'], $valid, (int) $correct, $pts]);
    }
    $pct = $total ? round($score * 100 / $total, 2) : 0;
    $passed = $pct >= (int) $quiz['pass_percentage'];
    $elapsed = time() - strtotime($attempt['started_at']);
    $status = ($limit && $elapsed > $limit + 90) ? 'expired' : 'submitted';
    q('UPDATE quiz_attempts SET submitted_at = NOW(), score = ?, total_points = ?, percentage = ?, passed = ?, status = ? WHERE id = ?',
        [$score, $total, $pct, (int) $passed, $status, $attempt['id']]);
    return [$score, $total, $pct, $passed];
}

$active = fetch_one("SELECT * FROM quiz_attempts WHERE quiz_id = ? AND user_id = ? AND status = 'in_progress' ORDER BY id DESC LIMIT 1", [$qid, $uid]);
// Auto-close attempts whose time ran out (e.g. browser closed)
if ($active && $limit && time() > strtotime($active['started_at']) + $limit + 120) {
    finalise_attempt($active, $quiz, $questions, $options, [], $limit);
    flash('warning', 'Your previous attempt timed out and was submitted automatically.');
    $active = null;
}
$used = (int) fetch_value("SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = ? AND user_id = ? AND status <> 'in_progress'", [$qid, $uid]);
$left = $quiz['max_attempts'] ? max(0, (int) $quiz['max_attempts'] - $used) : null;

if (is_post()) {
    verify_csrf();
    if (post('action') === 'start') {
        if ($active) redirect($self);
        if (!$questions) { flash('error', 'This quiz has no questions yet.'); redirect($self); }
        if ($left === 0) { flash('error', 'You have used all your attempts for this quiz.'); redirect($self); }
        q('INSERT INTO quiz_attempts (quiz_id, user_id, started_at) VALUES (?, ?, NOW())', [$qid, $uid]);
        redirect($self);
    }
    if (post('action') === 'submit') {
        if (!$active || (int) $active['id'] !== int_post('attempt_id')) { flash('error', 'This attempt is no longer active.'); redirect($self); }
        [$score, $total, $pct, $passed] = finalise_attempt($active, $quiz, $questions, $options, (array) ($_POST['answers'] ?? []), $limit);
        log_activity($uid, 'quiz', (int) $quiz['course_id'], $qid, 'Scored ' . (float) $pct . '% in ' . $quiz['title']);
        if ($passed && setting('certificate_requires_quizzes', '0') === '1') recalc_progress($uid, (int) $quiz['course_id']);
        flash($passed ? 'success' : 'warning', $passed ? "Well done! You passed with $pct%." : "You scored $pct%. The pass mark is {$quiz['pass_percentage']}%.");
        redirect('quizzes/result.php?attempt=' . $active['id']);
    }
}

$best = fetch_one("SELECT MAX(percentage) best, MAX(passed) passed FROM quiz_attempts WHERE quiz_id = ? AND user_id = ? AND status <> 'in_progress'", [$qid, $uid]);
$history = fetch_all("SELECT * FROM quiz_attempts WHERE quiz_id = ? AND user_id = ? AND status <> 'in_progress' ORDER BY id DESC", [$qid, $uid]);
$totalPoints = array_sum(array_column($questions, 'points'));

$pageTitle = $quiz['title'];
$activeNav = 'quizzes';
if ($active) $pageScripts = ['quiz.js'];
include __DIR__ . '/../includes/header.php';
?>
<div class="quiz-shell">
<div class="breadcrumb"><a href="<?= e(url('quizzes/index.php')) ?>">Quizzes</a><?= icon('chevron-right') ?><a href="<?= e(url('courses/view.php?id=' . $course['id'])) ?>"><?= e($course['title']) ?></a></div>

<?php if (!$active): ?>
  <div class="card mb-section">
    <div class="card-body result-hero">
      <div class="stat-icon tone-purple" style="margin:0 auto 14px;width:64px;height:64px"><?= icon('list-checks') ?></div>
      <h1><?= e($quiz['title']) ?></h1>
      <p class="text-muted" style="max-width:560px;margin:0 auto 18px"><?= e($quiz['description'] ?: 'Answer all questions to the best of your ability.') ?></p>
      <div class="flex gap-2 flex-wrap" style="justify-content:center">
        <span class="tag"><?= icon('circle-help') ?><?= count($questions) ?> questions</span>
        <span class="tag"><?= icon('award') ?><?= $totalPoints ?> points</span>
        <span class="tag"><?= icon('timer') ?><?= $limit ? (int) $quiz['time_limit_minutes'] . ' minutes' : 'No time limit' ?></span>
        <span class="tag"><?= icon('target') ?>Pass mark <?= (int) $quiz['pass_percentage'] ?>%</span>
        <span class="tag"><?= icon('repeat') ?><?= $left === null ? 'Unlimited attempts' : $left . ' of ' . (int) $quiz['max_attempts'] . ' attempts left' ?></span>
      </div>
      <?php if ($best['best'] !== null): ?><p class="mt-3 mb-0">Your best score: <strong><?= round($best['best']) ?>%</strong> <?= $best['passed'] ? status_badge('passed') : status_badge('failed') ?></p><?php endif; ?>
    </div>
    <div class="card-footer flex-between flex-wrap">
      <ul class="small text-muted" style="margin:0;padding-left:18px">
        <li>The timer starts when you click Start and continues even if you leave the page.</li>
        <li>Your answers are submitted automatically when time runs out.</li>
      </ul>
      <?php if (!$questions): ?><button class="btn btn-secondary btn-lg" disabled>No questions yet</button>
      <?php elseif ($left === 0): ?><button class="btn btn-secondary btn-lg" disabled><?= icon('lock') ?>No attempts left</button>
      <?php else: ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="quiz_id" value="<?= $qid ?>"><input type="hidden" name="action" value="start"><button class="btn btn-primary btn-lg"><?= icon('play') ?><?= $used ? 'Start new attempt' : 'Start quiz' ?></button></form>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($history): ?>
    <div class="card">
      <div class="card-header"><h3><?= icon('history') ?>Your attempts</h3></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>#</th><th>Date</th><th class="num">Score</th><th>Percentage</th><th>Result</th><th></th></tr></thead>
        <tbody><?php foreach ($history as $i => $h): ?>
          <tr><td><?= count($history) - $i ?></td><td class="text-muted"><?= fmt_datetime($h['submitted_at']) ?></td><td class="num"><?= rtrim(rtrim((string) $h['score'], '0'), '.') ?>/<?= rtrim(rtrim((string) $h['total_points'], '0'), '.') ?></td>
            <td><div class="progress-labeled"><?= progress_bar($h['percentage']) ?><span class="pl"><?= round($h['percentage']) ?>%</span></div></td>
            <td><?= status_badge($h['passed'] ? 'passed' : 'failed') ?><?= $h['status'] === 'expired' ? ' ' . status_badge('expired') : '' ?></td>
            <td><a class="btn btn-ghost btn-sm" href="<?= e(url('quizzes/result.php?attempt=' . $h['id'])) ?>">Review</a></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    </div>
  <?php endif; ?>

<?php else:
    $remaining = $limit ? max(0, strtotime($active['started_at']) + $limit - time()) : 0;
    if ($quiz['shuffle_questions']) { mt_srand((int) $active['id']); shuffle($questions); mt_srand(); } ?>
  <form method="post" id="quizForm" data-no-loading data-remaining="<?= $remaining ?>" data-timed="<?= $limit ? 1 : 0 ?>">
    <?= csrf_field() ?><input type="hidden" name="quiz_id" value="<?= $qid ?>"><input type="hidden" name="action" value="submit"><input type="hidden" name="attempt_id" value="<?= (int) $active['id'] ?>">
    <div class="quiz-top">
      <div><strong><?= e($quiz['title']) ?></strong><div class="small text-muted"><span data-answered>0</span> of <?= count($questions) ?> answered</div></div>
      <div class="flex items-center gap-2">
        <?php if ($limit): ?><span class="quiz-timer" data-timer><?= icon('timer') ?><span data-timer-text><?= sprintf('%02d:%02d', intdiv($remaining, 60), $remaining % 60) ?></span></span><?php endif; ?>
        <button class="btn btn-primary" type="submit" data-quiz-submit><?= icon('send') ?>Submit</button>
      </div>
    </div>
    <div class="progress mb-3" data-answer-progress><span style="width:0%"></span></div>
    <?php foreach ($questions as $i => $qq): ?>
      <div class="card question-card" data-question>
        <div class="question-num"><span>Question <?= $i + 1 ?> of <?= count($questions) ?></span><span><?= (int) $qq['points'] ?> pt<?= $qq['points'] > 1 ? 's' : '' ?></span></div>
        <div class="question-text"><?= nl2p($qq['question']) ?></div>
        <?php foreach ($options[$qq['id']] ?? [] as $o): ?>
          <label class="option"><input type="radio" name="answers[<?= (int) $qq['id'] ?>]" value="<?= (int) $o['id'] ?>"><span><?= e($o['option_text']) ?></span></label>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <div class="flex-between mt-3">
      <span class="small text-muted">Review your answers before submitting.</span>
      <button class="btn btn-primary btn-lg" type="submit" data-quiz-submit><?= icon('send') ?>Submit answers</button>
    </div>
  </form>
<?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
