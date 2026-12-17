<?php
/** Generate the certificate as a real PDF file (A4 landscape) with the built-in SimplePDF writer. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/pdf.php';
require_once __DIR__ . '/common.php';
require_login();
$cert = load_certificate(get('code')) ?? abort(404, 'Certificate not found.');
if (!can_view_certificate($cert)) abort(403, 'You cannot download this certificate.');

$navy = '#1a2d5c';
$gold = '#b8943f';
$grey = '#56627d';
$pdf = new SimplePDF('L', 'Certificate - ' . $cert['course_title']);
$pdf->addPage();
$W = $pdf->width();
$H = $pdf->height();

// background & frames
$pdf->fillColor('#fffdf8'); $pdf->rect(0, 0, $W, $H, 'F');
$pdf->fillColor($navy);
$pdf->triangle([22, 22, 122, 22, 22, 122]);
$pdf->triangle([$W - 22, $H - 22, $W - 122, $H - 22, $W - 22, $H - 122]);
$pdf->drawColor($navy); $pdf->lineWidth(2.2); $pdf->rect(22, 22, $W - 44, $H - 44);
$pdf->drawColor($gold); $pdf->lineWidth(0.8); $pdf->rect(30, 30, $W - 60, $H - 60);

// brand
$pdf->setFont('Helvetica-Bold', 12); $pdf->textColor($navy);
$pdf->textCenter(78, strtoupper(implode(' ', mb_str_split(app_name()))));
// title
$pdf->setFont('Times-Bold', 46); $pdf->textColor($navy);
$pdf->textCenter(138, 'CERTIFICATE');
$pdf->setFont('Helvetica-Bold', 11); $pdf->textColor($gold);
$pdf->textCenter(160, 'O F   C O M P L E T I O N');
// presented to
$pdf->setFont('Times-Italic', 15); $pdf->textColor($grey);
$pdf->textCenter(205, 'This is to proudly certify that');
$pdf->setFont('Times-BoldItalic', 36); $pdf->textColor('#0b1736');
$name = $cert['student_name'];
$pdf->textCenter(250, $name);
$nw = max(260, $pdf->stringWidth($name) + 60);
$pdf->drawColor($gold); $pdf->lineWidth(1.2); $pdf->line(($W - $nw) / 2, 262, ($W + $nw) / 2, 262);
$pdf->setFont('Times-Italic', 14); $pdf->textColor($grey);
$pdf->textCenter(290, 'has successfully completed the course');
// course title (wrapped)
$pdf->setFont('Times-Bold', 24); $pdf->textColor($navy);
$y = 322;
foreach (array_slice($pdf->wrap($cert['course_title'], 600), 0, 2) as $ln) { $pdf->textCenter($y, $ln); $y += 28; }
$pdf->setFont('Helvetica', 10.5); $pdf->textColor($grey);
$hours = rtrim(rtrim((string) $cert['duration_hours'], '0'), '.');
foreach ($pdf->wrap("a $hours-hour {$cert['level']} programme in " . ($cert['category_name'] ?? 'professional studies') . ', demonstrating dedication, consistency and mastery of the subject.', 520) as $ln) { $pdf->textCenter($y + 4, $ln); $y += 15; }

// signatures
$sy = 470;
$sign = function (float $cx, string $nameTxt, string $role) use ($pdf, $sy, $navy, $grey) {
    $pdf->setFont('Times-Italic', 18); $pdf->textColor($navy); $pdf->textCenter($sy - 10, $nameTxt, $cx - 110, $cx + 110);
    $pdf->drawColor($navy); $pdf->lineWidth(0.8); $pdf->line($cx - 100, $sy, $cx + 100, $sy);
    $pdf->setFont('Helvetica-Bold', 10); $pdf->textColor($navy); $pdf->textCenter($sy + 15, $nameTxt, $cx - 110, $cx + 110);
    $pdf->setFont('Helvetica', 8.5); $pdf->textColor($grey); $pdf->textCenter($sy + 28, $role, $cx - 110, $cx + 110);
};
$sign(200, $cert['instructor_name'], $cert['instructor_designation'] ?: 'Course Instructor');
$sign($W - 200, (string) setting('certificate_signatory', 'Director'), (string) setting('certificate_signatory_title', 'Director of Academics'));
// seal
$pdf->fillColor('#d4ae55'); $pdf->circle($W / 2, $sy - 6, 42, 'F');
$pdf->drawColor('#ffffff'); $pdf->lineWidth(1.2); $pdf->circle($W / 2, $sy - 6, 35);
$pdf->setFont('Helvetica-Bold', 10); $pdf->textColor('#ffffff');
$pdf->textCenter($sy - 9, 'VERIFIED', $W / 2 - 40, $W / 2 + 40);
$pdf->setFont('Helvetica-Bold', 8); $pdf->textCenter($sy + 4, date('Y', strtotime($cert['issued_at'])), $W / 2 - 40, $W / 2 + 40);

// meta
$pdf->setFont('Helvetica', 8); $pdf->textColor('#8792ab');
$pdf->textCenter($H - 48, 'Certificate ID: ' . $cert['certificate_code'] . '   |   Issued ' . fmt_date($cert['issued_at'], 'd F Y') . '   |   Verify at ' . full_url('certificates/verify.php?code=' . $cert['certificate_code']));
if ($cert['status'] === 'revoked') {
    $pdf->setFont('Helvetica-Bold', 30); $pdf->textColor('#e0394a'); $pdf->textCenter(108, 'REVOKED');
}

audit('certificate_downloaded', 'certificate', $cert['id'], $cert['certificate_code']);
$pdf->output('certificate-' . $cert['certificate_code'] . '.pdf');
