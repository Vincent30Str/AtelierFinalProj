<?php
require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role('user');
    $action = (string)($_POST['action'] ?? 'add_to_cart');
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    $statement = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_active = 1');
    $statement->execute([$productId]);
    if (!$productId || !$statement->fetch()) {
        flash('That product is unavailable.', 'error');
    } elseif ($action === 'add_to_cart') {
        $_SESSION['cart'] ??= [];
        $_SESSION['cart'][$productId] = min(99, (int)($_SESSION['cart'][$productId] ?? 0) + 1);
        flash('Added to your cart.');
    } elseif ($action === 'add_to_wishlist') {
        $_SESSION['wishlist'] ??= [];
        if (!in_array($productId, $_SESSION['wishlist'], true)) {
            $_SESSION['wishlist'][] = $productId;
        }
        flash('Added to your wishlist. View it from your cart.');
    } else {
        flash('Invalid product action.', 'error');
    }
    redirect('/html/products.php');
}

$products = $pdo->query('SELECT id, name, description, price, image_path FROM products WHERE is_active = 1 ORDER BY created_at DESC, id DESC')->fetchAll();
$wishlist = array_map('intval', $_SESSION['wishlist'] ?? []);
render_header('Collections');
?>
<section class="hero">
  <p class="eyebrow">THE ATELIER COLLECTION</p>
  <h1>Objects of lasting elegance</h1>
  <p>Explore a curated collection of exceptional bags and accessories.</p>
</section>
<section class="product-grid">
  <?php if (!$products): ?><p>No products are available yet.</p><?php endif; ?>
  <?php foreach ($products as $product): ?>
    <article class="product-card">
      <img src="<?= h($product['image_path']) ?>" alt="<?= h($product['name']) ?>">
      <div class="product-copy">
        <h2><?= h($product['name']) ?></h2>
        <p><?= nl2br(h($product['description'])) ?></p>
        <div class="product-buy"><strong><?= h(money((float)$product['price'])) ?></strong>
          <?php if (current_user() && current_user()['role'] === 'user'): ?>
            <div class="product-actions">
              <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_to_cart">
                <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                <button class="button" type="submit">Add to cart</button>
              </form>
              <form method="post">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_to_wishlist">
                <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                <button class="button secondary" type="submit"><?= in_array((int)$product['id'], $wishlist, true) ? 'Wishlisted' : 'Add to wishlist' ?></button>
              </form>
            </div>
          <?php elseif (!current_user()): ?>
            <a class="button" href="/html/login.php">Log in to shop</a>
          <?php endif; ?>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
</section>
<?php render_footer(); ?>
