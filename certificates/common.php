<?php
/** Shared certificate lookup. */
function load_certificate(string $code): ?array
{
    $code = strtoupper(trim($code));
    if ($code === '' || !preg_match('/^[A-Z0-9\-]{6,40}$/', $code)) return null;
    return fetch_one('SELECT ce.*, u.name AS student_name, u.email AS student_email, c.title AS course_title, c.duration_hours, c.level, c.instructor_id,
            i.name AS instructor_name, ip.designation AS instructor_designation, cat.name AS category_name
        FROM certificates ce JOIN users u ON u.id = ce.user_id JOIN courses c ON c.id = ce.course_id JOIN users i ON i.id = c.instructor_id
        LEFT JOIN instructor_profiles ip ON ip.user_id = i.id LEFT JOIN categories cat ON cat.id = c.category_id
        WHERE ce.certificate_code = ?', [$code]);
}

function can_view_certificate(array $cert): bool
{
    $u = current_user();
    if (!$u) return false;
    return $u['role'] === 'admin' || (int) $u['id'] === (int) $cert['user_id'] || (int) $u['id'] === (int) $cert['instructor_id'];
}
