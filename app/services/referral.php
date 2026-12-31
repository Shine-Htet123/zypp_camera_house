<?php

require_once __DIR__ . '/../../database/user/auth.php';
require_once __DIR__ . '/../../database/user/membership.php';

function referral_claim_channels(): array
{
    return ['online', 'store'];
}

function referral_claim_table_exists(): bool
{
    if (array_key_exists('referral_claim_table_exists', $GLOBALS)) {
        return (bool) $GLOBALS['referral_claim_table_exists'];
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT 1
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
         LIMIT 1'
    );
    $statement->execute([':table_name' => 'referral_reward_claims']);
    $GLOBALS['referral_claim_table_exists'] = (bool) $statement->fetchColumn();

    return (bool) $GLOBALS['referral_claim_table_exists'];
}

function referral_mark_claim_table_ready(): void
{
    $GLOBALS['referral_claim_table_exists'] = true;
}

function referral_ensure_claim_table(): void
{
    static $ensured = false;

    if ($ensured) {
        return;
    }

    if (!referral_claim_table_exists()) {
        $pdo = get_database_connection();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS referral_reward_claims (
                id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT(20) UNSIGNED NOT NULL,
                referrer_user_id BIGINT(20) UNSIGNED NOT NULL,
                channel ENUM("online", "store") NOT NULL,
                discount_type ENUM("percentage", "fixed") NOT NULL,
                discount_value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                purchase_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                final_paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                order_id BIGINT(20) UNSIGNED DEFAULT NULL,
                reference_no VARCHAR(100) DEFAULT NULL,
                note TEXT DEFAULT NULL,
                claimed_by_admin_id BIGINT(20) UNSIGNED DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_referral_reward_claims_user (user_id),
                KEY idx_referral_reward_claims_referrer (referrer_user_id),
                KEY idx_referral_reward_claims_channel (channel),
                KEY idx_referral_reward_claims_order (order_id),
                KEY idx_referral_reward_claims_admin (claimed_by_admin_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
        );
    }

    referral_mark_claim_table_ready();
    $ensured = true;
}

function referral_order_statuses_that_count(): array
{
    return ['pending', 'confirmed', 'shipped', 'delivered'];
}

function referral_user_has_previous_order(int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }

    $statuses = referral_order_statuses_that_count();
    if ($statuses === []) {
        return false;
    }

    $pdo = get_database_connection();
    $placeholders = [];
    $bindings = [':user_id' => $userId];

    foreach ($statuses as $index => $status) {
        $placeholder = ':status_' . $index;
        $placeholders[] = $placeholder;
        $bindings[$placeholder] = $status;
    }

    $statement = $pdo->prepare(
        'SELECT 1
         FROM orders
         WHERE user_id = :user_id
           AND status IN (' . implode(', ', $placeholders) . ')
         LIMIT 1'
    );
    $statement->execute($bindings);

    return (bool) $statement->fetchColumn();
}

function referral_user_has_previous_store_purchase(int $userId): bool
{
    if ($userId <= 0 || !membership_purchase_credit_table_exists()) {
        return false;
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT 1
         FROM membership_purchase_credits
         WHERE user_id = :user_id
           AND amount > 0
         LIMIT 1'
    );
    $statement->execute([':user_id' => $userId]);

    return (bool) $statement->fetchColumn();
}

function referral_user_has_existing_claim(int $userId): bool
{
    if ($userId <= 0 || !referral_claim_table_exists()) {
        return false;
    }

    $pdo = get_database_connection();
    $statement = $pdo->prepare(
        'SELECT 1
         FROM referral_reward_claims
         WHERE user_id = :user_id
         LIMIT 1'
    );
    $statement->execute([':user_id' => $userId]);

    return (bool) $statement->fetchColumn();
}

function referral_format_percentage(float|int $value): string
{
    return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
}

function referral_empty_discount_view_model(): array
{
    return [
        'is_eligible' => false,
        'ineligibility_reason' => '',
        'user_id' => 0,
        'referrer_user_id' => 0,
        'has_computed_amount' => false,
        'purchase_amount' => 0,
        'amount' => 0,
        'amount_label' => '',
        'value_type' => '',
        'value' => 0.0,
        'value_label' => '',
        'tier_name' => '',
        'title' => '',
        'summary' => '',
    ];
}

