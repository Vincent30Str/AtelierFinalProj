<?php
require dirname(__DIR__) . '/html/includes/bootstrap.php';
require_role('seller');

$sellerId = (int)current_user()['id'];
$errors = [];
$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$editingProduct = null;
if ($editId) {
    $statement = $pdo->prepare('SELECT id, name, description, price, image_path FROM products WHERE id = ? AND seller_id = ?');
    $statement->execute([$editId, $sellerId]);
    $editingProduct = $statement->fetch() ?: null;
    if (!$editingProduct) {
        flash('That product is unavailable or does not belong to your account.', 'error');
        redirect('/seller/products.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $productId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);

    if ($action === 'delete' && $productId) {
        $statement = $pdo->prepare('DELETE FROM products WHERE id = ? AND seller_id = ?');
        $statement->execute([$productId, $sellerId]);
        flash($statement->rowCount() ? 'Product deleted.' : 'That product is unavailable or does not belong to your account.', $statement->rowCount() ? 'success' : 'error');
        redirect('/seller/products.php');
    }

    if ($action === 'create' || $action === 'update' && $productId) {
        $isUpdate = $action === 'update';
        $existingProduct = null;
        if ($isUpdate) {
            $statement = $pdo->prepare('SELECT id, image_path FROM products WHERE id = ? AND seller_id = ?');
            $statement->execute([$productId, $sellerId]);
            $existingProduct = $statement->fetch() ?: null;
            if (!$existingProduct) {
                flash('That product is unavailable or does not belong to your account.', 'error');
                redirect('/seller/products.php');
            }
        }

        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($name === '' || strlen($name) > 180) {
            $errors[] = 'Product name is required and must be 180 characters or fewer.';
        }
        if ($description === '' || strlen($description) > 5000) {
            $errors[] = 'Description is required and must be 5,000 characters or fewer.';
        }
        if ($price === false || $price <= 0 || $price > 999999999) {
            $errors[] = 'Enter a valid positive price.';
        }

        $image = $_FILES['image'] ?? null;
        $hasImage = $image !== null && $image['error'] !== UPLOAD_ERR_NO_FILE;
        $mime = '';
        if (!$isUpdate && !$hasImage) {
            $errors[] = 'Choose a product image.';
        } elseif ($hasImage) {
            if ($image['error'] !== UPLOAD_ERR_OK || $image['size'] > 5 * 1024 * 1024) {
                $errors[] = 'Choose an image smaller than 5 MB.';
            } else {
                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $fileInfo->file($image['tmp_name']) ?: '';
                if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                    $errors[] = 'Images must be JPG, PNG, or WebP.';
                }
            }
        }

        if (!$errors) {
            $imagePath = $existingProduct['image_path'] ?? '';
            if ($hasImage) {
                $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                $uploadDir = dirname(__DIR__) . '/uploads';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                    throw new RuntimeException('Could not create the product upload directory.');
                }
                $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                if (!move_uploaded_file($image['tmp_name'], $uploadDir . '/' . $fileName)) {
                    throw new RuntimeException('Could not save the uploaded product image.');
                }
                $imagePath = '/uploads/' . $fileName;
            }

            if ($isUpdate) {
                $statement = $pdo->prepare('UPDATE products SET name = ?, description = ?, price = ?, image_path = ? WHERE id = ? AND seller_id = ?');
                $statement->execute([$name, $description, $price, $imagePath, $productId, $sellerId]);
                flash('Product updated.');
            } else {
                $statement = $pdo->prepare('INSERT INTO products (seller_id, name, description, price, image_path) VALUES (?, ?, ?, ?, ?)');
                $statement->execute([$sellerId, $name, $description, $price, $imagePath]);
                flash('Product added to the collection.');
            }
            redirect('/seller/products.php');
        }
        if ($isUpdate) {
            $editId = $productId;
            $editingProduct = array_merge($existingProduct, [
                'name' => $name,
                'description' => $description,
                'price' => $price === false ? '' : $price,
            ]);
        }
    } else {
        flash('Invalid product action.', 'error');
        redirect('/seller/products.php');
    }
}

$products = $pdo->prepare('SELECT id, name, price, image_path, is_active FROM products WHERE seller_id = ? ORDER BY created_at DESC');
$products->execute([$sellerId]);
render_header('Manage products');
?>
<p><a href="/seller/">← Seller dashboard</a></p>
<h1><?= $editingProduct ? 'Edit product' : 'Add a product' ?></h1>
<?php foreach ($errors as $error): ?><div class="notice error"><?= h($error) ?></div><?php endforeach; ?>
<section class="form-card">
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="<?= $editingProduct ? 'update' : 'create' ?>">
    <?php if ($editingProduct): ?><input type="hidden" name="product_id" value="<?= (int)$editingProduct['id'] ?>"><?php endif; ?>
    <label>Product name<input name="name" maxlength="180" value="<?= h((string)($editingProduct['name'] ?? '')) ?>" required></label>
    <label>Description<textarea name="description" rows="5" maxlength="5000" required><?= h((string)($editingProduct['description'] ?? '')) ?></textarea></label>
    <label>Price (USD)<input type="number" name="price" min="0.01" step="0.01" value="<?= h((string)($editingProduct['price'] ?? '')) ?>" required></label>
    <label>Product image (JPG, PNG, or WebP; max 5 MB)<?= $editingProduct ? ' — leave empty to keep the current image' : '' ?><input type="file" name="image" accept="image/jpeg,image/png,image/webp" <?= $editingProduct ? '' : 'required' ?>></label>
    <button class="button" type="submit"><?= $editingProduct ? 'Save changes' : 'Publish product' ?></button>
    <?php if ($editingProduct): ?> <a href="/seller/products.php">Cancel</a><?php endif; ?>
  </form>
</section>
<h2>Your products</h2>
<div class="seller-product-list">
  <?php foreach ($products as $product): ?>
    <article class="seller-product">
      <img src="<?= h($product['image_path']) ?>" alt="">
      <div class="seller-product-copy"><strong><?= h($product['name']) ?></strong><p><?= h(money((float)$product['price'])) ?> · <?= $product['is_active'] ? 'Active' : 'Hidden' ?></p>
        <div class="inline-actions">
          <a class="button secondary" href="/seller/products.php?edit=<?= (int)$product['id'] ?>">Edit</a>
          <form method="post" onsubmit="return confirm('Delete this product?')">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
            <button class="button secondary" type="submit">Delete</button>
          </form>
        </div>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php render_footer(); ?>
