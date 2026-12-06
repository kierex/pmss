<?php
require_once __DIR__ . '/includes/header.php';

$mid = effective_municipality_id();
$canManage = can('bills.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') require_permission('bills.manage');

// Auto-mark overdue (unpaid or partially paid, past due date)
refresh_overdue_bills(true);

// Generate monthly bills for every active assignment that does not have one yet
// Delete a bill: only when it has no payments (payments must never be orphaned)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    verify_csrf();
    $bid = (int)($_POST['id'] ?? 0);
    $pdo = db();
    $st = $pdo->prepare("SELECT rb.id, mk.municipality_id FROM rental_bills rb JOIN stalls s ON s.id = rb.stall_id JOIN markets mk ON mk.id = s.market_id WHERE rb.id = ?");
    $st->execute([$bid]);
    $row = $st->fetch();
    if (!$row) {
        flash('danger', 'Bill not found.');
    } else {
        assert_municipality_access((int)$row['municipality_id']);
        $pay = guard_count($pdo, "SELECT COUNT(*) FROM payments WHERE rental_bill_id = ?", [$bid]);
        if ($pay > 0) {
            flash('danger', 'Cannot delete bill #' . $bid . ': it has ' . $pay . ' payment(s). Delete those payments first.');
        } else {
            $pdo->prepare("DELETE FROM rental_bills WHERE id = ?")->execute([$bid]);
            audit_log('delete_bill', 'rental_bills', $bid, 'Deleted bill #' . $bid);
            flash('success', 'Bill deleted.');
        }
    }
    redirect(BASE_URL . '/rental-bills.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'generate') {
    verify_csrf();
    $gm = (int)($_POST['billing_month'] ?? 0);
    $gy = (int)($_POST['billing_year'] ?? 0);
    $gd = $_POST['due_date'] ?? '';
    $validDue = preg_match('/^\d{4}-\d{2}-\d{2}$/', $gd) === 1 && strtotime($gd) !== false;
    if ($gm < 1 || $gm > 12 || $gy < 2000 || $gy > 2100 || !$validDue) {
        flash('danger', 'Please enter a valid month, year and due date.');
    } else {
        try {
            $sql = "INSERT INTO rental_bills (stall_id, tenant_id, billing_month, billing_year, amount, due_date, status)
                    SELECT sa.stall_id, sa.tenant_id, ?, ?, sa.monthly_rent, ?, 'Unpaid'
                    FROM stall_assignments sa
                    JOIN stalls s ON s.id = sa.stall_id
                    JOIN markets mk ON mk.id = s.market_id
                    WHERE sa.status = 'Active'" . ($mid !== null ? " AND mk.municipality_id = ?" : "") . "
                      AND NOT EXISTS (SELECT 1 FROM rental_bills rb WHERE rb.stall_id = sa.stall_id AND rb.billing_month = ? AND rb.billing_year = ?)";
            $args = [$gm, $gy, $gd];
            if ($mid !== null) $args[] = $mid;
            array_push($args, $gm, $gy);
            $stmt = db()->prepare($sql);
            $stmt->execute($args);
            $n = $stmt->rowCount();
            audit_log('generate_bills', 'rental_bills', null, "Generated $n bill(s) for $gm/$gy");
            flash($n > 0 ? 'success' : 'info', $n > 0 ? "$n bill(s) generated." : 'No new bills needed: every active assignment already has a bill for that month.');
        } catch (PDOException $e) {
            error_log('Bill generation failed: ' . $e->getMessage());
            flash('danger', 'Could not generate bills.');
        }
    }
    redirect(BASE_URL . '/rental-bills.php');
}

// Create bill
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    verify_csrf();
    $stallId = (int)($_POST['stall_id'] ?? 0);
    $stmt = db()->prepare("SELECT mk.municipality_id FROM stalls s JOIN markets mk ON mk.id=s.market_id WHERE s.id=?");
    $stmt->execute([$stallId]);
    $row = $stmt->fetch();
    if (!$row) { flash('danger','Stall not found.'); }
    else {
        assert_municipality_access((int)$row['municipality_id']);
        $stmt = db()->prepare("SELECT tenant_id FROM stall_assignments WHERE stall_id=? AND status='Active' LIMIT 1");
        $stmt->execute([$stallId]);
        $assign = $stmt->fetch();
        if (!$assign) {
            flash('danger', 'No active tenant assigned to this stall.');
        } else {
            try {
                $stmt = db()->prepare("
                    INSERT INTO rental_bills (stall_id, tenant_id, billing_month, billing_year, amount, due_date, status)
                    VALUES (?,?,?,?,?,?,?)
                ");
                $stmt->execute([
                    $stallId, (int)$assign['tenant_id'],
                    (int)($_POST['billing_month'] ?? 0), (int)($_POST['billing_year'] ?? 0),
                    (float)($_POST['amount'] ?? 0), $_POST['due_date'] ?? '', 'Unpaid'
                ]);
                audit_log('create_bill', 'rental_bills', db()->lastInsertId(), "Bill for stall $stallId");
                flash('success', 'Rental bill created.');
            } catch (PDOException $e) {
                flash('danger', 'A bill for this stall and month already exists, or the values are invalid.');
            }
        }
    }
    redirect(BASE_URL . '/rental-bills.php');
}

$where = [];
$params = [];
if ($mid !== null) { $where[] = 'mk.municipality_id = ?'; $params[] = $mid; }
$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $where[] = '(t.full_name LIKE ? OR s.stall_number LIKE ? OR mk.market_name LIKE ?)';
    for ($i = 0; $i < 3; $i++) $params[] = like_param($search);
}
$billStatuses = ['Unpaid', 'Partially Paid', 'Paid', 'Overdue'];
$filterStatus = in_array($_GET['status'] ?? '', $billStatuses, true) ? $_GET['status'] : '';
if ($filterStatus !== '') { $where[] = 'rb.status = ?'; $params[] = $filterStatus; }

