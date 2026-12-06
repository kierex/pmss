<?php
require_once __DIR__ . '/includes/header.php';   // login + account-status checks happen here

$uid = (int)$_SESSION['user_id'];
$force = !empty($user['must_change_password']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile' && !$force) {
        $fullName = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        if ($fullName === '' || mb_strlen($fullName) > 190) {
            flash('danger', 'Please enter your full name.');
        } elseif (!validate_email($email) || strlen($email) > 190) {
            flash('danger', 'Please enter a valid email address.');
        } else {
            try {
                db()->prepare('UPDATE users SET full_name = ?, email = ? WHERE id = ?')->execute([$fullName, $email, $uid]);
                $_SESSION['full_name'] = $fullName;
                audit_log('update_profile', 'users', $uid, 'Profile updated');
                flash('success', 'Profile updated.');
            } catch (PDOException $e) {
                flash('danger', 'That email address is already used by another account.');
            }
        }
        redirect(BASE_URL . '/profile.php');
    }

    if ($action === 'password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new     = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $row = db()->prepare('SELECT password_hash, email FROM users WHERE id = ?');
        $row->execute([$uid]);
        $acct = $row->fetch();

        // Throttle guessing of the current password (same counter the login page uses)
        $recent = db()->prepare("SELECT COUNT(*) FROM security_events WHERE event_type='failed_password_change' AND user_id=? AND created_at > (NOW() - INTERVAL ? SECOND)");
        $recent->execute([$uid, login_lockout_seconds()]);
        $locked = (int)$recent->fetchColumn() >= max_login_attempts();

        if ($locked) {
            flash('danger', 'Too many incorrect attempts. Please try again later.');
        } elseif (!$acct || !password_verify($current, $acct['password_hash'])) {
            security_event('failed_password_change', $uid, 'Wrong current password');
            flash('danger', 'Your current password is incorrect.');
        } elseif ($new !== $confirm) {
            flash('danger', 'The new passwords do not match.');
        } elseif ($new === $current) {
            flash('danger', 'The new password must be different from the current one.');
        } elseif (($pwErr = password_policy_error($new)) !== null) {
            flash('danger', $pwErr);
        } else {
            try {
                db()->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            } catch (PDOException $e) {
                // column missing on a very old database: run the upgrade, then retry once
                run_migrations();
                db()->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            }
            session_regenerate_id(true);
            audit_log('change_password', 'users', $uid, 'Password changed by the user');
            if (!empty($acct['email']) && smtp_is_configured()) {
                @send_smtp_mail($acct['email'], app_name() . ' — Password changed',
                    '<p>Your password was just changed. If this was not you, contact the administrator immediately.</p>');
            }
            flash('success', 'Password changed successfully.');
            redirect(BASE_URL . ($force ? '/dashboard.php' : '/profile.php'));
        }
        redirect(BASE_URL . '/profile.php' . ($force ? '?force=1' : ''));
    }
    redirect(BASE_URL . '/profile.php');
}

$me = current_user();
?>
<h1 class="page-title">My Account</h1>
<p class="page-sub"><?= e($me['role_name']) ?><?= $me['municipality_name'] ? ' — ' . e($me['municipality_name']) : '' ?>
  <?php if ($me['last_login']): ?> · Last sign-in: <?= e(date('M d, Y h:i A', strtotime($me['last_login']))) ?><?php endif; ?></p>

<?php if ($force): ?>
  <div class="alert alert-info"><strong>Please set a new password.</strong> This account is using a temporary password. You must choose your own before you can continue.</div>
<?php endif; ?>

<div class="two-col">
  <?php if (!$force): ?>
  <form method="POST" class="panel">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="profile">
    <h3>Profile</h3>
    <label>Username <input value="<?= e($me['username']) ?>" disabled></label>
    <label>Full Name <input name="full_name" required maxlength="190" value="<?= e($me['full_name']) ?>"></label>
    <label>Email <input type="email" name="email" required maxlength="190" value="<?= e($me['email']) ?>"></label>
    <p class="form-hint">Password-reset codes are sent to this address.</p>
    <button class="btn-primary">Save Profile</button>
  </form>
  <?php endif; ?>

  <form method="POST" class="panel" id="pwForm" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <h3>Change Password</h3>
    <label>Current Password <input type="password" name="current_password" data-pw required autocomplete="current-password"></label>
    <label>New Password <input type="password" name="new_password" id="newPw" data-pw required minlength="8" maxlength="72" autocomplete="new-password"></label>
    <div class="strength"><span id="pwBar"></span></div>
    <p class="form-hint">At least 8 characters, with a letter and a number.</p>
    <label>Confirm New Password <input type="password" name="confirm_password" id="confirmPw" data-pw required minlength="8" maxlength="72" autocomplete="new-password"></label>
    <label class="inline-check"><input type="checkbox" id="showPw"> Show passwords</label>
    <button class="btn-primary">Update Password</button>
  </form>
</div>

<script>
(function () {
  var np = document.getElementById('newPw'), cf = document.getElementById('confirmPw'), bar = document.getElementById('pwBar');
  np.addEventListener('input', function () {
    var v = np.value, score = 0;
    if (v.length >= 8) score++; if (v.length >= 12) score++;
    if (/[A-Za-z]/.test(v) && /\d/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v) && /[A-Z]/.test(v) && /[a-z]/.test(v)) score++;
    bar.style.width = (score * 25) + '%';
    bar.style.background = ['#dc2626', '#dc2626', '#d97706', '#16a34a', '#16a34a'][score];
  });
  document.getElementById('pwForm').addEventListener('submit', function (e) {
    if (np.value !== cf.value) { e.preventDefault(); cf.setCustomValidity('Passwords do not match'); cf.reportValidity(); }
  });
  cf.addEventListener('input', function () { cf.setCustomValidity(''); });
  document.getElementById('showPw').addEventListener('change', function () {
    document.querySelectorAll('#pwForm input[data-pw]').forEach(function (i) {
      i.type = document.getElementById('showPw').checked ? 'text' : 'password';
    });
  });
})();
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
