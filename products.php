<?php

require_once __DIR__ . '/app/services/products.php';
require_once __DIR__ . '/app/services/referral.php';
require_once __DIR__ . '/config/app.php';

$currentCustomerId = products_current_customer_id();
$availableCategories = catalog_fetch_category_options();
$availableBrands = catalog_fetch_brand_options();
$availableSubCategories = catalog_fetch_sub_category_options();
$options = ['Best Sellers', 'New Arrivals', 'Limited-time Sales'];
$availability = ['In Stock', 'Out of Stock'];

$selectedCategory = trim((string) ($_GET['category'] ?? ''));
$selectedBrand = trim((string) ($_GET['brand'] ?? ''));
$selectedSubCategory = trim((string) ($_GET['sub_category'] ?? ''));
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$selectedOptions = array_values(array_filter(array_map(
    static fn ($value): string => trim((string) $value),
    (array) ($_GET['option'] ?? [])
), static fn (string $value): bool => $value !== ''));

$breadcrumb = 'Shop';
if ($selectedSubCategory !== '') {
    $breadcrumb .= ' / ' . $selectedSubCategory;
} elseif ($selectedCategory !== '') {
    $breadcrumb .= ' / ' . $selectedCategory;
} elseif ($selectedBrand !== '') {
    $breadcrumb .= ' / ' . $selectedBrand;
} elseif ($selectedOptions !== []) {
    $breadcrumb .= ' / ' . implode(', ', $selectedOptions);
} elseif ($searchQuery !== '') {
    $breadcrumb .= ' / Search';
}

$products = catalog_fetch_customer_products([
    'q' => $searchQuery,
    'options' => $selectedOptions,
    'user_id' => $currentCustomerId,
]);

$productsCssVersion = app_asset_version('assets/css/products.css');
$productsJsVersion = app_asset_version('assets/js/products.js');
$productsCssPath = app_path('/assets/css/products.css?v=' . (int) $productsCssVersion);
$productsJsPath = app_path('/assets/js/products.js?v=' . (int) $productsJsVersion);
$productDetailsPath = app_path('/product-details.php');
$referralPreview = $currentCustomerId !== null
    ? referral_build_discount_view_model((int) $currentCustomerId)
    : ['is_eligible' => false];
$hasProductFilters = $selectedCategory !== ''
    || $selectedBrand !== ''
    || $selectedSubCategory !== ''
    || $searchQuery !== ''
    || $selectedOptions !== [];
$seoTitle = 'Products';
if ($selectedSubCategory !== '') {
    $seoTitle = $selectedSubCategory . ' Products';
} elseif ($selectedCategory !== '') {
    $seoTitle = $selectedCategory . ' Products';
} elseif ($selectedBrand !== '') {
    $seoTitle = $selectedBrand . ' Products';
} elseif ($searchQuery !== '') {
    $seoTitle = 'Search Results';
}
$seoDescription = 'Browse cameras, lenses, accessories, and creator gear available at ZYPP Camera House.';
$seoCanonical = app_url('/products.php');
$seoNoIndex = $hasProductFilters;

