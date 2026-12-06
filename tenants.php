<?php
require_once __DIR__ . '/includes/header.php';

$mid = effective_municipality_id();
$canManage = can('tenants.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    require_permission('tenants.manage');
    verify_csrf();
    // Enforce: users can only create tenants in their own municipality
    $tenantMuni = (int)($_POST['municipality_id'] ?? 0);
    assert_municipality_access($tenantMuni);

    $fullName = trim($_POST['full_name'] ?? '');
    $contact  = trim($_POST['contact_number'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $status   = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

    if ($fullName === '') {
        flash('danger', 'Full name is required.');
    } elseif (!validate_phone($contact)) {
        flash('danger', 'Please enter a valid contact number.');
    } elseif ($email !== '' && !validate_email($email)) {
        flash('danger', 'Please enter a valid email address.');
    } else {
        $idFile = $permitFile = null;
        if (!empty($_FILES['valid_id']['name']))        $idFile     = safe_upload($_FILES['valid_id']);
        if (!empty($_FILES['business_permit']['name'])) $permitFile = safe_upload($_FILES['business_permit']);
        if ((!empty($_FILES['valid_id']['name']) && !$idFile) || (!empty($_FILES['business_permit']['name']) && !$permitFile)) {
            if ($idFile) @unlink(UPLOAD_DIR . $idFile);
            if ($permitFile) @unlink(UPLOAD_DIR . $permitFile);
            flash('danger', 'A file was rejected. Only JPG, PNG or PDF up to 5 MB are allowed.');
            redirect(BASE_URL . '/tenants.php');
        }

        try {
            $stmt = db()->prepare("
                INSERT INTO tenants (municipality_id, full_name, business_name, contact_number, email, address, valid_id, business_permit, status)
                VALUES (?,?,?,?,?,?,?,?,?)
            ");
            $stmt->execute([
                $tenantMuni,
                $fullName, trim($_POST['business_name'] ?? ''),
                $contact, $email !== '' ? $email : null,
                trim($_POST['address'] ?? ''), $idFile, $permitFile,
                $status,
            ]);
            audit_log('create_tenant', 'tenants', db()->lastInsertId(), 'Tenant: ' . $fullName);
            flash('success', 'Tenant registered.');
        } catch (PDOException $e) {
            error_log('Tenant create failed: ' . $e->getMessage());
            flash('danger', 'Could not register tenant. Please check the values.');
        }
    }
    redirect(BASE_URL . '/tenants.php');
}

// Delete tenant: only when nothing refers to them (assignments, bills, payments must stay for accounting)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    require_permission('tenants.manage');
    verify_csrf();
    $tid = (int)($_POST['id'] ?? 0);
    $pdo = db();
    $st = $pdo->prepare("SELECT * FROM tenants WHERE id = ?");
    $st->execute([$tid]);
    $tn = $st->fetch();
    if (!$tn) {
        flash('danger', 'Tenant not found.');
    } else {
        assert_municipality_access((int)$tn['municipality_id']);
        $asg = guard_count($pdo, "SELECT COUNT(*) FROM stall_assignments WHERE tenant_id = ?", [$tid]);
        $bil = guard_count($pdo, "SELECT COUNT(*) FROM rental_bills WHERE tenant_id = ?", [$tid]);
        $pay = guard_count($pdo, "SELECT COUNT(*) FROM payments WHERE tenant_id = ?", [$tid]);
        if ($asg + $bil + $pay > 0) {
            flash('danger', 'Cannot delete ' . $tn['full_name'] . ': it has ' . $asg . ' stall assignment(s), ' . $bil . ' bill(s) and ' . $pay . ' payment(s). Set the tenant to Inactive instead.');
        } else {
            try {
                $pdo->prepare("DELETE FROM tenants WHERE id = ?")->execute([$tid]);
                foreach (['valid_id', 'business_permit'] as $col) {
                    if (!empty($tn[$col])) @unlink(UPLOAD_DIR . basename($tn[$col]));
                }
                audit_log('delete_tenant', 'tenants', $tid, 'Tenant deleted: ' . $tn['full_name']);
                flash('success', 'Tenant deleted.');
            } catch (PDOException $e) {
                error_log('Tenant delete failed: ' . $e->getMessage());
                flash('danger', 'Could not delete the tenant.');
            }
        }
    }
    redirect(BASE_URL . '/tenants.php');
}

$where = [];
$params = [];
if ($mid !== null) { $where[] = 't.municipality_id = ?'; $params[] = $mid; }
$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $where[] = '(t.full_name LIKE ? OR t.business_name LIKE ? OR t.contact_number LIKE ? OR t.email LIKE ?)';
    for ($i = 0; $i < 4; $i++) $params[] = like_param($search);
}
$filterStatus = in_array($_GET['status'] ?? '', ['Active', 'Inactive'], true) ? $_GET['status'] : '';
if ($filterStatus !== '') { $where[] = 't.status = ?'; $params[] = $filterStatus; }

$from = "FROM tenants t JOIN municipalities m ON m.id=t.municipality_id " . ($where ? 'WHERE '.implode(' AND ',$where) : '');
$cnt = db()->prepare("SELECT COUNT(*) $from");
$cnt->execute($params);
$pg = paginate((int)$cnt->fetchColumn(), 15);
$stmt = db()->prepare("SELECT t.*, m.municipality_name $from ORDER BY t.full_name LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$stmt->execute($params);
$tenants = $stmt->fetchAll();

$municipalities = $mid === null ? get_municipalities() : array_filter(get_municipalities(), fn($m) => $m['id']==$mid);
?>

<h1 class="page-title">Tenant Management</h1>
<div class="toolbar">
  <form method="GET" class="filter-form">
    <input type="text" name="q" placeholder="Search name, business, contact, email" class="search-input" value="<?= e($search) ?>">
    <select name="status"><option value="">All Statuses</option>
      <?php foreach (['Active', 'Inactive'] as $ts): ?><option <?= $filterStatus === $ts ? 'selected' : '' ?>><?= $ts ?></option><?php endforeach; ?>
    </select>
    <button class="btn-secondary">Search</button>
  </form>
  <?php if ($canManage): ?><button class="btn-primary" data-modal-open="addModal">+ Register Tenant</button><?php endif; ?>
</div>

<table class="data-table">
  <thead><tr><th>Name</th><th>Business</th><th>Contact</th><th>Municipality</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($tenants as $t): ?>
    <tr>
      <td><?= e($t['full_name']) ?></td>
      <td><?= e($t['business_name']) ?></td>
      <td><?= e($t['contact_number']) ?><br><small><?= e($t['email']) ?></small></td>
      <td><?= e($t['municipality_name']) ?></td>
      <td><span class="badge badge-<?= strtolower($t['status'])==='active'?'success':'secondary' ?>"><?= e(ucfirst(strtolower($t['status']))) ?></span></td>
      <td>
        <a class="btn-sm" href="<?= BASE_URL ?>/tenant-view.php?id=<?= (int)$t['id'] ?>">View</a>
        <?php if ($canManage): ?><a class="btn-sm" href="<?= BASE_URL ?>/tenant-edit.php?id=<?= (int)$t['id'] ?>">Edit</a><?= delete_form('tenants.php', (int)$t['id'], 'Delete tenant ' . $t['full_name'] . '? This cannot be undone.') ?><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$tenants): ?><tr><td colspan="6" class="empty">No tenants.</td></tr><?php endif; ?>
  </tbody>
</table>
<?= pagination_links($pg) ?>

<div class="modal" id="addModal">
  <div class="modal-content">
    <h2>Register Tenant</h2>
    <form method="POST" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label>Municipality <select name="municipality_id" required>
        <?php foreach ($municipalities as $m): ?>
          <option value="<?= $m['id'] ?>" <?= ($mid !== null && $mid === (int)$m['id'])?'selected':'' ?>><?= e($m['municipality_name']) ?></option>
        <?php endforeach; ?>
      </select></label>
      <label>Full Name <input name="full_name" required></label>
      <label>Business Name <input name="business_name"></label>
      <label>Contact Number <input name="contact_number" required></label>
      <label>Email <input type="email" name="email"></label>
      <label>Address <textarea name="address"></textarea></label>
      <label>Valid ID <input type="file" name="valid_id" accept=".jpg,.jpeg,.png,.pdf"></label>
      <label>Business Permit <input type="file" name="business_permit" accept=".jpg,.jpeg,.png,.pdf"></label>
      <label>Status <select name="status"><option value="Active">Active</option><option value="Inactive">Inactive</option></select></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>