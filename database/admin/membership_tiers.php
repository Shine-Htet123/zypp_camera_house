<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/discounts.php';

function admin_membership_build_range(float $minSpent, ?float $maxSpent): string
{
    $minText = number_format($minSpent) . ' MMK';
    if ($maxSpent === null) {
        return '>' . $minText;
    }

    if ($minSpent <= 0) {
        return '<' . number_format($maxSpent) . ' MMK';
    }

    return $minText . ' - ' . number_format($maxSpent) . ' MMK';
}

function admin_membership_discount_name(string $tierName): string
{
    $base = trim($tierName) !== '' ? trim($tierName) . ' Member Discount' : 'Member Discount';
    if (mb_strlen($base) <= 150) {
        return $base;
    }

    return mb_substr($base, 0, 147) . '...';
}

function admin_membership_format_discount_value(string $valueType, float $value): string
{
    if ($valueType === 'fixed') {
        return number_format($value) . ' MMK off';
    }

    return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . '% off';
}

function admin_membership_fetch_tier_row(int $tierId): ?array
{
    if ($tierId <= 0) {
        return null;
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT id, tier_name, min_spent, max_spent, referral_discount_type, referral_discount_value
         FROM membership_tiers
         WHERE id = :tier_id
         LIMIT 1'
    );
    $statement->execute([':tier_id' => $tierId]);
    $tier = $statement->fetch();

    return $tier ?: null;
}

function admin_fetch_membership_tiers(): array
{
    $pdo = get_database_connection();
    $statement = $pdo->query(
        'SELECT
            mt.id,
            mt.tier_name,
            mt.min_spent,
            mt.max_spent,
            mt.referral_discount_type,
            mt.referral_discount_value,
            (
                SELECT COUNT(*)
                FROM membership_discounts md
                WHERE md.tier_id = mt.id
            ) AS membership_discount_count
         FROM membership_tiers mt
         ORDER BY mt.min_spent ASC, mt.id ASC'
    );

    $tiers = $statement->fetchAll() ?: [];
    foreach ($tiers as &$tier) {
        $minSpent = (float) $tier['min_spent'];
        $maxSpent = $tier['max_spent'] !== null ? (float) $tier['max_spent'] : null;
        $tier['range'] = admin_membership_build_range($minSpent, $maxSpent);
        $tier['referral_discount_type_label'] = $tier['referral_discount_type'] !== null
            ? ucfirst((string) $tier['referral_discount_type'])
            : '';
        $tier['membership_discount_count'] = (int) ($tier['membership_discount_count'] ?? 0);
    }

    return $tiers;
}

function admin_membership_validate(array $input, ?int $currentTierId = null): array
{
    $tierName = trim((string) ($input['tier_name'] ?? ''));
    $minRaw = str_replace(',', '', trim((string) ($input['min_spent'] ?? '')));
    $maxRaw = str_replace(',', '', trim((string) ($input['max_spent'] ?? '')));
    $refTypeRaw = strtolower(trim((string) ($input['referral_discount_type'] ?? '')));
    $refValueRaw = str_replace(',', '', trim((string) ($input['referral_discount_value'] ?? '')));

    if ($tierName === '') {
        throw new InvalidArgumentException('Member tier name is required.');
    }

    if ($minRaw === '') {
        $minSpent = 0.0;
    } else {
        if (!is_numeric($minRaw) || (float) $minRaw < 0) {
            throw new InvalidArgumentException('Min spent must be a valid non-negative number.');
        }
        $minSpent = (float) $minRaw;
    }
    $maxSpent = null;
    if ($maxRaw !== '') {
        if (!is_numeric($maxRaw) || (float) $maxRaw < 0) {
            throw new InvalidArgumentException('Max spent must be a valid non-negative number.');
        }
        $maxSpent = (float) $maxRaw;
        if ($maxSpent < $minSpent) {
            throw new InvalidArgumentException('Max spent must be greater than or equal to min spent.');
        }
    }

    $refType = $refTypeRaw !== '' ? $refTypeRaw : null;
    if ($refType !== null && !in_array($refType, ['percentage', 'fixed'], true)) {
        throw new InvalidArgumentException('Referral discount type is invalid.');
    }

    $refValue = null;
    if ($refValueRaw !== '') {
        if (!is_numeric($refValueRaw) || (float) $refValueRaw < 0) {
            throw new InvalidArgumentException('Referral discount value must be a valid non-negative number.');
        }
        $refValue = (float) $refValueRaw;
    }

    if (($refType === null) xor ($refValue === null)) {
        throw new InvalidArgumentException('Referral discount type and value must be provided together.');
    }

    if ($refType === 'percentage' && $refValue !== null && $refValue > 100) {
        throw new InvalidArgumentException('Percentage referral discount cannot exceed 100%.');
    }

    admin_membership_assert_range_available($minSpent, $maxSpent, $currentTierId);

    return [
        'tier_name' => $tierName,
        'min_spent' => $minSpent,
        'max_spent' => $maxSpent,
        'referral_discount_type' => $refType,
        'referral_discount_value' => $refValue,
    ];
}

