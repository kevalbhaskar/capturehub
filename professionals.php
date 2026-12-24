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
   FETCH ALL ACTIVE CREATIVE PROFESSIONALS WITH METRICS
========================================================= */
$p_query = "
    SELECT 
        u.id AS user_id,
        u.name,
        u.email,
        p.id AS profile_id,
        p.profession,
        p.bio,
        p.profile_image,
        p.location,
        p.experience,
        p.whatsapp_number,
        (SELECT COUNT(*) FROM services WHERE provider_id = p.id AND status = 'active') AS service_count,
        (SELECT MIN(price) FROM services WHERE provider_id = p.id AND status = 'active') AS min_price,
        (SELECT AVG(rating) FROM reviews WHERE provider_id = p.id) AS avg_rating,
        (SELECT COUNT(*) FROM reviews WHERE provider_id = p.id) AS review_count
    FROM users u
    INNER JOIN provider_profiles p ON u.id = p.user_id
    WHERE u.role = 'provider' AND u.status = 'active'
    ORDER BY (CASE WHEN p.profile_image IS NOT NULL AND p.profile_image != '' THEN 0 ELSE 1 END), service_count DESC, p.id DESC
";

$providers_res = mysqli_query($conn, $p_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Creative Professionals | CaptureHub</title>
    <meta name="description" content="Discover verified photographers, videographers, and editors on CaptureHub. Explore their portfolios and services.">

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

        /* =========================================================
           NAVBAR (IDENTICAL TO INDEX.PHP & CATEGORIES.PHP)
        ========================================================= */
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

        /* =========================================================
           PAGE HEADER (SAME AS CATEGORIES.PHP)
        ========================================================= */
        .page-header {
            padding: 65px 0 45px;
            background: #ffffff;
            border-bottom: 1px solid #eeeeee;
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

        /* =========================================================
           PROFESSIONALS SECTION & GRID (IDENTICAL TO CATEGORY GRID)
        ========================================================= */
        .professionals-section {
            padding: 60px 0 90px;
            background: #fafafa;
            flex: 1;
        }

        .professionals-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 30px;
        }

        .professional-card {
            background: #ffffff;
            border: 1px solid #eeeeee;
            border-radius: 8px;
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
            display: flex;
            flex-direction: column;
            cursor: pointer;
        }

        .professional-card:hover {
            transform: translateY(-4px);
            border-color: #222222;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.05);
        }

        .professional-image {
            width: 100%;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            background: #f4f4f4;
            border-bottom: 1px solid #eeeeee;
            position: relative;
        }

        .professional-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }

        .professional-card:hover .professional-image img {
            transform: scale(1.04);
        }

        .pro-badge {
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
            backdrop-filter: blur(4px);
        }

        .pro-service-pill {
            position: absolute;
            bottom: 14px;
            right: 14px;
            background: rgba(255, 255, 255, 0.94);
            color: #111111;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
            border: 1px solid #dddddd;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .professional-placeholder {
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

        .professional-placeholder svg {
            width: 44px;
            height: 44px;
            stroke: #aaaaaa;
        }

        .professional-placeholder span {
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: capitalize;
            color: #666666;
        }

        .professional-content {
            padding: 26px 24px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .professional-content h3 {
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 4px;
            text-transform: capitalize;
            color: #111111;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .pro-sub-meta {
            font-size: 11.5px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #2563eb;
            margin-bottom: 8px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .pro-location-row {
            font-size: 13px;
            color: #777777;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .pro-bio-snippet {
            color: #666666;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 20px;
            flex: 1;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            height: 44px;
        }

        .pro-extra-info {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 8px 0;
            margin-bottom: 16px;
            border-top: 1px solid #f1f5f9;
            font-size: 12px;
            color: #555555;
        }

        .pro-price-tag {
            font-weight: 800;
            color: #059669;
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
            cursor: pointer;
            width: 100%;
            text-align: left;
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

        /* =========================================================
           POP-UP MODAL
        ========================================================= */
        .pro-modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(15, 23, 42, 0.65);
            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
            z-index: 99999;
            align-items: center;
            justify-content: center;
            padding: 20px;
            box-sizing: border-box;
        }

        .pro-modal-overlay.active {
            display: flex;
        }

        .pro-modal-frame {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            width: 100%;
            max-width: 620px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.25);
            position: relative;
            overflow: hidden;
        }

        .pro-modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: #ffffff;
            flex-shrink: 0;
        }

        .pro-modal-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .pro-modal-header h2 {
            font-size: 20px;
            font-weight: 800;
            color: #111111;
            margin: 0;
        }

        .modal-verified-badge {
            background: #eff6ff;
            color: #2563eb;
            border: 1px solid #bfdbfe;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            padding: 3px 8px;
            border-radius: 4px;
        }

        .pro-modal-close-btn {
            background: transparent;
            border: none;
            font-size: 26px;
            color: #888888;
            cursor: pointer;
            line-height: 1;
            padding: 4px;
            transition: color 0.2s;
        }

        .pro-modal-close-btn:hover {
            color: #111111;
        }

        .pro-modal-body {
            padding: 24px;
            overflow-y: auto;
            flex: 1;
            overscroll-behavior: contain;
        }

        /* Profile Card Head in Modal */
        .modal-pro-profile-row {
            display: flex;
            align-items: flex-start;
            gap: 18px;
            margin-bottom: 22px;
        }

        .modal-pro-avatar {
            width: 90px;
            height: 90px;
            min-width: 90px;
            border-radius: 10px;
            overflow: hidden;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
        }

        .modal-pro-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .modal-pro-avatar-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            background: #f1f5f9;
            color: #64748b;
        }

        .modal-pro-details {
            flex: 1;
            min-width: 0;
        }

        .modal-pro-name {
            font-size: 20px;
            font-weight: 800;
            color: #111111;
            margin-bottom: 4px;
        }

        .modal-pro-profession {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: #2563eb;
            margin-bottom: 8px;
        }

        .modal-meta-pills {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 12.5px;
            color: #555555;
        }

        .modal-meta-pill {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 4px 10px;
            border-radius: 6px;
            font-weight: 600;
        }

        /* Info Grid in Modal */
        .modal-stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }

        .modal-stat-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 14px;
        }

        .modal-stat-box small {
            display: block;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #888888;
            margin-bottom: 4px;
        }

        .modal-stat-box strong {
            font-size: 16px;
            font-weight: 800;
            color: #111111;
        }

        /* Bio Section in Modal */
        .modal-bio-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 16px;
            font-size: 14px;
            line-height: 1.6;
            color: #333333;
            margin-bottom: 22px;
            white-space: pre-line;
        }

        .modal-sec-title {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #888888;
            margin-bottom: 8px;
            display: block;
        }

        /* Modal Footer / Actions */
        .pro-modal-footer {
            padding: 16px 24px;
            border-top: 1px solid #eeeeee;
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-shrink: 0;
            flex-wrap: wrap;
        }

        .btn-modal-whatsapp {
            padding: 10px 18px;
            background: #25d366;
            color: #ffffff;
            border: 1px solid #25d366;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: opacity 0.2s;
        }

        .btn-modal-whatsapp:hover {
            opacity: 0.9;
        }

        .btn-modal-hire {
            padding: 10px 20px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: opacity 0.2s;
        }

        .btn-modal-hire:hover {
            opacity: 0.9;
        }

        .btn-modal-dismiss {
            padding: 10px 16px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            background: #ffffff;
            color: #4b5563;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-modal-dismiss:hover {
            border-color: #111111;
            color: #111111;
        }

        /* =========================================================
           RESPONSIVE (MATCHING CATEGORIES.PHP)
        ========================================================= */
        @media (max-width: 992px) {
            .professionals-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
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

            .professionals-grid {
                grid-template-columns: 1fr;
            }

            .page-header {
                padding: 45px 0 30px;
            }

            .container {
                padding: 0 20px;
            }

            .modal-pro-profile-row {
                flex-direction: column;
                align-items: center;
                text-align: center;
            }

            .modal-stats-grid {
                grid-template-columns: 1fr;
            }

            .pro-modal-footer {
                flex-direction: column;
                align-items: stretch;
            }
        }
    </style>
