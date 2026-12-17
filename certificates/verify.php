<?php
/** Public certificate verification page. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/common.php';

$code = strtoupper(mb_substr(get('code'), 0, 40));
$cert = $code !== '' ? load_certificate($code) : null;
if ($code !== '') audit('certificate_verified', 'certificate', $cert['id'] ?? null, 'Lookup ' . $code . ($cert ? ' (found)' : ' (not found)'));

$pageTitle = 'Verify a certificate';
$publicNav = 'verify';
include __DIR__ . '/../includes/public_header.php';
?>
<section class="page-banner"><div class="container"><h1>Certificate verification</h1><p>Confirm the authenticity of any certificate issued on <?= e(app_name()) ?>.</p></div></section>
<div class="container content-pad" style="max-width:820px">
  <form method="get" class="card mb-section"><div class="card-body flex gap-2 flex-wrap">
    <div class="input-icon flex-1" style="min-width:240px"><?= icon('shield-check') ?><input class="form-control" name="code" value="<?= e($code) ?>" placeholder="Enter certificate ID, e.g. CMS-2026-AB12-CD34" required style="text-transform:uppercase"></div>
    <button class="btn btn-primary"><?= icon('search') ?>Verify</button>
  </div></form>

  <?php if ($code !== ''): ?>
    <?php if (!$cert): ?>
      <div class="card"><div class="card-body verify-result">
        <span class="verify-icon tone-red"><?= icon('shield-x') ?></span>
        <div><h2 class="mb-1">No certificate found</h2><p class="text-muted mb-0">We couldn't find a certificate with the ID <strong><?= e($code) ?></strong>. Please check the ID and try again.</p></div>
      </div></div>
    <?php else: $valid = $cert['status'] === 'valid'; ?>
      <div class="card"><div class="card-body">
        <div class="verify-result mb-3">
          <span class="verify-icon <?= $valid ? 'tone-green' : 'tone-red' ?>"><?= icon($valid ? 'shield-check' : 'shield-alert') ?></span>
          <div>
            <h2 class="mb-1"><?= $valid ? 'Valid certificate' : 'Certificate revoked' ?></h2>
            <p class="text-muted mb-0"><?= $valid ? 'This certificate is authentic and was issued by ' . e(app_name()) . '.' : 'This certificate was issued but has since been revoked and is no longer valid.' ?></p>
          </div>
        </div>
        <dl class="kv">
          <dt>Certificate ID</dt><dd><code><?= e($cert['certificate_code']) ?></code></dd>
          <dt>Awarded to</dt><dd><?= e($cert['student_name']) ?></dd>
          <dt>Course</dt><dd><?= e($cert['course_title']) ?></dd>
          <dt>Instructor</dt><dd><?= e($cert['instructor_name']) ?></dd>
          <dt>Level / duration</dt><dd><?= e(ucfirst($cert['level'])) ?> · <?= e(rtrim(rtrim((string) $cert['duration_hours'], '0'), '.')) ?> hours</dd>
          <dt>Completion date</dt><dd><?= fmt_date($cert['issued_at'], 'd F Y') ?></dd>
          <dt>Status</dt><dd><?= status_badge($cert['status']) ?></dd>
        </dl>
      </div></div>
    <?php endif; ?>
  <?php else: ?>
    <div class="grid grid-3">
      <?php foreach ([['scan-search', 'Find the ID', 'The certificate ID is printed at the bottom of every certificate.'], ['keyboard', 'Enter it above', 'IDs look like CMS-2026-XXXX-XXXX and are not case-sensitive.'], ['badge-check', 'Get instant results', 'See the learner, course, instructor and completion date.']] as [$ic, $t, $d]): ?>
        <div class="card feature-card"><div class="fc-icon tone-blue"><?= icon($ic) ?></div><h3><?= $t ?></h3><p><?= $d ?></p></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/public_footer.php'; ?>