function admin_membership_assert_range_available(float $minSpent, ?float $maxSpent, ?int $currentTierId = null): void
{
    $pdo = get_database_connection();
    if ($currentTierId !== null) {
        $statement = $pdo->prepare(
            'SELECT id, min_spent, max_spent
             FROM membership_tiers
             WHERE id <> :current_id'
        );
        $statement->execute([':current_id' => $currentTierId]);
    } else {
        $statement = $pdo->query(
            'SELECT id, min_spent, max_spent
             FROM membership_tiers'
        );
    }

    $newMax = $maxSpent ?? INF;
    foreach ($statement->fetchAll() as $tier) {
        $otherMin = (float) $tier['min_spent'];
        $otherMax = $tier['max_spent'] !== null ? (float) $tier['max_spent'] : INF;
        if ($minSpent < $otherMax && $otherMin < $newMax) {
            throw new InvalidArgumentException('Membership tier spending ranges cannot overlap.');
        }
    }
}

function admin_membership_sync_discount_names(int $tierId, string $tierName, ?PDO $pdo = null): void
{
    if ($tierId <= 0) {
        return;
    }

    $pdo = $pdo ?? get_database_connection();
    $statement = $pdo->prepare(
        'UPDATE discounts d
         INNER JOIN membership_discounts md ON md.discount_id = d.id
         SET d.name = :name,
             d.valid_user = :valid_user
         WHERE md.tier_id = :tier_id'
    );
    $statement->execute([
        ':name' => admin_membership_discount_name($tierName),
        ':valid_user' => 'tier:' . $tierId,
        ':tier_id' => $tierId,
    ]);
}

function admin_membership_cleanup_orphan_discounts(array $discountIds, ?PDO $pdo = null): void
{
    $discountIds = array_values(array_unique(array_filter(array_map('intval', $discountIds), static fn (int $id): bool => $id > 0)));
    if ($discountIds === []) {
        return;
    }

    $pdo = $pdo ?? get_database_connection();
    $placeholders = implode(', ', array_fill(0, count($discountIds), '?'));

    $statement = $pdo->prepare(
        'SELECT discount_id
         FROM membership_discounts
         WHERE discount_id IN (' . $placeholders . ')
         GROUP BY discount_id'
    );
    $statement->execute($discountIds);
    $stillLinkedIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $stillLinkedLookup = array_fill_keys($stillLinkedIds, true);

    $orphanIds = array_values(array_filter(
        $discountIds,
        static fn (int $discountId): bool => !isset($stillLinkedLookup[$discountId])
    ));
    if ($orphanIds === []) {
        return;
    }

    $orphanPlaceholders = implode(', ', array_fill(0, count($orphanIds), '?'));
    $pdo->prepare('DELETE FROM discount_conditions WHERE discount_id IN (' . $orphanPlaceholders . ')')
        ->execute($orphanIds);
    $pdo->prepare('DELETE FROM discounts WHERE id IN (' . $orphanPlaceholders . ')')
        ->execute($orphanIds);
}

function admin_membership_save(array $input): int
{
    $tierId = isset($input['tier_id']) ? (int) $input['tier_id'] : 0;
    $validated = admin_membership_validate($input, $tierId > 0 ? $tierId : null);
    $pdo = get_database_connection();

    if ($tierId > 0) {
        $statement = $pdo->prepare(
            'UPDATE membership_tiers
             SET tier_name = :tier_name,
                 min_spent = :min_spent,
                 max_spent = :max_spent,
                 referral_discount_type = :referral_discount_type,
                 referral_discount_value = :referral_discount_value
             WHERE id = :id'
        );
        $statement->execute([
            ':tier_name' => $validated['tier_name'],
            ':min_spent' => $validated['min_spent'],
            ':max_spent' => $validated['max_spent'],
            ':referral_discount_type' => $validated['referral_discount_type'],
            ':referral_discount_value' => $validated['referral_discount_value'],
            ':id' => $tierId,
        ]);

        admin_membership_sync_discount_names($tierId, $validated['tier_name'], $pdo);

        return $tierId;
    }

    $statement = $pdo->prepare(
        'INSERT INTO membership_tiers (tier_name, min_spent, max_spent, referral_discount_type, referral_discount_value)
         VALUES (:tier_name, :min_spent, :max_spent, :referral_discount_type, :referral_discount_value)'
    );
    $statement->execute([
        ':tier_name' => $validated['tier_name'],
        ':min_spent' => $validated['min_spent'],
        ':max_spent' => $validated['max_spent'],
        ':referral_discount_type' => $validated['referral_discount_type'],
        ':referral_discount_value' => $validated['referral_discount_value'],
    ]);

    return (int) $pdo->lastInsertId();
}

