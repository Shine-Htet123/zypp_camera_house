<?php
require_once __DIR__ . '/../config/admin_bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../database/catalog.php';
require_once __DIR__ . '/../database/admin/catalog_management.php';

$productId = (int) ($_GET['id'] ?? $_POST['product_id'] ?? 0);
if ($productId <= 0) {
    header('Location: ' . app_path('/admin/products.php'));
    exit;
}

$isAjaxRequest = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
$respondJson = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        admin_product_update($productId, $_POST, $_FILES);
        if ($isAjaxRequest) {
            $updatedImages = catalog_fetch_product_images($productId);
            $respondJson([
                'success' => true,
                'message' => 'Product updated successfully.',
                'product_id' => $productId,
                'images' => $updatedImages,
            ]);
        }

        header('Location: ' . app_path('/admin/product-edit.php?id=' . $productId));
        exit;
    } catch (Throwable $exception) {
        if ($isAjaxRequest) {
            $respondJson([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        $_SESSION['admin_product_edit_flash'] = [
            'message' => $exception->getMessage(),
            'type' => 'error',
        ];
    }
}

$flash = $_SESSION['admin_product_edit_flash'] ?? null;
unset($_SESSION['admin_product_edit_flash']);
$product = fetch_product_by_id($productId, true);
if (!$product) {
    header('Location: ' . app_path('/admin/products.php'));
    exit;
}

$brands = catalog_fetch_brand_options();
$categories = catalog_fetch_category_options();
$subCategories = catalog_fetch_sub_category_options();
$images = catalog_fetch_product_images($productId);
$specs = catalog_fetch_product_specs($productId);
$colors = catalog_fetch_product_colors($productId);
$sizes = catalog_fetch_product_sizes($productId);
$accessoriesCategoryId = catalog_find_accessories_category_id();
$compatibleProducts = catalog_fetch_compatible_product_options($productId);
$selectedCompatibleProductIds = catalog_fetch_compatible_product_ids_for_accessory($productId);
$selectedCompatibleLookup = array_fill_keys($selectedCompatibleProductIds, true);
$showCompatibleProducts = $accessoriesCategoryId !== null
    && $accessoriesCategoryId > 0
    && (int) ($product['category_id'] ?? 0) === $accessoriesCategoryId;
$primaryImageKey = !empty($images[0]['image_id']) ? 'existing:' . $images[0]['image_id'] : 'new:0';
$productEditJsVersion = app_asset_version('admin/assets/js/product-edit.js');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include __DIR__ . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_path('/admin/assets/css/product-edit.css')); ?>">
</head>
<body class="admin-page">
    <?php include __DIR__ . '/navbar.php'; ?>

    <main class="admin-content admin-product-add">
        <header class="page-header">
            <a href="<?php echo htmlspecialchars(app_path('/admin/products.php')); ?>" class="page-back" aria-label="Back to products">
                <i class="fa-solid fa-chevron-left"></i>
            </a>
            <h1>Edit Product</h1>
        </header>

        <form id="productForm" class="product-form" action="<?php echo htmlspecialchars(app_path('/admin/product-edit.php?id=' . $productId)); ?>" method="post" enctype="multipart/form-data" data-skip-loader data-accessories-category-id="<?php echo (int) ($accessoriesCategoryId ?? 0); ?>">
            <input type="hidden" name="product_id" value="<?php echo $productId; ?>">
            <input type="hidden" name="primary_image_key" id="primaryImageKey" value="<?php echo htmlspecialchars($primaryImageKey); ?>">
            <div id="deletedImageInputs"></div>

            <div class="form-grid">
                <div class="form-left">
                    <label class="field">
                        <span>Name:</span>
                        <input type="text" name="name" value="<?php echo htmlspecialchars((string) $product['name']); ?>" required>
                    </label>

                    <label class="field select">
                        <span>Brand:</span>
                        <select name="brand" required>
                            <?php foreach ($brands as $brand): ?>
                                <option value="<?php echo (int) $brand['brand_id']; ?>" <?php echo ((int) $product['brand_id'] === (int) $brand['brand_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($brand['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field price">
                        <span>Price:</span>
                        <div class="price-input">
                            <input type="number" name="price" value="<?php echo htmlspecialchars((string) $product['price']); ?>" min="0" step="1" required>
                            <span class="suffix">MMK</span>
                        </div>
                    </label>

                    <label class="field textarea block">
                        <span>Description:</span>
                        <textarea name="description" rows="7"><?php echo htmlspecialchars((string) $product['description']); ?></textarea>
                    </label>
                </div>

                <div class="form-right">
                    <label class="field">
                        <span>Stock:</span>
                        <input type="number" name="stock" value="<?php echo (int) $product['stock_quantity']; ?>" min="0" step="1" required>
                    </label>

                    <label class="field select">
                        <span>Category:</span>
                        <select name="category" required>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo (int) $category['category_id']; ?>" <?php echo ((int) $product['category_id'] === (int) $category['category_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field select">
                        <span>Sub-Category:</span>
                        <select name="subcategory">
                            <option value="">Select sub-category</option>
                            <?php foreach ($subCategories as $subCategory): ?>
                                <option
                                    value="<?php echo (int) $subCategory['sub_category_id']; ?>"
                                    data-category-id="<?php echo (int) $subCategory['category_id']; ?>"
                                    data-category-ids="<?php echo htmlspecialchars(implode(',', array_map('intval', (array) ($subCategory['category_ids'] ?? [])))); ?>"
                                    <?php echo ((int) $product['sub_category_id'] === (int) $subCategory['sub_category_id']) ? 'selected' : ''; ?>
                                >
                                    <?php echo htmlspecialchars($subCategory['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <div class="field inline block">
                        <div class="inline-field">
                            <span>Is Featured:</span>
                            <select name="featured">
                                <option value="yes" <?php echo !empty($product['is_featured']) ? 'selected' : ''; ?>>Yes</option>
                                <option value="no" <?php echo empty($product['is_featured']) ? 'selected' : ''; ?>>No</option>
                            </select>
                        </div>
                        <div class="inline-field">
                            <span>Visibility:</span>
                            <select name="visibility">
                                <option value="visible" <?php echo !empty($product['visibility']) ? 'selected' : ''; ?>>Visible</option>
                                <option value="hidden" <?php echo empty($product['visibility']) ? 'selected' : ''; ?>>Hidden</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <section class="images accessory-picker<?php echo $showCompatibleProducts ? '' : ' is-hidden'; ?>" id="compatibleProductsField" <?php echo $showCompatibleProducts ? '' : 'hidden'; ?>>
                <span>Compatible Products</span>
                <p class="accessory-picker__hint">Choose the non-accessory products this accessory works with. This section only appears when the product category is Accessories.</p>

                <?php if (!empty($compatibleProducts)): ?>
                    <input type="search" id="compatibleProductSearch" class="accessory-picker__search" placeholder="Search compatible products...">
                    <div class="accessory-picker__list" id="compatibleProductList">
                        <?php foreach ($compatibleProducts as $compatibleProduct): ?>
                            <?php
                            $compatibleId = (int) ($compatibleProduct['product_id'] ?? 0);
                            $searchText = strtolower(trim(
                                (string) ($compatibleProduct['name'] ?? '') . ' '
                                . (string) ($compatibleProduct['brand_name'] ?? '') . ' '
                                . (string) ($compatibleProduct['category_name'] ?? '')
                            ));
                            ?>
                            <label class="accessory-option" data-search-text="<?php echo htmlspecialchars($searchText); ?>">
                                <input
                                    type="checkbox"
                                    name="compatible_product_ids[]"
                                    value="<?php echo $compatibleId; ?>"
                                    <?php echo isset($selectedCompatibleLookup[$compatibleId]) ? 'checked' : ''; ?>
                                    <?php echo $showCompatibleProducts ? '' : 'disabled'; ?>>
                                <span class="accessory-option__body">
                                    <span class="accessory-option__name"><?php echo htmlspecialchars((string) ($compatibleProduct['name'] ?? '')); ?></span>
                                    <span class="accessory-option__meta">
                                        <?php echo htmlspecialchars((string) ($compatibleProduct['brand_name'] ?? '')); ?>
                                        |
                                        <?php echo htmlspecialchars((string) ($compatibleProduct['category_name'] ?? '')); ?>
                                        <?php if (empty($compatibleProduct['visibility'])): ?>
                                            | Hidden
                                        <?php endif; ?>
                                    </span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="accessory-picker__empty is-hidden" id="compatibleProductSearchEmpty">No products match your search.</p>
                <?php else: ?>
                    <p class="accessory-picker__empty">There are no non-accessory products available yet. Add the main products first, then link this accessory to them.</p>
                <?php endif; ?>
            </section>

            <div class="images-edit">
                <div class="images-header">
                    <span>Images</span>
                </div>
                <input type="file" id="imageUploadInput" name="new_images[]" accept="image/*" multiple hidden>
                <input type="file" id="replacementImageInput" accept="image/*" hidden>
                <div class="image-grid" id="editImageGrid">
                    <?php foreach ($images as $idx => $img): ?>
                        <div class="image-tile<?php echo $idx === 0 ? ' active' : ''; ?>" data-index="<?php echo $idx; ?>" data-image-id="<?php echo (int) $img['image_id']; ?>" data-image-key="existing:<?php echo (int) $img['image_id']; ?>">
                            <img src="<?php echo htmlspecialchars($img['url']); ?>" alt="Product image">
                            <div class="image-tools">
                                <button type="button" class="icon-btn reupload" title="Upload new">
                                    <i class="fa-solid fa-upload"></i>
                                </button>
                                <label class="primary-radio" title="Set primary">
                                    <input type="radio" name="primary_image_marker" <?php echo !empty($img['is_primary']) ? 'checked' : ''; ?>>
                                    <span></span>
                                </label>
                                <button type="button" class="icon-btn delete" title="Delete">
                                    <i class="fa-regular fa-trash-can"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <div class="image-tile upload-tile" id="imageUploadTile">
                        <i class="fa-solid fa-upload"></i>
                    </div>
                </div>
            </div>

            <div class="specs-edit">
                <span>Specifications</span>
                <ul class="spec-list" id="editSpecList">
                    <?php foreach ($specs as $idx => $spec): ?>
                        <li class="spec-item" data-spec-id="spec-<?php echo $idx; ?>" draggable="true">
                            <button type="button" class="spec-drag-handle" aria-label="Drag specification"><i class="fa-solid fa-grip-vertical"></i></button>
                            <span class="spec-dot"></span>
                            <span class="spec-text"><?php echo htmlspecialchars((string) $spec['spec_name']); ?></span>
                            <input type="hidden" name="spec_names[]" value="<?php echo htmlspecialchars((string) $spec['spec_name']); ?>">
                            <span class="spec-actions">
                                <button type="button" class="icon-btn edit"><i class="fa-regular fa-pen-to-square"></i></button>
                                <button type="button" class="icon-btn delete"><i class="fa-regular fa-trash-can"></i></button>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="spec-row">
                    <span class="spec-dot"></span>
                    <input type="text" id="specInput" placeholder="New Specification...">
                    <button type="button" class="btn-spec-add" id="specAdd">Add</button>
                </div>
            </div>

            <div class="specs-edit">
                <span>Colors</span>
                <ul class="spec-list" id="colorList">
                    <?php foreach ($colors as $idx => $color): ?>
                        <li class="spec-item" data-color-id="color-<?php echo $idx; ?>" draggable="true">
                            <button type="button" class="spec-drag-handle" aria-label="Drag color"><i class="fa-solid fa-grip-vertical"></i></button>
                            <span class="spec-dot"></span>
                            <span class="spec-text"><?php echo htmlspecialchars((string) $color['color_name']); ?></span>
                            <input type="hidden" name="color_names[]" value="<?php echo htmlspecialchars((string) $color['color_name']); ?>">
                            <span class="spec-actions">
                                <button type="button" class="icon-btn edit"><i class="fa-regular fa-pen-to-square"></i></button>
                                <button type="button" class="icon-btn delete"><i class="fa-regular fa-trash-can"></i></button>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="spec-row">
                    <span class="spec-dot"></span>
                    <input type="text" id="colorInput" placeholder="New Color...">
                    <button type="button" class="btn-spec-add" id="colorAdd">Add</button>
                </div>
            </div>

            <div class="specs-edit">
                <span>Sizes</span>
                <ul class="spec-list" id="sizeList">
                    <?php foreach ($sizes as $idx => $size): ?>
                        <li class="spec-item" data-size-id="size-<?php echo $idx; ?>" draggable="true">
                            <button type="button" class="spec-drag-handle" aria-label="Drag size"><i class="fa-solid fa-grip-vertical"></i></button>
                            <span class="spec-dot"></span>
                            <span class="spec-text"><?php echo htmlspecialchars((string) $size['size_name']); ?></span>
                            <input type="hidden" name="size_names[]" value="<?php echo htmlspecialchars((string) $size['size_name']); ?>">
                            <span class="spec-actions">
                                <button type="button" class="icon-btn edit"><i class="fa-regular fa-pen-to-square"></i></button>
                                <button type="button" class="icon-btn delete"><i class="fa-regular fa-trash-can"></i></button>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="spec-row">
                    <span class="spec-dot"></span>
                    <input type="text" id="sizeInput" placeholder="New Size...">
                    <button type="button" class="btn-spec-add" id="sizeAdd">Add</button>
                </div>
            </div>

        </form>
    </main>

    <div class="form-footer">
        <div class="unsaved-note">Unsaved changes will be deleted</div>
        <div class="footer-actions">
            <button type="submit" form="productForm" class="btn-footer save">Save</button>
            <button type="button" class="btn-footer discard">Discard</button>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        window.adminProductEditFlash = <?php echo json_encode($flash, JSON_UNESCAPED_SLASHES); ?>;
    </script>
    <script src="<?php echo htmlspecialchars(app_path('/admin/assets/js/product-edit.js?v=' . (int) $productEditJsVersion)); ?>"></script>
    <script src="<?php echo htmlspecialchars(app_path('/admin/assets/js/admin.js')); ?>"></script>
</body>
</html>

