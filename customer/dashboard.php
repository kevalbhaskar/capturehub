<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
require_once __DIR__ . "/../config/database.php";

/* =========================================================
   CHECK LOGIN & CUSTOMER ROLE
========================================================= */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "customer") {
    header("Location: ../login.php");
    exit;
}

$customer_id = (int)$_SESSION["user_id"];
$customer_name = $_SESSION["name"] ?? "Customer";

/* =========================================================
   CUSTOMER BOOKING METRICS
========================================================= */
$r_tot = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE customer_id = {$customer_id} AND status != 'cancelled'");
$stat_total = ($r_tot && $row = mysqli_fetch_assoc($r_tot)) ? (int)$row["total"] : 0;

$r_pend = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE customer_id = {$customer_id} AND status IN ('pending', 'quote_sent')");
$stat_pending = ($r_pend && $row = mysqli_fetch_assoc($r_pend)) ? (int)$row["total"] : 0;

$r_acc = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE customer_id = {$customer_id} AND status = 'accepted'");
$stat_accepted = ($r_acc && $row = mysqli_fetch_assoc($r_acc)) ? (int)$row["total"] : 0;

$r_comp = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE customer_id = {$customer_id} AND status = 'completed'");
$stat_completed = ($r_comp && $row = mysqli_fetch_assoc($r_comp)) ? (int)$row["total"] : 0;

