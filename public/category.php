<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

$slug = (isset($_GET['slug']) && is_string($_GET['slug'])) ? $_GET['slug'] : '';
$category = null;
if (preg_match('/^[a-z0-9-]{1,120}$/', $slug)) {
    $stmt = db()->prepare('SELECT id, name, slug FROM categories WHERE slug = ?');
    $stmt->execute([$slug]);
    $category = $stmt->fetch() ?: null;
}

if ($category === null) {
    http_response_code(404);
    $pageTitle = 'Category not found';
    $products = [];
} else {
    $pageTitle = $category['name'];
    $stmt = db()->prepare(product_select_sql() . ' WHERE p.category_id = ? ORDER BY p.name');
    $stmt->execute([$category['id']]);
    $products = $stmt->fetchAll();
}

require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <?php if ($category === null): ?>
    <h1 class="page-title">Category not found</h1>
    <p class="empty">Sorry, we couldn't find that category. <a href="/">Back to the homepage</a></p>
  <?php else: ?>
    <h1 class="page-title"><?= e(category_icon($category['slug'])) ?> <?= e($category['name']) ?></h1>
    <section class="section">
      <?php render_product_grid($products); ?>
    </section>
  <?php endif; ?>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
