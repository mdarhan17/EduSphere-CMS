<?php
/**
 * General helper functions: URLs, escaping, flash, CSRF, validation, uploads, formatting.
 */

/* ---------------------------------------------------------------- URLs -- */

function base_url(): string
{
    static $base = null;
    if ($base !== null) return $base;
    if (BASE_URL_OVERRIDE !== '') return $base = rtrim(BASE_URL_OVERRIDE, '/');

    $appRoot = str_replace('\\', '/', (string) realpath(ROOT_PATH));
    $script  = isset($_SERVER['SCRIPT_FILENAME']) ? str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'])) : '';
    $name    = $_SERVER['SCRIPT_NAME'] ?? '';
    if ($appRoot && $script && stripos($script, $appRoot) === 0 && $name !== '') {
        $rel = substr($script, strlen($appRoot));                 // e.g. /admin/index.php
        if ($rel !== '' && substr($name, -strlen($rel)) === $rel) {
            $b = substr($name, 0, -strlen($rel));
            return $base = rtrim($b, '/');
        }
    }
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'])) : '';
    if ($docRoot && stripos($appRoot, $docRoot) === 0) {
        $rel = trim(substr($appRoot, strlen($docRoot)), '/');
        return $base = $rel === '' ? '' : '/' . $rel;
    }
    return $base = '';
}

function url(string $path = ''): string
{
    return base_url() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = ROOT_PATH . '/assets/' . $path;
    $v = is_file($file) ? filemtime($file) : 1;
    return url('assets/' . $path) . '?v=' . $v;
}

function upload_url(?string $path): string
{
    return url('uploads/' . ltrim((string) $path, '/'));
}

function full_url(string $path = ''): string
{
    $scheme = is_https() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path);
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
}

function redirect(string $path): void
{
    $target = preg_match('#^https?://#', $path) || str_starts_with($path, '/') ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

/** Redirect to the referring page when it is on this site, else to $fallback. */
function back(string $fallback = 'index.php'): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref) {
        $p = parse_url($ref);
        if (($p['host'] ?? '') === parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
            $path = ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
            header('Location: ' . $path);
            exit;
        }
    }
    redirect($fallback);
}

/** Current URL with some query params replaced (used by filters & pagination). */
function query_url(array $replace = [], ?string $path = null): string
{
    $params = array_merge($_GET, $replace);
    foreach ($params as $k => $v) if ($v === null || $v === '') unset($params[$k]);
    $base = $path ?? strtok($_SERVER['REQUEST_URI'] ?? '', '?');
    return $base . ($params ? '?' . http_build_query($params) : '');
}

/* ------------------------------------------------------------ Escaping -- */

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Sanitize rich lesson HTML written by instructors: keeps a safe tag whitelist,
 * strips all attributes except safe http(s) links, removes scripts/styles/iframes.
 */
function sanitize_html(?string $html): string
{
    $html = (string) $html;
    if (trim($html) === '') return '';
    $allowed = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'pre', 'code', 'blockquote', 'a', 'hr', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'span'];
    if (!class_exists('DOMDocument')) {
        return strip_tags($html, '<' . implode('><', $allowed) . '>');
    }
    // plain text (no tags): convert paragraphs
    if ($html === strip_tags($html)) {
        return '<p>' . implode('</p><p>', array_map('e', preg_split('/\R{2,}/', trim($html)))) . '</p>';
    }
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    $root = $doc->getElementById('__root') ?: $doc->documentElement;
    $walk = function (DOMNode $node) use (&$walk, $allowed, $doc) {
        for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
            $child = $node->childNodes->item($i);
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'textarea', 'select', 'button', 'link', 'meta'], true)) {
                    $node->removeChild($child);
                    continue;
                }
                $walk($child);
                if (!in_array($tag, $allowed, true)) {
                    while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                    $node->removeChild($child);
                    continue;
                }
                $href = $tag === 'a' ? $child->getAttribute('href') : '';
                for ($a = $child->attributes->length - 1; $a >= 0; $a--) $child->removeAttribute($child->attributes->item($a)->nodeName);
                if ($tag === 'a' && preg_match('#^(https?://|mailto:|/)#i', $href)) {
                    $child->setAttribute('href', $href);
                    $child->setAttribute('target', '_blank');
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            } elseif ($child instanceof DOMComment) {
                $node->removeChild($child);
            }
        }
    };
    $walk($root);
    $out = '';
    foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
    return $out;
}

/** Escape and convert newlines to <br>. */
function nl2p($text): string
{
    return nl2br(e($text));
}

