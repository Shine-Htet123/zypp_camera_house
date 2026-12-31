<?php

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../catalog.php';

function admin_catalog_record_exists(PDO $pdo, string $table, string $column, int $id): bool
{
    $statement = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . ' = :id');
    $statement->execute([':id' => $id]);
    return ((int) $statement->fetchColumn()) > 0;
}

function admin_product_validate_input(PDO $pdo, array $input, array $files, bool $isCreate, int $productId = 0): void
{
    $name = trim((string) ($input['name'] ?? ''));
    $description = trim((string) ($input['description'] ?? ''));
    $brandId = (int) ($input['brand'] ?? 0);
    $categoryId = (int) ($input['category'] ?? 0);
    $subCategoryId = (($input['subcategory'] ?? '') !== '') ? (int) $input['subcategory'] : 0;
    $priceRaw = trim((string) ($input['price'] ?? ''));
    $stockRaw = trim((string) ($input['stock'] ?? ''));

    if ($name === '') {
        throw new InvalidArgumentException('Product name is required.');
    }

    if ($description === '') {
        throw new InvalidArgumentException('Product description is required.');
    }

    if ($brandId <= 0) {
        throw new InvalidArgumentException('Please select a brand.');
    }

    if (!admin_catalog_record_exists($pdo, 'brands', 'brand_id', $brandId)) {
        throw new InvalidArgumentException('Selected brand is invalid.');
    }

    if ($categoryId <= 0) {
        throw new InvalidArgumentException('Please select a category.');
    }

    if (!admin_catalog_record_exists($pdo, 'categories', 'category_id', $categoryId)) {
        throw new InvalidArgumentException('Selected category is invalid.');
    }

    if ($subCategoryId > 0) {
        catalog_ensure_category_sub_categories_table();
        $statement = $pdo->prepare(
            'SELECT COUNT(*)
             FROM ' . catalog_category_sub_categories_table() . '
             WHERE sub_category_id = :sub_category_id AND category_id = :category_id'
        );
        $statement->execute([
            ':sub_category_id' => $subCategoryId,
            ':category_id' => $categoryId,
        ]);

        if ((int) $statement->fetchColumn() === 0) {
            throw new InvalidArgumentException('Selected sub-category does not belong to the chosen category.');
        }
    }

    if ($priceRaw === '') {
        throw new InvalidArgumentException('Product price is required.');
    }

    if (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
        throw new InvalidArgumentException('Product price must be a valid non-negative number.');
    }

    if ($stockRaw === '') {
        throw new InvalidArgumentException('Product stock is required.');
    }

    if (filter_var($stockRaw, FILTER_VALIDATE_INT) === false || (int) $stockRaw < 0) {
        throw new InvalidArgumentException('Product stock must be a valid non-negative integer.');
    }

    if ($isCreate) {
        $hasImage = isset($files['images']['name']) && is_array($files['images']['name'])
            && count(array_filter($files['images']['name'], static fn ($name): bool => trim((string) $name) !== '')) > 0;

        if (!$hasImage) {
            throw new InvalidArgumentException('Please upload at least one product image.');
        }
    }

    if (catalog_is_accessories_category_id($categoryId)) {
        $compatibleProductIds = admin_product_normalize_compatible_product_ids(
            $pdo,
            $productId,
            (array) ($input['compatible_product_ids'] ?? [])
        );

        if ($compatibleProductIds === []) {
            throw new InvalidArgumentException('Please select at least one compatible product for this accessory.');
        }
    }
}

function admin_catalog_storage_directory(string $type): string
{
    $map = [
        'category' => 'storage/uploads/categories',
        'brand' => 'storage/uploads/brands',
        'product' => 'storage/uploads/products',
        'usp' => 'storage/uploads/usp',
        'content' => 'storage/uploads/contents',
    ];

    return app_project_path($map[$type] ?? 'storage/uploads');
}

function admin_catalog_store_upload(?array $file, string $type): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return null;
    }

    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        throw new InvalidArgumentException('Unsupported image format.');
    }

    $directory = admin_catalog_storage_directory($type);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException('Failed to create upload directory.');
    }

    $fileName = $type . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $extension;
    $destination = $directory . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($tmpName, $destination)) {
        throw new RuntimeException('Failed to move uploaded file.');
    }

    return '/' . trim(str_replace('\\', '/', substr($destination, strlen(app_project_path()))), '/');
}