function admin_membership_delete(int $tierId): void
{
    if ($tierId <= 0) {
        throw new InvalidArgumentException('Membership tier not found.');
    }

    $pdo = get_database_connection();
    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare('SELECT discount_id FROM membership_discounts WHERE tier_id = :tier_id');
        $statement->execute([':tier_id' => $tierId]);
        $discountIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: []);

        $pdo->prepare('DELETE FROM membership_discounts WHERE tier_id = :tier_id')
            ->execute([':tier_id' => $tierId]);
        admin_membership_cleanup_orphan_discounts($discountIds, $pdo);

        $pdo->prepare('UPDATE users SET membership_tier_id = NULL WHERE membership_tier_id = :tier_id')
            ->execute([':tier_id' => $tierId]);

        $statement = $pdo->prepare('DELETE FROM membership_tiers WHERE id = :tier_id');
        $statement->execute([':tier_id' => $tierId]);
        if ($statement->rowCount() === 0) {
            throw new RuntimeException('Membership tier not found.');
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function admin_membership_fetch_discount_targets(): array
{
    $targets = admin_fetch_discount_apply_targets();

    return [
        'products' => array_map(
            static fn (array $product): array => [
                'id' => (int) ($product['product_id'] ?? 0),
                'name' => (string) ($product['name'] ?? ''),
                'meta' => trim((string) ($product['brand_name'] ?? '')),
            ],
            (array) ($targets['products'] ?? [])
        ),
        'categories' => array_map(
            static fn (array $category): array => [
                'id' => (int) ($category['category_id'] ?? 0),
                'name' => (string) ($category['name'] ?? ''),
                'meta' => '',
            ],
            (array) ($targets['categories'] ?? [])
        ),
        'brands' => array_map(
            static fn (array $brand): array => [
                'id' => (int) ($brand['brand_id'] ?? 0),
                'name' => (string) ($brand['name'] ?? ''),
                'meta' => '',
            ],
            (array) ($targets['brands'] ?? [])
        ),
    ];
}

function admin_membership_fetch_discount_target_record(string $targetType, int $targetId): ?array
{
    if ($targetId <= 0) {
        return null;
    }

    $pdo = get_database_connection();

    if ($targetType === 'product') {
        $statement = $pdo->prepare(
            'SELECT
                p.product_id AS target_id,
                p.name AS target_name,
                b.name AS target_meta
             FROM products p
             LEFT JOIN brands b ON b.brand_id = p.brand_id
             WHERE p.product_id = :target_id
             LIMIT 1'
        );
    } elseif ($targetType === 'category') {
        $statement = $pdo->prepare(
            'SELECT
                c.category_id AS target_id,
                c.name AS target_name,
                "" AS target_meta
             FROM categories c
             WHERE c.category_id = :target_id
             LIMIT 1'
        );
    } elseif ($targetType === 'brand') {
        $statement = $pdo->prepare(
            'SELECT
                b.brand_id AS target_id,
                b.name AS target_name,
                "" AS target_meta
             FROM brands b
             WHERE b.brand_id = :target_id
             LIMIT 1'
        );
    } else {
        return null;
    }

    $statement->execute([':target_id' => $targetId]);
    $row = $statement->fetch();

    return $row ?: null;
}

function admin_membership_resolve_discount_priority(): int
{
    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT MIN(priority)
         FROM discounts
         WHERE LOWER(discount_type) = "membership"'
    );
    $statement->execute();
    $priority = (int) $statement->fetchColumn();

    return $priority > 0 ? $priority : 1;
}

function admin_membership_fetch_discount_link_row(int $membershipDiscountId): ?array
{
    if ($membershipDiscountId <= 0) {
        return null;
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT id, tier_id, discount_id
         FROM membership_discounts
         WHERE id = :id
         LIMIT 1'
    );
    $statement->execute([':id' => $membershipDiscountId]);
    $row = $statement->fetch();

    return $row ?: null;
}

