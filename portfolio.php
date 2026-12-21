<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Punith Kumar | Portfolio</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <!-- Favicon -->
    <link rel="icon" href="favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/icons/favicon-32x32.png">
    <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
    <!-- Shared founder profile component styles (also used by the dashboard tab) -->
    <link rel="stylesheet" href="assets/css/founder.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/founder.css'); ?>">
    <style>
        :root {
            --brand-primary: #D94589;
            --brand-secondary: #BD2D6B;
            --accent: #F969AA;
            --bg-main: #0a0a0b;
            --bg-soft: #141417;
            --text-dark: #f8fafc;
            --text-muted: #94a3b8;
            --radius-xl: 24px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: "Plus Jakarta Sans", sans-serif;
            background-color: var(--bg-main);
            color: var(--text-dark);
            line-height: 1.6;
            overflow-x: hidden;
            min-height: 100vh;
        }

        /* Header */
        .portfolio-header {
            position: sticky;
            top: 0;
            z-index: 100;
            background: #0a0a0b;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.4);
        }

        .nav-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 16px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .brand-logo {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--text-dark);
        }

        .brand-logo img {
            height: 50px;
            width: auto;
            object-fit: contain;
        }

        .brand-logo h1 {
            font-size: 1.25rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        /* Main Content */
        .portfolio-main {
            max-width: 1200px;
            margin: 0 auto;
            padding: 40px 24px 80px;
        }

        /* Footer */
        .portfolio-footer {
            text-align: center;
            padding: 32px 24px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            color: var(--text-muted);
            font-size: 0.8rem;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .portfolio-main {
                padding: 24px 16px 60px;
            }

            .nav-container {
                padding: 12px 16px;
            }
        
        }
    
    
    </style>
</head>
<body>

    <!-- Header -->
    <header class="portfolio-header">
        <div class="nav-container">
            <a href="#" class="brand-logo">
                <img src="assets/images/logo.png" alt="Aalaya">
            </a>
            <span class="badge rounded-pill px-3 py-2" style="background: rgba(217,69,137,0.15); color: var(--accent); font-weight: 700; font-size: 0.75rem;">
                <i class="bi bi-patch-check-fill me-1"></i> PORTFOLIO
            </span>
        </div>
    </header>

    <!-- Main Content -->
    <main class="portfolio-main">
<?php
    $founder_base = '';
    require __DIR__ . '/includes/founder_profile.php';
?>
    </main>

    <!-- Footer -->
    <footer class="portfolio-footer">
        <p>&copy; <?php echo date('Y'); ?> Punith Kumar. All rights reserved.</p>
        <p style="margin-top: 8px; color: rgba(255,255,255,0.3); font-size: 0.7rem;">Powered by Aalaya</p>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Founder profile behaviour, shared with the dashboard tab -->
    <script src="assets/js/founder.js?v=<?php echo @filemtime(__DIR__ . '/assets/js/founder.js'); ?>"></script>
</body>
</html>