function admin_catalog_delete_file(?string $path): void
{
    $path = trim((string) $path);
    if ($path === '' || !str_starts_with($path, '/storage/uploads/')) {
        return;
    }

    $fullPath = app_project_path(ltrim($path, '/'));
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function admin_catalog_count_dependencies(PDO $pdo, string $table, string $column, int $id): int
{
    if ($id <= 0 || !catalog_table_exists($table)) {
        return 0;
    }

    $statement = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE ' . $column . ' = :id');
    $statement->execute([':id' => $id]);

    return (int) $statement->fetchColumn();
}

function admin_catalog_format_dependency_list(array $dependencies): string
{
    $parts = [];

    foreach ($dependencies as $label => $count) {
        $count = (int) $count;
        if ($count <= 0) {
            continue;
        }

        $parts[] = $count . ' ' . $label . ($count === 1 ? '' : 's');
    }

    if ($parts === []) {
        return '';
    }

    if (count($parts) === 1) {
        return $parts[0];
    }

    if (count($parts) === 2) {
        return $parts[0] . ' and ' . $parts[1];
    }

    $lastPart = array_pop($parts);
    return implode(', ', $parts) . ', and ' . $lastPart;
}

function admin_catalog_next_sort_order(PDO $pdo, string $table): int
{
    catalog_ensure_sort_order_column($table, match ($table) {
        'brands' => 'brand_id',
        'sub_categories' => 'sub_category_id',
        'product_specifications' => 'spec_id',
        default => 'category_id',
    });

    return ((int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM ' . $table)->fetchColumn()) + 1;
}

function admin_catalog_reorder(string $type, array $ids): void
{
    $map = [
        'category' => ['table' => 'categories', 'id_column' => 'category_id', 'after' => 'category_id'],
        'brand' => ['table' => 'brands', 'id_column' => 'brand_id', 'after' => 'brand_id'],
        'subcategory' => ['table' => 'sub_categories', 'id_column' => 'sub_category_id', 'after' => 'sub_category_id'],
    ];

    if (!isset($map[$type])) {
        throw new InvalidArgumentException('Invalid reorder type.');
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    if ($ids === []) {
        throw new InvalidArgumentException('No rows selected for sorting.');
    }

    $pdo = get_database_connection();
    $table = $map[$type]['table'];
    $idColumn = $map[$type]['id_column'];
    catalog_ensure_sort_order_column($table, $map[$type]['after']);

    $statement = $pdo->prepare('UPDATE ' . $table . ' SET sort_order = :sort_order WHERE ' . $idColumn . ' = :id');
    $pdo->beginTransaction();
    try {
        foreach ($ids as $index => $id) {
            $statement->execute([
                ':sort_order' => $index + 1,
                ':id' => $id,
            ]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function admin_category_save(array $input, array $files): void
{
    $pdo = get_database_connection();
    catalog_ensure_sort_order_column('categories', 'category_id');
    $id = (int) ($input['entity_id'] ?? 0);
    $name = trim((string) ($input['categoryName'] ?? ''));
    $featured = (($input['categoryFeatured'] ?? 'no') === 'yes') ? 1 : 0;
    if ($name === '') {
        throw new InvalidArgumentException('Category name is required.');
    }

    $imagePath = admin_catalog_store_upload($files['categoryImage'] ?? null, 'category');

    if ($id > 0) {
        $current = $pdo->prepare('SELECT category_img FROM categories WHERE category_id = :id');
        $current->execute([':id' => $id]);
        $existing = $current->fetchColumn();

        $statement = $pdo->prepare(
            'UPDATE categories
            SET name = :name, featured = :featured, category_img = :image
            WHERE category_id = :id'
        );
        $statement->execute([
            ':name' => $name,
            ':featured' => $featured,
            ':image' => $imagePath ?: $existing,
            ':id' => $id,
        ]);

        if ($imagePath && is_string($existing) && $existing !== '') {
            admin_catalog_delete_file($existing);
        }
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO categories (name, featured, category_img, sort_order) VALUES (:name, :featured, :image, :sort_order)'
    );
    $statement->execute([
        ':name' => $name,
        ':featured' => $featured,
        ':image' => $imagePath,
        ':sort_order' => admin_catalog_next_sort_order($pdo, 'categories'),
    ]);
}

function admin_category_delete(int $id): void
{
    $pdo = get_database_connection();
    catalog_ensure_category_sub_categories_table();
    if ($id <= 0) {
        throw new InvalidArgumentException('Invalid category selected.');
    }

    if (!admin_catalog_record_exists($pdo, 'categories', 'category_id', $id)) {
        throw new RuntimeException('Category not found.');
    }

    $current = $pdo->prepare('SELECT category_img FROM categories WHERE category_id = :id');
    $current->execute([':id' => $id]);
    $image = $current->fetchColumn();

    $dependencies = [
        'sub-category link' => admin_catalog_count_dependencies($pdo, catalog_category_sub_categories_table(), 'category_id', $id),
        'product' => admin_catalog_count_dependencies($pdo, 'products', 'category_id', $id),
        'unboxing video' => admin_catalog_count_dependencies($pdo, 'media_unboxing_videos', 'category_id', $id),
    ];
    $dependencySummary = admin_catalog_format_dependency_list($dependencies);
    if ($dependencySummary !== '') {
        throw new RuntimeException(
            'This category cannot be deleted because it is still used by ' . $dependencySummary . '.'
        );
    }

    $pdo->prepare('DELETE FROM categories WHERE category_id = :id')->execute([':id' => $id]);
    if (is_string($image) && $image !== '') {
        admin_catalog_delete_file($image);
    }
}

function admin_brand_save(array $input, array $files): void
{
    $pdo = get_database_connection();
    catalog_ensure_sort_order_column('brands', 'brand_id');
    $id = (int) ($input['entity_id'] ?? 0);
    $name = trim((string) ($input['brandName'] ?? ''));
    $featured = (($input['brandFeatured'] ?? 'no') === 'yes') ? 1 : 0;
    if ($name === '') {
        throw new InvalidArgumentException('Brand name is required.');
    }

    $imagePath = admin_catalog_store_upload($files['brandImage'] ?? null, 'brand');

    if ($id > 0) {
        $current = $pdo->prepare('SELECT logo_file FROM brands WHERE brand_id = :id');
        $current->execute([':id' => $id]);
        $existing = $current->fetchColumn();

        $statement = $pdo->prepare(
            'UPDATE brands
             SET name = :name, featured = :featured, logo_file = :image
             WHERE brand_id = :id'
        );
        $statement->execute([
            ':name' => $name,
            ':featured' => $featured,
            ':image' => $imagePath ?: $existing,
            ':id' => $id,
        ]);

        if ($imagePath && is_string($existing) && $existing !== '') {
            admin_catalog_delete_file($existing);
        }
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO brands (name, logo_file, featured, sort_order) VALUES (:name, :image, :featured, :sort_order)'
    );
    $statement->execute([
        ':name' => $name,
        ':image' => $imagePath,
        ':featured' => $featured,
        ':sort_order' => admin_catalog_next_sort_order($pdo, 'brands'),
    ]);
}

function admin_brand_delete(int $id): void
{
    $pdo = get_database_connection();
    if ($id <= 0) {
        throw new InvalidArgumentException('Invalid brand selected.');
    }

    if (!admin_catalog_record_exists($pdo, 'brands', 'brand_id', $id)) {
        throw new RuntimeException('Brand not found.');
    }

    $current = $pdo->prepare('SELECT logo_file FROM brands WHERE brand_id = :id');
    $current->execute([':id' => $id]);
    $image = $current->fetchColumn();

    $dependencies = [
        'product' => admin_catalog_count_dependencies($pdo, 'products', 'brand_id', $id),
        'unboxing video' => admin_catalog_count_dependencies($pdo, 'media_unboxing_videos', 'brand_id', $id),
    ];
    $dependencySummary = admin_catalog_format_dependency_list($dependencies);
    if ($dependencySummary !== '') {
        throw new RuntimeException(
            'This brand cannot be deleted because it is still used by ' . $dependencySummary . '.'
        );
    }

    $pdo->prepare('DELETE FROM brands WHERE brand_id = :id')->execute([':id' => $id]);
    if (is_string($image) && $image !== '') {
        admin_catalog_delete_file($image);
    }
}

function admin_sub_category_save(array $input): void
{
    $pdo = get_database_connection();
    catalog_ensure_category_sub_categories_table();
    catalog_ensure_sort_order_column('sub_categories', 'sub_category_id');
    $id = (int) ($input['entity_id'] ?? 0);
    $categoryIds = array_values(array_unique(array_filter(
        array_map('intval', (array) ($input['subCategoryParentIds'] ?? $input['subCategoryParentId'] ?? [])),
        static fn (int $categoryId): bool => $categoryId > 0
    )));
    $primaryCategoryId = (int) ($categoryIds[0] ?? 0);
    $name = trim((string) ($input['subCategoryName'] ?? ''));
    $featured = (($input['subCategoryFeatured'] ?? 'no') === 'yes') ? 1 : 0;

    if ($categoryIds === [] || $name === '') {
        throw new InvalidArgumentException('Sub-category and at least one parent category are required.');
    }

    foreach ($categoryIds as $categoryId) {
        if (!admin_catalog_record_exists($pdo, 'categories', 'category_id', $categoryId)) {
            throw new InvalidArgumentException('One or more selected parent categories are invalid.');
        }
    }

    $linkTable = catalog_category_sub_categories_table();
    $pdo->beginTransaction();
    if ($id > 0) {
        try {
            $statement = $pdo->prepare(
                'UPDATE sub_categories
                 SET category_id = :category_id, name = :name, featured = :featured
                 WHERE sub_category_id = :id'
            );
            $statement->execute([
                ':category_id' => $primaryCategoryId,
                ':name' => $name,
                ':featured' => $featured,
                ':id' => $id,
            ]);

            $pdo->prepare('DELETE FROM ' . $linkTable . ' WHERE sub_category_id = :id')->execute([':id' => $id]);
            $insertLink = $pdo->prepare(
                'INSERT INTO ' . $linkTable . ' (category_id, sub_category_id, sort_order)
                 VALUES (:category_id, :sub_category_id, :sort_order)'
            );
            foreach ($categoryIds as $index => $categoryId) {
                $insertLink->execute([
                    ':category_id' => $categoryId,
                    ':sub_category_id' => $id,
                    ':sort_order' => $index,
                ]);
            }

            $pdo->commit();
            return;
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    try {
        $statement = $pdo->prepare(
            'INSERT INTO sub_categories (category_id, name, featured, sort_order)
             VALUES (:category_id, :name, :featured, :sort_order)'
        );
        $statement->execute([
            ':category_id' => $primaryCategoryId,
            ':name' => $name,
            ':featured' => $featured,
            ':sort_order' => admin_catalog_next_sort_order($pdo, 'sub_categories'),
        ]);
        $subCategoryId = (int) $pdo->lastInsertId();

        $insertLink = $pdo->prepare(
            'INSERT INTO ' . $linkTable . ' (category_id, sub_category_id, sort_order)
             VALUES (:category_id, :sub_category_id, :sort_order)'
        );
        foreach ($categoryIds as $index => $categoryId) {
            $insertLink->execute([
                ':category_id' => $categoryId,
                ':sub_category_id' => $subCategoryId,
                ':sort_order' => $index,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function admin_sub_category_delete(int $id): void
{
    $pdo = get_database_connection();
    if ($id <= 0) {
        throw new InvalidArgumentException('Invalid sub-category selected.');
    }

    if (!admin_catalog_record_exists($pdo, 'sub_categories', 'sub_category_id', $id)) {
        throw new RuntimeException('Sub-category not found.');
    }

    $productCount = admin_catalog_count_dependencies($pdo, 'products', 'sub_category_id', $id);
    if ($productCount > 0) {
        throw new RuntimeException(
            'This sub-category cannot be deleted because it is still used by '
            . admin_catalog_format_dependency_list(['product' => $productCount]) . '.'
        );
    }

    $pdo->prepare('DELETE FROM sub_categories WHERE sub_category_id = :id')->execute([':id' => $id]);
}

function admin_product_save_specs(PDO $pdo, int $productId, array $names): void
{
    catalog_ensure_sort_order_column('product_specifications', 'spec_id');

    $pdo->prepare('DELETE FROM product_specifications WHERE product_id = :product_id')
        ->execute([':product_id' => $productId]);

    $statement = $pdo->prepare(
        'INSERT INTO product_specifications (product_id, spec_name, spec_value, sort_order)
         VALUES (:product_id, :spec_name, :spec_value, :sort_order)'
    );

    $sortOrder = 0;
    foreach ($names as $name) {
        $name = trim((string) $name);
        if ($name === '') {
            continue;
        }

        $statement->execute([
            ':product_id' => $productId,
            ':spec_name' => $name,
            ':spec_value' => $name,
            ':sort_order' => $sortOrder++,
        ]);
    }
}

function admin_product_save_named_options(PDO $pdo, string $table, string $valueColumn, int $productId, array $values): void
{
    if (!catalog_table_exists($table)) {
        return;
    }

    $pdo->prepare('DELETE FROM ' . $table . ' WHERE product_id = :product_id')
        ->execute([':product_id' => $productId]);

    $statement = $pdo->prepare(
        'INSERT INTO ' . $table . ' (product_id, ' . $valueColumn . ', sort_order)
         VALUES (:product_id, :value_name, :sort_order)'
    );

    $sortOrder = 0;
    $seen = [];
    foreach ($values as $value) {
        $value = trim((string) $value);
        if ($value === '') {
            continue;
        }

        $normalized = strtolower($value);
        if (isset($seen[$normalized])) {
            continue;
        }

        $seen[$normalized] = true;
        $statement->execute([
            ':product_id' => $productId,
            ':value_name' => $value,
            ':sort_order' => $sortOrder++,
        ]);
    }
}

function admin_product_normalize_compatible_product_ids(PDO $pdo, int $productId, array $compatibleProductIds): array
{
    $compatibleProductIds = array_values(array_unique(array_filter(
        array_map('intval', $compatibleProductIds),
        static fn (int $id): bool => $id > 0
    )));

    if ($compatibleProductIds === []) {
        return [];
    }

    $compatibleProductIds = array_values(array_filter(
        $compatibleProductIds,
        static fn (int $id): bool => $id !== $productId
    ));
    if ($compatibleProductIds === []) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($compatibleProductIds), '?'));
    $sql = 'SELECT product_id FROM products WHERE product_id IN (' . $placeholders . ')';
    $bindings = $compatibleProductIds;

    $accessoriesCategoryId = catalog_find_accessories_category_id();
    if ($accessoriesCategoryId !== null && $accessoriesCategoryId > 0) {
        $sql .= ' AND category_id <> ?';
        $bindings[] = $accessoriesCategoryId;
    }

    $statement = $pdo->prepare($sql);
    $statement->execute($bindings);

    $validIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    if ($validIds === []) {
        return [];
    }

    $validLookup = array_fill_keys($validIds, true);

    return array_values(array_filter(
        $compatibleProductIds,
        static fn (int $id): bool => isset($validLookup[$id])
    ));
}

function admin_product_save_compatibility_links(PDO $pdo, int $productId, int $categoryId, array $compatibleProductIds): void
{
    catalog_ensure_product_compatibility_table();
    $table = catalog_product_compatibility_table();

    $pdo->prepare('DELETE FROM ' . $table . ' WHERE accessory_product_id = :product_id')
        ->execute([':product_id' => $productId]);

    if (!catalog_is_accessories_category_id($categoryId)) {
        return;
    }

    $compatibleProductIds = admin_product_normalize_compatible_product_ids($pdo, $productId, $compatibleProductIds);
    if ($compatibleProductIds === []) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO ' . $table . ' (accessory_product_id, compatible_product_id, sort_order)
         VALUES (:accessory_product_id, :compatible_product_id, :sort_order)'
    );

    foreach ($compatibleProductIds as $sortOrder => $compatibleProductId) {
        $statement->execute([
            ':accessory_product_id' => $productId,
            ':compatible_product_id' => $compatibleProductId,
            ':sort_order' => $sortOrder,
        ]);
    }
}

function admin_product_add_images(PDO $pdo, int $productId, array $files, int $primaryIndex = -1): array
{
    if (!isset($files['name']) || !is_array($files['name'])) {
        return [];
    }

    $statement = $pdo->prepare(
        'INSERT INTO product_images (product_id, image_file, is_primary)
         VALUES (:product_id, :image_file, :is_primary)'
    );
    $insertedIds = [];

    $count = count($files['name']);
    for ($i = 0; $i < $count; $i++) {
        $single = [
            'name' => $files['name'][$i] ?? '',
            'type' => $files['type'][$i] ?? '',
            'tmp_name' => $files['tmp_name'][$i] ?? '',
            'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$i] ?? 0,
        ];

        $stored = admin_catalog_store_upload($single, 'product');
        if (!$stored) {
            continue;
        }

        $statement->execute([
            ':product_id' => $productId,
            ':image_file' => $stored,
            ':is_primary' => $i === $primaryIndex ? 1 : 0,
        ]);
        $insertedIds[] = (int) $pdo->lastInsertId();
    }

    return $insertedIds;
}

function admin_product_create(array $input, array $files): int
{
    $pdo = get_database_connection();
    admin_product_validate_input($pdo, $input, $files, true);
    $name = trim((string) ($input['name'] ?? ''));

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            'INSERT INTO products
             (name, description, price, stock_quantity, category_id, brand_id, sub_category_id, is_featured, visibility)
             VALUES
             (:name, :description, :price, :stock_quantity, :category_id, :brand_id, :sub_category_id, :is_featured, :visibility)'
        );
        $statement->execute([
            ':name' => $name,
            ':description' => trim((string) ($input['description'] ?? '')),
            ':price' => (float) ($input['price'] ?? 0),
            ':stock_quantity' => max(0, (int) ($input['stock'] ?? 0)),
            ':category_id' => (int) ($input['category'] ?? 0),
            ':brand_id' => (int) ($input['brand'] ?? 0),
            ':sub_category_id' => (($input['subcategory'] ?? '') !== '') ? (int) $input['subcategory'] : null,
            ':is_featured' => (($input['featured'] ?? 'no') === 'yes') ? 1 : 0,
            ':visibility' => (($input['visibility'] ?? 'visible') === 'visible') ? 1 : 0,
        ]);

        $productId = (int) $pdo->lastInsertId();
        admin_product_save_specs($pdo, $productId, (array) ($input['spec_names'] ?? []));
        admin_product_save_named_options($pdo, 'product_colors', 'color_name', $productId, (array) ($input['color_names'] ?? []));
        admin_product_save_named_options($pdo, 'product_sizes', 'size_name', $productId, (array) ($input['size_names'] ?? []));
        admin_product_save_compatibility_links(
            $pdo,
            $productId,
            (int) ($input['category'] ?? 0),
            (array) ($input['compatible_product_ids'] ?? [])
        );
        admin_product_add_images($pdo, $productId, $files['images'] ?? [], max(0, (int) ($input['primary_image_index'] ?? 0)));

        $pdo->commit();
        return $productId;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function admin_product_delete_image_rows(PDO $pdo, array $imageIds): array
{
    if ($imageIds === []) {
        return [];
    }

    $cleanIds = array_values(array_filter(array_map('intval', $imageIds), static fn (int $id): bool => $id > 0));
    if ($cleanIds === []) {
        return [];
    }

    $placeholders = implode(', ', array_fill(0, count($cleanIds), '?'));
    $select = $pdo->prepare('SELECT image_file FROM product_images WHERE image_id IN (' . $placeholders . ')');
    $select->execute($cleanIds);
    $paths = array_map('strval', $select->fetchAll(PDO::FETCH_COLUMN));

    $delete = $pdo->prepare('DELETE FROM product_images WHERE image_id IN (' . $placeholders . ')');
    $delete->execute($cleanIds);

    return $paths;
}

function admin_product_replace_image_rows(PDO $pdo, int $productId, array $files): array
{
    if (!isset($files['name']) || !is_array($files['name'])) {
        return [];
    }

    $select = $pdo->prepare(
        'SELECT image_file
         FROM product_images
         WHERE product_id = :product_id AND image_id = :image_id
         LIMIT 1'
    );
    $update = $pdo->prepare(
        'UPDATE product_images
         SET image_file = :image_file
         WHERE product_id = :product_id AND image_id = :image_id'
    );

    $pathsToDelete = [];
    foreach ($files['name'] as $imageId => $name) {
        $imageId = (int) $imageId;
        if ($imageId <= 0) {
            continue;
        }

        $select->execute([
            ':product_id' => $productId,
            ':image_id' => $imageId,
        ]);
        $existingPath = $select->fetchColumn();
        if (!is_string($existingPath) || trim($existingPath) === '') {
            continue;
        }

        $single = [
            'name' => $name ?? '',
            'type' => $files['type'][$imageId] ?? '',
            'tmp_name' => $files['tmp_name'][$imageId] ?? '',
            'error' => $files['error'][$imageId] ?? UPLOAD_ERR_NO_FILE,
            'size' => $files['size'][$imageId] ?? 0,
        ];

        $stored = admin_catalog_store_upload($single, 'product');
        if (!$stored) {
            continue;
        }

        $update->execute([
            ':image_file' => $stored,
            ':product_id' => $productId,
            ':image_id' => $imageId,
        ]);

        $pathsToDelete[] = $existingPath;
    }

    return $pathsToDelete;
}

function admin_product_count_dependencies(PDO $pdo, string $table, int $productId): int
{
    if (!catalog_table_exists($table)) {
        return 0;
    }

    $statement = $pdo->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE product_id = :product_id');
    $statement->execute([':product_id' => $productId]);

    return (int) $statement->fetchColumn();
}

function admin_product_delete_dependencies(PDO $pdo, string $table, int $productId): void
{
    if (!catalog_table_exists($table)) {
        return;
    }

    $statement = $pdo->prepare('DELETE FROM ' . $table . ' WHERE product_id = :product_id');
    $statement->execute([':product_id' => $productId]);
}

function admin_product_update(int $productId, array $input, array $files): void
{
    $pdo = get_database_connection();
    if ($productId <= 0) {
        throw new InvalidArgumentException('Invalid product selected.');
    }
    admin_product_validate_input($pdo, $input, $files, false, $productId);

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            'UPDATE products
             SET name = :name,
                 description = :description,
                 price = :price,
                 stock_quantity = :stock_quantity,
                 category_id = :category_id,
                 brand_id = :brand_id,
                 sub_category_id = :sub_category_id,
                 is_featured = :is_featured,
                 visibility = :visibility
             WHERE product_id = :product_id'
        );
        $statement->execute([
            ':name' => trim((string) ($input['name'] ?? '')),
            ':description' => trim((string) ($input['description'] ?? '')),
            ':price' => (float) ($input['price'] ?? 0),
            ':stock_quantity' => max(0, (int) ($input['stock'] ?? 0)),
            ':category_id' => (int) ($input['category'] ?? 0),
            ':brand_id' => (int) ($input['brand'] ?? 0),
            ':sub_category_id' => (($input['subcategory'] ?? '') !== '') ? (int) $input['subcategory'] : null,
            ':is_featured' => (($input['featured'] ?? 'no') === 'yes') ? 1 : 0,
            ':visibility' => (($input['visibility'] ?? 'visible') === 'visible') ? 1 : 0,
            ':product_id' => $productId,
        ]);

        admin_product_save_specs($pdo, $productId, (array) ($input['spec_names'] ?? []));
        admin_product_save_named_options($pdo, 'product_colors', 'color_name', $productId, (array) ($input['color_names'] ?? []));
        admin_product_save_named_options($pdo, 'product_sizes', 'size_name', $productId, (array) ($input['size_names'] ?? []));
        admin_product_save_compatibility_links(
            $pdo,
            $productId,
            (int) ($input['category'] ?? 0),
            (array) ($input['compatible_product_ids'] ?? [])
        );
        $deletedImagePaths = admin_product_delete_image_rows($pdo, (array) ($input['deleted_image_ids'] ?? []));
        $replacedImagePaths = admin_product_replace_image_rows($pdo, $productId, $files['replacement_images'] ?? []);

        $primaryKey = trim((string) ($input['primary_image_key'] ?? ''));
        $primaryExistingId = 0;
        $primaryNewIndex = null;
        if (str_starts_with($primaryKey, 'existing:')) {
            $primaryExistingId = (int) substr($primaryKey, 9);
        } elseif (str_starts_with($primaryKey, 'new:')) {
            $primaryNewIndex = (int) substr($primaryKey, 4);
        }

        if ($primaryExistingId > 0) {
            $pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = :product_id')
                ->execute([':product_id' => $productId]);
            $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE product_id = :product_id AND image_id = :image_id')
                ->execute([':product_id' => $productId, ':image_id' => $primaryExistingId]);
        }

        $newImageIds = admin_product_add_images($pdo, $productId, $files['new_images'] ?? [], $primaryNewIndex ?? -1);

        if ($primaryNewIndex !== null && isset($newImageIds[$primaryNewIndex])) {
            $pdo->prepare('UPDATE product_images SET is_primary = 0 WHERE product_id = :product_id')
                ->execute([':product_id' => $productId]);
            $pdo->prepare('UPDATE product_images SET is_primary = 1 WHERE image_id = :image_id')
                ->execute([':image_id' => $newImageIds[$primaryNewIndex]]);
        }

        $pdo->commit();

        foreach (array_merge($deletedImagePaths, $replacedImagePaths) as $path) {
            admin_catalog_delete_file((string) $path);
        }
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function admin_product_delete(int $productId): array
{
    if ($productId <= 0) {
        throw new InvalidArgumentException('Invalid product selected.');
    }

    order_items_ensure_product_snapshot_support();

    $pdo = get_database_connection();
    if (!admin_catalog_record_exists($pdo, 'products', 'product_id', $productId)) {
        throw new RuntimeException('Product not found.');
    }

    $paths = $pdo->prepare('SELECT image_file FROM product_images WHERE product_id = :product_id');
    $paths->execute([':product_id' => $productId]);
    $imagePaths = array_map('strval', $paths->fetchAll(PDO::FETCH_COLUMN));

    $pdo->beginTransaction();
    try {
        admin_product_delete_dependencies($pdo, 'cart_items', $productId);
        admin_product_delete_dependencies($pdo, 'bundle_items', $productId);

        $pdo->prepare('DELETE FROM product_images WHERE product_id = :product_id')->execute([':product_id' => $productId]);
        $pdo->prepare('DELETE FROM product_specifications WHERE product_id = :product_id')->execute([':product_id' => $productId]);
        if (catalog_table_exists('product_colors')) {
            $pdo->prepare('DELETE FROM product_colors WHERE product_id = :product_id')->execute([':product_id' => $productId]);
        }
        if (catalog_table_exists('product_sizes')) {
            $pdo->prepare('DELETE FROM product_sizes WHERE product_id = :product_id')->execute([':product_id' => $productId]);
        }
        if (catalog_table_exists(catalog_product_compatibility_table())) {
            $pdo->prepare(
                'DELETE FROM ' . catalog_product_compatibility_table() . '
                 WHERE accessory_product_id = :accessory_product_id OR compatible_product_id = :compatible_product_id'
            )->execute([
                ':accessory_product_id' => $productId,
                ':compatible_product_id' => $productId,
            ]);
        }
        if (catalog_table_exists('unboxing_videos')) {
            $pdo->prepare('DELETE FROM unboxing_videos WHERE product_id = :product_id')->execute([':product_id' => $productId]);
        }
        $pdo->prepare('DELETE FROM products WHERE product_id = :product_id')->execute([':product_id' => $productId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }

    foreach ($imagePaths as $path) {
        admin_catalog_delete_file($path);
    }

    return [
        'action' => 'deleted',
        'message' => 'Product deleted successfully.',
    ];
}
