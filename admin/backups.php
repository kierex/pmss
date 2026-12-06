<?php
require_once __DIR__ . '/../includes/header.php';
require_super_admin();

// Manual backup (the automatic Saturday backup lives in includes/backup.php)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'manual') {
    verify_csrf();
    try {
        $res = create_backup('manual', (int)$_SESSION['user_id']);
    } catch (Throwable $e) {
        error_log('Manual backup failed: ' . $e->getMessage());
        $res = ['ok' => false];
    }
    if (!empty($res['ok'])) {
        audit_log('backup_manual', 'backups', null, 'Created ' . $res['filename']);
        flash('success', 'Backup created: ' . $res['filename']);
    } else {
        flash('danger', 'Backup failed.' . (!empty($res['message']) ? ' ' . $res['message'] : ''));
    }
    redirect(BASE_URL . '/admin/backups.php');
}

$logs = db()->query("
    SELECT bl.*, u.full_name FROM backup_logs bl
    LEFT JOIN users u ON u.id = bl.created_by
    ORDER BY bl.created_at DESC LIMIT 50
")->fetchAll();
?>
<h1 class="page-title">Database Backups</h1>
<div class="toolbar"><span></span>
  <form method="POST"><?= csrf_field() ?><input type="hidden" name="action" value="manual"><button class="btn-primary">Create Backup Now</button></form>
</div>
<table class="data-table">
  <thead><tr><th>Filename</th><th>Type</th><th>Size</th><th>Date</th><th>Created By</th><th>Download</th></tr></thead>
  <tbody id="backupBody" data-last-id="<?= (int)max(array_column($logs, 'id') ?: [0]) ?>">
  <?php foreach ($logs as $l): ?>
    <tr>
      <td><?= e($l['backup_filename']) ?></td>
      <td><?= e($l['backup_type']) ?></td>
      <td><?= number_format($l['file_size'] / 1024, 1) ?> KB</td>
      <td><?= e($l['created_at']) ?></td>
      <td><?= e($l['full_name'] ?? 'System') ?></td>
      <td><a class="btn-sm" href="<?= BASE_URL ?>/admin/download-backup.php?file=<?= urlencode($l['backup_filename']) ?>">Download</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$logs): ?><tr><td colspan="6" class="empty">No backups yet.</td></tr><?php endif; ?>
  </tbody>
</table>
<script>
const BASE_URL = <?= json_encode(BASE_URL) ?>;
document.addEventListener('DOMContentLoaded', function () {
  startLiveFeed({ type: 'backups', container: document.getElementById('backupBody'), max: 50,
    render: function (r) {
      const tr = liveRow([r.backup_filename, r.backup_type, (r.file_size / 1024).toFixed(1) + ' KB', r.created_at, r.full_name || 'System']);
      const td = document.createElement('td');
      const a = document.createElement('a');
      a.className = 'btn-sm';
      a.textContent = 'Download';
      a.href = BASE_URL + '/admin/download-backup.php?file=' + encodeURIComponent(r.backup_filename);
      td.appendChild(a); tr.appendChild(td);
      return tr;
    } });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
