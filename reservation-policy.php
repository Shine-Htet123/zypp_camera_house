<?php
require_once __DIR__ . '/database/site_content.php';

$reservationContent = site_content_get_reservation_policy();
$seoTitle = (string) ($reservationContent['title'] ?? 'Reservation Policy');
$seoDescription = 'Review reservation rules and booking expectations before reserving products from ZYPP Camera House.';
$seoCanonical = app_url('/reservation-policy.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include './head.php'; ?>
    <link rel="stylesheet" href="./assets/css/reservation-policy.css">
</head>
<body>
    <?php include './navbar.php'; ?>

    <main class="reservation-policy-container">
        <h2><?php echo htmlspecialchars((string) ($reservationContent['title'] ?? 'Reservation Policy')); ?></h2>
        <div class="policy-box">
            <div class="policy-body">
                <?php foreach ((array) ($reservationContent['policies'] ?? []) as $policy): ?>
                    <?php if (trim((string) $policy) === '') {
                        continue;
                    } ?>
                    <p><?php echo htmlspecialchars((string) $policy); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    </main>

    <?php include './footer.php'; ?>

    <script src="./assets/js/reservation-policy.js"></script>
</body>
</html>
