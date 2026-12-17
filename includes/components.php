<?php
/**
 * Reusable UI components (course cover, course card, stat card, modal shell).
 */

function course_cover_html(array $c, string $class = ''): string
{
    if (!empty($c['thumbnail']) && is_file(UPLOAD_PATH . '/' . $c['thumbnail'])) {
        return '<div class="course-cover ' . e($class) . '"><img src="' . e(upload_url($c['thumbnail'])) . '" alt="' . e($c['title']) . '" loading="lazy"></div>';
    }
    $g = ((int) ($c['category_id'] ?? 0) + (int) ($c['id'] ?? 0)) % 8;
    $ic = $c['category_icon'] ?? 'book-open';
    return '<div class="course-cover cover-gen cover-g' . $g . ' ' . e($class) . '">'
        . '<span class="cover-pattern"></span>'
        . '<span class="cover-icon">' . icon($ic ?: 'book-open') . '</span>'
        . '<span class="cover-title">' . e(str_limit($c['title'], 48)) . '</span></div>';
}

function course_banner_style(array $c): string
{
    if (!empty($c['banner']) && is_file(UPLOAD_PATH . '/' . $c['banner'])) {
        return 'background-image:linear-gradient(100deg,rgba(7,15,36,.92) 0%,rgba(7,15,36,.72) 55%,rgba(7,15,36,.35) 100%),url(\'' . e(upload_url($c['banner'])) . '\')';
    }
    return '';
}

/**
 * @param array $opts bookmarked(bool), progress(int|null), href(string), show_status(bool), reason(string)
 */
function course_card_html(array $c, array $opts = []): string
{
    $href = $opts['href'] ?? url('courses/view.php?id=' . $c['id']);
    $h = '<article class="course-card">';
    $h .= '<a class="course-card-cover" href="' . e($href) . '">' . course_cover_html($c)
        . '<span class="chip chip-level">' . e(ucfirst($c['level'])) . '</span>'
        . '<span class="chip chip-price' . ((float) $c['price'] <= 0 ? ' is-free' : '') . '">' . e(money($c['price'])) . '</span></a>';
    if (has_role('student')) {
        $b = !empty($opts['bookmarked']);
        $h .= '<button type="button" class="bookmark-btn' . ($b ? ' is-active' : '') . '" data-bookmark data-course="' . (int) $c['id'] . '" title="' . ($b ? 'Remove from wishlist' : 'Save to wishlist') . '" aria-label="Toggle wishlist">' . icon('heart') . '</button>';
    }
    $h .= '<div class="course-card-body">';
    $h .= '<div class="course-card-top"><span class="course-card-cat" style="--cat:' . e($c['category_color'] ?? '#2f5bea') . '">' . e($c['category_name'] ?? 'General') . '</span>';
    if (!empty($opts['show_status'])) $h .= status_badge($c['status']);
    $h .= '</div>';
    $h .= '<h3 class="course-card-title"><a href="' . e($href) . '">' . e($c['title']) . '</a></h3>';
    if (!empty($opts['reason'])) $h .= '<p class="course-card-reason">' . icon('sparkles') . e($opts['reason']) . '</p>';
    else $h .= '<p class="course-card-desc">' . e(str_limit($c['short_description'] ?: $c['description'], 90)) . '</p>';
    $h .= '<div class="course-card-meta"><span>' . icon('play-circle') . (int) ($c['lesson_count'] ?? 0) . ' lessons</span>'
        . '<span>' . icon('clock') . e(rtrim(rtrim((string) $c['duration_hours'], '0'), '.')) . 'h</span>'
        . '<span>' . icon('users') . (int) ($c['enrolled_count'] ?? 0) . '</span></div>';
    $h .= '</div>';
    if (isset($opts['progress']) && $opts['progress'] !== null) {
        $h .= '<div class="course-card-progress"><div class="flex-between"><span>' . (int) $opts['progress'] . '% complete</span>'
            . ((int) $opts['progress'] >= 100 ? '<span class="text-success">' . icon('check-circle-2') . 'Done</span>' : '') . '</div>' . progress_bar($opts['progress']) . '</div>';
    }
    $h .= '<div class="course-card-footer"><span class="course-card-instructor">'
        . avatar_html(['name' => $c['instructor_name'], 'avatar' => $c['instructor_avatar'] ?? null], 'xs') . e($c['instructor_name']) . '</span>';
    $h .= $c['review_count'] > 0 ? '<span class="course-card-rating">' . icon('star') . number_format((float) $c['avg_rating'], 1) . ' <small>(' . (int) $c['review_count'] . ')</small></span>' : '<span class="text-soft small">New</span>';
    $h .= '</div></article>';
    return $h;
}

function stat_card(string $iconName, string $label, $value, string $tone = 'blue', string $sub = ''): string
{
    return '<div class="stat-card"><div class="stat-icon tone-' . e($tone) . '">' . icon($iconName) . '</div>'
        . '<div class="stat-body"><span class="stat-label">' . e($label) . '</span><strong class="stat-value">' . e((string) $value) . '</strong>'
        . ($sub ? '<span class="stat-sub">' . $sub . '</span>' : '') . '</div></div>';
}

/** Category <option> list. */
function category_options($selected = null): string
{
    $h = '';
    foreach (fetch_all('SELECT id, name FROM categories ORDER BY name') as $c) {
        $h .= '<option value="' . (int) $c['id'] . '"' . ((string) $selected === (string) $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    return $h;
}

function department_options($selected = null): string
{
    $h = '';
    foreach (fetch_all('SELECT id, name FROM departments ORDER BY name') as $d) {
        $h .= '<option value="' . (int) $d['id'] . '"' . ((string) $selected === (string) $d['id'] ? ' selected' : '') . '>' . e($d['name']) . '</option>';
    }
    return $h;
}

/** Course <option> list scoped to the current user (admin: all, instructor: own). */
function managed_course_options($selected = null, bool $publishedOnly = false): string
{
    $u = current_user();
    $sql = 'SELECT id, title FROM courses WHERE 1=1';
    $p = [];
    if ($u['role'] === 'instructor') { $sql .= ' AND instructor_id = ?'; $p[] = (int) $u['id']; }
    if ($publishedOnly) $sql .= " AND status = 'published'";
    $h = '';
    foreach (fetch_all($sql . ' ORDER BY title', $p) as $c) {
        $h .= '<option value="' . (int) $c['id'] . '"' . ((string) $selected === (string) $c['id'] ? ' selected' : '') . '>' . e($c['title']) . '</option>';
    }
    return $h;
}

function select_options(array $options, $selected = null): string
{
    $h = '';
    foreach ($options as $val => $label) {
        $h .= '<option value="' . e($val) . '"' . ((string) $selected === (string) $val ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $h;
}

function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="form-error">' . e($errors[$field]) . '</div>' : '';
}

function file_icon(string $ext): string
{
    $ext = strtolower($ext);
    return match (true) {
        $ext === 'pdf' => 'file-text',
        in_array($ext, ['doc', 'docx', 'txt'], true) => 'file-type-2',
        in_array($ext, ['ppt', 'pptx'], true) => 'presentation',
        in_array($ext, ['xls', 'xlsx'], true) => 'file-spreadsheet',
        in_array($ext, ['mp4', 'webm', 'mov'], true) => 'file-video',
        in_array($ext, ['zip'], true) => 'file-archive',
        in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) => 'file-image',
        default => 'file',
    };
}
