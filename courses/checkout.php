<?php
/**
 * Checkout for paid courses — payment-gateway ready.
 * In demo mode the payment is simulated; plug a real gateway (Razorpay, Stripe, PayU…) into process_payment().
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_role('student');
$course = get_course(int_get('course_id') ?: int_post('course_id')) ?? abort(404, 'Course not found.');
$cid = (int) $course['id'];

if (get_enrollment((int) $user['id'], $cid)) redirect('lessons/learn.php?course_id=' . $cid);
if ((float) $course['price'] <= 0) redirect('courses/view.php?id=' . $cid);
if ($course['status'] !== 'published') abort(404, 'This course is not open for enrollment.');

/** Integration point for a real payment gateway. Returns [success, reference]. */
function process_payment(array $course, array $user, string $method): array
{
    // Demo: always succeeds and returns a pseudo transaction reference.
    return [true, 'DEMO-' . strtoupper($method) . '-' . strtoupper(bin2hex(random_bytes(4)))];
}

$errors = [];
if (is_post()) {
    verify_csrf();
    $method = post('method');
    if (!in_array($method, ['upi', 'card', 'netbanking'], true)) $errors['method'] = 'Please choose a payment method.';
    if (!post('agree')) $errors['agree'] = 'Please accept the terms to continue.';
    if (!$errors) {
        [$paid, $ref] = process_payment($course, $user, $method);
        if ($paid) {
            [$ok, $msg] = enroll_student((int) $user['id'], $course, 'paid', (float) $course['price'], $ref);
            if ($ok) {
                audit('payment', 'course', $cid, 'Paid ' . $course['price'] . ' ref ' . $ref);
                flash('success', 'Payment successful (ref ' . $ref . '). ' . $msg);
                redirect('lessons/learn.php?course_id=' . $cid);
            }
            flash('error', $msg);
            redirect('courses/view.php?id=' . $cid);
        }
        $errors['method'] = 'Payment failed. Please try again.';
    }
}

$pageTitle = 'Checkout';
$activeNav = 'browse';
include __DIR__ . '/../includes/header.php';
?>
<div class="breadcrumb"><a href="<?= e(url('courses/view.php?id=' . $cid)) ?>"><?= e($course['title']) ?></a><?= icon('chevron-right') ?><span>Checkout</span></div>
<div class="page-header"><div><h1>Complete your enrollment</h1><p>Secure checkout · instant access after payment</p></div></div>
<div class="grid grid-main-side">
  <form method="post" class="card" novalidate>
    <?= csrf_field() ?><input type="hidden" name="course_id" value="<?= $cid ?>">
    <div class="card-header"><h3><?= icon('credit-card') ?>Payment method</h3><span class="badge badge-info no-dot">Demo mode — no real charge</span></div>
    <div class="card-body">
      <div class="role-picker" style="grid-template-columns:repeat(3,1fr)">
        <?php foreach (['upi' => ['smartphone', 'UPI', 'GPay, PhonePe, Paytm'], 'card' => ['credit-card', 'Card', 'Debit / credit card'], 'netbanking' => ['landmark', 'Net banking', 'All major banks']] as $k => [$ic, $t, $d]): ?>
          <div class="role-option"><input type="radio" name="method" id="m-<?= $k ?>" value="<?= $k ?>" <?= post('method', 'upi') === $k ? 'checked' : '' ?>><label for="m-<?= $k ?>"><strong><?= icon($ic) ?><?= $t ?></strong><small><?= $d ?></small></label></div>
        <?php endforeach; ?>
      </div>
      <?= field_error($errors, 'method') ?>
      <div class="alert alert-info"><?= icon('info') ?><div>This project ships with a <strong>payment-ready architecture</strong>. The checkout simulates a successful transaction and stores the amount and reference on the enrollment. Replace <code>process_payment()</code> in <code>courses/checkout.php</code> with your gateway SDK.</div></div>
      <label class="check"><input type="checkbox" name="agree" value="1"> I agree to the terms of enrollment and refund policy</label>
      <?= field_error($errors, 'agree') ?>
    </div>
    <div class="card-footer flex-between">
      <a class="btn btn-ghost" href="<?= e(url('courses/view.php?id=' . $cid)) ?>"><?= icon('arrow-left') ?>Back to course</a>
      <button class="btn btn-primary btn-lg"><?= icon('lock') ?>Pay <?= e(money($course['price'])) ?></button>
    </div>
  </form>
  <div class="card">
    <?= course_cover_html($course) ?>
    <div class="card-body">
      <h3><?= e($course['title']) ?></h3>
      <p class="small text-muted"><?= e($course['instructor_name']) ?> · <?= (int) $course['lesson_count'] ?> lessons</p>
      <hr>
      <div class="flex-between mb-1"><span class="text-muted">Course price</span><span><?= e(money($course['price'])) ?></span></div>
      <div class="flex-between mb-1"><span class="text-muted">Taxes (incl.)</span><span>—</span></div>
      <hr>
      <div class="flex-between"><strong>Total</strong><strong class="big-number" style="font-size:1.4rem"><?= e(money($course['price'])) ?></strong></div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
