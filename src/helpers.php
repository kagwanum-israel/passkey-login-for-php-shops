<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Session.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Cart.php';

start_secure_session();

// XSS protection: always escape data before printing it in HTML.
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function naira(string|float $amount): string
{
    return '₦' . number_format((float) $amount, 0);
}

function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header_remove('X-Powered-By');
    if (request_is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; frame-ancestors 'none'; form-action 'self'");
}

function category_icon(string $slug): string
{
    $icons = [
        'phones-tablets' => '📱',
        'electronics'    => '🎧',
        'fashion'        => '👗',
        'home-kitchen'   => '🍳',
        'computing'      => '💻',
        'health-beauty'  => '💄',
        'groceries'      => '🍚',
        'gaming'         => '🎮',
    ];
    return $icons[$slug] ?? '🛍️';
}

function get_categories(): array
{
    return db()->query('SELECT id, name, slug FROM categories ORDER BY id')->fetchAll();
}

function product_select_sql(): string
{
    return 'SELECT p.id, p.name, p.slug, p.price, c.name AS category_name, c.slug AS category_slug
            FROM products p JOIN categories c ON c.id = p.category_id';
}

function render_product_card(array $p): void
{
    $url = '/product.php?slug=' . urlencode($p['slug']);
    ?>
    <article class="product-card">
      <a href="<?= e($url) ?>" class="product-thumb" aria-label="<?= e($p['name']) ?>"><?= e(category_icon($p['category_slug'])) ?></a>
      <div class="product-info">
        <span class="product-cat"><?= e($p['category_name']) ?></span>
        <a href="<?= e($url) ?>" class="product-name"><?= e($p['name']) ?></a>
        <span class="product-price"><?= e(naira($p['price'])) ?></span>
        <a href="<?= e($url) ?>" class="btn btn-primary">View product</a>
      </div>
    </article>
    <?php
}

function render_product_grid(array $products): void
{
    if (!$products) {
        echo '<p class="empty">No products found.</p>';
        return;
    }
    echo '<div class="product-grid">';
    foreach ($products as $p) {
        render_product_card($p);
    }
    echo '</div>';
}
