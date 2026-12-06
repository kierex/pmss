<?php
require_once __DIR__ . '/includes/header.php';

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) > 80) $q = mb_substr($q, 0, 80);
$mid = effective_municipality_id();      // null = every municipality (Super Admin only)
$like = like_param($q);
$LIMIT = 8;
$groups = [];

if (mb_strlen($q) >= 2) {
    $pdo = db();
    $run = function (string $sql, array $params) use ($pdo) {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    };
    $scopeT = $mid !== null ? ' AND t.municipality_id = ?' : '';
    $scopeM = $mid !== null ? ' AND mk.municipality_id = ?' : '';
    $sp = $mid !== null ? [$mid] : [];

    // Tenants
    $groups['Tenants'] = [
        'all' => BASE_URL . '/tenants.php?q=' . urlencode($q),
        'rows' => $run("SELECT t.id, t.full_name, t.business_name, t.contact_number, t.email, t.status, m.municipality_name
                        FROM tenants t JOIN municipalities m ON m.id = t.municipality_id
                        WHERE (t.full_name LIKE ? OR t.business_name LIKE ? OR t.contact_number LIKE ? OR t.email LIKE ?)$scopeT
                        ORDER BY t.full_name LIMIT $LIMIT", array_merge([$like, $like, $like, $like], $sp)),
        'cols' => ['Name', 'Business', 'Contact', 'Municipality', 'Status'],
        'cell' => fn($r) => [e($r['full_name']), e($r['business_name']), e($r['contact_number']), e($r['municipality_name']), e($r['status'])],
        'link' => fn($r) => BASE_URL . '/tenant-view.php?id=' . (int)$r['id'],
    ];

    // Stalls
    $groups['Stalls'] = [
        'all' => BASE_URL . '/stalls.php?q=' . urlencode($q),
        'rows' => $run("SELECT s.id, s.stall_number, s.stall_type, s.status, s.rental_rate, mk.market_name, m.municipality_name
                        FROM stalls s JOIN markets mk ON mk.id = s.market_id JOIN municipalities m ON m.id = mk.municipality_id
                        WHERE (s.stall_number LIKE ? OR s.stall_type LIKE ? OR mk.market_name LIKE ? OR s.description LIKE ?)$scopeM
                        ORDER BY mk.market_name, s.stall_number LIMIT $LIMIT", array_merge([$like, $like, $like, $like], $sp)),
        'cols' => ['Stall', 'Type', 'Market', 'Rate', 'Status'],
        'cell' => fn($r) => [e($r['stall_number']), e($r['stall_type']), e($r['market_name'] . ' — ' . $r['municipality_name']), '₱' . number_format((float)$r['rental_rate'], 2), e($r['status'])],
        'link' => fn($r) => BASE_URL . '/stall-view.php?id=' . (int)$r['id'],
    ];

    // Rental bills (match tenant, stall, or "#123" / "123" bill number)
    $billNo = ctype_digit(ltrim($q, '#')) ? (int)ltrim($q, '#') : 0;
    $groups['Rental Bills'] = [
        'all' => BASE_URL . '/rental-bills.php?q=' . urlencode($q),
        'rows' => $run("SELECT rb.id, rb.billing_month, rb.billing_year, rb.amount, rb.due_date, rb.status, t.full_name, s.stall_number
                        FROM rental_bills rb JOIN tenants t ON t.id = rb.tenant_id JOIN stalls s ON s.id = rb.stall_id
                        JOIN markets mk ON mk.id = s.market_id
                        WHERE (t.full_name LIKE ? OR s.stall_number LIKE ? OR rb.id = ?)$scopeM
                        ORDER BY rb.due_date DESC LIMIT $LIMIT", array_merge([$like, $like, $billNo], $sp)),
        'cols' => ['Bill #', 'Tenant', 'Stall', 'Period', 'Amount', 'Status'],
        'cell' => fn($r) => ['#' . (int)$r['id'], e($r['full_name']), e($r['stall_number']),
                             date('M', mktime(0, 0, 0, (int)$r['billing_month'], 1)) . ' ' . (int)$r['billing_year'],
                             '₱' . number_format((float)$r['amount'], 2), e($r['status'])],
        'link' => fn($r) => BASE_URL . '/rental-bills.php?q=' . urlencode((string)$r['full_name']),
    ];

    // Payments (tenant, stall, reference number)
    $groups['Payments'] = [
        'all' => BASE_URL . '/payments.php?q=' . urlencode($q),
        'rows' => $run("SELECT p.id, p.amount, p.payment_date, p.payment_method, p.reference_number, t.full_name, s.stall_number
                        FROM payments p JOIN tenants t ON t.id = p.tenant_id JOIN stalls s ON s.id = p.stall_id
                        JOIN markets mk ON mk.id = s.market_id
                        WHERE (t.full_name LIKE ? OR s.stall_number LIKE ? OR p.reference_number LIKE ?)$scopeM
                        ORDER BY p.payment_date DESC, p.id DESC LIMIT $LIMIT", array_merge([$like, $like, $like], $sp)),
        'cols' => ['Date', 'Tenant', 'Stall', 'Amount', 'Method', 'Reference'],
        'cell' => fn($r) => [e(date('M d, Y', strtotime($r['payment_date']))), e($r['full_name']), e($r['stall_number']),
                             '₱' . number_format((float)$r['amount'], 2), e($r['payment_method']), e($r['reference_number'])],
        'link' => fn($r) => BASE_URL . '/payments.php?q=' . urlencode((string)($r['reference_number'] ?: $r['full_name'])),
    ];

    // Markets (managers only)
    if (can('markets.manage')) {
        $groups['Markets'] = [
            'all' => BASE_URL . '/admin/markets.php',
            'rows' => $run("SELECT mk.id, mk.market_name, mk.address, mk.status, m.municipality_name
                            FROM markets mk JOIN municipalities m ON m.id = mk.municipality_id
                            WHERE (mk.market_name LIKE ? OR mk.address LIKE ?)$scopeM
                            ORDER BY mk.market_name LIMIT $LIMIT", array_merge([$like, $like], $sp)),
            'cols' => ['Market', 'Address', 'Municipality', 'Status'],
            'cell' => fn($r) => [e($r['market_name']), e($r['address']), e($r['municipality_name']), e($r['status'])],
            'link' => fn($r) => BASE_URL . '/admin/markets.php',
        ];
    }

    // Administrators (Super Admin only)
    if (is_super_admin()) {
        $groups['Administrators'] = [
            'all' => BASE_URL . '/admin/users.php',
            'rows' => $run("SELECT u.id, u.full_name, u.username, u.email, u.status, r.role_name
                            FROM users u JOIN roles r ON r.id = u.role_id
                            WHERE (u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)
                            ORDER BY u.full_name LIMIT $LIMIT", [$like, $like, $like]),
            'cols' => ['Name', 'Username', 'Email', 'Role', 'Status'],
            'cell' => fn($r) => [e($r['full_name']), e($r['username']), e($r['email']), e($r['role_name']), e($r['status'])],
            'link' => fn($r) => BASE_URL . '/admin/users.php',
        ];
    }
}
$totalHits = 0;
foreach ($groups as $g) $totalHits += count($g['rows']);
?>
<h1 class="page-title">Search</h1>
<form method="GET" class="filter-form" style="margin-bottom:1rem">
  <input type="search" name="q" class="search-input" style="min-width:300px" placeholder="Tenant, stall, bill #, reference no., market…" value="<?= e($q) ?>" minlength="2" maxlength="80" autofocus>
  <?php if (is_super_admin() && $mid !== null): ?><input type="hidden" name="municipality_id" value="<?= (int)$mid ?>"><?php endif; ?>
  <button class="btn-primary">Search</button>
</form>

<?php if ($q === ''): ?>
  <p class="page-sub">Type at least 2 characters to search tenants, stalls, bills, payments<?= can('markets.manage') ? ', markets' : '' ?><?= is_super_admin() ? ' and administrators' : '' ?>.
    Results are limited to <?= $mid === null ? 'all municipalities' : 'your municipality' ?>.</p>
<?php elseif (mb_strlen($q) < 2): ?>
  <div class="alert alert-info">Please enter at least 2 characters.</div>
<?php else: ?>
  <p class="page-sub"><?= (int)$totalHits ?> result(s) for “<?= e($q) ?>”.</p>
  <?php if ($totalHits === 0): ?><div class="panel"><p class="empty">Nothing matched. Try a shorter word, a stall number, or a tenant’s surname.</p></div><?php endif; ?>
  <?php foreach ($groups as $title => $g): if (!$g['rows']) continue; ?>
    <div class="panel search-group">
      <h3><span><?= e($title) ?> (<?= count($g['rows']) ?><?= count($g['rows']) >= $LIMIT ? '+' : '' ?>)</span>
        <a href="<?= e($g['all']) ?>">View all &rarr;</a></h3>
      <table class="data-table">
        <thead><tr><?php foreach ($g['cols'] as $c): ?><th><?= e($c) ?></th><?php endforeach; ?><th></th></tr></thead>
        <tbody>
        <?php foreach ($g['rows'] as $r): ?>
          <tr>
            <?php foreach ($g['cell']($r) as $cell): ?><td><?= $cell ?></td><?php endforeach; ?>
            <td><a class="btn-sm" href="<?= e($g['link']($r)) ?>">Open</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
