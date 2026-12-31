<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';

function catalog_table_exists(string $tableName): bool
{
    static $tableMap = [];

    if (array_key_exists($tableName, $tableMap)) {
        return $tableMap[$tableName];
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
    );
    $statement->execute([':table_name' => $tableName]);

    return $tableMap[$tableName] = ((int) $statement->fetchColumn()) > 0;
}

function catalog_ensure_sort_order_column(string $tableName, string $afterColumn): void
{
    static $ensured = [];

    if (isset($ensured[$tableName])) {
        return;
    }

    if (!catalog_table_exists($tableName)) {
        $ensured[$tableName] = true;
        return;
    }

    if (!database_column_exists($tableName, 'sort_order')) {
        $pdo = get_database_connection();
        $pdo->exec(
            'ALTER TABLE ' . $tableName . '
             ADD COLUMN sort_order INT(11) NOT NULL DEFAULT 0 AFTER ' . $afterColumn
        );
        $pdo->exec(
            'UPDATE ' . $tableName . '
             SET sort_order = ' . $afterColumn . '
             WHERE sort_order = 0'
        );
    }

    $ensured[$tableName] = true;
}

function catalog_usp_sections_table(): string
{
    return 'unique_selling_point_sections';
}

function catalog_usp_items_table(): string
{
    return 'unique_selling_point_items';
}

function catalog_product_compatibility_table(): string
{
    return 'product_compatibility';
}

function catalog_ensure_product_compatibility_table(): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $pdo = get_database_connection();
    $table = catalog_product_compatibility_table();
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
    );
    $statement->execute([':table_name' => $table]);
    $tableExists = ((int) $statement->fetchColumn()) > 0;

    if (!$tableExists) {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS ' . $table . ' (
                id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                accessory_product_id BIGINT(20) UNSIGNED NOT NULL,
                compatible_product_id BIGINT(20) UNSIGNED NOT NULL,
                sort_order INT(11) NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                UNIQUE KEY uq_product_compatibility_pair (accessory_product_id, compatible_product_id),
                KEY fk_product_compatibility_accessory (accessory_product_id),
                KEY fk_product_compatibility_target (compatible_product_id),
                CONSTRAINT fk_product_compatibility_accessory
                    FOREIGN KEY (accessory_product_id) REFERENCES products (product_id)
                    ON DELETE CASCADE,
                CONSTRAINT fk_product_compatibility_target
                    FOREIGN KEY (compatible_product_id) REFERENCES products (product_id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
        );
    }

    $ensured = true;
}

function catalog_ensure_unique_selling_point_tables(): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $pdo = get_database_connection();
    $uspSectionsTable = catalog_usp_sections_table();
    $uspItemsTable = catalog_usp_items_table();

    $tableExists = static function (string $tableName) use ($pdo): bool {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name'
        );
        $statement->execute([':table_name' => $tableName]);
        return ((int) $statement->fetchColumn()) > 0;
    };

    $hasUspSections = $tableExists($uspSectionsTable);
    $hasUspItems = $tableExists($uspItemsTable);
    $hasLegacySections = $tableExists('cms_sections');
    $hasLegacyItems = $tableExists('cms_items');

    if (!$hasUspSections && !$hasUspItems && $hasLegacySections && $hasLegacyItems) {
        $pdo->exec(
            'RENAME TABLE cms_sections TO ' . $uspSectionsTable . ', cms_items TO ' . $uspItemsTable
        );
        $hasUspSections = true;
        $hasUspItems = true;
    }

    if (!$hasUspSections) {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS ' . $uspSectionsTable . ' (
                section_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(150) NOT NULL,
                page VARCHAR(100) NOT NULL,
                type VARCHAR(100) NOT NULL,
                position INT(11) NOT NULL DEFAULT 0,
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (section_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
        );
    }

    if (!$hasUspItems) {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS ' . $uspItemsTable . ' (
                item_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                section_id BIGINT(20) UNSIGNED NOT NULL,
                title VARCHAR(255) DEFAULT NULL,
                title_color VARCHAR(30) DEFAULT NULL,
                subtitle TEXT DEFAULT NULL,
                subtitle_color VARCHAR(30) DEFAULT NULL,
                link_url VARCHAR(255) DEFAULT NULL,
                button1_url VARCHAR(255) DEFAULT NULL,
                button1_background_color VARCHAR(30) DEFAULT NULL,
                button1_text_color VARCHAR(30) DEFAULT NULL,
                button2_url VARCHAR(255) DEFAULT NULL,
                button2_background_color VARCHAR(30) DEFAULT NULL,
                button2_text_color VARCHAR(30) DEFAULT NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                PRIMARY KEY (item_id),
                KEY fk_unique_selling_point_items_section (section_id),
                CONSTRAINT fk_unique_selling_point_items_section
                    FOREIGN KEY (section_id) REFERENCES ' . $uspSectionsTable . ' (section_id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
        );
    }

    $subtitleTypeStatement = $pdo->prepare(
        'SELECT DATA_TYPE
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND COLUMN_NAME = :column_name
         LIMIT 1'
    );
    $subtitleTypeStatement->execute([
        ':table_name' => $uspItemsTable,
        ':column_name' => 'subtitle',
    ]);
    $subtitleType = strtolower((string) $subtitleTypeStatement->fetchColumn());
    if ($subtitleType !== 'text') {
        $pdo->exec(
            'ALTER TABLE ' . $uspItemsTable . '
             MODIFY COLUMN subtitle TEXT DEFAULT NULL'
        );
    }

    $ensured = true;
}

function catalog_slug(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/i', '-', $value) ?? '';
    return trim($value, '-');
}

function catalog_normalize_public_file_path(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }

    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }

    $normalizedPath = '/' . ltrim($path, '/');
    $basePath = app_base_path();

    if ($basePath !== '' && ($normalizedPath === $basePath || str_starts_with($normalizedPath, $basePath . '/'))) {
        return $normalizedPath;
    }

    return '/' . ltrim($normalizedPath, '/');
}

function catalog_local_file_exists(?string $path): bool
{
    $normalizedPath = catalog_normalize_public_file_path($path);
    if ($normalizedPath === '') {
        return false;
    }

    if (str_starts_with($normalizedPath, 'http://') || str_starts_with($normalizedPath, 'https://')) {
        return true;
    }

    $basePath = app_base_path();
    if ($basePath !== '' && ($normalizedPath === $basePath || str_starts_with($normalizedPath, $basePath . '/'))) {
        $normalizedPath = substr($normalizedPath, strlen($basePath));
        $normalizedPath = $normalizedPath === false ? '' : $normalizedPath;
    }

    $relativePath = ltrim((string) $normalizedPath, '/');
    if ($relativePath === '') {
        return false;
    }

    return is_file(app_project_path($relativePath));
}

