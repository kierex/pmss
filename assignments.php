<?php
require_once __DIR__ . '/includes/header.php';

$mid = effective_municipality_id();
$canManage = can('assignments.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') require_permission('assignments.manage');

// End an active assignment: frees the stall again
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'end') {
    verify_csrf();
    $aid = (int)($_POST['id'] ?? 0);
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            SELECT sa.stall_id, sa.status, mk.municipality_id
            FROM stall_assignments sa JOIN stalls s ON s.id = sa.stall_id JOIN markets mk ON mk.id = s.market_id
            WHERE sa.id = ? FOR UPDATE");
        $stmt->execute([$aid]);
        $row = $stmt->fetch();
        if (!$row) throw new RuntimeException('Assignment not found.');
        assert_municipality_access((int)$row['municipality_id']);
        if ($row['status'] !== 'Active') throw new RuntimeException('This assignment has already ended.');

        $pdo->prepare("UPDATE stall_assignments SET status='Ended', end_date = LEAST(COALESCE(end_date, CURDATE()), CURDATE()) WHERE id=?")->execute([$aid]);
        $pdo->prepare("UPDATE stalls SET status='Available' WHERE id=? AND status='Occupied'")->execute([$row['stall_id']]);
        $pdo->commit();
        audit_log('end_assignment', 'assignments', $aid, 'Assignment ended; stall ' . $row['stall_id'] . ' is available again');
        flash('success', 'Assignment ended. The stall is available again.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('End assignment failed: ' . $e->getMessage());
        flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Could not end the assignment.');
    }
    redirect(BASE_URL . '/assignments.php');
}

