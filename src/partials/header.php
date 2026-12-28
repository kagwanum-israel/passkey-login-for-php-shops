<?php
// Expects $pageTitle. Optional: $searchQuery.
send_security_headers();
$categories  = get_categories();
$cartCount   = 0; // real cart count is added in Phase 6
$pageTitle   = $pageTitle ?? 'Passkey Shop';
$searchQuery = $searchQuery ?? '';
$authUser    = current_user();
if ($authUser) {
    $cartCount = cart_count((int) $authUser['id']);
}
$flashes     = pull_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($pageTitle) ?> | Passkey Shop</title>
  <link rel="stylesheet" href="/assets/css/style.css?v=2">
</head>
<body>
<div class="topbar">Free delivery on orders over ₦50,000 &middot; Secure passkey login</div>
<header class="site-header">
  <div class="container header-row">
    <a href="/" class="logo">PASSKEY <span>SHOP</span></a>
    <form class="search-form" action="/search.php" method="get" role="search">
      <input type="search" name="q" maxlength="100" placeholder="Search products..." value="<?= e($searchQuery) ?>" aria-label="Search products">
      <button type="submit">Search</button>
    </form>
    <div class="header-actions">
      <?php if ($authUser): ?>
        <a href="/dashboard.php" class="btn btn-outline">Hi, <?= e(explode(' ', $authUser['full_name'])[0]) ?></a>
        <form action="/logout.php" method="post" class="logout-form">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-primary">Logout</button>
        </form>
      <?php else: ?>
        <a href="/login.php" class="btn btn-outline">Login</a>
        <a href="/register.php" class="btn btn-primary">Register</a>
      <?php endif; ?>
      <a href="/cart.php" class="cart-link" aria-label="Shopping cart">🛒<span class="cart-count"><?= (int) $cartCount ?></span></a>
    </div>
  </div>
  <nav class="cat-nav" aria-label="Product categories">
    <div class="container">
      <ul>
        <?php foreach ($categories as $c): ?>
          <li><a href="/category.php?slug=<?= e(urlencode($c['slug'])) ?>"><?= e(category_icon($c['slug'])) ?> <?= e($c['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </nav>
</header>
<?php if ($flashes): ?>
  <div class="container flash-wrap">
    <?php foreach ($flashes as $f): ?>
      <div class="alert alert-<?= $f['type'] === 'success' ? 'success' : 'error' ?>" role="status"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
