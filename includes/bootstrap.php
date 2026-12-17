<?php
/**
 * Application bootstrap - include at the top of every page.
 */
require_once dirname(__DIR__) . '/config/config.php';

date_default_timezone_set(APP_TIMEZONE);
error_reporting(E_ALL);
ini_set('display_errors', APP_ENV === 'development' ? '1' : '0');
mb_internal_encoding('UTF-8');

require_once ROOT_PATH . '/config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/lms.php';
require_once __DIR__ . '/components.php';

// Security headers
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-XSS-Protection: 0');
}

// Hardened session
if (session_status() !== PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_url() === '' ? '/' : base_url() . '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => is_https(),
    ]);
    session_start();
}

// Idle timeout
if (!empty($_SESSION['uid'])) {
    if (isset($_SESSION['last_activity']) && time() - (int) $_SESSION['last_activity'] > SESSION_IDLE_TIMEOUT) {
        logout_user();
        flash('info', 'You were signed out after a period of inactivity.');
    } else {
        $_SESSION['last_activity'] = time();
    }
}

load_current_user();

// Maintenance mode (admins can still use the site)
if (setting('maintenance_mode', '0') === '1' && !has_role('admin')) {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
    if (!str_contains($script, '/auth/') && !str_contains($script, '/certificates/verify.php')) {
        http_response_code(503);
        $errorCode = 503;
        $errorTitle = 'Under maintenance';
        $errorMessage = 'We are making improvements to the platform. Please check back shortly.';
        include __DIR__ . '/error_page.php';
        exit;
    }
}
