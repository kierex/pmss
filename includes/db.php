<?php
require_once __DIR__ . '/../config/config.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            error_log('DB connection failed: ' . $e->getMessage());
            while (ob_get_level() > 0) ob_end_clean();   // discard half-rendered page (message would hide inside <title>)
            if (!headers_sent()) { http_response_code(503); header('Content-Type: text/html; charset=utf-8'); }
            $mysqlCode = (int)($e->errorInfo[1] ?? 0);
            if ($mysqlCode === 1045) {
                $cause = 'The username or password is wrong (DB_USER / DB_PASS).';
            } elseif ($mysqlCode === 1049) {
                $cause = 'The database name is wrong (DB_NAME). Use the full name from your hosting panel.';
            } elseif (in_array($mysqlCode, [2002, 2003, 2005], true)) {
                $cause = 'The database host is wrong or unreachable (DB_HOST).';
            } else {
                $cause = 'Check the four database values against your hosting panel.';
            }
            echo '<!DOCTYPE html><meta charset="utf-8"><title>Database unavailable</title>'
               . '<body style="font-family:Arial,sans-serif;max-width:560px;margin:60px auto;padding:0 16px">'
               . '<h2>Cannot connect to the database</h2>'
               . '<p>' . htmlspecialchars($cause) . '</p>'
               . '<p>Set the values in <code>config/config.php</code>.'
               . ($mysqlCode ? ' Error code: ' . $mysqlCode . '.' : '') . '</p>';
            if (APP_DEBUG) echo '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>';
            echo '</body>';
            exit;
        }
    }
    return $pdo;
}