function icon(string $name, string $class = ''): string
{
    return '<i data-lucide="' . e($name) . '"' . ($class ? ' class="' . e($class) . '"' : '') . '></i>';
}

/* --------------------------------------------------------------- Flash -- */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function set_old(array $data): void
{
    unset($data['password'], $data['password_confirm'], $data['current_password'], $data['_csrf']);
    $_SESSION['_old'] = $data;
}

function old(string $key, $default = '')
{
    return $_SESSION['_old'][$key] ?? $default;
}

function clear_old(): void
{
    unset($_SESSION['_old']);
}

/* ---------------------------------------------------------------- CSRF -- */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    // Oversized uploads make PHP discard the whole POST body.
    if (is_post() && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $msg = 'The upload is larger than the server allows (post_max_size = ' . ini_get('post_max_size') . ').';
        if (is_ajax()) json_response(['ok' => false, 'message' => $msg], 413);
        flash('error', $msg);
        back();
    }
    $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_GET['_csrf'] ?? ''));
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        if (is_ajax()) json_response(['ok' => false, 'message' => 'Security token expired. Please refresh the page.'], 419);
        http_response_code(419);
        flash('error', 'Your session expired or the form was invalid. Please try again.');
        back();
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_ajax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
}

function json_response(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* --------------------------------------------------------------- Input -- */

function post(string $key, $default = '')
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function get(string $key, $default = '')
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function int_get(string $key, int $default = 0): int
{
    return isset($_GET[$key]) && is_numeric($_GET[$key]) ? (int) $_GET[$key] : $default;
}

function int_post(string $key, int $default = 0): int
{
    return isset($_POST[$key]) && is_numeric($_POST[$key]) ? (int) $_POST[$key] : $default;
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/**
 * Minimal rule-based validator.
 * Rules: required, email, min:n, max:n, numeric, integer, in:a,b, date, datetime, url, same:field, between:a,b
 * Returns [field => first error message].
 */
function validate(array $data, array $rules, array $labels = []): array
{
    $errors = [];
    foreach ($rules as $field => $ruleStr) {
        $value = $data[$field] ?? '';
        if (is_string($value)) $value = trim($value);
        $label = $labels[$field] ?? ucfirst(str_replace('_', ' ', $field));
        foreach (explode('|', $ruleStr) as $rule) {
            [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
            $empty = ($value === '' || $value === null || $value === []);
            if ($name !== 'required' && $empty) continue;
            $err = null;
            switch ($name) {
                case 'required': if ($empty) $err = "$label is required."; break;
                case 'email':    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) $err = "$label must be a valid email address."; break;
                case 'min':      if (mb_strlen((string) $value) < (int) $arg) $err = "$label must be at least $arg characters."; break;
                case 'max':      if (mb_strlen((string) $value) > (int) $arg) $err = "$label may not exceed $arg characters."; break;
                case 'numeric':  if (!is_numeric($value)) $err = "$label must be a number."; break;
                case 'integer':  if (filter_var($value, FILTER_VALIDATE_INT) === false) $err = "$label must be a whole number."; break;
                case 'between':
                    [$lo, $hi] = explode(',', $arg);
                    if (!is_numeric($value) || $value < $lo || $value > $hi) $err = "$label must be between $lo and $hi.";
                    break;
                case 'in':       if (!in_array((string) $value, explode(',', $arg), true)) $err = "$label has an invalid value."; break;
                case 'date':     if (!DateTime::createFromFormat('Y-m-d', (string) $value)) $err = "$label must be a valid date."; break;
                case 'datetime': if (strtotime((string) $value) === false) $err = "$label must be a valid date and time."; break;
                case 'url':      if (!filter_var($value, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $value)) $err = "$label must be a valid URL."; break;
                case 'same':     if ($value !== ($data[$arg] ?? null)) $err = "$label does not match."; break;
                case 'password':
                    if (mb_strlen($value) < 8 || !preg_match('/[A-Za-z]/', $value) || !preg_match('/\d/', $value))
                        $err = "$label must be at least 8 characters and contain letters and numbers.";
                    break;
            }
            if ($err) { $errors[$field] = $err; break; }
        }
    }
    return $errors;
}

/* ------------------------------------------------------------- Uploads -- */

const UPLOAD_TYPES = [
    'image' => [
        'jpg'  => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'webp' => ['image/webp'], 'gif'  => ['image/gif'],
    ],
    'document' => [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
        'ppt'  => ['application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
        'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/CDFV2', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'txt'  => ['text/plain'],
        'zip'  => ['application/zip', 'application/x-zip-compressed'],
    ],
    'video' => [
        'mp4'  => ['video/mp4', 'application/mp4'], 'webm' => ['video/webm'], 'mov' => ['video/quicktime'],
    ],
];

function upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file exceeds the maximum allowed size (' . ini_get('upload_max_filesize') . ').',
        UPLOAD_ERR_PARTIAL  => 'The file was only partially uploaded.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Server could not store the uploaded file.',
        UPLOAD_ERR_EXTENSION => 'Upload blocked by a server extension.',
        default => 'Unknown upload error.',
    };
}

/**
 * Validate & store an uploaded file.
 * @param string[] $groups keys of UPLOAD_TYPES allowed
 * @return array|null [path, name, size, ext, mime] or null when no file was sent
 * @throws RuntimeException on validation failure
 */
function upload_file(string $field, array $groups, string $subdir, ?int $maxMb = null): ?array
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if (is_array($f['name'])) throw new RuntimeException('Invalid upload.');
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException(upload_error_message($f['error']));

    $maxMb = $maxMb ?? (in_array('image', $groups, true) && count($groups) === 1 ? MAX_IMAGE_MB : MAX_UPLOAD_MB);
    if ($f['size'] <= 0) throw new RuntimeException('The uploaded file is empty.');
    if ($f['size'] > $maxMb * 1024 * 1024) throw new RuntimeException("File is too large. Maximum size is {$maxMb} MB.");
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Invalid upload source.');

    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $allowed = [];
    foreach ($groups as $g) $allowed += UPLOAD_TYPES[$g] ?? [];
    if (!isset($allowed[$ext])) {
        throw new RuntimeException('File type ".' . e($ext) . '" is not allowed. Allowed: ' . implode(', ', array_keys($allowed)) . '.');
    }

    $mime = 'application/octet-stream';
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: $mime;
        if (!in_array($mime, $allowed[$ext], true)) throw new RuntimeException('File content does not match its extension (.' . e($ext) . ').');
    }
    if (isset(UPLOAD_TYPES['image'][$ext]) && @getimagesize($f['tmp_name']) === false) {
        throw new RuntimeException('The uploaded image is not valid.');
    }

    $dir = UPLOAD_PATH . '/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Upload folder is not writable.');
    $name = date('Ymd') . '_' . bin2hex(random_bytes(10)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not save the uploaded file.');

    return [
        'path' => $subdir . '/' . $name,
        'name' => safe_filename($f['name']),
        'size' => (int) $f['size'],
        'ext'  => $ext,
        'mime' => $mime,
    ];
}

