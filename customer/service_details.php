<?php
session_start();
require_once "../config/database.php";

/* Check login */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "customer") {
    header("Location: ../login.php");
    exit;
}

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: browse_services.php");
    exit;
}

$service_id = intval($_GET["id"]);

/* Fetch Service Details with Provider Info & Ratings */
$stmt = mysqli_prepare($conn, "
    SELECT
        s.id,
        s.provider_id,
        s.service_name,
        s.description,
        s.image,
        s.instagram_video_url,
        s.price,
        s.min_price,
        s.max_price,
        s.status,
        c.name AS category_name,
        pp.profession,
        pp.bio,
        pp.location,
        pp.experience,
        pp.profile_image,
        pp.whatsapp_number,
        pp.upi_id,
        u.name AS provider_name,
        u.email AS provider_email
    FROM services s
    INNER JOIN provider_profiles pp ON s.provider_id = pp.id
    INNER JOIN users u ON pp.user_id = u.id
    INNER JOIN categories c ON s.category_id = c.id
    WHERE s.id = ? AND s.status = 'active' AND u.status = 'active'
");
mysqli_stmt_bind_param($stmt, "i", $service_id);
mysqli_stmt_execute($stmt);
$service = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$service) {
    header("Location: browse_services.php");
    exit;
}

/* Fetch Service Showcase Videos */
$v_res = mysqli_query($conn, "SELECT id, video_path, title FROM service_videos WHERE service_id = {$service_id} ORDER BY id ASC LIMIT 3");
$service_videos = [];
if ($v_res) {
    while ($v = mysqli_fetch_assoc($v_res)) {
        if (!empty($v["video_path"]) && file_exists(dirname(__DIR__) . "/uploads/services/videos/" . $v["video_path"])) {
            $service_videos[] = $v;
        }
    }
}