function catalog_public_file_url(?string $path, string $fallback = '/storage/uploads/products/placeholder-camera.png'): string
{
    $path = trim((string) $path);
    if ($path === '' || !catalog_local_file_exists($path)) {
        $path = $fallback;
    }

    $normalizedPath = catalog_normalize_public_file_path($path);
    if ($normalizedPath === '') {
        return '';
    }

    if (str_starts_with($normalizedPath, 'http://') || str_starts_with($normalizedPath, 'https://')) {
        return $normalizedPath;
    }

    return app_path($normalizedPath);
}

function catalog_resolve_product_image_url(int $productId, ?string $preferredPath = null): string
{
    static $resolvedUrls = [];

    $preferredPath = trim((string) $preferredPath);
    $cacheKey = $productId . '|' . $preferredPath;
    if (array_key_exists($cacheKey, $resolvedUrls)) {
        return $resolvedUrls[$cacheKey];
    }

    if ($preferredPath !== '' && catalog_local_file_exists($preferredPath)) {
        return $resolvedUrls[$cacheKey] = catalog_public_file_url($preferredPath);
    }

    if ($productId > 0) {
        $pdo = get_database_connection();
        $statement = $pdo->prepare(
            'SELECT image_file
             FROM product_images
             WHERE product_id = :product_id
             ORDER BY is_primary DESC, image_id ASC'
        );
        $statement->execute([':product_id' => $productId]);

        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $candidatePath) {
            $candidatePath = trim((string) $candidatePath);
            if ($candidatePath !== '' && catalog_local_file_exists($candidatePath)) {
                return $resolvedUrls[$cacheKey] = catalog_public_file_url($candidatePath);
            }
        }
    }

    return $resolvedUrls[$cacheKey] = catalog_public_file_url($preferredPath);
}

function catalog_fetch_unique_selling_points_for_product_detail(): array
{
    catalog_ensure_unique_selling_point_tables();

    $uspSectionsTable = catalog_usp_sections_table();
    $uspItemsTable = catalog_usp_items_table();
    if (!catalog_table_exists($uspSectionsTable) || !catalog_table_exists($uspItemsTable)) {
        return [];
    }

    $pdo = get_database_connection();

    try {
        $statement = $pdo->prepare(
            'SELECT
                ci.item_id,
                ci.title,
                ci.subtitle,
                ci.link_url,
                ci.active
             FROM ' . $uspItemsTable . ' ci
             INNER JOIN ' . $uspSectionsTable . ' cs ON cs.section_id = ci.section_id
             WHERE cs.page = :page
               AND cs.type = :type
               AND cs.active = 1
               AND ci.active = 1
             ORDER BY ci.item_id ASC'
        );
        $statement->execute([
            ':page' => 'home',
            ':type' => 'unique_selling_points',
        ]);

        $items = $statement->fetchAll();
        foreach ($items as &$item) {
            $item['icon_url'] = catalog_public_file_url($item['link_url'], '');
        }
        unset($item);

        return $items;
    } catch (Throwable $exception) {
        return [];
    }
}

function catalog_fetch_brand_options(): array
{
    $pdo = get_database_connection();
    catalog_ensure_sort_order_column('brands', 'brand_id');
    $statement = $pdo->query('SELECT brand_id, name, logo_file, featured, sort_order FROM brands ORDER BY sort_order ASC, brand_id ASC');

    return $statement->fetchAll();
}

function catalog_fetch_category_options(): array
{
    $pdo = get_database_connection();
    catalog_ensure_sort_order_column('categories', 'category_id');
    $statement = $pdo->query('SELECT category_id, name, featured, category_img, sort_order FROM categories ORDER BY sort_order ASC, category_id ASC');

    return $statement->fetchAll();
}

function catalog_category_sub_categories_table(): string
{
    return 'category_sub_categories';
}

function catalog_ensure_category_sub_categories_table(): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $pdo = get_database_connection();
    $table = catalog_category_sub_categories_table();
    catalog_ensure_sort_order_column('sub_categories', 'sub_category_id');
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS ' . $table . ' (
            category_id BIGINT(20) UNSIGNED NOT NULL,
            sub_category_id BIGINT(20) UNSIGNED NOT NULL,
            sort_order INT(11) NOT NULL DEFAULT 0,
            PRIMARY KEY (category_id, sub_category_id),
            KEY idx_category_sub_categories_sub_category (sub_category_id),
            CONSTRAINT fk_category_sub_categories_category
                FOREIGN KEY (category_id) REFERENCES categories (category_id)
                ON DELETE CASCADE,
            CONSTRAINT fk_category_sub_categories_sub_category
                FOREIGN KEY (sub_category_id) REFERENCES sub_categories (sub_category_id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
    );

    if (database_column_exists('sub_categories', 'category_id')) {
        $pdo->exec(
            'INSERT IGNORE INTO ' . $table . ' (category_id, sub_category_id, sort_order)
             SELECT category_id, sub_category_id, sort_order
             FROM sub_categories
             WHERE category_id IS NOT NULL AND category_id > 0'
        );
    }

    $ensured = true;
}

function catalog_fetch_sub_category_options(?int $categoryId = null): array
{
    $pdo = get_database_connection();
    catalog_ensure_category_sub_categories_table();
    catalog_ensure_sort_order_column('sub_categories', 'sub_category_id');
    $table = catalog_category_sub_categories_table();
    $sql = '
        SELECT
            sc.sub_category_id,
            COALESCE(MIN(csc.category_id), sc.category_id) AS category_id,
            sc.name,
            sc.featured,
            sc.sort_order,
            GROUP_CONCAT(DISTINCT csc.category_id ORDER BY c.sort_order ASC, c.category_id ASC SEPARATOR ",") AS category_ids,
            GROUP_CONCAT(DISTINCT c.name ORDER BY c.sort_order ASC, c.category_id ASC SEPARATOR ", ") AS category_name
        FROM sub_categories sc
        LEFT JOIN ' . $table . ' csc ON csc.sub_category_id = sc.sub_category_id
        LEFT JOIN categories c ON c.category_id = csc.category_id
    ';
    $bindings = [];
    if ($categoryId !== null && $categoryId > 0) {
        $sql .= ' WHERE csc.category_id = :category_id';
        $bindings[':category_id'] = $categoryId;
    }
    $sql .= ' GROUP BY sc.sub_category_id, sc.category_id, sc.name, sc.featured, sc.sort_order
        ORDER BY sc.sort_order ASC, sc.sub_category_id ASC';

    $statement = $pdo->prepare($sql);
    $statement->execute($bindings);
    $rows = $statement->fetchAll();
    foreach ($rows as &$row) {
        $row['category_ids'] = array_values(array_filter(
            array_map('intval', explode(',', (string) ($row['category_ids'] ?? ''))),
            static fn (int $id): bool => $id > 0
        ));
    }
    unset($row);

    return $rows;
}

