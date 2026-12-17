<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/common.php';
require_login();
$cert = load_certificate(get('code')) ?? abort(404, 'Certificate not found.');
if (!can_view_certificate($cert)) redirect('certificates/verify.php?code=' . urlencode($cert['certificate_code']));
$verifyUrl = full_url('certificates/verify.php?code=' . $cert['certificate_code']);
$hours = rtrim(rtrim((string) $cert['duration_hours'], '0'), '.');

$pageTitle = 'Certificate · ' . $cert['course_title'];
$activeNav = 'certificates';
$bodyClass = 'cert-print';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header no-print">
  <div><h1>Certificate of Completion</h1><p><?= e($cert['course_title']) ?> · issued <?= fmt_date($cert['issued_at'], 'd F Y') ?> · <?= status_badge($cert['status']) ?></p></div>
  <div class="page-actions">
    <button class="btn btn-secondary" type="button" data-copy="<?= e($verifyUrl) ?>"><?= icon('link') ?>Copy verification link</button>
    <button class="btn btn-secondary" type="button" onclick="window.print()"><?= icon('printer') ?>Print</button>
    <a class="btn btn-primary" href="<?= e(url('certificates/download.php?code=' . $cert['certificate_code'])) ?>"><?= icon('file-down') ?>Download PDF</a>
  </div>
</div>
<?php if ($cert['status'] === 'revoked'): ?><div class="alert alert-danger no-print"><?= icon('ban') ?><div>This certificate has been <strong>revoked</strong> and is no longer valid.</div></div><?php endif; ?>

<div class="cert-wrap">
  <div class="certificate">
    <div class="cert-corner tl"></div><div class="cert-corner br"></div>
    <div class="cert-border"></div>
    <div class="cert-inner">
      <div class="cert-brand"><?= icon('graduation-cap') ?><?= e(app_name()) ?></div>
      <div class="cert-title">CERTIFICATE</div>
      <div class="cert-sub">of completion</div>
      <div class="cert-presented">This is to proudly certify that</div>
      <div class="cert-name"><?= e($cert['student_name']) ?></div>
      <div class="cert-presented" style="margin-top:12px">has successfully completed the course</div>
      <div class="cert-course"><?= e($cert['course_title']) ?></div>
      <p class="cert-text">a <?= e($hours) ?>-hour <?= e($cert['level']) ?> programme in <?= e($cert['category_name'] ?? 'professional studies') ?>, demonstrating dedication, consistency and mastery of the subject.</p>
      <div class="cert-footer">
        <div class="cert-sign"><div class="sig"><?= e($cert['instructor_name']) ?></div><div class="line"><?= e($cert['instructor_name']) ?></div><small><?= e($cert['instructor_designation'] ?: 'Course Instructor') ?></small></div>
        <div class="cert-seal">VERIFIED<br>★ <?= date('Y', strtotime($cert['issued_at'])) ?> ★</div>
        <div class="cert-sign"><div class="sig"><?= e(setting('certificate_signatory', 'Director')) ?></div><div class="line"><?= e(setting('certificate_signatory', 'Director')) ?></div><small><?= e(setting('certificate_signatory_title', 'Director of Academics')) ?></small></div>
      </div>
    </div>
    <div class="cert-meta">Certificate ID: <strong><?= e($cert['certificate_code']) ?></strong> · Issued <?= fmt_date($cert['issued_at'], 'd F Y') ?> · Verify at <?= e($verifyUrl) ?></div>
  </div>
</div>
<?php
$inlineScript = <<<'HTML'
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-copy]');
  if (!b) return;
  var text = b.dataset.copy;
  (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { CMS.toast('Verification link copied to clipboard', 'success'); })
    .catch(function () { window.prompt('Copy this verification link:', text); });
});
</script>
HTML;
include __DIR__ . '/../includes/footer.php';
