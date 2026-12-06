<?php
require_once __DIR__ . '/includes/header.php';

$mid = effective_municipality_id();
const STALL_STATUSES = ['Available','Occupied','Reserved','Maintenance','Inactive'];
$canManage = can('stalls.manage');
if ($_SERVER['REQUEST_METHOD'] === 'POST') require_permission('stalls.manage');

// Delete stall: only when it has never been used (no assignment, bill or payment)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    verify_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $pdo = db();
    $st = $pdo->prepare("SELECT s.stall_number, mk.municipality_id FROM stalls s JOIN markets mk ON mk.id = s.market_id WHERE s.id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        flash('danger', 'Stall not found.');
    } else {
        assert_municipality_access((int)$row['municipality_id']);
        $asg = guard_count($pdo, "SELECT COUNT(*) FROM stall_assignments WHERE stall_id = ?", [$id]);
        $bil = guard_count($pdo, "SELECT COUNT(*) FROM rental_bills WHERE stall_id = ?", [$id]);
        $pay = guard_count($pdo, "SELECT COUNT(*) FROM payments WHERE stall_id = ?", [$id]);
        if ($asg + $bil + $pay > 0) {
            flash('danger', 'Cannot delete stall ' . $row['stall_number'] . ': it has ' . $asg . ' assignment(s), ' . $bil . ' bill(s) and ' . $pay . ' payment(s). Archive it instead.');
        } else {
            try {
                $pdo->prepare("DELETE FROM stalls WHERE id = ?")->execute([$id]);
                audit_log('delete_stall', 'stalls', $id, 'Deleted stall ' . $row['stall_number']);
                flash('success', 'Stall deleted.');
            } catch (PDOException $e) {
                error_log('Stall delete failed: ' . $e->getMessage());
                flash('danger', 'Could not delete the stall.');
            }
        }
    }
    redirect(BASE_URL . '/stalls.php');
}