function catalog_fetch_nav_categories(): array
{
    $pdo = get_database_connection();
    catalog_ensure_category_sub_categories_table();
    catalog_ensure_sort_order_column('categories', 'category_id');
    catalog_ensure_sort_order_column('sub_categories', 'sub_category_id');
    $table = catalog_category_sub_categories_table();
    $statement = $pdo->query(
        'SELECT
            c.category_id,
            c.name AS category_name,
            c.sort_order,
            sc.sub_category_id,
            sc.name AS sub_category_name
        FROM categories c
        LEFT JOIN ' . $table . ' csc ON csc.category_id = c.category_id
        LEFT JOIN sub_categories sc ON sc.sub_category_id = csc.sub_category_id
        ORDER BY c.sort_order ASC, c.category_id ASC, sc.sort_order ASC, sc.sub_category_id ASC'
    );

    $categories = [];
    foreach ($statement->fetchAll() as $row) {
        $categoryId = (int) $row['category_id'];
        if (!isset($categories[$categoryId])) {
            $categories[$categoryId] = [
                'category_id' => $categoryId,
                'name' => (string) $row['category_name'],
                'slug' => catalog_slug((string) $row['category_name']),
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'sub_categories' => [],
            ];
        }

        if (!empty($row['sub_category_id'])) {
            $categories[$categoryId]['sub_categories'][] = [
                'sub_category_id' => (int) $row['sub_category_id'],
                'name' => (string) $row['sub_category_name'],
                'slug' => catalog_slug((string) $row['sub_category_name']),
            ];
        }
    }

    $items = array_values($categories);
    usort($items, static function (array $left, array $right): int {
        $leftIsAccessories = catalog_is_accessories_category_id((int) ($left['category_id'] ?? 0));
        $rightIsAccessories = catalog_is_accessories_category_id((int) ($right['category_id'] ?? 0));

        if ($leftIsAccessories !== $rightIsAccessories) {
            return $leftIsAccessories ? 1 : -1;
        }

        $sortCompare = ((int) ($left['sort_order'] ?? 0)) <=> ((int) ($right['sort_order'] ?? 0));
        return $sortCompare !== 0
            ? $sortCompare
            : ((int) ($left['category_id'] ?? 0)) <=> ((int) ($right['category_id'] ?? 0));
    });

    $hasAccessories = false;
    foreach ($items as $item) {
        $itemName = catalog_slug((string) ($item['name'] ?? ''));
        if ($itemName === 'accessories' || $itemName === 'accessory') {
            $hasAccessories = true;
            break;
        }
    }

    if (!$hasAccessories) {
        $items[] = [
            'category_id' => 0,
            'name' => 'Accessories',
            'slug' => 'accessories',
            'sub_categories' => [],
        ];
    }

    return $items;
}

function catalog_fetch_nav_brands(): array
{
    $brands = catalog_fetch_brand_options();
    foreach ($brands as &$brand) {
        $brand['slug'] = catalog_slug((string) $brand['name']);
    }

    return $brands;
}

function catalog_build_admin_products_filter_sql(array $filters, array &$bindings): string
{
    $sql = ' WHERE 1 = 1';
    $query = trim((string) ($filters['q'] ?? ''));
    if ($query !== '') {
        $sql .= ' AND (
            p.name LIKE :query_name
            OR b.name LIKE :query_brand
            OR c.name LIKE :query_category
            OR COALESCE(sc.name, "") LIKE :query_sub_category
        )';
        $queryBinding = '%' . $query . '%';
        $bindings[':query_name'] = $queryBinding;
        $bindings[':query_brand'] = $queryBinding;
        $bindings[':query_category'] = $queryBinding;
        $bindings[':query_sub_category'] = $queryBinding;
    }

    $addInFilter = static function (string $column, string $prefix, array $values) use (&$sql, &$bindings): void {
        $values = array_values(array_unique(array_filter(array_map(
            static fn ($value): string => trim((string) $value),
            $values
        ), static fn (string $value): bool => $value !== '')));

        if ($values === []) {
            return;
        }

        $placeholders = [];
        foreach ($values as $index => $value) {
            $placeholder = ':' . $prefix . '_' . $index;
            $placeholders[] = $placeholder;
            $bindings[$placeholder] = $value;
        }

        $sql .= ' AND ' . $column . ' IN (' . implode(', ', $placeholders) . ')';
    };

    $categories = $filters['cat'] ?? [];
    $brands = $filters['brand'] ?? [];
    $stocks = $filters['stock'] ?? [];
    $addInFilter('c.name', 'category', is_array($categories) ? $categories : [$categories]);
    $addInFilter('b.name', 'brand', is_array($brands) ? $brands : [$brands]);

    $stockValues = array_values(array_unique(array_filter(array_map(
        static fn ($value): string => trim(strtolower((string) $value)),
        is_array($stocks) ? $stocks : [$stocks]
    ), static fn (string $value): bool => in_array($value, ['in', 'low', 'out'], true))));

    if ($stockValues !== []) {
        $stockClauses = [];
        foreach ($stockValues as $stockValue) {
            if ($stockValue === 'out') {
                $stockClauses[] = 'p.stock_quantity <= 0';
            } elseif ($stockValue === 'low') {
                $stockClauses[] = '(p.stock_quantity > 0 AND p.stock_quantity <= 10)';
            } elseif ($stockValue === 'in') {
                $stockClauses[] = 'p.stock_quantity > 10';
            }
        }

        if ($stockClauses !== []) {
            $sql .= ' AND (' . implode(' OR ', $stockClauses) . ')';
        }
    }

    return $sql;
}

