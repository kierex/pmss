<?php
require_once __DIR__ . '/db.php';

/* ─── Output escaping ─────────────────────────────────── */
/** URL of a file under /assets with ?v=<modified time>, so browsers never keep serving an old CSS/JS file. */
function asset_url(string $path): string {
    $path = ltrim($path, '/');
    $file = dirname(__DIR__) . '/' . $path;
    $v = is_file($file) ? filemtime($file) : time();
    return BASE_URL . '/' . $path . '?v=' . $v;
}

function e($str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_response($data, int $code = 200) {
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/* ─── Audit logging ───────────────────────────────────── */
function audit_log(string $action, string $module, $recordId = null, string $details = ''): void {
    try {
        $stmt = db()->prepare("
            INSERT INTO audit_logs (user_id, action, module, record_id, ip_address, user_agent, details, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $_SESSION['user_id'] ?? null,
            $action,
            $module,
            $recordId,
            $_SERVER['REMOTE_ADDR'] ?? '',
            substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            $details,
        ]);
    } catch (Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}

function security_event(string $type, ?int $userId, string $details = ''): void {
    try {
        $stmt = db()->prepare("
            INSERT INTO security_events (event_type, user_id, ip_address, details, created_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$type, $userId, $_SERVER['REMOTE_ADDR'] ?? '', $details]);
    } catch (Throwable $e) {
        error_log('Security event failed: ' . $e->getMessage());
    }
}

/* ─── Role helpers ────────────────────────────────────── */
function is_super_admin(): bool {
    return isset($_SESSION['role_id']) && (int)$_SESSION['role_id'] === 1;
}

/* ─── Flash messages ──────────────────────────────────── */
function flash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array {
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ─── Redirect ────────────────────────────────────────── */
function redirect(string $path): void {
    while (ob_get_level() > 0) ob_end_clean();
    header('Location: ' . $path);
    exit;
}

/* ─── Validation ──────────────────────────────────────── */
function validate_email(string $email): bool {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validate_phone(string $phone): bool {
    return preg_match('/^[0-9+\-\s()]{7,20}$/', $phone) === 1;
}

/* ─── Municipality helpers ────────────────────────────── */
function get_municipalities(): array {
    return db()->query("SELECT * FROM municipalities WHERE status='active' ORDER BY id")->fetchAll();
}

/**
 * Returns the municipality_id the user is allowed to access.
 * Super Admin (role_id=1) returns null (means ALL).
 * Everyone else returns their session municipality_id.
 */
function effective_municipality_id(): ?int {
    if (!isset($_SESSION['user_id'])) return null;
    if ((int)$_SESSION['role_id'] === 1) {
        // Super admin may filter by GET municipality_id but ONLY if valid
        if (isset($_GET['municipality_id']) && ctype_digit((string)$_GET['municipality_id'])) {
            $mid = (int)$_GET['municipality_id'];
            $stmt = db()->prepare("SELECT id FROM municipalities WHERE id=?");
            $stmt->execute([$mid]);
            if ($stmt->fetch()) return $mid;
        }
        return null;
    }
    return (int)$_SESSION['municipality_id'];
}

/* ─── File upload safety ──────────────────────────────── */
function safe_upload(array $file, array $allowedExt = ['jpg','jpeg','png','pdf'], int $maxBytes = 5*1024*1024): ?string {
    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) return null;
    if ($file['size'] > $maxBytes) return null;

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) return null;

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMime = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'pdf' => ['application/pdf'],
    ];
    if (!isset($allowedMime[$ext]) || !in_array($mime, $allowedMime[$ext], true)) return null;

    if (!is_dir(UPLOAD_DIR)) @mkdir(UPLOAD_DIR, 0755, true);

    $newName = bin2hex(random_bytes(16)) . '.' . $ext;
    $dest = UPLOAD_DIR . $newName;
    if (!move_uploaded_file($file['tmp_name'], $dest)) return null;

    return $newName;
}

/* ─── Date helpers ────────────────────────────────────── */
function is_saturday(): bool {
    return (int)date('N') === 6;
}

function week_identifier(): string {
    return date('o') . '-W' . date('W');
}

/* ─── System settings (DB-backed, falling back to config.php constants) ─── */
function app_setting(string $name, $default = null) {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query("SELECT setting_name, setting_value FROM system_settings")->fetchAll() as $r) {
                $cache[$r['setting_name']] = $r['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return (isset($cache[$name]) && $cache[$name] !== '') ? $cache[$name] : $default;
}

/**
 * Secrets (SMTP password, reCAPTCHA secret) are stored AES-256-GCM encrypted, so a database
 * backup never contains them in plain text.
 *
 * The key is a random 256-bit value kept in config/app.key (created automatically on first use,
 * blocked from the web by config/.htaccess). It is independent of DB_PASS, so changing the
 * database password no longer breaks the stored secrets. Values encrypted by older versions
 * (key derived from DB_PASS) are still readable and are re-encrypted with the new key on first use.
 * Keep config/app.key with your backups: a database restore on another server needs it.
 */
function app_key_path(): string {
    return __DIR__ . '/../config/app.key';
}
function app_key_bytes(): ?string {
    static $key = false;
    if ($key !== false) return $key;
    $path = app_key_path();
    $read = function () use ($path): ?string {
        $raw = is_file($path) ? trim((string)@file_get_contents($path)) : '';
        return (strlen($raw) === 64 && ctype_xdigit($raw)) ? hex2bin($raw) : null;
    };
    $key = $read();
    if ($key !== null) return $key;
    $hex = bin2hex(random_bytes(32));
    $fh = @fopen($path, 'x');                 // exclusive create: two requests can't overwrite each other
    if ($fh) {
        fwrite($fh, $hex);
        fclose($fh);
        @chmod($path, 0600);
        $key = hex2bin($hex);
        return $key;
    }
    $key = $read();                           // someone else created it a moment ago
    return $key;                              // null = config/ not writable -> legacy key is used
}
function legacy_key_bytes(): string {
    return hash('sha256', DB_PASS . '|' . DB_NAME . '|msms-settings-v1', true);
}
function secret_key_bytes(): string {
    return app_key_bytes() ?? legacy_key_bytes();
}
function encrypt_secret(string $plain): string {
    if ($plain === '') return '';
    if (!function_exists('openssl_encrypt')) throw new RuntimeException('Encryption is not available on this server.');
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', secret_key_bytes(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($ct === false) throw new RuntimeException('Encryption is not available on this server.');
    return 'enc1:' . base64_encode($iv . $tag . $ct);
}
/** @return array{0:string,1:bool} [plaintext, decryptedWithLegacyKey] */
function decrypt_secret_info(?string $stored): array {
    if (!$stored || strpos($stored, 'enc1:') !== 0) return ['', false];
    $raw = base64_decode(substr($stored, 5), true);
    if ($raw === false || strlen($raw) < 29) return ['', false];
    $iv = substr($raw, 0, 12); $tag = substr($raw, 12, 16); $ct = substr($raw, 28);
    $keys = [[secret_key_bytes(), false]];
    if (secret_key_bytes() !== legacy_key_bytes()) $keys[] = [legacy_key_bytes(), true];
    foreach ($keys as [$k, $legacy]) {
        $pt = openssl_decrypt($ct, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag);
        if ($pt !== false) return [$pt, $legacy];
    }
    return ['', false];
}
function decrypt_secret(?string $stored): string {
    return decrypt_secret_info($stored)[0];
}
function secret_setting(string $name, string $default = ''): string {
    [$v, $legacy] = decrypt_secret_info((string)app_setting($name, ''));
    if ($v !== '' && $legacy && app_key_bytes() !== null) {
        try { set_app_setting($name, encrypt_secret($v)); } catch (Throwable $e) { /* keep working with legacy value */ }
    }
    return $v !== '' ? $v : $default;
}

/** Write one system setting (insert or update). */
function set_app_setting(string $key, string $value): void {
    db()->prepare("
        INSERT INTO system_settings (setting_name, setting_value, updated_at) VALUES (?,?,NOW())
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=NOW()
    ")->execute([$key, $value]);
}

function app_name(): string          { return (string)app_setting('system_name', APP_NAME); }
function session_timeout(): int      { return max(60, (int)app_setting('session_timeout_seconds', SESSION_TIMEOUT)); }
function max_login_attempts(): int   { return max(1, (int)app_setting('login_max_attempts', MAX_LOGIN_ATTEMPTS)); }
function login_lockout_seconds(): int{ return max(60, (int)app_setting('login_lockout_minutes', LOGIN_LOCKOUT_SECONDS / 60) * 60); }
function otp_expiry_minutes(): int   { return max(1, (int)app_setting('otp_expiry_minutes', OTP_EXPIRY_MINUTES)); }
function otp_max_attempts(): int     { return max(1, (int)app_setting('otp_max_attempts', OTP_MAX_ATTEMPTS)); }
function otp_resend_cooldown(): int  { return max(0, (int)app_setting('otp_resend_cooldown', OTP_RESEND_COOLDOWN)); }
function recaptcha_site_key(): string   { return (string)app_setting('recaptcha_site_key', RECAPTCHA_SITE_KEY); }
function recaptcha_secret_key(): string { return secret_setting('recaptcha_secret_key', RECAPTCHA_SECRET_KEY); }
function recaptcha_threshold(): float   { return (float)app_setting('recaptcha_threshold', RECAPTCHA_SCORE_THRESHOLD); }

/**
 * Works out whether reCAPTCHA is in use.
 *   state = 'off'        -> no keys at all (placeholders/blank): reCAPTCHA intentionally disabled
 *   state = 'on'         -> both site key and secret key are real: every login/reset must pass it
 *   state = 'incomplete' -> only one of the two is real (or the stored secret cannot be decrypted).
 *                           Treated as a failure, never as "off", so a half-set-up system cannot
 *                           silently drop the check or lock everyone out with a token that can't verify.
 */
function recaptcha_clean_key(string $v, string $placeholder): string {
    $v = trim($v);
    return ($v === '' || $v === $placeholder) ? '' : $v;
}
function recaptcha_status(): array {
    static $status = null;
    if ($status !== null) return $status;
    $site   = recaptcha_clean_key((string)app_setting('recaptcha_site_key', RECAPTCHA_SITE_KEY), 'your_site_key');
    $secret = recaptcha_clean_key(secret_setting('recaptcha_secret_key', RECAPTCHA_SECRET_KEY), 'your_secret_key');
    if ($site === '' && $secret === '')      $state = 'off';
    elseif ($site !== '' && $secret !== '')  $state = 'on';
    else                                     $state = 'incomplete';
    return $status = ['state' => $state, 'site' => $site, 'secret' => $secret];
}
function smtp_config(): array {
    return [
        'host'      => (string)app_setting('smtp_host', SMTP_HOST),
        'port'      => (int)app_setting('smtp_port', SMTP_PORT),
        'user'      => (string)app_setting('smtp_username', SMTP_USERNAME),
        'pass'      => secret_setting('smtp_password', SMTP_PASSWORD),
        'enc'       => strtolower((string)app_setting('smtp_encryption', SMTP_ENCRYPTION)),
        'from_name' => (string)app_setting('smtp_from_name', SMTP_FROM_NAME),
    ];
}

/** True when real (non-placeholder) SMTP credentials are saved, so callers can skip pointless sends. */
function smtp_is_configured(): bool {
    $c = smtp_config();
    $placeholders = ['your_email@gmail.com', 'your_gmail_app_password', 'your_app_password'];
    return $c['host'] !== '' && $c['user'] !== '' && $c['pass'] !== ''
        && !in_array($c['user'], $placeholders, true) && !in_array($c['pass'], $placeholders, true);
}

/* ─── Role permissions (server-side; UI hides buttons, but every POST re-checks) ─── */
// Roles: 1 Super Admin, 2-4 Municipality Admins, 5 Staff / Encoder
function can(string $perm): bool {
    $role = (int)($_SESSION['role_id'] ?? 0);
    if ($role === 1) return true;
    $admins = [2, 3, 4];
    $map = [
        'stalls.manage'      => $admins,
        'markets.manage'     => $admins,
        'assignments.manage' => $admins,
        'bills.manage'       => $admins,
        'tenants.manage'     => [2, 3, 4, 5],
        'payments.record'    => [2, 3, 4, 5],
        'reports.view'       => [2, 3, 4, 5],
    ];
    return isset($map[$perm]) && in_array($role, $map[$perm], true);
}
function require_permission(string $perm): void {
    if (!can($perm)) {
        while (ob_get_level() > 0) ob_end_clean();
        http_response_code(403);
        die('Access denied: your role does not have permission for this action.');
    }
}

/* ─── Search + pagination helpers ─── */
function like_param(string $s): string {
    return '%' . addcslashes(trim($s), '%_\\') . '%';
}
function paginate(int $total, int $perPage = 15): array {
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    return ['total' => $total, 'per' => $perPage, 'pages' => $pages, 'page' => $page, 'offset' => ($page - 1) * $perPage];
}
function pagination_links(array $p): string {
    $out = '<div class="pagination"><span class="pager-info">' . (int)$p['total'] . ' record(s)</span>';
    if ($p['pages'] > 1) {
        $q = $_GET; unset($q['page']);
        $link = function (int $n, string $label, bool $active = false) use ($q) {
            $href = '?' . http_build_query($q + ['page' => $n]);
            return '<a class="page-link' . ($active ? ' active' : '') . '" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
        };
        if ($p['page'] > 1) $out .= $link($p['page'] - 1, '&laquo; Prev');
        for ($i = max(1, $p['page'] - 2); $i <= min($p['pages'], $p['page'] + 2); $i++) {
            $out .= $link($i, (string)$i, $i === $p['page']);
        }
        if ($p['page'] < $p['pages']) $out .= $link($p['page'] + 1, 'Next &raquo;');
    }
    return $out . '</div>';
}


/* ─── Passwords ───────────────────────────────────────── */
/** Returns an error message, or null if the password is acceptable. */
function password_policy_error(string $pw): ?string {
    if (strlen($pw) < 8) return 'Password must be at least 8 characters.';
    if (strlen($pw) > 72) return 'Password must be 72 characters or fewer.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Password must contain at least one letter and one number.';
    return null;
}

/* ─── Lightweight schema upgrades for databases created by older versions ─── */
function run_migrations(): void {
    if ((int)app_setting('schema_version', 1) >= 2) return;
    try {
        $has = db()->query("SHOW COLUMNS FROM users LIKE 'must_change_password'")->fetch();
        if (!$has) {
            db()->exec("ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0");
        }
        set_app_setting('schema_version', '2');
    } catch (Throwable $e) {
        error_log('Migration failed: ' . $e->getMessage());
    }
}

/* ─── Overdue bills: unpaid / partially paid bills past their due date ─── */
function refresh_overdue_bills(bool $force = false): void {
    $hour = date('Y-m-d H');
    if (!$force && ($_SESSION['overdue_checked'] ?? '') === $hour) return;
    try {
        db()->exec("UPDATE rental_bills SET status='Overdue' WHERE status IN ('Unpaid','Partially Paid') AND due_date < CURDATE()");
        $_SESSION['overdue_checked'] = $hour;
    } catch (Throwable $e) {
        error_log('Overdue refresh failed: ' . $e->getMessage());
    }
}
