<?php
/** Admin: activate / deactivate / approve a user account. POST id=N&status=active|inactive */
require_once __DIR__ . '/../includes/bootstrap.php';
$admin = require_role('admin');
if (!is_post()) json_response(['ok' => false, 'message' => 'Method not allowed.'], 405);
verify_csrf();

$id = int_post('id');
$status = post('status');
if (!in_array($status, ['active', 'inactive'], true)) json_response(['ok' => false, 'message' => 'Invalid status.'], 422);
if ($id === (int) $admin['id']) json_response(['ok' => false, 'message' => 'You cannot change your own account status.'], 422);
$u = fetch_one('SELECT id, name, role, status FROM users WHERE id = ?', [$id]);
if (!$u) json_response(['ok' => false, 'message' => 'User not found.'], 404);

q('UPDATE users SET status = ? WHERE id = ?', [$status, $id]);
$wasPending = $u['status'] === 'pending';
audit('user_status_changed', 'user', $id, $u['name'] . ': ' . $u['status'] . ' → ' . $status);
if ($status === 'active') {
    notify($id, 'account', $wasPending ? 'Your account has been approved' : 'Your account was reactivated',
        $wasPending ? 'Welcome aboard! You can now sign in and start creating courses.' : 'You can sign in again.', dashboard_url($u['role']));
}
json_response(['ok' => true, 'status' => $status, 'message' => $u['name'] . ($status === 'active' ? ($wasPending ? ' approved.' : ' activated.') : ' deactivated.')]);
