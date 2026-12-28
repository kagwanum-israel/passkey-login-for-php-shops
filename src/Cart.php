<?php
declare(strict_types=1);

const MAX_QTY_PER_ITEM = 10;

// Messages from this exception are written to be safe to show to the user.
class CartException extends RuntimeException
{
}

// Reads an integer from POST data within a range, or returns null if it is not valid.
function post_int(string $key, int $min, int $max): ?int
{
    $value = filter_var(post_string($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $value === false ? null : $value;
}

// Money is calculated in kobo (whole numbers) to avoid rounding errors.
function price_to_cents(string|float $price): int
{
    return (int) round(((float) $price) * 100);
}

function format_cents(int $cents): string
{
    return naira($cents / 100.0);
}

function cart_id_for(int $userId): int
{
    $select = db()->prepare('SELECT id FROM carts WHERE user_id = ?');
    $select->execute([$userId]);
    $id = $select->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    // INSERT IGNORE: if two requests race, the unique key on user_id keeps a single cart.
    db()->prepare('INSERT IGNORE INTO carts (user_id) VALUES (?)')->execute([$userId]);
    $select->execute([$userId]);
    return (int) $select->fetchColumn();
}

function cart_count(int $userId): int
{
    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(ci.quantity), 0)
         FROM carts c JOIN cart_items ci ON ci.cart_id = c.id
         WHERE c.user_id = ?'
    );
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function cart_items(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT ci.product_id, ci.quantity, p.name, p.slug, p.price, p.stock_quantity, cat.slug AS category_slug
         FROM carts c
         JOIN cart_items ci ON ci.cart_id = c.id
         JOIN products p ON p.id = ci.product_id
         JOIN categories cat ON cat.id = p.category_id
         WHERE c.user_id = ?
         ORDER BY ci.id'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function cart_total_cents(array $items): int
{
    $total = 0;
    foreach ($items as $item) {
        $total += price_to_cents($item['price']) * (int) $item['quantity'];
    }
    return $total;
}

function find_product(int $productId): ?array
{
    $stmt = db()->prepare('SELECT id, name, price, stock_quantity FROM products WHERE id = ?');
    $stmt->execute([$productId]);
    return $stmt->fetch() ?: null;
}

// Returns a message for the user. Throws CartException if the item cannot be added.
function add_to_cart(int $userId, int $productId, int $quantity): string
{
    $product = find_product($productId);
    if ($product === null) {
        throw new CartException('That product could not be found.');
    }
    $stock = (int) $product['stock_quantity'];
    if ($stock < 1) {
        throw new CartException('Sorry, "' . $product['name'] . '" is out of stock.');
    }

    $limit  = min($stock, MAX_QTY_PER_ITEM);
    $cartId = cart_id_for($userId);

    $current = db()->prepare('SELECT quantity FROM cart_items WHERE cart_id = ? AND product_id = ?');
    $current->execute([$cartId, $productId]);
    $existing = (int) $current->fetchColumn();

    $wanted = $existing + $quantity;
    $newQty = min($wanted, $limit);

    $upsert = db()->prepare(
        'INSERT INTO cart_items (cart_id, product_id, quantity) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)'
    );
    $upsert->execute([$cartId, $productId, $newQty]);

    if ($newQty < $wanted) {
        return 'Added "' . $product['name'] . '". The most you can order is ' . $limit . ', so your quantity was set to ' . $newQty . '.';
    }
    return 'Added "' . $product['name'] . '" to your cart.';
}

function set_cart_quantity(int $userId, int $productId, int $quantity): string
{
    $cartId  = cart_id_for($userId);
    $product = find_product($productId);
    if ($product === null) {
        remove_from_cart($userId, $productId);
        throw new CartException('That product is no longer available and was removed from your cart.');
    }
    $limit = min((int) $product['stock_quantity'], MAX_QTY_PER_ITEM);
    if ($limit < 1) {
        throw new CartException('Sorry, "' . $product['name'] . '" is out of stock. Please remove it from your cart.');
    }

    $newQty = min($quantity, $limit);
    $upd = db()->prepare('UPDATE cart_items SET quantity = ? WHERE cart_id = ? AND product_id = ?');
    $upd->execute([$newQty, $cartId, $productId]);

    if ($newQty < $quantity) {
        return 'The most you can order of "' . $product['name'] . '" is ' . $limit . ', so the quantity was set to ' . $newQty . '.';
    }
    return 'Cart updated.';
}

function remove_from_cart(int $userId, int $productId): void
{
    $del = db()->prepare(
        'DELETE ci FROM cart_items ci
         JOIN carts c ON c.id = ci.cart_id
         WHERE c.user_id = ? AND ci.product_id = ?'
    );
    $del->execute([$userId, $productId]);
}

// Turns the cart into an order, all-or-nothing. Returns the new order id.
function create_order(int $userId, string $shippingAddress): int
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $cartId = cart_id_for($userId);

        // FOR UPDATE locks these rows so two checkouts cannot sell the same last item.
        $stmt = $pdo->prepare(
            'SELECT ci.product_id, ci.quantity, p.name, p.price, p.stock_quantity
             FROM cart_items ci
             JOIN products p ON p.id = ci.product_id
             WHERE ci.cart_id = ?
             ORDER BY p.id
             FOR UPDATE'
        );
        $stmt->execute([$cartId]);
        $lines = $stmt->fetchAll();
        if (!$lines) {
            throw new CartException('Your cart is empty.');
        }

        $totalCents = 0;
        foreach ($lines as $line) {
            $qty   = (int) $line['quantity'];
            $stock = (int) $line['stock_quantity'];
            if ($qty > $stock) {
                throw new CartException('Sorry, only ' . $stock . ' of "' . $line['name'] . '" left in stock. Please update your cart.');
            }
            // The price comes from the database, never from the browser.
            $totalCents += price_to_cents($line['price']) * $qty;
        }

        $order = $pdo->prepare('INSERT INTO orders (user_id, total_amount, status, shipping_address) VALUES (?, ?, ?, ?)');
        $order->execute([$userId, number_format($totalCents / 100.0, 2, '.', ''), 'pending', $shippingAddress]);
        $orderId = (int) $pdo->lastInsertId();

        $item  = $pdo->prepare('INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)');
        $stock = $pdo->prepare('UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?');
        foreach ($lines as $line) {
            $qty = (int) $line['quantity'];
            $item->execute([$orderId, $line['product_id'], $qty, $line['price']]);
            $stock->execute([$qty, $line['product_id'], $qty]);
            if ($stock->rowCount() !== 1) {
                throw new CartException('Sorry, "' . $line['name'] . '" just went out of stock. Please update your cart.');
            }
        }

        $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?')->execute([$cartId]);
        $pdo->commit();
        return $orderId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
