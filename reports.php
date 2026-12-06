<?php
require_once __DIR__ . '/includes/header.php';
require_permission('reports.view');

$mid = effective_municipality_id();
$validDate = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;
$from = $validDate($_GET['from'] ?? null) ? $_GET['from'] : date('Y-m-01');
$to   = $validDate($_GET['to'] ?? null)   ? $_GET['to']   : date('Y-m-d');

$where = [];
$params = [];
if ($mid !== null) { $where[] = 'mk.municipality_id = ?'; $params[] = $mid; }

$reportTitles = [
  'occupancy' => 'Stall Occupancy Report',
  'tenants'   => 'Tenant Report',
  'bills'     => 'Rental Bills Report',
  'payments'  => 'Payments Report',
  'overdue'   => 'Overdue Accounts',
  'revenue'   => 'Revenue Report',
];

$type = $_GET['type'] ?? 'occupancy';
if (!isset($reportTitles[$type])) $type = 'occupancy';

$rows = [];

if ($type === 'occupancy') {
    $sql = "SELECT s.stall_number, s.stall_type, s.status, s.rental_rate, mk.market_name, m.municipality_name
            FROM stalls s JOIN markets mk ON mk.id=s.market_id JOIN municipalities m ON m.id=mk.municipality_id
            " . ($where ? 'WHERE '.implode(' AND ',$where) : '') . " ORDER BY s.stall_number";
    $stmt = db()->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
} elseif ($type === 'tenants') {
    $sql = "SELECT t.full_name, t.business_name, t.contact_number, t.status, m.municipality_name
            FROM tenants t JOIN municipalities m ON m.id=t.municipality_id
            " . ($mid !== null ? 'WHERE t.municipality_id = ?' : '') . " ORDER BY t.full_name";
    $stmt = db()->prepare($sql); $stmt->execute($mid !== null ? [$mid] : []); $rows = $stmt->fetchAll();
} elseif ($type === 'bills') {
    $sql = "SELECT rb.id, t.full_name, s.stall_number, rb.billing_month, rb.billing_year, rb.amount, rb.due_date, rb.status
            FROM rental_bills rb JOIN tenants t ON t.id=rb.tenant_id JOIN stalls s ON s.id=rb.stall_id
            JOIN markets mk ON mk.id=s.market_id
            " . ($where ? 'WHERE '.implode(' AND ',$where) : '') . " ORDER BY rb.due_date DESC";
    $stmt = db()->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
} elseif ($type === 'payments') {
    $sql = "SELECT p.id, t.full_name, s.stall_number, p.amount, p.payment_date, p.payment_method, p.reference_number
            FROM payments p JOIN tenants t ON t.id=p.tenant_id JOIN stalls s ON s.id=p.stall_id
            JOIN markets mk ON mk.id=s.market_id
            WHERE p.payment_date BETWEEN ? AND ? " . ($where ? ' AND ' . implode(' AND ', $where) : '') . "
            ORDER BY p.payment_date DESC";
    $stmt = db()->prepare($sql); $stmt->execute(array_merge([$from, $to], $params)); $rows = $stmt->fetchAll();
} elseif ($type === 'overdue') {
    $sql = "SELECT rb.id, t.full_name, s.stall_number, rb.amount, rb.due_date, rb.status
            FROM rental_bills rb JOIN tenants t ON t.id=rb.tenant_id JOIN stalls s ON s.id=rb.stall_id
            JOIN markets mk ON mk.id=s.market_id
            WHERE rb.status='Overdue' " . ($mid !== null ? ' AND mk.municipality_id=?' : '') . "
            ORDER BY rb.due_date";
    $stmt = db()->prepare($sql); $stmt->execute($mid !== null ? [$mid] : []); $rows = $stmt->fetchAll();
} elseif ($type === 'revenue') {
    $sql = "SELECT m.municipality_name, COALESCE(SUM(p.amount),0) total
            FROM municipalities m
            LEFT JOIN markets mk ON mk.municipality_id = m.id
            LEFT JOIN stalls s ON s.market_id = mk.id
            LEFT JOIN payments p ON p.stall_id = s.id
            " . ($mid !== null ? 'WHERE m.id = ?' : '') . "
            GROUP BY m.id, m.municipality_name ORDER BY m.id";
    $stmt = db()->prepare($sql); $stmt->execute($mid !== null ? [$mid] : []); $rows = $stmt->fetchAll();
}