function catalog_count_admin_products(array $filters = []): int
{
    $pdo = get_database_connection();
    catalog_ensure_category_sub_categories_table();
    $table = catalog_category_sub_categories_table();
    $bindings = [];
    $sql = 'SELECT COUNT(*)
         FROM products p
         INNER JOIN brands b ON b.brand_id = p.brand_id
         INNER JOIN categories c ON c.category_id = p.category_id
         LEFT JOIN sub_categories sc ON sc.sub_category_id = p.sub_category_id
         LEFT JOIN ' . $table . ' csc ON csc.category_id = p.category_id AND csc.sub_category_id = p.sub_category_id'
        . catalog_build_admin_products_filter_sql($filters, $bindings);

    $statement = $pdo->prepare($sql);
    $statement->execute($bindings);

    return (int) $statement->fetchColumn();
}

function catalog_fetch_admin_products(array $filters = [], ?int $limit = null, int $offset = 0): array
{
    $pdo = get_database_connection();
    catalog_ensure_category_sub_categories_table();
    $table = catalog_category_sub_categories_table();
    $bindings = [];
    $sql = 'SELECT
            p.product_id,
            p.name,
            p.price,
            p.stock_quantity,
            p.visibility,
            p.is_featured,
            b.name AS brand_name,
            c.name AS category_name,
            sc.name AS sub_category_name,
            (
                SELECT pi.image_file
                FROM product_images pi
                WHERE pi.product_id = p.product_id
                ORDER BY pi.is_primary DESC, pi.image_id ASC
                LIMIT 1
            ) AS image_file
         FROM products p
         INNER JOIN brands b ON b.brand_id = p.brand_id
         INNER JOIN categories c ON c.category_id = p.category_id
         LEFT JOIN sub_categories sc ON sc.sub_category_id = p.sub_category_id
         LEFT JOIN ' . $table . ' csc ON csc.category_id = p.category_id AND csc.sub_category_id = p.sub_category_id'
        . catalog_build_admin_products_filter_sql($filters, $bindings);

    $sql .= ' ORDER BY p.product_id DESC';

    $statement = $pdo->prepare($sql);
    foreach ($bindings as $key => $value) {
        $statement->bindValue($key, $value);
    }

    if ($limit !== null) {
        $sql .= ' LIMIT :limit OFFSET :offset';
        $statement = $pdo->prepare($sql);
        foreach ($bindings as $key => $value) {
            $statement->bindValue($key, $value);
        }
        $statement->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $statement->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
    }

    $statement->execute();

    $products = $statement->fetchAll();
    foreach ($products as &$product) {
        $product['image_url'] = catalog_resolve_product_image_url((int) ($product['product_id'] ?? 0), $product['image_file'] ?? null);
    }

    return $products;
}

function catalog_fetch_dashboard_stock_items(int $limit = 12): array
{
    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT
            p.product_id,
            p.name,
            p.stock_quantity
         FROM products p
         ORDER BY
            CASE
                WHEN p.stock_quantity <= 0 THEN 0
                WHEN p.stock_quantity <= 10 THEN 1
                ELSE 2
            END ASC,
            p.stock_quantity ASC,
            p.product_id ASC
         LIMIT :limit'
    );
    $statement->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
    $statement->execute();

    $items = $statement->fetchAll();
    foreach ($items as &$item) {
        $quantity = (int) $item['stock_quantity'];
        if ($quantity <= 0) {
            $item['status'] = 'Out of Stock';
            $item['status_class'] = 'out-stock';
        } elseif ($quantity <= 10) {
            $item['status'] = 'Low Stock';
            $item['status_class'] = 'low-stock';
        } else {
            $item['status'] = 'In Stock';
            $item['status_class'] = 'in-stock';
        }
    }

    return $items;
}

function catalog_fetch_product_images(int $productId): array
{
    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT image_id, image_file, is_primary
         FROM product_images
         WHERE product_id = :product_id
         ORDER BY is_primary DESC, image_id ASC'
    );
    $statement->execute([':product_id' => $productId]);
    $images = $statement->fetchAll();

    foreach ($images as &$image) {
        $image['url'] = catalog_public_file_url($image['image_file']);
    }

    return $images;
}

function catalog_fetch_product_specs(int $productId): array
{
    $pdo = get_database_connection();
    catalog_ensure_sort_order_column('product_specifications', 'spec_id');
    $statement = $pdo->prepare(
        'SELECT spec_id, spec_name, spec_value, sort_order
         FROM product_specifications
         WHERE product_id = :product_id
         ORDER BY sort_order ASC, spec_id ASC'
    );
    $statement->execute([':product_id' => $productId]);
    return $statement->fetchAll();
}

function catalog_fetch_product_specs_map(array $productIds): array
{
    $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0)));
    if ($productIds === []) {
        return [];
    }

    $pdo = get_database_connection();
    catalog_ensure_sort_order_column('product_specifications', 'spec_id');
    $placeholders = implode(', ', array_fill(0, count($productIds), '?'));
    $statement = $pdo->prepare(
        'SELECT product_id, spec_id, spec_name, spec_value, sort_order
         FROM product_specifications
         WHERE product_id IN (' . $placeholders . ')
         ORDER BY product_id ASC, sort_order ASC, spec_id ASC'
    );
    $statement->execute($productIds);

    $grouped = [];
    foreach ($statement->fetchAll() ?: [] as $row) {
        $productId = (int) ($row['product_id'] ?? 0);
        if ($productId <= 0) {
            continue;
        }

        if (!isset($grouped[$productId])) {
            $grouped[$productId] = [];
        }

        $grouped[$productId][] = $row;
    }

    return $grouped;
}

function catalog_fetch_product_colors(int $productId): array
{
    if (!catalog_table_exists('product_colors')) {
        return [];
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT color_id, color_name, sort_order
         FROM product_colors
         WHERE product_id = :product_id
         ORDER BY sort_order ASC, color_id ASC'
    );
    $statement->execute([':product_id' => $productId]);
    return $statement->fetchAll();
}

function catalog_fetch_product_sizes(int $productId): array
{
    if (!catalog_table_exists('product_sizes')) {
        return [];
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT size_id, size_name, sort_order
         FROM product_sizes
         WHERE product_id = :product_id
         ORDER BY sort_order ASC, size_id ASC'
    );
    $statement->execute([':product_id' => $productId]);
    return $statement->fetchAll();
}

function catalog_find_accessories_category_id(): ?int
{
    static $categoryId = false;
    if ($categoryId !== false) {
        return $categoryId;
    }

    $pdo = get_database_connection();
    $statement = $pdo->query(
        'SELECT category_id, name
         FROM categories
         ORDER BY category_id ASC'
    );

    foreach ($statement->fetchAll() as $category) {
        $name = catalog_slug((string) ($category['name'] ?? ''));
        if ($name === 'accessories' || $name === 'accessory') {
            return $categoryId = (int) ($category['category_id'] ?? 0);
        }
    }

    return $categoryId = null;
}

