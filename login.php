<?php
ob_start(); // lets a database error replace the page cleanly
require_once __DIR__ . '/includes/login-flow.php';
require_once __DIR__ . '/includes/recaptcha.php';

start_secure_session();
if (is_logged_in()) redirect(BASE_URL . '/dashboard.php');

$error    = '';
$timeout  = isset($_GET['timeout']);
$inactive = isset($_GET['inactive']);

// STEP 1 of 3: username or email + reCAPTCHA. Then a real code is emailed (step 2). No password here.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = trim($_POST['identifier'] ?? '');
    $rc = verify_recaptcha($_POST['recaptcha_token'] ?? '', 'login');

    if (!$rc['success']) {
        $error = $rc['message'] ?? 'Security verification failed. Please try again.';
    } elseif ($identifier === '') {
        $error = 'Enter your username or email.';
    } elseif (login_too_many_failures()) {
        $error = 'Too many failed attempts. Please try again later.';
    } else {
        $stmt = db()->prepare("SELECT u.*, r.role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE (u.username = ? OR u.email = ?) LIMIT 1");
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if (!$user) {
            security_event('failed_login', null, 'Unknown identifier: ' . $identifier);
            $error = 'Invalid credentials.';
        } elseif ($user['status'] !== 'active') {
            security_event('inactive_login', $user['id'], 'Inactive account attempt');
            $error = 'Your account is inactive. Contact the administrator.';
        } else {
            $sent = login_issue_otp($user);
            if (!$sent['ok']) {
                $error = $sent['error'];
            } else {
                $_SESSION['login_step'] = ['user_id' => (int)$user['id'], 'stage' => 'otp', 'started' => time()];
                redirect(BASE_URL . '/login-otp.php');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign In — <?= e(app_name()) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
<?= recaptcha_script_tag() ?>
</head>
<body class="login-body">
<div class="login-card">
  <div class="login-header">
    <svg class="market-logo" viewBox="0 0 64 64" width="64" height="64" aria-hidden="true" focusable="false">
  <rect x="8" y="30" width="48" height="28" rx="2" fill="#f1f5f9" stroke="#94a3b8" stroke-width="1.2"/>
  <rect x="14" y="40" width="36" height="18" rx="1" fill="#1e4e8c"/>
  <rect x="22" y="34" width="20" height="5" rx="1" fill="#d4a63a"/>
  <rect x="18" y="44" width="8" height="8" fill="#93c5fd"/>
  <rect x="38" y="44" width="8" height="8" fill="#93c5fd"/>
  <path d="M6 14 H58 L62 28 H2 Z" fill="#ffffff" stroke="#1e4e8c" stroke-width="1.2" stroke-linejoin="round"/>
  <path d="M6 14 H14.7 L12 28 H2 Z" fill="#dc2626"/>
  <path d="M23.3 14 H32 V28 H22 Z" fill="#dc2626"/>
  <path d="M40.7 14 H49.3 L52 28 H42 Z" fill="#dc2626"/>
  <circle cx="7" cy="29.5" r="2.6" fill="#dc2626"/>
  <circle cx="17" cy="29.5" r="2.6" fill="#ffffff" stroke="#dc2626" stroke-width="0.8"/>
  <circle cx="27.5" cy="29.5" r="2.6" fill="#dc2626"/>
  <circle cx="37" cy="29.5" r="2.6" fill="#ffffff" stroke="#dc2626" stroke-width="0.8"/>
  <circle cx="47" cy="29.5" r="2.6" fill="#dc2626"/>
  <circle cx="57" cy="29.5" r="2.6" fill="#ffffff" stroke="#dc2626" stroke-width="0.8"/>
  <rect x="30" y="2" width="4" height="12" fill="#d4a63a"/>
</svg>
    <p class="step-tag">Step 1 of 3</p>
    <h1>Public Market Stall Management System</h1>
    <p class="subtitle"><?= e(APP_SUBTITLE) ?></p>
  </div>

  <?php foreach (get_flashes() as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?>
  <?php if ($timeout): ?><div class="alert alert-info">Your session expired. Please sign in again.</div><?php endif; ?>
  <?php if ($inactive): ?><div class="alert alert-danger">Your account is inactive. Contact the administrator.</div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

  <form method="POST" id="loginForm">
    <?= csrf_field() ?>
    <?= recaptcha_token_field('recaptcha_token') ?>
    <?= recaptcha_message_box('rcError') ?>
    <label>Username or Email
      <input type="text" name="identifier" required autofocus autocomplete="username">
    </label>
    <button type="submit" class="btn-primary btn-block">Send Verification Code</button>
    <p class="form-hint" style="margin-top:.75rem">We will email a 6-digit code to your account. You will enter the code first, then your password.</p>
  </form>

  <div class="login-links">
    <a href="<?= BASE_URL ?>/forgot-password.php">Forgot Password</a>
    <a href="<?= BASE_URL ?>/public-market.php">Public Market Information</a>
  </div>
  <?php if (recaptcha_enabled()): ?><p class="recaptcha-note">This site is protected by reCAPTCHA. Google's <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Privacy Policy</a> and <a href="https://policies.google.com/terms" target="_blank" rel="noopener">Terms of Service</a> apply.</p><?php endif; ?>
</div>

<?= recaptcha_guard_script('loginForm', 'recaptcha_token', 'login', 'rcError') ?>
</body>
</html>