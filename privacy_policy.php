<?php require_once __DIR__ . '/includes/business.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Privacy Policy | Aalaya</title>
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
        <h1>Privacy Policy</h1>
        <p>Last updated: <?php echo date('F d, Y'); ?></p>

        <p>At Aalaya, accessible from the website, one of our main priorities is the privacy of our visitors. This Privacy Policy document contains types of information that is collected and recorded by Aalaya and how we use it.</p>

        <h2>1. Information We Collect</h2>
        <p>The personal information that you are asked to provide, and the reasons why you are asked to provide it, will be made clear to you at the point we ask you to provide your personal information.</p>
        <p>If you contact us directly, we may receive additional information about you such as your name, email address, phone number, the contents of the message and/or attachments you may send us, and any other information you may choose to provide.</p>

        <h2>2. How We Use Your Information</h2>
        <p>We use the information we collect in various ways, including to:</p>
        <ul>
            <li>Provide, operate, and maintain our website</li>
            <li>Improve, personalize, and expand our website</li>
            <li>Understand and analyze how you use our website</li>
            <li>Develop new products, services, features, and functionality</li>
            <li>Communicate with you, either directly or through one of our partners, including for customer service, to provide you with updates and other information relating to the website, and for marketing and promotional purposes</li>
            <li>Send you emails</li>
            <li>Find and prevent fraud</li>
        </ul>

        <h2>3. Log Files</h2>
        <p>Aalaya follows a standard procedure of using log files. These files log visitors when they visit websites. All hosting companies do this and a part of hosting services' analytics.</p>

        <h2>4. Data Security</h2>
        <p>We take reasonable measures to protect your personal information from unauthorized access, use, or disclosure. However, please be aware that no method of transmission over the internet, or method of electronic storage is 100% secure.</p>

        <h2>5. Business Details</h2>
        <p><?php echo businessLegalLine(); ?> Legal name: <strong><?php echo htmlspecialchars(BUSINESS_LEGAL_NAME); ?></strong>.</p>

        <h2>6. Contact Us</h2>
        <p>If you have any questions or suggestions about our Privacy Policy, do not hesitate to contact us at <a href="mailto:aalayaofficial@gmail.com">aalayaofficial@gmail.com</a> or +91.9902766999.</p>

        <a href="user/index.php" class="back-link">&larr; Back to Login</a>
    </div>
</body>
</html>