function catalog_is_accessories_category_id(?int $categoryId): bool
{
    $accessoriesCategoryId = catalog_find_accessories_category_id();
    return $accessoriesCategoryId !== null && $accessoriesCategoryId > 0 && (int) $categoryId === $accessoriesCategoryId;
}

function catalog_fetch_compatible_product_options(?int $excludeProductId = null): array
{
    $pdo = get_database_connection();
    $accessoriesCategoryId = catalog_find_accessories_category_id();
    $sql = '
        SELECT
            p.product_id,
            p.name,
            p.visibility,
            b.name AS brand_name,
            c.name AS category_name
        FROM products p
        INNER JOIN brands b ON b.brand_id = p.brand_id
        INNER JOIN categories c ON c.category_id = p.category_id
        WHERE 1 = 1
    ';
    $bindings = [];

    if (($excludeProductId ?? 0) > 0) {
        $sql .= ' AND p.product_id <> :exclude_product_id';
        $bindings[':exclude_product_id'] = (int) $excludeProductId;
    }

    if ($accessoriesCategoryId !== null && $accessoriesCategoryId > 0) {
        $sql .= ' AND p.category_id <> :accessories_category_id';
        $bindings[':accessories_category_id'] = $accessoriesCategoryId;
    }

    $sql .= ' ORDER BY p.visibility DESC, p.name ASC, p.product_id ASC';

    $statement = $pdo->prepare($sql);
    $statement->execute($bindings);

    return $statement->fetchAll();
}

function catalog_fetch_compatible_product_ids_for_accessory(int $productId): array
{
    if ($productId <= 0) {
        return [];
    }

    catalog_ensure_product_compatibility_table();
    $table = catalog_product_compatibility_table();

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT compatible_product_id
         FROM ' . $table . '
         WHERE accessory_product_id = :product_id
         ORDER BY sort_order ASC, id ASC'
    );
    $statement->execute([':product_id' => $productId]);

    return array_values(array_filter(
        array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN)),
        static fn (int $id): bool => $id > 0
    ));
}

function catalog_fetch_product_row(int $productId, bool $includeHidden = false): ?array
{
    $pdo = get_database_connection();
    $sql = '
        SELECT
            p.product_id,
            p.name,
            p.description,
            p.price,
            p.stock_quantity,
            p.category_id,
            p.brand_id,
            p.sub_category_id,
            p.is_featured,
            p.visibility,
            p.created_at,
            b.name AS brand_name,
            c.name AS category_name,
            sc.name AS sub_category_name
        FROM products p
        INNER JOIN brands b ON b.brand_id = p.brand_id
        INNER JOIN categories c ON c.category_id = p.category_id
        LEFT JOIN sub_categories sc ON sc.sub_category_id = p.sub_category_id
        WHERE p.product_id = :product_id
    ';

    if (!$includeHidden) {
        $sql .= ' AND p.visibility = 1';
    }

    $sql .= ' LIMIT 1';

    $statement = $pdo->prepare($sql);
    $statement->execute([':product_id' => $productId]);
    $product = $statement->fetch();

    return $product ?: null;
}

function catalog_discount_parse_valid_users(?string $value): array
{
    $value = trim((string) $value);
    if ($value === '') {
        return [];
    }

    return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $item): bool => $item !== ''));
}

function catalog_fetch_discount_user_context(?int $userId): array
{
    if (($userId ?? 0) <= 0) {
        return [
            'user_id' => 0,
            'membership_tier_id' => null,
            'standard_tier_ids' => catalog_fetch_standard_discount_tier_ids(),
        ];
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT id, membership_tier_id
         FROM users
         WHERE id = :user_id
         LIMIT 1'
    );
    $statement->execute([':user_id' => (int) $userId]);
    $row = $statement->fetch();

    return [
        'user_id' => (int) ($row['id'] ?? $userId),
        'membership_tier_id' => $row && $row['membership_tier_id'] !== null ? (int) $row['membership_tier_id'] : null,
        'standard_tier_ids' => catalog_fetch_standard_discount_tier_ids(),
    ];
}

function catalog_discount_is_valid_for_user(array $discount, array $userContext): bool
{
    $validUsers = catalog_discount_parse_valid_users($discount['valid_user'] ?? null);
    if ($validUsers === []) {
        return true;
    }

    $membershipTierId = $userContext['membership_tier_id'] ?? null;
    if ($membershipTierId === null) {
        return in_array('standard', $validUsers, true);
    }

    if (in_array('tier:' . (int) $membershipTierId, $validUsers, true)) {
        return true;
    }

    return in_array('standard', $validUsers, true)
        && in_array((int) $membershipTierId, $userContext['standard_tier_ids'] ?? [], true);
}

function catalog_fetch_standard_discount_tier_ids(): array
{
    static $tierIds = null;
    if (is_array($tierIds)) {
        return $tierIds;
    }

    $pdo = get_database_connection();
    $statement = $pdo->query(
        'SELECT id, min_spent
         FROM membership_tiers
         ORDER BY min_spent ASC, id ASC'
    );

    $tierIds = [];
    $lowestMinSpent = null;
    foreach ($statement->fetchAll() as $tier) {
        $minSpent = (float) ($tier['min_spent'] ?? 0);
        if ($lowestMinSpent === null) {
            $lowestMinSpent = $minSpent;
        }

        if (abs($minSpent - $lowestMinSpent) > 0.00001) {
            break;
        }

        $tierIds[] = (int) $tier['id'];
    }

    return $tierIds;
}

function catalog_discount_status_key(array $discount, ?int $timestamp = null): string
{
    $now = $timestamp ?? time();

    $startDate = trim((string) ($discount['start_date'] ?? ''));
    $startTimestamp = $startDate !== '' ? strtotime($startDate) : false;
    if ($startTimestamp !== false && $startTimestamp > $now) {
        return 'scheduled';
    }

    $endDate = trim((string) ($discount['end_date'] ?? ''));
    $endTimestamp = $endDate !== '' ? strtotime($endDate) : false;
    if ($endTimestamp !== false && $endTimestamp < $now) {
        return 'expired';
    }

    return 'active';
}

function catalog_discount_status_label(array $discount, ?int $timestamp = null): string
{
    return ucfirst(catalog_discount_status_key($discount, $timestamp));
}

