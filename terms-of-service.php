<?php
require_once __DIR__ . '/database/site_content.php';

$seoTitle = 'Terms of Service';
$seoDescription = 'Read the basic terms for using the ZYPP Camera House website and customer account.';
$seoCanonical = app_url('/terms-of-service.php');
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
            <h1>Terms of Service</h1>
            <p>These terms describe the basic rules for using the ZYPP Camera House website, customer account features, and related services.</p>
        </header>

        <section class="legal-grid">
            <article class="legal-card">
                <h2>Use of the Website</h2>
                <p>By using this website, you agree to use it lawfully and in a way that does not damage, interrupt, misuse, or interfere with the service, the store, or other users.</p>
            </article>

            <article class="legal-card">
                <h2>Account Responsibility</h2>
                <ul>
                    <li>You are responsible for keeping your account credentials secure.</li>
                    <li>You are responsible for the accuracy of the information you provide during registration, checkout, and support requests.</li>
                    <li>We may suspend or restrict accounts involved in fraud, abuse, or misuse of the platform.</li>
                </ul>
            </article>

            <article class="legal-card">
                <h2>Orders and Availability</h2>
                <ul>
                    <li>Product listings, prices, availability, and delivery details may change without prior notice.</li>
                    <li>Submitting an order request does not guarantee final acceptance until the order is confirmed through our process.</li>
                    <li>Additional policies for delivery, reservation, payment, warranty, and support may apply where relevant.</li>
                </ul>
            </article>

            <article class="legal-card">
                <h2>Third-Party Services</h2>
                <p>The website may rely on external providers such as payment processors, login providers, analytics tools, or communication services. Their systems and policies may also affect how certain features work.</p>
            </article>

            <article class="legal-card">
                <h2>Limitation of Liability</h2>
                <p>We work to keep the website accurate and available, but we cannot guarantee uninterrupted service or that every page, listing, or integration will always be error-free. To the extent allowed by law, ZYPP Camera House is not liable for indirect or incidental losses arising from use of the site.</p>
            </article>

        </section>

        <p class="legal-meta">Last updated: April 10, 2026</p>
    </main>

    <?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
