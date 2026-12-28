<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

$slug = (isset($_GET['slug']) && is_string($_GET['slug'])) ? $_GET['slug'] : '';
$product = null;
if (preg_match('/^[a-z0-9-]{1,220}$/', $slug)) {
    $stmt = db()->prepare(
        'SELECT p.id, p.category_id, p.name, p.slug, p.description, p.price, p.stock_quantity,
                c.name AS category_name, c.slug AS category_slug
         FROM products p JOIN categories c ON c.id = p.category_id
         WHERE p.slug = ?'
    );
    $stmt->execute([$slug]);
    $product = $stmt->fetch() ?: null;
}

$related = [];
if ($product === null) {
    http_response_code(404);
    $pageTitle = 'Product not found';
} else {
    $pageTitle = $product['name'];
    $stmt = db()->prepare(product_select_sql() . ' WHERE p.category_id = ? AND p.id <> ? ORDER BY p.name LIMIT 4');
    $stmt->execute([$product['category_id'], $product['id']]);
    $related = $stmt->fetchAll();
}

require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
<?php if ($product === null): ?>
  <h1 class="page-title">Product not found</h1>
  <p class="empty">Sorry, we couldn't find that product. <a href="/">Back to the homepage</a></p>
<?php else:
    $stock  = (int) $product['stock_quantity'];
    $maxQty = max(1, min($stock, MAX_QTY_PER_ITEM));
?>
  <nav class="breadcrumb" aria-label="Breadcrumb">
    <a href="/">Home</a> &rsaquo;
    <a href="/category.php?slug=<?= e(urlencode($product['category_slug'])) ?>"><?= e($product['category_name']) ?></a> &rsaquo;
    <?= e($product['name']) ?>
  </nav>

  <section class="section product-detail">
    <div class="detail-image" aria-hidden="true"><?= e(category_icon($product['category_slug'])) ?></div>
    <div class="detail-info">
      <h1><?= e($product['name']) ?></h1>
      <p class="detail-cat">Category:
        <a href="/category.php?slug=<?= e(urlencode($product['category_slug'])) ?>"><?= e($product['category_name']) ?></a>
      </p>
      <p class="detail-price"><?= e(naira($product['price'])) ?></p>

      <?php if ($stock < 1): ?>
        <p class="stock stock-out">Out of stock</p>
      <?php elseif ($stock <= 10): ?>
        <p class="stock stock-low">Only <?= $stock ?> left</p>
      <?php else: ?>
        <p class="stock stock-in">In stock</p>
      <?php endif; ?>

      <p class="detail-desc"><?= e($product['description']) ?></p>

      <form method="post" action="/cart.php" class="add-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
        <label for="quantity">Quantity</label>
        <select name="quantity" id="quantity"<?= $stock < 1 ? ' disabled' : '' ?>>
          <?php for ($q = 1; $q <= $maxQty; $q++): ?>
            <option value="<?= $q ?>"><?= $q ?></option>
          <?php endfor; ?>
        </select>
        <button type="submit" class="btn btn-primary"<?= $stock < 1 ? ' disabled' : '' ?>>🛒 Add to cart</button>
      </form>
      <?php if (!$authUser): ?>
        <p class="security-note">You need to <a class="inline-link" href="/login.php">log in</a> to add items to your cart.</p>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($related): ?>
    <section class="section">
      <h2 class="section-title">More in <?= e($product['category_name']) ?></h2>
      <?php render_product_grid($related); ?>
    </section>
  <?php endif; ?>
<?php endif; ?>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
