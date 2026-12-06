<?php
require_once __DIR__ . '/includes/header.php';

$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$stmt = db()->prepare("
    SELECT s.*, mk.market_name, mk.municipality_id, mu.municipality_name, sec.section_name
    FROM stalls s
    JOIN markets mk ON mk.id = s.market_id
    JOIN municipalities mu ON mu.id = mk.municipality_id
    LEFT JOIN sections sec ON sec.id = s.section_id
    WHERE s.id = ?");
$stmt->execute([$id]);
$stall = $stmt->fetch();
if (!$stall) {
    flash('danger', 'Stall not found.');
    redirect(BASE_URL . '/stalls.php');
}
assert_municipality_access((int)$stall['municipality_id']);

$stmt = db()->prepare("
    SELECT sa.*, t.full_name, t.business_name
    FROM stall_assignments sa JOIN tenants t ON t.id = sa.tenant_id
    WHERE sa.stall_id = ? ORDER BY sa.start_date DESC, sa.id DESC");
$stmt->execute([$id]);
$history = $stmt->fetchAll();

$stmt = db()->prepare("
    SELECT rb.*, t.full_name FROM rental_bills rb JOIN tenants t ON t.id = rb.tenant_id
    WHERE rb.stall_id = ? ORDER BY rb.due_date DESC LIMIT 12");
$stmt->execute([$id]);
$bills = $stmt->fetchAll();
?>
<h1 class="page-title">Stall <?= e($stall['stall_number']) ?></h1>
<p class="page-sub"><?= e($stall['market_name']) ?> — <?= e($stall['municipality_name']) ?></p>
<div class="toolbar"><a class="btn-secondary" href="<?= BASE_URL ?>/stalls.php">&larr; Back to Stalls</a><span></span></div>

<div class="panel">
  <h3>Details</h3>
  <table class="data-table">
    <tr><th>Status</th><td><span class="badge badge-<?= strtolower($stall['status']) ?>"><?= e($stall['status']) ?></span></td></tr>
    <tr><th>Section</th><td><?= e($stall['section_name'] ?? '—') ?></td></tr>
    <tr><th>Type</th><td><?= e($stall['stall_type']) ?></td></tr>
    <tr><th>Size</th><td><?= e($stall['size']) ?></td></tr>
    <tr><th>Monthly Rate</th><td>₱<?= number_format($stall['rental_rate'], 2) ?></td></tr>
    <tr><th>Description</th><td><?= e($stall['description'] ?: '—') ?></td></tr>
  </table>
</div>

<div class="panel">
  <h3>Assignment History</h3>
  <table class="data-table">
    <thead><tr><th>Tenant</th><th>Business</th><th>Start</th><th>End</th><th>Monthly Rent</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($history as $h): ?>
      <tr>
        <td><a href="<?= BASE_URL ?>/tenant-view.php?id=<?= (int)$h['tenant_id'] ?>"><?= e($h['full_name']) ?></a></td>
        <td><?= e($h['business_name'] ?: '—') ?></td>
        <td><?= e($h['start_date']) ?></td>
        <td><?= e($h['end_date'] ?: '—') ?></td>
        <td>₱<?= number_format($h['monthly_rent'], 2) ?></td>
        <td><span class="badge badge-<?= $h['status'] === 'Active' ? 'success' : 'secondary' ?>"><?= e($h['status']) ?></span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$history): ?><tr><td colspan="6" class="empty">Never assigned.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<div class="panel">
  <h3>Recent Rental Bills</h3>
  <table class="data-table">
    <thead><tr><th>Tenant</th><th>Period</th><th>Amount</th><th>Due</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($bills as $b): ?>
      <tr>
        <td><?= e($b['full_name']) ?></td>
        <td><?= date('M', mktime(0, 0, 0, (int)$b['billing_month'], 1)) ?> <?= (int)$b['billing_year'] ?></td>
        <td>₱<?= number_format($b['amount'], 2) ?></td>
        <td><?= e(date('M d, Y', strtotime($b['due_date']))) ?></td>
        <td><span class="badge badge-<?= strtolower(str_replace(' ', '-', $b['status'])) ?>"><?= e($b['status']) ?></span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$bills): ?><tr><td colspan="5" class="empty">No bills.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
