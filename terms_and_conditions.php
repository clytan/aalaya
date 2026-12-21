<?php require_once __DIR__ . '/includes/business.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms and Conditions | Aalaya</title>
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
        <h1>Terms and Conditions</h1>
        <p>Last updated: <?php echo date('F d, Y'); ?></p>

        <p>Welcome to Aalaya!</p>

        <h2>1. Introduction</h2>
        <p>These terms and conditions outline the rules and regulations for the use of Aalaya's Website and Services.</p>

        <h2>2. Intellectual Property Rights</h2>
        <p>Other than the content you own, under these Terms, Aalaya and/or its licensors own all the intellectual property rights and materials contained in this Website.</p>

        <h2>3. Restrictions</h2>
        <p>You are specifically restricted from all of the following:</p>
        <ul>
            <li>Publishing any Website material in any other media;</li>
            <li>Selling, sublicensing and/or otherwise commercializing any Website material;</li>
            <li>Publicly performing and/or showing any Website material;</li>
            <li>Using this Website in any way that is or may be damaging to this Website;</li>
            <li>Using this Website in any way that impacts user access to this Website;</li>
        </ul>

        <h2>4. Your Content</h2>
        <p>In these Website Standard Terms and Conditions, "Your Content" shall mean any audio, video text, images or other material you choose to display on this Website. By displaying Your Content, you grant Aalaya a non-exclusive, worldwide irrevocable, sub licensable license to use, reproduce, adapt, publish, translate and distribute it in any and all media.</p>

        <h2>5. No warranties</h2>
        <p>This Website is provided "as is," with all faults, and Aalaya express no representations or warranties, of any kind related to this Website or the materials contained on this Website.</p>

        <h2>6. Limitation of liability</h2>
        <p>In no event shall Aalaya, nor any of its officers, directors and employees, be held liable for anything arising out of or in any way connected with your use of this Website whether such liability is under contract.  Aalaya, including its officers, directors and employees shall not be held liable for any indirect, consequential or special liability arising out of or in any way related to your use of this Website.</p>

        <h2>7. Business Details</h2>
        <p><?php echo businessLegalLine(); ?> Legal name: <strong><?php echo htmlspecialchars(BUSINESS_LEGAL_NAME); ?></strong>.</p>

        <h2>8. Contact Us</h2>
        <p>If you have any questions about these Terms, please contact us at <a href="mailto:aalayaofficial@gmail.com">aalayaofficial@gmail.com</a> or +91.9902766999.</p>

        <a href="user/index.php" class="back-link">&larr; Back to Login</a>
    </div>
</body>
</html>