function referral_resolve_discount_context(int $userId, float|int|null $discountBase = null): array
{
    $empty = referral_empty_discount_view_model();

    if ($userId <= 0) {
        $empty['ineligibility_reason'] = 'Customer account is required.';
        return $empty;
    }

    $user = auth_user_by_id($userId);
    if (!$user) {
        $empty['ineligibility_reason'] = 'Customer account was not found.';
        return $empty;
    }

    if (referral_user_has_existing_claim($userId)) {
        $empty['ineligibility_reason'] = 'Referral reward has already been claimed.';
        return $empty;
    }

    if (referral_user_has_previous_order($userId) || referral_user_has_previous_store_purchase($userId)) {
        $empty['ineligibility_reason'] = 'Referral reward is only available before the first recorded purchase.';
        return $empty;
    }

    $referrerUserId = $user ? (int) ($user['referred_by_user_id'] ?? 0) : 0;
    if ($referrerUserId <= 0) {
        $empty['ineligibility_reason'] = 'Customer does not have a referrer assigned yet.';
        return $empty;
    }

    $referrer = auth_user_by_id($referrerUserId);
    if (!$referrer || strtolower((string) ($referrer['status'] ?? 'active')) !== 'active') {
        $empty['ineligibility_reason'] = 'Referrer is not eligible for referral rewards.';
        return $empty;
    }

    $tiers = membership_fetch_tiers();
    if ($tiers === []) {
        $empty['ineligibility_reason'] = 'Referral reward tiers are not configured.';
        return $empty;
    }

    $referrerTier = membership_resolve_tier_for_spent(membership_fetch_user_total_spent($referrerUserId), $tiers);
    if ($referrerTier === null && ($referrer['membership_tier_id'] ?? null) !== null) {
        $referrerTier = membership_find_tier_by_id($tiers, (int) $referrer['membership_tier_id']);
    }

    if ($referrerTier === null) {
        $empty['ineligibility_reason'] = 'Referrer tier could not be resolved.';
        return $empty;
    }

    $valueType = strtolower(trim((string) ($referrerTier['referral_discount_type'] ?? '')));
    $value = (float) ($referrerTier['referral_discount_value'] ?? 0);
    if (!in_array($valueType, ['fixed', 'percentage'], true) || $value <= 0) {
        $empty['ineligibility_reason'] = 'Referrer tier does not have an active referral reward.';
        return $empty;
    }

    $tierName = trim((string) ($referrerTier['tier_name'] ?? 'member'));
    $valueLabel = $valueType === 'fixed'
        ? number_format($value) . ' MMK'
        : referral_format_percentage($value) . '%';

    $amount = 0;
    $purchaseAmount = 0;
    $hasComputedAmount = $discountBase !== null;
    if ($discountBase !== null) {
        $safeBase = max((float) $discountBase, 0);
        $purchaseAmount = $safeBase;
        $amount = $valueType === 'fixed'
            ? (int) round(max(min($value, $safeBase), 0))
            : (int) round(max(min($safeBase * ($value / 100), $safeBase), 0));
    }

    $summary = sprintf(
        'Your first purchase qualifies for %s off from the referrer\'s %s tier.',
        $valueLabel,
        $tierName !== '' ? $tierName : 'member'
    );

    if ($hasComputedAmount) {
        $summary .= ' Current savings: ' . number_format($amount) . ' MMK.';
    } else {
        $summary .= ' Exact savings will appear during checkout or in-store claim.';
    }

    return [
        'is_eligible' => true,
        'ineligibility_reason' => '',
        'user_id' => $userId,
        'referrer_user_id' => $referrerUserId,
        'has_computed_amount' => $hasComputedAmount,
        'purchase_amount' => $purchaseAmount,
        'amount' => $amount,
        'amount_label' => $hasComputedAmount ? number_format($amount) . ' MMK' : '',
        'value_type' => $valueType,
        'value' => $value,
        'value_label' => $valueLabel,
        'tier_name' => $tierName,
        'title' => 'Referral Welcome Discount',
        'summary' => $summary,
    ];
}

function referral_build_discount_view_model(int $userId, float|int|null $discountBase = null): array
{
    return referral_resolve_discount_context($userId, $discountBase);
}

function referral_is_duplicate_claim_exception(Throwable $exception): bool
{
    return $exception instanceof PDOException
        && (string) $exception->getCode() === '23000';
}

