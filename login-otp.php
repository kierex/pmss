<?php
ob_start();
require_once __DIR__ . '/includes/login-flow.php';

start_secure_session();
if (is_logged_in()) redirect(BASE_URL . '/dashboard.php');

// Only reachable after step 1 (username). Anything else goes back to the start.
$step = $_SESSION['login_step'] ?? null;
if (!$step || ($step['stage'] ?? '') !== 'otp') redirect(BASE_URL . '/login.php');

$stmt = db()->prepare("SELECT id, full_name, email, status FROM users WHERE id = ?");
$stmt->execute([(int)$step['user_id']]);
$user = $stmt->fetch();
if (!$user || $user['status'] !== 'active') {
    unset($_SESSION['login_step']);
    redirect(BASE_URL . '/login.php?inactive=1');
}

$error = '';
$info  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'resend') {
        $sent = login_issue_otp($user);
        if ($sent['ok']) { $info = 'A new code was sent to ' . mask_email($user['email']) . '.'; }
        else             { $error = $sent['error']; }
    } else {
        $otp = trim($_POST['otp'] ?? '');
        if (!preg_match('/^\d{6}$/', $otp)) {
            $error = 'Enter the 6-digit code from your email.';
        } else {
            $stmt = db()->prepare("SELECT * FROM otp_codes WHERE user_id = ? AND purpose = 'login' AND used = 0 AND expires_at > NOW() ORDER BY created_at DESC LIMIT 1");
            $stmt->execute([$user['id']]);
            $row = $stmt->fetch();
            if (!$row) {
                $error = 'This code has expired. Request a new one.';
            } elseif ((int)$row['attempts'] >= otp_max_attempts()) {
                $error = 'Too many wrong codes. Request a new one.';
            } elseif (!password_verify($otp, $row['otp_hash'])) {
                db()->prepare("UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?")->execute([$row['id']]);
                security_event('otp_failed', $user['id'], 'Wrong sign-in code');
                $error = 'Incorrect code. Check the email and try again.';
            } else {
                db()->prepare("UPDATE otp_codes SET used = 1 WHERE id = ?")->execute([$row['id']]);
                $_SESSION['login_step'] = ['user_id' => (int)$user['id'], 'stage' => 'password', 'started' => time()];
                redirect(BASE_URL . '/login-password.php');
            }
        }
    }
}

// Seconds left on the current code, measured by the database clock (avoids time-zone mismatch)
$stmt = db()->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), expires_at) FROM otp_codes WHERE user_id = ? AND purpose = 'login' AND used = 0 ORDER BY created_at DESC LIMIT 1");
$stmt->execute([$user['id']]);
$remaining = (int)$stmt->fetchColumn();
$total     = otp_expiry_minutes() * 60;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Enter Code — <?= e(app_name()) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
</head>
<body class="login-body">
<div class="login-card">
  <div class="login-header">
    <p class="step-tag">Step 2 of 3</p>
    <h1>Enter your sign-in code</h1>
    <p class="subtitle">We sent a 6-digit code to <strong><?= e(mask_email($user['email'])) ?></strong></p>
  </div>

  <?php if ($info): ?><div class="alert alert-success"><?= e($info) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

  <?= otp_pie_html($remaining, $total) ?>

  <form method="POST" id="otpForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="verify">
    <label>6-digit code
      <input name="otp" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus class="otp-input">
    </label>
    <button type="submit" name="verify" value="1" class="btn-primary btn-block">Verify Code</button>
  </form>

  <form method="POST" class="resend-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="resend">
    <button type="submit" class="btn-secondary btn-block">Send a new code</button>
  </form>

  <div class="login-links">
    <a href="<?= BASE_URL ?>/login.php">Use a different account</a>
  </div>
</div>
</body>
</html>
