<?php
require_once __DIR__ . '/app/services/checkout.php';
require_once __DIR__ . '/database/site_content.php';

customer_auth_require_login('/delivery.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        checkout_save_draft($_POST);
        customer_auth_redirect('/payment.php');
    } catch (Throwable $exception) {
        checkout_flash_set($exception->getMessage(), 'error');
        $_SESSION['checkout_draft'] = [
            'user_id' => (int) (customer_auth_current_user()['id'] ?? 0),
            'first_name' => trim((string) ($_POST['first_name'] ?? '')),
            'last_name' => trim((string) ($_POST['last_name'] ?? '')),
            'company' => trim((string) ($_POST['company'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'address' => trim((string) ($_POST['address'] ?? '')),
            'state' => trim((string) ($_POST['state'] ?? '')),
            'city' => trim((string) ($_POST['city'] ?? '')),
            'township' => trim((string) ($_POST['township'] ?? '')),
            'postal_code' => trim((string) ($_POST['postal_code'] ?? '')),
            'delivery_type' => trim((string) ($_POST['delivery_type'] ?? 'delivery')),
            'delivery_method_id' => (int) ($_POST['delivery_method'] ?? 0),
            'payment_method' => trim((string) ($_POST['payment_method'] ?? '')),
            'selected_address_id' => (int) ($_POST['selected_address_id'] ?? 0),
            'set_default' => !empty($_POST['set_default']),
        ];
        customer_auth_redirect('/delivery.php');
    }
}

$checkoutFlash = checkout_flash_consume();
$prefill = checkout_get_prefill();
$deliveryCart = customer_cart_fetch_view_model();
$referralPreview = !empty($prefill['user_id'])
    ? referral_build_discount_view_model((int) $prefill['user_id'], max((int) ($deliveryCart['items_total'] ?? 0) - (int) ($deliveryCart['total_discount'] ?? 0), 0))
    : ['is_eligible' => false];
$deliveryMethods = checkout_fetch_delivery_methods();
$paymentDefinitions = checkout_get_payment_method_definitions_by_key();
$paymentMethods = [];
foreach ($paymentDefinitions as $paymentKey => $paymentDefinition) {
    $paymentMethods[$paymentKey] = (string) ($paymentDefinition['label'] ?? $paymentKey);
}
$deliveryPaymentMethodMap = checkout_get_delivery_payment_method_map_for_view($deliveryMethods);
$selectedDeliveryMethodId = (int) ($prefill['delivery_method_id'] ?? 0);
$selectedDeliveryType = (string) ($prefill['delivery_type'] ?? 'delivery');
$availablePaymentMethods = $paymentMethods;
if ($selectedDeliveryType === 'delivery' && $selectedDeliveryMethodId > 0) {
    $availableKeys = (array) ($deliveryPaymentMethodMap[(string) $selectedDeliveryMethodId] ?? array_keys($paymentMethods));
    $availablePaymentMethods = array_intersect_key($paymentMethods, array_flip($availableKeys));
}
$selectedPaymentMethod = (string) ($prefill['payment_method'] ?? '');
if ($selectedPaymentMethod !== '' && !array_key_exists($selectedPaymentMethod, $availablePaymentMethods)) {
    $selectedPaymentMethod = '';
}
$deliveryLocations = site_content_get_delivery_locations();
$stateOptions = (array) ($deliveryLocations['states'] ?? []);
$selectedState = trim((string) ($prefill['state'] ?? ''));
$selectedCity = trim((string) ($prefill['city'] ?? ''));
$selectedTownship = trim((string) ($prefill['township'] ?? ''));
$savedAddresses = (array) ($prefill['saved_addresses'] ?? []);
$selectedAddressId = (int) ($prefill['selected_address_id'] ?? 0);
$cityOptions = [];
$townshipOptions = [];
$deliveryCssVersion = @filemtime(__DIR__ . '/assets/css/delivery.css') ?: time();
$deliveryJsVersion = @filemtime(__DIR__ . '/assets/js/delivery.js') ?: time();

$addTownships = static function (array $townships) use (&$townshipOptions): void {
    foreach ($townships as $township) {
        $townshipName = trim((string) $township);
        if ($townshipName !== '' && !in_array($townshipName, $townshipOptions, true)) {
            $townshipOptions[] = $townshipName;
        }
    }
};

foreach ($stateOptions as $stateOption) {
    $stateName = trim((string) ($stateOption['name'] ?? ''));
    if ($selectedState !== '' && $stateName !== $selectedState) {
        continue;
    }

    foreach ((array) ($stateOption['cities'] ?? []) as $cityOption) {
        $cityName = trim((string) ($cityOption['name'] ?? ''));
        if ($cityName !== '' && !array_key_exists($cityName, $cityOptions)) {
            $cityOptions[$cityName] = $cityOption;
        }

        if ($selectedCity === '' || $cityName === $selectedCity) {
            $addTownships((array) ($cityOption['townships'] ?? []));
        }
    }
}

$cityOptions = array_values($cityOptions);
$townshipOptions = site_content_sort_localized_strings($townshipOptions);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include 'head.php'; ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_path('/assets/css/delivery.css?v=' . (int) $deliveryCssVersion)); ?>">
</head>
<body>
    <?php include 'navbar.php'; ?>

    <main class="delivery-page">
        <section class="checkout-steps">
            <span class="step done">Cart</span>
            <span class="step-line"></span>
            <span class="step active">Delivery</span>
            <span class="step-line"></span>
            <span class="step">Payment</span>
            <span class="step-line"></span>
            <span class="step">Confirmation</span>
        </section>

        <section class="delivery-card">
            <h2>Contact Information</h2>
            <?php if (!empty($referralPreview['is_eligible'])): ?>
                <div class="delivery-referral-note">
                    <span class="delivery-referral-badge"><?php echo htmlspecialchars((string) ($referralPreview['title'] ?? 'Referral Welcome Discount')); ?></span>
                    <p><?php echo htmlspecialchars((string) ($referralPreview['summary'] ?? '')); ?></p>
                </div>
            <?php endif; ?>
            <form class="delivery-form" method="post" action="/delivery.php">
                <div class="field-row two-col">
                    <div class="field">
                        <input type="text" name="first_name" placeholder="First Name" required value="<?php echo htmlspecialchars((string) ($prefill['first_name'] ?? '')); ?>">
                    </div>
                    <div class="field">
                        <input type="text" name="last_name" placeholder="Last Name" required value="<?php echo htmlspecialchars((string) ($prefill['last_name'] ?? '')); ?>">
                    </div>
                </div>
                <div class="field-row">
                    <div class="field">
                        <input type="text" name="company" placeholder="Company (Optional)" value="<?php echo htmlspecialchars((string) ($prefill['company'] ?? '')); ?>">
                    </div>
                </div>
                <div class="field-row">
                    <div class="field">
                        <input type="tel" name="phone" placeholder="Phone" required value="<?php echo htmlspecialchars((string) ($prefill['phone'] ?? '')); ?>">
                    </div>
                </div>
                <div class="field-row">
                    <div class="field">
                        <input type="email" name="email" placeholder="Email" required value="<?php echo htmlspecialchars((string) ($prefill['email'] ?? '')); ?>">
                    </div>
                </div>

                <h3>Delivery Information</h3>
                <?php if ($savedAddresses !== []): ?>
                    <div class="field-row">
                        <div class="field">
                            <label class="field-label">Saved Address</label>
                            <div class="custom-select" data-name="selected_address_id" data-address-select>
                                <button type="button" class="select-trigger">
                                    <span class="select-label">
                                        <?php
                                        $selectedAddressLabel = 'Choose a saved address';
                                        foreach ($savedAddresses as $savedAddress) {
                                            if ((int) ($savedAddress['address_id'] ?? 0) !== $selectedAddressId) {
                                                continue;
                                            }

                                            $selectedAddressLabel = (string) ($savedAddress['label'] ?? $selectedAddressLabel);
                                            if (!empty($savedAddress['is_default'])) {
                                                $selectedAddressLabel .= ' (Default)';
                                            }
                                            break;
                                        }
                                        echo htmlspecialchars($selectedAddressLabel);
                                        ?>
                                    </span>
                                    <span class="select-arrow"></span>
                                </button>
                                <ul class="select-options">
                                    <?php foreach ($savedAddresses as $savedAddress): ?>
                                        <li data-value="<?php echo (int) ($savedAddress['address_id'] ?? 0); ?>">
                                            <?php
                                            $optionLabel = (string) ($savedAddress['label'] ?? 'Saved address');
                                            if (!empty($savedAddress['is_default'])) {
                                                $optionLabel .= ' (Default)';
                                            }
                                            echo htmlspecialchars($optionLabel);
                                            ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                                <input type="hidden" name="selected_address_id" value="<?php echo $selectedAddressId; ?>">
                            </div>
                            <p class="field-hint">Pick one of your saved profile addresses to fill the delivery form instantly.</p>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="field-row">
                    <div class="field">
                        <input type="text" name="address" placeholder="Address" value="<?php echo htmlspecialchars((string) ($prefill['address'] ?? '')); ?>">
                    </div>
                </div>
                <div class="field-row two-col">
                    <div class="field">
                        <div class="custom-select" data-name="state">
                            <button type="button" class="select-trigger">
                                <span class="select-label"><?php echo htmlspecialchars((string) (($prefill['state'] ?? '') !== '' ? $prefill['state'] : 'State/Province')); ?></span>
                                <span class="select-arrow"></span>
                            </button>
                            <ul class="select-options">
                                <?php foreach ($stateOptions as $stateOption): ?>
                                    <li data-value="<?php echo htmlspecialchars((string) ($stateOption['name'] ?? '')); ?>"><?php echo htmlspecialchars((string) ($stateOption['name'] ?? '')); ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <input type="hidden" name="state" value="<?php echo htmlspecialchars((string) ($prefill['state'] ?? '')); ?>">
                        </div>
                    </div>
                    <div class="field">
                        <div class="custom-select" data-name="city">
                            <button type="button" class="select-trigger">
                                <span class="select-label"><?php echo htmlspecialchars((string) (($prefill['city'] ?? '') !== '' ? $prefill['city'] : 'City')); ?></span>
                                <span class="select-arrow"></span>
                            </button>
                            <ul class="select-options">
                                <?php foreach ($cityOptions as $cityOption): ?>
                                    <li data-value="<?php echo htmlspecialchars((string) ($cityOption['name'] ?? '')); ?>"><?php echo htmlspecialchars((string) ($cityOption['name'] ?? '')); ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <input type="hidden" name="city" value="<?php echo htmlspecialchars((string) ($prefill['city'] ?? '')); ?>">
                        </div>
                    </div>
                </div>
                <div class="field-row two-col">
                    <div class="field">
                        <div class="custom-select" data-name="township">
                            <button type="button" class="select-trigger">
                                <span class="select-label"><?php echo htmlspecialchars((string) (($prefill['township'] ?? '') !== '' ? $prefill['township'] : 'Township')); ?></span>
                                <span class="select-arrow"></span>
                            </button>
                            <ul class="select-options">
                                <?php foreach ($townshipOptions as $townshipOption): ?>
                                    <li data-value="<?php echo htmlspecialchars((string) $townshipOption); ?>"><?php echo htmlspecialchars((string) $townshipOption); ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <input type="hidden" name="township" value="<?php echo htmlspecialchars((string) ($prefill['township'] ?? '')); ?>">
                        </div>
                    </div>
                    <div class="field">
                        <input type="text" name="postal_code" placeholder="Postal Code" value="<?php echo htmlspecialchars((string) ($prefill['postal_code'] ?? '')); ?>">
                    </div>
                </div>
                <div class="delivery-type-box">
                    <div class="delivery-type">
                        <label class="radio-row">
                            <input type="radio" name="delivery_type" value="delivery" <?php echo (($prefill['delivery_type'] ?? 'delivery') === 'delivery') ? 'checked' : ''; ?>>
                            <span>Delivery</span>
                        </label>
                        <hr>
                        <label class="radio-row">
                            <input type="radio" name="delivery_type" value="pickup" <?php echo (($prefill['delivery_type'] ?? '') === 'pickup') ? 'checked' : ''; ?>>
                            <span>Pick up</span>
                        </label>
                    </div>
                    <label class="checkbox-row">
                        <input type="checkbox" name="set_default" <?php echo !empty($prefill['set_default']) ? 'checked' : ''; ?>>
                        <span>Set as Default</span>
                    </label>
                </div>

                <div class="field-row two-col">
                    <div class="field<?php echo (($prefill['delivery_type'] ?? 'delivery') === 'pickup') ? ' is-hidden' : ''; ?>" data-delivery-method-field>
                        <div class="custom-select" data-name="delivery_method">
                            <button type="button" class="select-trigger">
                                <span class="select-label">
                                    <?php
                                    $selectedMethodName = 'Delivery Method';
                                    foreach ($deliveryMethods as $method) {
                                        if ((int) $method['delivery_method_id'] === (int) ($prefill['delivery_method_id'] ?? 0)) {
                                            $selectedMethodName = (string) $method['name'];
                                            break;
                                        }
                                    }
                                    echo htmlspecialchars($selectedMethodName);
                                    ?>
                                </span>
                                <span class="select-arrow"></span>
                            </button>
                            <ul class="select-options">
                                <?php foreach ($deliveryMethods as $method): ?>
                                    <li data-value="<?php echo (int) $method['delivery_method_id']; ?>">
                                        <?php echo htmlspecialchars((string) $method['name']); ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <input type="hidden" name="delivery_method" value="<?php echo (int) ($prefill['delivery_method_id'] ?? 0); ?>">
                        </div>
                    </div>
                    <div class="field">
                        <div class="custom-select" data-name="payment_method">
                            <button type="button" class="select-trigger">
                                <span class="select-label">
                                    <?php
                                    $selectedPaymentLabel = 'Payment Method';
                                    foreach ($availablePaymentMethods as $code => $label) {
                                        if ($code === $selectedPaymentMethod) {
                                            $selectedPaymentLabel = $label;
                                            break;
                                        }
                                    }
                                    echo htmlspecialchars($selectedPaymentLabel);
                                    ?>
                                </span>
                                <span class="select-arrow"></span>
                            </button>
                            <ul class="select-options">
                                <?php foreach ($availablePaymentMethods as $code => $label): ?>
                                    <li data-value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($label); ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <input type="hidden" name="payment_method" value="<?php echo htmlspecialchars($selectedPaymentMethod); ?>">
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a class="back-btn" href="<?php echo htmlspecialchars(app_path('/cart.php')); ?>">Back</a>
                    <button type="submit" class="continue-btn">Continue</button>
                </div>
            </form>
        </section>
    </main>

    <?php include './footer.php'; ?>
    <?php if ($checkoutFlash): ?>
        <script>window.__checkoutFlash = <?php echo json_encode($checkoutFlash, JSON_UNESCAPED_SLASHES); ?>;</script>
    <?php endif; ?>
    <script>
        window.__deliveryLocations = <?php echo json_encode($deliveryLocations, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
        window.__savedAddresses = <?php echo json_encode($savedAddresses, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
        window.__deliveryPaymentMethods = <?php echo json_encode([
            'methods' => array_map(static fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($paymentMethods), array_values($paymentMethods)),
            'map' => $deliveryPaymentMethodMap,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script src="<?php echo htmlspecialchars(app_path('/assets/js/delivery.js?v=' . (int) $deliveryJsVersion)); ?>"></script>
</body>
</html>
