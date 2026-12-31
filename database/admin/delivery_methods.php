<?php

require_once __DIR__ . '/../../config/database.php';

function admin_delivery_method_column_exists(string $column): bool
{
    static $cache = [];
    if (array_key_exists($column, $cache)) {
        return $cache[$column];
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT 1
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = "delivery_methods"
           AND COLUMN_NAME = :column_name
         LIMIT 1'
    );
    $statement->execute([':column_name' => $column]);

    $cache[$column] = (bool) $statement->fetchColumn();

    return $cache[$column];
}

function admin_delivery_method_threshold_select_sql(): string
{
    $hasNewThreshold = admin_delivery_method_column_exists('free_shipping_threshold_new_customer');
    $hasOldThreshold = admin_delivery_method_column_exists('free_shipping_threshold_old_customer');

    if ($hasNewThreshold && $hasOldThreshold) {
        return 'free_shipping_threshold_new_customer, free_shipping_threshold_old_customer';
    }

    if (admin_delivery_method_column_exists('free_shipping_threshold')) {
        return 'free_shipping_threshold AS free_shipping_threshold_new_customer,
                free_shipping_threshold AS free_shipping_threshold_old_customer';
    }

    return 'NULL AS free_shipping_threshold_new_customer,
            NULL AS free_shipping_threshold_old_customer';
}

function admin_fetch_delivery_methods(): array
{
    $pdo = get_database_connection();
    $statement = $pdo->query(
        'SELECT delivery_method_id, name, supports_free_shipping, ' . admin_delivery_method_threshold_select_sql() . ', is_active, created_at
         FROM delivery_methods
         ORDER BY delivery_method_id ASC'
    );

    $methods = $statement->fetchAll() ?: [];
    $paymentMap = admin_delivery_method_fetch_payment_map();
    $activePaymentKeys = admin_delivery_method_active_payment_keys();
    foreach ($methods as &$method) {
        $deliveryMethodId = (int) ($method['delivery_method_id'] ?? 0);
        $methodPaymentKeys = $paymentMap[$deliveryMethodId] ?? $activePaymentKeys;
        $method['supports_free_shipping'] = (bool) $method['supports_free_shipping'];
        $method['is_active'] = (bool) $method['is_active'];
        $method['payment_methods'] = array_values(array_intersect($methodPaymentKeys, $activePaymentKeys));
        $method['free_shipping_threshold_new_customer_label'] = $method['free_shipping_threshold_new_customer'] !== null
            ? number_format((float) $method['free_shipping_threshold_new_customer']) . ' MMK'
            : '';
        $method['free_shipping_threshold_old_customer_label'] = $method['free_shipping_threshold_old_customer'] !== null
            ? number_format((float) $method['free_shipping_threshold_old_customer']) . ' MMK'
            : '';
    }

    return $methods;
}

function admin_delivery_method_validate(array $input, ?int $currentId = null): array
{
    $name = trim((string) ($input['name'] ?? ''));
    $supportsFreeShipping = !empty($input['supports_free_shipping']);
    $newThresholdRaw = str_replace(',', '', trim((string) ($input['free_shipping_threshold_new_customer'] ?? ($input['free_shipping_threshold'] ?? ''))));
    $oldThresholdRaw = str_replace(',', '', trim((string) ($input['free_shipping_threshold_old_customer'] ?? ($input['free_shipping_threshold'] ?? ''))));
    $isActive = !array_key_exists('is_active', $input) || !empty($input['is_active']);

    if ($name === '') {
        throw new InvalidArgumentException('Delivery method name is required.');
    }

    $pdo = get_database_connection();
    if ($currentId !== null && $currentId > 0) {
        $statement = $pdo->prepare(
            'SELECT delivery_method_id
             FROM delivery_methods
             WHERE LOWER(name) = LOWER(:name)
               AND delivery_method_id <> :delivery_method_id
             LIMIT 1'
        );
        $statement->execute([
            ':name' => $name,
            ':delivery_method_id' => $currentId,
        ]);
    } else {
        $statement = $pdo->prepare(
            'SELECT delivery_method_id
             FROM delivery_methods
             WHERE LOWER(name) = LOWER(:name)
             LIMIT 1'
        );
        $statement->execute([':name' => $name]);
    }

    if ($statement->fetch()) {
        throw new InvalidArgumentException('A delivery method with this name already exists.');
    }

    $newThreshold = null;
    $oldThreshold = null;

    if ($supportsFreeShipping) {
        if ($newThresholdRaw === '' || $oldThresholdRaw === '') {
            throw new InvalidArgumentException('Both new customer and old customer thresholds are required when free shipping is enabled.');
        }

        if (!is_numeric($newThresholdRaw) || (float) $newThresholdRaw < 0) {
            throw new InvalidArgumentException('New customer free shipping threshold must be a valid non-negative number.');
        }

        if (!is_numeric($oldThresholdRaw) || (float) $oldThresholdRaw < 0) {
            throw new InvalidArgumentException('Old customer free shipping threshold must be a valid non-negative number.');
        }

        $newThreshold = (float) $newThresholdRaw;
        $oldThreshold = (float) $oldThresholdRaw;
    }

    return [
        'name' => $name,
        'supports_free_shipping' => $supportsFreeShipping ? 1 : 0,
        'free_shipping_threshold_new_customer' => $newThreshold,
        'free_shipping_threshold_old_customer' => $oldThreshold,
        'is_active' => $isActive ? 1 : 0,
    ];
}

