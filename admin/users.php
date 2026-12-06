<?php
require_once __DIR__ . '/../includes/header.php';
require_super_admin();

$error = '';
$myId = (int)$_SESSION['user_id'];

/** Number of active Super Administrators other than $excludeId (used to prevent locking everyone out). */
function other_active_supers(int $excludeId): int {
    $st = db()->prepare("SELECT COUNT(*) FROM users WHERE role_id = 1 AND status = 'active' AND id <> ?");
    $st->execute([$excludeId]);
    return (int)$st->fetchColumn();
}
function random_temp_password(): string {
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $pw = '';
        for ($i = 0; $i < 12; $i++) $pw .= $chars[random_int(0, strlen($chars) - 1)];
    } while (password_policy_error($pw) !== null);
    return $pw;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $targetId = ctype_digit((string)($_POST['user_id'] ?? '')) ? (int)$_POST['user_id'] : 0;
    $target = null;
    if ($targetId) {
        $st = db()->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$targetId]);
        $target = $st->fetch() ?: null;
    }

    if ($action === 'create') {
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $roleId   = (int)($_POST['role_id'] ?? 0);
        $muniId   = ($_POST['municipality_id'] ?? '') !== '' ? (int)$_POST['municipality_id'] : null;
        $password = $_POST['password'] ?? '';

        if ($username === '' || !preg_match('/^[A-Za-z0-9_.\-]{3,64}$/', $username)) $error = 'Username must be 3–64 characters (letters, numbers, . _ -).';
        elseif ($fullName === '') $error = 'Full name is required.';
        elseif (($pwErr = password_policy_error($password)) !== null) $error = $pwErr;
        elseif (!validate_email($email)) $error = 'Invalid email.';
        elseif ($roleId === 1 && $muniId !== null) $error = 'Super Administrator must not be tied to a municipality.';
        elseif ($roleId !== 1 && $muniId === null) $error = 'Please choose a municipality for this role.';
        else {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("
                    INSERT INTO users (username, email, password_hash, full_name, role_id, municipality_id, status, email_verified, must_change_password)
                    VALUES (?,?,?,?,?,?, 'active', 1, 1)
                ");
                $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $fullName, $roleId, $muniId]);
                $uid = $pdo->lastInsertId();
                $pdo->commit();
                audit_log('create_admin', 'users', $uid, "Created $username (role $roleId)");
                $notify = (string)app_setting('notification_email', '');
                if ($notify !== '' && validate_email($notify)) {
                    @send_smtp_mail($notify, app_name() . ' — New administrator account',
                        '<p>A new account <strong>' . htmlspecialchars($username) . '</strong> (role ' . (int)$roleId . ') was created by ' . htmlspecialchars((string)($_SESSION['full_name'] ?? 'an administrator')) . '.</p>');
                }
                flash('success', 'Account created. The user must choose a new password at first sign-in.');
                redirect(BASE_URL . '/admin/users.php');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Username or email already exists.';
            }
        }
    } elseif (!$target) {
        flash('danger', 'User not found.');
        redirect(BASE_URL . '/admin/users.php');
    } elseif ($action === 'edit') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $roleId   = (int)($_POST['role_id'] ?? 0);
        $muniId   = ($_POST['municipality_id'] ?? '') !== '' ? (int)$_POST['municipality_id'] : null;
        $err = '';
        if ($fullName === '') $err = 'Full name is required.';
        elseif (!validate_email($email)) $err = 'Invalid email.';
        elseif ($roleId === 1 && $muniId !== null) $err = 'Super Administrator must not be tied to a municipality.';
        elseif ($roleId !== 1 && $muniId === null) $err = 'Please choose a municipality for this role.';
        elseif ($targetId === $myId && $roleId !== (int)$target['role_id']) $err = 'You cannot change your own role.';
        elseif ((int)$target['role_id'] === 1 && $roleId !== 1 && other_active_supers($targetId) === 0) $err = 'At least one active Super Administrator is required.';
        if ($err === '') {
            try {
                db()->prepare('UPDATE users SET full_name=?, email=?, role_id=?, municipality_id=? WHERE id=?')
                    ->execute([$fullName, $email, $roleId, $muniId, $targetId]);
                audit_log('update_admin', 'users', $targetId, 'Updated ' . $target['username']);
                flash('success', 'User updated.' . ($targetId === $myId ? '' : ' Role or municipality changes apply the next time they sign in.'));
            } catch (PDOException $e) {
                flash('danger', 'That email address is already used by another account.');
            }
        } else {
            flash('danger', $err);
        }
        redirect(BASE_URL . '/admin/users.php');
    } elseif ($action === 'status') {
        $new = $_POST['status'] ?? '';
        if (!in_array($new, ['active', 'inactive', 'suspended'], true)) {
            flash('danger', 'Invalid status.');
        } elseif ($targetId === $myId) {
            flash('danger', 'You cannot deactivate your own account.');
        } elseif ((int)$target['role_id'] === 1 && $new !== 'active' && other_active_supers($targetId) === 0) {
            flash('danger', 'At least one active Super Administrator is required.');
        } else {
            db()->prepare('UPDATE users SET status=? WHERE id=?')->execute([$new, $targetId]);
            audit_log('set_user_status', 'users', $targetId, $target['username'] . ' → ' . $new);
            flash('success', $target['username'] . ' is now ' . $new . '.');
        }
        redirect(BASE_URL . '/admin/users.php');
    } elseif ($action === 'delete') {
        if (!$target) {
            flash('danger', 'Account not found.');
        } elseif ($targetId === $myId) {
            flash('danger', 'You cannot delete your own account.');
        } elseif ((int)$target['role_id'] === 1 && other_active_supers($targetId) === 0) {
            flash('danger', 'At least one active Super Administrator is required.');
        } else {
            try {
                db()->prepare('DELETE FROM users WHERE id = ?')->execute([$targetId]);
                audit_log('delete_user', 'users', $targetId, 'Deleted account ' . $target['username']);
                flash('success', 'Account ' . $target['username'] . ' deleted.');
            } catch (PDOException $e) {
                error_log('User delete failed: ' . $e->getMessage());
                flash('danger', 'Could not delete this account.');
            }
        }
        redirect(BASE_URL . '/admin/users.php');
    } elseif ($action === 'reset_password') {
        $pw = (string)($_POST['new_password'] ?? '');
        $generated = false;
        if ($pw === '') { $pw = random_temp_password(); $generated = true; }
        if (($pwErr = password_policy_error($pw)) !== null) {
            flash('danger', $pwErr);
        } else {
            db()->prepare('UPDATE users SET password_hash=?, must_change_password=? WHERE id=?')
                ->execute([password_hash($pw, PASSWORD_DEFAULT), $targetId === $myId ? 0 : 1, $targetId]);
            audit_log('admin_reset_password', 'users', $targetId, 'Password reset for ' . $target['username']);
            flash('success', 'Password reset for ' . $target['username'] . '.'
                . ($generated ? ' Temporary password (shown once): ' . $pw : '')
                . ($targetId === $myId ? '' : ' They must change it at next sign-in.'));
        }
        redirect(BASE_URL . '/admin/users.php');
    }
}

