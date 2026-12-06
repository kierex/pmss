<?php
require_once __DIR__ . '/includes/auth.php';
start_secure_session();
if (is_logged_in()) audit_log('logout', 'auth', $_SESSION['user_id'], 'User logged out');
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
redirect(BASE_URL . '/login.php');