$from = "FROM rental_bills rb
        JOIN tenants t ON t.id = rb.tenant_id
        JOIN stalls s ON s.id = rb.stall_id
        JOIN markets mk ON mk.id = s.market_id
        " . ($where ? 'WHERE '.implode(' AND ',$where) : '');
$cnt = db()->prepare("SELECT COUNT(*) $from");
$cnt->execute($params);
$pg = paginate((int)$cnt->fetchColumn(), 15);
$stmt = db()->prepare("SELECT rb.*, t.full_name tenant_name, s.stall_number, mk.market_name $from
        ORDER BY rb.due_date DESC, rb.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$stmt->execute($params);
$bills = $stmt->fetchAll();

// Active assignments (for creating bill)
$stmt = db()->prepare("
    SELECT sa.id, sa.stall_id, sa.monthly_rent, t.full_name, s.stall_number, mk.municipality_id
    FROM stall_assignments sa
    JOIN tenants t ON t.id = sa.tenant_id
    JOIN stalls s ON s.id = sa.stall_id
    JOIN markets mk ON mk.id = s.market_id
    WHERE sa.status='Active' " . ($mid !== null ? " AND mk.municipality_id=?" : "")
);
$stmt->execute($mid !== null ? [$mid] : []);
$assignments = $stmt->fetchAll();
?>

<h1 class="page-title">Rental Bills</h1>
<div class="toolbar">
  <form method="GET" class="filter-form">
    <input type="text" name="q" class="search-input" placeholder="Search tenant, stall, market" value="<?= e($search) ?>">
    <select name="status"><option value="">All Statuses</option>
      <?php foreach ($billStatuses as $bs): ?><option <?= $filterStatus === $bs ? 'selected' : '' ?>><?= e($bs) ?></option><?php endforeach; ?>
    </select>
    <button class="btn-secondary">Filter</button>
  </form>
  <?php if ($canManage): ?>
  <div>
    <button class="btn-secondary" data-modal-open="genModal">Generate Monthly Bills</button>
    <button class="btn-primary" data-modal-open="billModal">+ Create Bill</button>
  </div>
  <?php endif; ?>
</div>

<table class="data-table">
  <thead><tr><th>Bill #</th><th>Tenant</th><th>Stall</th><th>Period</th><th>Amount</th><th>Due Date</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($bills as $b): ?>
    <tr>
      <td>#<?= $b['id'] ?></td>
      <td><?= e($b['tenant_name']) ?></td>
      <td><?= e($b['stall_number']) ?></td>
      <td><?= date('M', mktime(0,0,0,$b['billing_month'],1)) ?> <?= $b['billing_year'] ?></td>
      <td>₱<?= number_format($b['amount'],2) ?></td>
      <td><?= e(date('M d, Y', strtotime($b['due_date']))) ?></td>
      <td><span class="badge badge-<?= strtolower(str_replace(' ','-',$b['status'])) ?>"><?= e($b['status']) ?></span></td>
      <td><?= can('bills.manage') ? delete_form('rental-bills.php', (int)$b['id'], 'Delete bill #' . $b['id'] . '? This cannot be undone.') : '—' ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$bills): ?><tr><td colspan="8" class="empty">No bills.</td></tr><?php endif; ?>
  </tbody>
</table>
<?= pagination_links($pg) ?>

<div class="modal" id="genModal">
  <div class="modal-content">
    <h2>Generate Monthly Bills</h2>
    <p class="page-sub">Creates one bill (using each tenant's monthly rent) for every active assignment that has no bill yet for the chosen month.</p>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="generate">
      <label>Billing Month <select name="billing_month" required>
        <?php for ($i=1;$i<=12;$i++): ?><option value="<?= $i ?>" <?= $i==date('n')?'selected':'' ?>><?= date('F', mktime(0,0,0,$i,1)) ?></option><?php endfor; ?>
      </select></label>
      <label>Billing Year <input type="number" name="billing_year" value="<?= date('Y') ?>" required></label>
      <label>Due Date <input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+15 days')) ?>" required></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Generate</button>
      </div>
    </form>
  </div>
</div>

<div class="modal" id="billModal">
  <div class="modal-content">
    <h2>Create Rental Bill</h2>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label>Assignment <select name="stall_id" required onchange="var r=this.options[this.selectedIndex].dataset.rent; if(r){document.getElementById('billAmount').value=r;}">
        <option value="">— Select active tenant —</option>
        <?php foreach ($assignments as $a): ?>
          <option value="<?= (int)$a['stall_id'] ?>" data-rent="<?= e($a['monthly_rent']) ?>"><?= e($a['full_name']) ?> — <?= e($a['stall_number']) ?> (₱<?= number_format($a['monthly_rent'],2) ?>)</option>
        <?php endforeach; ?>
      </select></label>
      <label>Billing Month <select name="billing_month" required>
        <?php for ($i=1;$i<=12;$i++): ?><option value="<?= $i ?>" <?= $i==date('n')?'selected':'' ?>><?= date('F', mktime(0,0,0,$i,1)) ?></option><?php endfor; ?>
      </select></label>
      <label>Billing Year <input type="number" name="billing_year" value="<?= date('Y') ?>" required></label>
      <label>Amount <input type="number" step="0.01" min="0.01" name="amount" id="billAmount" required></label>
      <label>Due Date <input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+15 days')) ?>" required></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Create</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>