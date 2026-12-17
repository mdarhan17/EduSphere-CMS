<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('admin');

$action = get('action');
$userQ = get('user');
$from = get('from');
$to = get('to');
$where = '1=1';
$params = [];
if ($action !== '') { $where .= ' AND a.action = ?'; $params[] = $action; }
if ($userQ !== '') { $where .= ' AND (u.name LIKE ? OR u.email LIKE ? OR a.ip_address LIKE ?)'; $like = '%' . addcslashes($userQ, '%_\\') . '%'; array_push($params, $like, $like, $like); }
if ($from && DateTime::createFromFormat('Y-m-d', $from)) { $where .= ' AND a.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to && DateTime::createFromFormat('Y-m-d', $to)) { $where .= ' AND a.created_at <= ?'; $params[] = $to . ' 23:59:59'; }

$base = "FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE $where";
if (get('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit-logs-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Time', 'User', 'Role', 'Action', 'Entity', 'Entity ID', 'Details', 'IP address']);
    foreach (fetch_all("SELECT a.*, u.name, u.role $base ORDER BY a.created_at DESC LIMIT 5000", $params) as $r) {
        fputcsv($out, [$r['created_at'], $r['name'] ?? 'System', $r['role'] ?? '', $r['action'], $r['entity_type'], $r['entity_id'], $r['details'], $r['ip_address']]);
    }
    exit;
}

$total = (int) fetch_value("SELECT COUNT(*) $base", $params);
$p = paginate($total, 20);
$rows = fetch_all("SELECT a.*, u.name, u.role, u.avatar $base ORDER BY a.created_at DESC, a.id DESC LIMIT ? OFFSET ?", array_merge($params, [$p['per'], $p['offset']]));
$actions = array_column(fetch_all('SELECT DISTINCT action FROM audit_logs ORDER BY action'), 'action');
$tone = fn($a) => str_contains($a, 'fail') || str_contains($a, 'unauthorized') || str_contains($a, 'delete') || str_contains($a, 'revoke') || str_contains($a, 'reject') ? 'danger'
    : (str_contains($a, 'login') || str_contains($a, 'logout') ? 'info' : (str_contains($a, 'creat') || str_contains($a, 'approv') || str_contains($a, 'issued') ? 'success' : 'neutral'));

$pageTitle = 'Audit Logs';
$activeNav = 'audit';
include __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1>Audit Logs</h1><p>Security and administrative events recorded across the platform (<?= number_format($total) ?> entries).</p></div>
  <div class="page-actions"><a class="btn btn-secondary" href="<?= e(query_url(['export' => 'csv', 'page' => null])) ?>"><?= icon('download') ?>Export CSV</a></div>
</div>
<div class="card">
  <div class="card-header">
    <form class="filters" method="get">
      <div class="input-icon"><?= icon('search') ?><input class="form-control" name="user" value="<?= e($userQ) ?>" placeholder="User, email or IP…"></div>
      <select class="form-select" name="action"><option value="">All actions</option><?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $a === $action ? 'selected' : '' ?>><?= e(ucwords(str_replace('_', ' ', $a))) ?></option><?php endforeach; ?></select>
      <input class="form-control" type="date" name="from" value="<?= e($from) ?>" title="From">
      <input class="form-control" type="date" name="to" value="<?= e($to) ?>" title="To">
      <button class="btn btn-secondary">Apply</button>
      <?php if ($action || $userQ || $from || $to): ?><a class="btn btn-ghost" href="<?= e(url('admin/audit_logs.php')) ?>">Reset</a><?php endif; ?>
    </form>
  </div>
  <?php if (!$rows): ?><?= empty_state('shield-check', 'No log entries match your filters') ?><?php else: ?>
  <div class="table-wrap">
    <table class="table table-compact">
      <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP address</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="nowrap small"><?= fmt_datetime($r['created_at']) ?><div class="xsmall text-soft"><?= time_ago($r['created_at']) ?></div></td>
          <td><div class="t-user" style="min-width:150px"><?= avatar_html(['name' => $r['name'] ?? 'System', 'avatar' => $r['avatar'] ?? null], 'xs') ?><div><strong class="small"><?= e($r['name'] ?? 'System / Guest') ?></strong><small><?= e(ucfirst($r['role'] ?? '')) ?></small></div></div></td>
          <td><span class="badge badge-<?= $tone($r['action']) ?>"><?= e(ucwords(str_replace('_', ' ', $r['action']))) ?></span></td>
          <td class="small text-muted nowrap"><?= e($r['entity_type'] ? ucfirst($r['entity_type']) . ($r['entity_id'] ? ' #' . $r['entity_id'] : '') : '—') ?></td>
          <td class="small" style="max-width:340px"><?= e(str_limit($r['details'], 110)) ?></td>
          <td class="small text-muted"><code><?= e($r['ip_address']) ?></code></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($p) ?>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
