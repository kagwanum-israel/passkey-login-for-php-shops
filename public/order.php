<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

header('Cache-Control: no-store');
$user = require_login();

$id    = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$order = null;
if ($id !== false) {
    // Authorization check: the order must belong to the logged-in user.
    $stmt = db()->prepare('SELECT id, total_amount, status, shipping_address, created_at FROM orders WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $user['id']]);
    $order = $stmt->fetch() ?: null;
}

$items = [];
if ($order === null) {
    http_response_code(404);
    $pageTitle = 'Order not found';
} else {
    $pageTitle = 'Order #' . $order['id'];
    $stmt = db()->prepare(
        'SELECT p.name, p.slug, oi.quantity, oi.unit_price
         FROM order_items oi JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = ? ORDER BY oi.id'
    );
    $stmt->execute([$order['id']]);
    $items = $stmt->fetchAll();
}

require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <?php $accountTab = 'orders'; require __DIR__ . '/../src/partials/account_nav.php'; ?>
<?php if ($order === null): ?>
  <h1 class="page-title">Order not found</h1>
  <p class="empty">We couldn't find that order. <a class="inline-link" href="/orders.php">See your orders</a></p>
<?php else: ?>
  <h1 class="page-title">Order #<?= (int) $order['id'] ?></h1>
  <section class="section">
    <div class="info-row"><span>Placed on</span><span><?= e(date('j F Y, H:i', strtotime($order['created_at']))) ?></span></div>
    <div class="info-row"><span>Status</span><span class="status-badge"><?= e(ucfirst($order['status'])) ?></span></div>
    <div class="info-row"><span>Payment</span><span>Pay on delivery</span></div>
    <div class="info-row"><span>Delivery address</span><span><?= nl2br(e($order['shipping_address'])) ?></span></div>
  </section>

  <section class="section">
    <h2 class="section-title">Items</h2>
    <?php foreach ($items as $it): ?>
      <div class="summary-line">
        <span><?= (int) $it['quantity'] ?> &times; <a class="inline-link" href="/product.php?slug=<?= e(urlencode($it['slug'])) ?>"><?= e($it['name']) ?></a>
          (<?= e(naira($it['unit_price'])) ?> each)</span>
        <span><?= e(format_cents(price_to_cents($it['unit_price']) * (int) $it['quantity'])) ?></span>
      </div>
    <?php endforeach; ?>
    <div class="summary-line"><strong>Total</strong><strong><?= e(naira($order['total_amount'])) ?></strong></div>
  </section>
  <p><a class="inline-link" href="/orders.php">&larr; All orders</a></p>
<?php endif; ?>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