/* Fetch Reviews & Average Rating */
$rev_stmt = mysqli_prepare($conn, "
    SELECT 
        r.rating, 
        r.review_text AS comment, 
        r.created_at, 
        u.name AS reviewer_name 
    FROM reviews r
    INNER JOIN bookings b ON r.booking_id = b.id
    INNER JOIN users u ON r.customer_id = u.id
    WHERE b.service_id = ?
    ORDER BY r.id DESC
");
mysqli_stmt_bind_param($rev_stmt, "i", $service_id);
mysqli_stmt_execute($rev_stmt);
$reviews_res = mysqli_stmt_get_result($rev_stmt);

$total_reviews = mysqli_num_rows($reviews_res);
$avg_rating = 0;
$reviews = [];
if ($total_reviews > 0) {
    $sum = 0;
    while ($r = mysqli_fetch_assoc($reviews_res)) {
        $reviews[] = $r;
        $sum += (int)$r["rating"];
    }
    $avg_rating = round($sum / $total_reviews, 1);
}
mysqli_stmt_close($rev_stmt);

/* Fetch Provider's Booked Dates */
$provider_id = (int)$service["provider_id"];
$bd_stmt = mysqli_prepare($conn, "
    SELECT DISTINCT booking_date 
    FROM bookings 
    WHERE provider_id = ? 
      AND booking_date >= CURDATE() 
      AND status = 'accepted'
    ORDER BY booking_date ASC
");
mysqli_stmt_bind_param($bd_stmt, "i", $provider_id);
mysqli_stmt_execute($bd_stmt);
$bd_res = mysqli_stmt_get_result($bd_stmt);
$provider_booked_dates = [];
while ($bd_row = mysqli_fetch_assoc($bd_res)) {
    $provider_booked_dates[] = $bd_row["booking_date"];
}
mysqli_stmt_close($bd_stmt);

// Price calculation
$minP = !empty($service["min_price"]) ? (float)$service["min_price"] : (float)$service["price"];
$maxP = !empty($service["max_price"]) ? (float)$service["max_price"] : $minP;
if ($minP != $maxP && $maxP > $minP) {
    $priceDisplay = "₹" . number_format($minP, 0) . " - ₹" . number_format($maxP, 0);
} else {
    $priceDisplay = "₹" . number_format($minP, 0);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($service["service_name"]); ?> | CaptureHub</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="../assets/theme.css">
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

        /* NAVBAR */
        .navbar {
            height: 82px;
            background: #ffffff;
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

        .logo-img {
            height: 36px;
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

        /* BREADCRUMB */
        .back-bar {
            padding: 30px 0 15px;
        }

        .back-link {
            font-size: 13px;
            font-weight: 700;
            color: #555555;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: 0.2s;
        }

        .back-link:hover {
            color: #111111;
        }

        /* MAIN TWO-COLUMN DETAILS LAYOUT */
        .details-layout {
            display: grid;
            grid-template-columns: 1fr 380px;
            gap: 35px;
            margin-bottom: 60px;
            align-items: start;
        }

        /* LEFT CONTENT */
        .left-content {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 8px;
            padding: 30px;
        }

        .cover-photo-wrap {
            width: 100%;
            max-width: 520px;
            aspect-ratio: 1 / 1;
            border-radius: 8px;
            overflow: hidden;
            background: #eeeeee;
            margin: 0 auto 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #e5e5e5;
        }

        .cover-photo-wrap img {
            width: 100%;
            height: 100%;
            aspect-ratio: 1 / 1;
            object-fit: cover;
            display: block;
        }

        .category-tag {
            display: inline-block;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 4px;
            background: #f4f4f4;
            color: #333333;
            margin-bottom: 10px;
        }

        .service-title-text {
            font-size: clamp(26px, 3.2vw, 34px);
            font-weight: 800;
            letter-spacing: -0.8px;
            color: #111111;
            margin-bottom: 16px;
        }

        .service-desc-box {
            font-size: 15px;
            line-height: 1.7;
            color: #444444;
            margin-bottom: 30px;
            white-space: pre-line;
        }

        /* PORTFOLIO GALLERY */
        .portfolio-section {
            margin-top: 35px;
            padding-top: 25px;
            border-top: 1px solid #eeeeee;
        }

        .portfolio-section h3 {
            font-size: 18px;
            font-weight: 800;
            margin-bottom: 16px;
            color: #111111;
        }

        .portfolio-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }

        .portfolio-thumb {
            width: 100%;
            aspect-ratio: 1 / 1;
            border-radius: 6px;
            object-fit: cover;
            border: 1px solid #e5e5e5;
        }

        /* INSTAGRAM LINK */
        .instagram-reel-box {
            margin-top: 25px;
            padding: 16px 20px;
            background: #fafafa;
            border: 1px solid #eeeeee;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .instagram-reel-box a {
            font-size: 13px;
            font-weight: 700;
            color: #111111;
            text-decoration: underline;
        }

        /* REVIEWS SECTION */
        .reviews-section {
            margin-top: 40px;
            padding-top: 30px;
            border-top: 1px solid #eeeeee;
        }

        .reviews-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .rating-badge {
            font-size: 14px;
            font-weight: 700;
            color: #111111;
        }

        .review-card {
            padding: 18px 0;
            border-bottom: 1px solid #f4f4f4;
        }

        .review-card:last-child {
            border-bottom: none;
        }

        .review-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 6px;
        }

        .reviewer-name {
            font-size: 13px;
            font-weight: 700;
            color: #111111;
        }

        .review-stars {
            color: #eab308;
            font-size: 13px;
        }

        .review-comment {
            font-size: 13px;
            color: #555555;
            line-height: 1.5;
        }

        /* RIGHT SIDEBAR: BOOKING & PROVIDER CARD */
        .sidebar-sticky {
            position: sticky;
            top: 105px;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .pricing-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 8px;
            padding: 26px;
        }

        .pricing-header small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #777777;
            display: block;
            margin-bottom: 4px;
        }

        .price-big-text {
            font-size: 30px;
            font-weight: 800;
            color: #111111;
            margin-bottom: 8px;
        }

        .budget-hint {
            font-size: 12px;
            color: #666666;
            margin-bottom: 22px;
            display: block;
        }

        .book-now-btn {
            display: block;
            width: 100%;
            text-align: center;
            padding: 14px;
            background: #111111;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
            border-radius: 6px;
            border: 1px solid #111111;
            transition: 0.2s ease;
        }

        .book-now-btn:hover {
            background: #333333;
        }

        /* PROVIDER INFO CARD */
        .provider-profile-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 8px;
            padding: 24px;
        }

        .provider-head {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 16px;
        }

        .provider-avatar {
            width: 52px;
            height: 52px;
            aspect-ratio: 1 / 1;
            border-radius: 6px;
            object-fit: cover;
            border: 2px solid #eeeeee;
        }

        .provider-avatar-placeholder {
            width: 52px;
            height: 52px;
            aspect-ratio: 1 / 1;
            border-radius: 6px;
            background: #111111;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 18px;
        }

        .provider-name-box strong {
            font-size: 15px;
            color: #111111;
            display: block;
        }

        .provider-name-box span {
            font-size: 12px;
            color: #777777;
        }

        .provider-stats-list {
            font-size: 12px;
            color: #444444;
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 16px;
            border-top: 1px solid #eeeeee;
            padding-top: 14px;
        }

        .provider-bio-snippet {
            font-size: 12px;
            color: #666666;
            line-height: 1.5;
            margin-bottom: 16px;
        }

        .whatsapp-contact-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px;
            border: 1px solid #25d366;
            color: #128c7e;
            background: #f0fdf4;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            transition: 0.2s;
        }

        .whatsapp-contact-btn:hover {
            background: #25d366;
            color: #ffffff;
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

        @media (max-width: 950px) {
            .details-layout {
                grid-template-columns: 1fr;
            }
            .sidebar-sticky {
                position: static;
            }
            .cover-photo-wrap {
                aspect-ratio: 1 / 1;
                height: auto;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 20px;
            }
            .nav-links, .view-site-btn {
                display: none;
            }
            .mobile-toggle {
                display: inline-flex;
            }
        }

        /* VIDEO SHOWCASE & FULLSCREEN RESTORATION */
        .service-showcase-box {
            aspect-ratio: 1 / 1;
            background: #000000;
            border-radius: 8px;
            overflow: hidden;
            border: 1px solid #e5e5e5;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 6px rgba(0,0,0,0.06);
            position: relative;
        }

        .service-showcase-video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            background: #000000;
            display: block;
        }

        /* When full screen is opened, display in original aspect ratio (contain, not cropped square) */
        .service-showcase-video:fullscreen {
            object-fit: contain !important;
            width: 100% !important;
            height: 100% !important;
            background: #000000 !important;
        }

        .service-showcase-video:-webkit-full-screen {
            object-fit: contain !important;
            width: 100% !important;
            height: 100% !important;
            background: #000000 !important;
        }

        .service-showcase-video:-moz-full-screen {
            object-fit: contain !important;
            width: 100% !important;
            height: 100% !important;
            background: #000000 !important;
        }

        .service-showcase-video:-ms-fullscreen {
            object-fit: contain !important;
            width: 100% !important;
            height: 100% !important;
            background: #000000 !important;
        }
    </style>
