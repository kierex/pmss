<?php
require_once __DIR__ . '/../includes/header.php';
require_permission('markets.manage');   // Super Admin + municipality administrators (staff cannot)
$isSuperUser = is_super_admin();
$ownMuni = $isSuperUser ? null : (int)$_SESSION['municipality_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_market') {
            // Municipality admins can only add markets to their own municipality (never trust the form value)
            $muniId = $isSuperUser ? (int)($_POST['municipality_id'] ?? 0) : $ownMuni;
            assert_municipality_access($muniId);
            $name   = trim($_POST['market_name'] ?? '');
            if ($muniId <= 0 || $name === '') throw new RuntimeException('Municipality and market name are required.');
            $stmt = db()->prepare("INSERT INTO markets (municipality_id, market_name, address, status) VALUES (?,?,?, 'active')");
            $stmt->execute([$muniId, $name, trim($_POST['address'] ?? '')]);
            audit_log('create_market', 'markets', db()->lastInsertId(), "Market: $name");
            flash('success', 'Market added.');
        } elseif ($action === 'delete_market') {
            $marketId = (int)($_POST['id'] ?? 0);
            $own = db()->prepare("SELECT market_name, municipality_id FROM markets WHERE id = ?");
            $own->execute([$marketId]);
            $mkRow = $own->fetch();
            if (!$mkRow) throw new RuntimeException('Market not found.');
            assert_municipality_access((int)$mkRow['municipality_id']);
            $busy = guard_count(db(), "SELECT COUNT(*) FROM stall_assignments sa JOIN stalls s ON s.id = sa.stall_id WHERE s.market_id = ?", [$marketId])
                  + guard_count(db(), "SELECT COUNT(*) FROM payments p JOIN stalls s ON s.id = p.stall_id WHERE s.market_id = ?", [$marketId]);
            if ($busy > 0) throw new RuntimeException('This market still has stall tenants or payments on record. End or archive them first.');
            db()->prepare("DELETE FROM markets WHERE id = ?")->execute([$marketId]);
            audit_log('delete_market', 'markets', $marketId, 'Market deleted: ' . $mkRow['market_name']);
            flash('success', 'Market deleted, with its sections and stalls.');
        } elseif ($action === 'update_market') {
            $marketId = (int)($_POST['id'] ?? 0);
            $st = db()->prepare("SELECT municipality_id FROM markets WHERE id = ?");
            $st->execute([$marketId]);
            $owner = $st->fetchColumn();
            if ($owner === false) throw new RuntimeException('Market not found.');
            assert_municipality_access((int)$owner);
            $name = trim($_POST['market_name'] ?? '');
            if ($name === '') throw new RuntimeException('Market name is required.');
            $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            db()->prepare("UPDATE markets SET market_name = ?, address = ?, status = ? WHERE id = ?")
                ->execute([$name, trim($_POST['address'] ?? ''), $status, $marketId]);
            audit_log('update_market', 'markets', $marketId, 'Market updated: ' . $name . ' (' . $status . ')');
            flash('success', 'Market updated.');
        } elseif ($action === 'update_section') {
            $sid = (int)($_POST['id'] ?? 0);
            $st = db()->prepare("SELECT mk.municipality_id FROM sections c JOIN markets mk ON mk.id = c.market_id WHERE c.id = ?");
            $st->execute([$sid]);
            $owner = $st->fetchColumn();
            if ($owner === false) throw new RuntimeException('Section not found.');
            assert_municipality_access((int)$owner);
            $name = trim($_POST['section_name'] ?? '');
            if ($name === '') throw new RuntimeException('Section name is required.');
            db()->prepare("UPDATE sections SET section_name = ?, description = ? WHERE id = ?")
                ->execute([$name, trim($_POST['description'] ?? ''), $sid]);
            audit_log('update_section', 'sections', $sid, 'Section updated: ' . $name);
            flash('success', 'Section updated.');
        } elseif ($action === 'delete_section') {
            $sid = (int)($_POST['id'] ?? 0);
            $st = db()->prepare("SELECT c.section_name, mk.municipality_id FROM sections c JOIN markets mk ON mk.id = c.market_id WHERE c.id = ?");
            $st->execute([$sid]);
            $row = $st->fetch();
            if (!$row) throw new RuntimeException('Section not found.');
            assert_municipality_access((int)$row['municipality_id']);
            // Stalls are kept: their section is cleared (foreign key ON DELETE SET NULL)
            db()->prepare("DELETE FROM sections WHERE id = ?")->execute([$sid]);
            audit_log('delete_section', 'sections', $sid, 'Section deleted: ' . $row['section_name']);
            flash('success', 'Section deleted. Its stalls remain in the market without a section.');
        } elseif ($action === 'add_section') {
            $marketId = (int)($_POST['market_id'] ?? 0);
            $name     = trim($_POST['section_name'] ?? '');
            if ($marketId <= 0 || $name === '') throw new RuntimeException('Market and section name are required.');
            $own = db()->prepare("SELECT municipality_id FROM markets WHERE id = ?");
            $own->execute([$marketId]);
            $ownerMuni = $own->fetchColumn();
            if ($ownerMuni === false) throw new RuntimeException('Market not found.');
            assert_municipality_access((int)$ownerMuni);
            $stmt = db()->prepare("INSERT INTO sections (market_id, section_name, description) VALUES (?,?,?)");
            $stmt->execute([$marketId, $name, trim($_POST['description'] ?? '')]);
            audit_log('create_section', 'sections', db()->lastInsertId(), "Section: $name");
            flash('success', 'Section added.');
        }
    } catch (Throwable $e) {
        flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Could not save. Please check the values.');
    }
    redirect(BASE_URL . '/admin/markets.php');
}