function safe_filename(string $name): string
{
    $name = preg_replace('/[^\w\-. ]+/u', '_', basename($name));
    return mb_substr($name, 0, 180) ?: 'file';
}

function delete_upload(?string $path): void
{
    if (!$path || str_contains($path, '..')) return;
    $full = UPLOAD_PATH . '/' . $path;
    if (is_file($full)) @unlink($full);
}

/** Stream a stored upload to the browser (download or inline). */
function send_file(string $relPath, string $downloadName, bool $inline = false): void
{
    $full = realpath(UPLOAD_PATH . '/' . $relPath);
    $root = realpath(UPLOAD_PATH);
    if (!$full || !$root || !str_starts_with($full, $root) || !is_file($full)) abort(404, 'The requested file could not be found on the server.');
    $mime = class_exists('finfo') ? ((new finfo(FILEINFO_MIME_TYPE))->file($full) ?: 'application/octet-stream') : 'application/octet-stream';
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($full));
    header('X-Content-Type-Options: nosniff');
    $disp = $inline ? 'inline' : 'attachment';
    header("Content-Disposition: $disp; filename=\"" . str_replace('"', '', $downloadName) . "\"; filename*=UTF-8''" . rawurlencode($downloadName));
    header('Cache-Control: private, max-age=0');
    readfile($full);
    exit;
}

/* ---------------------------------------------------------- Formatting -- */

function fmt_date($dt, string $format = 'd M Y'): string
{
    if (!$dt) return '—';
    $ts = is_numeric($dt) ? (int) $dt : strtotime((string) $dt);
    return $ts ? date($format, $ts) : '—';
}

function fmt_datetime($dt): string
{
    return fmt_date($dt, 'd M Y, h:i A');
}

