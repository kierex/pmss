<?php
ob_start(); // lets a database error replace the page cleanly
require_once __DIR__ . '/includes/login-flow.php';
start_secure_session();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $otp = trim($_POST['otp'] ?? '');
    $email = $_SESSION['reset_email'] ?? '';
    if ($email === '') { $error = 'Session expired. Please start over.'; }
    elseif (!preg_match('/^\d{6}$/', $otp)) { $error = 'Invalid OTP format.'; }
    else {
        $stmt = db()->prepare("
            SELECT * FROM otp_codes
            WHERE email=? AND purpose='password_reset' AND used=0 AND expires_at > NOW()
            ORDER BY created_at DESC LIMIT 1
        ");
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!$row) { $error = 'OTP expired or invalid.'; security_event('otp_failed', null, 'No valid OTP'); }
        elseif ($row['attempts'] >= otp_max_attempts()) { $error = 'Too many attempts.'; }
        elseif (!password_verify($otp, $row['otp_hash'])) {
            db()->prepare("UPDATE otp_codes SET attempts = attempts+1 WHERE id=?")->execute([$row['id']]);
            security_event('otp_failed', $row['user_id'], 'Bad OTP');
            $error = 'Incorrect OTP.';
        } else {
            db()->prepare("UPDATE otp_codes SET used=1 WHERE id=?")->execute([$row['id']]);
            $_SESSION['otp_verified_user'] = $row['user_id'];
            redirect(BASE_URL . '/reset-password.php');
        }
    }
}
?>
<!DOCTYPE html>
<html><head><meta charset="UTF-8"><title>Verify OTP</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>"></head>
<body class="login-body">
<div class="login-card">
  <h1>Verify OTP</h1>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <?php
    $pieRemaining = 0;
    if (!empty($_SESSION['reset_email'])) {
        $pst = db()->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), expires_at) FROM otp_codes WHERE email = ? AND purpose = 'password_reset' AND used = 0 ORDER BY created_at DESC LIMIT 1");
        $pst->execute([$_SESSION['reset_email']]);
        $pieRemaining = (int)$pst->fetchColumn();
    }
  ?>
  <?= otp_pie_html($pieRemaining, otp_expiry_minutes() * 60) ?>
  <form method="POST" id="otpForm">
    <?= csrf_field() ?>
    <label>Enter 6-digit OTP <input name="otp" maxlength="6" required autofocus></label>
    <button class="btn-primary btn-block" name="verify" value="1">Verify</button>
  </form>
</div></body></html>