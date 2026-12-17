<?php
/**
 * Automated smoke test — logs in as every role and checks that every major page
 * loads (HTTP 200/302) without PHP warnings, notices or fatal errors, and that
 * role restrictions return 403.
 *
 * Usage (from the project folder, with XAMPP Apache + MySQL running):
 *   C:\xampp\php\php.exe tests\smoke_test.php http://localhost/cms
 *   php tests/smoke_test.php http://localhost/cms
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
if (!function_exists('curl_init')) exit("The cURL extension is required (enable extension=curl in php.ini).\n");

$base = rtrim($argv[1] ?? 'http://localhost/cms', '/');
$pass = $fail = 0;

function req(string $url, ?string $jar, array $post = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 60, CURLOPT_HEADER => false]);
    if ($jar) { curl_setopt($ch, CURLOPT_COOKIEJAR, $jar); curl_setopt($ch, CURLOPT_COOKIEFILE, $jar); }
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $loc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    return [$code, $body, $loc];
}

function check(string $label, bool $ok, string $info = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? "  [PASS] " : "  [FAIL] ") . $label . ($ok || $info === '' ? '' : "  ($info)") . PHP_EOL;
}

function login(string $base, string $email, string $pw): string
{
    $jar = tempnam(sys_get_temp_dir(), 'cms');
    [, $html] = req("$base/auth/login.php", $jar);
    preg_match('/name="_csrf" value="([^"]+)"/', $html, $m);
    [$code, , $loc] = req("$base/auth/login.php", $jar, ['_csrf' => $m[1] ?? '', 'email' => $email, 'password' => $pw]);
    check("login as $email", $code === 302 && !str_contains($loc, 'login.php'), "HTTP $code");
    return $jar;
}

$errorPattern = '/<b>(Warning|Notice|Deprecated|Fatal error)<\/b>|Uncaught |Stack trace:/i';
$pages = [
    'guest' => ['index.php', 'courses/index.php', 'courses/view.php?id=1', 'certificates/verify.php', 'auth/login.php', 'auth/register.php', 'auth/forgot_password.php'],
    'student' => ['student/index.php', 'student/my_courses.php', 'student/bookmarks.php', 'student/certificates.php', 'student/leaderboard.php', 'student/activity.php',
        'courses/index.php', 'courses/view.php?id=1', 'lessons/learn.php?course_id=1', 'courses/materials.php?course_id=1', 'courses/discussions.php',
        'courses/discussion.php?course_id=1', 'assignments/index.php', 'quizzes/index.php', 'quizzes/take.php?id=1', 'announcements.php', 'notifications.php',
        'profile.php', 'search.php?q=php', 'api/notifications.php', 'api/search.php?q=data'],
    'instructor' => ['instructor/index.php', 'instructor/courses.php', 'instructor/students.php', 'instructor/analytics.php', 'instructor/analytics.php?course_id=1',
        'courses/form.php', 'courses/form.php?id=1', 'lessons/manage.php?course_id=1', 'assignments/index.php', 'assignments/submissions.php?id=1',
        'quizzes/index.php', 'quizzes/questions.php?quiz_id=1', 'quizzes/attempts.php?quiz_id=1', 'reports/index.php', 'reports/index.php?type=courses',
        'api/charts.php?scope=instructor'],
    'admin' => ['admin/index.php', 'admin/users.php?role=student', 'admin/users.php?role=instructor', 'admin/user_view.php?id=8', 'admin/courses.php',
        'admin/categories.php', 'admin/departments.php', 'admin/materials.php', 'admin/progress.php', 'admin/certificates.php', 'admin/reviews.php',
        'admin/audit_logs.php', 'admin/settings.php', 'reports/index.php?type=instructors', 'reports/index.php?type=completion', 'api/charts.php?scope=admin'],
];
$forbidden = ['student' => ['admin/index.php', 'instructor/index.php', 'reports/index.php'], 'instructor' => ['admin/index.php', 'admin/settings.php']];
$accounts = ['student' => ['student@cms.test', 'Student@123'], 'instructor' => ['instructor@cms.test', 'Instructor@123'], 'admin' => ['admin@cms.test', 'Admin@123']];

echo "EduSphere CMS smoke test against $base\n";
[$code] = req("$base/index.php", null);
if ($code === 0) exit("Cannot reach $base — is Apache running and is the URL correct?\n");

foreach ($pages as $role => $list) {
    echo "\n== $role ==\n";
    $jar = $role === 'guest' ? tempnam(sys_get_temp_dir(), 'cms') : login($base, ...$accounts[$role]);
    foreach ($list as $p) {
        [$code, $body] = req("$base/$p", $jar);
        $err = preg_match($errorPattern, $body);
        check(str_pad($p, 48), in_array($code, [200, 302], true) && !$err, "HTTP $code" . ($err ? ', PHP error in output' : ''));
    }
    foreach ($forbidden[$role] ?? [] as $p) {
        [$code] = req("$base/$p", $jar);
        check(str_pad("blocked: $p", 48), $code === 403, "HTTP $code");
    }
    @unlink($jar);
}
echo "\nResult: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
