<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

start_secure_session();
if (!is_logged_in()) json_response(['error' => 'Not authenticated'], 401);
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > session_timeout()) {
    session_unset();
    session_destroy();
    json_response(['error' => 'Session expired. Please sign in again.'], 401);
}
$_SESSION['last_activity'] = time();
check_account_status();

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$text  = strtolower(trim($input['command'] ?? ''));
if ($text === '') json_response(['error' => 'Empty command'], 400);

$mid = effective_municipality_id();
$muniScope = $mid !== null ? " AND mk.municipality_id = ? " : "";
$muniParam = $mid !== null ? [$mid] : [];

$pdo = db();

// Determine if user mentions another municipality (blocked for admins)
$muniNames = ['madridejos'=>1,'bantayan'=>2,'santa fe'=>3];
foreach ($muniNames as $name => $id) {
    if (strpos($text, $name) !== false && (int)$_SESSION['role_id'] !== 1) {
        if ((int)$_SESSION['municipality_id'] !== $id) {
            json_response([
                'answer' => "You are not authorized to access $name municipality records.",
                'navigate' => null
            ]);
        }
    }
}

// Navigation
if (preg_match('/open\s+(dashboard|stalls|tenants|payments|reports|assignments|rental bills)/', $text, $m)) {
    $map = [
        'dashboard'=>'/dashboard.php', 'stalls'=>'/stalls.php', 'tenants'=>'/tenants.php',
        'payments'=>'/payments.php', 'reports'=>'/reports.php',
        'assignments'=>'/assignments.php', 'rental bills'=>'/rental-bills.php',
    ];
    $page = $m[1];
    audit_log('voice_navigate', 'voice', null, "Navigated to $page");
    json_response(['answer' => "Opening $page.", 'navigate' => BASE_URL . $map[$page]]);
}

// System information
if (strpos($text, 'this system') !== false || strpos($text, 'what is this') !== false) {
    json_response(['answer' => 'This is the Web-Based Public Market Stall Management System for Madridejos, Bantayan, and Santa Fe.', 'navigate'=>null]);
}
if (strpos($text, 'purpose') !== false) {
    json_response(['answer' => 'The purpose of this system is to manage public market stalls, tenants, rental payments, occupancy, reports, and market information for Madridejos, Bantayan, and Santa Fe.', 'navigate'=>null]);
}
if (strpos($text, 'features') !== false) {
    json_response(['answer' => 'Features: stall management, tenant management, assignments, rental bills, payments, reports, voice assistant, backups, audit logs, and role-based municipality restrictions.', 'navigate'=>null]);
}
if (strpos($text, 'municipalities') !== false) {
    json_response(['answer' => 'The municipalities covered are Madridejos, Bantayan, and Santa Fe.', 'navigate'=>null]);
}

// Statistics queries
function stat_answer(PDO $pdo, string $sql, array $params): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

if (strpos($text, 'available') !== false && strpos($text, 'stall') !== false) {
    $n = stat_answer($pdo,
        "SELECT COUNT(*) FROM stalls s JOIN markets mk ON mk.id=s.market_id WHERE s.status='Available' $muniScope",
        $muniParam);
    json_response(['answer' => "There are $n available stalls.", 'navigate'=>null]);
}
if (strpos($text, 'occupied') !== false && strpos($text, 'stall') !== false) {
    $n = stat_answer($pdo,
        "SELECT COUNT(*) FROM stalls s JOIN markets mk ON mk.id=s.market_id WHERE s.status='Occupied' $muniScope",
        $muniParam);
    json_response(['answer' => "There are $n occupied stalls.", 'navigate'=>null]);
}
if (strpos($text, 'maintenance') !== false) {
    $n = stat_answer($pdo,
        "SELECT COUNT(*) FROM stalls s JOIN markets mk ON mk.id=s.market_id WHERE s.status='Maintenance' $muniScope",
        $muniParam);
    json_response(['answer' => "There are $n stalls in maintenance.", 'navigate'=>null]);
}
if (strpos($text, 'how many tenants') !== false || (strpos($text, 'tenants') !== false && strpos($text, 'how') !== false)) {
    $n = stat_answer($pdo,
        "SELECT COUNT(*) FROM tenants t WHERE t.status='Active' " . ($mid !== null ? "AND t.municipality_id=?" : ""),
        $muniParam);
    json_response(['answer' => "There are $n active tenants.", 'navigate'=>null]);
}
if (strpos($text, 'revenue') !== false) {
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(p.amount),0) FROM payments p
         JOIN stalls s ON s.id=p.stall_id
         JOIN markets mk ON mk.id=s.market_id " . ($mid !== null ? " WHERE mk.municipality_id=?" : "")
    );
    $stmt->execute($muniParam);
    $total = (float)$stmt->fetchColumn();
    json_response(['answer' => 'Total revenue is ₱' . number_format($total, 2) . '.', 'navigate'=>null]);
}
if (strpos($text, 'overdue') !== false) {
    $n = stat_answer($pdo,
        "SELECT COUNT(*) FROM rental_bills rb JOIN stalls s ON s.id=rb.stall_id JOIN markets mk ON mk.id=s.market_id
         WHERE rb.status='Overdue' $muniScope",
        $muniParam);
    json_response(['answer' => "There are $n overdue rental bills.", 'navigate'=>null]);
}

// Stop / start listening
if (strpos($text, 'stop listening') !== false) {
    json_response(['answer' => 'Stopping voice recognition.', 'action'=>'stop']);
}
if (strpos($text, 'start listening') !== false) {
    json_response(['answer' => 'Starting voice recognition.', 'action'=>'start']);
}

json_response(['answer' => "Sorry, I didn't understand that. Try: 'How many available stalls?' or 'Open dashboard'.", 'navigate'=>null]);