function catalog_discount_is_active_now(array $discount, ?int $timestamp = null): bool
{
    return catalog_discount_status_key($discount, $timestamp) === 'active';
}

function catalog_calculate_unit_discount_amount(float $unitPrice, array $discount): float
{
    $valueType = strtolower((string) ($discount['value_type'] ?? 'percentage'));
    $value = (float) ($discount['value'] ?? 0);

    if ($valueType === 'fixed') {
        return max(min($value, $unitPrice), 0);
    }

    return max(min($unitPrice * ($value / 100), $unitPrice), 0);
}

function catalog_fetch_applicable_discount_for_product(?int $userId, array $product): ?array
{
    $pdo = get_database_connection();
    $userContext = catalog_fetch_discount_user_context($userId);
    $membershipTierId = $userContext['membership_tier_id'] ?? null;

    $statement = $pdo->prepare(
        'SELECT DISTINCT
            d.id,
            d.name,
            d.discount_type,
            d.value_type,
            d.value,
            d.valid_user,
            d.priority,
            d.start_date,
            d.end_date,
            d.status,
            CASE
                WHEN dc.apply_to = "product" THEN 1
                WHEN dc.apply_to = "sub_category" THEN 2
                WHEN dc.apply_to = "category" THEN 3
                WHEN dc.apply_to = "brand" THEN 4
                ELSE 5
            END AS match_rank
         FROM discounts d
         LEFT JOIN discount_conditions dc ON dc.discount_id = d.id
         WHERE LOWER(d.discount_type) <> "bundle"
           AND (d.start_date IS NULL OR d.start_date <= NOW())
           AND (d.end_date IS NULL OR d.end_date >= NOW())
           AND (
                NOT EXISTS (
                    SELECT 1
                    FROM membership_discounts md
                    WHERE md.discount_id = d.id
                )
                OR (
                    :membership_tier_present = 1
                    AND EXISTS (
                        SELECT 1
                        FROM membership_discounts md
                        WHERE md.discount_id = d.id
                          AND md.tier_id = :membership_tier_id
                    )
                )
           )
           AND (
                dc.id IS NULL
                OR (dc.apply_to = "product" AND dc.ref_id = :product_id)
                OR (dc.apply_to = "category" AND dc.ref_id = :category_id)
                OR (:sub_category_present = 1 AND dc.apply_to = "sub_category" AND dc.ref_id = :sub_category_id)
                OR (dc.apply_to = "brand" AND dc.ref_id = :brand_id)
           )
         ORDER BY d.priority ASC, d.id ASC'
    );
    $statement->bindValue(':membership_tier_present', $membershipTierId !== null ? 1 : 0, PDO::PARAM_INT);
    $statement->bindValue(':membership_tier_id', (int) ($membershipTierId ?? 0), PDO::PARAM_INT);
    $statement->bindValue(':product_id', (int) $product['product_id'], PDO::PARAM_INT);
    $statement->bindValue(':category_id', (int) $product['category_id'], PDO::PARAM_INT);
    if (($product['sub_category_id'] ?? null) !== null) {
        $statement->bindValue(':sub_category_present', 1, PDO::PARAM_INT);
        $statement->bindValue(':sub_category_id', (int) $product['sub_category_id'], PDO::PARAM_INT);
    } else {
        $statement->bindValue(':sub_category_present', 0, PDO::PARAM_INT);
        $statement->bindValue(':sub_category_id', 0, PDO::PARAM_INT);
    }
    $statement->bindValue(':brand_id', (int) $product['brand_id'], PDO::PARAM_INT);
    $statement->execute();

    $rows = $statement->fetchAll();
    if ($rows === []) {
        return null;
    }

    $applicable = [];
    $unitPrice = (float) ($product['price'] ?? $product['unit_price'] ?? 0);
    foreach ($rows as $discount) {
        if (!catalog_discount_is_valid_for_user($discount, $userContext)) {
            continue;
        }

        $discount['unit_discount_amount'] = catalog_calculate_unit_discount_amount($unitPrice, $discount);
        if ((float) $discount['unit_discount_amount'] <= 0) {
            continue;
        }

        $discount['match_rank'] = isset($discount['match_rank']) ? (int) $discount['match_rank'] : 5;

        $applicable[] = $discount;
    }

    if ($applicable === []) {
        return null;
    }

    usort($applicable, static function (array $left, array $right): int {
        $leftPriority = isset($left['priority']) ? (int) $left['priority'] : PHP_INT_MAX;
        $rightPriority = isset($right['priority']) ? (int) $right['priority'] : PHP_INT_MAX;
        if ($leftPriority !== $rightPriority) {
            return $leftPriority <=> $rightPriority;
        }

        $leftMatchRank = isset($left['match_rank']) ? (int) $left['match_rank'] : PHP_INT_MAX;
        $rightMatchRank = isset($right['match_rank']) ? (int) $right['match_rank'] : PHP_INT_MAX;
        if ($leftMatchRank !== $rightMatchRank) {
            return $leftMatchRank <=> $rightMatchRank;
        }

        $leftAmount = (float) ($left['unit_discount_amount'] ?? 0);
        $rightAmount = (float) ($right['unit_discount_amount'] ?? 0);
        if ($leftAmount !== $rightAmount) {
            return $rightAmount <=> $leftAmount;
        }

        return ((int) $left['id']) <=> ((int) $right['id']);
    });

    return $applicable[0];
}

function catalog_apply_discount_display(array &$product, ?int $userId): void
{
    $originalPrice = (float) ($product['price'] ?? 0);
    $product['discount_name'] = '';
    $product['discount_value_type'] = '';
    $product['discount_value'] = 0;
    $product['discount_start_date'] = null;
    $product['discount_end_date'] = null;
    $product['unit_discount_amount'] = 0;
    $product['discounted_price_value'] = $originalPrice;
    $product['has_discount'] = false;

    $discount = catalog_fetch_applicable_discount_for_product($userId, $product);
    if ($discount) {
        $discountAmount = (float) ($discount['unit_discount_amount'] ?? 0);
        $discountedPrice = max($originalPrice - $discountAmount, 0);
        $product['discount_name'] = (string) ($discount['name'] ?? '');
        $product['discount_value_type'] = strtolower((string) ($discount['value_type'] ?? 'percentage'));
        $product['discount_value'] = (float) ($discount['value'] ?? 0);
        $product['discount_start_date'] = $discount['start_date'] ?? null;
        $product['discount_end_date'] = $discount['end_date'] ?? null;
        $product['unit_discount_amount'] = $discountAmount;
        $product['discounted_price_value'] = $discountedPrice;
        $product['has_discount'] = $discountAmount > 0;
    }

    $product['price_label'] = number_format($product['discounted_price_value']) . ' MMK';
    $product['original_price_label'] = $product['has_discount'] ? number_format($originalPrice) . ' MMK' : '';
    $product['discount_badge_label'] = $product['discount_name'];
}

