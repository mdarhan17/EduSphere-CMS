<?php
/**
 * Analytics & reporting with date-range filters and CSV / PDF / print export.
 * Admin sees everything; instructors see reports scoped to their own courses.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('admin', 'instructor');
$isAdmin = $user['role'] === 'admin';

$types = [
    'enrollments' => ['Student enrollments', 'users', 'Every enrollment with status, progress and payment.'],
    'courses'     => ['Course performance', 'book-open', 'Enrollments, completions, ratings and revenue per course.'],
    'progress'    => ['Student progress', 'trending-up', 'Lesson completion and quiz averages per learner.'],
    'quizzes'     => ['Quiz performance', 'list-checks', 'Attempts, average score and pass rate per quiz.'],
    'assignments' => ['Assignment performance', 'clipboard-list', 'Submissions, lateness and marks per assignment.'],
    'completion'  => ['Course completion statistics', 'circle-check', 'Completion rates, time to complete and certificates.'],
];
if ($isAdmin) {
    $types['instructors'] = ['Instructor activity', 'presentation', 'Courses, students, ratings and grading activity.'];
    $types['students'] = ['Student registrations', 'graduation-cap', 'Registered students with department and achievements.'];
}
$type = array_key_exists(get('type'), $types) ? get('type') : 'enrollments';
$from = DateTime::createFromFormat('Y-m-d', get('from')) ? get('from') : date('Y-m-d', strtotime('-12 months'));
$to = DateTime::createFromFormat('Y-m-d', get('to')) ? get('to') : date('Y-m-d');
$courseId = int_get('course_id');
$fromDt = $from . ' 00:00:00';
$toDt = $to . ' 23:59:59';

// course scope
$scopeIds = $isAdmin ? null : instructor_course_ids((int) $user['id']);
if ($courseId && $scopeIds !== null && !in_array($courseId, $scopeIds, true)) abort(403, 'You can only report on your own courses.');
$ids = $courseId ? [$courseId] : $scopeIds;   // null = all
$cWhere = $ids === null ? '1=1' : ($ids ? 'c.id IN (' . in_placeholders($ids) . ')' : '0=1');
$cParams = $ids ?? [];
$n = fn($v, $d = 0) => $v === null ? '—' : number_format((float) $v, $d);

$columns = $rows = $summary = [];
switch ($type) {
    case 'enrollments':
        $data = fetch_all("SELECT u.name, u.email, c.title, e.enrolled_at, e.status, e.progress, e.payment_status, e.amount_paid, e.completed_at
            FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id
            WHERE $cWhere AND e.enrolled_at BETWEEN ? AND ? ORDER BY e.enrolled_at DESC", array_merge($cParams, [$fromDt, $toDt]));
        $columns = [['Student', 'L', 3], ['Email', 'L', 3], ['Course', 'L', 4], ['Enrolled', 'L', 2], ['Status', 'L', 1.5], ['Progress', 'R', 1.3], ['Payment', 'L', 1.3], ['Amount', 'R', 1.4]];
        foreach ($data as $r) $rows[] = [$r['name'], $r['email'], $r['title'], fmt_date($r['enrolled_at']), ucfirst($r['status']), $r['progress'] . '%', ucfirst($r['payment_status']), (float) $r['amount_paid'] > 0 ? money($r['amount_paid']) : '—'];
        $summary = ['Enrollments' => count($data), 'Completed' => count(array_filter($data, fn($r) => $r['status'] === 'completed')),
            'Avg. progress' => ($data ? round(array_sum(array_column($data, 'progress')) / count($data)) : 0) . '%', 'Revenue' => currency(array_sum(array_column($data, 'amount_paid')))];
        break;

    case 'courses':
        $data = fetch_all("SELECT c.title, u.name AS instructor, c.status,
              (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.enrolled_at BETWEEN ? AND ?) AS enr,
              (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.completed_at BETWEEN ? AND ?) AS done,
              (SELECT ROUND(AVG(e.progress)) FROM enrollments e WHERE e.course_id = c.id) AS avgp,
              (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.course_id = c.id) AS rating,
              (SELECT ROUND(AVG(a.percentage)) FROM quiz_attempts a JOIN quizzes qz ON qz.id = a.quiz_id WHERE qz.course_id = c.id AND a.status <> 'in_progress') AS quizavg,
              (SELECT COALESCE(SUM(e.amount_paid),0) FROM enrollments e WHERE e.course_id = c.id AND e.enrolled_at BETWEEN ? AND ?) AS revenue
            FROM courses c JOIN users u ON u.id = c.instructor_id WHERE $cWhere ORDER BY enr DESC, c.title",
            array_merge([$fromDt, $toDt, $fromDt, $toDt, $fromDt, $toDt], $cParams));
        $columns = [['Course', 'L', 5], ['Instructor', 'L', 2.6], ['Status', 'L', 1.5], ['Enrolled', 'R', 1.3], ['Completed', 'R', 1.4], ['Avg progress', 'R', 1.6], ['Rating', 'R', 1.1], ['Quiz avg', 'R', 1.3], ['Revenue', 'R', 1.6]];
        foreach ($data as $r) $rows[] = [$r['title'], $r['instructor'], ucfirst($r['status']), (int) $r['enr'], (int) $r['done'], $n($r['avgp']) . ($r['avgp'] !== null ? '%' : ''), $r['rating'] ?? '—', $r['quizavg'] !== null ? $r['quizavg'] . '%' : '—', currency($r['revenue'])];
        $summary = ['Courses' => count($data), 'Enrollments' => array_sum(array_column($data, 'enr')), 'Completions' => array_sum(array_column($data, 'done')), 'Revenue' => currency(array_sum(array_column($data, 'revenue')))];
        $chart = ['type' => 'hbar', 'labels' => array_map(fn($r) => mb_strimwidth($r['title'], 0, 30, '…'), array_slice($data, 0, 10)), 'datasets' => [['label' => 'Enrollments', 'data' => array_map(fn($r) => (int) $r['enr'], array_slice($data, 0, 10))], ['label' => 'Completions', 'data' => array_map(fn($r) => (int) $r['done'], array_slice($data, 0, 10)), 'color' => '#12a05c']]];
        break;

    case 'progress':
        $data = fetch_all("SELECT u.name, c.title, e.progress, e.status, e.enrolled_at,
              (SELECT COUNT(*) FROM lessons l WHERE l.course_id = c.id) AS total_lessons,
              (SELECT COUNT(*) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = c.id AND lp.status = 'completed') AS done_lessons,
              (SELECT ROUND(AVG(a.percentage)) FROM quiz_attempts a JOIN quizzes qz ON qz.id = a.quiz_id WHERE qz.course_id = c.id AND a.user_id = e.user_id AND a.status <> 'in_progress') AS quizavg,
              (SELECT MAX(lp.last_viewed_at) FROM lesson_progress lp WHERE lp.user_id = e.user_id AND lp.course_id = c.id) AS last_active
            FROM enrollments e JOIN users u ON u.id = e.user_id JOIN courses c ON c.id = e.course_id
            WHERE $cWhere AND e.enrolled_at BETWEEN ? AND ? ORDER BY c.title, e.progress DESC", array_merge($cParams, [$fromDt, $toDt]));
        $columns = [['Student', 'L', 3], ['Course', 'L', 4.5], ['Lessons', 'R', 1.4], ['Progress', 'R', 1.3], ['Quiz avg', 'R', 1.3], ['Status', 'L', 1.5], ['Last active', 'L', 2]];
        foreach ($data as $r) $rows[] = [$r['name'], $r['title'], $r['done_lessons'] . '/' . $r['total_lessons'], $r['progress'] . '%', $r['quizavg'] !== null ? $r['quizavg'] . '%' : '—', ucfirst($r['status']), $r['last_active'] ? fmt_date($r['last_active']) : '—'];
        $summary = ['Learners' => count(array_unique(array_column($data, 'name'))), 'Enrollments' => count($data), 'Avg. progress' => ($data ? round(array_sum(array_column($data, 'progress')) / count($data)) : 0) . '%',
            'Not started' => count(array_filter($data, fn($r) => (int) $r['progress'] === 0))];
        break;

    case 'quizzes':
        $data = fetch_all("SELECT qz.title, c.title AS course, qz.pass_percentage, COUNT(a.id) attempts, COUNT(DISTINCT a.user_id) students,
              ROUND(AVG(a.percentage),1) avgp, ROUND(AVG(a.passed)*100) pass_rate, MAX(a.percentage) maxp
            FROM quizzes qz JOIN courses c ON c.id = qz.course_id
            LEFT JOIN quiz_attempts a ON a.quiz_id = qz.id AND a.status <> 'in_progress' AND a.submitted_at BETWEEN ? AND ?
            WHERE $cWhere GROUP BY qz.id ORDER BY attempts DESC", array_merge([$fromDt, $toDt], $cParams));
        $columns = [['Quiz', 'L', 4], ['Course', 'L', 4], ['Pass mark', 'R', 1.3], ['Attempts', 'R', 1.3], ['Students', 'R', 1.3], ['Avg score', 'R', 1.4], ['Pass rate', 'R', 1.3], ['Highest', 'R', 1.2]];
        foreach ($data as $r) $rows[] = [$r['title'], $r['course'], $r['pass_percentage'] . '%', (int) $r['attempts'], (int) $r['students'], $r['avgp'] !== null ? $r['avgp'] . '%' : '—', $r['pass_rate'] !== null ? $r['pass_rate'] . '%' : '—', $r['maxp'] !== null ? round($r['maxp']) . '%' : '—'];
        $att = array_filter($data, fn($r) => $r['attempts'] > 0);
        $summary = ['Quizzes' => count($data), 'Attempts' => array_sum(array_column($data, 'attempts')), 'Avg. score' => $att ? round(array_sum(array_column($att, 'avgp')) / count($att)) . '%' : '—', 'Avg. pass rate' => $att ? round(array_sum(array_column($att, 'pass_rate')) / count($att)) . '%' : '—'];
        $chart = ['type' => 'bar', 'labels' => array_map(fn($r) => mb_strimwidth($r['title'], 0, 26, '…'), $att), 'datasets' => [['label' => 'Average score %', 'data' => array_map(fn($r) => (float) $r['avgp'], array_values($att)), 'color' => '#7c5cf6'], ['label' => 'Pass rate %', 'data' => array_map(fn($r) => (int) $r['pass_rate'], array_values($att)), 'color' => '#0ea5b7']]];
        break;

    case 'assignments':
        $data = fetch_all("SELECT a.title, c.title AS course, a.due_date, a.max_marks,
              (SELECT COUNT(*) FROM enrollments e WHERE e.course_id = c.id AND e.status <> 'dropped') AS students,
              COUNT(s.id) subs, SUM(s.is_late) late, SUM(s.status = 'graded') graded, ROUND(AVG(CASE WHEN s.status = 'graded' THEN s.marks / a.max_marks * 100 END)) avgp
            FROM assignments a JOIN courses c ON c.id = a.course_id LEFT JOIN assignment_submissions s ON s.assignment_id = a.id
            WHERE $cWhere AND a.due_date BETWEEN ? AND ? + INTERVAL 1 YEAR GROUP BY a.id ORDER BY a.due_date DESC", array_merge($cParams, [$fromDt, $toDt]));
        $columns = [['Assignment', 'L', 4], ['Course', 'L', 3.5], ['Due', 'L', 1.8], ['Submitted', 'R', 1.5], ['Late', 'R', 1], ['Graded', 'R', 1.2], ['Avg marks', 'R', 1.4]];
        foreach ($data as $r) $rows[] = [$r['title'], $r['course'], fmt_date($r['due_date']), (int) $r['subs'] . '/' . (int) $r['students'], (int) $r['late'], (int) $r['graded'], $r['avgp'] !== null ? $r['avgp'] . '%' : '—'];
        $summary = ['Assignments' => count($data), 'Submissions' => array_sum(array_column($data, 'subs')), 'Late' => array_sum(array_column($data, 'late')), 'Awaiting grade' => array_sum(array_column($data, 'subs')) - array_sum(array_column($data, 'graded'))];
        break;

    case 'completion':
        $data = fetch_all("SELECT c.title, COUNT(e.id) enrolled, SUM(e.status = 'completed') completed, ROUND(AVG(e.progress)) avgp,
              ROUND(AVG(CASE WHEN e.status = 'completed' THEN DATEDIFF(e.completed_at, e.enrolled_at) END)) days,
              (SELECT COUNT(*) FROM certificates ce WHERE ce.course_id = c.id AND ce.issued_at BETWEEN ? AND ?) certs
            FROM courses c LEFT JOIN enrollments e ON e.course_id = c.id AND e.enrolled_at BETWEEN ? AND ?
            WHERE $cWhere AND c.status IN ('published','archived') GROUP BY c.id ORDER BY completed DESC, enrolled DESC", array_merge([$fromDt, $toDt, $fromDt, $toDt], $cParams));
        $columns = [['Course', 'L', 5], ['Enrolled', 'R', 1.3], ['Completed', 'R', 1.4], ['Completion rate', 'R', 1.8], ['Avg progress', 'R', 1.6], ['Avg days to finish', 'R', 2], ['Certificates', 'R', 1.6]];
        foreach ($data as $r) $rows[] = [$r['title'], (int) $r['enrolled'], (int) $r['completed'], $r['enrolled'] ? round($r['completed'] * 100 / $r['enrolled']) . '%' : '—', $r['avgp'] !== null ? $r['avgp'] . '%' : '—', $r['days'] ?? '—', (int) $r['certs']];
        $tot = array_sum(array_column($data, 'enrolled'));
        $summary = ['Enrollments' => $tot, 'Completions' => array_sum(array_column($data, 'completed')), 'Completion rate' => $tot ? round(array_sum(array_column($data, 'completed')) * 100 / $tot) . '%' : '—', 'Certificates' => array_sum(array_column($data, 'certs'))];
        $chart = ['type' => 'bar', 'labels' => array_map(fn($r) => mb_strimwidth($r['title'], 0, 24, '…'), $data), 'datasets' => [['label' => 'Completion rate %', 'data' => array_map(fn($r) => $r['enrolled'] ? round($r['completed'] * 100 / $r['enrolled']) : 0, $data), 'color' => '#12a05c']]];
        break;

    case 'instructors':
        $data = fetch_all("SELECT u.name, u.email, u.status, u.last_login_at,
              (SELECT COUNT(*) FROM courses c WHERE c.instructor_id = u.id) courses,
              (SELECT COUNT(*) FROM courses c WHERE c.instructor_id = u.id AND c.status = 'published') published,
              (SELECT COUNT(*) FROM enrollments e JOIN courses c ON c.id = e.course_id WHERE c.instructor_id = u.id AND e.enrolled_at BETWEEN ? AND ?) students,
              (SELECT ROUND(AVG(r.rating),1) FROM reviews r JOIN courses c ON c.id = r.course_id WHERE c.instructor_id = u.id) rating,
              (SELECT COUNT(*) FROM assignment_submissions s WHERE s.graded_by = u.id AND s.graded_at BETWEEN ? AND ?) graded,
              (SELECT COUNT(*) FROM discussions d WHERE d.user_id = u.id AND d.created_at BETWEEN ? AND ?) posts
            FROM users u WHERE u.role = 'instructor' ORDER BY students DESC", [$fromDt, $toDt, $fromDt, $toDt, $fromDt, $toDt]);
        $columns = [['Instructor', 'L', 3], ['Email', 'L', 3.2], ['Status', 'L', 1.3], ['Courses', 'R', 1.2], ['Published', 'R', 1.3], ['Enrollments', 'R', 1.5], ['Rating', 'R', 1], ['Graded', 'R', 1.1], ['Posts', 'R', 1], ['Last login', 'L', 1.8]];
        foreach ($data as $r) $rows[] = [$r['name'], $r['email'], ucfirst($r['status']), (int) $r['courses'], (int) $r['published'], (int) $r['students'], $r['rating'] ?? '—', (int) $r['graded'], (int) $r['posts'], $r['last_login_at'] ? fmt_date($r['last_login_at']) : 'Never'];
        $summary = ['Instructors' => count($data), 'Active' => count(array_filter($data, fn($r) => $r['status'] === 'active')), 'Courses' => array_sum(array_column($data, 'courses')), 'Submissions graded' => array_sum(array_column($data, 'graded'))];
        break;

    case 'students':
        $data = fetch_all("SELECT u.name, u.email, u.status, u.created_at, d.name AS dept, sp.enrollment_no,
              (SELECT COUNT(*) FROM enrollments e WHERE e.user_id = u.id) enr,
              (SELECT COUNT(*) FROM enrollments e WHERE e.user_id = u.id AND e.status = 'completed') done,
              (SELECT COUNT(*) FROM certificates ce WHERE ce.user_id = u.id) certs
            FROM users u LEFT JOIN student_profiles sp ON sp.user_id = u.id LEFT JOIN departments d ON d.id = sp.department_id
            WHERE u.role = 'student' AND u.created_at BETWEEN ? AND ? ORDER BY u.created_at DESC", [$fromDt, $toDt]);
        $columns = [['Student', 'L', 3], ['Email', 'L', 3.4], ['Roll no.', 'L', 1.6], ['Department', 'L', 2.8], ['Registered', 'L', 1.6], ['Status', 'L', 1.2], ['Courses', 'R', 1.1], ['Completed', 'R', 1.3], ['Certificates', 'R', 1.4]];
        foreach ($data as $r) $rows[] = [$r['name'], $r['email'], $r['enrollment_no'] ?? '—', $r['dept'] ?? '—', fmt_date($r['created_at']), ucfirst($r['status']), (int) $r['enr'], (int) $r['done'], (int) $r['certs']];
        $summary = ['Registrations' => count($data), 'Active' => count(array_filter($data, fn($r) => $r['status'] === 'active')), 'Enrollments' => array_sum(array_column($data, 'enr')), 'Certificates' => array_sum(array_column($data, 'certs'))];
        break;
}

$title = $types[$type][0];
$filterText = fmt_date($from) . ' – ' . fmt_date($to) . ($courseId ? ' · ' . (fetch_value('SELECT title FROM courses WHERE id = ?', [$courseId]) ?? '') : '') . ($isAdmin ? '' : ' · ' . $user['name'] . "'s courses");

// ---------------------------------------------------------------- exports
if (get('export') === 'csv') {
    audit('report_exported', 'report', null, $type . ' (CSV)');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $type . '-report-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
    fputcsv($out, [$title . ' — ' . $filterText]);
    fputcsv($out, array_column($columns, 0));
    foreach ($rows as $r) fputcsv($out, array_map(fn($v) => str_replace(['₹'], ['INR '], (string) $v), $r));
    exit;
}
if (get('export') === 'pdf') {
    require_once __DIR__ . '/../includes/pdf.php';
    audit('report_exported', 'report', null, $type . ' (PDF)');
    $pdf = new SimplePDF('L', $title);
    $pdf->marginTop = 112;
    $pdf->marginBottom = 46;
    $app = app_name();
    $pdf->onHeader(function (SimplePDF $p) use ($title, $filterText, $app, $summary) {
        $p->fillColor('#0b1736'); $p->rect(0, 0, $p->width(), 62, 'F');
        $p->setFont('Helvetica-Bold', 16); $p->textColor('#ffffff'); $p->text(40, 32, $title);
        $p->setFont('Helvetica', 9); $p->textColor('#c7d2fe'); $p->text(40, 48, $filterText);
        $p->setFont('Helvetica-Bold', 10); $p->textColor('#ffffff'); $p->textRight($p->width() - 40, 32, $app);
        $p->setFont('Helvetica', 8); $p->textColor('#c7d2fe'); $p->textRight($p->width() - 40, 48, 'Generated ' . date('d M Y, h:i A'));
        $x = 40;
        foreach ($summary as $k => $v) {
            $p->setFont('Helvetica', 8); $p->textColor('#56627d'); $p->text($x, 82, strtoupper($k));
            $p->setFont('Helvetica-Bold', 13); $p->textColor('#0e1a33'); $p->text($x, 98, (string) $v);
            $x += 170;
        }
    });
    $pdf->onFooter(function (SimplePDF $p, int $page) use ($app) {
        $p->setFont('Helvetica', 8); $p->textColor('#8792ab');
        $p->text(40, $p->height() - 22, $app . ' · Confidential report');
        $p->textRight($p->width() - 40, $p->height() - 22, 'Page ' . $page);
    });
    $pdf->addPage();
    $pdf->table(array_map(fn($c) => ['label' => $c[0], 'align' => $c[1], 'w' => $c[2]], $columns), $rows);
    $pdf->output($type . '-report-' . date('Ymd') . '.pdf');
}

$pageTitle = 'Reports';
$activeNav = 'reports';
$useCharts = !empty($chart);
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Reports &amp; Analytics</h1><p><?= $isAdmin ? 'Platform-wide reports with exports.' : 'Reports for your courses.' ?></p></div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?= e(query_url(['export' => 'csv'])) ?>"><?= icon('file-spreadsheet') ?>CSV</a>
    <a class="btn btn-secondary" href="<?= e(query_url(['export' => 'pdf'])) ?>"><?= icon('file-down') ?>PDF</a>
    <button class="btn btn-primary" onclick="window.print()"><?= icon('printer') ?>Print</button>
  </div>
</div>

<div class="grid grid-side-main">
  <div class="card no-print" style="align-self:start">
    <div class="card-header"><h3><?= icon('files') ?>Report type</h3></div>
    <div class="list">
      <?php foreach ($types as $k => [$t, $ic, $d]): ?>
        <a class="list-item" href="<?= e(query_url(['type' => $k, 'export' => null])) ?>" style="<?= $k === $type ? 'background:var(--primary-soft)' : '' ?>">
          <span class="li-icon <?= $k === $type ? 'tone-blue' : 'tone-navy' ?>"><?= icon($ic) ?></span>
          <span class="li-body"><strong style="white-space:normal"><?= e($t) ?></strong><small style="white-space:normal"><?= e($d) ?></small></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div>
    <form class="card mb-section no-print" method="get"><div class="card-body filters">
      <input type="hidden" name="type" value="<?= e($type) ?>">
      <label class="small text-muted">From</label><input class="form-control" type="date" name="from" value="<?= e($from) ?>">
      <label class="small text-muted">To</label><input class="form-control" type="date" name="to" value="<?= e($to) ?>">
      <?php if (!in_array($type, ['instructors', 'students'], true)): ?><select class="form-select" name="course_id"><option value="">All <?= $isAdmin ? '' : 'my ' ?>courses</option><?= managed_course_options($courseId ?: null) ?></select><?php endif; ?>
      <button class="btn btn-primary"><?= icon('filter') ?>Apply</button>
      <div class="flex gap-1">
        <?php foreach (['30 days' => '-30 days', '90 days' => '-90 days', '12 months' => '-12 months'] as $lbl => $rel): ?>
          <a class="btn btn-ghost btn-sm" href="<?= e(query_url(['from' => date('Y-m-d', strtotime($rel)), 'to' => date('Y-m-d')])) ?>"><?= $lbl ?></a>
        <?php endforeach; ?>
      </div>
    </div></form>

    <div class="print-only" style="margin-bottom:12px"><h2 style="margin:0"><?= e(app_name()) ?> — <?= e($title) ?></h2><div class="small"><?= e($filterText) ?> · generated <?= date('d M Y, h:i A') ?></div></div>
    <div class="stats-grid">
      <?php $tones = ['blue', 'green', 'purple', 'orange']; $i = 0; foreach ($summary as $k => $v): ?>
        <?= stat_card(['chart-column', 'circle-check', 'gauge', 'wallet'][$i] ?? 'chart-column', $k, $v, $tones[$i++ % 4]) ?>
      <?php endforeach; ?>
    </div>
    <?php if (!empty($chart) && $rows): ?>
      <div class="card mb-section no-print"><div class="card-header"><h3><?= icon('chart-column') ?>Visual summary</h3></div>
        <div class="card-body"><div class="chart-box"><canvas id="reportChart"></canvas></div></div></div>
      <script type="application/json" data-chart-data="reportChart"><?= json_encode($chart) ?></script>
    <?php endif; ?>
    <div class="card">
      <div class="card-header"><div><h3><?= icon($types[$type][1]) ?><?= e($title) ?></h3><p><?= e($filterText) ?> · <?= count($rows) ?> rows</p></div>
        <div class="input-icon no-print"><?= icon('search') ?><input class="form-control" data-table-filter="#reportTable" placeholder="Filter rows…" style="height:36px"></div></div>
      <?php if (!$rows): ?><?= empty_state('file-search', 'No data for the selected filters', 'Try widening the date range.') ?><?php else: ?>
      <div class="table-wrap"><table class="table table-compact" id="reportTable">
        <thead><tr><?php foreach ($columns as [$label, $align]): ?><th class="<?= $align === 'R' ? 'num' : '' ?>"><?= e($label) ?></th><?php endforeach; ?></tr></thead>
        <tbody><?php foreach ($rows as $r): ?><tr><?php foreach (array_values($r) as $j => $v): ?><td class="<?= ($columns[$j][1] ?? 'L') === 'R' ? 'num' : '' ?>"><?= e((string) $v) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