$users = db()->query("
    SELECT u.*, r.role_name, m.municipality_name FROM users u
    JOIN roles r ON r.id=u.role_id
    LEFT JOIN municipalities m ON m.id=u.municipality_id
    ORDER BY u.id
")->fetchAll();
$roles = db()->query("SELECT * FROM roles ORDER BY id")->fetchAll();
$munis = get_municipalities();
?>
<h1 class="page-title">Administrators</h1>
<?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<div class="toolbar"><span></span>
  <button class="btn-primary" data-modal-open="addUser">+ Add User</button>
</div>
<table class="data-table">
  <thead><tr><th>ID</th><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Municipality</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): ?>
    <tr>
      <td><?= $u['id'] ?></td>
      <td><?= e($u['full_name']) ?></td>
      <td><?= e($u['username']) ?></td>
      <td><?= e($u['email']) ?></td>
      <td><?= e($u['role_name']) ?></td>
      <td><?= e($u['municipality_name'] ?? 'All') ?></td>
      <td><span class="badge badge-<?= $u['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e($u['status']) ?></span></td>
      <td style="white-space:nowrap">
        <button type="button" class="btn-sm" onclick='openEdit(<?= json_encode(['id' => (int)$u['id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'role_id' => (int)$u['role_id'], 'municipality_id' => $u['municipality_id']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>Edit</button>
        <button type="button" class="btn-sm" onclick="openReset(<?= (int)$u['id'] ?>, <?= e(json_encode($u['username'])) ?>)">Reset Password</button>
        <?php if ((int)$u['id'] !== $myId): ?>
        <form method="POST" style="display:inline" onsubmit="return confirm('Change the status of this account?')">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="status">
          <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <input type="hidden" name="status" value="<?= $u['status'] === 'active' ? 'inactive' : 'active' ?>">
          <button class="btn-sm" style="background:<?= $u['status'] === 'active' ? '#dc2626' : '#16a34a' ?>"><?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
        </form>
        <?php if ((int)$u['id'] !== $myId): ?><?= delete_form('admin/users.php', (int)$u['id'], 'Delete account ' . $u['username'] . '? This cannot be undone.', 'Delete', 'delete', 'user_id') ?><?php endif; ?>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<div class="modal" id="addUser">
  <div class="modal-content">
    <h2>Add User</h2>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <label>Full Name <input name="full_name" required></label>
      <label>Username <input name="username" required></label>
      <label>Email <input type="email" name="email" required></label>
      <label>Temporary Password <input type="password" name="password" required minlength="8" maxlength="72"></label>
      <p class="form-hint">8+ characters with a letter and a number. The user must change it at first sign-in.</p>
      <label>Role <select name="role_id" required>
        <?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['role_name']) ?></option><?php endforeach; ?>
      </select></label>
      <label>Municipality <select name="municipality_id">
        <option value="">— None (Super Admin) —</option>
        <?php foreach ($munis as $m): ?><option value="<?= $m['id'] ?>"><?= e($m['municipality_name']) ?></option><?php endforeach; ?>
      </select></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Create</button>
      </div>
    </form>
  </div>
