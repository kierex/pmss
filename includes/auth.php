<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/csrf.php';

function start_secure_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('PMSMSID');
    session_start();
}

function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}

function require_login(): void {
    start_secure_session();
    if (!is_logged_in()) {
        redirect(BASE_URL . '/login.php');
    }
    // Session timeout
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > session_timeout()) {
        session_unset();
        session_destroy();
        redirect(BASE_URL . '/login.php?timeout=1');
    }
    $_SESSION['last_activity'] = time();
}

function require_role(array $roles): void {
    require_login();
    if (!in_array((int)$_SESSION['role_id'], $roles, true)) {
        while (ob_get_level() > 0) ob_end_clean();
        http_response_code(403);
        die('Access denied.');
    }
}

function require_super_admin(): void {
    require_role([1]);
}

function current_user(): ?array {
    if (!is_logged_in()) return null;
    $stmt = db()->prepare("
        SELECT u.*, r.role_name, m.municipality_name
        FROM users u
        JOIN roles r ON r.id = u.role_id
        LEFT JOIN municipalities m ON m.id = u.municipality_id
        WHERE u.id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

/**
 * Assert the given municipality_id is accessible.
 * Super admin: any. Others: only their own.
 */
function assert_municipality_access(int $mid): void {
    if ((int)$_SESSION['role_id'] === 1) return;
    if ((int)$_SESSION['municipality_id'] !== $mid) {
        http_response_code(403);
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            json_response(['error' => 'Access denied for this municipality.'], 403);
        }
        die('Access denied for this municipality.');
    }
}

function check_account_status(): void {
    $stmt = db()->prepare("SELECT status FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $row = $stmt->fetch();
    if (!$row || $row['status'] !== 'active') {
        session_unset();
        session_destroy();
        redirect(BASE_URL . '/login.php?inactive=1');
    }
}