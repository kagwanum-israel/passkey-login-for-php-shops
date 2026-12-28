<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

$q = (isset($_GET['q']) && is_string($_GET['q'])) ? trim($_GET['q']) : '';
$q = mb_substr($q, 0, 100);
$products = [];

if ($q !== '') {
    // Escape LIKE wildcards so the user's text is matched literally.
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $stmt = db()->prepare(product_select_sql() . ' WHERE p.name LIKE ? OR p.description LIKE ? ORDER BY p.name LIMIT 40');
    $stmt->execute([$like, $like]);
    $products = $stmt->fetchAll();
}

$pageTitle   = 'Search';
$searchQuery = $q;
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <?php if ($q === ''): ?>
    <h1 class="page-title">Search</h1>
    <p class="empty">Type a product name in the search bar above.</p>
  <?php else: ?>
    <h1 class="page-title">Results for &ldquo;<?= e($q) ?>&rdquo; (<?= count($products) ?>)</h1>
    <section class="section">
      <?php render_product_grid($products); ?>
    </section>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
