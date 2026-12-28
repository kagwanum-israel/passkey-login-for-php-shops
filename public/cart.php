<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

header('Cache-Control: no-store');
$user   = require_login();      // authorization: only logged-in users have a cart
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(403);
        exit('Invalid request.');
    }
    $action    = post_string('action');
    $productId = post_int('product_id', 1, 2147483647);

    try {
        if ($productId === null) {
            throw new CartException('Invalid product.');
        }
        switch ($action) {
            case 'add':
                $qty = post_int('quantity', 1, MAX_QTY_PER_ITEM);
                if ($qty === null) {
                    throw new CartException('Please choose a quantity between 1 and ' . MAX_QTY_PER_ITEM . '.');
                }
                set_flash('success', add_to_cart($userId, $productId, $qty));
                break;

            case 'update':
                $qty = post_int('quantity', 1, MAX_QTY_PER_ITEM);
                if ($qty === null) {
                    throw new CartException('Please enter a quantity between 1 and ' . MAX_QTY_PER_ITEM . '.');
                }
                set_flash('success', set_cart_quantity($userId, $productId, $qty));
                break;

            case 'remove':
                remove_from_cart($userId, $productId);
                set_flash('success', 'Item removed from your cart.');
                break;

            default:
                throw new CartException('Unknown action.');
        }
    } catch (CartException $e) {
        set_flash('error', $e->getMessage());
    }
    redirect('/cart.php');
}

$items = cart_items($userId);
$total = cart_total_cents($items);

$pageTitle = 'Shopping cart';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <h1 class="page-title">Shopping cart</h1>
  <section class="section">
    <?php if (!$items): ?>
      <p class="empty">Your cart is empty. <a class="inline-link" href="/">Start shopping</a></p>
    <?php else: ?>
      <?php foreach ($items as $it):
          $qty   = (int) $it['quantity'];
          $stock = (int) $it['stock_quantity'];
          $line  = price_to_cents($it['price']) * $qty;
          $url   = '/product.php?slug=' . urlencode($it['slug']);
      ?>
        <div class="cart-row">
          <a class="cart-thumb" href="<?= e($url) ?>" aria-hidden="true" tabindex="-1"><?= e(category_icon($it['category_slug'])) ?></a>
          <div class="cart-main">
            <a class="product-name" href="<?= e($url) ?>"><?= e($it['name']) ?></a>
            <div class="cart-unit"><?= e(naira($it['price'])) ?> each</div>
            <?php if ($stock < $qty): ?>
              <div class="cart-warn">Only <?= $stock ?> available. Please reduce the quantity.</div>
            <?php endif; ?>
          </div>
          <form method="post" action="/cart.php" class="qty-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="product_id" value="<?= (int) $it['product_id'] ?>">
            <label class="sr-only" for="qty-<?= (int) $it['product_id'] ?>">Quantity</label>
            <input type="number" id="qty-<?= (int) $it['product_id'] ?>" name="quantity" value="<?= $qty ?>" min="1" max="<?= MAX_QTY_PER_ITEM ?>">
            <button type="submit" class="btn btn-outline btn-small">Update</button>
          </form>
          <div class="cart-line"><?= e(format_cents($line)) ?></div>
          <form method="post" action="/cart.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="product_id" value="<?= (int) $it['product_id'] ?>">
            <button type="submit" class="btn btn-danger btn-small">Remove</button>
          </form>
        </div>
      <?php endforeach; ?>

      <div class="cart-summary">
        <a class="inline-link" href="/">&larr; Continue shopping</a>
        <div>
          <span>Total: </span><span class="cart-total"><?= e(format_cents($total)) ?></span>
          <a href="/checkout.php" class="btn btn-primary">Proceed to checkout</a>
        </div>
      </div>
    <?php endif; ?>
  </section>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