/* =========================================================
   NEXT UPCOMING SHOOT / ACTION NOTIFICATION
========================================================= */
$next_shoot = null;
$next_shoot_query = mysqli_query($conn, "
    SELECT 
        b.id,
        b.booking_date,
        b.status,
        b.customer_budget,
        b.final_price,
        s.service_name,
        s.price,
        s.min_price,
        s.max_price,
        u.name AS provider_name,
        pp.id AS provider_profile_id,
        pp.profile_image AS provider_image,
        pp.profession AS provider_profession
    FROM bookings b
    INNER JOIN services s ON b.service_id = s.id
    INNER JOIN provider_profiles pp ON b.provider_id = pp.id
    INNER JOIN users u ON pp.user_id = u.id
    WHERE b.customer_id = {$customer_id}
      AND b.status IN ('quote_sent', 'accepted', 'pending')
    ORDER BY 
        (CASE 
            WHEN b.status = 'quote_sent' THEN 0 
            WHEN b.status = 'accepted' THEN 1 
            ELSE 2 
        END),
        b.booking_date ASC, 
        b.id DESC
    LIMIT 1
");
if ($next_shoot_query && mysqli_num_rows($next_shoot_query) > 0) {
    $next_shoot = mysqli_fetch_assoc($next_shoot_query);
}

/* =========================================================
   FEATURED ACTIVE CATEGORIES (3x3 GRID - 9 CATEGORIES)
========================================================= */
$categories_res = mysqli_query($conn, "
    SELECT 
        c.id, 
        c.name, 
        c.image, 
        COUNT(s.id) AS service_count,
        MIN(COALESCE(s.min_price, s.price)) AS min_cat_price
    FROM categories c
    LEFT JOIN services s ON c.id = s.category_id AND s.status = 'active'
    WHERE c.status = 'active'
    GROUP BY c.id
    ORDER BY service_count DESC, c.id DESC
    LIMIT 3
");

/* =========================================================
   TOP CREATIVE PROFESSIONALS (SHOW 3 PROVIDERS)
========================================================= */
$providers_res = mysqli_query($conn, "
    SELECT 
        u.id AS user_id,
        u.name,
        p.id AS profile_id,
        p.profession,
        p.profile_image,
        p.location,
        p.experience,
        (SELECT COUNT(*) FROM services WHERE provider_id = p.id AND status = 'active') AS service_count,
        (SELECT MIN(COALESCE(min_price, price)) FROM services WHERE provider_id = p.id AND status = 'active') AS min_start_price,
        (SELECT AVG(rating) FROM reviews WHERE provider_id = p.id) AS avg_rating,
        (SELECT COUNT(*) FROM reviews WHERE provider_id = p.id) AS review_count
    FROM users u
    INNER JOIN provider_profiles p ON u.id = p.user_id
    WHERE u.role = 'provider' AND u.status = 'active'
    ORDER BY (CASE WHEN p.profile_image IS NOT NULL AND p.profile_image != '' THEN 0 ELSE 1 END), service_count DESC, p.id DESC
    LIMIT 3
");
$featured_providers = [];
if ($providers_res) {
    while ($p = mysqli_fetch_assoc($providers_res)) {
        $featured_providers[] = $p;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard | CaptureHub</title>

    <!-- Lenis Smooth Scroll CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Google Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="../assets/theme.css?v=2.4.0">
    <script src="../assets/theme.js"></script>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #fafafa;
            color: #111111;
            line-height: 1.5;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            -webkit-font-smoothing: antialiased;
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

        /* WELCOME BANNER */
        .welcome-hero {
            background: #111111;
            color: #ffffff;
            border-radius: 12px;
            padding: 40px 45px;
            margin: 40px 0 35px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 25px;
        }

        .welcome-text small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #aaaaaa;
            display: block;
            margin-bottom: 6px;
        }

        .welcome-text h1 {
            font-size: clamp(24px, 3.2vw, 32px);
            font-weight: 800;
            letter-spacing: -0.8px;
            margin-bottom: 8px;
        }

        .welcome-text p {
            font-size: 14px;
            color: #cccccc;
            max-width: 550px;
        }

        .explore-btn {
            background: #ffffff;
            color: #111111;
            font-size: 13px;
            font-weight: 700;
            padding: 12px 22px;
            border-radius: 6px;
            transition: 0.2s ease;
            white-space: nowrap;
        }

        .explore-btn:hover {
            background: #e8e8e8;
        }

        /* UPCOMING SHOOT NOTIFICATION BANNER (RECOMMENDED #2) */
        .upcoming-shoot-banner {
            background: #111111;
            color: #ffffff;
            border-radius: 12px;
            padding: 22px 28px;
            margin-bottom: 35px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            border: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            position: relative;
            overflow: hidden;
        }

        .upcoming-shoot-left {
            display: flex;
            align-items: center;
            gap: 16px;
            min-width: 0;
            flex: 1 1 auto;
        }

        .upcoming-icon-pill {
            width: 52px;
            height: 52px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            flex-shrink: 0;
        }

        .upcoming-shoot-info {
            min-width: 0;
            flex: 1 1 auto;
        }

        .upcoming-shoot-tag {
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .upcoming-shoot-title {
            font-size: 16px;
            font-weight: 800;
            color: #ffffff;
            white-space: normal;
            word-break: break-word;
            line-height: 1.35;
            margin-bottom: 4px;
        }

        .upcoming-shoot-meta {
            font-size: 13px;
            color: #aaaaaa;
            display: flex;
            align-items: center;
            gap: 8px 12px;
            flex-wrap: wrap;
        }

        .upcoming-btn-view {
            background: #ffffff;
            color: #111111;
            font-size: 13px;
            font-weight: 700;
            padding: 11px 20px;
            border-radius: 6px;
            text-decoration: none;
            transition: all 0.2s ease;
            white-space: nowrap;
            flex-shrink: 0;
            border: 1px solid #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .upcoming-btn-view:hover {
            background: #111111;
            color: #ffffff;
            border-color: #ffffff;
            transform: translateY(-1px);
        }

        /* METRICS (2X2 SQUARE GRID: 2 UPPER, 2 LOWER - RECOMMENDED #1) */
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 45px;
        }

        .metric-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 10px;
            padding: 26px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: 0.2s ease;
            text-decoration: none;
            color: inherit;
        }

        .metric-card:hover {
            border-color: #111111;
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.05);
        }

        .metric-card-info h4 {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #777777;
            margin-bottom: 6px;
        }

        .metric-card-info .num {
            font-size: 36px;
            font-weight: 800;
            color: #111111;
            line-height: 1;
        }

        .metric-card-info .metric-hint {
            display: block;
            font-size: 11px;
            color: #888888;
            margin-top: 6px;
            font-weight: 600;
        }

        .metric-icon-box {
            width: 56px;
            height: 56px;
            border-radius: 10px;
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #334155;
            flex-shrink: 0;
            border: 1px solid #e2e8f0;
            transition: all 0.2s ease;
        }

        .metric-card:hover .metric-icon-box {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }

        .metric-alert {
            background: #fffdf5;
            border-color: #fde68a;
        }

        .metric-alert .num {
            color: #b45309;
        }

        .metric-alert .metric-icon-box {
            background: #fef3c7;
            border-color: #fde68a;
            color: #b45309;
        }

        .metric-alert:hover .metric-icon-box {
            background: #b45309;
            color: #ffffff;
            border-color: #b45309;
        }

        .material-symbols-outlined {
            font-family: 'Material Symbols Outlined' !important;
            font-weight: normal !important;
            font-style: normal !important;
            font-size: 20px;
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

        .stat-icon .material-symbols-outlined {
            font-size: 28px !important;
        }

        /* ACTION SHORTCUTS */
        .action-cards-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 22px;
            margin-bottom: 50px;
        }

        .action-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 12px;
            padding: 24px 22px;
            display: flex;
            flex-direction: column;
            transition: 0.25s ease;
            text-decoration: none;
            color: inherit;
        }

        .action-card:hover {
            border-color: #111111;
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.06);
        }

        .action-icon-circle {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            background: #f4f4f4;
            border: 1px solid #eaeaea;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 14px;
            transition: 0.2s ease;
        }

        .action-card:hover .action-icon-circle {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }

        .action-card-body h3 {
            font-size: 17px;
            font-weight: 800;
            margin-bottom: 6px;
            color: #111111;
            letter-spacing: -0.3px;
        }

        .action-card-body p {
            font-size: 13px;
            color: #666666;
            line-height: 1.45;
            margin: 0;
        }

        .action-link {
            font-size: 13px;
            font-weight: 700;
            color: #111111;
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 12px;
        }

        .action-card:hover .action-link {
            text-decoration: underline;
        }

        /* SECTION HEADERS */
        .section-header-wrap {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .section-header-wrap h2 {
            font-size: 22px;
            font-weight: 800;
            color: #111111;
            letter-spacing: -0.4px;
        }

        .section-header-wrap a {
            font-size: 13px;
            font-weight: 700;
            color: #555555;
            transition: 0.2s ease;
        }

        .section-header-wrap a:hover {
            color: #111111;
        }

        /* 3X3 CATEGORIES GRID */
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 22px;
            margin-bottom: 55px;
        }

        .cat-item-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 12px;
            overflow: hidden;
            transition: 0.25s ease;
            display: flex;
            flex-direction: column;
            text-decoration: none;
            color: inherit;
        }

        .cat-item-card:hover {
            border-color: #111111;
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.06);
        }

        .cat-img-box {
            width: 100%;
            aspect-ratio: 1 / 1;
            background: #eeeeee;
            overflow: hidden;
            position: relative;
        }

        .cat-img-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }

        .cat-item-card:hover .cat-img-box img {
            transform: scale(1.04);
        }

        .cat-placeholder-box {
            width: 100%;
            height: 100%;
            background: #f4f4f4;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #888888;
            font-size: 32px;
        }

        .cat-floating-count {
            position: absolute;
            bottom: 10px;
            left: 10px;
            background: rgba(17, 17, 17, 0.85);
            color: #ffffff;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 6px;
            backdrop-filter: blur(4px);
        }

        .cat-info-body {
            padding: 16px 18px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .cat-info-body h4 {
            font-size: 15px;
            font-weight: 700;
            color: #111111;
        }

        .cat-info-body span {
            font-size: 12px;
            color: #777777;
        }

        /* 3X3 PROVIDERS GRID */
        .providers-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 22px;
            margin-bottom: 60px;
        }

        .provider-square-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            height: 100%;
            transition: 0.25s ease;
            text-decoration: none;
            color: inherit;
        }

        .provider-square-card:hover {
            border-color: #111111;
            transform: translateY(-4px);
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.06);
        }

        .provider-cover-box {
            width: 100%;
            aspect-ratio: 1 / 1;
            background: #f4f4f4;
            position: relative;
            overflow: hidden;
        }

        .provider-cover-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }

        .provider-square-card:hover .provider-cover-box img {
            transform: scale(1.04);
        }

        .provider-avatar-fallback {
            width: 100%;
            height: 100%;
            background: #1e293b;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            font-size: 38px;
            font-weight: 800;
            letter-spacing: -1px;
        }

        .provider-badge-verified {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #111111;
            color: #ffffff;
            font-size: 10px;
            font-weight: 800;
            padding: 3px 8px;
            border-radius: 4px;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }

        .provider-card-body {
            padding: 18px 20px;
            display: flex;
            flex-direction: column;
            flex: 1;
            justify-content: space-between;
        }

        .provider-main-info h4 {
            font-size: 16px;
            font-weight: 800;
            color: #111111;
            margin-bottom: 2px;
        }

        .provider-profession {
            font-size: 12px;
            font-weight: 700;
            color: #2563eb;
            margin-bottom: 8px;
            text-transform: capitalize;
        }

        .provider-chips-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            color: #64748b;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }

        .provider-rating-stars {
            font-size: 12px;
            font-weight: 700;
            color: #d97706;
            margin-bottom: 12px;
        }

        .provider-pricing-row {
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: auto;
        }

        .provider-price-label {
            font-size: 11px;
            color: #777777;
            font-weight: 600;
        }

        .provider-price-val {
            font-size: 14px;
            font-weight: 800;
            color: #111111;
        }

        .btn-provider-hire {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #111111;
            color: #ffffff;
            font-size: 12px;
            font-weight: 700;
            padding: 8px 14px;
            border-radius: 6px;
            text-decoration: none;
            transition: all 0.2s ease;
            white-space: nowrap;
            border: 1px solid #111111;
        }

        .btn-provider-hire:hover {
            background: #ffffff;
            color: #111111;
            border-color: #111111;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        /* DEDICATED VIEW ALL BUTTONS BELOW 3 PREVIEW CARDS */
        .section-more-wrap {
            text-align: center;
            margin: -35px 0 55px;
            width: 100%;
            display: flex;
            justify-content: center;
        }

        .cat-browse-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #111111;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            padding: 12px 28px;
            border-radius: 8px;
            text-decoration: none;
            transition: all 0.2s ease;
            white-space: nowrap;
            border: 1px solid #111111;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
            min-width: 220px;
        }

        .cat-browse-btn:hover {
            background: #ffffff;
            color: #111111;
            border-color: #111111;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.12);
            transform: translateY(-2px);
        }

        footer {
            margin-top: auto;
            background: #ffffff;
            border-top: 1px solid #eeeeee;
            padding: 22px 0;
            text-align: center;
            font-size: 12px;
            color: #888888;
        }

        @media (min-width: 651px) and (max-width: 1024px) {
            .categories-grid,
            .providers-grid,
            .action-cards-grid {
                grid-template-columns: repeat(2, 1fr) !important;
                gap: 20px !important;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 16px;
            }
            .nav-links, .view-site-btn {
                display: none;
            }
            .mobile-toggle {
                display: inline-flex;
            }
            .upcoming-shoot-banner {
                flex-direction: column;
                align-items: stretch;
                padding: 20px 18px;
                gap: 16px;
            }
            .upcoming-shoot-left {
                width: 100%;
                gap: 14px;
                align-items: flex-start;
            }
            .upcoming-btn-view {
                width: 100%;
                min-height: 44px;
                text-align: center;
                justify-content: center;
            }
            .cat-browse-btn {
                width: 100% !important;
                min-height: 44px;
                box-sizing: border-box !important;
            }
            .section-more-wrap {
                margin: -25px 0 45px;
            }
        }

        @media (max-width: 650px) {
            .metrics-grid {
                grid-template-columns: 1fr;
            }
            .action-cards-grid {
                grid-template-columns: 1fr;
            }
            .categories-grid {
                grid-template-columns: 1fr !important;
            }
            .providers-grid {
                grid-template-columns: 1fr !important;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'dashboard'; require_once __DIR__ . '/../includes/header_customer.php'; ?>

<main class="container">

    <!-- WELCOME HERO -->
    <div class="welcome-hero">
        <div class="welcome-text">
            <small>CUSTOMER DASHBOARD</small>
            <h1>Welcome back, <?php echo htmlspecialchars($customer_name); ?>!</h1>
            <p>Discover verified photographers, drone videographers, and editors. Explore pricing budgets and reserve your next shoot.</p>
        </div>
        <a href="browse_services.php" class="explore-btn">Find & Book Services →</a>
    </div>

    <!-- UPCOMING SHOOT / ACTIVE BOOKING BANNER (RECOMMENDED #2) -->
    <?php if ($next_shoot): ?>
        <?php
        $st = strtolower($next_shoot["status"] ?? "pending");
        $st_label = "Pending Provider Response";
        $badge_color = "#38bdf8";
        $banner_tag = "UPCOMING SHOOT";
        if ($st === "quote_sent") {
            $st_label = "Custom Quote Received — Action Required";
            $badge_color = "#f59e0b";
            $banner_tag = "ACTION NEEDED";
        } elseif ($st === "accepted") {
            $st_label = "Confirmed & Scheduled";
            $badge_color = "#10b981";
            $banner_tag = "NEXT CONFIRMED SHOOT";
        }
        $shootDate = !empty($next_shoot["booking_date"]) ? date("M d, Y", strtotime($next_shoot["booking_date"])) : "Date TBD";
        ?>
        <div class="upcoming-shoot-banner">
            <div class="upcoming-shoot-left">
                <div class="upcoming-icon-pill">
                    <?php echo ($st === 'quote_sent') ? '<span class="material-symbols-outlined icon-md">bolt</span>' : '<span class="material-symbols-outlined icon-md">photo_camera</span>'; ?>
                </div>
                <div class="upcoming-shoot-info">
                    <div class="upcoming-shoot-tag" style="color: <?php echo $badge_color; ?>;">
                        <span>●</span> <?php echo $banner_tag; ?> • <?php echo $st_label; ?>
                    </div>
                    <div class="upcoming-shoot-title">
                        <?php echo htmlspecialchars($next_shoot["service_name"]); ?>
                    </div>
                    <div class="upcoming-shoot-meta">
                        <span>Creative: <strong><?php echo htmlspecialchars($next_shoot["provider_name"]); ?></strong></span>
                        <span>•</span>
                        <span>Date: <strong><?php echo htmlspecialchars($shootDate); ?></strong></span>
                        <?php if (!empty($next_shoot["final_price"]) && (float)$next_shoot["final_price"] > 0): ?>
                            <span>•</span>
                            <span>Quote: <strong>₹<?php echo number_format((float)$next_shoot["final_price"], 0); ?></strong></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <a href="my_bookings.php" class="upcoming-btn-view">View Reservation Details →</a>
        </div>
    <?php endif; ?>

    <!-- 2X2 METRICS GRID (RECOMMENDED #1: CLICKABLE FILTERS, 2 UPPER, 2 LOWER) -->
    <div class="metrics-grid">
        <a href="my_bookings.php" class="metric-card" title="View all bookings">
            <div class="metric-card-info">
                <h4>Total Bookings</h4>
                <span class="num"><?php echo $stat_total; ?></span>
                <span class="metric-hint">View all history →</span>
            </div>
            <div class="metric-icon-box">
                <span class="material-symbols-outlined">event_note</span>
            </div>
        </a>

        <a href="my_bookings.php?status=pending" class="metric-card <?php echo $stat_pending > 0 ? 'metric-alert' : ''; ?>" title="View pending approval bookings">
            <div class="metric-card-info">
                <h4>Pending Approval</h4>
                <span class="num"><?php echo $stat_pending; ?></span>
                <span class="metric-hint">Awaiting quote / accept →</span>
            </div>
            <div class="metric-icon-box">
                <span class="material-symbols-outlined">schedule</span>
            </div>
        </a>

        <a href="my_bookings.php?status=accepted" class="metric-card" title="View confirmed shoots">
            <div class="metric-card-info">
                <h4>Confirmed Shoots</h4>
                <span class="num"><?php echo $stat_accepted; ?></span>
                <span class="metric-hint">Accepted & scheduled →</span>
            </div>
            <div class="metric-icon-box">
                <span class="material-symbols-outlined">event_available</span>
            </div>
        </a>

        <a href="my_bookings.php?status=completed" class="metric-card" title="View completed bookings">
            <div class="metric-card-info">
                <h4>Completed</h4>
                <span class="num"><?php echo $stat_completed; ?></span>
                <span class="metric-hint">Delivered shoots →</span>
            </div>
            <div class="metric-icon-box">
                <span class="material-symbols-outlined">check_circle</span>
            </div>
        </a>
    </div>

    <!-- ACTION SHORTCUTS -->
    <div class="action-cards-grid">
        <a href="categories.php" class="action-card">
            <div class="action-icon-circle"><span class="material-symbols-outlined icon-lg">palette</span></div>
            <div class="action-card-body">
                <h3>Explore Categories</h3>
                <p>Browse creative disciplines — wedding, fashion, portrait, corporate, and drone videography.</p>
            </div>
            <div class="action-link">View All Categories →</div>
        </a>

        <a href="browse_services.php" class="action-card">
            <div class="action-icon-circle"><span class="material-symbols-outlined icon-lg">search</span></div>
            <div class="action-card-body">
                <h3>Browse & Filter Services</h3>
                <p>Find the perfect talent filtered by budget range, location, ratings, and experience.</p>
            </div>
            <div class="action-link">Explore Listings →</div>
        </a>

        <a href="my_bookings.php" class="action-card">
            <div class="action-icon-circle"><span class="material-symbols-outlined icon-lg">calendar_today</span></div>
            <div class="action-card-body">
                <h3>My Bookings & Payment</h3>
                <p>Track request statuses, review direct 40% advance settlements, and download deliverables.</p>
            </div>
            <div class="action-link">Manage Reservations →</div>
        </a>
    </div>

    <!-- EXPLORE BY CATEGORY GRID (SHOW 3 CATEGORIES) -->
    <div class="section-header-wrap">
        <div>
            <h2>Explore By Category</h2>
            <p style="font-size:13px; color:#777; margin-top:3px;">Select a discipline to find specialized photographers and videographers.</p>
        </div>
    </div>

    <div class="categories-grid">
        <?php if ($categories_res && mysqli_num_rows($categories_res) > 0): ?>
            <?php while ($cat = mysqli_fetch_assoc($categories_res)): ?>
                <?php
                $hasImg = (!empty($cat["image"]) && file_exists(dirname(__DIR__) . "/uploads/categories/" . $cat["image"]));
                ?>
                <a href="browse_services.php?category=<?php echo (int)$cat["id"]; ?>" class="cat-item-card">
                    <div class="cat-img-box">
                        <?php if ($hasImg): ?>
                            <img src="<?php echo htmlspecialchars("../uploads/categories/" . $cat["image"]); ?>" alt="<?php echo htmlspecialchars($cat["name"]); ?>" loading="lazy">
                        <?php else: ?>
                            <div class="cat-placeholder-box"><span class="material-symbols-outlined icon-lg">photo_camera</span></div>
                        <?php endif; ?>
                        <span class="cat-floating-count"><?php echo (int)$cat["service_count"]; ?> Service<?php echo (int)$cat["service_count"] == 1 ? '' : 's'; ?></span>
                    </div>
                    <div class="cat-info-body">
                        <h4><?php echo htmlspecialchars($cat["name"]); ?></h4>
                        <span>
                            <?php if (!empty($cat["min_cat_price"]) && (float)$cat["min_cat_price"] > 0): ?>
                                From ₹<?php echo number_format((float)$cat["min_cat_price"], 0); ?> • Browse Talent →
                            <?php else: ?>
                                Browse Verified Talent →
                            <?php endif; ?>
                        </span>
                    </div>
                </a>
            <?php endwhile; ?>
        <?php else: ?>
            <div style="grid-column: 1 / -1; padding: 30px; text-align: center; color: #888; background: #fff; border: 1px solid #e8e8e8; border-radius: 8px;">
                No categories found.
            </div>
        <?php endif; ?>
    </div>

    <div class="section-more-wrap">
        <a href="categories.php" class="cat-browse-btn">View All Categories →</a>
    </div>

    <!-- TOP CREATIVE PROFESSIONALS (SHOW 3 PROVIDERS) -->
    <div class="section-header-wrap">
        <div>
            <h2>Top Creative Professionals</h2>
            <p style="font-size:13px; color:#777; margin-top:3px;">Handpicked verified professionals ready for your next project.</p>
        </div>
    </div>

    <div class="providers-grid">
        <?php if (!empty($featured_providers)): ?>
            <?php foreach ($featured_providers as $p): ?>
                <?php
                $pImg = trim($p['profile_image'] ?? '');
                $pImgPath = "../uploads/profiles/" . $pImg;
                $hasPhoto = (!empty($pImg) && file_exists(dirname(__DIR__) . "/uploads/profiles/" . $pImg));
                $svcCount = (int)$p['service_count'];
                $rating = !empty($p['avg_rating']) ? number_format((float)$p['avg_rating'], 1) : null;
                $revCount = (int)$p['review_count'];
                $initials = strtoupper(substr($p['name'], 0, 1));
                ?>
                <div class="provider-square-card">
                    <div class="provider-cover-box">
                        <?php if ($hasPhoto): ?>
                            <img src="<?php echo htmlspecialchars($pImgPath); ?>" alt="<?php echo htmlspecialchars($p['name']); ?>" loading="lazy">
                        <?php else: ?>
                            <div class="provider-avatar-fallback">
                                <span><?php echo htmlspecialchars($initials); ?></span>
                            </div>
                        <?php endif; ?>
                        <span class="provider-badge-verified">Verified</span>
                    </div>

                    <div class="provider-card-body">
                        <div class="provider-main-info">
                            <h4><?php echo htmlspecialchars($p['name']); ?></h4>
                            <div class="provider-profession">
                                <?php echo htmlspecialchars(!empty($p['profession']) ? $p['profession'] : 'Creative Specialist'); ?>
                            </div>

                            <div class="provider-chips-row">
                                <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">location_on</span><?php echo htmlspecialchars(!empty($p['location']) ? $p['location'] : 'India'); ?></span>
                                <?php if (!empty($p['experience']) && (int)$p['experience'] > 0): ?>
                                     <span>•</span>
                                     <span><?php echo (int)$p['experience']; ?>+ Yrs Exp</span>
                                <?php endif; ?>
                            </div>

                            <?php if ($rating): ?>
                                <div class="provider-rating-stars">
                                    <span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span><?php echo $rating; ?> (<?php echo $revCount; ?> review<?php echo $revCount == 1 ? '' : 's'; ?>)
                                </div>
                            <?php else: ?>
                                <div style="font-size: 11px; color: #888888; margin-bottom: 12px;">
                                    <span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span>Top Rated Talent • <?php echo $svcCount; ?> active service<?php echo $svcCount == 1 ? '' : 's'; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="provider-pricing-row">
                            <div>
                                <span class="provider-price-label">Starting From</span>
                                <div class="provider-price-val">
                                    <?php if (!empty($p['min_start_price']) && (float)$p['min_start_price'] > 0): ?>
                                        ₹<?php echo number_format((float)$p['min_start_price'], 0); ?>
                                    <?php else: ?>
                                        Custom Quote
                                    <?php endif; ?>
                                </div>
                            </div>
                            <a href="../view_professional.php?id=<?php echo (int)$p['profile_id']; ?>" class="btn-provider-hire">
                                View Profile →
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div style="grid-column: 1 / -1; padding: 40px; text-align: center; color: #888; background: #fff; border: 1px solid #e8e8e8; border-radius: 8px;">
                No creative professionals found at the moment.
            </div>
        <?php endif; ?>
    </div>

    <div class="section-more-wrap">
        <a href="professionals.php" class="cat-browse-btn" style="min-width: 240px;">View All Professionals →</a>
    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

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
    });
</script>

</body>
</html>