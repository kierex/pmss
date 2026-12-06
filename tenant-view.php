<?php
require_once __DIR__ . '/includes/header.php';

$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;

$stmt = db()->prepare("
    SELECT t.*, m.municipality_name
    FROM tenants t JOIN municipalities m ON m.id = t.municipality_id
    WHERE t.id = ?
");
$stmt->execute([$id]);
$tenant = $stmt->fetch();
if (!$tenant) {
    flash('danger', 'Tenant not found.');
    redirect(BASE_URL . '/tenants.php');
}
assert_municipality_access((int)$tenant['municipality_id']);

$stmt = db()->prepare("
    SELECT sa.*, s.stall_number, mk.market_name
    FROM stall_assignments sa
    JOIN stalls s ON s.id = sa.stall_id
    JOIN markets mk ON mk.id = s.market_id
    WHERE sa.tenant_id = ?
    ORDER BY sa.created_at DESC
");
$stmt->execute([$id]);
$assignments = $stmt->fetchAll();

$stmt = db()->prepare("
    SELECT rb.*, s.stall_number
    FROM rental_bills rb JOIN stalls s ON s.id = rb.stall_id
    WHERE rb.tenant_id = ?
    ORDER BY rb.due_date DESC LIMIT 24
");
$stmt->execute([$id]);
$bills = $stmt->fetchAll();

$stmt = db()->prepare("
    SELECT p.*, s.stall_number
    FROM payments p JOIN stalls s ON s.id = p.stall_id
    WHERE p.tenant_id = ?
    ORDER BY p.payment_date DESC, p.id DESC LIMIT 20
");
$stmt->execute([$id]);
$payments = $stmt->fetchAll();

$fileLink = function (?string $file, string $label, string $kind) use ($tenant) {
    if (!$file) return '<span class="empty">Not uploaded</span>';
    // Served by file.php, which checks login + municipality access (direct /uploads URLs are blocked)
    return '<a href="' . e(BASE_URL . '/file.php?t=' . (int)$tenant['id'] . '&f=' . $kind) . '" target="_blank" rel="noopener">' . e($label) . '</a>';
};?>
<h1 class="page-title"><?= e($tenant['full_name']) ?></h1>
<p class="page-sub"><?= e($tenant['business_name'] ?: 'No business name') ?> — <?= e($tenant['municipality_name']) ?></p>
<div class="toolbar"><a class="btn-secondary" href="<?= BASE_URL ?>/tenants.php">&larr; Back to Tenants</a>
  <?php if (can('tenants.manage')): ?><a class="btn-primary" href="<?= BASE_URL ?>/tenant-edit.php?id=<?= (int)$tenant['id'] ?>">Edit Tenant</a> <?= delete_form('tenants.php', (int)$tenant['id'], 'Delete tenant ' . $tenant['full_name'] . '? This cannot be undone.', 'Delete Tenant') ?><?php else: ?><span></span><?php endif; ?>
</div>

<div class="two-col">
  <div class="panel">
    <h3>Details</h3>
    <table class="data-table">
      <tr><th>Status</th><td><span class="badge badge-<?= strtolower($tenant['status']) === 'active' ? 'success' : 'secondary' ?>"><?= e(ucfirst(strtolower($tenant['status']))) ?></span></td></tr>
      <tr><th>Contact</th><td><?= e($tenant['contact_number']) ?></td></tr>
      <tr><th>Email</th><td><?= e($tenant['email'] ?: '—') ?></td></tr>
      <tr><th>Address</th><td><?= e($tenant['address'] ?: '—') ?></td></tr>
      <tr><th>Valid ID</th><td><?= $fileLink($tenant['valid_id'], 'View Valid ID', 'id') ?></td></tr>
      <tr><th>Business Permit</th><td><?= $fileLink($tenant['business_permit'], 'View Permit', 'permit') ?></td></tr>
    </table>
  </div>
  <div class="panel">
    <h3>Stall Assignments</h3>
    <table class="data-table">
      <thead><tr><th>Stall</th><th>Market</th><th>Start</th><th>End</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($assignments as $a): ?>
        <tr>
          <td><?= e($a['stall_number']) ?></td>
          <td><?= e($a['market_name']) ?></td>
          <td><?= e($a['start_date']) ?></td>
          <td><?= e($a['end_date'] ?: '—') ?></td>
          <td><span class="badge badge-<?= $a['status'] === 'Active' ? 'success' : 'secondary' ?>"><?= e($a['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$assignments): ?><tr><td colspan="5" class="empty">No assignments.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="panel">
  <h3>Recent Rental Bills</h3>
  <table class="data-table">
    <thead><tr><th>Bill #</th><th>Stall</th><th>Period</th><th>Amount</th><th>Due Date</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($bills as $b): ?>
      <tr>
        <td>#<?= (int)$b['id'] ?></td>
        <td><?= e($b['stall_number']) ?></td>
        <td><?= date('M', mktime(0, 0, 0, (int)$b['billing_month'], 1)) ?> <?= (int)$b['billing_year'] ?></td>
        <td>₱<?= number_format($b['amount'], 2) ?></td>
        <td><?= e(date('M d, Y', strtotime($b['due_date']))) ?></td>
        <td><span class="badge badge-<?= strtolower(str_replace(' ', '-', $b['status'])) ?>"><?= e($b['status']) ?></span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$bills): ?><tr><td colspan="6" class="empty">No bills.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <h3>Payment History</h3>
  <table class="data-table">
    <thead><tr><th>Date</th><th>Stall</th><th>Amount</th><th>Method</th><th>Reference</th></tr></thead>
    <tbody>
    <?php foreach ($payments as $py): ?>
      <tr>
        <td><?= e(date('M d, Y', strtotime($py['payment_date']))) ?></td>
        <td><?= e($py['stall_number']) ?></td>
        <td>₱<?= number_format($py['amount'], 2) ?></td>
        <td><?= e($py['payment_method']) ?></td>
        <td><?= e($py['reference_number'] ?: '—') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$payments): ?><tr><td colspan="5" class="empty">No payments.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
