<?php
ob_start(); // lets a database error replace the page cleanly
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/recaptcha.php';
require_once __DIR__ . '/includes/mailer.php';

start_secure_session();
$msg = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $rc = verify_recaptcha($_POST['recaptcha_token'] ?? '', 'forgot_password');
    if (!$rc['success']) {
        $error = $rc['message'] ?? 'Security verification failed.';
    } elseif (!validate_email($email)) {
        $error = 'Invalid email address.';
    } else {
        $stmt = db()->prepare("SELECT id FROM users WHERE email=? AND status='active'");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user) {
            // Cooldown check
            $stmt = db()->prepare("SELECT created_at FROM otp_codes WHERE user_id=? AND purpose='password_reset' ORDER BY created_at DESC LIMIT 1");
            $stmt->execute([$user['id']]);
            $last = $stmt->fetchColumn();
            if ($last && (time() - strtotime($last)) < otp_resend_cooldown()) {
                $error = 'Please wait before requesting another OTP.';
            } else {
                $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $hash = password_hash($otp, PASSWORD_DEFAULT);
                // Invalidate previous
                db()->prepare("UPDATE otp_codes SET used=1 WHERE user_id=? AND purpose='password_reset' AND used=0")
                    ->execute([$user['id']]);
                db()->prepare("INSERT INTO otp_codes (user_id, email, otp_hash, purpose, expires_at) VALUES (?,?,?,?, DATE_ADD(NOW(), INTERVAL ? MINUTE))")
                    ->execute([$user['id'], $email, $hash, 'password_reset', otp_expiry_minutes()]);
                send_otp_email($email, $otp, 'Password Reset');
                security_event('otp_requested', $user['id'], 'Password reset OTP');
            }
        }
        // Always same response to prevent email enumeration
        $msg = 'If the email exists, an OTP has been sent.';
        $_SESSION['reset_email'] = $email;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>Forgot Password</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
<?= recaptcha_script_tag() ?>
</head>
<body class="login-body">
<div class="login-card">
  <h1>Forgot Password</h1>
  <?php if ($msg): ?><div class="alert alert-success"><?= e($msg) ?></div>
    <p><a href="<?= BASE_URL ?>/verify-otp.php">Enter OTP →</a></p>
  <?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="POST" id="fForm">
    <?= csrf_field() ?>
    <?= recaptcha_token_field('rc') ?>
    <?= recaptcha_message_box('rcError') ?>
    <label>Email <input type="email" name="email" required></label>
    <button class="btn-primary">Send OTP</button>
  </form>
  <p><a href="<?= BASE_URL ?>/login.php">Back to login</a></p>
</div>
<?= recaptcha_guard_script('fForm', 'rc', 'forgot_password', 'rcError') ?>
</body></html>