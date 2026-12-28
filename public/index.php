<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

$pageTitle = 'Home';
$pdo = db();
$featured = $pdo->query(product_select_sql() . ' WHERE p.is_featured = 1 ORDER BY p.id LIMIT 8')->fetchAll();
$popular  = $pdo->query(product_select_sql() . ' WHERE p.is_popular = 1 ORDER BY p.id LIMIT 8')->fetchAll();

require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <section class="hero" aria-label="Promotions">
    <div class="banner banner-main">
      <h2>Mega Sale: up to 40% off</h2>
      <p>Phones, laptops, fashion and more at unbeatable prices.</p>
      <a href="/category.php?slug=phones-tablets" class="btn">Shop now</a>
    </div>
    <div class="hero-side">
      <div class="banner banner-a">
        <h3>Secure your account</h3>
        <p>Log in with your fingerprint or face using a passkey.</p>
      </div>
      <div class="banner banner-b">
        <h3>Home &amp; Kitchen deals</h3>
        <p>Upgrade your home for less.</p>
        <a href="/category.php?slug=home-kitchen" class="btn">Browse</a>
      </div>
    </div>
  </section>

  <section class="section">
    <h2 class="section-title">Shop by category</h2>
    <div class="cat-grid">
      <?php foreach ($categories as $c): ?>
        <a class="cat-tile" href="/category.php?slug=<?= e(urlencode($c['slug'])) ?>">
          <span class="icon"><?= e(category_icon($c['slug'])) ?></span><?= e($c['name']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section">
    <h2 class="section-title">Featured products</h2>
    <?php render_product_grid($featured); ?>
  </section>

  <section class="section">
    <h2 class="section-title">Popular products</h2>
    <?php render_product_grid($popular); ?>
  </section>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
