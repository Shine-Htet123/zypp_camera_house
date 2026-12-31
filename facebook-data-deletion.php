<?php
require_once __DIR__ . '/database/site_content.php';

$seoTitle = 'Facebook Data Deletion Instructions';
$seoDescription = 'Instructions for removing Facebook access and requesting deletion of stored account data from ZYPP Camera House.';
$seoCanonical = app_url('/facebook-data-deletion.php');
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
            <span class="legal-eyebrow">Facebook Login</span>
            <h1>Data Deletion Instructions</h1>
            <p>If you used Facebook Login with ZYPP Camera House and want to remove access or request deletion of associated data, follow the steps below.</p>
        </header>

        <section class="legal-grid">
            <article class="legal-card">
                <h2>Remove Facebook Access</h2>
                <ol>
                    <li>Log in to your Facebook account.</li>
                    <li>Open <strong>Settings &amp; Privacy</strong>, then go to <strong>Settings</strong>.</li>
                    <li>Open <strong>Apps and Websites</strong>.</li>
                    <li>Find <strong>ZYPP Camera House</strong> in the connected apps list.</li>
                    <li>Choose <strong>Remove</strong> to disconnect Facebook Login from our website.</li>
                </ol>
            </article>

            <article class="legal-card">
                <h2>Request Deletion of Stored Data</h2>
                <p>After removing the app from Facebook, submit your deletion request through the support method provided by ZYPP Camera House and include enough account information for us to identify your record, such as the email address used on your account.</p>
            </article>

            <article class="legal-card">
                <h2>What We Delete</h2>
                <p>When we verify your request, we will delete or anonymize the Facebook-linked account data stored on our systems to the extent allowed by our legal, fraud-prevention, accounting, and order-retention obligations.</p>
            </article>
        </section>

        <p class="legal-meta">Last updated: April 10, 2026</p>
    </main>

    <?php include __DIR__ . '/footer.php'; ?>
</body>
</html>
