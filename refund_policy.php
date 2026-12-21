<?php require_once __DIR__ . '/includes/business.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Refund Policy | Aalaya</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="user/css/user-style.css?v=<?php echo @filemtime(__DIR__ . '/user/css/user-style.css'); ?>">
    <style>
        .policy-container {
            max-width: 800px;
            margin: 40px auto;
            background: #141417;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 4px 30px rgba(0,0,0,0.5);
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        h1 { color: var(--primary); margin-bottom: 20px; }
        h2 { color: var(--text-main); margin-top: 30px; margin-bottom: 15px; font-size: 1.5rem; }
        p { color: var(--secondary); line-height: 1.6; margin-bottom: 15px; }
        ul { margin-left: 20px; margin-bottom: 15px; color: var(--secondary); }
        li { margin-bottom: 8px; }
        .back-link { display: inline-block; margin-top: 20px; color: var(--primary); text-decoration: none; font-weight: 600; }
        .back-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="policy-container">
        <h1>Refund Policy</h1>
        <p>Last updated: <?php echo date('F d, Y'); ?></p>

        <p>Thank you for choosing Aalaya. We appreciate the trust you place in us for your property management and referral needs.</p>

        <h2>1. Returns and Refunds</h2>
        <p>Due to the nature of our services (digital platform for property management), we generally do not offer refunds once a service has been actively used or a subscription period has commenced.</p>

        <h2>2. Cancellation</h2>
        <p>You may cancel your subscription at any time. Your cancellation will take effect at the end of the current paid term. There are no refunds for partial months of service.</p>

        <h2>3. Exceptional Circumstances</h2>
        <p>In exceptional circumstances, such as technical errors where you were charged multiple times for the same service, or if the service was not delivered as described due to a platform fault, we may issue a refund.</p>
        <p>To request a refund under these circumstances, please contact our support team within 7 days of the transaction.</p>

        <h2>4. Business Details</h2>
        <p><?php echo businessLegalLine(); ?> Legal name: <strong><?php echo htmlspecialchars(BUSINESS_LEGAL_NAME); ?></strong>.</p>

        <h2>5. Contact Us</h2>
        <p>If you have any questions about our Refund Policy, please contact us:</p>
        <ul>
            <li>By email: aalayaofficial@gmail.com</li>
            <li>By phone: +91.9902766999</li>
        </ul>

        <a href="user/index.php" class="back-link">&larr; Back to Login</a>
    </div>
</body>
</html>
