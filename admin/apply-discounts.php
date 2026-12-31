<?php
require_once __DIR__ . '/../config/admin_bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../database/admin/discounts.php';

$discountId = (int) ($_GET['id'] ?? $_POST['discount_id'] ?? 0);
if ($discountId <= 0) {
    header('Location: ' . app_path('/admin/discounts.php'));
    exit;
}

$setFlash = static function (string $message, string $type = 'success'): void {
    $_SESSION['admin_apply_discounts_flash'] = [
        'message' => $message,
        'type' => $type,
    ];
};

$consumeFlash = static function (): ?array {
    $flash = $_SESSION['admin_apply_discounts_flash'] ?? null;
    unset($_SESSION['admin_apply_discounts_flash']);
    return is_array($flash) ? $flash : null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $savedDiscountId = admin_discount_save_with_conditions($_POST);
        $setFlash('Discount updated successfully.');
        header('Location: ' . app_path('/admin/apply-discounts.php?id=' . $savedDiscountId));
        exit;
    } catch (Throwable $exception) {
        $setFlash($exception->getMessage(), 'error');
        header('Location: ' . app_path('/admin/apply-discounts.php?id=' . $discountId));
        exit;
    }
}

$discount = admin_fetch_discount_row($discountId);
if (!$discount) {
    header('Location: ' . app_path('/admin/discounts.php'));
    exit;
}

$flash = $consumeFlash();
$conditions = admin_fetch_discount_conditions_grouped($discountId);
$targets = admin_fetch_discount_apply_targets();
$validUsers = admin_fetch_discount_valid_user_options();
$selectedValidUsers = admin_discount_parse_valid_users($discount['valid_user'] ?? null);
$categorySubMap = [];
foreach ($targets['sub_categories'] as $subCategory) {
    $categoryIds = (array) ($subCategory['category_ids'] ?? []);
    if ($categoryIds === []) {
        $categoryIds = [(int) ($subCategory['category_id'] ?? 0)];
    }
    foreach ($categoryIds as $categoryId) {
        $categoryId = (int) $categoryId;
        if ($categoryId > 0) {
            $categorySubMap[$categoryId][] = $subCategory;
        }
    }
}

$discountTypeKey = strtolower((string) ($discount['discount_type'] ?? 'promotion'));
$valueTypeKey = strtolower((string) ($discount['value_type'] ?? 'percentage'));
$isBundleDiscount = $discountTypeKey === 'bundle';
$discountValueInput = $valueTypeKey === 'fixed'
    ? number_format((float) ($discount['value'] ?? 0), 0, '.', '')
    : rtrim(rtrim(number_format((float) ($discount['value'] ?? 0), 2, '.', ''), '0'), '.');
