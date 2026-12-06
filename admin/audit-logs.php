<?php
require_once __DIR__ . '/../includes/header.php';
require_super_admin();

// Latest entries when the page opens (newest first). New entries then arrive live at the top.
$auditRows = db()->query("
    SELECT al.id, al.created_at, u.full_name, al.action, al.module, al.details, al.ip_address
    FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
    ORDER BY al.id DESC LIMIT 100")->fetchAll();
$secRows = db()->query("
    SELECT id, created_at, event_type, user_id, ip_address, details
    FROM security_events ORDER BY id DESC LIMIT 100")->fetchAll();

// Highest existing id: the live feed only fetches rows newer than this, so nothing shows twice.
$maxAudit = (int)db()->query("SELECT COALESCE(MAX(id), 0) FROM audit_logs")->fetchColumn();
$maxSec   = (int)db()->query("SELECT COALESCE(MAX(id), 0) FROM security_events")->fetchColumn();
?>
<h1 class="page-title">Audit Logs &amp; Security Events <span id="liveStatus" class="live-dot live-on" title="Live: updating automatically"></span></h1>
<p class="page-sub">Latest 100 entries, updated live. New activity appears at the top within a few seconds.</p>

<div class="panel">
  <h3>Audit Logs</h3>
  <div class="table-wrap">
  <table class="data-table">
    <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Module</th><th>Details</th><th>IP</th></tr></thead>
    <tbody id="auditBody" data-last-id="<?= $maxAudit ?>">
    <?php foreach ($auditRows as $r): ?>
      <tr>
        <td><?= e($r['created_at']) ?></td>
        <td><?= e($r['full_name'] ?? '—') ?></td>
        <td><?= e($r['action']) ?></td>
        <td><?= e($r['module']) ?></td>
        <td><?= e($r['details']) ?></td>
        <td><?= e($r['ip_address'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$auditRows): ?><tr><td colspan="6" class="empty">No audit entries yet. New activity will appear here.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</div>

<div class="panel">
  <h3>Security Events</h3>
  <div class="table-wrap">
  <table class="data-table">
    <thead><tr><th>Time</th><th>Type</th><th>User ID</th><th>IP</th><th>Details</th></tr></thead>
    <tbody id="securityBody" data-last-id="<?= $maxSec ?>">
    <?php foreach ($secRows as $r): ?>
      <tr>
        <td><?= e($r['created_at']) ?></td>
        <td><?= e($r['event_type']) ?></td>
        <td><?= e($r['user_id'] ?? '—') ?></td>
        <td><?= e($r['ip_address'] ?? '—') ?></td>
        <td><?= e($r['details']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$secRows): ?><tr><td colspan="5" class="empty">No security events yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</div>

<script>
const BASE_URL = <?= json_encode(BASE_URL) ?>;
document.addEventListener('DOMContentLoaded', function () {
  startLiveFeed({ type: 'audit', container: document.getElementById('auditBody'), max: 100, interval: 3000,
    render: r => liveRow([r.created_at, r.full_name, r.action, r.module, r.details, r.ip_address]) });
  startLiveFeed({ type: 'security', container: document.getElementById('securityBody'), max: 100, interval: 3000,
    render: r => liveRow([r.created_at, r.event_type, r.user_id, r.ip_address, r.details]) });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
