<?php
require_once __DIR__ . '/../includes/init.php';
require_super_admin();

$file = basename($_GET['file'] ?? '');
if ($file === '' || !preg_match('/^market_stall_backup_[\w\-]+\.sql$/', $file)) {
    http_response_code(400); die('Invalid filename.');
}
$path = BACKUP_DIR . $file;
if (!is_file($path)) { http_response_code(404); die('File not found.'); }

audit_log('backup_download', 'backups', null, "Downloaded $file");

header('Content-Type: application/sql');
header('Content-Disposition: attachment; filename="' . $file . '"');
header('Content-Length: ' . filesize($path));
readfile($path);
exit;