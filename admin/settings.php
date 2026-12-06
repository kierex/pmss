<?php
require_once __DIR__ . '/../includes/header.php';
require_super_admin();

function save_setting(string $key, string $value): void {
    db()->prepare("
        INSERT INTO system_settings (setting_name, setting_value, updated_at) VALUES (?,?,NOW())
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=NOW()
    ")->execute([$key, $value]);
}
function clamp_int($v, int $min, int $max): string {
    return (string)max($min, min($max, (int)$v));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save';

    if ($action === 'test_email') {
        $to = $_SESSION['email'] ?? '';
        if ($to === '') {
            $row = db()->prepare("SELECT email FROM users WHERE id = ?");
            $row->execute([$_SESSION['user_id']]);
            $to = (string)$row->fetchColumn();
        }
        $ok = $to !== '' && send_smtp_mail($to, app_name() . ' — SMTP test', '<p>SMTP is configured correctly. This is a test message.</p>');
        audit_log('smtp_test', 'settings', null, $ok ? 'Test email sent' : 'Test email failed');
        if ($ok) flash('success', 'Test email sent to ' . $to . '.');
        else flash('danger', 'Test email failed: ' . ($GLOBALS['smtp_last_error'] ?: 'unknown error') . '.');
        redirect(BASE_URL . '/admin/settings.php');
    }

    try {
        $errors = [];
        $email = trim($_POST['notification_email'] ?? '');
        if ($email !== '' && !validate_email($email)) $errors[] = 'Notification email is invalid.';
        $enc = $_POST['smtp_encryption'] ?? 'tls';
        if (!in_array($enc, ['tls', 'ssl', 'none'], true)) $errors[] = 'Invalid SMTP encryption.';
        $thr = (float)($_POST['recaptcha_threshold'] ?? 0.5);
        if ($thr < 0 || $thr > 1) $errors[] = 'reCAPTCHA threshold must be between 0 and 1.';
        $name = trim($_POST['system_name'] ?? '');
        if ($name === '') $errors[] = 'System name is required.';

        // reCAPTCHA needs BOTH keys or NEITHER. A site key without its secret (or the reverse)
        // would make every sign-in fail, so refuse to save that combination.
        $rcSiteNew   = trim($_POST['recaptcha_site_key'] ?? '');
        $rcSecretNew = (string)($_POST['recaptcha_secret_key'] ?? '');
        $rcSecretFinal = !empty($_POST['clear_recaptcha_secret']) ? ''
                       : ($rcSecretNew !== '' ? $rcSecretNew : recaptcha_status()['secret']);
        if (($rcSiteNew === '') !== ($rcSecretFinal === '')) {
            $errors[] = 'reCAPTCHA: enter both the site key and the secret key, or clear both to turn reCAPTCHA off.';
        }

        if ($errors) {
            flash('danger', implode(' ', $errors));
        } else {
            save_setting('system_name', $name);
            save_setting('system_description', trim($_POST['system_description'] ?? ''));
            save_setting('session_timeout_seconds', (string)((int)clamp_int($_POST['session_timeout_minutes'] ?? 30, 1, 480) * 60));
            save_setting('login_max_attempts', clamp_int($_POST['login_max_attempts'] ?? 5, 1, 50));
            save_setting('login_lockout_minutes', clamp_int($_POST['login_lockout_minutes'] ?? 15, 1, 1440));
            save_setting('otp_expiry_minutes', clamp_int($_POST['otp_expiry_minutes'] ?? 10, 1, 120));
            save_setting('otp_max_attempts', clamp_int($_POST['otp_max_attempts'] ?? 5, 1, 20));
            save_setting('otp_resend_cooldown', clamp_int($_POST['otp_resend_cooldown'] ?? 60, 0, 3600));
            save_setting('recaptcha_site_key', $rcSiteNew);
            save_setting('recaptcha_threshold', (string)$thr);
            save_setting('smtp_host', trim($_POST['smtp_host'] ?? ''));
            save_setting('smtp_port', clamp_int($_POST['smtp_port'] ?? 587, 1, 65535));
            save_setting('smtp_encryption', $enc);
            save_setting('smtp_username', trim($_POST['smtp_username'] ?? ''));
            save_setting('smtp_from_name', trim($_POST['smtp_from_name'] ?? ''));
            save_setting('backup_auto_enabled', !empty($_POST['backup_auto_enabled']) ? '1' : '0');
            save_setting('notification_email', $email);

            // Secrets: blank = keep current; tick "clear" to remove; otherwise encrypt and store
            foreach (['smtp_password' => 'clear_smtp_password', 'recaptcha_secret_key' => 'clear_recaptcha_secret'] as $field => $clearBox) {
                $val = (string)($_POST[$field] ?? '');
                if (!empty($_POST[$clearBox])) save_setting($field, '');
                elseif ($val !== '') save_setting($field, encrypt_secret($val));
            }
            audit_log('update_settings', 'settings', null, 'System settings updated');
            flash('success', 'Settings saved.');
        }
    } catch (Throwable $e) {
        error_log('Settings save failed: ' . $e->getMessage());
        flash('danger', 'Could not save settings: ' . ($e instanceof RuntimeException ? $e->getMessage() : 'database error.'));
    }
    redirect(BASE_URL . '/admin/settings.php');
}

$smtp = smtp_config();
$smtpPassSet  = smtp_is_configured();
$rcStatus = recaptcha_status();
$recapSecretSet = $rcStatus['secret'] !== '';
?>
<h1 class="page-title">System Settings</h1>
<p class="page-sub">Changes apply immediately. Secrets are stored encrypted (key file: <code>config/app.key</code>, independent of the database password) and are never shown again. Keep that file with your backups.</p>

<form method="POST">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">

  <div class="panel">
    <h3>General</h3>
    <label>System Name <input name="system_name" required value="<?= e(app_name()) ?>"></label>
    <label>System Description <textarea name="system_description"><?= e(app_setting('system_description', '')) ?></textarea></label>
  </div>

  <div class="panel">
    <h3>Security</h3>
    <div class="form-grid">
      <label>Session Timeout (minutes) <input type="number" name="session_timeout_minutes" min="1" max="480" value="<?= (int)(session_timeout() / 60) ?>"></label>
      <label>Max Login Attempts <input type="number" name="login_max_attempts" min="1" max="50" value="<?= max_login_attempts() ?>"></label>
      <label>Login Lockout (minutes) <input type="number" name="login_lockout_minutes" min="1" max="1440" value="<?= (int)(login_lockout_seconds() / 60) ?>"></label>
      <label>OTP Expiry (minutes) <input type="number" name="otp_expiry_minutes" min="1" max="120" value="<?= otp_expiry_minutes() ?>"></label>
      <label>OTP Max Attempts <input type="number" name="otp_max_attempts" min="1" max="20" value="<?= otp_max_attempts() ?>"></label>
      <label>OTP Resend Cooldown (seconds) <input type="number" name="otp_resend_cooldown" min="0" max="3600" value="<?= otp_resend_cooldown() ?>"></label>
    </div>
  </div>

  <div class="panel">
    <h3>Google reCAPTCHA v3</h3>
    <p class="page-sub" style="margin-top:0">Status:
      <?php if ($rcStatus['state'] === 'on'): ?><span class="badge badge-success">active</span> Sign-in and password reset are protected.
      <?php elseif ($rcStatus['state'] === 'incomplete'): ?><span class="badge badge-danger">incomplete</span> Enter both keys below, or sign-in will be blocked.
      <?php else: ?><span class="badge badge-secondary">off</span> Enter both keys to turn it on.<?php endif; ?>
    </p>
    <p class="page-sub" style="margin-top:0">Create a <strong>reCAPTCHA v3</strong> key pair at google.com/recaptcha/admin and add this site's domain to it.</p>
    <div class="form-grid">
      <label>Site Key (public) <input name="recaptcha_site_key" value="<?= e($rcStatus['site']) ?>" autocomplete="off"></label>
      <label>Score Threshold (0 – 1) <input type="number" step="0.1" min="0" max="1" name="recaptcha_threshold" value="<?= e(recaptcha_threshold()) ?>"></label>
    </div>
    <label>Secret Key <?= $recapSecretSet ? '<span class="badge badge-success">configured</span>' : '<span class="badge badge-secondary">not set</span>' ?>
      <input type="password" name="recaptcha_secret_key" placeholder="Leave blank to keep the current secret" autocomplete="new-password"></label>
    <label class="inline-check"><input type="checkbox" name="clear_recaptcha_secret" value="1"> Remove stored secret</label>
  </div>

  <div class="panel">
    <h3>Email (SMTP)</h3>
    <div class="form-grid">
      <label>SMTP Host <input name="smtp_host" value="<?= e($smtp['host']) ?>"></label>
      <label>SMTP Port <input type="number" name="smtp_port" min="1" max="65535" value="<?= (int)$smtp['port'] ?>"></label>
      <label>Encryption
        <select name="smtp_encryption">
          <?php foreach (['tls' => 'TLS / STARTTLS (587)', 'ssl' => 'SSL (465)', 'none' => 'None'] as $k => $v): ?>
            <option value="<?= $k ?>" <?= $smtp['enc'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Username / Sender Email <input name="smtp_username" value="<?= e($smtp['user']) ?>" autocomplete="off"></label>
      <label>From Name <input name="smtp_from_name" value="<?= e($smtp['from_name']) ?>"></label>
    </div>
    <label>Password / Gmail App Password <?= $smtpPassSet ? '<span class="badge badge-success">configured</span>' : '<span class="badge badge-secondary">not set</span>' ?>
      <input type="password" name="smtp_password" placeholder="Leave blank to keep the current password" autocomplete="new-password"></label>
    <label class="inline-check"><input type="checkbox" name="clear_smtp_password" value="1"> Remove stored password</label>
    <p class="page-sub">For Gmail use an App Password (Google Account &rarr; Security &rarr; 2-Step Verification &rarr; App passwords), not your normal password.</p>
  </div>

  <div class="panel">
    <h3>Backups &amp; Notifications</h3>
    <label class="inline-check"><input type="checkbox" name="backup_auto_enabled" value="1" <?= (string)app_setting('backup_auto_enabled', '1') === '0' ? '' : 'checked' ?>> Enable automatic Saturday backup</label>
    <label>Notification Email (receives a notice when a new administrator account is created)
      <input type="email" name="notification_email" value="<?= e(app_setting('notification_email', '')) ?>"></label>
  </div>

  <button class="btn-primary">Save Settings</button>
</form>

<form method="POST" class="panel" style="margin-top:1rem">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="test_email">
  <h3>Test Email</h3>
  <p class="page-sub">Sends a test message to your own account email using the <strong>saved</strong> SMTP settings. Save first, then test.</p>
  <button class="btn-secondary">Send Test Email</button>
</form>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
