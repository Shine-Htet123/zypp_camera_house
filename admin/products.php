<?php
require_once __DIR__ . '/../config/admin_bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../database/catalog.php';
require_once __DIR__ . '/../database/admin/catalog_management.php';

$setFlash = static function (string $message, string $type = 'success'): void {
    $_SESSION['admin_products_flash'] = [
        'message' => $message,
        'type' => $type,
    ];
};

$consumeFlash = static function (): ?array {
    $flash = $_SESSION['admin_products_flash'] ?? null;
    unset($_SESSION['admin_products_flash']);
    return is_array($flash) ? $flash : null;
};

$isAjaxRequest = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
$respondJson = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['product_action'] ?? '') === 'delete') {
    try {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $deleteResult = admin_product_delete($productId);
        if ($isAjaxRequest) {
            $respondJson([
                'success' => true,
                'message' => (string) ($deleteResult['message'] ?? 'Product deleted successfully.'),
                'product_id' => $productId,
                'action' => (string) ($deleteResult['action'] ?? 'deleted'),
                'visibility' => (int) ($deleteResult['visibility'] ?? 1),
                'stock_quantity' => (int) ($deleteResult['stock_quantity'] ?? 0),
            ]);
        }

        $setFlash((string) ($deleteResult['message'] ?? 'Product deleted successfully.'));
    } catch (Throwable $exception) {
        if ($isAjaxRequest) {
            $respondJson([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        $setFlash($exception->getMessage(), 'error');
    }

    header('Location: ' . app_path('/admin/products.php'));
    exit;
}

$flash = $consumeFlash();
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$normalizeList = static function (string $key): array {
    $values = $_GET[$key] ?? [];
    if (!is_array($values)) {
        $values = [$values];
    }

    return array_values(array_unique(array_filter(array_map(
        static fn ($value): string => trim((string) $value),
        $values
    ), static fn (string $value): bool => $value !== '')));
};

$selectedCategories = $normalizeList('cat');
$selectedBrands = $normalizeList('brand');
$selectedStock = array_values(array_filter(array_map(
    static fn (string $value): string => strtolower($value),
    $normalizeList('stock')
), static function (string $value): bool {
    return in_array($value, ['in', 'low', 'out'], true);
}));
$productFilters = [
    'q' => $searchQuery,
    'cat' => $selectedCategories,
    'brand' => $selectedBrands,
    'stock' => $selectedStock,
];
$productsPerPage = 9;
$requestedPage = max(1, (int) ($_GET['page'] ?? 1));
$totalProducts = catalog_count_admin_products($productFilters);
$totalPages = max(1, (int) ceil($totalProducts / $productsPerPage));
$currentPage = min($requestedPage, $totalPages);
$products = catalog_fetch_admin_products($productFilters, $productsPerPage, ($currentPage - 1) * $productsPerPage);
$categories = catalog_fetch_category_options();
$brands = catalog_fetch_brand_options();
$productsCssVersion = app_asset_version('admin/assets/css/products.css');
$productsJsVersion = app_asset_version('admin/assets/js/products.js');
$buildProductsPageUrl = static function (int $page) use ($searchQuery, $selectedCategories, $selectedBrands, $selectedStock): string {
    $params = [];
    if ($searchQuery !== '') {
        $params['q'] = $searchQuery;
    }
    if ($selectedCategories !== []) {
        $params['cat'] = $selectedCategories;
    }
    if ($selectedBrands !== []) {
        $params['brand'] = $selectedBrands;
    }
    if ($selectedStock !== []) {
        $params['stock'] = $selectedStock;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }

    $queryString = http_build_query($params);
    return app_path('/admin/products.php' . ($queryString !== '' ? '?' . $queryString : ''));
};
$paginationItems = static function (int $currentPage, int $totalPages): array {
    if ($totalPages <= 7) {
        return array_map(
            static fn (int $page): array => ['type' => 'page', 'page' => $page],
            range(1, $totalPages)
        );
    }

    $windowSize = 5;
    $firstPage = 1;
    $lastPage = $totalPages;
    $windowStart = max(2, $currentPage - 2);
    $windowEnd = min($lastPage - 1, $windowStart + $windowSize - 1);
    $windowStart = max(2, $windowEnd - $windowSize + 1);

    $pages = [$firstPage];
    if ($windowStart > 2) {
        $pages[] = 'ellipsis';
    }

    foreach (range($windowStart, $windowEnd) as $page) {
        $pages[] = $page;
    }

    if ($windowEnd < $lastPage - 1) {
        $pages[] = 'ellipsis';
    }
    $pages[] = $lastPage;

    return array_map(static function ($item): array {
        return $item === 'ellipsis'
            ? ['type' => 'ellipsis']
            : ['type' => 'page', 'page' => (int) $item];
    }, $pages);
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include __DIR__ . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_path('/admin/assets/css/products.css?v=' . (int) $productsCssVersion)); ?>">
</head>
<body class="admin-page">
    <?php include __DIR__ . '/navbar.php'; ?>

    <main class="admin-content admin-products">
        <header class="products-header">
            <h1>Products</h1>
            <div class="products-controls">
                <form class="products-search-form admin-search-form" method="get" action="<?php echo htmlspecialchars(app_path('/admin/products.php')); ?>">
                    <?php foreach ($selectedCategories as $categoryName): ?>
                        <input type="hidden" name="cat[]" value="<?php echo htmlspecialchars($categoryName); ?>">
                    <?php endforeach; ?>
                    <?php foreach ($selectedBrands as $brandName): ?>
                        <input type="hidden" name="brand[]" value="<?php echo htmlspecialchars($brandName); ?>">
                    <?php endforeach; ?>
                    <?php foreach ($selectedStock as $stockValue): ?>
                        <input type="hidden" name="stock[]" value="<?php echo htmlspecialchars($stockValue); ?>">
                    <?php endforeach; ?>
                    <div class="search-box admin-search-box">
                        <input type="search" id="productSearch" name="q" placeholder="Search your product..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                        <button type="submit" class="search-icon" id="productSearchBtn" aria-label="Search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </button>
                    </div>
                    <button type="submit" class="btn btn-primary search-trigger admin-search-submit" id="productSearchTrigger">Search</button>
                    <a href="<?php echo htmlspecialchars(app_path('/admin/products.php')); ?>" class="btn admin-show-all">Show All</a>
                </form>
                <a href="<?php echo htmlspecialchars(app_path('/admin/product-add.php')); ?>" class="btn btn-success btn-new-product">+ New Product</a>
                <div class="filter-wrapper">
                    <button type="button" class="btn btn-filter" aria-label="Filter" id="filterToggle">
                        <i class="fa-solid fa-filter"></i>
                    </button>
                    <div class="filter-dropdown" id="filterDropdown">
                        <form class="filter-form" id="filterForm" method="get" action="<?php echo htmlspecialchars(app_path('/admin/products.php')); ?>">
                            <?php if ($searchQuery !== ''): ?>
                                <input type="hidden" name="q" value="<?php echo htmlspecialchars($searchQuery); ?>">
                            <?php endif; ?>
                            <div class="filter-group">
                                <div class="filter-title">Category</div>
                                <?php foreach ($categories as $category): ?>
                                    <label><input type="checkbox" name="cat[]" value="<?php echo htmlspecialchars($category['name']); ?>" <?php echo in_array((string) $category['name'], $selectedCategories, true) ? 'checked' : ''; ?>> <?php echo htmlspecialchars($category['name']); ?></label>
                                <?php endforeach; ?>
                            </div>
                            <div class="filter-group">
                                <div class="filter-title">Brand</div>
                                <?php foreach ($brands as $brand): ?>
                                    <label><input type="checkbox" name="brand[]" value="<?php echo htmlspecialchars($brand['name']); ?>" <?php echo in_array((string) $brand['name'], $selectedBrands, true) ? 'checked' : ''; ?>> <?php echo htmlspecialchars($brand['name']); ?></label>
                                <?php endforeach; ?>
                            </div>
                            <div class="filter-group">
                                <div class="filter-title">Stock</div>
                                <label><input type="checkbox" name="stock[]" value="in" <?php echo in_array('in', $selectedStock, true) ? 'checked' : ''; ?>> In Stock</label>
                                <label><input type="checkbox" name="stock[]" value="low" <?php echo in_array('low', $selectedStock, true) ? 'checked' : ''; ?>> Low Stock</label>
                                <label><input type="checkbox" name="stock[]" value="out" <?php echo in_array('out', $selectedStock, true) ? 'checked' : ''; ?>> Out of Stock</label>
                            </div>
                            <div class="filter-actions">
                                <button type="button" class="filter-clear" id="filterClear">Clear</button>
                                <button type="submit" class="filter-apply">Apply</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <?php if (!empty($products)): ?>
            <section class="products-grid" id="productsGrid">
                <?php foreach ($products as $product): ?>
                    <article
                        class="product-card"
                        data-product-id="<?php echo (int) $product['product_id']; ?>"
                        data-category="<?php echo htmlspecialchars($product['category_name']); ?>"
                        data-brand="<?php echo htmlspecialchars($product['brand_name']); ?>"
                        data-stock="<?php echo (int) $product['stock_quantity']; ?>"
                        data-visibility="<?php echo !empty($product['visibility']) ? '1' : '0'; ?>"
                    >
                        <div class="product-image">
                            <img src="<?php echo htmlspecialchars($product['image_url']); ?>" alt="<?php echo htmlspecialchars($product['name']); ?>">
                        </div>
                        <div class="product-body">
                            <h3 class="product-name"><?php echo htmlspecialchars($product['name']); ?></h3>
                            <div class="product-brand"><?php echo htmlspecialchars($product['brand_name']); ?></div>
                            <div class="product-visibility <?php echo !empty($product['visibility']) ? 'visible' : 'hidden'; ?>">
                                <?php echo !empty($product['visibility']) ? 'Visible' : 'Hidden'; ?>
                            </div>
                            <div class="product-price"><?php echo htmlspecialchars(number_format((float) $product['price']) . ' MMK'); ?></div>
                            <div class="product-stock">
                                <span class="label">Stock:</span>
                                <span class="value"><?php echo (int) $product['stock_quantity']; ?></span>
                            </div>
                        </div>
                        <div class="product-actions">
                            <a href="<?php echo htmlspecialchars(app_path('/admin/product-edit.php?id=' . (int) $product['product_id'])); ?>" class="icon-btn edit" aria-label="Edit product">
                                <i class="fa-regular fa-pen-to-square"></i>
                            </a>
                            <button
                                type="button"
                                class="icon-btn delete"
                                data-product-id="<?php echo (int) $product['product_id']; ?>"
                            >
                                <i class="fa-regular fa-trash-can"></i>
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>

            <nav class="products-pagination" aria-label="Products pagination">
                <a class="pager-btn prev <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>" href="<?php echo htmlspecialchars($buildProductsPageUrl(max(1, $currentPage - 1))); ?>" aria-label="Previous page" <?php echo $currentPage <= 1 ? 'aria-disabled="true"' : ''; ?>>
                    <i class="fa-solid fa-chevron-left"></i>
                </a>
                <?php foreach ($paginationItems($currentPage, $totalPages) as $paginationItem): ?>
                    <?php if ($paginationItem['type'] === 'ellipsis'): ?>
                        <span class="page-ellipsis" aria-hidden="true">&hellip;</span>
                        <?php continue; ?>
                    <?php endif; ?>
                    <?php $pageNumber = (int) $paginationItem['page']; ?>
                    <a class="page-number <?php echo $pageNumber === $currentPage ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($buildProductsPageUrl($pageNumber)); ?>" <?php echo $pageNumber === $currentPage ? 'aria-current="page"' : ''; ?>>
                        <?php echo (int) $pageNumber; ?>
                    </a>
                <?php endforeach; ?>
                <a class="pager-btn next <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>" href="<?php echo htmlspecialchars($buildProductsPageUrl(min($totalPages, $currentPage + 1))); ?>" aria-label="Next page" <?php echo $currentPage >= $totalPages ? 'aria-disabled="true"' : ''; ?>>
                    <i class="fa-solid fa-chevron-right"></i>
                </a>
            </nav>
        <?php else: ?>
            <div class="products-empty-state">No products found.</div>
        <?php endif; ?>
    </main>

    <form id="productDeleteForm" method="post" hidden>
        <input type="hidden" name="product_action" value="delete">
        <input type="hidden" name="product_id" value="">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        window.adminProductsFlash = <?php echo json_encode($flash, JSON_UNESCAPED_SLASHES); ?>;
    </script>
    <script src="<?php echo htmlspecialchars(app_path('/admin/assets/js/products.js?v=' . (int) $productsJsVersion)); ?>"></script>
    <script src="<?php echo htmlspecialchars(app_path('/admin/assets/js/admin.js')); ?>"></script>
</body>
</html>