function catalog_product_is_new_arrival(array $product, int $days = 30): bool
{
    $createdAt = trim((string) ($product['created_at'] ?? ''));
    if ($createdAt === '') {
        return false;
    }

    $createdTimestamp = strtotime($createdAt);
    if ($createdTimestamp === false) {
        return false;
    }

    return $createdTimestamp >= strtotime('-' . max(1, $days) . ' days');
}

function catalog_customer_product_is_best_seller(array $product): bool
{
    return (int) round((float) ($product['sold_qty'] ?? 0)) > 0;
}

function catalog_discount_has_limited_duration(array $product): bool
{
    if (empty($product['has_discount'])) {
        return false;
    }

    return trim((string) ($product['discount_end_date'] ?? '')) !== '';
}

function catalog_format_limited_time_sale_label(array $product): string
{
    if (!catalog_discount_has_limited_duration($product)) {
        return '';
    }

    $startDate = trim((string) ($product['discount_start_date'] ?? ''));
    $endDate = trim((string) ($product['discount_end_date'] ?? ''));
    $startTimestamp = $startDate !== '' ? strtotime($startDate) : false;
    $endTimestamp = strtotime($endDate);
    if ($endTimestamp === false) {
        return '';
    }

    $startLabel = $startTimestamp !== false ? date('d.m.Y', $startTimestamp) : '';
    $endLabel = date('d.m.Y', $endTimestamp);

    if ($startLabel !== '') {
        return $startLabel . ' to ' . $endLabel;
    }

    return $endLabel;
}

function fetch_product_by_id(int $productId, bool $includeHidden = false, ?int $userId = null): ?array
{
    $product = catalog_fetch_product_row($productId, $includeHidden);
    if (!$product) {
        return null;
    }

    $product['images'] = catalog_fetch_product_images((int) $product['product_id']);
    if ($product['images'] === []) {
        $product['images'][] = [
            'image_id' => null,
            'image_file' => null,
            'is_primary' => 1,
            'url' => catalog_public_file_url(null),
        ];
    }

    $product['specs'] = catalog_fetch_product_specs((int) $product['product_id']);
    $product['colors'] = catalog_fetch_product_colors((int) $product['product_id']);
    $product['sizes'] = catalog_fetch_product_sizes((int) $product['product_id']);
    catalog_apply_discount_display($product, $userId);
    $stock = (int) $product['stock_quantity'];
    $product['availability_label'] = $stock > 0 ? 'In Stock' : 'Out of Stock';
    $product['stock_badge'] = $stock <= 0 ? 'Out of stock' : ($stock <= 10 ? 'Hurry! Only ' . $stock . ' left' : 'Available');
    $product['image_url'] = catalog_resolve_product_image_url((int) $product['product_id'], $product['images'][0]['image_file'] ?? null);

    return $product;
}

function catalog_fetch_product_detail_showcase(int $productId, ?int $userId = null, int $limit = 6): array
{
    $emptyShowcase = [
        'title' => 'Related Accessories',
        'empty_title' => 'No related accessories yet',
        'products' => [],
        'is_accessory_product' => false,
    ];

    if ($productId <= 0) {
        return $emptyShowcase;
    }

    $currentProduct = catalog_fetch_product_row($productId, true);
    if (!$currentProduct) {
        return $emptyShowcase;
    }

    catalog_ensure_product_compatibility_table();
    $table = catalog_product_compatibility_table();

    $isAccessoryProduct = catalog_is_accessories_category_id((int) ($currentProduct['category_id'] ?? 0));
    $pdo = get_database_connection();
    if ($isAccessoryProduct) {
        $statement = $pdo->prepare(
            'SELECT
                p.product_id,
                p.name,
                p.price,
                p.is_featured,
                b.name AS brand_name,
                (
                    SELECT pi.image_file
                    FROM product_images pi
                    WHERE pi.product_id = p.product_id
                    ORDER BY pi.is_primary DESC, pi.image_id ASC
                    LIMIT 1
                ) AS image_file
             FROM ' . $table . ' pc
             INNER JOIN products p ON p.product_id = pc.compatible_product_id
             INNER JOIN brands b ON b.brand_id = p.brand_id
             WHERE pc.accessory_product_id = :product_id
               AND p.visibility = 1
             ORDER BY pc.sort_order ASC, p.is_featured DESC, p.created_at DESC, p.product_id DESC
             LIMIT ' . max(1, (int) $limit)
        );
        $statement->execute([
            ':product_id' => $productId,
        ]);
    } else {
        $accessoriesCategoryId = catalog_find_accessories_category_id();
        if ($accessoriesCategoryId === null || $accessoriesCategoryId <= 0) {
            return $emptyShowcase;
        }

        $statement = $pdo->prepare(
            'SELECT
                p.product_id,
                p.name,
                p.price,
                p.is_featured,
                b.name AS brand_name,
                (
                    SELECT pi.image_file
                    FROM product_images pi
                    WHERE pi.product_id = p.product_id
                    ORDER BY pi.is_primary DESC, pi.image_id ASC
                    LIMIT 1
                ) AS image_file
             FROM ' . $table . ' pc
             INNER JOIN products p ON p.product_id = pc.accessory_product_id
             INNER JOIN brands b ON b.brand_id = p.brand_id
             WHERE pc.compatible_product_id = :product_id
               AND p.visibility = 1
               AND p.category_id = :accessories_category_id
             ORDER BY pc.sort_order ASC, p.is_featured DESC, p.created_at DESC, p.product_id DESC
             LIMIT ' . max(1, (int) $limit)
        );
        $statement->execute([
            ':product_id' => $productId,
            ':accessories_category_id' => $accessoriesCategoryId,
        ]);
    }

    $products = $statement->fetchAll();
    foreach ($products as &$product) {
        $product['image_url'] = catalog_resolve_product_image_url((int) ($product['product_id'] ?? 0), $product['image_file'] ?? null);
        catalog_apply_discount_display($product, $userId);
    }
    unset($product);

    return [
        'title' => $isAccessoryProduct ? 'Compatible Products' : 'Related Accessories',
        'empty_title' => $isAccessoryProduct ? 'No compatible products yet' : 'No related accessories yet',
        'products' => $products,
        'is_accessory_product' => $isAccessoryProduct,
    ];
}