</head>
<body>

<?php $active_nav = 'browse_services'; require_once __DIR__ . '/../includes/header_customer.php'; ?>

<main class="container">

    <div class="back-bar">
        <a href="browse_services.php" class="back-link">← Back to Services</a>
    </div>

    <div class="details-layout">

        <!-- LEFT COLUMN -->
        <div class="left-content">
            <?php if (!empty($service["image"]) && file_exists(dirname(__DIR__) . "/uploads/services/" . $service["image"])): ?>
                <div class="cover-photo-wrap">
                    <img src="<?php echo htmlspecialchars("../uploads/services/" . $service["image"]); ?>" alt="<?php echo htmlspecialchars($service["service_name"]); ?>">
                </div>
            <?php endif; ?>

            <span class="category-tag"><?php echo htmlspecialchars($service["category_name"]); ?></span>
            <h1 class="service-title-text"><?php echo htmlspecialchars($service["service_name"]); ?></h1>

            <div class="service-desc-box">
                <?php echo nl2br(htmlspecialchars($service["description"])); ?>
            </div>

            <!-- 3 SERVICE SHOWCASE VIDEOS -->
            <?php if (!empty($service_videos)): ?>
                <div class="portfolio-section" style="margin-bottom: 28px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                        <h3 style="font-size: 16px; font-weight: 800; color: #111; margin: 0; display:flex; align-items:center; gap:6px;"><span class="material-symbols-outlined icon-sm">videocam</span> Work Showcase Videos (<?php echo count($service_videos); ?>)</h3>
                        <span style="font-size: 11px; font-weight: 700; color: #666; background: #f5f5f5; border: 1px solid #e0e0e0; padding: 3px 8px; border-radius: 4px;">Square Clips</span>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 14px;">
                        <?php foreach ($service_videos as $vid): ?>
                            <div class="service-showcase-box">
                                <video 
                                    src="<?php echo htmlspecialchars("../uploads/services/videos/" . $vid["video_path"]); ?>" 
                                    controls 
                                    playsinline 
                                    preload="metadata" 
                                    class="service-showcase-video"
                                ></video>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- INSTAGRAM REEL -->
            <?php if (!empty($service["instagram_video_url"])): ?>
                <div class="instagram-reel-box">
                    <span><span class="material-symbols-outlined icon-sm" style="margin-right:4px;">videocam</span>Featured Instagram Reel / Work Sample</span>
                    <a href="<?php echo htmlspecialchars($service["instagram_video_url"]); ?>" target="_blank" rel="noopener noreferrer">Watch on Instagram <span class="material-symbols-outlined icon-xs" style="margin-left:2px;">arrow_outward</span></a>
                </div>
            <?php endif; ?>

            <!-- REVIEWS SECTION -->
            <div class="reviews-section">
                <div class="reviews-header">
                    <h3>Customer Reviews (<?php echo $total_reviews; ?>)</h3>
                    <?php if ($total_reviews > 0): ?>
                        <div class="rating-badge"><span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span><?php echo $avg_rating; ?> / 5</div>
                    <?php endif; ?>
                </div>

                <?php if ($total_reviews > 0): ?>
                    <?php foreach ($reviews as $rev): ?>
                        <div class="review-card">
                            <div class="review-meta">
                                <div>
                                    <span class="reviewer-name"><?php echo htmlspecialchars($rev["reviewer_name"]); ?></span>
                                    <span style="font-size:10px; font-weight:700; background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; padding:2px 6px; border-radius:3px; margin-left:6px; display:inline-flex; align-items:center; gap:2px;"><span class="material-symbols-outlined icon-xs">verified</span>Verified Client</span>
                                    <?php if (!empty($rev["created_at"])): ?>
                                        <span style="font-size:11px; color:#888888; margin-left:8px;"><?php echo date("M d, Y", strtotime($rev["created_at"])); ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="review-stars">
                                    <?php
                                    $rNum = (int)$rev["rating"];
                                    for ($si = 1; $si <= 5; $si++) {
                                        if ($si <= $rNum) {
                                            echo '<span class="material-symbols-outlined star-icon" style="font-size:15px;">star</span>';
                                        } else {
                                            echo '<span class="material-symbols-outlined star-icon-empty" style="font-size:15px;">star</span>';
                                        }
                                    }
                                    ?>
                                </span>
                            </div>
                            <p class="review-comment"><?php echo nl2br(htmlspecialchars($rev["comment"])); ?></p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="font-size:13px; color:#888;">No reviews yet for this service package. Be the first to book and share your experience!</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT SIDEBAR -->
        <aside class="sidebar-sticky">

            <!-- PRICE & BOOK CARD -->
            <div class="pricing-card">
                <div class="pricing-header">
                    <small>BUDGET & PRICING</small>
                    <div class="price-big-text"><?php echo htmlspecialchars($priceDisplay); ?></div>
                    <span class="budget-hint">Flexible package pricing depending on shoot scope.</span>
                </div>

                <a href="book_service.php?service_id=<?php echo (int)$service["id"]; ?>" class="book-now-btn">
                    Book This Service →
                </a>
            </div>

            <!-- PROVIDER BOOKED DATES NOTICE -->
            <?php if (!empty($provider_booked_dates)): ?>
                <div style="background:#ffffff; border:1px solid #fee2e2; border-radius:8px; padding:16px 18px; margin-bottom:20px; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                    <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.8px; color:#991b1b; display:flex; align-items:center; gap:6px; margin-bottom:6px;">
                        <span class="material-symbols-outlined icon-xs">calendar_today</span> Unavailable / Booked Dates
                    </div>
                    <p style="font-size:12px; color:#64748b; line-height:1.4; margin-bottom:10px;">
                        <strong><?php echo htmlspecialchars($service["provider_name"]); ?></strong> is already reserved on:
                    </p>
                    <div style="display:flex; flex-wrap:wrap; gap:6px; margin-bottom:12px;">
                        <?php foreach ($provider_booked_dates as $bDate): ?>
                            <span style="font-size:11px; font-weight:700; background:#fee2e2; color:#991b1b; padding:4px 8px; border-radius:4px; display:inline-flex; align-items:center; gap:4px;">
                                <span class="material-symbols-outlined icon-xs">cancel</span> <?php echo date("D, M d, Y", strtotime($bDate)); ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                    <div style="border-top:1px dashed #fecaca; padding-top:10px; font-size:12px; color:#334155;">
                        <span>Need coverage on these dates?</span><br>
                        <a href="browse_services.php<?php echo !empty($service['category_id']) ? '?category=' . (int)$service['category_id'] : ''; ?>" style="color:#065f46; font-weight:700; text-decoration:underline; display:inline-block; margin-top:4px;">
                            Try other providers in <?php echo htmlspecialchars($service["category_name"] ?? "this category"); ?> →
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- CREATIVE PROFESSIONAL CARD -->
            <div class="provider-profile-card">
                <div class="provider-head">
                    <?php if (!empty($service["profile_image"]) && file_exists(dirname(__DIR__) . "/uploads/profiles/" . $service["profile_image"])): ?>
                        <img src="<?php echo htmlspecialchars("../uploads/profiles/" . $service["profile_image"]); ?>" alt="<?php echo htmlspecialchars($service["provider_name"]); ?>" class="provider-avatar">
                    <?php else: ?>
                        <div class="provider-avatar-placeholder">
                            <?php echo strtoupper(substr($service["provider_name"], 0, 1)); ?>
                        </div>
                    <?php endif; ?>

                    <div class="provider-name-box">
                        <strong><?php echo htmlspecialchars($service["provider_name"]); ?></strong>
                        <span><?php echo htmlspecialchars($service["profession"] !== "" ? $service["profession"] : "Verified Professional"); ?></span>
                    </div>
                </div>

                <div class="provider-stats-list">
                    <?php if (!empty($service["location"])): ?>
                        <div><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">location_on</span> Location: <strong><?php echo htmlspecialchars($service["location"]); ?></strong></div>
                    <?php endif; ?>
                    <?php if (!empty($service["experience"])): ?>
                        <div><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">work</span> Experience: <strong><?php echo (int)$service["experience"]; ?> years</strong></div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($service["bio"])): ?>
                    <p class="provider-bio-snippet">
                        "<?php echo htmlspecialchars($service["bio"]); ?>"
                    </p>
                <?php endif; ?>

                <?php if (!empty($service["whatsapp_number"])): ?>
                    <?php
                    $clean_wa = preg_replace('/[^0-9]/', '', $service["whatsapp_number"]);
                    ?>
                    <a href="https://wa.me/<?php echo $clean_wa; ?>?text=Hi%20<?php echo urlencode($service["provider_name"]); ?>%2C%20I%20saw%20your%20listing%20on%20CaptureHub%3A%20<?php echo urlencode($service["service_name"]); ?>" target="_blank" class="whatsapp-contact-btn">
                        <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">chat</span> Chat on WhatsApp
                    </a>
                <?php endif; ?>
            </div>

        </aside>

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
        }

        // Fullscreen Aspect Ratio Handler: restore original dimensions on fullscreen
        const showcaseVideos = document.querySelectorAll('.service-showcase-video');
        showcaseVideos.forEach(function(video) {
            const updateAspectRatio = function() {
                const isFullscreen = (
                    document.fullscreenElement === video ||
                    document.webkitFullscreenElement === video ||
                    document.mozFullScreenElement === video ||
                    document.msFullscreenElement === video
                );
                if (isFullscreen) {
                    video.style.objectFit = 'contain';
                } else {
                    video.style.objectFit = 'cover';
                }
            };

            document.addEventListener('fullscreenchange', updateAspectRatio);
            document.addEventListener('webkitfullscreenchange', updateAspectRatio);
            document.addEventListener('mozfullscreenchange', updateAspectRatio);
            document.addEventListener('MSFullscreenChange', updateAspectRatio);

            // Safari on iOS
            video.addEventListener('webkitbeginfullscreen', function() { video.style.objectFit = 'contain'; });
            video.addEventListener('webkitendfullscreen', function() { video.style.objectFit = 'cover'; });
        });
    });
</script>

</body>
</html>