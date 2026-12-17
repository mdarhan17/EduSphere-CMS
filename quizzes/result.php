<?php
/** Quiz result & answer review. Visible to the student who took it and to course managers. */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$attempt = fetch_one("SELECT a.*, u.name AS student FROM quiz_attempts a JOIN users u ON u.id = a.user_id WHERE a.id = ? AND a.status <> 'in_progress'", [int_get('attempt')]) ?? abort(404, 'Result not found.');
$quiz = fetch_one('SELECT * FROM quizzes WHERE id = ?', [$attempt['quiz_id']]);
$course = get_course((int) $quiz['course_id']);
$isOwner = (int) $attempt['user_id'] === (int) $user['id'];
if (!$isOwner && !can_manage_course($course)) abort(403, 'You cannot view this result.');

$questions = fetch_all('SELECT qq.*, ans.option_id AS chosen, ans.is_correct AS got_it, ans.points_awarded FROM quiz_questions qq
    LEFT JOIN quiz_answers ans ON ans.question_id = qq.id AND ans.attempt_id = ? WHERE qq.quiz_id = ? ORDER BY qq.sort_order, qq.id', [$attempt['id'], $quiz['id']]);
$options = [];
if ($questions) {
    $ids = array_column($questions, 'id');
    foreach (fetch_all('SELECT * FROM quiz_options WHERE question_id IN (' . in_placeholders($ids) . ') ORDER BY sort_order, id', $ids) as $o) $options[$o['question_id']][] = $o;
}
$correct = count(array_filter($questions, fn($q) => $q['got_it']));
$unanswered = count(array_filter($questions, fn($q) => $q['chosen'] === null));
$secs = strtotime($attempt['submitted_at']) - strtotime($attempt['started_at']);
$used = (int) fetch_value("SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = ? AND user_id = ? AND status <> 'in_progress'", [$quiz['id'], $attempt['user_id']]);
$canRetake = $isOwner && $quiz['status'] === 'published' && (!$quiz['max_attempts'] || $used < $quiz['max_attempts']);
$pct = round((float) $attempt['percentage']);
$classAvg = (float) fetch_value("SELECT AVG(percentage) FROM quiz_attempts WHERE quiz_id = ? AND status <> 'in_progress'", [$quiz['id']]);

$pageTitle = 'Result · ' . $quiz['title'];
$activeNav = 'quizzes';
include __DIR__ . '/../includes/header.php';
?>
<div class="quiz-shell">
  <div class="breadcrumb"><a href="<?= e(url($isOwner ? 'quizzes/index.php' : 'quizzes/attempts.php?quiz_id=' . $quiz['id'])) ?>"><?= $isOwner ? 'Quizzes' : 'Quiz results' ?></a><?= icon('chevron-right') ?><span><?= e($quiz['title']) ?></span></div>
  <div class="card mb-section">
    <div class="card-body result-hero <?= $attempt['passed'] ? 'passed' : 'failed' ?>">
      <div class="ring" style="--p:<?= $pct ?>"><div><strong><?= $pct ?>%</strong><small><?= rtrim(rtrim((string) $attempt['score'], '0'), '.') ?>/<?= rtrim(rtrim((string) $attempt['total_points'], '0'), '.') ?> pts</small></div></div>
      <h1 class="mb-1"><?= $attempt['passed'] ? 'Congratulations, you passed! 🎉' : 'Not quite there yet' ?></h1>
      <p class="text-muted"><?= $isOwner ? '' : e($attempt['student']) . ' · ' ?><?= e($quiz['title']) ?> · pass mark <?= (int) $quiz['pass_percentage'] ?>%</p>
      <div class="flex gap-2 flex-wrap" style="justify-content:center">
        <span class="tag"><?= icon('circle-check') ?><?= $correct ?> correct</span>
        <span class="tag"><?= icon('circle-x') ?><?= count($questions) - $correct - $unanswered ?> incorrect</span>
        <span class="tag"><?= icon('circle-dashed') ?><?= $unanswered ?> unanswered</span>
        <span class="tag"><?= icon('timer') ?><?= floor($secs / 60) ?>m <?= $secs % 60 ?>s</span>
        <span class="tag"><?= icon('users') ?>Class average <?= round($classAvg) ?>%</span>
        <?php if ($attempt['status'] === 'expired'): ?><span class="badge badge-danger">Submitted after time limit</span><?php endif; ?>
      </div>
    </div>
    <div class="card-footer flex-between flex-wrap">
      <a class="btn btn-ghost" href="<?= e(url('lessons/learn.php?course_id=' . $course['id'])) ?>"><?= icon('arrow-left') ?>Back to course</a>
      <?php if ($canRetake): ?><a class="btn btn-primary" href="<?= e(url('quizzes/take.php?id=' . $quiz['id'])) ?>"><?= icon('rotate-ccw') ?>Retake quiz</a><?php endif; ?>
    </div>
  </div>

  <h2>Answer review</h2>
  <?php foreach ($questions as $i => $qq): ?>
    <div class="card question-card">
      <div class="question-num"><span>Question <?= $i + 1 ?> · <?= $qq['got_it'] ? '<span class="text-success">Correct</span>' : ($qq['chosen'] === null ? '<span class="text-warning">Not answered</span>' : '<span class="text-danger">Incorrect</span>') ?></span><span><?= rtrim(rtrim((string) ($qq['points_awarded'] ?? 0), '0'), '.') ?: 0 ?>/<?= (int) $qq['points'] ?> pts</span></div>
      <div class="question-text"><?= nl2p($qq['question']) ?></div>
      <?php foreach ($options[$qq['id']] ?? [] as $o):
          $isChosen = (int) $qq['chosen'] === (int) $o['id'];
          $cls = $o['is_correct'] ? 'correct' : ($isChosen ? 'wrong' : ''); ?>
        <div class="option <?= $cls ?>" style="cursor:default">
          <?= icon($o['is_correct'] ? 'circle-check' : ($isChosen ? 'circle-x' : 'circle'), $o['is_correct'] ? 'text-success' : ($isChosen ? 'text-danger' : 'text-soft')) ?>
          <span><?= e($o['option_text']) ?></span>
          <?php if ($isChosen): ?><span class="opt-mark"><?= $isOwner ? 'Your answer' : 'Selected' ?></span><?php elseif ($o['is_correct']): ?><span class="opt-mark">Correct answer</span><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($qq['explanation']): ?><div class="explanation"><?= icon('lightbulb', 'icon-sm') ?> <strong>Explanation:</strong> <?= e($qq['explanation']) ?></div><?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