// ── Presentation layer: readable headings + formatted values (shared by screen, print and PDF) ──
$labels = [
    'stall_number' => 'Stall No.', 'stall_type' => 'Type', 'status' => 'Status', 'rental_rate' => 'Rate (PHP)',
    'market_name' => 'Market', 'municipality_name' => 'Municipality', 'full_name' => 'Tenant',
    'business_name' => 'Business', 'contact_number' => 'Contact', 'id' => 'Ref #',
    'billing_month' => 'Month', 'billing_year' => 'Year', 'amount' => 'Amount (PHP)', 'due_date' => 'Due Date',
    'payment_date' => 'Date Paid', 'payment_method' => 'Method', 'reference_number' => 'Reference No.',
    'total' => 'Total Revenue (PHP)',
];
$moneyCols = ['amount', 'rental_rate', 'total'];
$dateCols  = ['due_date', 'payment_date'];
$columns   = $rows ? array_keys($rows[0]) : [];
$headings  = array_map(fn($c) => $labels[$c] ?? ucwords(str_replace('_', ' ', $c)), $columns);
$aligns    = array_map(fn($c) => in_array($c, $moneyCols, true) ? 'R' : 'L', $columns);
$display   = [];
foreach ($rows as $r) {
    $line = [];
    foreach ($columns as $c) {
        $v = $r[$c];
        if (in_array($c, $moneyCols, true)) $v = number_format((float)$v, 2);
        elseif (in_array($c, $dateCols, true) && $v) $v = date('M d, Y', strtotime($v));
        elseif ($c === 'billing_month') $v = date('F', mktime(0, 0, 0, (int)$v, 1));
        elseif ($c === 'id') $v = '#' . $v;
        $line[] = (string)($v ?? '');
    }
    $display[] = $line;
}
// Totals row for money reports
$totalsRow = null;
foreach (['amount', 'total'] as $moneyCol) {
    $ci = array_search($moneyCol, $columns, true);
    if ($ci !== false && $rows) {
        $totalsRow = array_fill(0, count($columns), '');
        $totalsRow[0] = 'TOTAL';
        $totalsRow[$ci] = number_format(array_sum(array_map(fn($r) => (float)$r[$moneyCol], $rows)), 2);
        break;
    }
}
$periodNote = $type === 'payments' ? "Payment dates: $from to $to" : null;

// CSV export (raw values)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    while (ob_get_level() > 0) ob_end_clean();   // drop the page header HTML
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="report_' . $type . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows accents / peso correctly
    if ($rows) fputcsv($out, array_keys($rows[0]));
    foreach ($rows as $r) fputcsv($out, $r);
    fclose($out);
    audit_log('export_report', 'reports', null, "Exported $type CSV");
    exit;
}

// PDF export (dedicated layout)
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    require_once __DIR__ . '/includes/pdf.php';
    while (ob_get_level() > 0) ob_end_clean();
    $scope = 'All municipalities';
    if ($mid !== null) {
        $sc = db()->prepare('SELECT municipality_name FROM municipalities WHERE id=?');
        $sc->execute([$mid]);
        $scope = (string)($sc->fetchColumn() ?: 'Municipality');
    }
    $meta = ['Scope: ' . $scope . ($periodNote ? '   |   ' . $periodNote : '')
             . '   |   Prepared by: ' . ($_SESSION['full_name'] ?? 'User')
             . '   |   Records: ' . count($rows)];
    $pdf = new SimplePdf(app_name(), $reportTitles[$type], $meta, count($columns) > 5);
    $pdf->table($headings, $display, $aligns, $totalsRow);
    $bin = $pdf->output();
    audit_log('export_report', 'reports', null, "Exported $type PDF");
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="report_' . $type . '_' . date('Ymd') . '.pdf"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: private, no-store');
    echo $bin;
    exit;
}

audit_log('generate_report', 'reports', null, "Viewed $type report ($from to $to)");
$qs = fn(string $extra = '') => '?type=' . urlencode($type) . '&from=' . urlencode($from) . '&to=' . urlencode($to)
      . ($mid !== null && is_super_admin() ? '&municipality_id=' . (int)$mid : '') . $extra;
?>

<h1 class="page-title">Reports</h1>
<div class="toolbar no-print">
  <form method="GET" class="filter-form">
    <select name="type" onchange="this.form.submit()">
      <?php foreach ($reportTitles as $k=>$v): ?><option value="<?= $k ?>" <?= $type===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?>
    </select>
    <input type="date" name="from" value="<?= e($from) ?>">
    <input type="date" name="to" value="<?= e($to) ?>">
    <?php if (is_super_admin() && $mid !== null): ?><input type="hidden" name="municipality_id" value="<?= (int)$mid ?>"><?php endif; ?>
    <button class="btn-secondary">Generate</button>
  </form>
  <div>
    <a class="btn-primary" href="<?= e($qs('&export=pdf')) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i> Download PDF</a>
    <a class="btn-secondary" href="<?= e($qs('&export=csv')) ?>"><i class="fa-solid fa-file-csv"></i> Export CSV</a>
    <button type="button" class="btn-secondary" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
  </div>
</div>

<div class="panel">
  <h3><?= e($reportTitles[$type]) ?></h3>
  <?php if ($periodNote): ?><p class="page-sub" style="margin-bottom:.6rem"><?= e($periodNote) ?></p><?php endif; ?>
  <table class="data-table">
    <thead><tr>
      <?php foreach ($headings as $i => $hd): ?><th<?= $aligns[$i] === 'R' ? ' style="text-align:right"' : '' ?>><?= e($hd) ?></th><?php endforeach; ?>
    </tr></thead>
    <tbody>
      <?php foreach ($display as $line): ?>
        <tr><?php foreach ($line as $i => $v): ?><td<?= $aligns[$i] === 'R' ? ' style="text-align:right"' : '' ?>><?= e($v) ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
      <?php if ($totalsRow): ?>
        <tr style="font-weight:700;background:#eef3f9"><?php foreach ($totalsRow as $i => $v): ?><td<?= $aligns[$i] === 'R' ? ' style="text-align:right"' : '' ?>><?= e($v) ?></td><?php endforeach; ?></tr>
      <?php endif; ?>
      <?php if (!$rows): ?><tr><td class="empty">No data.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
