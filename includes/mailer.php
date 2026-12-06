<?php
require_once __DIR__ . '/../config/config.php';

/**
 * Minimal SMTP mailer (no external library required).
 * Supports STARTTLS/SSL on port 587/465.
 */
function send_smtp_mail(string $to, string $subject, string $htmlBody): bool {
    $cfg  = smtp_config();
    $host = $cfg['host'];
    $port = $cfg['port'];
    $user = $cfg['user'];
    $pass = $cfg['pass'];
    $enc  = $cfg['enc']; // tls | ssl | none
    $from = $user;
    $fromName = $cfg['from_name'];
    $GLOBALS['smtp_last_error'] = '';

    $transport = ($enc === 'ssl') ? 'ssl://' : '';
    $fp = @stream_socket_client("{$transport}{$host}:{$port}", $errno, $errstr, 15);
    if (!$fp) { $GLOBALS['smtp_last_error'] = "Cannot connect to $host:$port ($errstr)"; error_log($GLOBALS['smtp_last_error']); return false; }

    stream_set_timeout($fp, 15);

    $read = function() use ($fp) {
        $data = '';
        while ($line = fgets($fp, 515)) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function($c) use ($fp, $read) {
        fwrite($fp, $c . "\r\n");
        return $read();
    };

    $read(); // banner
    $cmd("EHLO " . ($_SERVER['SERVER_NAME'] ?? 'localhost'));

    if ($enc === 'tls') {
        $cmd("STARTTLS");
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $GLOBALS['smtp_last_error'] = 'STARTTLS failed'; error_log('SMTP STARTTLS failed'); fclose($fp); return false;
        }
        $cmd("EHLO " . ($_SERVER['SERVER_NAME'] ?? 'localhost'));
    }

    if ($user && $pass) {
        $cmd("AUTH LOGIN");
        $cmd(base64_encode($user));
        $r = $cmd(base64_encode($pass));
        if (strpos($r, '235') === false) { $GLOBALS['smtp_last_error'] = 'Authentication failed (check username / App Password)'; error_log('SMTP auth failed'); fclose($fp); return false; }
    }

    $cmd("MAIL FROM:<{$from}>");
    $cmd("RCPT TO:<{$to}>");
    $cmd("DATA");

    $headers  = "From: {$fromName} <{$from}>\r\n";
    $headers .= "To: <{$to}>\r\n";
    $headers .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "Content-Transfer-Encoding: base64\r\n";

    $body = chunk_split(base64_encode($htmlBody));

    fwrite($fp, $headers . "\r\n" . $body . "\r\n.\r\n");
    $r = $read();
    $cmd("QUIT");
    fclose($fp);

    return strpos($r, '250') !== false;
}

function send_otp_email(string $to, string $otp, string $purpose): bool {
    $subject = app_name() . ' — Your OTP Code';
    $body = "<div style='font-family:Arial,sans-serif;max-width:500px;margin:auto;padding:20px;border:1px solid #e0e0e0;border-radius:8px'>
        <h2 style='color:#1a4a7a'>" . htmlspecialchars(app_name()) . "</h2>
        <p>Your one-time password for <strong>" . htmlspecialchars($purpose) . "</strong> is:</p>
        <p style='font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;background:#f4f6f9;padding:15px;border-radius:6px'>" . htmlspecialchars($otp) . "</p>
        <p>This code expires in " . otp_expiry_minutes() . " minutes. If you did not request this, please ignore this email.</p>
        <p style='color:#888;font-size:12px'>Do not share this code with anyone.</p>
    </div>";
    return send_smtp_mail($to, $subject, $body);
}

function send_password_reset_notice(string $to): void {
    $body = "<p>Your password was successfully reset. If this was not you, contact the administrator immediately.</p>";
    send_smtp_mail($to, app_name() . ' — Password Reset', $body);
}