// Delete an ENDED assignment record (active ones must be ended first, so the stall stays consistent)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    verify_csrf();
    $aid = (int)($_POST['id'] ?? 0);
    $pdo = db();
    $st = $pdo->prepare("SELECT sa.status, sa.stall_id, mk.municipality_id FROM stall_assignments sa JOIN stalls s ON s.id = sa.stall_id JOIN markets mk ON mk.id = s.market_id WHERE sa.id = ?");
    $st->execute([$aid]);
    $row = $st->fetch();
    if (!$row) {
        flash('danger', 'Assignment not found.');
    } else {
        assert_municipality_access((int)$row['municipality_id']);
        if ($row['status'] === 'Active') {
            flash('danger', 'End this assignment first, then delete the record.');
        } else {
            $pdo->prepare("DELETE FROM stall_assignments WHERE id = ?")->execute([$aid]);
            audit_log('delete_assignment', 'assignments', $aid, 'Deleted ended assignment record');
            flash('success', 'Assignment record deleted.');
        }
    }
    redirect(BASE_URL . '/assignments.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    verify_csrf();
    $stallId = (int)($_POST['stall_id'] ?? 0);
    $tenantId = (int)($_POST['tenant_id'] ?? 0);
    $startDate = $_POST['start_date'] ?? '';
    $endDate = ($_POST['end_date'] ?? '') !== '' ? $_POST['end_date'] : null;
    $pdo = db();
    try {
        $pdo->beginTransaction();

        // Verify stall municipality
        $stmt = $pdo->prepare("SELECT mk.municipality_id, s.status FROM stalls s JOIN markets mk ON mk.id=s.market_id WHERE s.id=? FOR UPDATE");
        $stmt->execute([$stallId]);
        $row = $stmt->fetch();
        if (!$row) throw new Exception('Stall not found.');
        if ($row['status'] !== 'Available') throw new Exception('Stall is not available.');
        assert_municipality_access((int)$row['municipality_id']);

        // Verify tenant municipality matches
        $stmt = $pdo->prepare("SELECT municipality_id FROM tenants WHERE id=?");
        $stmt->execute([$tenantId]);
        $ten = $stmt->fetch();
        if (!$ten || (int)$ten['municipality_id'] !== (int)$row['municipality_id']) {
            throw new Exception('Tenant does not belong to this municipality.');
        }

        // No existing active assignment
        $stmt = $pdo->prepare("SELECT id FROM stall_assignments WHERE stall_id=? AND status='Active'");
        $stmt->execute([$stallId]);
        if ($stmt->fetch()) throw new Exception('Stall already has an active tenant.');

        $stmt = $pdo->prepare("
            INSERT INTO stall_assignments (stall_id, tenant_id, start_date, end_date, monthly_rent, status)
            VALUES (?,?,?,?,?, 'Active')
        ");
        $stmt->execute([$stallId, $tenantId, $startDate, $endDate, (float)($_POST['monthly_rent'] ?? 0)]);

        $pdo->prepare("UPDATE stalls SET status='Occupied' WHERE id=?")->execute([$stallId]);
        $pdo->commit();
        audit_log('assign_tenant', 'assignments', $stallId, "Tenant $tenantId → Stall $stallId");
        flash('success', 'Tenant assigned.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $known = $e instanceof PDOException ? 'Could not save the assignment. Please check the values.' : $e->getMessage();
        if ($e instanceof PDOException) error_log($e->getMessage());
        flash('danger', $known);
    }
    redirect(BASE_URL . '/assignments.php');
}

$where = [];
$params = [];
if ($mid !== null) { $where[] = 'mk.municipality_id = ?'; $params[] = $mid; }
$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $where[] = '(t.full_name LIKE ? OR s.stall_number LIKE ? OR mk.market_name LIKE ?)';
    for ($i = 0; $i < 3; $i++) $params[] = like_param($search);
}
$filterStatus = in_array($_GET['status'] ?? '', ['Active', 'Ended'], true) ? $_GET['status'] : '';
if ($filterStatus !== '') { $where[] = 'sa.status = ?'; $params[] = $filterStatus; }

$from = "FROM stall_assignments sa
        JOIN tenants t ON t.id = sa.tenant_id
        JOIN stalls s ON s.id = sa.stall_id
        JOIN markets mk ON mk.id = s.market_id
        JOIN municipalities mu ON mu.id = mk.municipality_id
        " . ($where ? 'WHERE '.implode(' AND ',$where) : '');
$cnt = db()->prepare("SELECT COUNT(*) $from");
$cnt->execute($params);
$pg = paginate((int)$cnt->fetchColumn(), 15);
$stmt = db()->prepare("SELECT sa.*, t.full_name, s.stall_number, mk.market_name, mu.municipality_name $from
        ORDER BY sa.created_at DESC, sa.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$stmt->execute($params);
$assignments = $stmt->fetchAll();

// Available stalls
$stmt = db()->prepare("
    SELECT s.id, s.stall_number, s.rental_rate, mk.market_name
    FROM stalls s JOIN markets mk ON mk.id=s.market_id
    WHERE s.status='Available' " . ($mid !== null ? " AND mk.municipality_id=?" : "") . "
    ORDER BY s.stall_number
");
$stmt->execute($mid !== null ? [$mid] : []);
$availableStalls = $stmt->fetchAll();

// Tenants
$stmt = db()->prepare("SELECT id, full_name FROM tenants WHERE status='Active' " . ($mid !== null ? "AND municipality_id=?" : "") . " ORDER BY full_name");
$stmt->execute($mid !== null ? [$mid] : []);
$allTenants = $stmt->fetchAll();
?>

<h1 class="page-title">Stall Assignments</h1>
<div class="toolbar">
  <form method="GET" class="filter-form">
    <input type="text" name="q" class="search-input" placeholder="Search tenant, stall, market" value="<?= e($search) ?>">
    <select name="status"><option value="">All Statuses</option>
      <?php foreach (['Active', 'Ended'] as $as): ?><option <?= $filterStatus === $as ? 'selected' : '' ?>><?= $as ?></option><?php endforeach; ?>
    </select>
    <button class="btn-secondary">Filter</button>
  </form>
  <?php if ($canManage): ?><button class="btn-primary" data-modal-open="assignModal">+ Assign Tenant</button><?php endif; ?>
</div>

<table class="data-table">
  <thead><tr><th>Tenant</th><th>Stall</th><th>Market</th><th>Start</th><th>End</th><th>Monthly Rent</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($assignments as $a): ?>
    <tr>
      <td><?= e($a['full_name']) ?></td>
      <td><?= e($a['stall_number']) ?></td>
      <td><?= e($a['market_name']) ?><br><small><?= e($a['municipality_name']) ?></small></td>
      <td><?= e($a['start_date']) ?></td>
      <td><?= e($a['end_date'] ?: '—') ?></td>
      <td>₱<?= number_format($a['monthly_rent'],2) ?></td>
      <td><span class="badge badge-<?= $a['status']==='Active'?'success':'secondary' ?>"><?= e($a['status']) ?></span></td>
      <td>
        <?php if ($canManage && $a['status'] === 'Active'): ?>
        <form method="POST" style="display:inline" onsubmit="return confirm('End this assignment and free the stall?')">
          <?= csrf_field() ?><input type="hidden" name="action" value="end"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
          <button class="btn-sm">End</button>
        </form>
        <?php elseif ($canManage): ?><?= delete_form('assignments.php', (int)$a['id'], 'Delete this ended assignment record? This cannot be undone.') ?><?php else: ?>—<?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$assignments): ?><tr><td colspan="8" class="empty">No assignments.</td></tr><?php endif; ?>
  </tbody>
</table>
<?= pagination_links($pg) ?>

<div class="modal" id="assignModal">
  <div class="modal-content">
    <h2>Assign Tenant</h2>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label>Stall <select name="stall_id" required>
        <option value="">— Available stalls —</option>
        <?php foreach ($availableStalls as $s): ?>
          <option value="<?= $s['id'] ?>" data-rate="<?= $s['rental_rate'] ?>"><?= e($s['stall_number']) ?> — <?= e($s['market_name']) ?> (₱<?= number_format($s['rental_rate'],2) ?>)</option>
        <?php endforeach; ?>
      </select></label>
      <label>Tenant <select name="tenant_id" required>
        <option value="">— Select tenant —</option>
        <?php foreach ($allTenants as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['full_name']) ?></option><?php endforeach; ?>
      </select></label>
      <label>Start Date <input type="date" name="start_date" value="<?= date('Y-m-d') ?>" required></label>
      <label>End Date <input type="date" name="end_date"></label>
      <label>Monthly Rent <input type="number" step="0.01" name="monthly_rent" required></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Assign</button>
      </div>
    </form>
  </div>
</div>

<script>
document.querySelector('#assignModal select[name=stall_id]').addEventListener('change', function() {
  const opt = this.options[this.selectedIndex];
  const rate = opt.getAttribute('data-rate');
  if (rate) document.querySelector('#assignModal input[name=monthly_rent]').value = rate;
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>