function time_ago($dt): string
{
    if (!$dt) return '—';
    $diff = time() - strtotime((string) $dt);
    if ($diff < 0) {
        $diff = -$diff;
        $suffix = 'from now';
    } else {
        $suffix = 'ago';
    }
    if ($diff < 60) return $suffix === 'ago' ? 'just now' : 'in a moment';
    $units = [31536000 => 'year', 2592000 => 'month', 604800 => 'week', 86400 => 'day', 3600 => 'hour', 60 => 'minute'];
    foreach ($units as $secs => $unit) {
        if ($diff >= $secs) {
            $n = (int) floor($diff / $secs);
            return $n . ' ' . $unit . ($n > 1 ? 's' : '') . ' ' . $suffix;
        }
    }
    return 'just now';
}

function format_bytes($bytes): string
{
    $bytes = (float) $bytes;
    $u = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < 3) { $bytes /= 1024; $i++; }
    return round($bytes, $i ? 1 : 0) . ' ' . $u[$i];
}

function money($amount): string
{
    $amount = (float) $amount;
    if ($amount <= 0) return 'Free';
    return setting('currency_symbol', '₹') . number_format($amount, $amount == floor($amount) ? 0 : 2);
}

/** Currency amount that never shows "Free" (for revenue / totals). */
function currency($amount): string
{
    return setting('currency_symbol', '₹') . number_format((float) $amount, ((float) $amount == floor((float) $amount)) ? 0 : 2);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim(preg_replace('/^(Dr|Prof|Mr|Mrs|Ms)\.?\s+/i', '', trim($name))));
    $i = mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1));
    if (count($parts) > 1) $i .= mb_strtoupper(mb_substr(end($parts), 0, 1));
    return $i;
}

function avatar_html(?array $user, string $size = ''): string
{
    $name = $user['name'] ?? 'User';
    $cls = 'avatar' . ($size ? ' avatar-' . $size : '');
    if (!empty($user['avatar']) && is_file(UPLOAD_PATH . '/' . $user['avatar'])) {
        return '<img class="' . $cls . '" src="' . e(upload_url($user['avatar'])) . '" alt="' . e($name) . '">';
    }
    $hue = (crc32($name) % 8);
    return '<span class="' . $cls . ' avatar-c' . $hue . '" aria-label="' . e($name) . '">' . e(initials($name)) . '</span>';
}

function str_limit(?string $text, int $len = 120): string
{
    $text = trim(strip_tags((string) $text));
    return mb_strlen($text) > $len ? rtrim(mb_substr($text, 0, $len)) . '…' : $text;
}

function slugify(string $text): string
{
    $text = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text), '-'));
    return $text ?: 'item';
}

function status_badge(?string $status): string
{
    $map = [
        'active' => 'success', 'published' => 'success', 'completed' => 'success', 'graded' => 'success', 'valid' => 'success', 'passed' => 'success', 'paid' => 'success',
        'pending' => 'warning', 'submitted' => 'info', 'in_progress' => 'info', 'draft' => 'neutral', 'free' => 'neutral',
        'inactive' => 'danger', 'archived' => 'neutral', 'rejected' => 'danger', 'revoked' => 'danger', 'failed' => 'danger',
        'late' => 'danger', 'overdue' => 'danger', 'dropped' => 'neutral', 'expired' => 'danger', 'returned' => 'warning',
    ];
    $s = (string) $status;
    return '<span class="badge badge-' . ($map[$s] ?? 'neutral') . '">' . e(ucwords(str_replace('_', ' ', $s))) . '</span>';
}

function level_badge(?string $level): string
{
    $map = ['beginner' => 'success', 'intermediate' => 'info', 'advanced' => 'purple'];
    return '<span class="badge badge-' . ($map[$level] ?? 'neutral') . '">' . e(ucfirst((string) $level)) . '</span>';
}

function stars_html($rating, bool $showValue = false): string
{
    $rating = (float) $rating;
    $html = '<span class="stars" title="' . number_format($rating, 1) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        $cls = $rating >= $i ? 'full' : ($rating >= $i - 0.5 ? 'half' : 'empty');
        $html .= '<span class="star ' . $cls . '">★</span>';
    }
    if ($showValue) $html .= '<b>' . number_format($rating, 1) . '</b>';
    return $html . '</span>';
}

function progress_bar($pct, string $extra = ''): string
{
    $pct = max(0, min(100, (int) $pct));
    $cls = $pct >= 100 ? ' is-complete' : '';
    return '<div class="progress' . $cls . ' ' . e($extra) . '" role="progressbar" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100"><span style="width:' . $pct . '%"></span></div>';
}

function empty_state(string $iconName, string $title, string $text = '', string $actionHtml = ''): string
{
    return '<div class="empty-state"><div class="empty-icon">' . icon($iconName) . '</div><h4>' . e($title) . '</h4>'
        . ($text ? '<p>' . e($text) . '</p>' : '') . $actionHtml . '</div>';
}