function admin_membership_validate_discount_rule(array $input): array
{
    $membershipDiscountId = (int) ($input['membership_discount_id'] ?? 0);
    $tierId = (int) ($input['discount_tier_id'] ?? $input['tier_id'] ?? 0);
    $targetType = strtolower(trim((string) ($input['target_type'] ?? '')));
    $targetId = (int) ($input['target_id'] ?? 0);
    $valueType = strtolower(trim((string) ($input['discount_value_type'] ?? '')));
    $valueRaw = str_replace(',', '', trim((string) ($input['discount_value'] ?? '')));

    $tier = admin_membership_fetch_tier_row($tierId);
    if (!$tier) {
        throw new InvalidArgumentException('Please choose a valid membership tier.');
    }

    if (!in_array($targetType, ['product', 'category', 'brand'], true)) {
        throw new InvalidArgumentException('Please choose whether this rule applies to a product, category, or brand.');
    }

    $target = admin_membership_fetch_discount_target_record($targetType, $targetId);
    if (!$target) {
        throw new InvalidArgumentException('Please choose a valid discount target.');
    }

    if (!in_array($valueType, ['percentage', 'fixed'], true)) {
        throw new InvalidArgumentException('Discount type is invalid.');
    }

    if ($valueRaw === '' || !is_numeric($valueRaw) || (float) $valueRaw <= 0) {
        throw new InvalidArgumentException('Discount value must be a valid number greater than zero.');
    }

    $value = (float) $valueRaw;
    if ($valueType === 'percentage' && $value > 100) {
        throw new InvalidArgumentException('Percentage membership discounts cannot exceed 100%.');
    }

    if ($membershipDiscountId > 0 && !admin_membership_fetch_discount_link_row($membershipDiscountId)) {
        throw new InvalidArgumentException('Membership discount rule not found.');
    }

    return [
        'membership_discount_id' => $membershipDiscountId,
        'tier_id' => (int) ($tier['id'] ?? 0),
        'tier_name' => (string) ($tier['tier_name'] ?? ''),
        'target_type' => $targetType,
        'target_id' => $targetId,
        'value_type' => $valueType,
        'value' => $value,
    ];
}

function admin_fetch_membership_discount_rules(int $tierId): array
{
    if ($tierId <= 0) {
        return [];
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT
            md.id AS membership_discount_id,
            md.tier_id,
            d.id AS discount_id,
            d.name,
            d.value_type,
            d.value,
            dc.apply_to AS target_type,
            dc.ref_id AS target_id,
            p.name AS product_name,
            pb.name AS product_brand_name,
            c.name AS category_name,
            b.name AS brand_name
         FROM membership_discounts md
         INNER JOIN discounts d ON d.id = md.discount_id
         LEFT JOIN discount_conditions dc
            ON dc.id = (
                SELECT dc2.id
                FROM discount_conditions dc2
                WHERE dc2.discount_id = d.id
                ORDER BY dc2.id ASC
                LIMIT 1
            )
         LEFT JOIN products p
            ON dc.apply_to = "product"
           AND p.product_id = dc.ref_id
         LEFT JOIN brands pb
            ON pb.brand_id = p.brand_id
         LEFT JOIN categories c
            ON dc.apply_to = "category"
           AND c.category_id = dc.ref_id
         LEFT JOIN brands b
            ON dc.apply_to = "brand"
           AND b.brand_id = dc.ref_id
         WHERE md.tier_id = :tier_id
         ORDER BY md.id ASC'
    );
    $statement->execute([':tier_id' => $tierId]);

    $rules = $statement->fetchAll() ?: [];
    foreach ($rules as &$rule) {
        $targetType = strtolower((string) ($rule['target_type'] ?? ''));
        $targetName = '';
        $targetMeta = '';
        if ($targetType === 'product') {
            $targetName = (string) ($rule['product_name'] ?? '');
            $targetMeta = (string) ($rule['product_brand_name'] ?? '');
        } elseif ($targetType === 'category') {
            $targetName = (string) ($rule['category_name'] ?? '');
        } elseif ($targetType === 'brand') {
            $targetName = (string) ($rule['brand_name'] ?? '');
        }

        $rule['membership_discount_id'] = (int) ($rule['membership_discount_id'] ?? 0);
        $rule['discount_id'] = (int) ($rule['discount_id'] ?? 0);
        $rule['tier_id'] = (int) ($rule['tier_id'] ?? 0);
        $rule['target_id'] = (int) ($rule['target_id'] ?? 0);
        $rule['target_type'] = $targetType;
        $rule['target_type_label'] = $targetType !== '' ? ucfirst($targetType) : 'Target';
        $rule['target_name'] = $targetName !== '' ? $targetName : 'Unassigned target';
        $rule['target_meta'] = $targetMeta;
        $rule['value_type'] = strtolower((string) ($rule['value_type'] ?? 'percentage'));
        $rule['value'] = (float) ($rule['value'] ?? 0);
        $rule['value_label'] = admin_membership_format_discount_value($rule['value_type'], $rule['value']);
    }

    return $rules;
}

