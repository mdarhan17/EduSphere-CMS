<?php
/**
 * Authentication & role-based authorization helpers.
 */

function load_current_user(): void
{
    $GLOBALS['_current_user'] = null;
    if (empty($_SESSION['uid'])) return;
    $u = fetch_one('SELECT * FROM users WHERE id = ?', [(int) $_SESSION['uid']]);
    if (!$u || $u['status'] !== 'active') {
        logout_user();
        flash('error', 'Your account is not active. Please contact the administrator.');
        return;
    }
    $GLOBALS['_current_user'] = $u;
}

function current_user(): ?array
{
    return $GLOBALS['_current_user'] ?? null;
}

function user_id(): int
{
    return (int) (current_user()['id'] ?? 0);
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u && in_array($u['role'], $roles, true);
}

function require_login(): array
{
    if (!is_logged_in()) {
        if (is_ajax()) json_response(['ok' => false, 'message' => 'Please log in to continue.'], 401);
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (str_starts_with($uri, '/') && !str_starts_with($uri, '//')) $_SESSION['_intended'] = $uri;
        flash('info', 'Please log in to continue.');
        redirect('auth/login.php');
    }
    return current_user();
}

/** Require one of the given roles; returns the current user. */
function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        audit('unauthorized_access', 'route', null, ($_SERVER['REQUEST_URI'] ?? '') . ' (role ' . $user['role'] . ')');
        abort(403, 'This area is restricted to ' . implode(' / ', $roles) . ' accounts.');
    }
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['last_activity'] = time();
    unset($_SESSION['_csrf']);
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
    $GLOBALS['_current_user'] = $user;
    audit('login', 'user', $user['id'], 'Successful login', (int) $user['id']);
    if ($user['role'] === 'student') log_activity((int) $user['id'], 'login', null, null, 'Signed in');
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    session_start();
    session_regenerate_id(true);
    $GLOBALS['_current_user'] = null;
}

function dashboard_url(?string $role = null): string
{
    $role = $role ?? (current_user()['role'] ?? '');
    return match ($role) {
        'admin'      => 'admin/index.php',
        'instructor' => 'instructor/index.php',
        'student'    => 'student/index.php',
        default      => 'auth/login.php',
    };
}

/** Too many failed logins from this IP recently? */
function login_throttled(): bool
{
    $count = (int) fetch_value(
        "SELECT COUNT(*) FROM audit_logs WHERE action = 'login_failed' AND ip_address = ? AND created_at > (NOW() - INTERVAL " . (int) LOGIN_LOCK_MINUTES . " MINUTE)",
        [client_ip()]
    );
    return $count >= LOGIN_MAX_ATTEMPTS;
}

function redirect_after_login(array $user): void
{
    $intended = $_SESSION['_intended'] ?? '';
    unset($_SESSION['_intended']);
    if ($intended && str_starts_with($intended, base_url() . '/') && !str_contains($intended, '/auth/') && !str_contains($intended, '/api/')) {
        header('Location: ' . $intended);
        exit;
    }
    redirect(dashboard_url($user['role']));
}