$maxPrice = 0;
foreach ($products as $product) {
    $maxPrice = max($maxPrice, (float) ($product['price_value'] ?? 0));
}
$maxPrice = $maxPrice > 0 ? (int) ceil($maxPrice / 100000) * 100000 : 1000000;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include __DIR__ . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($productsCssPath); ?>">
</head>
<body>
    <?php include __DIR__ . '/navbar.php'; ?>

    <main class="shop-page">
        <div class="breadcrumb"><?php echo htmlspecialchars($breadcrumb); ?></div>

        <?php if (!empty($referralPreview['is_eligible'])): ?>
            <section class="referral-preview-banner">
                <span class="referral-preview-badge"><?php echo htmlspecialchars((string) ($referralPreview['title'] ?? 'Referral Welcome Discount')); ?></span>
                <p><?php echo htmlspecialchars((string) ($referralPreview['summary'] ?? '')); ?></p>
            </section>
        <?php endif; ?>

        <div class="shop-layout">
            <aside class="filter-card">
                <div class="filter-card-header">
                    <div>
                        <h2>Filter By</h2>
                        <span class="filter-count" data-filter-count>0 selected</span>
                    </div>
                    <button type="button" class="filter-reset" data-filter-clear aria-label="Clear filters">
                        <i class="fa-solid fa-rotate-left"></i>
                    </button>
                </div>

                <div class="filter-group">
                    <h3><i class="fa-solid fa-layer-group"></i> Category</h3>
                    <?php foreach ($availableCategories as $category): ?>
                        <label class="filter-option">
                            <input
                                type="checkbox"
                                value="<?php echo htmlspecialchars($category['name']); ?>"
                                data-filter-group="category"
                                data-category-id="<?php echo (int) $category['category_id']; ?>"
                                <?php echo $selectedCategory === $category['name'] ? 'checked' : ''; ?>
                            >
                            <span><?php echo htmlspecialchars($category['name']); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="filter-group">
                    <h3><i class="fa-solid fa-tag"></i> Brand</h3>
                    <?php foreach ($availableBrands as $brand): ?>
                        <label class="filter-option">
                            <input
                                type="checkbox"
                                value="<?php echo htmlspecialchars($brand['name']); ?>"
                                data-filter-group="brand"
                                <?php echo $selectedBrand === $brand['name'] ? 'checked' : ''; ?>
                            >
                            <span><?php echo htmlspecialchars($brand['name']); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($availableSubCategories)): ?>
                    <div class="filter-group" data-sub-category-group>
                        <h3><i class="fa-solid fa-list"></i> Subcategory</h3>
                        <?php foreach ($availableSubCategories as $subCategory): ?>
                            <label
                                class="filter-option"
                                data-sub-category-option
                                data-parent-category="<?php echo htmlspecialchars((string) ($subCategory['category_name'] ?? '')); ?>"
                                data-parent-categories="<?php echo htmlspecialchars((string) ($subCategory['category_name'] ?? '')); ?>"
                                data-parent-category-ids="<?php echo htmlspecialchars(implode(',', array_map('intval', (array) ($subCategory['category_ids'] ?? [])))); ?>"
                            >
                                <input
                                    type="checkbox"
                                    value="<?php echo htmlspecialchars($subCategory['name']); ?>"
                                    data-filter-group="sub_category"
                                    <?php echo $selectedSubCategory === $subCategory['name'] ? 'checked' : ''; ?>
                                >
                                <span><?php echo htmlspecialchars($subCategory['name']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="filter-group">
                    <h3><i class="fa-solid fa-sliders"></i> Other Options</h3>
                    <?php foreach ($options as $option): ?>
                        <label class="filter-option">
                            <input type="checkbox" value="<?php echo htmlspecialchars($option); ?>" data-filter-group="option" <?php echo in_array($option, $selectedOptions, true) ? 'checked' : ''; ?>>
                            <span><?php echo htmlspecialchars($option); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="filter-group">
                    <h3><i class="fa-solid fa-money-bill-wave"></i> Price Range</h3>
                    <div class="range-row range-row-double" data-price-range>
                        <div class="range-track">
                            <span class="range-track-fill" data-range-fill></span>
                        </div>
                        <input type="range" id="priceMinRange" min="0" max="<?php echo $maxPrice; ?>" value="0" step="100000">
                        <input type="range" id="priceMaxRange" min="0" max="<?php echo $maxPrice; ?>" value="<?php echo $maxPrice; ?>" step="100000">
                    </div>
                    <div class="range-labels">
                        <span id="priceMinLabel">0 MMK</span>
                        <span id="priceMaxLabel"><?php echo htmlspecialchars(number_format($maxPrice) . ' MMK'); ?></span>
                    </div>
                </div>

                <div class="filter-group">
                    <h3><i class="fa-solid fa-box-open"></i> Availability</h3>
                    <?php foreach ($availability as $status): ?>
                        <label class="filter-option">
                            <input type="checkbox" value="<?php echo htmlspecialchars($status); ?>" data-filter-group="availability">
                            <span><?php echo htmlspecialchars($status); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </aside>

            <section class="product-list-section">
                <div class="product-grid">
                    <?php foreach ($products as $product): ?>
                        <article
                            class="product-card"
                            data-category="<?php echo htmlspecialchars($product['category']); ?>"
                            data-brand="<?php echo htmlspecialchars($product['brand']); ?>"
                            data-sub-category="<?php echo htmlspecialchars((string) ($product['sub_category'] ?? '')); ?>"
                            data-tags="<?php echo htmlspecialchars(implode(',', $product['tags'])); ?>"
                            data-availability="<?php echo htmlspecialchars($product['availability']); ?>"
                            data-price="<?php echo htmlspecialchars((string) $product['price_value']); ?>"
                        >
                            <div class="product-image">
                                <img src="<?php echo htmlspecialchars($product['image']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>" loading="lazy" decoding="async">
                            </div>
                            <h4><?php echo htmlspecialchars($product['name']); ?></h4>
                            <p class="brand"><?php echo htmlspecialchars($product['brand']); ?></p>
                            <div class="price-row">
                                <?php if (!empty($product['original'])): ?>
                                    <span class="original"><?php echo htmlspecialchars($product['original']); ?></span>
                                <?php endif; ?>
                                <span class="price"><?php echo htmlspecialchars($product['price']); ?></span>
                            </div>
                            <div class="discount-pill-slot">
                                <?php if (!empty($product['discount'])): ?>
                                    <div class="discount-pill"><?php echo htmlspecialchars($product['discount']); ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="sale-duration-slot">
                                <?php if (!empty($product['limited_time_sale_label'])): ?>
                                    <p class="sale-duration"><?php echo htmlspecialchars($product['limited_time_sale_label']); ?></p>
                                <?php endif; ?>
                            </div>
                            <a class="btn-add" href="<?php echo htmlspecialchars($productDetailsPath . '?id=' . (int) $product['product_id']); ?>">View Detail</a>
                        </article>
                    <?php endforeach; ?>
                    <div class="product-empty-state"<?php echo $products === [] ? '' : ' hidden'; ?>>
                        <h3>No products found</h3>
                        <p>Try changing the filters or search terms to see more items.</p>
                    </div>
                    <div class="product-loading" aria-hidden="true">
                        <div class="orbit-loader orbit-loader--filter" aria-hidden="true">
                            <span class="orbit-loader__core">
                                <img src="<?php echo htmlspecialchars(app_path('/storage/uploads/contents/logo.png')); ?>" alt="ZYPP Camera House">
                            </span>
                        </div>
                    </div>
                </div>
                <div class="pagination" data-pagination></div>
            </section>
        </div>
    </main>

    <?php include __DIR__ . '/footer.php'; ?>
    <script src="<?php echo htmlspecialchars($productsJsPath); ?>"></script>
</body>
</html>