function admin_fetch_membership_discount_rules_by_tier(array $tiers): array
{
    $rulesByTier = [];
    foreach ($tiers as $tier) {
        $tierId = (int) ($tier['id'] ?? 0);
        $rulesByTier[$tierId] = $tierId > 0 ? admin_fetch_membership_discount_rules($tierId) : [];
    }

    return $rulesByTier;
}

function admin_membership_save_discount_rule(array $input): int
{
    $validated = admin_membership_validate_discount_rule($input);
    $membershipDiscountId = (int) ($validated['membership_discount_id'] ?? 0);
    $tierId = (int) ($validated['tier_id'] ?? 0);
    $pdo = get_database_connection();
    $pdo->beginTransaction();

    try {
        $discountId = 0;
        if ($membershipDiscountId > 0) {
            $link = admin_membership_fetch_discount_link_row($membershipDiscountId);
            if (!$link) {
                throw new InvalidArgumentException('Membership discount rule not found.');
            }

            $discountId = (int) ($link['discount_id'] ?? 0);
            $statement = $pdo->prepare(
                'UPDATE discounts
                 SET name = :name,
                     discount_type = "membership",
                     value_type = :value_type,
                     value = :value,
                     valid_user = :valid_user,
                     priority = :priority,
                     start_date = NULL,
                     end_date = NULL,
                     status = "active"
                 WHERE id = :discount_id'
            );
            $statement->execute([
                ':name' => admin_membership_discount_name((string) ($validated['tier_name'] ?? '')),
                ':value_type' => $validated['value_type'],
                ':value' => $validated['value'],
                ':valid_user' => 'tier:' . $tierId,
                ':priority' => admin_membership_resolve_discount_priority(),
                ':discount_id' => $discountId,
            ]);

            $pdo->prepare('UPDATE membership_discounts SET tier_id = :tier_id WHERE id = :id')
                ->execute([
                    ':tier_id' => $tierId,
                    ':id' => $membershipDiscountId,
                ]);

            $pdo->prepare('DELETE FROM discount_conditions WHERE discount_id = :discount_id')
                ->execute([':discount_id' => $discountId]);
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO discounts (
                    public_discount_id,
                    name,
                    discount_type,
                    value_type,
                    value,
                    valid_user,
                    priority,
                    start_date,
                    end_date,
                    status
                 ) VALUES (
                    :public_discount_id,
                    :name,
                    "membership",
                    :value_type,
                    :value,
                    :valid_user,
                    :priority,
                    NULL,
                    NULL,
                    "active"
                 )'
            );
            $statement->execute([
                ':public_discount_id' => admin_discount_generate_public_id($pdo),
                ':name' => admin_membership_discount_name((string) ($validated['tier_name'] ?? '')),
                ':value_type' => $validated['value_type'],
                ':value' => $validated['value'],
                ':valid_user' => 'tier:' . $tierId,
                ':priority' => admin_membership_resolve_discount_priority(),
            ]);
            $discountId = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO membership_discounts (tier_id, discount_id)
                 VALUES (:tier_id, :discount_id)'
            )->execute([
                ':tier_id' => $tierId,
                ':discount_id' => $discountId,
            ]);
        }

        $pdo->prepare(
            'INSERT INTO discount_conditions (discount_id, apply_to, ref_id)
             VALUES (:discount_id, :apply_to, :ref_id)'
        )->execute([
            ':discount_id' => $discountId,
            ':apply_to' => $validated['target_type'],
            ':ref_id' => $validated['target_id'],
        ]);

        $pdo->commit();

        return $tierId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function admin_membership_delete_discount_rule(int $membershipDiscountId): int
{
    $link = admin_membership_fetch_discount_link_row($membershipDiscountId);
    if (!$link) {
        throw new InvalidArgumentException('Membership discount rule not found.');
    }

    $tierId = (int) ($link['tier_id'] ?? 0);
    $discountId = (int) ($link['discount_id'] ?? 0);

    $pdo = get_database_connection();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM membership_discounts WHERE id = :id')
            ->execute([':id' => $membershipDiscountId]);
        admin_membership_cleanup_orphan_discounts([$discountId], $pdo);
        $pdo->commit();

        return $tierId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
