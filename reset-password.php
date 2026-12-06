<?php
ob_start(); // lets a database error replace the page cleanly
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mailer.php';
start_secure_session();

if (empty($_SESSION['otp_verified_user'])) redirect(BASE_URL . '/forgot-password.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pw1 = $_POST['password'] ?? '';
    $pw2 = $_POST['password2'] ?? '';
    if (($pwErr = password_policy_error($pw1)) !== null) $error = $pwErr;
    elseif ($pw1 !== $pw2) $error = 'Passwords do not match.';
    else {
        $hash = password_hash($pw1, PASSWORD_DEFAULT);
        $uid = (int)$_SESSION['otp_verified_user'];
        db()->prepare("UPDATE users SET password_hash=?, must_change_password=0 WHERE id=?")->execute([$hash, $uid]);
        $stmt = db()->prepare("SELECT email FROM users WHERE id=?");
        $stmt->execute([$uid]);
        $email = $stmt->fetchColumn();
        if ($email) send_password_reset_notice($email);
        audit_log('password_reset', 'auth', $uid, 'Password reset via OTP');
        unset($_SESSION['otp_verified_user'], $_SESSION['reset_email']);
        flash('success', 'Password reset successfully. You may now log in.');
        redirect(BASE_URL . '/login.php');
    }
}
?>
<!DOCTYPE html>
<html><head><meta charset="UTF-8"><title>Reset Password</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>"></head>
<body class="login-body">
<div class="login-card">
  <h1>Reset Password</h1>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="POST">
    <?= csrf_field() ?>
    <label>New Password <input type="password" name="password" required></label>
    <label>Confirm Password <input type="password" name="password2" required></label>
    <button class="btn-primary">Update Password</button>
  </form>
</div></body></html>