// Handle create
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    verify_csrf();
    $marketId = (int)($_POST['market_id'] ?? 0);
    $sectionId = ctype_digit((string)($_POST['section_id'] ?? '')) ? (int)$_POST['section_id'] : null;
    $newStatus = in_array($_POST['status'] ?? '', STALL_STATUSES, true) ? $_POST['status'] : 'Available';
    // Verify market belongs to allowed municipality
    $stmt = db()->prepare("SELECT municipality_id FROM markets WHERE id=?");
    $stmt->execute([$marketId]);
    $mk = $stmt->fetch();
    if (!$mk) { flash('danger', 'Invalid market.'); }
    else {
        assert_municipality_access((int)$mk['municipality_id']);
        if ($sectionId !== null) {
            $chk = db()->prepare("SELECT id FROM sections WHERE id=? AND market_id=?");
            $chk->execute([$sectionId, $marketId]);
            if (!$chk->fetch()) { flash('danger', 'Selected section does not belong to that market.'); redirect(BASE_URL . '/stalls.php'); }
        }
        try {
            $stmt = db()->prepare("
                INSERT INTO stalls (market_id, section_id, stall_number, stall_type, size, rental_rate, status, description)
                VALUES (?,?,?,?,?,?,?,?)
            ");
            $stmt->execute([
                $marketId,
                $sectionId,
                trim($_POST['stall_number'] ?? ''),
                trim($_POST['stall_type'] ?? ''),
                trim($_POST['size'] ?? ''),
                (float)($_POST['rental_rate'] ?? 0),
                $newStatus,
                trim($_POST['description'] ?? ''),
            ]);
            audit_log('create_stall', 'stalls', db()->lastInsertId(), 'Stall created: ' . trim($_POST['stall_number'] ?? ''));
            flash('success', 'Stall created successfully.');
        } catch (PDOException $e) {
            flash('danger', 'Duplicate stall number or invalid data.');
        }
    }
    redirect(BASE_URL . '/stalls.php');
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update') {
    verify_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $stmt = db()->prepare("SELECT m.municipality_id FROM stalls s JOIN markets m ON m.id=s.market_id WHERE s.id=?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) { flash('danger', 'Stall not found.'); redirect(BASE_URL . '/stalls.php'); }
    assert_municipality_access((int)$row['municipality_id']);

    $newStatus = in_array($_POST['status'] ?? '', STALL_STATUSES, true) ? $_POST['status'] : 'Available';
    $act = db()->prepare("SELECT COUNT(*) FROM stall_assignments WHERE stall_id=? AND status='Active'");
    $act->execute([$id]);
    $hasActive = (int)$act->fetchColumn() > 0;
    if ($hasActive && $newStatus !== 'Occupied') {
        flash('danger', 'This stall has an active tenant. End the assignment first before changing its status.');
        redirect(BASE_URL . '/stalls.php');
    }
    if (!$hasActive && $newStatus === 'Occupied') {
        flash('danger', 'A stall becomes Occupied only through a tenant assignment.');
        redirect(BASE_URL . '/stalls.php');
    }
    try {
        $stmt = db()->prepare("UPDATE stalls SET stall_number=?, stall_type=?, size=?, rental_rate=?, status=?, description=? WHERE id=?");
        $stmt->execute([
            trim($_POST['stall_number'] ?? ''), trim($_POST['stall_type'] ?? ''), trim($_POST['size'] ?? ''),
            (float)($_POST['rental_rate'] ?? 0), $newStatus, trim($_POST['description'] ?? ''), $id
        ]);
        audit_log('update_stall', 'stalls', $id, 'Stall updated');
        flash('success', 'Stall updated.');
    } catch (PDOException $e) {
        flash('danger', 'Duplicate stall number or invalid data.');
    }
    redirect(BASE_URL . '/stalls.php');
}

// Archive / restore (archived = status Inactive)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['archive', 'restore'], true)) {
    verify_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $stmt = db()->prepare("SELECT m.municipality_id, s.stall_number FROM stalls s JOIN markets m ON m.id=s.market_id WHERE s.id=?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) { flash('danger', 'Stall not found.'); redirect(BASE_URL . '/stalls.php'); }
    assert_municipality_access((int)$row['municipality_id']);

    if ($_POST['action'] === 'archive') {
        $act = db()->prepare("SELECT COUNT(*) FROM stall_assignments WHERE stall_id=? AND status='Active'");
        $act->execute([$id]);
        if ((int)$act->fetchColumn() > 0) {
            flash('danger', 'Cannot archive a stall that has an active tenant. End the assignment first.');
        } else {
            db()->prepare("UPDATE stalls SET status='Inactive' WHERE id=?")->execute([$id]);
            audit_log('archive_stall', 'stalls', $id, 'Archived stall ' . $row['stall_number']);
            flash('success', 'Stall archived.');
        }
    } else {
        db()->prepare("UPDATE stalls SET status='Available' WHERE id=? AND status='Inactive'")->execute([$id]);
        audit_log('restore_stall', 'stalls', $id, 'Restored stall ' . $row['stall_number']);
        flash('success', 'Stall restored.');
    }
    redirect(BASE_URL . '/stalls.php');
}

// Filters
$filterStatus = in_array($_GET['status'] ?? '', STALL_STATUSES, true) ? $_GET['status'] : '';
$filterMarket = isset($_GET['market_id']) && ctype_digit($_GET['market_id']) ? (int)$_GET['market_id'] : null;
$search = trim($_GET['q'] ?? '');

$where = [];
$params = [];
if ($mid !== null) { $where[] = 'm.municipality_id = ?'; $params[] = $mid; }
if ($filterStatus !== '') { $where[] = 's.status = ?'; $params[] = $filterStatus; }
if ($filterMarket) { $where[] = 's.market_id = ?'; $params[] = $filterMarket; }
if ($search !== '') {
    $where[] = '(s.stall_number LIKE ? OR s.stall_type LIKE ? OR mk.market_name LIKE ? OR sec.section_name LIKE ?)';
    for ($i = 0; $i < 4; $i++) $params[] = like_param($search);
}

$from = "FROM stalls s
        JOIN markets mk ON mk.id = s.market_id
        JOIN municipalities m ON m.id = mk.municipality_id
        LEFT JOIN sections sec ON sec.id = s.section_id
        " . ($where ? 'WHERE ' . implode(' AND ', $where) : '');
$cnt = db()->prepare("SELECT COUNT(*) $from");
$cnt->execute($params);
$pg = paginate((int)$cnt->fetchColumn(), 15);
$stmt = db()->prepare("SELECT s.*, mk.market_name, m.municipality_name, sec.section_name $from
        ORDER BY mk.market_name, s.stall_number LIMIT {$pg['per']} OFFSET {$pg['offset']}");
$stmt->execute($params);
$stalls = $stmt->fetchAll();

// Markets for dropdown
$mkWhere = $mid !== null ? "WHERE municipality_id = ?" : "";
$mkStmt = db()->prepare("SELECT id, market_name FROM markets $mkWhere ORDER BY market_name");
$mkStmt->execute($mid !== null ? [$mid] : []);
$markets = $mkStmt->fetchAll();

// Sections
$secStmt = db()->prepare("
    SELECT sec.id, sec.market_id, sec.section_name, mk.market_name
    FROM sections sec JOIN markets mk ON mk.id = sec.market_id
    " . ($mid !== null ? "WHERE mk.municipality_id = ?" : "") . "
    ORDER BY mk.market_name, sec.section_name
");
$secStmt->execute($mid !== null ? [$mid] : []);
$sections = $secStmt->fetchAll();
?>

<h1 class="page-title">Stall Management</h1>
<div class="toolbar">
  <form method="GET" class="filter-form">
    <input type="text" name="q" placeholder="Search stall, type, market, section" class="search-input" value="<?= e($search) ?>">
    <select name="status">
      <option value="">All Statuses</option>
      <?php foreach (STALL_STATUSES as $s): ?>
        <option value="<?= $s ?>" <?= $filterStatus===$s?'selected':'' ?>><?= $s ?></option>
      <?php endforeach; ?>
    </select>
    <select name="market_id">
      <option value="">All Markets</option>
      <?php foreach ($markets as $m): ?>
        <option value="<?= $m['id'] ?>" <?= $filterMarket==$m['id']?'selected':'' ?>><?= e($m['market_name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn-secondary">Filter</button>
  </form>
  <?php if ($canManage): ?><button class="btn-primary" data-modal-open="createModal">+ Add Stall</button><?php endif; ?>
</div>

<table class="data-table">
  <thead><tr><th>Stall #</th><th>Market</th><th>Section</th><th>Type</th><th>Size</th><th>Rate</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($stalls as $s): ?>
    <tr>
      <td><strong><?= e($s['stall_number']) ?></strong></td>
      <td><?= e($s['market_name']) ?><br><small><?= e($s['municipality_name']) ?></small></td>
      <td><?= e($s['section_name'] ?? '—') ?></td>
      <td><?= e($s['stall_type']) ?></td>
      <td><?= e($s['size']) ?></td>
      <td>₱<?= number_format($s['rental_rate'], 2) ?></td>
      <td><span class="badge badge-<?= strtolower($s['status']) ?>"><?= e($s['status']) ?></span></td>
      <td>
        <a class="btn-sm" href="<?= BASE_URL ?>/stall-view.php?id=<?= (int)$s['id'] ?>">View</a>
        <?php if ($canManage): ?>
        <button class="btn-sm" onclick='openEdit(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Edit</button>
        <form method="POST" style="display:inline" onsubmit="return confirm('<?= $s['status'] === 'Inactive' ? 'Restore' : 'Archive' ?> this stall?')">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <input type="hidden" name="action" value="<?= $s['status'] === 'Inactive' ? 'restore' : 'archive' ?>">
          <button class="btn-sm"><?= $s['status'] === 'Inactive' ? 'Restore' : 'Archive' ?></button>
        </form>
        <?= delete_form('stalls.php', (int)$s['id'], 'Delete stall ' . $s['stall_number'] . '? This cannot be undone.') ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$stalls): ?><tr><td colspan="8" class="empty">No stalls found.</td></tr><?php endif; ?>
  </tbody>
</table>
<?= pagination_links($pg) ?>

<!-- Create Modal -->
<div class="modal" id="createModal">
  <div class="modal-content">
    <h2>Add Stall</h2>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label>Market <select name="market_id" required>
        <?php foreach ($markets as $m): ?><option value="<?= $m['id'] ?>"><?= e($m['market_name']) ?></option><?php endforeach; ?>
      </select></label>
      <label>Section <select name="section_id"><option value="">— None —</option>
        <?php foreach ($sections as $sec): ?><option value="<?= $sec['id'] ?>"><?= e($sec['section_name']) ?> (<?= e($sec['market_name']) ?>)</option><?php endforeach; ?>
      </select></label>
      <label>Stall Number <input name="stall_number" required></label>
      <label>Stall Type <input name="stall_type" required></label>
      <label>Size <input name="size" placeholder="e.g. 2x2 m"></label>
      <label>Rental Rate <input type="number" step="0.01" name="rental_rate" required></label>
      <label>Status <select name="status">
        <?php foreach (STALL_STATUSES as $s): ?><option><?= $s ?></option><?php endforeach; ?>
      </select></label>
      <label>Description <textarea name="description"></textarea></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal" id="editModal">
  <div class="modal-content">
    <h2>Edit Stall</h2>
    <form method="POST" id="editForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" id="e_id">
      <label>Stall Number <input name="stall_number" id="e_stall_number" required></label>
      <label>Stall Type <input name="stall_type" id="e_stall_type" required></label>
      <label>Size <input name="size" id="e_size"></label>
      <label>Rental Rate <input type="number" step="0.01" name="rental_rate" id="e_rental_rate" required></label>
      <label>Status <select name="status" id="e_status">
        <?php foreach (STALL_STATUSES as $s): ?><option><?= $s ?></option><?php endforeach; ?>
      </select></label>
      <label>Description <textarea name="description" id="e_description"></textarea></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Update</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEdit(s) {
  document.getElementById('e_id').value = s.id;
  document.getElementById('e_stall_number').value = s.stall_number;
  document.getElementById('e_stall_type').value = s.stall_type;
  document.getElementById('e_size').value = s.size;
  document.getElementById('e_rental_rate').value = s.rental_rate;
  document.getElementById('e_status').value = s.status;
  document.getElementById('e_description').value = s.description || '';
  document.getElementById('editModal').classList.add('show');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>