<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/membership.php';
require_once __DIR__ . '/../../app/services/referral.php';

function customer_status_label(string $status): string
{
    return ucfirst(strtolower($status));
}

function customer_member_level(?string $tierName, int $referralCount): string
{
    $tierName = trim((string) $tierName);
    if ($tierName !== '') {
        return $tierName;
    }

    if ($referralCount > 0) {
        return 'Referral Customer';
    }

    return 'Standard Customer';
}

function customer_format_mmk(float $amount): string
{
    return number_format($amount) . ' MMK';
}

function customer_is_deleted_identity(?string $name, ?string $email): bool
{
    $name = trim((string) $name);
    $email = trim((string) $email);

    return $name === 'Deleted Account'
        && preg_match('/^deleted-user-\d+-[a-f0-9]+@deleted\.local$/i', $email) === 1;
}

function customer_fetch_user_by_public_id(PDO $pdo, string $customerId): array
{
    $statement = $pdo->prepare(
        'SELECT id, public_user_id, name, email, status, referred_by_user_id
         FROM users
         WHERE public_user_id = :customer_id
         LIMIT 1'
    );
    $statement->execute([':customer_id' => $customerId]);
    $user = $statement->fetch();

    if (!$user || customer_is_deleted_identity($user['name'] ?? null, $user['email'] ?? null)) {
        throw new RuntimeException('Customer not found.');
    }

    return $user;
}

function customer_fetch_active_referrer_by_public_id(PDO $pdo, string $referrerCustomerId): array
{
    $referrerCustomerId = trim($referrerCustomerId);
    if ($referrerCustomerId === '') {
        throw new InvalidArgumentException('Referrer customer ID is required.');
    }

    $statement = $pdo->prepare(
        'SELECT id, public_user_id, name, email, status
         FROM users
         WHERE public_user_id = :public_user_id
         LIMIT 1'
    );
    $statement->execute([':public_user_id' => $referrerCustomerId]);
    $user = $statement->fetch();

    if (!$user || customer_is_deleted_identity($user['name'] ?? null, $user['email'] ?? null)) {
        throw new RuntimeException('Referrer customer was not found.');
    }

    if (strtolower((string) ($user['status'] ?? 'active')) !== 'active') {
        throw new RuntimeException('Referrer customer is not active.');
    }

    return $user;
}

function customer_bind_referrer_to_user(PDO $pdo, array $customerUser, array $referrerUser): array
{
    $customerUserId = (int) ($customerUser['id'] ?? 0);
    $referrerUserId = (int) ($referrerUser['id'] ?? 0);

    if ($customerUserId <= 0) {
        throw new InvalidArgumentException('Customer is required.');
    }

    if ($referrerUserId <= 0) {
        throw new InvalidArgumentException('Referrer customer is required.');
    }

    if ($customerUserId === $referrerUserId) {
        throw new RuntimeException('Customers cannot refer themselves.');
    }

    $existingReferrerUserId = (int) ($customerUser['referred_by_user_id'] ?? 0);
    if ($existingReferrerUserId > 0 && $existingReferrerUserId !== $referrerUserId) {
        throw new RuntimeException('This customer is already linked to another referrer.');
    }

    if ($existingReferrerUserId <= 0) {
        $statement = $pdo->prepare(
            'UPDATE users
             SET referred_by_user_id = :referrer_user_id
             WHERE id = :user_id
               AND (referred_by_user_id IS NULL OR referred_by_user_id = 0)'
        );
        $statement->execute([
            ':referrer_user_id' => $referrerUserId,
            ':user_id' => $customerUserId,
        ]);
    }

    return customer_fetch_user_by_public_id($pdo, (string) ($customerUser['public_user_id'] ?? ''));
}