$startDateInput = !empty($discount['start_date']) ? date('Y-m-d', strtotime((string) $discount['start_date'])) : '';
$endDateInput = !empty($discount['end_date']) ? date('Y-m-d', strtotime((string) $discount['end_date'])) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include __DIR__ . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_path('/admin/assets/css/apply-discounts.css?v=20260409')); ?>">
</head>
<body class="admin-page">
    <?php include __DIR__ . '/navbar.php'; ?>

    <main class="admin-content apply-discounts-page">
        <header class="apply-header">
            <a class="back-link" href="<?php echo htmlspecialchars(app_path('/admin/discounts.php')); ?>" aria-label="Back to discounts">
                <i class="fa-solid fa-chevron-left"></i>
            </a>
            <h1>Edit Discount</h1>
        </header>

        <form method="post" class="discount-editor-form" data-discount-editor-form>
            <input type="hidden" name="discount_id" value="<?php echo $discountId; ?>">

            <section class="discount-editor-card">
                <div class="discount-editor-head">
                    <div>
                        <p class="discount-editor-kicker">Discount ID</p>
                        <h2><?php echo htmlspecialchars((string) ($discount['public_discount_id'] ?? '')); ?></h2>
                    </div>
                    <span class="status-pill <?php echo htmlspecialchars(catalog_discount_status_key($discount)); ?>">
                        <?php echo htmlspecialchars(catalog_discount_status_label($discount)); ?>
                    </span>
                </div>

                <div class="discount-editor-grid">
                    <div class="editor-field editor-field-wide">
                        <label for="discount-title">Title</label>
                        <input id="discount-title" type="text" name="title" value="<?php echo htmlspecialchars((string) ($discount['name'] ?? '')); ?>">
                    </div>

                    <div class="editor-field">
                        <label for="discount-type">Discount Type</label>
                        <select id="discount-type" name="discount_type" data-discount-type-select>
                            <option value="membership" <?php echo $discountTypeKey === 'membership' ? 'selected' : ''; ?>>Membership</option>
                            <option value="promotion" <?php echo $discountTypeKey === 'promotion' ? 'selected' : ''; ?>>Promotion</option>
                            <option value="bundle" <?php echo $discountTypeKey === 'bundle' ? 'selected' : ''; ?>>Bundle</option>
                        </select>
                    </div>

                    <div class="editor-field">
                        <label for="discount-value-type">Value Type</label>
                        <select id="discount-value-type" name="value_type" data-value-type-select>
                            <option value="percentage" <?php echo $valueTypeKey === 'percentage' ? 'selected' : ''; ?>>Percentage</option>
                            <option value="fixed" <?php echo $valueTypeKey === 'fixed' ? 'selected' : ''; ?>>Fixed</option>
                        </select>
                    </div>

                    <div class="editor-field">
                        <label for="discount-value">Value</label>
                        <div class="value-input">
                            <input id="discount-value" type="text" name="value" value="<?php echo htmlspecialchars($discountValueInput); ?>">
                            <span class="value-suffix" data-value-suffix><?php echo $valueTypeKey === 'fixed' ? 'MMK' : '%'; ?></span>
                        </div>
                    </div>

                    <div class="editor-field">
                        <label for="discount-start-date">Start Date</label>
                        <input id="discount-start-date" type="date" name="start_date" value="<?php echo htmlspecialchars($startDateInput); ?>">
                    </div>

                    <div class="editor-field">
                        <label for="discount-end-date">End Date</label>
                        <input id="discount-end-date" type="date" name="end_date" value="<?php echo htmlspecialchars($endDateInput); ?>">
                    </div>

                    <div class="editor-field editor-field-wide">
                        <label>Status</label>
                        <div class="discount-status-note">
                            Status is set automatically from the start and end dates.
                        </div>
                    </div>

                    <div class="editor-field editor-field-wide">
                        <label>Valid Users</label>
                        <div class="users-box">
                            <?php foreach ($validUsers as $user): ?>
                                <?php $checked = in_array((string) $user['key'], $selectedValidUsers, true); ?>
                                <label class="user-check">
                                    <input type="checkbox" name="valid_users[]" value="<?php echo htmlspecialchars((string) $user['key']); ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                    <span><?php echo htmlspecialchars((string) $user['label']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </section>

            <section class="apply-targets" data-apply-targets-section <?php echo $isBundleDiscount ? 'hidden' : ''; ?>>
                <h2>Apply To</h2>
                <div class="apply-layout">
                    <aside class="apply-sidebar">
                        <button class="apply-tab active" type="button" data-target="apply-product">
                            <span>Product</span><span class="count"><?php echo count($targets['products']); ?></span>
                        </button>
                        <button class="apply-tab" type="button" data-target="apply-category">
                            <span>Category</span><span class="count"><?php echo count($targets['categories']); ?></span>
                        </button>
                        <button class="apply-tab" type="button" data-target="apply-subcategory">
                            <span>Sub-Category</span><span class="count"><?php echo count($targets['sub_categories']); ?></span>
                        </button>
                        <button class="apply-tab" type="button" data-target="apply-brand">
                            <span>Brand</span><span class="count"><?php echo count($targets['brands']); ?></span>
                        </button>
                    </aside>

                    <div class="apply-content">
                        <div class="apply-pane active" id="apply-product">
                            <div class="apply-search">
                                <div class="search-field">
                                    <input type="text" placeholder="Product Name" data-product-search>
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                </div>
                                <button type="button" class="btn-search">Search</button>
                            </div>
                            <label class="select-all">
                                <input type="checkbox" data-select-all="apply-product">
                                <span>Select All</span>
                            </label>
                            <div class="apply-grid product-grid">
                                <?php if ($targets['products'] === []): ?>
                                    <div class="apply-empty">No products available.</div>
                                <?php else: ?>
                                    <?php foreach ($targets['products'] as $product): ?>
                                        <?php $selected = in_array((int) $product['product_id'], $conditions['product'], true); ?>
                                        <label
                                            class="apply-card<?php echo $selected ? ' selected' : ''; ?>"
                                            data-search="<?php echo htmlspecialchars(strtolower(trim((string) $product['name'] . ' ' . $product['brand_name']))); ?>"
                                        >
                                            <input type="checkbox" name="product_ids[]" value="<?php echo (int) $product['product_id']; ?>" <?php echo $selected ? 'checked' : ''; ?>>
                                            <div class="card-image">
                                                <img src="<?php echo htmlspecialchars((string) $product['image_url']); ?>" alt="<?php echo htmlspecialchars((string) $product['name']); ?>">
                                            </div>
                                            <div class="card-info">
                                                <p class="name"><?php echo htmlspecialchars((string) $product['name']); ?></p>
                                                <p class="brand"><?php echo htmlspecialchars((string) $product['brand_name']); ?></p>
                                                <p class="price"><?php echo htmlspecialchars(number_format((float) $product['price']) . ' MMK'); ?></p>
                                                <p class="stock">Stock: <span><?php echo (int) $product['stock_quantity']; ?></span></p>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="apply-pane" id="apply-category">
                            <label class="select-all">
                                <input type="checkbox" data-select-all="apply-category">
                                <span>Select All</span>
                            </label>
                            <div class="apply-grid tile-grid">
                                <?php if ($targets['categories'] === []): ?>
                                    <div class="apply-empty">No categories available.</div>
                                <?php else: ?>
                                    <?php foreach ($targets['categories'] as $category): ?>
                                        <?php $selected = in_array((int) $category['category_id'], $conditions['category'], true); ?>
                                        <label class="apply-card<?php echo $selected ? ' selected' : ''; ?>">
                                            <input type="checkbox" name="category_ids[]" value="<?php echo (int) $category['category_id']; ?>" <?php echo $selected ? 'checked' : ''; ?>>
                                            <div class="tile">
                                                <div class="tile-icon">
                                                    <?php if (!empty($category['image_url'])): ?>
                                                        <img src="<?php echo htmlspecialchars((string) $category['image_url']); ?>" alt="<?php echo htmlspecialchars((string) $category['name']); ?>">
                                                    <?php endif; ?>
                                                </div>
                                                <span><?php echo htmlspecialchars((string) $category['name']); ?></span>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="apply-pane" id="apply-subcategory">
                            <label class="select-all">
                                <input type="checkbox" data-select-all="apply-subcategory">
                                <span>Select All</span>
                            </label>
                            <?php if ($targets['sub_categories'] === []): ?>
                                <div class="apply-empty">No sub-categories available.</div>
                            <?php endif; ?>
                            <?php foreach ($targets['categories'] as $category): ?>
                                <?php
                                $subItems = $categorySubMap[(int) $category['category_id']] ?? [];
                                if ($subItems === []) {
                                    continue;
                                }
                                $allChecked = count(array_filter(
                                    $subItems,
                                    static fn (array $item): bool => in_array((int) $item['sub_category_id'], $conditions['sub_category'], true)
                                )) === count($subItems);
                                ?>
                                <div class="group-row open">
                                    <div class="group-header">
                                        <label class="group-check">
                                            <input type="checkbox" <?php echo $allChecked ? 'checked' : ''; ?>>
                                            <span><?php echo htmlspecialchars((string) $category['name']); ?></span>
                                        </label>
                                        <button type="button" class="group-toggle" aria-label="Toggle <?php echo htmlspecialchars((string) $category['name']); ?>">
                                            <i class="fa-solid fa-chevron-down"></i>
                                        </button>
                                    </div>
                                    <div class="apply-grid tile-grid">
                                        <?php foreach ($subItems as $subCategory): ?>
                                            <?php $selected = in_array((int) $subCategory['sub_category_id'], $conditions['sub_category'], true); ?>
                                            <label class="apply-card<?php echo $selected ? ' selected' : ''; ?>">
                                                <input type="checkbox" name="sub_category_ids[]" value="<?php echo (int) $subCategory['sub_category_id']; ?>" <?php echo $selected ? 'checked' : ''; ?>>
                                                <div class="tile">
                                                    <div class="tile-icon"></div>
                                                    <span><?php echo htmlspecialchars((string) $subCategory['name']); ?></span>
                                                </div>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="apply-pane" id="apply-brand">
                            <label class="select-all">
                                <input type="checkbox" data-select-all="apply-brand">
                                <span>Select All</span>
                            </label>
                            <div class="apply-grid tile-grid">
                                <?php if ($targets['brands'] === []): ?>
                                    <div class="apply-empty">No brands available.</div>
                                <?php else: ?>
                                    <?php foreach ($targets['brands'] as $brand): ?>
                                        <?php $selected = in_array((int) $brand['brand_id'], $conditions['brand'], true); ?>
                                        <label class="apply-card<?php echo $selected ? ' selected' : ''; ?>">
                                            <input type="checkbox" name="brand_ids[]" value="<?php echo (int) $brand['brand_id']; ?>" <?php echo $selected ? 'checked' : ''; ?>>
                                            <div class="tile">
                                                <div class="tile-icon">
                                                    <?php if (!empty($brand['image_url'])): ?>
                                                        <img src="<?php echo htmlspecialchars((string) $brand['image_url']); ?>" alt="<?php echo htmlspecialchars((string) $brand['name']); ?>">
                                                    <?php endif; ?>
                                                </div>
                                                <span><?php echo htmlspecialchars((string) $brand['name']); ?></span>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="bundle-target-note" data-bundle-note <?php echo $isBundleDiscount ? '' : 'hidden'; ?>>
                <h2>Bundle Discount</h2>
                <p>Bundle discounts do not use product, category, or brand target assignment here. Manage bundle items from Bundle Management.</p>
            </section>

            <div class="apply-footer">
                <span>Unsaved changes will be deleted</span>
                <div class="apply-actions">
                    <button type="submit" class="btn-save">Save</button>
                    <button type="button" class="btn-discard">Discard</button>
                </div>
            </div>
        </form>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        window.adminApplyDiscountsFlash = <?php echo json_encode($flash, JSON_UNESCAPED_SLASHES); ?>;
    </script>
    <script src="<?php echo htmlspecialchars(app_path('/admin/assets/js/apply-discounts.js')); ?>"></script>
    <script src="<?php echo htmlspecialchars(app_path('/admin/assets/js/admin.js')); ?>"></script>
</body>
</html>
