<?php
session_start();

require_once "config/database.php";

/* =========================================================
   LOGIN STATE
========================================================= */
$isLoggedIn = isset($_SESSION['user_id']);
$role = $_SESSION['role'] ?? '';
$userName = $_SESSION['name'] ?? '';

/* =========================================================
   FETCH ALL ACTIVE CATEGORIES WITH SERVICE COUNT
========================================================= */
$sql = "
    SELECT 
        c.id, 
        c.name, 
        c.description, 
        c.image,
        COUNT(s.id) AS service_count
    FROM categories c
    LEFT JOIN services s 
        ON c.id = s.category_id 
        AND s.status = 'active'
    WHERE c.status = 'active'
    GROUP BY c.id
    ORDER BY (CASE WHEN c.image IS NOT NULL AND c.image != '' THEN 0 ELSE 1 END), service_count DESC, c.id DESC
";

$categories_result = mysqli_query($conn, $sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Creative Categories | CaptureHub</title>

    <meta
        name="description"
        content="Browse all creative photography, videography, and editing service categories on CaptureHub."
    >

    <!-- Lenis Smooth Scroll CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="assets/theme.css?v=2.5.1">
    <script src="assets/theme.js"></script>

    <!-- Google Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap">

    <style>
        .material-symbols-outlined {
            font-family: 'Material Symbols Outlined' !important;
            font-weight: normal !important;
            font-style: normal !important;
            line-height: 1 !important;
            letter-spacing: normal !important;
            text-transform: none !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            vertical-align: middle;
            white-space: nowrap !important;
            word-wrap: normal !important;
            direction: ltr !important;
            -webkit-font-feature-settings: 'liga' !important;
            font-feature-settings: 'liga' !important;
            -webkit-font-smoothing: antialiased !important;
            text-rendering: optimizeLegibility !important;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        html {
            scroll-behavior: smooth;
        }

        html.lenis, html.lenis body {
            height: auto;
        }

        .lenis.lenis-smooth {
            scroll-behavior: auto !important;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #ffffff;
            color: #111111;
            line-height: 1.5;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        img {
            display: block;
            max-width: 100%;
        }

        .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 30px;
        }

        /* NAVBAR */
        .navbar {
            width: 100%;
            height: 82px;
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border-bottom: 1px solid #eeeeee;
            position: sticky;
            top: 0;
            z-index: 1000;
            display: flex;
            align-items: center;
        }

        .navbar-inner {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .logo {
            display: inline-flex;
            align-items: center;
            text-decoration: none;
        }

        .logo-img {
            height: 38px;
            width: auto;
            display: block;
            object-fit: contain;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 28px;
            list-style: none;
        }

        .nav-links a {
            color: #444444;
            font-size: 14px;
            font-weight: 600;
            transition: 0.2s ease;
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: #000000;
            font-weight: 700;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .login-btn,
        .signup-btn {
            padding: 10px 17px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            transition: 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .login-btn,
        .signup-btn {
            border: 1px solid #222222;
            background: #ffffff;
            color: #111111;
            text-decoration: none;
            cursor: pointer;
        }

        .login-btn:hover,
        .signup-btn:hover {
            background: #111111;
            color: #ffffff !important;
            border-color: #111111;
        }

        /* MOBILE TOGGLE */
        .mobile-toggle {
            display: none;
            background: none;
            border: 1px solid #eeeeee;
            border-radius: 6px;
            width: 40px;
            height: 40px;
            cursor: pointer;
            padding: 8px;
            align-items: center;
            justify-content: center;
            color: #111111;
        }

        .mobile-toggle svg {
            width: 22px;
            height: 22px;
        }

        .mobile-drawer {
            display: none;
            position: fixed;
            top: 82px;
            left: 0;
            width: 100%;
            background: #ffffff;
            border-bottom: 1px solid #eeeeee;
            padding: 24px 30px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.06);
            z-index: 999;
            flex-direction: column;
            gap: 16px;
        }

        .mobile-drawer.active {
            display: flex;
        }

        .mobile-drawer a.drawer-link {
            font-size: 16px;
            font-weight: 600;
            color: #222222;
            padding: 8px 0;
            border-bottom: 1px solid #f4f4f4;
        }

        .mobile-drawer-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 8px;
        }

        /* PAGE HEADER */
        .page-header {
            padding: 65px 0 45px;
            background: #ffffff;
            border-bottom: 1px solid #eeeeee;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #888888;
            margin-bottom: 14px;
        }

        .breadcrumb a {
            color: #888888;
            transition: 0.2s ease;
        }

        .breadcrumb a:hover {
            color: #111111;
        }

        .page-header small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: #777777;
            display: block;
            margin-bottom: 8px;
        }

        .page-header h1 {
            font-size: clamp(32px, 4vw, 48px);
            font-weight: 800;
            letter-spacing: -1.5px;
            color: #111111;
            margin-bottom: 12px;
        }

        .page-header p {
            font-size: 16px;
            color: #666666;
            max-width: 620px;
            line-height: 1.7;
        }

        /* CATEGORIES GRID */
        .categories-section {
            padding: 60px 0 90px;
            background: #fafafa;
            flex: 1;
        }

        .category-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 30px;
        }

        .category-card {
            background: #ffffff;
            border: 1px solid #eeeeee;
            border-radius: 8px;
            overflow: hidden;
            transition: 0.2s ease;
            display: flex;
            flex-direction: column;
        }

        .category-card:hover {
            transform: translateY(-4px);
            border-color: #222222;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.05);
        }

        .category-image {
            width: 100%;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            background: #f4f4f4;
            border-bottom: 1px solid #eeeeee;
            position: relative;
        }

        .category-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: 0.3s ease;
        }

        .category-card:hover .category-image img {
            transform: scale(1.04);
        }

        .category-badge {
            position: absolute;
            top: 14px;
            left: 14px;
            background: rgba(17, 17, 17, 0.85);
            color: #ffffff;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 4px;
        }

        .service-count-pill {
            position: absolute;
            bottom: 14px;
            right: 14px;
            background: rgba(255, 255, 255, 0.92);
            color: #111111;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
            border: 1px solid #dddddd;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .category-placeholder {
            width: 100%;
            aspect-ratio: 1 / 1;
            background: #f7f7f7;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            color: #888888;
            position: relative;
        }

        .category-placeholder svg {
            width: 40px;
            height: 40px;
            stroke: #aaaaaa;
        }

        .category-placeholder span {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: capitalize;
            color: #666666;
        }

        .category-content {
            padding: 26px 24px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .category-content h3 {
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 8px;
            text-transform: capitalize;
            color: #111111;
        }

        .category-content p {
            color: #666666;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 24px;
            flex: 1;
        }

        .explore-btn {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 18px;
            border: 1px solid #222222;
            border-radius: 6px;
            background: #ffffff;
            color: #111111;
            font-size: 13px;
            font-weight: 700;
            transition: 0.2s ease;
        }

        .explore-btn:hover {
            background: #111111;
            color: #ffffff;
        }

        .empty-state {
            grid-column: 1 / -1;
            background: #ffffff;
            border: 1px solid #eeeeee;
            border-radius: 8px;
            padding: 60px 30px;
            text-align: center;
            color: #777777;
            font-size: 16px;
        }

        /* PUBLIC FOOTER */
        footer {
            background: #ffffff;
            border-top: 1px solid #eeeeee;
            padding: 70px 0 40px;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 40px;
            margin-bottom: 60px;
        }

        .footer-brand p {
            margin-top: 16px;
            font-size: 14px;
            color: #666666;
            max-width: 320px;
            line-height: 1.6;
        }

        .footer-column h4 {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #111111;
            margin-bottom: 18px;
        }

        .footer-column a {
            display: block;
            font-size: 14px;
            color: #666666;
            margin-bottom: 12px;
            transition: 0.2s ease;
        }

        .footer-column a:hover {
            color: #000000;
        }

        .footer-bottom {
            padding-top: 30px;
            border-top: 1px solid #eeeeee;
            text-align: center;
            font-size: 13px;
            color: #888888;
        }

        /* RESPONSIVE */
        @media (max-width: 992px) {
            .category-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .footer-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 768px) {
            .nav-links, .nav-actions .login-btn, .nav-actions .signup-btn {
                display: none !important;
            }

            .mobile-drawer-actions .login-btn,
            .mobile-drawer-actions .signup-btn {
                display: flex !important;
                justify-content: center;
                align-items: center;
                width: 100%;
            }

            .mobile-toggle {
                display: inline-flex;
            }

            .category-grid {
                grid-template-columns: 1fr;
            }

            .page-header {
                padding: 45px 0 30px;
            }
        }

        @media (max-width: 480px) {
            .footer-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<header class="navbar">
    <div class="container navbar-inner">

        <!-- LENS LOGO -->
        <a href="index.php" class="logo" aria-label="CaptureHub Home">
            <img src="logo.jpg" alt="CaptureHub" class="logo-img">
        </a>

        <!-- NAV LINKS -->
        <nav class="nav-links">
            <a href="index.php">Home</a>
            <a href="categories.php" class="active">Categories</a>
            <a href="professionals.php">Professionals</a>
            <a href="index.php#how-it-works">How It Works</a>
            <a href="index.php#contact">Contact</a>
        </nav>

        <!-- ACTIONS -->
        <div class="nav-actions">
            <?php if ($isLoggedIn): ?>
                <?php if ($role === 'customer'): ?>
                    <a href="customer/dashboard.php" class="login-btn">Dashboard</a>
                <?php elseif ($role === 'provider'): ?>
                    <a href="provider/dashboard.php" class="login-btn">Dashboard</a>
                <?php elseif ($role === 'admin'): ?>
                    <a href="admin/dashboard.php" class="login-btn">Dashboard</a>
                <?php endif; ?>
                <a href="logout.php" class="signup-btn">Logout</a>
            <?php else: ?>
                <a href="login.php" class="login-btn">Login</a>
                <a href="register.php" class="signup-btn">Sign Up</a>
            <?php endif; ?>

            <!-- MOBILE TOGGLE -->
            <button class="mobile-toggle" id="mobileToggle" aria-label="Toggle Navigation">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>
        </div>

    </div>

    <!-- MOBILE MENU DRAWER -->
    <div class="mobile-drawer" id="mobileDrawer">
        <a href="index.php" class="drawer-link">Home</a>
        <a href="categories.php" class="drawer-link">Categories</a>
        <a href="professionals.php" class="drawer-link">Professionals</a>
        <a href="index.php#how-it-works" class="drawer-link">How It Works</a>
        <a href="index.php#contact" class="drawer-link">Contact</a>

        <div class="mobile-drawer-actions">
            <?php if ($isLoggedIn): ?>
                <?php if ($role === 'customer'): ?>
                    <a href="customer/dashboard.php" class="login-btn" style="text-align:center;">Dashboard</a>
                <?php elseif ($role === 'provider'): ?>
                    <a href="provider/dashboard.php" class="login-btn" style="text-align:center;">Dashboard</a>
                <?php elseif ($role === 'admin'): ?>
                    <a href="admin/dashboard.php" class="login-btn" style="text-align:center;">Admin Panel</a>
                <?php endif; ?>
                <a href="logout.php" class="signup-btn" style="text-align:center;">Logout</a>
            <?php else: ?>
                <a href="login.php" class="login-btn" style="text-align:center;">Login</a>
                <a href="register.php" class="signup-btn" style="text-align:center;">Sign Up</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<!-- PAGE HEADER -->
<section class="page-header">
    <div class="container">
        <h1>Creative Categories</h1>
        <p>Choose a category below to explore and book verified photography, videography and editing services.</p>
    </div>
</section>

<!-- CATEGORIES SECTION -->
<section class="categories-section">
    <div class="container">
        <div class="category-grid">
            <?php if ($categories_result && mysqli_num_rows($categories_result) > 0): ?>
                <?php while ($category = mysqli_fetch_assoc($categories_result)): ?>
                    <?php
                    $catImg = trim($category['image'] ?? '');
                    $catImgPath = "uploads/categories/" . $catImg;
                    $hasAdminPhoto = (!empty($catImg) && file_exists(__DIR__ . "/uploads/categories/" . $catImg));
                    $serviceCount = (int)($category['service_count'] ?? 0);
                    $targetUrl = "customer/browse_services.php?category=" . (int)$category['id'];
                    ?>

                    <div class="category-card">
                        <a href="<?php echo htmlspecialchars($targetUrl); ?>">
                            <?php if ($hasAdminPhoto): ?>
                                <div class="category-image">
                                    <img 
                                        src="<?php echo htmlspecialchars($catImgPath); ?>" 
                                        alt="<?php echo htmlspecialchars($category['name']); ?>" 
                                        loading="lazy"
                                    >
                                    <span class="category-badge">Category</span>
                                    <span class="service-count-pill">
                                        <?php echo $serviceCount; ?> <?php echo $serviceCount === 1 ? 'Service' : 'Services'; ?>
                                    </span>
                                </div>
                            <?php else: ?>
                                <div class="category-placeholder">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                        <circle cx="8.5" cy="8.5" r="1.5"></circle>
                                        <polyline points="21 15 16 10 5 21"></polyline>
                                    </svg>
                                    <span><?php echo htmlspecialchars($category['name']); ?></span>
                                    <span class="category-badge">Category</span>
                                    <span class="service-count-pill">
                                        <?php echo $serviceCount; ?> <?php echo $serviceCount === 1 ? 'Service' : 'Services'; ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </a>

                        <div class="category-content">
                            <h3><?php echo htmlspecialchars($category['name']); ?></h3>
                            <p>
                                <?php
                                $desc = trim($category['description'] ?? '');
                                echo htmlspecialchars(
                                    $desc !== '' 
                                        ? $desc 
                                        : 'Discover verified creative professionals and services in this category.'
                                );
                                ?>
                            </p>

                            <!-- BUTTON TO ENTER CATEGORY & VIEW SERVICES -->
                            <a 
                                href="<?php echo htmlspecialchars($targetUrl); ?>" 
                                class="explore-btn"
                            >
                                <span>View <?php echo htmlspecialchars($category['name']); ?> Services</span>
                                <span>→</span>
                            </a>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="empty-state">
                    No categories have been added yet. Please check back later.
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<!-- LENIS & MOBILE MENU SCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof Lenis !== 'undefined') {
            const lenis = new Lenis({
                duration: 1.2,
                easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
                smoothWheel: true,
                smoothTouch: false
            });

            function raf(time) {
                lenis.raf(time);
                requestAnimationFrame(raf);
            }
            requestAnimationFrame(raf);
        }

        const toggleBtn = document.getElementById('mobileToggle');
        const drawer = document.getElementById('mobileDrawer');

        if (toggleBtn && drawer) {
            toggleBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                drawer.classList.toggle('active');
            });

            drawer.querySelectorAll('a').forEach(function(link) {
                link.addEventListener('click', function() {
                    drawer.classList.remove('active');
                });
            });

            document.addEventListener('click', function(e) {
                if (!drawer.contains(e.target) && !toggleBtn.contains(e.target)) {
                    drawer.classList.remove('active');
                }
            });
        }
    });
</script>

</body>
</html>