function customer_insert_membership_purchase_credit(
    PDO $pdo,
    int $userId,
    float $amount,
    ?string $referenceNo = null,
    ?string $note = null,
    ?int $adminId = null
): void {
    $referenceNo = trim((string) $referenceNo);
    $note = trim((string) $note);

    if ($userId <= 0) {
        throw new InvalidArgumentException('Customer is required.');
    }

    if ($amount <= 0) {
        throw new InvalidArgumentException('Store purchase credit amount must be greater than zero.');
    }

    $insert = $pdo->prepare(
        'INSERT INTO membership_purchase_credits (
            user_id,
            amount,
            reference_no,
            note,
            created_by_admin_id
         ) VALUES (
            :user_id,
            :amount,
            :reference_no,
            :note,
            :created_by_admin_id
         )'
    );
    $insert->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $insert->bindValue(':amount', $amount);
    $insert->bindValue(':reference_no', $referenceNo !== '' ? $referenceNo : null, $referenceNo !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
    $insert->bindValue(':note', $note !== '' ? $note : null, $note !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
    $insert->bindValue(':created_by_admin_id', $adminId !== null && $adminId > 0 ? $adminId : null, $adminId !== null && $adminId > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
    $insert->execute();
}

function customer_build_store_referral_credit_note(float $purchaseAmount, float $discountAmount, ?string $note = null): string
{
    $parts = [
        sprintf(
            'Store referral claim recorded. Purchase: %s. Referral discount: %s.',
            customer_format_mmk($purchaseAmount),
            customer_format_mmk($discountAmount)
        ),
    ];

    $note = trim((string) $note);
    if ($note !== '') {
        $parts[] = $note;
    }

    return implode(' ', $parts);
}

function update_customer_status_by_public_id(string $customerId, string $status): array
{
    $customerId = trim($customerId);
    $status = strtolower(trim($status));
    $allowedStatuses = ['active', 'suspended', 'banned'];

    if ($customerId === '' || !in_array($status, $allowedStatuses, true)) {
        throw new InvalidArgumentException('Invalid customer or status.');
    }

    $pdo = get_database_connection();
    customer_fetch_user_by_public_id($pdo, $customerId);

    $statement = $pdo->prepare('UPDATE users SET status = :status WHERE public_user_id = :customer_id');
    $statement->execute([
        ':status' => $status,
        ':customer_id' => $customerId,
    ]);

    if ($statement->rowCount() === 0) {
        return [
            'success' => true,
            'status' => $status,
            'status_label' => customer_status_label($status),
        ];
    }

    return [
        'success' => true,
        'status' => $status,
        'status_label' => customer_status_label($status),
    ];
}

function add_store_purchase_credit_by_public_id(
    string $customerId,
    float $amount,
    ?string $referenceNo = null,
    ?string $note = null,
    ?int $adminId = null
): array {
    $customerId = trim($customerId);
    $referenceNo = trim((string) $referenceNo);
    $note = trim((string) $note);

    if ($customerId === '') {
        throw new InvalidArgumentException('Customer is required.');
    }

    if ($amount <= 0) {
        throw new InvalidArgumentException('Store purchase credit amount must be greater than zero.');
    }

    membership_ensure_purchase_credit_table();

    $pdo = get_database_connection();
    $user = customer_fetch_user_by_public_id($pdo, $customerId);

    customer_insert_membership_purchase_credit(
        $pdo,
        (int) $user['id'],
        $amount,
        $referenceNo,
        $note,
        $adminId
    );

    $summary = membership_fetch_user_summary((int) $user['id']);

    return [
        'success' => true,
        'message' => 'Store purchase credit added successfully.',
        'customer_name' => (string) ($user['name'] ?? 'Customer'),
        'member_level' => (string) ($summary['current_title'] ?? 'Standard Customer'),
        'total_spent' => (float) ($summary['total_spent'] ?? 0),
        'total_spent_label' => customer_format_mmk((float) ($summary['total_spent'] ?? 0)),
        'credited_amount' => $amount,
        'credited_amount_label' => customer_format_mmk($amount),
    ];
}

function claim_store_referral_reward_by_public_id(
    string $customerId,
    string $referrerCustomerId,
    float $purchaseAmount,
    ?string $referenceNo = null,
    ?string $note = null,
    bool $countTowardMembership = true,
    ?int $adminId = null
): array {
    $customerId = trim($customerId);
    $referrerCustomerId = trim($referrerCustomerId);
    $referenceNo = trim((string) $referenceNo);
    $note = trim((string) $note);

    if ($customerId === '') {
        throw new InvalidArgumentException('Customer is required.');
    }

    if ($referrerCustomerId === '') {
        throw new InvalidArgumentException('Referrer customer ID is required.');
    }

    if ($purchaseAmount <= 0) {
        throw new InvalidArgumentException('Store purchase amount must be greater than zero.');
    }

    referral_ensure_claim_table();
    if ($countTowardMembership) {
        membership_ensure_purchase_credit_table();
    }

    $pdo = get_database_connection();
    $user = customer_fetch_user_by_public_id($pdo, $customerId);
    $referrer = customer_fetch_active_referrer_by_public_id($pdo, $referrerCustomerId);
    $claim = [];

    $pdo->beginTransaction();

    try {
        $user = customer_bind_referrer_to_user($pdo, $user, $referrer);
        $claim = referral_record_claim(
            (int) $user['id'],
            'store',
            $purchaseAmount,
            [
                'reference_no' => $referenceNo,
                'note' => $note,
                'claimed_by_admin_id' => $adminId,
            ],
            $pdo
        );

        $netPaidAmount = max((float) ($claim['final_paid_amount'] ?? 0), 0);
        if ($countTowardMembership && $netPaidAmount > 0) {
            customer_insert_membership_purchase_credit(
                $pdo,
                (int) $user['id'],
                $netPaidAmount,
                $referenceNo,
                customer_build_store_referral_credit_note(
                    (float) ($claim['purchase_amount'] ?? 0),
                    (float) ($claim['amount'] ?? 0),
                    $note
                ),
                $adminId
            );
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }

    $summary = membership_fetch_user_summary((int) $user['id']);
    $rewardAmount = (float) ($claim['amount'] ?? 0);
    $netPaidAmount = max((float) ($claim['final_paid_amount'] ?? 0), 0);

    return [
        'success' => true,
        'message' => 'Store referral reward claimed successfully.',
        'customer_name' => (string) ($user['name'] ?? 'Customer'),
        'referrer_customer_id' => (string) ($referrer['public_user_id'] ?? ''),
        'referrer_name' => (string) ($referrer['name'] ?? 'Referrer'),
        'member_level' => (string) ($summary['current_title'] ?? 'Standard Customer'),
        'total_spent' => (float) ($summary['total_spent'] ?? 0),
        'total_spent_label' => customer_format_mmk((float) ($summary['total_spent'] ?? 0)),
        'purchase_amount' => (float) ($claim['purchase_amount'] ?? 0),
        'purchase_amount_label' => customer_format_mmk((float) ($claim['purchase_amount'] ?? 0)),
        'reward_amount' => $rewardAmount,
        'reward_amount_label' => customer_format_mmk($rewardAmount),
        'reward_value_label' => (string) ($claim['value_label'] ?? ''),
        'net_paid_amount' => $netPaidAmount,
        'net_paid_amount_label' => customer_format_mmk($netPaidAmount),
        'counted_toward_membership' => $countTowardMembership && $netPaidAmount > 0,
        'reference_no' => $referenceNo,
        'tier_name' => (string) ($claim['tier_name'] ?? ''),
    ];
}

function fetch_admin_customers(array $filters = []): array
{
    $pdo = get_database_connection();
    $query = <<<SQL
        SELECT
            u.public_user_id,
            u.name,
            u.email,
            u.status,
            u.created_at,
            mt.tier_name,
            COALESCE(default_address.phone, '') AS phone,
            COALESCE(default_address.township, '') AS township,
            COALESCE(default_address.city, '') AS city,
            COALESCE(referrals.referral_count, 0) AS referral_count
        FROM users u
        LEFT JOIN membership_tiers mt
            ON mt.id = u.membership_tier_id
        LEFT JOIN (
            SELECT ua.user_id, ua.phone, ua.township, ua.city
            FROM user_addresses ua
            WHERE ua.is_default = 1
        ) AS default_address
            ON default_address.user_id = u.id
        LEFT JOIN (
            SELECT referred_by_user_id, COUNT(*) AS referral_count
            FROM users
            WHERE referred_by_user_id IS NOT NULL
            GROUP BY referred_by_user_id
        ) AS referrals
            ON referrals.referred_by_user_id = u.id
        WHERE 1 = 1
          AND NOT (
              u.name = :deleted_name
              AND u.email LIKE :deleted_email_pattern
          )
    SQL;

    $bindings = [
        ':deleted_name' => 'Deleted Account',
        ':deleted_email_pattern' => 'deleted-user-%@deleted.local',
    ];
    $searchQuery = trim((string) ($filters['q'] ?? ''));
    if ($searchQuery !== '') {
        $searchBinding = '%' . $searchQuery . '%';
        $query .= ' AND (
            u.public_user_id LIKE :query_id
            OR u.name LIKE :query_name
            OR u.email LIKE :query_email
        )';
        $bindings[':query_id'] = $searchBinding;
        $bindings[':query_name'] = $searchBinding;
        $bindings[':query_email'] = $searchBinding;
    }

    $query .= ' ORDER BY u.created_at DESC, u.id DESC';
    $statement = $pdo->prepare($query);
    $statement->execute($bindings);

    $customers = [];
    $memberLevels = [];

    foreach (($statement->fetchAll() ?: []) as $row) {
        $memberLevel = customer_member_level(
            isset($row['tier_name']) ? (string) $row['tier_name'] : null,
            (int) $row['referral_count']
        );

        $customer = [
            'id' => $row['public_user_id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'township' => $row['township'],
            'city' => $row['city'],
            'member_level' => $memberLevel,
            'status' => customer_status_label((string) $row['status']),
            'joined' => date('d.m.Y H:i:s', strtotime((string) $row['created_at'])),
        ];

        $customers[] = $customer;
        $memberLevels[$memberLevel] = true;
    }

    $memberLevelOptions = array_keys($memberLevels);
    sort($memberLevelOptions, SORT_NATURAL | SORT_FLAG_CASE);

    return [
        'customers' => $customers,
        'member_level_options' => $memberLevelOptions,
    ];
}

