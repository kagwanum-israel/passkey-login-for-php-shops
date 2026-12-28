<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

header('Cache-Control: no-store');
$user   = require_login();
$userId = (int) $user['id'];

$items = cart_items($userId);
if (!$items) {
    set_flash('error', 'Your cart is empty.');
    redirect('/cart.php');
}

$errors  = [];
$address = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $address = trim(post_string('shipping_address'));

    if (!verify_csrf()) {
        http_response_code(403);
        $errors[] = 'Your session expired or the form was invalid. Please try again.';
    } else {
        $length = mb_strlen($address);
        if ($length < 10 || $length > 500) {
            $errors[] = 'Please enter your delivery address (10 to 500 characters).';
        } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $address)) {
            $errors[] = 'The delivery address contains invalid characters.';
        } else {
            try {
                $orderId = create_order($userId, $address);
                set_flash('success', 'Thank you! Your order #' . $orderId . ' has been placed.');
                redirect('/order.php?id=' . $orderId);
            } catch (CartException $e) {
                $errors[] = $e->getMessage();
            }
        }
    }

    $items = cart_items($userId); // the cart may have changed
    if (!$items) {
        redirect('/cart.php');
    }
}

$total = cart_total_cents($items);

$pageTitle = 'Checkout';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <h1 class="page-title">Checkout</h1>

  <?php if ($errors): ?>
    <div class="alert alert-error" role="alert"><ul>
      <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
    </ul></div>
  <?php endif; ?>

  <div class="checkout-grid">
    <section class="section">
      <h2 class="section-title">Delivery details</h2>
      <form method="post" action="/checkout.php">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="shipping_address">Delivery address</label>
          <textarea id="shipping_address" name="shipping_address" maxlength="500" required><?= e($address) ?></textarea>
          <div class="form-hint">Include street, city, state and a phone number for the delivery.</div>
        </div>
        <p class="security-note">Payment: pay on delivery. Online payment is not part of this prototype.</p>
        <button type="submit" class="btn btn-primary btn-block">Place order</button>
      </form>
    </section>

    <section class="section">
      <h2 class="section-title">Order summary</h2>
      <?php foreach ($items as $it): ?>
        <div class="summary-line">
          <span><?= (int) $it['quantity'] ?> &times; <?= e($it['name']) ?></span>
          <span><?= e(format_cents(price_to_cents($it['price']) * (int) $it['quantity'])) ?></span>
        </div>
      <?php endforeach; ?>
      <div class="summary-line"><strong>Total</strong><strong><?= e(format_cents($total)) ?></strong></div>
      <p class="auth-links"><a href="/cart.php">Edit cart</a></p>
    </section>
  </div>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
