<?php
ob_start(); // pages POST/redirect after this file prints HTML
require_once __DIR__ . '/init.php';

require_login();
check_account_status();
refresh_overdue_bills();

$user = current_user();
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$roleId = (int)$_SESSION['role_id'];
$isSuper = $roleId === 1;

// Accounts created with a temporary password must choose their own before using anything else
if (!empty($user['must_change_password']) && $currentPage !== 'profile') {
    redirect(BASE_URL . '/profile.php?force=1');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e(app_name()) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>">
<?php if (!empty($useChartJs)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<?php endif; ?>
</head>
<body>
<div class="layout">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <svg class="market-logo-sm" viewBox="0 0 64 64" width="30" height="30" aria-hidden="true" focusable="false">
  <rect x="8" y="30" width="48" height="28" rx="2" fill="#f1f5f9" stroke="#94a3b8" stroke-width="1.2"/>
  <rect x="14" y="40" width="36" height="18" rx="1" fill="#1e4e8c"/>
  <rect x="22" y="34" width="20" height="5" rx="1" fill="#d4a63a"/>
  <rect x="18" y="44" width="8" height="8" fill="#93c5fd"/>
  <rect x="38" y="44" width="8" height="8" fill="#93c5fd"/>
  <path d="M6 14 H58 L62 28 H2 Z" fill="#ffffff" stroke="#1e4e8c" stroke-width="1.2" stroke-linejoin="round"/>
  <path d="M6 14 H14.7 L12 28 H2 Z" fill="#dc2626"/>
  <path d="M23.3 14 H32 V28 H22 Z" fill="#dc2626"/>
  <path d="M40.7 14 H49.3 L52 28 H42 Z" fill="#dc2626"/>
  <circle cx="7" cy="29.5" r="2.6" fill="#dc2626"/>
  <circle cx="17" cy="29.5" r="2.6" fill="#ffffff" stroke="#dc2626" stroke-width="0.8"/>
  <circle cx="27.5" cy="29.5" r="2.6" fill="#dc2626"/>
  <circle cx="37" cy="29.5" r="2.6" fill="#ffffff" stroke="#dc2626" stroke-width="0.8"/>
  <circle cx="47" cy="29.5" r="2.6" fill="#dc2626"/>
  <circle cx="57" cy="29.5" r="2.6" fill="#ffffff" stroke="#dc2626" stroke-width="0.8"/>
  <rect x="30" y="2" width="4" height="12" fill="#d4a63a"/>
</svg>
      <span>Market Stall MS</span>
    </div>
    <nav class="sidebar-nav">
      <a href="<?= BASE_URL ?>/dashboard.php" class="<?= $currentPage==='dashboard'?'active':'' ?>"><i class="fa-solid fa-gauge-high"></i> Dashboard</a>
      <a href="<?= BASE_URL ?>/stalls.php" class="<?= in_array($currentPage, ['stalls','stall-view'], true)?'active':'' ?>"><i class="fa-solid fa-shop"></i> Stalls</a>
      <a href="<?= BASE_URL ?>/tenants.php" class="<?= in_array($currentPage, ['tenants','tenant-view','tenant-edit'], true)?'active':'' ?>"><i class="fa-solid fa-users"></i> Tenants</a>
      <a href="<?= BASE_URL ?>/assignments.php" class="<?= $currentPage==='assignments'?'active':'' ?>"><i class="fa-solid fa-file-signature"></i> Assignments</a>
      <a href="<?= BASE_URL ?>/rental-bills.php" class="<?= $currentPage==='rental-bills'?'active':'' ?>"><i class="fa-solid fa-file-invoice-dollar"></i> Rental Bills</a>
      <a href="<?= BASE_URL ?>/payments.php" class="<?= $currentPage==='payments'?'active':'' ?>"><i class="fa-solid fa-money-bill-wave"></i> Payments</a>
      <a href="<?= BASE_URL ?>/reports.php" class="<?= $currentPage==='reports'?'active':'' ?>"><i class="fa-solid fa-chart-column"></i> Reports</a>
      <a href="<?= BASE_URL ?>/profile.php" class="<?= $currentPage==='profile'?'active':'' ?>"><i class="fa-solid fa-key"></i> My Account</a>
      <a href="<?= BASE_URL ?>/voice-assistant.php" class="<?= $currentPage==='voice-assistant'?'active':'' ?>"><i class="fa-solid fa-microphone"></i> Voice Assistant</a>
      <?php if (can('markets.manage')): ?>
      <a href="<?= BASE_URL ?>/admin/markets.php" class="<?= $currentPage==='markets'?'active':'' ?>"><i class="fa-solid fa-store"></i> Markets</a>
      <?php endif; ?>
      <?php if ($isSuper): ?>
      <a href="<?= BASE_URL ?>/admin/users.php" class="<?= $currentPage==='users'?'active':'' ?>"><i class="fa-solid fa-user-shield"></i> Administrators</a>
      <a href="<?= BASE_URL ?>/admin/backups.php" class="<?= $currentPage==='backups'?'active':'' ?>"><i class="fa-solid fa-database"></i> Backups</a>
      <a href="<?= BASE_URL ?>/admin/settings.php" class="<?= $currentPage==='settings'?'active':'' ?>"><i class="fa-solid fa-gear"></i> Settings</a>
      <a href="<?= BASE_URL ?>/admin/audit-logs.php" class="<?= $currentPage==='audit-logs'?'active':'' ?>"><i class="fa-solid fa-clipboard-list"></i> Audit Logs</a>
      <?php endif; ?>
    </nav>
  </aside>

  <div class="main-area">
    <header class="topbar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="fa-solid fa-bars"></i></button>
      <div class="topbar-title"><?= e(app_name()) ?></div>
      <form method="GET" action="<?= BASE_URL ?>/search.php" class="global-search no-print" role="search">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="search" name="q" placeholder="Search everything…" aria-label="Search everything" minlength="2" maxlength="80" value="<?= $currentPage === 'search' ? e($_GET['q'] ?? '') : '' ?>">
      </form>
      <div class="topbar-user">
        <span class="role-badge"><?= e($user['role_name']) ?></span>
        <span class="user-name"><?= e($user['full_name']) ?></span>
        <?php if (!$isSuper && $user['municipality_name']): ?>
          <span class="muni-badge"><?= e($user['municipality_name']) ?></span>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/profile.php" class="btn-account"><i class="fa-solid fa-user-gear"></i> My Account</a>
        <a href="<?= BASE_URL ?>/logout.php" class="btn-logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
      </div>
    </header>

    <main class="content">
    <?php foreach (get_flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>