<?php
ob_start(); // lets a database error replace the page cleanly
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

$markets = db()->query("
    SELECT mk.*, m.municipality_name,
           (SELECT COUNT(*) FROM stalls s WHERE s.market_id = mk.id AND s.status='Available') available,
           (SELECT COUNT(*) FROM stalls s WHERE s.market_id = mk.id) total
    FROM markets mk
    JOIN municipalities m ON m.id = mk.municipality_id
    WHERE mk.status='active' ORDER BY m.id, mk.market_name
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Public Market Information</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset_url('assets/css/style.css') ?>"></head>
<body class="public-body">
<header class="public-header">
  <h1>Public Market Information</h1>
  <p><?= e(APP_SUBTITLE) ?></p>
  <a href="<?= BASE_URL ?>/login.php" class="btn-primary">Administrator Login</a>
</header>
<main class="public-main">
  <h2>Public Markets</h2>
  <div class="markets-grid">
    <?php foreach ($markets as $m): ?>
      <div class="market-card">
        <h3><?= e($m['market_name']) ?></h3>
        <p class="muni"><?= e($m['municipality_name']) ?></p>
        <p><i class="fa-solid fa-location-dot"></i> <?= e($m['address']) ?></p>
        <p><i class="fa-solid fa-shop"></i> <?= $m['available'] ?> of <?= $m['total'] ?> stalls available</p>
      </div>
    <?php endforeach; ?>
    <?php if (!$markets): ?><p>No markets listed yet.</p><?php endif; ?>
  </div>
  <section class="guidelines">
    <h2>Market Guidelines</h2>
    <ul>
      <li>Stall assignment is coordinated through the Municipal Administrator.</li>
      <li>Rental payments are due on the stated due date of each monthly bill.</li>
      <li>Business permits and valid IDs are required for new tenants.</li>
      <li>For inquiries, please contact your municipality's market office.</li>
    </ul>
  </section>
</main>
</body></html>