function fetch_related_products(int $productId, int $limit = 6, ?int $userId = null): array
{
    $showcase = catalog_fetch_product_detail_showcase($productId, $userId, $limit);
    return (array) ($showcase['products'] ?? []);
}

function catalog_fetch_customer_products(array $filters = []): array
{
    $pdo = get_database_connection();
    $sql = '
        SELECT
            p.product_id,
            p.name,
            p.description,
            p.price,
            p.stock_quantity,
            p.is_featured,
            p.created_at,
            p.category_id,
            p.brand_id,
            p.sub_category_id,
            (
                SELECT COALESCE(SUM(oi.qty), 0)
                FROM order_items oi
                INNER JOIN orders o
                    ON o.id = oi.order_id
                   AND o.status IN ("confirmed", "shipped", "delivered")
                WHERE oi.product_id = p.product_id
            ) AS sold_qty,
            b.name AS brand_name,
            c.name AS category_name,
            sc.name AS sub_category_name,
            (
                SELECT pi.image_file
                FROM product_images pi
                WHERE pi.product_id = p.product_id
                ORDER BY pi.is_primary DESC, pi.image_id ASC
                LIMIT 1
            ) AS image_file
        FROM products p
        INNER JOIN brands b ON b.brand_id = p.brand_id
        INNER JOIN categories c ON c.category_id = p.category_id
        LEFT JOIN sub_categories sc ON sc.sub_category_id = p.sub_category_id
        WHERE p.visibility = 1
    ';

    $bindings = [];

    if (!empty($filters['category'])) {
        $sql .= ' AND c.name = :category_name';
        $bindings[':category_name'] = $filters['category'];
    }

    if (!empty($filters['brand'])) {
        $sql .= ' AND b.name = :brand_name';
        $bindings[':brand_name'] = $filters['brand'];
    }

    if (!empty($filters['sub_category'])) {
        $sql .= ' AND sc.name = :sub_category_name';
        $bindings[':sub_category_name'] = $filters['sub_category'];
    }

    $query = trim((string) ($filters['q'] ?? ''));
    if ($query !== '') {
        $sql .= ' AND (
            p.name LIKE :query_name
            OR COALESCE(p.description, "") LIKE :query_description
            OR b.name LIKE :query_brand
            OR c.name LIKE :query_category
            OR COALESCE(sc.name, "") LIKE :query_sub_category
        )';
        $queryBinding = '%' . $query . '%';
        $bindings[':query_name'] = $queryBinding;
        $bindings[':query_description'] = $queryBinding;
        $bindings[':query_brand'] = $queryBinding;
        $bindings[':query_category'] = $queryBinding;
        $bindings[':query_sub_category'] = $queryBinding;
    }

    $sql .= ' ORDER BY p.created_at DESC, p.product_id DESC';

    $statement = $pdo->prepare($sql);
    $statement->execute($bindings);
    $products = $statement->fetchAll();
    $userId = isset($filters['user_id']) && (int) $filters['user_id'] > 0 ? (int) $filters['user_id'] : null;
    $newArrivalIndexes = [];
    $maxNewArrivals = 12;

    foreach ($products as $index => $product) {
        if (count($newArrivalIndexes) >= $maxNewArrivals) {
            break;
        }

        if (catalog_product_is_new_arrival($product)) {
            $newArrivalIndexes[] = $index;
        }
    }

    $newArrivalLookup = array_fill_keys($newArrivalIndexes, true);

    foreach ($products as $index => &$product) {
        $product['image'] = catalog_resolve_product_image_url((int) ($product['product_id'] ?? 0), $product['image_file'] ?? null);
        $product['brand'] = $product['brand_name'];
        $product['category'] = $product['category_name'];
        $product['sub_category'] = $product['sub_category_name'];
        $product['availability'] = (int) $product['stock_quantity'] > 0 ? 'In Stock' : 'Out of Stock';
        catalog_apply_discount_display($product, $userId);
        $product['tags'] = [];
        if (catalog_customer_product_is_best_seller($product)) {
            $product['tags'][] = 'Best Sellers';
        }
        if (isset($newArrivalLookup[$index])) {
            $product['tags'][] = 'New Arrivals';
        }
        if (catalog_discount_has_limited_duration($product)) {
            $product['tags'][] = 'Limited-time Sales';
        }
        $product['limited_time_sale_label'] = catalog_format_limited_time_sale_label($product);
        $product['price_value'] = (float) $product['discounted_price_value'];
        $product['price'] = $product['price_label'];
        $product['original'] = $product['original_price_label'];
        $product['discount'] = $product['discount_badge_label'];
    }
    unset($product);

    return $products;
}
function catalog_search_products(string $query, int $limit = 24): array
{
    $results = catalog_fetch_customer_products(['q' => $query]);

    if ($limit > 0 && count($results) > $limit) {
        return array_slice($results, 0, $limit);
    }

    return $results;
}

function catalog_fetch_search_index(int $limit = 200): array
{
    $products = catalog_fetch_customer_products([]);
    if ($limit > 0 && count($products) > $limit) {
        $products = array_slice($products, 0, $limit);
    }

    foreach ($products as &$product) {
        $specRows = catalog_fetch_product_specs((int) $product['product_id']);
        $specs = [];

        foreach ($specRows as $spec) {
            $name = trim((string) ($spec['spec_name'] ?? ''));
            $value = trim((string) ($spec['spec_value'] ?? ''));
            $label = $name !== '' && $value !== '' && $name !== $value
                ? $name . ': ' . $value
                : ($name !== '' ? $name : $value);

            if ($label === '') {
                continue;
            }

            $specs[] = $label;
            if (count($specs) >= 5) {
                break;
            }
        }

        $product['detail_url'] = 'product-details.php?id=' . (int) $product['product_id'];
        $product['search_blob'] = strtolower(implode(' ', array_filter([
            (string) ($product['name'] ?? ''),
            (string) ($product['description'] ?? ''),
            (string) ($product['brand_name'] ?? $product['brand'] ?? ''),
            (string) ($product['category_name'] ?? $product['category'] ?? ''),
            (string) ($product['sub_category_name'] ?? $product['sub_category'] ?? ''),
            implode(' ', $specs),
        ])));
        $product['spec_labels'] = $specs;
    }
    unset($product);

    return $products;
}



