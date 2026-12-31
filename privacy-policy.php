<?php
require_once __DIR__ . '/database/site_content.php';

$seoTitle = 'Privacy Policy';
$seoDescription = 'Read how ZYPP Camera House collects, uses, and protects customer information.';
$seoCanonical = app_url('/privacy-policy.php');
$seoImage = app_path('/storage/uploads/contents/logo.png');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php include __DIR__ . '/head.php'; ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_path('/assets/css/legal-pages.css')); ?>">
</head>
<body>
    <?php include __DIR__ . '/navbar.php'; ?>

    <main class="legal-page">
        <header class="legal-hero">
            <span class="legal-eyebrow">Legal</span>
            <h1>Privacy Policy</h1>
            <p>This page explains what information ZYPP Camera House collects, why we collect it, and how customers can contact us about privacy-related requests.</p>
        </header>

        <section class="legal-grid">
            <article class="legal-card">
                <h2>Information We Collect</h2>
                <ul>
                    <li>Account details such as your name, email address, password, and profile information when you create an account.</li>
                    <li>Order and checkout details such as delivery address, phone number, purchased items, payment status, and support notes.</li>
                    <li>Technical information such as browser details, session data, and device-related information used to protect the website and improve performance.</li>
                    <li>Social login information when you choose an available third-party sign-in option, such as the provider account ID, email address, and basic profile name shared by that provider.</li>
                </ul>
            </article>

            <article class="legal-card">
                <h2>How We Use Information</h2>
                <ul>
                    <li>To create and maintain your customer account.</li>
                    <li>To process orders, deliveries, returns, warranty communication, and customer support.</li>
                    <li>To improve website functionality, security, fraud prevention, and customer experience.</li>
                    <li>To communicate with you about your orders, service requests, and account-related updates.</li>
                </ul>
            </article>

            <article class="legal-card">
                <h2>How We Store and Share Data</h2>
                <p>We keep customer information only as needed for account management, transactions, legal compliance, operational records, and support. We do not sell customer personal data.</p>
                <p>We may share limited information with service providers that help us operate the website or fulfill orders, such as payment, delivery, hosting, messaging, or authentication providers, only when reasonably necessary.</p>
            </article>

            <article class="legal-card">
                <h2>Your Choices</h2>
                <ul>
                    <li>You may update account information from your profile where available.</li>
                    <li>You may request account deletion or removal of stored personal data by contacting us.</li>
                    <li>You may disconnect third-party login access from the relevant provider account settings, where supported.</li>
                </ul>
            </article>

        </section>

        <p class="legal-meta">Last updated: April 10, 2026</p>
    </main>

    <?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