function referral_insert_claim_from_context(
    array $context,
    string $channel,
    array $options = [],
    ?PDO $pdo = null
): array {
    $channel = strtolower(trim($channel));
    if (!in_array($channel, referral_claim_channels(), true)) {
        throw new InvalidArgumentException('Referral claim channel is invalid.');
    }

    if (empty($context['is_eligible'])) {
        throw new RuntimeException((string) ($context['ineligibility_reason'] ?? 'Referral reward is not available.'));
    }

    if (empty($context['has_computed_amount'])) {
        throw new InvalidArgumentException('Referral claim amount must be computed before saving.');
    }

    $pdo = $pdo ?: get_database_connection();
    if (!referral_claim_table_exists()) {
        if ($pdo->inTransaction()) {
            throw new RuntimeException('Referral reward storage is not ready.');
        }
        referral_ensure_claim_table();
    }

    $purchaseAmount = max((float) ($context['purchase_amount'] ?? 0), 0);
    $discountAmount = max((float) ($context['amount'] ?? 0), 0);
    if ($discountAmount <= 0) {
        throw new RuntimeException('Referral reward amount must be greater than zero.');
    }

    $finalPaidAmount = array_key_exists('final_paid_amount', $options)
        ? max((float) $options['final_paid_amount'], 0)
        : max($purchaseAmount - $discountAmount, 0);
    $referenceNo = trim((string) ($options['reference_no'] ?? ''));
    $note = trim((string) ($options['note'] ?? ''));
    $orderId = isset($options['order_id']) ? (int) $options['order_id'] : 0;
    $claimedByAdminId = isset($options['claimed_by_admin_id']) ? (int) $options['claimed_by_admin_id'] : 0;

    try {
        $statement = $pdo->prepare(
            'INSERT INTO referral_reward_claims (
                user_id,
                referrer_user_id,
                channel,
                discount_type,
                discount_value,
                purchase_amount,
                discount_amount,
                final_paid_amount,
                order_id,
                reference_no,
                note,
                claimed_by_admin_id
             ) VALUES (
                :user_id,
                :referrer_user_id,
                :channel,
                :discount_type,
                :discount_value,
                :purchase_amount,
                :discount_amount,
                :final_paid_amount,
                :order_id,
                :reference_no,
                :note,
                :claimed_by_admin_id
             )'
        );
        $statement->bindValue(':user_id', (int) ($context['user_id'] ?? 0), PDO::PARAM_INT);
        $statement->bindValue(':referrer_user_id', (int) ($context['referrer_user_id'] ?? 0), PDO::PARAM_INT);
        $statement->bindValue(':channel', $channel, PDO::PARAM_STR);
        $statement->bindValue(':discount_type', (string) ($context['value_type'] ?? ''), PDO::PARAM_STR);
        $statement->bindValue(':discount_value', (float) ($context['value'] ?? 0));
        $statement->bindValue(':purchase_amount', $purchaseAmount);
        $statement->bindValue(':discount_amount', $discountAmount);
        $statement->bindValue(':final_paid_amount', $finalPaidAmount);
        $statement->bindValue(':order_id', $orderId > 0 ? $orderId : null, $orderId > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $statement->bindValue(':reference_no', $referenceNo !== '' ? $referenceNo : null, $referenceNo !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $statement->bindValue(':note', $note !== '' ? $note : null, $note !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $statement->bindValue(
            ':claimed_by_admin_id',
            $claimedByAdminId > 0 ? $claimedByAdminId : null,
            $claimedByAdminId > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL
        );
        $statement->execute();
    } catch (Throwable $exception) {
        if (referral_is_duplicate_claim_exception($exception)) {
            throw new RuntimeException('Referral reward has already been claimed.');
        }

        throw $exception;
    }

    return $context + [
        'claim_id' => (int) $pdo->lastInsertId(),
        'channel' => $channel,
        'purchase_amount' => $purchaseAmount,
        'final_paid_amount' => $finalPaidAmount,
        'reference_no' => $referenceNo,
    ];
}

function referral_record_claim(
    int $userId,
    string $channel,
    float|int $discountBase,
    array $options = [],
    ?PDO $pdo = null
): array {
    $context = referral_resolve_discount_context($userId, $discountBase);
    return referral_insert_claim_from_context($context, $channel, $options, $pdo);
}
