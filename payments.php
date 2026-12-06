<?php
require_once __DIR__ . '/includes/header.php';

$mid = effective_municipality_id();
$canRecord = can('payments.record');
const PAY_METHODS = ['Cash', 'GCash', 'Bank Transfer', 'Check'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    require_permission('payments.record');
    verify_csrf();
    $billId = (int)($_POST['rental_bill_id'] ?? 0);
    $amount = (float)($_POST['amount'] ?? 0);
    $method = in_array($_POST['payment_method'] ?? '', PAY_METHODS, true) ? $_POST['payment_method'] : 'Cash';
    $payDate = ($_POST['payment_date'] ?? '') !== '' ? $_POST['payment_date'] : date('Y-m-d');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate) !== 1 || strtotime($payDate) === false) { flash('danger', 'Invalid payment date.'); redirect(BASE_URL.'/payments.php'); }
    if ($amount <= 0) { flash('danger', 'Amount must be positive.'); redirect(BASE_URL.'/payments.php'); }

    $pdo = db();
    try {
        $pdo->beginTransaction();

        // Fetch bill with lock
        $stmt = $pdo->prepare("
            SELECT rb.*, s.market_id, mk.municipality_id
            FROM rental_bills rb
            JOIN stalls s ON s.id = rb.stall_id
            JOIN markets mk ON mk.id = s.market_id
            WHERE rb.id = ? FOR UPDATE
        ");
        $stmt->execute([$billId]);
        $bill = $stmt->fetch();
        if (!$bill) throw new RuntimeException('Bill not found.');
        assert_municipality_access((int)$bill['municipality_id']);
        if ($bill['status'] === 'Paid') throw new RuntimeException('This bill is already fully paid.');

        // Never allow a payment larger than the remaining balance
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE rental_bill_id = ?");
        $stmt->execute([$billId]);
        $balance = round((float)$bill['amount'] - (float)$stmt->fetchColumn(), 2);
        if ($amount > $balance + 0.001) {
            throw new RuntimeException('Amount exceeds the remaining balance of ₱' . number_format($balance, 2) . '.');
        }

        // Insert payment
        $stmt = $pdo->prepare("
            INSERT INTO payments (rental_bill_id, tenant_id, stall_id, amount, payment_date, payment_method, reference_number, received_by, notes)
            VALUES (?,?,?,?,?,?,?,?,?)
        ");
        $stmt->execute([
            $billId, $bill['tenant_id'], $bill['stall_id'], $amount,
            $payDate,
            $method, trim($_POST['reference_number'] ?? ''),
            $_SESSION['user_id'], trim($_POST['notes'] ?? ''),
        ]);
        $paymentId = $pdo->lastInsertId();

        // Recalculate bill status
        $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE rental_bill_id = ?");
        $stmt->execute([$billId]);
        $paid = (float)$stmt->fetchColumn();

        if ($paid >= (float)$bill['amount']) $status = 'Paid';
        else {
            $pastDue = $bill['due_date'] < date('Y-m-d');
            $status = $pastDue ? 'Overdue' : ($paid > 0 ? 'Partially Paid' : 'Unpaid');
        }

        $pdo->prepare("UPDATE rental_bills SET status=? WHERE id=?")->execute([$status, $billId]);
        $pdo->commit();

        audit_log('create_payment', 'payments', $paymentId, "₱$amount for bill #$billId");
        flash('success', "Payment recorded. Bill now: $status");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($e->getMessage());
        $known = ($e instanceof RuntimeException || APP_DEBUG) ? $e->getMessage() : 'please try again.';
        flash('danger', 'Payment failed: ' . $known);
    }
    redirect(BASE_URL . '/payments.php');
}

// Delete a payment (e.g. entered by mistake). The bill status is recalculated in the same transaction.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    require_permission('payments.record');
    verify_csrf();
    $pid = (int)($_POST['id'] ?? 0);
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare("
            SELECT p.id, p.rental_bill_id, p.amount, mk.municipality_id
            FROM payments p JOIN stalls s ON s.id = p.stall_id JOIN markets mk ON mk.id = s.market_id
            WHERE p.id = ? FOR UPDATE");
        $st->execute([$pid]);
        $p = $st->fetch();
        if (!$p) throw new RuntimeException('Payment not found.');
        assert_municipality_access((int)$p['municipality_id']);
        $pdo->prepare("DELETE FROM payments WHERE id = ?")->execute([$pid]);
        $status = bill_recalc_status($pdo, (int)$p['rental_bill_id']);
        $pdo->commit();
        audit_log('delete_payment', 'payments', $pid, '₱' . $p['amount'] . ' removed from bill #' . $p['rental_bill_id'] . '; bill now ' . $status);
        flash('success', 'Payment deleted. Bill now: ' . $status);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Payment delete failed: ' . $e->getMessage());
        flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Could not delete the payment.');
    }
    redirect(BASE_URL . '/payments.php');
}

