<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

header('Cache-Control: no-store');
$user = require_login();

$stmt = db()->prepare(
    'SELECT o.id, o.total_amount, o.status, o.created_at,
            (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
     FROM orders o
     WHERE o.user_id = ?
     ORDER BY o.id DESC
     LIMIT 50'
);
$stmt->execute([$user['id']]);
$orders = $stmt->fetchAll();

$pageTitle = 'My orders';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <?php $accountTab = 'orders'; require __DIR__ . '/../src/partials/account_nav.php'; ?>
  <h1 class="page-title">My orders</h1>
  <section class="section">
    <?php if (!$orders): ?>
      <p class="empty">You haven't placed any orders yet. <a class="inline-link" href="/">Start shopping</a></p>
    <?php else: ?>
      <?php foreach ($orders as $o): ?>
        <a class="order-row" href="/order.php?id=<?= (int) $o['id'] ?>">
          <div>
            <div class="passkey-name">Order #<?= (int) $o['id'] ?></div>
            <div class="passkey-meta">
              <?= e(date('j M Y, H:i', strtotime($o['created_at']))) ?> &middot; <?= (int) $o['item_count'] ?> item(s)
            </div>
          </div>
          <div class="order-right">
            <span class="status-badge"><?= e(ucfirst($o['status'])) ?></span>
            <strong><?= e(naira($o['total_amount'])) ?></strong>
          </div>
        </a>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
