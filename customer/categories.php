<?php
session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
require_once "../config/database.php";

/* Check login */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if (($_SESSION["role"] ?? '') !== "customer") {
    header("Location: ../login.php");
    exit;
}

$customer_id = (int)$_SESSION["user_id"];
$customer_name = $_SESSION["name"] ?? "Customer";

/* =========================================================
   FETCH ALL ACTIVE CATEGORIES WITH SERVICE COUNT
========================================================= */
$sql = "
    SELECT 
        c.id, 
        c.name, 
        c.description, 
        c.image,
        COUNT(s.id) AS service_count,
        MIN(COALESCE(s.min_price, s.price)) AS min_cat_price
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

    <title>Categories | Customer Portal | CaptureHub</title>

    <meta
        name="description"
        content="Explore creative categories and verified creative talent on CaptureHub."
    >

    <!-- Lenis Smooth Scroll CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="../assets/theme.css?v=2.4.0">
    <script src="../assets/theme.js"></script>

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

        /* NAVBAR (CUSTOMER DASHBOARD STYLE) */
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

        .logo-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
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

        .customer-badge {
            background: #111111;
            color: #ffffff;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            padding: 3px 8px;
            border-radius: 4px;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 22px;
        }

        .nav-links a {
            font-size: 13px;
            font-weight: 600;
            color: #555555;
            transition: 0.2s ease;
        }

        .nav-links a:hover,
        .nav-links a.active {
            color: #111111;
            font-weight: 700;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .view-site-btn {
            font-size: 13px;
            font-weight: 600;
            color: #555555;
            padding: 8px 14px;
            border: 1px solid #dddddd;
            border-radius: 6px;
            transition: 0.2s ease;
        }

        .view-site-btn:hover {
            color: #111111;
            border-color: #111111;
        }

        .logout-btn {
            font-size: 13px;
            font-weight: 700;
            background: #111111;
            color: #ffffff;
            padding: 8px 16px;
            border-radius: 6px;
            border: 1px solid #111111;
            transition: 0.2s ease;
        }

        .logout-btn:hover {
            background: #333333;
        }

        .mobile-toggle {
            display: none;
            background: none;
            border: 1px solid #eeeeee;
            border-radius: 6px;
            width: 38px;
            height: 38px;
            cursor: pointer;
            padding: 8px;
            align-items: center;
            justify-content: center;
        }

        .mobile-drawer {
            display: none;
            position: fixed;
            top: 82px;
            left: 0;
            width: 100%;
            background: #ffffff;
            border-bottom: 1px solid #eeeeee;
            padding: 20px 24px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.06);
            z-index: 999;
            flex-direction: column;
            gap: 12px;
        }

        .mobile-drawer.active {
            display: flex;
        }

        .mobile-drawer a.drawer-link {
            font-size: 15px;
            font-weight: 600;
            color: #222222;
            padding: 8px 0;
            border-bottom: 1px solid #f4f4f4;
        }

        /* PAGE HEADER */
        .page-header {
            padding: 50px 0 35px;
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
            font-size: clamp(28px, 3.5vw, 42px);
            font-weight: 800;
            letter-spacing: -1.2px;
            color: #111111;
            margin-bottom: 10px;
        }

        .page-header p {
            font-size: 15px;
            color: #666666;
            max-width: 620px;
            line-height: 1.6;
        }

        /* CATEGORIES SECTION (SAME CODE AS HOME CATEGORIES) */
        .categories-section {
            padding: 55px 0 85px;
            background: #fafafa;
            flex: 1;
        }

        .category-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 28px;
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
            padding: 24px 22px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .category-content h3 {
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -0.4px;
            margin-bottom: 8px;
            text-transform: capitalize;
            color: #111111;
        }

        .category-content p {
            color: #666666;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 22px;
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

        /* FOOTER (ONE LINE DASHBOARD STYLE - NO FOOTER DETAILS) */
        footer {
            margin-top: auto;
            background: #ffffff;
            border-top: 1px solid #eeeeee;
            padding: 22px 0;
            text-align: center;
            font-size: 12px;
            color: #888888;
        }

        /* RESPONSIVE */
        @media (max-width: 992px) {
            .category-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .nav-links, .view-site-btn {
                display: none;
            }

            .mobile-toggle {
                display: inline-flex;
            }

            .category-grid {
                grid-template-columns: 1fr;
            }

            .page-header {
                padding: 40px 0 25px;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'categories'; require_once __DIR__ . '/../includes/header_customer.php'; ?>

<!-- PAGE HEADER -->
<section class="page-header">
    <div class="container">
        <h1>Creative Categories</h1>
        <p>Choose a category below to explore and book verified photography, videography and editing services.</p>
    </div>
</section>

<!-- CATEGORIES SECTION (SAME CODE AS HOME CATEGORIES) -->
<section class="categories-section">
    <div class="container">
        <div class="category-grid">
            <?php if ($categories_result && mysqli_num_rows($categories_result) > 0): ?>
                <?php while ($category = mysqli_fetch_assoc($categories_result)): ?>
                    <?php
                    $catImg = trim($category['image'] ?? '');
                    $catImgPath = "../uploads/categories/" . $catImg;
                    $hasAdminPhoto = (!empty($catImg) && file_exists(dirname(__DIR__) . "/uploads/categories/" . $catImg));
                    $serviceCount = (int)($category['service_count'] ?? 0);
                    ?>

                    <div class="category-card">
                        <a href="browse_services.php?category=<?php echo (int)$category['id']; ?>">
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
                                href="browse_services.php?category=<?php echo (int)$category['id']; ?>" 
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<!-- LENIS & SMOOTH SCROLL SCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        try {
            if (typeof Lenis !== 'undefined') {
                const lenis = new Lenis({
                    duration: 1.1,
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
        } catch(e) {
            console.log('Lenis initialization error:', e);
        }
    });
</script>

</body>
</html>