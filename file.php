<?php
/**
 * Login-protected download of a tenant's uploaded Valid ID / Business Permit.
 * Files in /uploads can no longer be fetched directly (uploads/.htaccess denies it); they are only
 * served here, after the user is signed in, active, and allowed to see that tenant's municipality.
 */
require_once __DIR__ . '/includes/init.php';
require_login();
check_account_status();

$tid  = ctype_digit((string)($_GET['t'] ?? '')) ? (int)$_GET['t'] : 0;
$kind = $_GET['f'] ?? '';
$cols = ['id' => 'valid_id', 'permit' => 'business_permit'];
if (!$tid || !isset($cols[$kind])) { http_response_code(400); die('Bad request.'); }
$col = $cols[$kind];

$stmt = db()->prepare("SELECT municipality_id, `$col` AS fname FROM tenants WHERE id = ?");
$stmt->execute([$tid]);
$row = $stmt->fetch();
if (!$row || empty($row['fname'])) { http_response_code(404); die('File not found.'); }
assert_municipality_access((int)$row['municipality_id']);

$name = basename((string)$row['fname']);
$ext  = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];
$base = realpath(UPLOAD_DIR);
$path = realpath(UPLOAD_DIR . $name);
if (!isset($types[$ext]) || !$base || !$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404); die('File not found.');
}

audit_log('view_document', 'tenants', $tid, 'Opened ' . $col);

while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="tenant-' . $tid . '-' . $kind . '.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');
readfile($path);
exit;
