<?php
/**
 * Notifications API
 * GET  ?count=1          -> { unread }
 * GET                    -> { unread, items[] }  (latest 8)
 * POST action=read&id=N  -> mark one as read
 * POST action=read_all   -> mark all as read
 * POST action=delete&id  -> delete one
 */
require_once __DIR__ . '/../includes/bootstrap.php';
$user = require_login();
$uid = (int) $user['id'];

if (is_post()) {
    verify_csrf();
    switch (post('action')) {
        case 'read':
            q('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [int_post('id'), $uid]);
            break;
        case 'read_all':
            q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]);
            break;
        case 'delete':
            q('DELETE FROM notifications WHERE id = ? AND user_id = ?', [int_post('id'), $uid]);
            break;
        default:
            json_response(['ok' => false, 'message' => 'Unknown action.'], 422);
    }
    json_response(['ok' => true, 'unread' => unread_notification_count()]);
}

$unread = unread_notification_count();
if (get('count')) json_response(['ok' => true, 'unread' => $unread]);

$items = fetch_all('SELECT id, type, title, message, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 8', [$uid]);
foreach ($items as &$n) $n['ago'] = time_ago($n['created_at']);
unset($n);
json_response(['ok' => true, 'unread' => $unread, 'items' => $items]);