/* ---------------------------------------------------------- Pagination -- */

function paginate(int $total, int $perPage = 10): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($pages, int_get('page', 1)));
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'per' => $perPage, 'total' => $total];
}

function pagination_links(array $p): string
{
    if ($p['pages'] <= 1) {
        return $p['total'] ? '<div class="pagination"><span class="pagination-info">Showing ' . $p['total'] . ' record' . ($p['total'] == 1 ? '' : 's') . '</span></div>' : '';
    }
    $from = $p['offset'] + 1;
    $to = min($p['total'], $p['offset'] + $p['per']);
    $h = '<div class="pagination"><span class="pagination-info">Showing ' . $from . '–' . $to . ' of ' . $p['total'] . '</span><div class="pagination-links">';
    $h .= $p['page'] > 1 ? '<a href="' . e(query_url(['page' => $p['page'] - 1])) . '" aria-label="Previous">' . icon('chevron-left') . '</a>' : '<span class="disabled">' . icon('chevron-left') . '</span>';
    $start = max(1, $p['page'] - 2);
    $end = min($p['pages'], $p['page'] + 2);
    if ($start > 1) $h .= '<a href="' . e(query_url(['page' => 1])) . '">1</a>' . ($start > 2 ? '<span class="dots">…</span>' : '');
    for ($i = $start; $i <= $end; $i++) {
        $h .= $i === $p['page'] ? '<span class="current">' . $i . '</span>' : '<a href="' . e(query_url(['page' => $i])) . '">' . $i . '</a>';
    }
    if ($end < $p['pages']) $h .= ($end < $p['pages'] - 1 ? '<span class="dots">…</span>' : '') . '<a href="' . e(query_url(['page' => $p['pages']])) . '">' . $p['pages'] . '</a>';
    $h .= $p['page'] < $p['pages'] ? '<a href="' . e(query_url(['page' => $p['page'] + 1])) . '" aria-label="Next">' . icon('chevron-right') . '</a>' : '<span class="disabled">' . icon('chevron-right') . '</span>';
    return $h . '</div></div>';
}

/* ------------------------------------------------------------ Settings -- */

function setting(string $key, $default = null)
{
    if (!isset($GLOBALS['_settings'])) {
        $GLOBALS['_settings'] = [];
        try {
            foreach (fetch_all('SELECT setting_key, setting_value FROM settings') as $r) {
                $GLOBALS['_settings'][$r['setting_key']] = $r['setting_value'];
            }
        } catch (Throwable $e) {
        }
    }
    return $GLOBALS['_settings'][$key] ?? $default;
}

function save_setting(string $key, string $value): void
{
    q('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$key, $value]);
    unset($GLOBALS['_settings']);
}

function app_name(): string
{
    return (string) setting('site_name', APP_NAME);
}

/* ---------------------------------------------------- Logging & events -- */

function audit(string $action, ?string $entityType = null, $entityId = null, ?string $details = null, ?int $userId = null): void
{
    try {
        q(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address, user_agent) VALUES (?,?,?,?,?,?,?)',
            [$userId ?? (current_user()['id'] ?? null), $action, $entityType, $entityId, $details ? mb_substr($details, 0, 1000) : null,
             client_ip(), mb_substr($_SERVER['HTTP_USER_AGENT'] ?? 'cli', 0, 255)]
        );
    } catch (Throwable $e) {
        // never break the request because of logging
    }
}

function notify(int $userId, string $type, string $title, string $message = '', ?string $link = null): void
{
    q('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?,?,?,?,?)', [$userId, $type, $title, $message, $link]);
}

function notify_many(array $userIds, string $type, string $title, string $message = '', ?string $link = null): void
{
    $userIds = array_unique(array_map('intval', $userIds));
    if (!$userIds) return;
    $st = db()->prepare('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?,?,?,?,?)');
    foreach ($userIds as $id) $st->execute([$id, $type, $title, $message, $link]);
}

/* -------------------------------------------------------------- Errors -- */

function abort(int $code, string $message = ''): void
{
    http_response_code($code);
    if (is_ajax()) json_response(['ok' => false, 'message' => $message ?: 'Request failed.'], $code);
    $titles = [403 => 'Access denied', 404 => 'Page not found', 419 => 'Session expired', 500 => 'Something went wrong'];
    $errorTitle = $titles[$code] ?? 'Error';
    $errorCode = $code;
    $errorMessage = $message ?: ($code === 404 ? 'The page or record you are looking for does not exist or was removed.' : 'You do not have permission to view this page.');
    include ROOT_PATH . '/includes/error_page.php';
    exit;
}