function admin_delivery_method_save(array $input): int
{
    $deliveryMethodId = isset($input['delivery_method_id']) ? (int) $input['delivery_method_id'] : 0;
    $validated = admin_delivery_method_validate($input, $deliveryMethodId > 0 ? $deliveryMethodId : null);
    $paymentKeys = admin_delivery_method_payment_keys_from_input($input);
    if ($paymentKeys === []) {
        throw new InvalidArgumentException('Choose at least one available payment method.');
    }

    $pdo = get_database_connection();
    $hasSplitThresholds = admin_delivery_method_column_exists('free_shipping_threshold_new_customer')
        && admin_delivery_method_column_exists('free_shipping_threshold_old_customer');

    if (
        !$hasSplitThresholds
        && $validated['free_shipping_threshold_new_customer'] !== $validated['free_shipping_threshold_old_customer']
    ) {
        throw new RuntimeException('Run the delivery method threshold migration before saving different thresholds for new and old customers.');
    }

    if ($deliveryMethodId > 0) {
        $pdo->beginTransaction();
        try {
            if ($hasSplitThresholds) {
                $statement = $pdo->prepare(
                    'UPDATE delivery_methods
                     SET name = :name,
                         supports_free_shipping = :supports_free_shipping,
                         free_shipping_threshold_new_customer = :free_shipping_threshold_new_customer,
                         free_shipping_threshold_old_customer = :free_shipping_threshold_old_customer,
                         is_active = :is_active
                     WHERE delivery_method_id = :delivery_method_id'
                );
                $statement->execute([
                    ':name' => $validated['name'],
                    ':supports_free_shipping' => $validated['supports_free_shipping'],
                    ':free_shipping_threshold_new_customer' => $validated['free_shipping_threshold_new_customer'],
                    ':free_shipping_threshold_old_customer' => $validated['free_shipping_threshold_old_customer'],
                    ':is_active' => $validated['is_active'],
                    ':delivery_method_id' => $deliveryMethodId,
                ]);
            } else {
                $statement = $pdo->prepare(
                    'UPDATE delivery_methods
                     SET name = :name,
                         supports_free_shipping = :supports_free_shipping,
                         free_shipping_threshold = :free_shipping_threshold,
                         is_active = :is_active
                     WHERE delivery_method_id = :delivery_method_id'
                );
                $statement->execute([
                    ':name' => $validated['name'],
                    ':supports_free_shipping' => $validated['supports_free_shipping'],
                    ':free_shipping_threshold' => $validated['free_shipping_threshold_new_customer'],
                    ':is_active' => $validated['is_active'],
                    ':delivery_method_id' => $deliveryMethodId,
                ]);
            }

            admin_delivery_method_replace_payment_methods($pdo, $deliveryMethodId, $paymentKeys);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        return $deliveryMethodId;
    }

    $pdo->beginTransaction();
    try {
        if ($hasSplitThresholds) {
            $statement = $pdo->prepare(
                'INSERT INTO delivery_methods (
                    name, supports_free_shipping, free_shipping_threshold_new_customer, free_shipping_threshold_old_customer, is_active
                 ) VALUES (
                    :name, :supports_free_shipping, :free_shipping_threshold_new_customer, :free_shipping_threshold_old_customer, :is_active
                 )'
            );
            $statement->execute([
                ':name' => $validated['name'],
                ':supports_free_shipping' => $validated['supports_free_shipping'],
                ':free_shipping_threshold_new_customer' => $validated['free_shipping_threshold_new_customer'],
                ':free_shipping_threshold_old_customer' => $validated['free_shipping_threshold_old_customer'],
                ':is_active' => $validated['is_active'],
            ]);
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO delivery_methods (name, supports_free_shipping, free_shipping_threshold, is_active)
                 VALUES (:name, :supports_free_shipping, :free_shipping_threshold, :is_active)'
            );
            $statement->execute([
                ':name' => $validated['name'],
                ':supports_free_shipping' => $validated['supports_free_shipping'],
                ':free_shipping_threshold' => $validated['free_shipping_threshold_new_customer'],
                ':is_active' => $validated['is_active'],
            ]);
        }

        $newDeliveryMethodId = (int) $pdo->lastInsertId();
        admin_delivery_method_replace_payment_methods($pdo, $newDeliveryMethodId, $paymentKeys);
        $pdo->commit();

        return $newDeliveryMethodId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function admin_delivery_method_delete(int $deliveryMethodId): void
{
    if ($deliveryMethodId <= 0) {
        throw new InvalidArgumentException('Delivery method not found.');
    }

    $pdo = get_database_connection();
    $ordersCount = 0;
    if (admin_delivery_method_table_exists('orders')) {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM orders WHERE delivery_method_id = :delivery_method_id'
        );
        $statement->execute([':delivery_method_id' => $deliveryMethodId]);
        $ordersCount = (int) $statement->fetchColumn();
    }

    if ($ordersCount > 0) {
        throw new RuntimeException('This delivery method is already used by orders. Set it inactive instead of deleting it.');
    }

    $statement = $pdo->prepare(
        'DELETE FROM delivery_methods WHERE delivery_method_id = :delivery_method_id'
    );
    $statement->execute([':delivery_method_id' => $deliveryMethodId]);

    if ($statement->rowCount() === 0) {
        throw new RuntimeException('Delivery method not found.');
    }
}