// List
$where = [];
$params = [];
if ($mid !== null) { $where[] = 'mk.municipality_id = ?'; $params[] = $mid; }
$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $where[] = '(t.full_name LIKE ? OR s.stall_number LIKE ? OR p.reference_number LIKE ? OR mk.market_name LIKE ?)';
    for ($i = 0; $i < 4; $i++) $params[] = like_param($search);
}
$filterMethod = in_array($_GET['method'] ?? '', PAY_METHODS, true) ? $_GET['method'] : '';
if ($filterMethod !== '') { $where[] = 'p.payment_method = ?'; $params[] = $filterMethod; }

$from = "FROM payments p
        JOIN tenants t ON t.id = p.tenant_id
        JOIN stalls s ON s.id = p.stall_id
        JOIN markets mk ON mk.id = s.market_id
        LEFT JOIN users u ON u.id = p.received_by
        " . ($where ? 'WHERE '.implode(' AND ',$where) : '');
$cnt = db()->prepare("SELECT COUNT(*) $from");
$cnt->execute($params);
$pg = paginate((int)$cnt->fetchColumn(), 15);
$stmt = db()->prepare("SELECT p.*, t.full_name tenant_name, s.stall_number, u.full_name receiver $from
        ORDER BY p.payment_date DESC, p.id DESC LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$stmt->execute($params);
$payments = $stmt->fetchAll();

// Bills for dropdown (unpaid / partial)
$billWhere = $mid !== null ? " AND mk.municipality_id = ? " : "";
$stmt = db()->prepare("
    SELECT rb.id, rb.amount, rb.status, t.full_name, s.stall_number,
           rb.amount - (SELECT COALESCE(SUM(py.amount),0) FROM payments py WHERE py.rental_bill_id = rb.id) AS balance
    FROM rental_bills rb
    JOIN tenants t ON t.id = rb.tenant_id
    JOIN stalls s ON s.id = rb.stall_id
    JOIN markets mk ON mk.id = s.market_id
    WHERE rb.status IN ('Unpaid','Partially Paid','Overdue') $billWhere
    ORDER BY rb.due_date
");
$stmt->execute($mid !== null ? [$mid] : []);
$openBills = $stmt->fetchAll();
?>

<h1 class="page-title">Payments</h1>
<div class="toolbar">
  <form method="GET" class="filter-form">
    <input type="text" name="q" class="search-input" placeholder="Search tenant, stall, reference, market" value="<?= e($search) ?>">
    <select name="method"><option value="">All Methods</option>
      <?php foreach (PAY_METHODS as $pm): ?><option <?= $filterMethod === $pm ? 'selected' : '' ?>><?= e($pm) ?></option><?php endforeach; ?>
    </select>
    <button class="btn-secondary">Filter</button>
  </form>
  <?php if ($canRecord): ?><button class="btn-primary" data-modal-open="payModal">+ Record Payment</button><?php endif; ?>
</div>

<table class="data-table">
  <thead><tr><th>Date</th><th>Tenant</th><th>Stall</th><th>Amount</th><th>Method</th><th>Reference</th><th>Received By</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($payments as $p): ?>
    <tr>
      <td><?= e(date('M d, Y', strtotime($p['payment_date']))) ?></td>
      <td><?= e($p['tenant_name']) ?></td>
      <td><?= e($p['stall_number']) ?></td>
      <td>₱<?= number_format($p['amount'],2) ?></td>
      <td><?= e($p['payment_method']) ?></td>
      <td><?= e($p['reference_number']) ?></td>
      <td><?= e($p['receiver'] ?? '—') ?></td>
      <td><?= $canRecord ? delete_form('payments.php', (int)$p['id'], 'Delete this payment of ₱' . number_format($p['amount'], 2) . '? The bill status will be recalculated.') : '—' ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$payments): ?><tr><td colspan="8" class="empty">No payments.</td></tr><?php endif; ?>
  </tbody>
</table>
<?= pagination_links($pg) ?>

<div class="modal" id="payModal">
  <div class="modal-content">
    <h2>Record Payment</h2>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label>Rental Bill <select name="rental_bill_id" required onchange="var b=this.options[this.selectedIndex].dataset.balance; if(b){document.getElementById('payAmount').value=b;}">
        <option value="">— Select open bill —</option>
        <?php foreach ($openBills as $b): ?>
          <option value="<?= (int)$b['id'] ?>" data-balance="<?= e(number_format((float)$b['balance'], 2, '.', '')) ?>">#<?= (int)$b['id'] ?> — <?= e($b['full_name']) ?> (<?= e($b['stall_number']) ?>) — balance ₱<?= number_format($b['balance'],2) ?> of ₱<?= number_format($b['amount'],2) ?> [<?= e($b['status']) ?>]</option>
        <?php endforeach; ?>
      </select></label>
      <label>Amount <input type="number" step="0.01" min="0.01" name="amount" id="payAmount" required></label>
      <label>Payment Date <input type="date" name="payment_date" value="<?= date('Y-m-d') ?>" required></label>
      <label>Method <select name="payment_method">
        <option>Cash</option><option>GCash</option><option>Bank Transfer</option><option>Check</option>
      </select></label>
      <label>Reference # <input name="reference_number"></label>
      <label>Notes <textarea name="notes"></textarea></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Save Payment</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>