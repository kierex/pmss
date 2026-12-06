<?php
$useChartJs = true;
require_once __DIR__ . '/includes/header.php';

$pdo = db();
$mid = effective_municipality_id();   // null = all municipalities (Super Admin only); others are forced to their own

$stallStatuses = ['Available', 'Occupied', 'Reserved', 'Maintenance', 'Inactive'];
$billStatuses  = ['Paid', 'Partially Paid', 'Unpaid', 'Overdue'];
$where = function (array $w) { return $w ? ' WHERE ' . implode(' AND ', $w) : ''; };

/* ── Filters (every value is validated against what this user may see) ── */
$st = $pdo->prepare("
    SELECT m.id, m.market_name, mu.municipality_name
    FROM markets m JOIN municipalities mu ON mu.id = m.municipality_id
    " . ($mid !== null ? "WHERE m.municipality_id = ?" : "") . "
    ORDER BY mu.id, m.market_name");
$st->execute($mid !== null ? [$mid] : []);
$marketOptions = $st->fetchAll();
$marketIds = array_map('intval', array_column($marketOptions, 'id'));

$fMarket = (isset($_GET['market_id']) && ctype_digit((string)$_GET['market_id']) && in_array((int)$_GET['market_id'], $marketIds, true))
    ? (int)$_GET['market_id'] : 0;
$dateOk = function ($d) { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && strtotime($d) !== false; };
$fFrom  = $dateOk($_GET['from'] ?? null) ? $_GET['from'] : '';
$fTo    = $dateOk($_GET['to'] ?? null) ? $_GET['to'] : '';
$fStall = in_array($_GET['stall_status'] ?? '', $stallStatuses, true) ? $_GET['stall_status'] : '';
$fPay   = in_array($_GET['payment_status'] ?? '', $billStatuses, true) ? $_GET['payment_status'] : '';
$filtersActive = ($fMarket || $fFrom || $fTo || $fStall || $fPay || (is_super_admin() && $mid !== null));

/* ── Stalls by status ── */
$w = []; $p = [];
if ($mid !== null) { $w[] = 'm.municipality_id = ?'; $p[] = $mid; }
if ($fMarket)      { $w[] = 's.market_id = ?';       $p[] = $fMarket; }
if ($fStall)       { $w[] = 's.status = ?';          $p[] = $fStall; }
$stmt = $pdo->prepare("SELECT s.status, COUNT(*) c FROM stalls s JOIN markets m ON m.id = s.market_id" . $where($w) . " GROUP BY s.status");
$stmt->execute($p);
$stallCounts = array_fill_keys($stallStatuses, 0);
$totalStalls = 0;
foreach ($stmt->fetchAll() as $r) { $stallCounts[$r['status']] = (int)$r['c']; $totalStalls += (int)$r['c']; }

/* ── Tenants ── */
$w = []; $p = [];
if ($mid !== null) { $w[] = 't.municipality_id = ?'; $p[] = $mid; }
if ($fMarket) {
    $w[] = 'EXISTS (SELECT 1 FROM stall_assignments sa JOIN stalls s2 ON s2.id = sa.stall_id WHERE sa.tenant_id = t.id AND s2.market_id = ?)';
    $p[] = $fMarket;
}
$stmt = $pdo->prepare("SELECT t.status, COUNT(*) c FROM tenants t" . $where($w) . " GROUP BY t.status");
$stmt->execute($p);
$tenantCounts = ['active' => 0, 'inactive' => 0];
$totalTenants = 0;
foreach ($stmt->fetchAll() as $r) { $tenantCounts[strtolower($r['status'])] = (int)$r['c']; $totalTenants += (int)$r['c']; }

/* ── Rental bills (market, payment status and due-date range apply) ── */
$w = []; $p = [];
if ($mid !== null) { $w[] = 'm.municipality_id = ?'; $p[] = $mid; }
if ($fMarket)      { $w[] = 's.market_id = ?';       $p[] = $fMarket; }
if ($fPay)         { $w[] = 'rb.status = ?';         $p[] = $fPay; }
if ($fFrom)        { $w[] = 'rb.due_date >= ?';      $p[] = $fFrom; }
if ($fTo)          { $w[] = 'rb.due_date <= ?';      $p[] = $fTo; }
$stmt = $pdo->prepare("
    SELECT rb.status, COUNT(*) c
    FROM rental_bills rb JOIN stalls s ON s.id = rb.stall_id JOIN markets m ON m.id = s.market_id
    " . $where($w) . " GROUP BY rb.status");
$stmt->execute($p);
$billCounts = array_fill_keys($billStatuses, 0);
$totalBills = 0;
foreach ($stmt->fetchAll() as $r) { $billCounts[$r['status']] = (int)$r['c']; $totalBills += (int)$r['c']; }

/* ── Payments (market, payment-date range and the bill's payment status apply) ── */
$pw = []; $pp = [];
if ($mid !== null) { $pw[] = 'm.municipality_id = ?'; $pp[] = $mid; }
if ($fMarket)      { $pw[] = 's.market_id = ?';       $pp[] = $fMarket; }
if ($fPay)         { $pw[] = 'rb.status = ?';         $pp[] = $fPay; }
if ($fFrom)        { $pw[] = 'p.payment_date >= ?';   $pp[] = $fFrom; }
if ($fTo)          { $pw[] = 'p.payment_date <= ?';   $pp[] = $fTo; }
$payFrom = "FROM payments p
            JOIN stalls s ON s.id = p.stall_id
            JOIN markets m ON m.id = s.market_id
            LEFT JOIN rental_bills rb ON rb.id = p.rental_bill_id";
$stmt = $pdo->prepare("SELECT COUNT(*) c, COALESCE(SUM(p.amount), 0) total $payFrom" . $where($pw));
$stmt->execute($pp);
$payRow = $stmt->fetch();
$totalPayments = (int)$payRow['c'];
$totalRevenue  = (float)$payRow['total'];

/* ── Markets / sections / municipalities ── */
$w = []; $p = [];
if ($mid !== null) { $w[] = 'm.municipality_id = ?'; $p[] = $mid; }
if ($fMarket)      { $w[] = 'm.id = ?';              $p[] = $fMarket; }
$stmt = $pdo->prepare("SELECT COUNT(*) FROM markets m" . $where($w));
$stmt->execute($p);
$totalMarkets = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM sections sc JOIN markets m ON m.id = sc.market_id" . $where($w));
$stmt->execute($p);
$totalSections = (int)$stmt->fetchColumn();
$totalMunis = $mid === null ? (int)$pdo->query("SELECT COUNT(*) FROM municipalities WHERE status = 'active'")->fetchColumn() : 1;

/* ── Municipality distribution (whole system, Super Admin only) ── */
$muniChartLabels = []; $muniChartData = [];
if ($mid === null) {
    $join = ''; $jp = [];
    if ($fMarket) { $join .= ' AND s.market_id = ?'; $jp[] = $fMarket; }
    if ($fStall)  { $join .= ' AND s.status = ?';    $jp[] = $fStall; }
    $stmt = $pdo->prepare("
        SELECT mu.municipality_name, COUNT(s.id) c
        FROM municipalities mu
        LEFT JOIN markets m ON m.municipality_id = mu.id
        LEFT JOIN stalls s ON s.market_id = m.id $join
        GROUP BY mu.id, mu.municipality_name ORDER BY mu.id");
    $stmt->execute($jp);
    foreach ($stmt->fetchAll() as $r) { $muniChartLabels[] = $r['municipality_name']; $muniChartData[] = (int)$r['c']; }
}

/* ── Per-municipality overview (Super Admin, unfiltered all-time totals) ── */
$overview = [];
if ($mid === null) {
    $overview = $pdo->query("
        SELECT mu.id, mu.municipality_name,
          (SELECT COUNT(*) FROM markets m WHERE m.municipality_id = mu.id) AS markets,
          (SELECT COUNT(*) FROM stalls s JOIN markets m ON m.id = s.market_id WHERE m.municipality_id = mu.id) AS stalls,
          (SELECT COUNT(*) FROM stalls s JOIN markets m ON m.id = s.market_id WHERE m.municipality_id = mu.id AND s.status = 'Occupied') AS occupied,
          (SELECT COUNT(*) FROM tenants t WHERE t.municipality_id = mu.id) AS tenants,
          (SELECT COALESCE(SUM(p.amount), 0) FROM payments p JOIN stalls s ON s.id = p.stall_id JOIN markets m ON m.id = s.market_id WHERE m.municipality_id = mu.id) AS revenue
        FROM municipalities mu ORDER BY mu.id")->fetchAll();
}

/* ── Recent payments (same filters) ── */
$stmt = $pdo->prepare("
    SELECT p.*, t.full_name tenant_name, s.stall_number
    $payFrom
    JOIN tenants t ON t.id = p.tenant_id
    " . $where($pw) . "
    ORDER BY p.created_at DESC LIMIT 5");
$stmt->execute($pp);
$recentPayments = $stmt->fetchAll();

/* ── Recent activity: latest 8 entries, then live updates ── */
$recentStmt = db()->prepare("
    SELECT al.id, al.created_at, al.action, al.module, u.full_name
    FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
    " . ($mid !== null ? "WHERE u.municipality_id = :mid" : "") . "
    ORDER BY al.id DESC LIMIT 8");
$recentStmt->execute($mid !== null ? ['mid' => $mid] : []);
$recentActivity = $recentStmt->fetchAll();
$activityStart = (int)db()->query("SELECT COALESCE(MAX(id), 0) FROM audit_logs")->fetchColumn();

/* ── Alerts: overdue bills and assignments ending within 30 days ── */
$aw = []; $ap = [];
if ($mid !== null) { $aw[] = 'm.municipality_id = ?'; $ap[] = $mid; }
if ($fMarket)      { $aw[] = 's.market_id = ?';       $ap[] = $fMarket; }
$stmt = $pdo->prepare("SELECT COUNT(*) FROM rental_bills rb JOIN stalls s ON s.id = rb.stall_id JOIN markets m ON m.id = s.market_id" . $where(array_merge($aw, ["rb.status = 'Overdue'"])));
$stmt->execute($ap);
$overdueAlert = (int)$stmt->fetchColumn();
$stmt = $pdo->prepare("
    SELECT sa.end_date, t.full_name, s.stall_number
    FROM stall_assignments sa
    JOIN tenants t ON t.id = sa.tenant_id
    JOIN stalls s ON s.id = sa.stall_id
    JOIN markets m ON m.id = s.market_id
    " . $where(array_merge($aw, ["sa.status = 'Active'", "sa.end_date IS NOT NULL", "sa.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)"])) . "
    ORDER BY sa.end_date LIMIT 5");
$stmt->execute($ap);
$expiring = $stmt->fetchAll();

/* ── Chart datasets (straight from the queries above) ── */
$stallChartLabels  = array_keys($stallCounts);   $stallChartData  = array_values($stallCounts);
$billChartLabels   = array_keys($billCounts);    $billChartData   = array_values($billCounts);
$tenantChartLabels = array_map('ucfirst', array_keys($tenantCounts)); $tenantChartData = array_values($tenantCounts);

$cards = [
    ['fa-shop',                  'blue',   $totalStalls,                         'Total Stalls'],
    ['fa-circle-check',          'green',  $stallCounts['Occupied'],             'Occupied'],
    ['fa-door-open',             'amber',  $stallCounts['Available'],            'Available'],
    ['fa-bookmark',              'purple', $stallCounts['Reserved'],             'Reserved'],
    ['fa-screwdriver-wrench',    'red',    $stallCounts['Maintenance'],          'Maintenance'],
    ['fa-users',                 'purple', $totalTenants,                        'Tenants'],
    ['fa-user-check',            'green',  $tenantCounts['active'],              'Active Tenants'],
    ['fa-city',                  'teal',   $totalMunis,                          'Municipalities'],
    ['fa-store',                 'blue',   $totalMarkets,                        'Markets'],
    ['fa-table-cells-large',     'teal',   $totalSections,                       'Sections'],
    ['fa-file-invoice-dollar',   'blue',   $totalBills,                          'Rental Bills'],
    ['fa-check-double',          'green',  $billCounts['Paid'],                  'Paid Bills'],
    ['fa-hourglass-half',        'amber',  $billCounts['Unpaid'],                'Unpaid Bills'],
    ['fa-triangle-exclamation',  'red',    $billCounts['Overdue'],               'Overdue Bills'],
    ['fa-receipt',               'teal',   $totalPayments,                       'Payments'],
    ['fa-money-bill-wave',       'green',  '₱' . number_format($totalRevenue, 2), 'Total Revenue'],
];
?>

<h1 class="page-title">Dashboard</h1>
<div class="quick-links">
  <a class="btn-secondary" href="<?= BASE_URL ?>/profile.php"><i class="fa-solid fa-key"></i> Change Password</a>
  <a class="btn-secondary" href="<?= BASE_URL ?>/profile.php"><i class="fa-solid fa-user-gear"></i> My Account</a>
  <?php if ($isSuper): ?><a class="btn-secondary" href="<?= BASE_URL ?>/admin/users.php"><i class="fa-solid fa-user-shield"></i> Manage Administrators</a><?php endif; ?>
</div>
<p class="page-sub">Live statistics from the database<?= $mid ? ' — ' . e($user['municipality_name'] ?? 'Selected municipality') : ' — All Municipalities' ?><?= $filtersActive ? ' (filtered)' : '' ?></p>

<!-- Filters: every change re-runs the SQL above -->
<form method="GET" class="filter-form dashboard-filters" id="dashFilters">
  <?php if (is_super_admin()): ?>
  <select name="municipality_id" onchange="this.form.submit()" title="Municipality">
    <option value="">All Municipalities</option>
    <?php foreach (get_municipalities() as $mu): ?>
      <option value="<?= (int)$mu['id'] ?>" <?= $mid === (int)$mu['id'] ? 'selected' : '' ?>><?= e($mu['municipality_name']) ?></option>
    <?php endforeach; ?>
  </select>
  <?php endif; ?>
  <select name="market_id" onchange="this.form.submit()" title="Market">
    <option value="">All Markets</option>
    <?php foreach ($marketOptions as $mk): ?>
      <option value="<?= (int)$mk['id'] ?>" <?= $fMarket === (int)$mk['id'] ? 'selected' : '' ?>><?= e($mk['market_name']) ?><?= $mid === null ? ' (' . e($mk['municipality_name']) . ')' : '' ?></option>
    <?php endforeach; ?>
  </select>
  <select name="stall_status" onchange="this.form.submit()" title="Stall status">
    <option value="">Any Stall Status</option>
    <?php foreach ($stallStatuses as $ss): ?><option <?= $fStall === $ss ? 'selected' : '' ?>><?= e($ss) ?></option><?php endforeach; ?>
  </select>
  <select name="payment_status" onchange="this.form.submit()" title="Payment status">
    <option value="">Any Payment Status</option>
    <?php foreach ($billStatuses as $bs): ?><option <?= $fPay === $bs ? 'selected' : '' ?>><?= e($bs) ?></option><?php endforeach; ?>
  </select>
  <input type="date" name="from" value="<?= e($fFrom) ?>" onchange="this.form.submit()" title="From date">
  <input type="date" name="to" value="<?= e($fTo) ?>" onchange="this.form.submit()" title="To date">
  <?php if ($filtersActive): ?><a class="btn-secondary" href="<?= BASE_URL ?>/dashboard.php">Reset</a><?php endif; ?>
</form>
<p class="filter-note">Date range applies to bills (due date) and payments (payment date). Stall status filters stalls; payment status filters bills and payments.</p>

<!-- Summary cards -->
<div class="cards-grid">
  <?php foreach ($cards as $c): ?>
  <div class="stat-card"><div class="stat-icon <?= $c[1] ?>"><i class="fa-solid <?= $c[0] ?>"></i></div><div><div class="stat-value"><?= is_int($c[2]) ? number_format($c[2]) : e($c[2]) ?></div><div class="stat-label"><?= e($c[3]) ?></div></div></div>
  <?php endforeach; ?>
</div>

<!-- Charts -->
<div class="charts-grid">
  <div class="chart-card"><h3>Stall Occupancy</h3><canvas id="stallChart"></canvas></div>
  <div class="chart-card"><h3>Payment Status</h3><canvas id="billChart"></canvas></div>
  <div class="chart-card"><h3>Tenants</h3><canvas id="tenantChart"></canvas></div>
  <?php if ($mid === null): ?>
  <div class="chart-card"><h3>Municipality Distribution (stalls)</h3><canvas id="muniChart"></canvas></div>
  <?php endif; ?>
</div>

<!-- Alerts -->
<div class="panel">
  <h3>Alerts</h3>
  <ul class="activity-list">
    <li><?= $overdueAlert > 0 ? '<strong>' . $overdueAlert . '</strong> overdue rental bill(s) — <a href="' . BASE_URL . '/rental-bills.php?status=Overdue">review</a>' : 'No overdue rental bills.' ?></li>
    <?php foreach ($expiring as $x): ?>
      <li>Assignment ending <strong><?= e(date('M d, Y', strtotime($x['end_date']))) ?></strong>: <?= e($x['full_name']) ?> — Stall <?= e($x['stall_number']) ?></li>
    <?php endforeach; ?>
    <?php if (!$expiring): ?><li>No assignments ending in the next 30 days.</li><?php endif; ?>
  </ul>
</div>

<?php if ($overview): ?>
<div class="panel">
  <h3>Municipality Overview (all-time, unfiltered)</h3>
  <table class="data-table">
    <thead><tr><th>Municipality</th><th>Markets</th><th>Stalls</th><th>Occupied</th><th>Tenants</th><th>Revenue</th></tr></thead>
    <tbody>
    <?php foreach ($overview as $o): ?>
      <tr><td><?= e($o['municipality_name']) ?></td><td><?= (int)$o['markets'] ?></td><td><?= (int)$o['stalls'] ?></td><td><?= (int)$o['occupied'] ?></td><td><?= (int)$o['tenants'] ?></td><td>₱<?= number_format($o['revenue'], 2) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<!-- Tables -->
<div class="two-col">
  <div class="panel">
    <h3>Recent Payments</h3>
    <table class="data-table">
      <thead><tr><th>Tenant</th><th>Stall</th><th>Amount</th><th>Date</th></tr></thead>
      <tbody>
      <?php foreach ($recentPayments as $p): ?>
        <tr>
          <td><?= e($p['tenant_name']) ?></td>
          <td><?= e($p['stall_number']) ?></td>
          <td>₱<?= number_format($p['amount'], 2) ?></td>
          <td><?= e(date('M d, Y', strtotime($p['payment_date']))) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recentPayments): ?><tr><td colspan="4" class="empty">No payments yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <div class="panel">
    <h3>Recent Activity <span id="liveStatus" class="live-dot live-on" title="Live: updating automatically"></span></h3>
    <ul class="activity-list" id="activityList" data-last-id="<?= $activityStart ?>">
      <?php foreach ($recentActivity as $a): ?>
        <li><strong><?= e($a['full_name'] ?? 'System') ?></strong> — <?= e($a['action']) ?> on <?= e($a['module']) ?>
          <span class="time"><?= e(date('M d, H:i', strtotime($a['created_at']))) ?></span></li>
      <?php endforeach; ?>
      <?php if (!$recentActivity): ?><li class="empty">No activity yet. New activity will appear here.</li><?php endif; ?>
    </ul>
  </div>
</div>

<script>
const BASE_URL = <?= json_encode(BASE_URL) ?>;
document.addEventListener('DOMContentLoaded', function () {
  startLiveFeed({ type: 'activity', container: document.getElementById('activityList'), max: 8,
    render: function (r) {
      const li = document.createElement('li');
      const strong = document.createElement('strong');
      strong.textContent = r.full_name || 'System';
      li.appendChild(strong);
      li.appendChild(document.createTextNode(' — ' + r.action + ' on ' + r.module + ' '));
      const span = document.createElement('span');
      span.className = 'time';
      span.textContent = 'just now';
      li.appendChild(span);
      return li;
    } });
});
const chartColors = ['#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6','#14b8a6'];

function makePie(id, labels, data) {
  new Chart(document.getElementById(id), {
    type: 'doughnut',
    data: { labels, datasets: [{ data, backgroundColor: chartColors }] },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });
}

makePie('stallChart', <?= json_encode($stallChartLabels) ?>, <?= json_encode($stallChartData) ?>);
makePie('billChart',  <?= json_encode($billChartLabels) ?>,  <?= json_encode($billChartData) ?>);
makePie('tenantChart',<?= json_encode($tenantChartLabels) ?>,<?= json_encode($tenantChartData) ?>);
<?php if ($mid === null): ?>
makePie('muniChart',  <?= json_encode($muniChartLabels) ?>,  <?= json_encode($muniChartData) ?>);
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>