<?php
/**
 * Central configuration file for Public Market Stall Management System.
 * NEVER expose secrets to the browser.
 * 
 * IMPORTANT: Edit the values below to match your environment before deploying.
 * For local development, you can use a local MySQL/MariaDB database.
 * For production (InfinityFree, etc.), use the credentials from your hosting panel.
 */

// ═══════════════════════════════════════════════════════════════
// DATABASE CONFIGURATION
// ═══════════════════════════════════════════════════════════════
// LOCAL DEVELOPMENT (XAMPP/WAMP/MAMP):
// define('DB_HOST', 'localhost');
// define('DB_NAME', 'msms_db');
// define('DB_USER', 'root');
// define('DB_PASS', '');
// 
// INFINITYFREE / SHARED HOSTING:
// Get these from your hosting control panel (MySQL Databases section)
// define('DB_HOST', 'sqlXXX.infinityfree.com');
// define('DB_NAME', 'if0_XXXXXXXX_dbname');
// define('DB_USER', 'if0_XXXXXXXX');
// define('DB_PASS', 'your_database_password');

define('DB_HOST', 'localhost');
define('DB_NAME', 'msms_db');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ═══════════════════════════════════════════════════════════════
// SMTP CONFIGURATION (for OTP emails, password resets, notifications)
// ═══════════════════════════════════════════════════════════════
// GMAIL SETUP:
// 1. Enable 2-Factor Authentication on your Google account
// 2. Generate an App Password: Google Account → Security → App Passwords
// 3. Use the 16-character App Password (NOT your regular password)

define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'your_email@gmail.com');
define('SMTP_PASSWORD', 'your_gmail_app_password'); // Gmail App Password, NOT account password
define('SMTP_ENCRYPTION', 'tls');
define('SMTP_FROM_NAME', 'Public Market Stall Management System');

// ═══════════════════════════════════════════════════════════════
// reCAPTCHA v3 CONFIGURATION (for login protection)
// ═══════════════════════════════════════════════════════════════
// Get keys from: https://www.google.com/recaptcha/admin/create
// Select "reCAPTCHA v3" and add your domain(s)

define('RECAPTCHA_SITE_KEY', 'your_site_key');
define('RECAPTCHA_SECRET_KEY', 'your_secret_key');
define('RECAPTCHA_SCORE_THRESHOLD', 0.5);

// ═══════════════════════════════════════════════════════════════
// APPLICATION SETTINGS
// ═══════════════════════════════════════════════════════════════

// BASE_URL is auto-detected (works on localhost and on hosting).
// To force it, replace the block with: define('BASE_URL', 'https://yourdomain.com/msms');
$__https   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
          || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
$__host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$__norm    = function ($p) { return rtrim(str_replace('\\', '/', (string)$p), '/'); };
$__docroot = $__norm(isset($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : '');
$__app     = $__norm(realpath(__DIR__ . '/..'));
$__path    = ($__docroot !== '' && strpos($__app, $__docroot) === 0) ? substr($__app, strlen($__docroot)) : '';
define('BASE_URL', rtrim(($__https ? 'https' : 'http') . '://' . $__host . $__path, '/'));
define('APP_NAME', 'Public Market Stall Management System');
define('APP_SUBTITLE', 'Madridejos • Bantayan • Santa Fe');

// ═══════════════════════════════════════════════════════════════
// SECURITY SETTINGS
// ═══════════════════════════════════════════════════════════════

define('SESSION_TIMEOUT', 1800);       // 30 minutes
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_SECONDS', 900);  // 15 minutes
define('OTP_EXPIRY_MINUTES', 10);
define('OTP_MAX_ATTEMPTS', 5);
define('OTP_RESEND_COOLDOWN', 60);

// ═══════════════════════════════════════════════════════════════
// FILE PATHS
// ═══════════════════════════════════════════════════════════════

define('BACKUP_DIR', __DIR__ . '/../backups/');
define('UPLOAD_DIR', __DIR__ . '/../uploads/');

// ═══════════════════════════════════════════════════════════════
// ERROR HANDLING
// ═══════════════════════════════════════════════════════════════

define('APP_DEBUG', true); // Set to false in production

if (APP_DEBUG) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(0);
}

date_default_timezone_set('Asia/Manila');

// ═══════════════════════════════════════════════════════════════
// FRIENDLY ERROR HANDLER
// ═══════════════════════════════════════════════════════════════

set_exception_handler(function ($e) {
    error_log('Uncaught: ' . $e->getMessage());
    while (ob_get_level() > 0) ob_end_clean();
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    $hint = 'An unexpected error occurred. Please try again later.';
    if ($e instanceof PDOException) {
        $code = (string)$e->getCode();
        if ($code === '42S02') {
            $hint = 'The database tables are missing. Import database/schema.sql in your hosting control panel.';
        } elseif ($code === '1045' || $code === '1049' || $code === '2002') {
            $hint = 'Cannot connect to the database. Check DB_HOST, DB_NAME, DB_USER and DB_PASS in <code>config/config.php</code>.';
        }
    }
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Error</title>'
       . '<body style="font-family:Arial,sans-serif;max-width:560px;margin:60px auto;padding:0 16px">'
       . '<h2>Something went wrong</h2><p>' . $hint . '</p>';
    if (APP_DEBUG) echo '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>';
    echo '</body>';
    exit;
});