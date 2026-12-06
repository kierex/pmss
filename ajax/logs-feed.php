<?php
/**
 * Live log feed (polled by assets/js/app.js).
 * Returns only rows newer than ?after=<id>. Authorization is enforced here:
 *  - audit / security / backups : Super Administrator only
 *  - activity                   : any signed-in user, scoped to their own municipality
 * It never refreshes the session's last_activity, so polling cannot keep an idle session alive.
 */
require_once __DIR__ . '/../includes/init.php';
header('Cache-Control: no-store');

if (!is_logged_in()) json_response(['error' => 'Not authenticated'], 401);
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > session_timeout()) {
    json_response(['error' => 'Session expired'], 401);
}

$userId  = (int)$_SESSION['user_id'];
$isSuper = is_super_admin();
$mid     = effective_municipality_id();
$type    = $_GET['type'] ?? '';
$after   = max(0, (int)($_GET['after'] ?? 0));

// Release the session lock so polling never blocks other requests
session_write_close();

$st = db()->prepare("SELECT status FROM users WHERE id = ?");
$st->execute([$userId]);
$u = $st->fetch();
if (!$u || $u['status'] !== 'active') json_response(['error' => 'Account inactive'], 401);

$rows = [];
switch ($type) {
    case 'audit':
        if (!$isSuper) json_response(['error' => 'Forbidden'], 403);
        $q = db()->prepare("
            SELECT al.id, al.created_at, u.full_name, al.action, al.module, al.details, al.ip_address
            FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
            WHERE al.id > ? ORDER BY al.id ASC LIMIT 100");
        $q->execute([$after]);
        $rows = $q->fetchAll();
        break;

    case 'security':
        if (!$isSuper) json_response(['error' => 'Forbidden'], 403);
        $q = db()->prepare("
            SELECT id, created_at, event_type, user_id, ip_address, details
            FROM security_events WHERE id > ? ORDER BY id ASC LIMIT 100");
        $q->execute([$after]);
        $rows = $q->fetchAll();
        break;

    case 'backups':
        if (!$isSuper) json_response(['error' => 'Forbidden'], 403);
        $q = db()->prepare("
            SELECT bl.id, bl.backup_filename, bl.backup_type, bl.file_size, bl.created_at, u.full_name
            FROM backup_logs bl LEFT JOIN users u ON u.id = bl.created_by
            WHERE bl.id > ? ORDER BY bl.id ASC LIMIT 50");
        $q->execute([$after]);
        $rows = $q->fetchAll();
        break;

    case 'activity':
        $sql = "SELECT al.id, al.created_at, u.full_name, al.action, al.module
                FROM audit_logs al LEFT JOIN users u ON u.id = al.user_id
                WHERE al.id > ?";
        $args = [$after];
        if (!$isSuper) { $sql .= " AND u.municipality_id = ?"; $args[] = (int)$mid; }
        $q = db()->prepare($sql . " ORDER BY al.id ASC LIMIT 50");
        $q->execute($args);
        $rows = $q->fetchAll();
        break;

    default:
        json_response(['error' => 'Unknown feed'], 400);
}

$last = $after;
foreach ($rows as $r) { if ((int)$r['id'] > $last) $last = (int)$r['id']; }
json_response(['rows' => $rows, 'last_id' => $last, 'server_time' => date('c')]);
