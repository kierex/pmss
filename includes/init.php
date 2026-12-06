<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/recaptcha.php';
require_once __DIR__ . '/crud.php';
require_once __DIR__ . '/backup.php';

// Secure session config (single place: start_secure_session in auth.php)
start_secure_session();

if (!empty($_SESSION['user_id'])) {
    run_migrations();   // no-op once the schema is current
}

// Automatic Saturday backup check (super admin only, at most once per session per week)
if (!empty($_SESSION['user_id']) && is_super_admin()) {
    maybe_run_saturday_backup();
}