$mkStmt = db()->prepare("
    SELECT mk.*, m.municipality_name,
           (SELECT COUNT(*) FROM stalls s WHERE s.market_id = mk.id)   AS stall_count,
           (SELECT COUNT(*) FROM sections c WHERE c.market_id = mk.id) AS section_count
    FROM markets mk JOIN municipalities m ON m.id = mk.municipality_id
    " . ($ownMuni !== null ? "WHERE mk.municipality_id = ?" : "") . "
    ORDER BY m.id, mk.market_name
");
$mkStmt->execute($ownMuni !== null ? [$ownMuni] : []);
$markets = $mkStmt->fetchAll();
$munis = $ownMuni !== null
    ? array_values(array_filter(get_municipalities(), function ($m) use ($ownMuni) { return (int)$m['id'] === $ownMuni; }))
    : get_municipalities();

$secStmt = db()->prepare("
    SELECT c.id, c.section_name, c.description, mk.market_name, mk.municipality_id,
           (SELECT COUNT(*) FROM stalls s WHERE s.section_id = c.id) AS stall_count
    FROM sections c JOIN markets mk ON mk.id = c.market_id
    " . ($ownMuni !== null ? "WHERE mk.municipality_id = ?" : "") . "
    ORDER BY mk.market_name, c.section_name");
$secStmt->execute($ownMuni !== null ? [$ownMuni] : []);
$sections = $secStmt->fetchAll();
?>
<h1 class="page-title">Markets &amp; Sections</h1>
<div class="toolbar"><span></span>
  <div>
    <button class="btn-secondary" data-modal-open="addSection">+ Add Section</button>
    <button class="btn-primary" data-modal-open="addMarket">+ Add Market</button>
  </div>
</div>

<table class="data-table">
  <thead><tr><th>ID</th><th>Market</th><th>Municipality</th><th>Address</th><th>Sections</th><th>Stalls</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($markets as $mk): ?>
    <tr>
      <td><?= (int)$mk['id'] ?></td>
      <td><?= e($mk['market_name']) ?></td>
      <td><?= e($mk['municipality_name']) ?></td>
      <td><?= e($mk['address']) ?></td>
      <td><?= (int)$mk['section_count'] ?></td>
      <td><?= (int)$mk['stall_count'] ?></td>
      <td><?= e($mk['status']) ?></td>
      <td><button type="button" class="btn-sm" onclick='openMarketEdit(<?= json_encode(['id' => (int)$mk['id'], 'market_name' => $mk['market_name'], 'address' => $mk['address'], 'status' => $mk['status']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Edit</button> <?= delete_form('admin/markets.php', (int)$mk['id'], 'Delete market ' . $mk['market_name'] . ' and all its sections and stalls? This cannot be undone.', 'Delete', 'delete_market') ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$markets): ?><tr><td colspan="8" class="empty">No markets yet. Add one to start creating stalls.</td></tr><?php endif; ?>
  </tbody>
</table>

<div class="panel" style="margin-top:1.25rem">
  <h3>Sections</h3>
  <div class="table-wrap">
  <table class="data-table">
    <thead><tr><th>Section</th><th>Market</th><th>Stalls</th><th>Description</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($sections as $sc): ?>
      <tr>
        <td><?= e($sc['section_name']) ?></td>
        <td><?= e($sc['market_name']) ?></td>
        <td><?= (int)$sc['stall_count'] ?></td>
        <td><?= e($sc['description'] ?: '—') ?></td>
        <td>
          <button type="button" class="btn-sm" onclick='openSectionEdit(<?= json_encode(['id' => (int)$sc['id'], 'section_name' => $sc['section_name'], 'description' => $sc['description']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Edit</button>
          <?= delete_form('admin/markets.php', (int)$sc['id'], 'Delete section ' . $sc['section_name'] . '? Its stalls stay in the market without a section.', 'Delete', 'delete_section') ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$sections): ?><tr><td colspan="5" class="empty">No sections yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</div>

<div class="modal" id="addMarket">
  <div class="modal-content">
    <h2>Add Market</h2>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_market">
      <label>Municipality <select name="municipality_id" required>
        <?php foreach ($munis as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['municipality_name']) ?></option><?php endforeach; ?>
      </select></label>
      <label>Market Name <input name="market_name" required></label>
      <label>Address <input name="address"></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<div class="modal" id="addSection">
  <div class="modal-content">
    <h2>Add Section</h2>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_section">
      <label>Market <select name="market_id" required>
        <?php foreach ($markets as $mk): ?><option value="<?= (int)$mk['id'] ?>"><?= e($mk['market_name']) ?> (<?= e($mk['municipality_name']) ?>)</option><?php endforeach; ?>
      </select></label>
      <label>Section Name <input name="section_name" required placeholder="e.g. Wet Section"></label>
      <label>Description <input name="description"></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<div class="modal" id="editMarket">
  <div class="modal-content">
    <h2>Edit Market</h2>
    <form method="POST" id="editMarketForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_market">
      <input type="hidden" name="id" value="">
      <label>Market Name <input name="market_name" required></label>
      <label>Address <input name="address"></label>
      <label>Status <select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<div class="modal" id="editSection">
  <div class="modal-content">
    <h2>Edit Section</h2>
    <form method="POST" id="editSectionForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_section">
      <input type="hidden" name="id" value="">
      <label>Section Name <input name="section_name" required></label>
      <label>Description <input name="description"></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function openMarketEdit(d) {
  var f = document.getElementById('editMarketForm');
  f.querySelector('[name=id]').value = d.id;
  f.querySelector('[name=market_name]').value = d.market_name || '';
  f.querySelector('[name=address]').value = d.address || '';
  f.querySelector('[name=status]').value = d.status === 'inactive' ? 'inactive' : 'active';
  document.getElementById('editMarket').classList.add('show');
}
function openSectionEdit(d) {
  var f = document.getElementById('editSectionForm');
  f.querySelector('[name=id]').value = d.id;
  f.querySelector('[name=section_name]').value = d.section_name || '';
  f.querySelector('[name=description]').value = d.description || '';
  document.getElementById('editSection').classList.add('show');
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
