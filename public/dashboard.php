<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

header('Cache-Control: no-store'); // stops the Back button showing this page after logout
$user   = require_login();
$userId = (int) $user['id'];

$stmt = db()->prepare('SELECT COUNT(*) AS total, MAX(created_at) AS last_order FROM orders WHERE user_id = ?');
$stmt->execute([$userId]);
$orderStats = $stmt->fetch();

$stmt = db()->prepare('SELECT COUNT(*) AS total, MAX(last_used_at) AS last_used FROM webauthn_credentials WHERE user_id = ?');
$stmt->execute([$userId]);
$passkeyStats = $stmt->fetch();
$passkeyCount = (int) $passkeyStats['total'];

$pageTitle = 'My account';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <?php $accountTab = 'overview'; require __DIR__ . '/../src/partials/account_nav.php'; ?>
  <h1 class="page-title">Welcome, <?= e(explode(' ', $user['full_name'])[0]) ?></h1>

  <div class="stat-grid">
    <div class="stat-card">
      <div class="stat-label">Orders</div>
      <div class="stat-value"><?= (int) $orderStats['total'] ?></div>
      <div class="stat-sub">
        <?= $orderStats['last_order'] ? 'Last order ' . e(date('j M Y', strtotime($orderStats['last_order']))) : 'No orders yet' ?>
      </div>
      <a class="inline-link" href="/orders.php">View orders</a>
    </div>
    <div class="stat-card">
      <div class="stat-label">Passkeys</div>
      <div class="stat-value"><?= $passkeyCount ?></div>
      <div class="stat-sub">
        <?= $passkeyStats['last_used'] ? 'Last used ' . e(date('j M Y', strtotime($passkeyStats['last_used']))) : 'Not used yet' ?>
      </div>
      <a class="inline-link" href="/security.php">Manage passkeys</a>
    </div>
    <div class="stat-card">
      <div class="stat-label">Account protection</div>
      <?php if ($passkeyCount > 0): ?>
        <div class="stat-value"><span class="badge badge-ok">Passkey protected</span></div>
        <div class="stat-sub">You can log in with your fingerprint, face or device PIN.</div>
      <?php else: ?>
        <div class="stat-value"><span class="badge badge-warn">Password only</span></div>
        <div class="stat-sub">Add a passkey for stronger protection.</div>
        <a class="inline-link" href="/security.php">Add a passkey</a>
      <?php endif; ?>
    </div>
  </div>

  <section class="section">
    <h2 class="section-title">Account details</h2>
    <div class="info-row"><span>Full name</span><span><?= e($user['full_name']) ?></span></div>
    <div class="info-row"><span>Email</span><span><?= e($user['email']) ?></span></div>
    <div class="info-row"><span>Member since</span><span><?= e(date('j F Y', strtotime($user['created_at']))) ?></span></div>
    <p><a class="btn btn-outline" href="/settings.php">Account settings</a></p>
  </section>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