</div>

<div class="modal" id="editUser">
  <div class="modal-content">
    <h2>Edit User</h2>
    <form method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="user_id" id="eu_id">
      <label>Full Name <input name="full_name" id="eu_name" required></label>
      <label>Email <input type="email" name="email" id="eu_email" required></label>
      <label>Role <select name="role_id" id="eu_role" required>
        <?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['role_name']) ?></option><?php endforeach; ?>
      </select></label>
      <label>Municipality <select name="municipality_id" id="eu_muni">
        <option value="">— None (Super Admin) —</option>
        <?php foreach ($munis as $m): ?><option value="<?= $m['id'] ?>"><?= e($m['municipality_name']) ?></option><?php endforeach; ?>
      </select></label>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

<div class="modal" id="resetPw">
  <div class="modal-content">
    <h2>Reset Password</h2>
    <p class="page-sub" id="rp_who" style="margin-bottom:1rem"></p>
    <form method="POST" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="user_id" id="rp_id">
      <label>Temporary password <input type="text" name="new_password" minlength="8" maxlength="72" placeholder="Leave blank to generate one" autocomplete="off"></label>
      <p class="form-hint">8+ characters with a letter and a number. The user must change it at next sign-in.</p>
      <div class="modal-actions">
        <button type="button" class="btn-secondary" data-modal-close>Cancel</button>
        <button class="btn-primary">Reset Password</button>
      </div>
    </form>
  </div>
</div>
<script>
function openEdit(u) {
  document.getElementById('eu_id').value = u.id;
  document.getElementById('eu_name').value = u.full_name;
  document.getElementById('eu_email').value = u.email;
  document.getElementById('eu_role').value = u.role_id;
  document.getElementById('eu_muni').value = u.municipality_id === null ? '' : u.municipality_id;
  document.getElementById('editUser').classList.add('show');
}
function openReset(id, username) {
  document.getElementById('rp_id').value = id;
  document.getElementById('rp_who').textContent = 'Account: ' + username;
  document.getElementById('resetPw').classList.add('show');
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>