function admin_delivery_method_table_exists(string $table): bool
{
    $pdo = get_database_connection();
    $statement = $pdo->prepare('SHOW TABLES LIKE :table_name');
    $statement->execute([':table_name' => $table]);

    return (bool) $statement->fetchColumn();
}

function admin_delivery_method_payment_table_ensure(): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $pdo = get_database_connection();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS delivery_method_payment_methods (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            delivery_method_id BIGINT(20) UNSIGNED NOT NULL,
            payment_method_key VARCHAR(100) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_delivery_method_payment (delivery_method_id, payment_method_key),
            KEY idx_delivery_method_payment_method (payment_method_key),
            CONSTRAINT fk_delivery_method_payment_delivery
                FOREIGN KEY (delivery_method_id)
                REFERENCES delivery_methods (delivery_method_id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
    );

    $ensured = true;
}

function admin_delivery_method_normalize_payment_key(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '_', $value) ?? '';
    return trim($value, '_');
}

function admin_delivery_method_active_payment_keys(): array
{
    require_once __DIR__ . '/../site_content.php';

    $keys = [];
    foreach (site_content_get_payment_method_definitions(true) as $method) {
        $key = admin_delivery_method_normalize_payment_key((string) ($method['key'] ?? ''));
        if ($key !== '') {
            $keys[] = $key;
        }
    }

    return array_values(array_unique($keys));
}

function admin_delivery_method_payment_keys_from_input(array $input): array
{
    $activeKeys = admin_delivery_method_active_payment_keys();
    $submitted = $input['payment_methods'] ?? [];
    if (!is_array($submitted)) {
        $submitted = [];
    }

    $keys = [];
    foreach ($submitted as $paymentKey) {
        $paymentKey = admin_delivery_method_normalize_payment_key((string) $paymentKey);
        if ($paymentKey !== '' && in_array($paymentKey, $activeKeys, true)) {
            $keys[] = $paymentKey;
        }
    }

    return array_values(array_unique($keys));
}

function admin_delivery_method_fetch_payment_map(): array
{
    admin_delivery_method_payment_table_ensure();

    $pdo = get_database_connection();
    $statement = $pdo->query(
        'SELECT delivery_method_id, payment_method_key
         FROM delivery_method_payment_methods
         ORDER BY id ASC'
    );

    $map = [];
    foreach ($statement->fetchAll() ?: [] as $row) {
        $deliveryMethodId = (int) ($row['delivery_method_id'] ?? 0);
        $paymentKey = admin_delivery_method_normalize_payment_key((string) ($row['payment_method_key'] ?? ''));
        if ($deliveryMethodId <= 0 || $paymentKey === '') {
            continue;
        }

        $map[$deliveryMethodId][] = $paymentKey;
    }

    foreach ($map as &$keys) {
        $keys = array_values(array_unique($keys));
    }
    unset($keys);

    return $map;
}

function admin_delivery_method_replace_payment_methods(PDO $pdo, int $deliveryMethodId, array $paymentKeys): void
{
    admin_delivery_method_payment_table_ensure();

    $pdo->prepare('DELETE FROM delivery_method_payment_methods WHERE delivery_method_id = :delivery_method_id')
        ->execute([':delivery_method_id' => $deliveryMethodId]);

    if ($paymentKeys === []) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO delivery_method_payment_methods (delivery_method_id, payment_method_key)
         VALUES (:delivery_method_id, :payment_method_key)'
    );

    foreach ($paymentKeys as $paymentKey) {
        $statement->execute([
            ':delivery_method_id' => $deliveryMethodId,
            ':payment_method_key' => $paymentKey,
        ]);
    }
}
