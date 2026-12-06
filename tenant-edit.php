<?php
require_once __DIR__ . '/includes/header.php';
require_permission('tenants.manage');

$id = ctype_digit((string)($_GET['id'] ?? $_POST['id'] ?? '')) ? (int)($_GET['id'] ?? $_POST['id']) : 0;

$stmt = db()->prepare("SELECT t.*, m.municipality_name FROM tenants t JOIN municipalities m ON m.id = t.municipality_id WHERE t.id = ?");
$stmt->execute([$id]);
$tenant = $stmt->fetch();
if (!$tenant) {
    flash('danger', 'Tenant not found.');
    redirect(BASE_URL . '/tenants.php');
}
assert_municipality_access((int)$tenant['municipality_id']);   // server-side: never trust the id from the URL

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim($_POST['full_name'] ?? '');
    $contact  = trim($_POST['contact_number'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $status   = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
    $error = '';

    if ($fullName === '') $error = 'Full name is required.';
    elseif (!validate_phone($contact)) $error = 'Please enter a valid contact number.';
    elseif ($email !== '' && !validate_email($email)) $error = 'Please enter a valid email address.';
    elseif ($status === 'Inactive') {
        $act = db()->prepare("SELECT COUNT(*) FROM stall_assignments WHERE tenant_id = ? AND status = 'Active'");
        $act->execute([$id]);
        if ((int)$act->fetchColumn() > 0) $error = 'This tenant still has an active stall assignment. End it before setting the tenant Inactive.';
    }

    if ($error === '') {
        try {
            $idFile = $tenant['valid_id'];
            $permitFile = $tenant['business_permit'];
            $newId = !empty($_FILES['valid_id']['name']) ? safe_upload($_FILES['valid_id']) : null;
            $newPermit = !empty($_FILES['business_permit']['name']) ? safe_upload($_FILES['business_permit']) : null;
            if ((!empty($_FILES['valid_id']['name']) && !$newId) || (!empty($_FILES['business_permit']['name']) && !$newPermit)) {
                if ($newId) @unlink(UPLOAD_DIR . $newId);
                if ($newPermit) @unlink(UPLOAD_DIR . $newPermit);
                throw new RuntimeException('A file was rejected. Only JPG, PNG or PDF up to 5 MB are allowed.');
            }

            db()->prepare("
                UPDATE tenants SET full_name=?, business_name=?, contact_number=?, email=?, address=?, valid_id=?, business_permit=?, status=?
                WHERE id=?
            ")->execute([
                $fullName, trim($_POST['business_name'] ?? ''), $contact, $email !== '' ? $email : null,
                trim($_POST['address'] ?? ''), $newId ?: $idFile, $newPermit ?: $permitFile, $status, $id
            ]);

            // Remove replaced files only after the update succeeded
            if ($newId && $idFile)         @unlink(UPLOAD_DIR . basename($idFile));
            if ($newPermit && $permitFile) @unlink(UPLOAD_DIR . basename($permitFile));

            audit_log('update_tenant', 'tenants', $id, 'Tenant updated: ' . $fullName);
            flash('success', 'Tenant updated.');
            redirect(BASE_URL . '/tenant-view.php?id=' . $id);
        } catch (Throwable $e) {
            error_log('Tenant update failed: ' . $e->getMessage());
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'Could not save changes. Please check the values.';
        }
    }
    flash('danger', $error);
    redirect(BASE_URL . '/tenant-edit.php?id=' . $id);
}
?>
<h1 class="page-title">Edit Tenant</h1>
<p class="page-sub"><?= e($tenant['municipality_name']) ?></p>

<form method="POST" enctype="multipart/form-data" class="panel">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$tenant['id'] ?>">
  <label>Full Name <input name="full_name" required value="<?= e($tenant['full_name']) ?>"></label>
  <label>Business Name <input name="business_name" value="<?= e($tenant['business_name']) ?>"></label>
  <label>Contact Number <input name="contact_number" required value="<?= e($tenant['contact_number']) ?>"></label>
  <label>Email <input type="email" name="email" value="<?= e($tenant['email']) ?>"></label>
  <label>Address <textarea name="address"><?= e($tenant['address']) ?></textarea></label>
  <label>Valid ID <?= $tenant['valid_id'] ? '(a file is on record — upload to replace)' : '' ?> <input type="file" name="valid_id" accept=".jpg,.jpeg,.png,.pdf"></label>
  <label>Business Permit <?= $tenant['business_permit'] ? '(a file is on record — upload to replace)' : '' ?> <input type="file" name="business_permit" accept=".jpg,.jpeg,.png,.pdf"></label>
  <label>Status
    <select name="status">
      <?php foreach (['Active', 'Inactive'] as $s): ?><option <?= strtolower($tenant['status']) === strtolower($s) ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
    </select>
  </label>
  <div class="modal-actions">
    <a class="btn-secondary" href="<?= BASE_URL ?>/tenant-view.php?id=<?= (int)$tenant['id'] ?>">Cancel</a>
    <button class="btn-primary">Save Changes</button>
  </div>
</form>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