</head>
<body>

<!-- NAVBAR (HOMEPAGE / CATEGORIES IDENTICAL NAVBAR) -->
<header class="navbar">
    <div class="container navbar-inner">

        <!-- LENS LOGO -->
        <a href="index.php" class="logo" aria-label="CaptureHub Home">
            <img src="logo.jpg" alt="CaptureHub" class="logo-img">
        </a>

        <!-- NAV LINKS -->
        <nav class="nav-links">
            <a href="index.php">Home</a>
            <a href="categories.php">Categories</a>
            <a href="professionals.php" class="active">Professionals</a>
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
        <h1>Creative Professionals</h1>
        <p>Discover verified photographers, videographers, and editors. Explore their portfolios and services.</p>
    </div>
</section>

<!-- PROFESSIONALS SECTION -->
<section class="professionals-section">
    <div class="container">
        <div class="professionals-grid">
            <?php if ($providers_res && mysqli_num_rows($providers_res) > 0): ?>
                <?php while ($p = mysqli_fetch_assoc($providers_res)): ?>
                    <?php
                    $pImg = trim($p['profile_image'] ?? '');
                    $pImgPath = "uploads/profiles/" . $pImg;
                    $hasPhoto = (!empty($pImg) && file_exists(__DIR__ . "/uploads/profiles/" . $pImg));
                    $serviceCount = (int)$p['service_count'];
                    $minPrice = !empty($p['min_price']) ? number_format((float)$p['min_price'], 0) : null;
                    $experienceYears = !empty($p['experience']) ? (int)$p['experience'] : 0;
                    $ratingVal = !empty($p['avg_rating']) ? number_format((float)$p['avg_rating'], 1) : null;
                    $reviewCount = (int)($p['review_count'] ?? 0);

                    // Prepare modal payload
                    $modalData = [
                        'profile_id' => (int)$p['profile_id'],
                        'name' => $p['name'],
                        'profession' => !empty($p['profession']) ? $p['profession'] : 'Creative Professional',
                        'location' => !empty($p['location']) ? $p['location'] : 'India',
                        'experience' => $experienceYears > 0 ? "{$experienceYears}+ Years Experience" : 'Experienced Professional',
                        'bio' => !empty($p['bio']) ? $p['bio'] : 'Dedicated creative professional specialized in capturing and crafting premium visuals.',
                        'service_count' => $serviceCount,
                        'min_price' => $minPrice,
                        'avg_rating' => $ratingVal,
                        'review_count' => $reviewCount,
                        'whatsapp' => !empty($p['whatsapp_number']) ? preg_replace('/[^0-9]/', '', $p['whatsapp_number']) : '',
                        'has_photo' => $hasPhoto,
                        'photo_url' => $hasPhoto ? $pImgPath : '',
                        'profile_url' => "view_professional.php?id=" . (int)$p['profile_id']
                    ];
                    $jsonPayload = htmlspecialchars(json_encode($modalData), ENT_QUOTES, 'UTF-8');
                    ?>

                    <div class="professional-card" onclick="openProModal(<?php echo $jsonPayload; ?>)">
                        <!-- CARD COVER PHOTO (1:1 ASPECT RATIO) -->
                        <?php if ($hasPhoto): ?>
                            <div class="professional-image">
                                <img 
                                    src="<?php echo htmlspecialchars($pImgPath); ?>" 
                                    alt="<?php echo htmlspecialchars($p['name']); ?>" 
                                    loading="lazy"
                                >
                                <span class="pro-badge">Creative</span>
                                <span class="pro-service-pill">
                                    <?php echo $serviceCount; ?> <?php echo $serviceCount === 1 ? 'Service' : 'Services'; ?>
                                </span>
                            </div>
                        <?php else: ?>
                            <div class="professional-placeholder">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="12" cy="7" r="4"></circle>
                                </svg>
                                <span><?php echo htmlspecialchars($p['name']); ?></span>
                                <span class="pro-badge">Creative</span>
                                <span class="pro-service-pill">
                                    <?php echo $serviceCount; ?> <?php echo $serviceCount === 1 ? 'Service' : 'Services'; ?>
                                </span>
                            </div>
                        <?php endif; ?>

                        <!-- CARD BODY -->
                        <div class="professional-content">
                            <h3 title="<?php echo htmlspecialchars($p['name']); ?>">
                                <?php echo htmlspecialchars($p['name']); ?>
                            </h3>

                            <div class="pro-sub-meta" title="<?php echo htmlspecialchars($p['profession'] ?? ''); ?>">
                                <?php echo htmlspecialchars(!empty($p['profession']) ? $p['profession'] : 'Creative Professional'); ?>
                            </div>

                            <div class="pro-location-row">
                                <span class="material-symbols-outlined icon-xs" style="vertical-align: -2px; margin-right: 3px;">location_on</span><?php echo htmlspecialchars(!empty($p['location']) ? $p['location'] : 'India'); ?>
                            </div>

                            <p class="pro-bio-snippet">
                                <?php
                                $bioTxt = trim($p['bio'] ?? '');
                                echo htmlspecialchars($bioTxt !== '' ? $bioTxt : 'Dedicated creative professional offering photography, videography, and post-production editing services.');
                                ?>
                            </p>

                            <div class="pro-extra-info">
                                <span><span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span><?php echo $experienceYears > 0 ? "{$experienceYears}+ Years Exp" : 'Verified Pro'; ?></span>
                                <?php if ($minPrice): ?>
                                    <span class="pro-price-tag">From ₹<?php echo $minPrice; ?></span>
                                <?php endif; ?>
                            </div>

                            <!-- POP-UP BUTTON -->
                            <button 
                                type="button" 
                                class="explore-btn"
                                onclick="openProModal(<?php echo $jsonPayload; ?>)"
                            >
                                <span>View Profile & Hire</span>
                                <span>→</span>
                            </button>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="empty-state">
                    No creative professionals are registered at the moment. Please check back later.
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- =========================================================
   INTERACTIVE CREATIVE PROFESSIONAL POP-UP MODAL
