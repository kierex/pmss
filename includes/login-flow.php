<?php
/**
 * Three-step sign-in: (1) username + reCAPTCHA  (2) real emailed 6-digit code  (3) password.
 * A user cannot reach the password step without a valid code, and cannot sign in directly.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';

/** Too many failed attempts from this IP recently? */
function login_too_many_failures(): bool {
    $stmt = db()->prepare("SELECT COUNT(*) FROM security_events WHERE event_type = 'failed_login' AND ip_address = ? AND created_at > (NOW() - INTERVAL ? SECOND)");
    $stmt->execute([$_SERVER['REMOTE_ADDR'] ?? '', login_lockout_seconds()]);
    return (int)$stmt->fetchColumn() >= max_login_attempts();
}

/**
 * Create a new 6-digit sign-in code and email it.
 * Returns ['ok' => bool, 'error' => ?string]. Uses the database clock for cooldown and expiry.
 */
function login_issue_otp(array $user): array {
    if (empty($user['email'])) {
        return ['ok' => false, 'error' => 'This account has no email address. Ask the administrator to add one.'];
    }
    $stmt = db()->prepare("SELECT UNIX_TIMESTAMP(created_at) AS ts, UNIX_TIMESTAMP(NOW()) AS now FROM otp_codes WHERE user_id = ? AND purpose = 'login' ORDER BY created_at DESC LIMIT 1");
    $stmt->execute([$user['id']]);
    $last = $stmt->fetch();
    if ($last && ((int)$last['now'] - (int)$last['ts']) < otp_resend_cooldown()) {
        return ['ok' => false, 'error' => 'Please wait a moment before requesting another code.'];
    }
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db()->prepare("UPDATE otp_codes SET used = 1 WHERE user_id = ? AND purpose = 'login' AND used = 0")->execute([$user['id']]);
    db()->prepare("INSERT INTO otp_codes (user_id, email, otp_hash, purpose, expires_at) VALUES (?, ?, ?, 'login', DATE_ADD(NOW(), INTERVAL ? MINUTE))")
        ->execute([$user['id'], $user['email'], password_hash($otp, PASSWORD_DEFAULT), otp_expiry_minutes()]);
    $otpId = (int)db()->lastInsertId();
    if (!send_otp_email($user['email'], $otp, 'Sign In')) {
        // The code never reached the user: remove it so the failed send does not start the resend cooldown
        db()->prepare("DELETE FROM otp_codes WHERE id = ?")->execute([$otpId]);
        error_log('Sign-in code email failed for user ' . $user['id'] . '. Check the SMTP settings.');
        $msg = smtp_is_configured()
            ? 'We could not send the code right now. Please try again in a moment.'
            : 'Email sending is not set up yet, so sign-in codes cannot be sent. The site owner must enter the Gmail address and App Password in config.php (SMTP_USERNAME and SMTP_PASSWORD).';
        return ['ok' => false, 'error' => $msg];
    }
    security_event('otp_requested', $user['id'], 'Sign-in code sent');
    return ['ok' => true, 'error' => null];
}

/** Final step: start the signed-in session. Called only after code AND password succeed. */
function login_complete(array $user): void {
    session_regenerate_id(true);
    unset($_SESSION['login_step']);
    $_SESSION['user_id']        = (int)$user['id'];
    $_SESSION['role_id']        = (int)$user['role_id'];
    $_SESSION['municipality_id'] = $user['municipality_id'] !== null ? (int)$user['municipality_id'] : null;
    $_SESSION['full_name']      = $user['full_name'];
    $_SESSION['last_activity']  = time();
    db()->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
    audit_log('login', 'auth', $user['id'], 'Successful sign-in (code and password)');
    redirect(BASE_URL . '/dashboard.php');
}

/** a***@gmail.com style hint so the user knows where the code went. */
function mask_email(string $email): string {
    $parts = explode('@', $email, 2);
    $user  = $parts[0] ?? '';
    $host  = $parts[1] ?? '';
    return substr($user, 0, 1) . str_repeat('•', max(2, strlen($user) - 1)) . '@' . $host;
}

/** Pie-chart countdown (donut). $remaining seconds left, $total seconds of validity. */
function otp_pie_html(int $remaining, int $total): string {
    $remaining = max(0, $remaining);
    $total     = max(1, $total);
    $pct       = (int)round($remaining / $total * 100);
    $script = '(function(){'
        . 'var el=document.getElementById("otpPie");if(!el)return;'
        . 'var left=parseInt(el.getAttribute("data-remaining"),10)||0;'
        . 'var total=parseInt(el.getAttribute("data-total"),10)||1;'
        . 'var t=document.getElementById("otpTime"),lab=document.getElementById("otpLabel");'
        . 'function fmt(s){var m=Math.floor(s/60),r=s%60;return m+":"+(r<10?"0":"")+r;}'
        . 'function tick(){'
        . 'if(left<=0){t.textContent="0:00";lab.textContent="expired";el.style.setProperty("--p",0);'
        . 'var b=document.querySelector("#otpForm button[name=verify]");if(b){b.disabled=true;}return false;}'
        . 't.textContent=fmt(left);el.style.setProperty("--p",Math.round(left/total*100));return true;}'
        . 'tick();var iv=setInterval(function(){left--;if(!tick())clearInterval(iv);},1000);'
        . '})();';
    return '<div class="otp-pie" id="otpPie" data-remaining="' . $remaining . '" data-total="' . $total . '" style="--p:' . $pct . '">'
        . '<div class="otp-pie-face"><strong id="otpTime">' . sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60) . '</strong>'
        . '<span id="otpLabel">remaining</span></div></div>'
        . '<script>' . $script . '</script>';
}
