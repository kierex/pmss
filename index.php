<?php
require_once __DIR__ . '/includes/init.php';

// If the user is logged in, go to dashboard. Otherwise, go to login.
redirect(BASE_URL . (is_logged_in() ? '/dashboard.php' : '/login.php'));