========================================================= -->
<div class="pro-modal-overlay" id="proModalOverlay" onclick="handleProOverlayClick(event)">
    <div class="pro-modal-frame" id="proModalFrame" data-lenis-prevent>
        <div class="pro-modal-header">
            <button type="button" class="pro-modal-close-btn" onclick="closeProModal()" title="Close" aria-label="Close modal">&times;</button>
            <div class="pro-modal-header-left">
                <h2 id="modalProTitle">-</h2>
                <span class="modal-verified-badge"><span class="material-symbols-outlined icon-xs" style="margin-right:3px;">verified</span>Verified Creative</span>
            </div>
        </div>

        <div class="pro-modal-body" data-lenis-prevent>
            <!-- TOP PROFILE META -->
            <div class="modal-pro-profile-row">
                <div class="modal-pro-avatar" id="modalProAvatarBox">
                    <img id="modalProAvatarImg" src="" alt="Creative Professional">
                    <div id="modalProAvatarPlaceholder" class="modal-pro-avatar-placeholder"><span class="material-symbols-outlined icon-xl">photo_camera</span></div>
                </div>
                <div class="modal-pro-details">
                    <div class="modal-pro-name" id="modalProName">-</div>
                    <div class="modal-pro-profession" id="modalProProfession">-</div>
                    <div class="modal-meta-pills">
                        <span class="modal-meta-pill" id="modalProLocation"><span class="material-symbols-outlined icon-xs">location_on</span> <span id="modalProLocationTxt">India</span></span>
                        <span class="modal-meta-pill" id="modalProExperience"><span class="material-symbols-outlined star-icon" style="font-size:14px;">star</span> <span id="modalProExperienceTxt">Experienced</span></span>
                        <span class="modal-meta-pill" id="modalProRating"><span class="material-symbols-outlined star-icon" style="font-size:14px;">star</span> <span id="modalProRatingTxt">5.0 Rating</span></span>
                    </div>
                </div>
            </div>

            <!-- STATS GRID -->
            <div class="modal-stats-grid">
                <div class="modal-stat-box">
                    <small>Services Published</small>
                    <strong id="modalProServices">0 Active Services</strong>
                </div>
                <div class="modal-stat-box">
                    <small>Starting Rates</small>
                    <strong id="modalProStartingPrice" style="color:#059669;">From ₹0</strong>
                </div>
            </div>

            <!-- BIO / ABOUT -->
            <span class="modal-sec-title">About the Creative</span>
            <div class="modal-bio-box" id="modalProBio">
                Professional creative bio goes here...
            </div>
        </div>

        <!-- FOOTER ACTIONS -->
        <div class="pro-modal-footer">
            <a href="#" id="modalProWhatsAppBtn" class="btn-modal-whatsapp" target="_blank" rel="noopener noreferrer">
                <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">chat</span> Chat on WhatsApp
            </a>
            <a href="#" id="modalProHireBtn" class="btn-modal-hire">
                View Portfolio & Services →
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<!-- LENIS & MODAL SCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    let globalLenis = null;

    document.addEventListener('DOMContentLoaded', function() {
        if (typeof Lenis !== 'undefined') {
            globalLenis = new Lenis({
                duration: 1.2,
                easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
                smoothWheel: true,
                smoothTouch: false
            });

            function raf(time) {
                globalLenis.raf(time);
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

    /* MODAL HANDLERS */
    function openProModal(data) {
        document.getElementById('modalProTitle').textContent = data.name;
        document.getElementById('modalProName').textContent = data.name;
        document.getElementById('modalProProfession').textContent = data.profession;
        const locTxt = document.getElementById('modalProLocationTxt');
        if (locTxt) locTxt.textContent = data.location;
        const expTxt = document.getElementById('modalProExperienceTxt');
        if (expTxt) expTxt.textContent = data.experience;
        
        let ratingStr = '5.0 (New)';
        if (data.avg_rating) {
            ratingStr = data.avg_rating + ' (' + data.review_count + ' reviews)';
        }
        const ratTxt = document.getElementById('modalProRatingTxt');
        if (ratTxt) ratTxt.textContent = ratingStr;

        document.getElementById('modalProServices').textContent = data.service_count + (data.service_count === 1 ? ' Active Service' : ' Active Services');
        document.getElementById('modalProStartingPrice').textContent = data.min_price ? 'From ₹' + data.min_price : 'Custom Quote';

        document.getElementById('modalProBio').textContent = data.bio;

        // Avatar
        const avatarImg = document.getElementById('modalProAvatarImg');
        const avatarPlaceholder = document.getElementById('modalProAvatarPlaceholder');
        if (data.has_photo && data.photo_url) {
            avatarImg.src = data.photo_url;
            avatarImg.style.display = 'block';
            avatarPlaceholder.style.display = 'none';
        } else {
            avatarImg.style.display = 'none';
            avatarPlaceholder.style.display = 'flex';
        }

        // WhatsApp button
        const waBtn = document.getElementById('modalProWhatsAppBtn');
        if (data.whatsapp && data.whatsapp.length >= 7) {
            waBtn.href = 'https://wa.me/' + data.whatsapp + '?text=' + encodeURIComponent('Hi ' + data.name + ', I found your creative profile on CaptureHub and would like to discuss a photoshoot / project.');
            waBtn.style.display = 'inline-flex';
        } else {
            waBtn.style.display = 'none';
        }

        // Portfolio link
        document.getElementById('modalProHireBtn').href = data.profile_url;

        // Open modal & prevent background scroll
        const overlay = document.getElementById('proModalOverlay');
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';

        if (globalLenis) {
            globalLenis.stop();
        }
    }

    function closeProModal() {
        const overlay = document.getElementById('proModalOverlay');
        overlay.classList.remove('active');
        document.body.style.overflow = '';

        if (globalLenis) {
            globalLenis.start();
        }
    }

    function handleProOverlayClick(e) {
        if (e.target.id === 'proModalOverlay') {
            closeProModal();
        }
    }

    // Escape key listener to close modal
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const overlay = document.getElementById('proModalOverlay');
            if (overlay && overlay.classList.contains('active')) {
                closeProModal();
            }
        }
    });
</script>

</body>
</html>