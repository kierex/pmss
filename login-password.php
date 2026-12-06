<?php
ob_start();
require_once __DIR__ . '/includes/login-flow.php';

start_secure_session();
if (is_logged_in()) redirect(BASE_URL . '/dashboard.php');

// Password is only accepted after the emailed code was verified in this session.
$step = $_SESSION['login_step'] ?? null;
if (!$step || ($step['stage'] ?? '') !== 'password' || (time() - (int)($step['started'] ?? 0)) > 300) {
    unset($_SESSION['login_step']);
    redirect(BASE_URL . '/login.php');
}

$stmt = db()->prepare("SELECT u.*, r.role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?");
$stmt->execute([(int)$step['user_id']]);
$user = $stmt->fetch();
if (!$user || $user['status'] !== 'active') {
    unset($_SESSION['login_step']);
    redirect(BASE_URL . '/login.php?inactive=1');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = $_POST['password'] ?? '';
    if (login_too_many_failures()) {
        $error = 'Too many failed attempts. Please try again later.';
    } elseif (password_verify($password, $user['password_hash'])) {
        login_complete($user);
    } else {
        security_event('failed_login', $user['id'], 'Wrong password after code');
        $error = 'Incorrect password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Enter Password — <?= e(app_name()) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
</head>
<body class="login-body">
<div class="login-card">
  <div class="login-header">
    <p class="step-tag">Step 3 of 3</p>
    <h1>Enter your password</h1>
    <p class="subtitle">Code verified for <strong><?= e($user['full_name']) ?></strong></p>
  </div>

  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

  <form method="POST" id="passForm">
    <?= csrf_field() ?>
    <label>Password
      <input type="password" name="password" required autofocus autocomplete="current-password">
    </label>
    <button type="submit" class="btn-primary btn-block">Sign In</button>
  </form>

  <div class="login-links">
    <a href="<?= BASE_URL ?>/login.php">Start over</a>
    <a href="<?= BASE_URL ?>/forgot-password.php">Forgot Password</a>
  </div>
</div>
</body>
</html>
