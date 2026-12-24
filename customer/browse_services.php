<?php
session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
require_once __DIR__ . "/../config/database.php";

/* =========================================================
   CHECK LOGIN (CUSTOMER ONLY)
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
   GET FILTER VALUES (NORMAL SEARCH + CATEGORY)
========================================================= */
$search = isset($_GET["search"]) ? trim($_GET["search"]) : "";
$category_filter = isset($_GET["category"]) ? intval($_GET["category"]) : 0;

/* =========================================================
   GET SELECTED CATEGORY (IF FILTERED)
========================================================= */
$selected_category = null;
if ($category_filter > 0) {
    $cat_stmt = mysqli_prepare($conn, "SELECT id, name, description, image FROM categories WHERE id = ? AND status = 'active' LIMIT 1");
    mysqli_stmt_bind_param($cat_stmt, "i", $category_filter);
    mysqli_stmt_execute($cat_stmt);
    $cat_res = mysqli_stmt_get_result($cat_stmt);
    $selected_category = mysqli_fetch_assoc($cat_res);
    mysqli_stmt_close($cat_stmt);
}

/* =========================================================
   BASE SERVICE QUERY
========================================================= */
$sql = "
    SELECT
        services.id,
        services.service_name,
        services.description,
        services.image,
        services.price,
        services.min_price,
        services.max_price,
        services.status,
        services.created_at,
        categories.name AS category_name,
        provider_profiles.user_id,
        provider_profiles.profession,
        provider_profiles.bio,
        provider_profiles.location,
        provider_profiles.experience,
        provider_profiles.profile_image,
        provider_profiles.whatsapp_number,
        users.name AS provider_name,
        COALESCE(review_summary.average_rating, 0) AS average_rating,
        COALESCE(review_summary.review_count, 0) AS review_count
    FROM services
    INNER JOIN provider_profiles ON services.provider_id = provider_profiles.id
    INNER JOIN users ON provider_profiles.user_id = users.id
    INNER JOIN categories ON services.category_id = categories.id
    LEFT JOIN (
        SELECT
            bookings.service_id,
            AVG(reviews.rating) AS average_rating,
            COUNT(reviews.id) AS review_count
        FROM reviews
        INNER JOIN bookings ON reviews.booking_id = bookings.id
        GROUP BY bookings.service_id
    ) AS review_summary ON services.id = review_summary.service_id
    WHERE services.status = 'active'
    AND users.status = 'active'
";

if ($category_filter > 0) {
    $sql .= " AND services.category_id = " . (int)$category_filter;
}

if ($search !== "") {
    $safe_search = mysqli_real_escape_string($conn, $search);
    $sql .= " AND (
        services.service_name LIKE '%$safe_search%'
        OR services.description LIKE '%$safe_search%'
        OR provider_profiles.profession LIKE '%$safe_search%'
        OR users.name LIKE '%$safe_search%'
        OR categories.name LIKE '%$safe_search%'
    )";
}

$sql .= " ORDER BY services.id DESC";
$result = mysqli_query($conn, $sql);
$services_list = [];
$services_json = [];

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $services_list[] = $row;
    }
}

// Pre-fetch service showcase videos
$service_ids = array_column($services_list, 'id');
$service_videos_map = [];
if (!empty($service_ids)) {
    $ids_str = implode(',', array_map('intval', $service_ids));
    $v_res = mysqli_query($conn, "SELECT id, service_id, video_path, title FROM service_videos WHERE service_id IN ($ids_str) ORDER BY id ASC");
    if ($v_res) {
        while ($v = mysqli_fetch_assoc($v_res)) {
            if (!empty($v['video_path'])) {
                $service_videos_map[$v['service_id']][] = [
                    'id' => (int)$v['id'],
                    'video_path' => $v['video_path'],
                    'video_url' => '../uploads/services/videos/' . $v['video_path'],
                    'title' => !empty($v['title']) ? $v['title'] : 'Showcase Video'
                ];
            }
        }
    }
}

foreach ($services_list as &$srvItem) {
    $sId = (int)$srvItem['id'];
    $srvVideos = $service_videos_map[$sId] ?? [];
    $srvItem['videos'] = $srvVideos;
    $minP = !empty($srvItem['min_price']) ? (float)$srvItem['min_price'] : (float)$srvItem['price'];
    $maxP = !empty($srvItem['max_price']) ? (float)$srvItem['max_price'] : $minP;
    
    $services_json[$sId] = [
        'id' => $sId,
        'service_name' => $srvItem['service_name'],
        'description' => $srvItem['description'],
        'image' => !empty($srvItem['image']) ? '../uploads/services/' . $srvItem['image'] : '',
        'price' => (float)$srvItem['price'],
        'min_price' => $minP,
        'max_price' => $maxP,
        'category_name' => $srvItem['category_name'],
        'provider_name' => $srvItem['provider_name'],
        'profession' => !empty($srvItem['profession']) ? $srvItem['profession'] : 'Creative Specialist',
        'profile_image' => !empty($srvItem['profile_image']) ? '../uploads/profiles/' . $srvItem['profile_image'] : '',
        'location' => !empty($srvItem['location']) ? $srvItem['location'] : 'India',
        'experience' => (int)($srvItem['experience'] ?? 0),
        'whatsapp_number' => preg_replace('/[^0-9]/', '', trim($srvItem['whatsapp_number'] ?? '')),
        'average_rating' => (float)$srvItem['average_rating'],
        'review_count' => (int)$srvItem['review_count'],
        'videos' => $srvVideos
    ];
}
unset($srvItem);

/* =========================================================
   COLLECT AUTOCOMPLETE SEARCH KEYWORDS
========================================================= */
$sugg_browse = [];
$b_sugg_res = mysqli_query($conn, "
    SELECT DISTINCT 
        s.service_name,
        c.name AS category_name,
        u.name AS provider_name,
        pp.profession,
        pp.location
    FROM services s
    INNER JOIN provider_profiles pp ON s.provider_id = pp.id
    INNER JOIN users u ON pp.user_id = u.id
    INNER JOIN categories c ON s.category_id = c.id
    WHERE s.status = 'active' AND u.status = 'active'
    LIMIT 250
");
if ($b_sugg_res) {
    while ($row = mysqli_fetch_assoc($b_sugg_res)) {
        if (!empty($row['service_name'])) $sugg_browse[] = ['label' => $row['service_name'], 'type' => 'Service'];
        if (!empty($row['category_name'])) $sugg_browse[] = ['label' => $row['category_name'], 'type' => 'Category'];
        if (!empty($row['provider_name'])) $sugg_browse[] = ['label' => $row['provider_name'], 'type' => 'Provider'];
        if (!empty($row['profession'])) $sugg_browse[] = ['label' => $row['profession'], 'type' => 'Profession'];
        if (!empty($row['location'])) $sugg_browse[] = ['label' => $row['location'], 'type' => 'City'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Find Services | Customer Portal | CaptureHub</title>

    <meta name="description" content="Explore verified photography, videography, and editing services on CaptureHub.">

    <!-- Google Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap">
    <!-- Lenis Smooth Scroll CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="../assets/theme.css?v=2.5.0">
    <script src="../assets/theme.js"></script>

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
            background: #f8fafc;
            color: #111111;
            line-height: 1.5;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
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
            padding: 0 24px;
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

        /* PAGE HERO */
        .hero {
            padding: 40px 0 20px;
            text-align: center;
        }

        .hero h1 {
            font-size: clamp(28px, 3.5vw, 40px);
            font-weight: 800;
            letter-spacing: -1px;
            color: #111111;
            margin-bottom: 8px;
        }

        .hero p {
            font-size: 15px;
            color: #64748b;
            max-width: 540px;
            margin: 0 auto;
        }

        /* SELECTED CATEGORY BANNER */
        .selected-category {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 24px 28px;
            margin: 20px auto 30px;
            max-width: 860px;
            display: flex;
            align-items: center;
            gap: 24px;
        }

        .selected-category-image-wrap {
            width: 110px;
            height: 110px;
            aspect-ratio: 1 / 1;
            border-radius: 8px;
            overflow: hidden;
            flex-shrink: 0;
            background: #f1f5f9;
        }

        .selected-category-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .selected-category-content small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #2563eb;
            display: block;
            margin-bottom: 4px;
        }

        .selected-category-content h2 {
            font-size: 22px;
            font-weight: 800;
            color: #111111;
            margin-bottom: 6px;
        }

        .selected-category-content p {
            font-size: 13.5px;
            color: #64748b;
            line-height: 1.5;
            margin-bottom: 12px;
        }

        .btn-view-all-cats {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border: 1px solid #111111;
            border-radius: 6px;
            background: #111111;
            color: #ffffff;
            font-size: 12px;
            font-weight: 700;
            transition: 0.2s ease;
        }

        .btn-view-all-cats:hover {
            background: #333333;
        }

        /* NORMAL SEARCH BAR (ONLY SEARCH BAR & SEARCH BUTTON) */
        .search-box {
            margin: 15px 0 35px;
        }

        .normal-search-form {
            display: flex;
            align-items: center;
            max-width: 680px;
            margin: 0 auto;
            gap: 10px;
        }

        .search-input-wrap {
            flex: 1;
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            min-width: 0;
        }

        .search-icon-symbol {
            position: absolute;
            left: 16px;
            font-size: 16px;
            color: #94a3b8;
            pointer-events: none;
        }

        .normal-search-input {
            width: 100%;
            height: 48px;
            padding: 0 42px 0 46px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            font-size: 14px;
            background: #ffffff;
            color: #111111;
            outline: none;
            box-sizing: border-box;
            transition: 0.2s ease;
        }

        .normal-search-input:focus {
            border-color: #111111;
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.05);
        }

        .search-clear-cross {
            position: absolute;
            right: 14px;
            font-size: 14px;
            color: #94a3b8;
            text-decoration: none;
            padding: 4px;
            font-weight: 700;
        }

        .search-clear-cross:hover {
            color: #111111;
        }

        .normal-search-btn {
            height: 48px;
            padding: 0 28px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 9px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s ease, transform 0.15s;
            white-space: nowrap;
        }

        .normal-search-btn:hover {
            background: #333333;
            transform: translateY(-1px);
        }

        .search-active-pill {
            text-align: center;
            margin-top: 12px;
            font-size: 13px;
            color: #64748b;
        }

        .search-active-pill a {
            color: #dc2626;
            font-weight: 700;
            margin-left: 6px;
            text-decoration: underline;
        }

        /* RESULTS HEADER */
        .results-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 22px;
        }

        .result-title {
            font-size: 22px;
            font-weight: 800;
            color: #111111;
            letter-spacing: -0.5px;
        }

        .result-count {
            color: #64748b;
            font-size: 13px;
            font-weight: 600;
        }

        /* 3X3 SERVICES GRID (CARDS SAME SIZE) */
        .services-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-bottom: 60px;
        }

        .service-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            height: 100%;
            cursor: pointer;
            transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
        }

        .service-card:hover {
            transform: translateY(-4px);
            border-color: #111111;
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08);
        }

        .service-image-box {
            width: 100%;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            position: relative;
            background: #f1f5f9;
        }

        .service-image {
            width: 100%;
            height: 100%;
            aspect-ratio: 1 / 1;
            object-fit: cover;
            display: block;
            transition: transform 0.35s ease;
        }

        .service-card:hover .service-image {
            transform: scale(1.04);
        }

        .service-image-placeholder {
            width: 100%;
            height: 100%;
            aspect-ratio: 1 / 1;
            background: #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            font-size: 13px;
        }

        .category-chip {
            position: absolute;
            top: 12px;
            left: 12px;
            background: rgba(17, 17, 17, 0.85);
            color: #ffffff;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            backdrop-filter: blur(4px);
        }

        .card-content {
            padding: 20px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .service-card-title {
            font-size: 16px;
            font-weight: 800;
            color: #111111;
            margin-bottom: 10px;
            height: 42px;
            line-height: 1.3;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .provider-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
            height: 38px;
        }

        .provider-photo {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid #e2e8f0;
            flex-shrink: 0;
        }

        .provider-photo-placeholder {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            flex-shrink: 0;
        }

        .provider-info-text .provider {
            font-size: 13px;
            font-weight: 700;
            color: #111111;
            margin: 0;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .provider-info-text .profession {
            font-size: 11px;
            font-weight: 600;
            color: #2563eb;
            margin: 2px 0 0;
            text-transform: capitalize;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .rating {
            display: flex;
            align-items: center;
            gap: 4px;
            font-size: 12px;
            color: #d97706;
            font-weight: 700;
            margin-bottom: 8px;
            height: 18px;
        }

        .rating-count {
            color: #888888;
            font-weight: 500;
        }

        .no-rating {
            color: #888888;
            font-size: 11px;
            font-weight: 600;
        }

        /* CLAMPED DESCRIPTION TO KEEP CARDS EXACT SAME SIZE */
        .description {
            color: #666666;
            font-size: 12.5px;
            line-height: 1.45;
            margin: 4px 0 10px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-overflow: ellipsis;
            height: 36px;
        }

        .service-chips-row {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 11.5px;
            color: #64748b;
            margin-bottom: 12px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            height: 18px;
        }

        .price {
            font-size: 18px;
            font-weight: 800;
            color: #111111;
            margin: 0 0 14px;
        }

        /* ACTIONS: [WhatsApp] [View Details] IN 1 LINE */
        .actions {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: auto;
            width: 100%;
        }

        .whatsapp-btn, .details-btn {
            flex: 1 1 50%;
            height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: 0.2s ease;
            white-space: nowrap;
            box-sizing: border-box;
            border: 1px solid #111111;
        }

        .whatsapp-btn {
            background: #25d366;
            color: #ffffff;
            border-color: #25d366;
        }

        .whatsapp-btn:hover:not(:disabled) {
            background: #1ea952;
            border-color: #1ea952;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(37, 211, 102, 0.25);
        }

        .whatsapp-disabled {
            opacity: 0.4;
            cursor: not-allowed;
            border-color: #cbd5e1;
            background: #cbd5e1;
            color: #64748b;
        }

        .details-btn {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }

        .details-btn:hover {
            background: #ffffff;
            color: #111111;
            border-color: #111111;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .empty-services {
            grid-column: 1 / -1;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 60px 20px;
            text-align: center;
            color: #64748b;
            margin-bottom: 60px;
        }

        .empty-services h3 {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 6px;
        }

        /* POP-UP MODAL (LIKE PROVIDER PANEL) */
        .service-modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, 0.65);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            overscroll-behavior: contain;
        }

        .service-modal-overlay.active {
            display: flex;
            animation: modalFadeIn 0.2s ease-out;
        }

        .service-modal-frame {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            width: 100%;
            max-width: 620px;
            max-height: 88vh;
            height: auto;
            display: flex;
            flex-direction: column;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            animation: modalScaleUp 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            overscroll-behavior: contain;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes modalScaleUp {
            from { opacity: 0; transform: scale(0.95); }
            to { opacity: 1; transform: scale(1); }
        }

        .modal-frame-header {
            padding: 16px 22px;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #ffffff;
        }

        .modal-frame-header h3 {
            font-size: 16px;
            font-weight: 800;
            color: #111111;
            margin: 0;
        }

        .modal-close-btn {
            background: none;
            border: none;
            font-size: 22px;
            line-height: 1;
            color: #888888;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 6px;
            transition: 0.2s ease;
        }

        .modal-close-btn:hover {
            color: #111111;
            background: #f4f4f4;
        }

        .modal-frame-body {
            padding: 22px;
            overflow-y: auto !important;
            overflow-x: hidden;
            flex: 1 1 auto;
            min-height: 0;
            max-height: calc(88vh - 135px);
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .modal-frame-body::-webkit-scrollbar {
            width: 6px;
        }
        .modal-frame-body::-webkit-scrollbar-track {
            background: transparent;
        }
        .modal-frame-body::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }
        .modal-frame-body::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        .modal-category-badge {
            display: inline-block;
            background: #111111;
            color: #ffffff;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
        }

        .modal-pro-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 16px;
            gap: 12px;
            flex-wrap: wrap;
        }

        .modal-pro-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .modal-pro-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid #cbd5e1;
        }

        .modal-pro-avatar-placeholder {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: #1e293b;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            font-weight: 700;
        }

        .modal-price-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modal-desc-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 16px 18px;
        }

        .modal-desc-box h4 {
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #64748b;
            margin-bottom: 8px;
        }

        .modal-desc-text {
            font-size: 13.5px;
            line-height: 1.65;
            color: #334155;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .modal-frame-footer {
            padding: 14px 22px;
            border-top: 1px solid #eeeeee;
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
        }

        .modal-btn {
            padding: 10px 18px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: 0.2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border: 1px solid transparent;
        }

        .modal-btn-book,
        .btn-modal-book {
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
        }
        .modal-btn-book:hover,
        .btn-modal-book:hover {
            background: #ffffff;
            color: #111111;
            border-color: #111111;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
        }

        .modal-btn-wa,
        .btn-modal-wa {
            background: #25d366;
            color: #ffffff;
            border: 1px solid #25d366;
        }
        .modal-btn-wa:hover,
        .btn-modal-wa:hover {
            background: #1ea952;
            color: #ffffff;
            border-color: #1ea952;
            box-shadow: 0 4px 14px rgba(37, 211, 102, 0.25);
        }

        .modal-btn-close {
            background: #ffffff;
            color: #666666;
            border-color: #dddddd;
        }
        .modal-btn-close:hover {
            color: #111111;
            border-color: #111111;
        }

        /* SINGLE LINE DASHBOARD FOOTER */
        footer {
            margin-top: auto;
            background: #ffffff;
            border-top: 1px solid #eeeeee;
            padding: 22px 0;
            text-align: center;
            font-size: 12px;
            color: #888888;
        }

        /* VIDEO MODAL STYLES */
        .vmodal-tab-btn {
            padding: 6px 12px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            transition: 0.15s ease;
        }
        .vmodal-tab-btn.active {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }
        html.dark-theme .vmodal-tab-btn {
            background: #1e293b;
            color: #e2e8f0;
            border-color: #334155;
        }
        html.dark-theme .vmodal-tab-btn.active {
            background: #ffffff;
            color: #0f172a;
            border-color: #ffffff;
        }

        /* RESPONSIVE */
        @media (min-width: 651px) and (max-width: 1024px) {
            .services-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 18px !important;
            }
        }

        @media (max-width: 650px) {
            .services-grid {
                grid-template-columns: minmax(0, 1fr) !important;
                gap: 16px !important;
                margin-bottom: 40px;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 16px !important;
            }

            .nav-links, .view-site-btn {
                display: none;
            }

            .mobile-toggle {
                display: inline-flex;
            }

            .selected-category {
                flex-direction: column;
                text-align: center;
                padding: 18px 16px;
                gap: 14px;
            }

            .normal-search-form {
                flex-direction: column;
            }

            .normal-search-btn {
                width: 100%;
                justify-content: center;
            }

            .service-modal-overlay {
                padding: 10px;
            }

            .service-modal-frame {
                max-height: 92vh;
            }

            .modal-frame-footer {
                flex-direction: column-reverse;
                align-items: stretch;
                padding: 12px 16px;
                gap: 8px;
            }

            .modal-btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'browse_services'; require_once __DIR__ . '/../includes/header_customer.php'; ?>

<main class="container">

    <!-- HERO -->
    <section class="hero">
        <h1>Find the right professional</h1>
        <p>Discover photographers, videographers and editors on CaptureHub.</p>
    </section>

    <!-- SELECTED CATEGORY (IF FILTERED) -->
    <?php if ($category_filter > 0 && !empty($selected_category)): ?>
        <section class="selected-category">
            <?php if (!empty($selected_category["image"])): ?>
                <div class="selected-category-image-wrap">
                    <img
                        src="../uploads/categories/<?php echo htmlspecialchars($selected_category["image"]); ?>"
                        alt="<?php echo htmlspecialchars($selected_category["name"]); ?>"
                        class="selected-category-image"
                    >
                </div>
            <?php endif; ?>

            <div class="selected-category-content">
                <small>SELECTED CATEGORY</small>
                <h2><?php echo htmlspecialchars($selected_category["name"]); ?></h2>
                <?php if (!empty($selected_category["description"])): ?>
                    <p><?php echo htmlspecialchars($selected_category["description"]); ?></p>
                <?php endif; ?>
                <div>
                    <a href="categories.php" class="btn-view-all-cats">
                        ← View All Categories
                    </a>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <!-- NORMAL SEARCH BAR (ONLY INPUT & SEARCH BUTTON) -->
    <section class="search-box">
        <form method="GET" class="normal-search-form">
            <?php if ($category_filter > 0): ?>
                <input type="hidden" name="category" value="<?php echo (int)$category_filter; ?>">
            <?php endif; ?>

            <div class="search-input-wrap">
                <span class="material-symbols-outlined search-icon-symbol icon-sm">search</span>
                <input
                    type="text"
                    name="search"
                    class="normal-search-input"
                    placeholder="Search services, keywords, or creative professionals..."
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
                <?php if ($search !== ""): ?>
                    <a href="browse_services.php<?php echo $category_filter > 0 ? '?category=' . (int)$category_filter : ''; ?>" class="search-clear-cross" title="Clear search"><span class="material-symbols-outlined icon-xs">close</span></a>
                <?php endif; ?>
            </div>

            <button type="submit" class="normal-search-btn">
                Search
            </button>
        </form>

        <?php if ($search !== ""): ?>
            <div class="search-active-pill">
                Showing search results for "<strong><?php echo htmlspecialchars($search); ?></strong>"
                <a href="browse_services.php<?php echo $category_filter > 0 ? '?category=' . (int)$category_filter : ''; ?>">Clear</a>
            </div>
        <?php endif; ?>
    </section>

    <!-- RESULTS HEADER -->
    <div class="results-header">
        <h2 class="result-title">Available Services</h2>
        <span class="result-count"><?php echo count($services_list); ?> service<?php echo count($services_list) == 1 ? '' : 's'; ?> found</span>
    </div>

    <!-- SERVICES 3X3 GRID -->
    <?php if (!empty($services_list)): ?>
        <div class="services-grid">
            <?php foreach ($services_list as $service): ?>
                <?php
                $waNum = preg_replace('/[^0-9]/', '', trim($service["whatsapp_number"] ?? ''));
                $minP = !empty($service["min_price"]) ? (float)$service["min_price"] : (float)$service["price"];
                $maxP = !empty($service["max_price"]) ? (float)$service["max_price"] : $minP;
                $priceLabel = ($minP != $maxP && $maxP > $minP)
                    ? ("₹" . number_format($minP, 0) . " - ₹" . number_format($maxP, 0))
                    : ("₹" . number_format($minP, 0));
                ?>
                <article class="service-card" onclick="openServiceModal(<?php echo (int)$service['id']; ?>);">
                    <!-- 1:1 SERVICE IMAGE -->
                    <div class="service-image-box">
                        <?php if (!empty($service["image"])): ?>
                            <img
                                src="../uploads/services/<?php echo htmlspecialchars($service["image"]); ?>"
                                alt="<?php echo htmlspecialchars($service["service_name"]); ?>"
                                class="service-image"
                                loading="lazy"
                            >
                        <?php else: ?>
                            <div class="service-image-placeholder">
                                No Image Available
                            </div>
                        <?php endif; ?>
                        <span class="category-chip"><?php echo htmlspecialchars($service["category_name"]); ?></span>
                    </div>

                    <!-- CARD CONTENT (UNIFORM HEIGHT) -->
                    <div class="card-content">
                        <!-- TITLE (2 LINES MAX) -->
                        <h2 class="service-card-title" title="<?php echo htmlspecialchars($service["service_name"]); ?>">
                            <?php echo htmlspecialchars($service["service_name"]); ?>
                        </h2>

                        <!-- PROVIDER -->
                        <div class="provider-header">
                            <?php if (!empty($service["profile_image"])): ?>
                                <img
                                    src="../uploads/profiles/<?php echo htmlspecialchars($service["profile_image"]); ?>"
                                    alt="<?php echo htmlspecialchars($service["provider_name"]); ?>"
                                    class="provider-photo"
                                    loading="lazy"
                                >
                            <?php else: ?>
                                <div class="provider-photo-placeholder"><span class="material-symbols-outlined icon-md">person</span></div>
                            <?php endif; ?>

                            <div class="provider-info-text">
                                <p class="provider"><?php echo htmlspecialchars($service["provider_name"]); ?></p>
                                <p class="profession"><?php echo htmlspecialchars(!empty($service["profession"]) ? $service["profession"] : "Creative Specialist"); ?></p>
                            </div>
                        </div>

                        <!-- RATING -->
                        <div class="rating">
                            <?php if ((int)$service["review_count"] > 0): ?>
                                <span><span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span><?php echo number_format((float)$service["average_rating"], 1); ?></span>
                                <span class="rating-count">(<?php echo (int)$service["review_count"]; ?>)</span>
                            <?php else: ?>
                                <span class="no-rating"><span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span>Top Rated Talent</span>
                            <?php endif; ?>
                        </div>

                        <!-- CLAMPED DESCRIPTION (KEEPS CARDS SAME SIZE) -->
                        <p class="description">
                            <?php echo htmlspecialchars($service["description"]); ?>
                        </p>

                        <!-- LOCATION & EXPERIENCE -->
                        <div class="service-chips-row">
                            <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">location_on</span><?php echo htmlspecialchars(!empty($service["location"]) ? $service["location"] : "India"); ?></span>
                            <?php if (!empty($service["experience"]) && (int)$service["experience"] > 0): ?>
                                <span>•</span>
                                <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">work</span><?php echo (int)$service["experience"]; ?> yrs exp</span>
                            <?php endif; ?>
                        </div>

                        <!-- PRICE -->
                        <div class="price">
                            <?php echo $priceLabel; ?>
                        </div>

                        <!-- ACTIONS: 1 UPPER FULL-WIDTH [View Details], 2 LOWER SIDE-BY-SIDE [View Video] [WhatsApp] -->
                        <div class="card-actions-grid">
                            <!-- ROW 1: VIEW DETAILS (100% FULL WIDTH) -->
                            <button
                                type="button"
                                class="btn-card-primary btn-view-details"
                                onclick="event.stopPropagation(); openServiceModal(<?php echo (int)$service['id']; ?>);"
                            >
                                View Details
                            </button>

                            <!-- ROW 2 LEFT: VIEW VIDEO (50% WIDTH) -->
                            <button
                                type="button"
                                class="btn-card-primary btn-view-video"
                                onclick="event.stopPropagation(); openVideoModal(<?php echo (int)$service['id']; ?>);"
                            >
                                <span class="material-symbols-outlined icon-xs" style="margin-right:4px;">videocam</span>View Video
                            </button>

                            <!-- ROW 2 RIGHT: WHATSAPP (50% WIDTH) -->
                            <?php if (!empty($waNum)): ?>
                                <a
                                    href="https://wa.me/<?php echo htmlspecialchars($waNum); ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn-card-wa"
                                    onclick="event.stopPropagation();"
                                >
                                    WhatsApp
                                </a>
                            <?php else: ?>
                                <button
                                    type="button"
                                    class="btn-card-wa btn-card-wa-disabled"
                                    disabled
                                    onclick="event.stopPropagation();"
                                    title="WhatsApp contact not provided"
                                >
                                    WhatsApp
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-services">
            <h3>No services found</h3>
            <p>Try searching with different keywords or browse all categories.</p>
        </div>
    <?php endif; ?>

</main>

<!-- SINGLE LINE DASHBOARD FOOTER -->
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<!-- SQUARE FRAME SERVICE POP-UP MODAL (LIKE PROVIDER PANEL) -->
<div class="service-modal-overlay" id="serviceModalOverlay" onclick="closeServiceModal(event)">
    <div class="service-modal-frame" id="serviceModalFrame">
        <div class="modal-frame-header">
            <button type="button" class="modal-close-btn" onclick="closeServiceModal()" aria-label="Close modal"><span class="material-symbols-outlined icon-sm">close</span></button>
            <h3>Service Details</h3>
        </div>

        <div class="modal-frame-body" id="serviceModalBody" data-lenis-prevent>
            <!-- CATEGORY BADGE -->
            <div>
                <span class="modal-category-badge" id="mCategoryBadge" style="position: static; display: inline-block;">Category</span>
            </div>

            <!-- TITLE -->
            <h2 id="mServiceTitle" style="font-size: 20px; font-weight: 800; color: #111111; line-height: 1.3; margin-top: -4px;">Service Name</h2>

            <!-- PROVIDER INFO CARD -->
            <div class="modal-pro-card">
                <div class="modal-pro-left">
                    <img id="mProAvatar" src="" alt="" class="modal-pro-avatar" style="display:none;">
                    <div id="mProAvatarPh" class="modal-pro-avatar-placeholder"><span class="material-symbols-outlined icon-md">person</span></div>
                    <div>
                        <h4 id="mProviderName" style="font-size: 14px; font-weight: 800; color: #111111; margin: 0;">Provider Name</h4>
                        <div id="mProviderProf" style="font-size: 12px; font-weight: 600; color: #2563eb; margin-top: 2px;">Profession</div>
                    </div>
                </div>
                <div>
                    <div id="mRating" style="font-size: 13px; font-weight: 700; color: #d97706; text-align: right;"><span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span><span id="mRatingTxt">5.0</span></div>
                    <div style="font-size: 11.5px; color: #64748b; margin-top: 2px;">
                        <span id="mProviderLoc"><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">location_on</span>Location</span>
                        <span id="mProviderExp"></span>
                    </div>
                </div>
            </div>

            <!-- PRICE BUDGET RANGE -->
            <div class="modal-price-box">
                <div>
                    <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px;">Estimated Budget Range</span>
                    <div id="mPriceVal" style="font-size: 20px; font-weight: 800; color: #111111; margin-top: 2px;">₹0</div>
                </div>
                <div style="font-size: 11.5px; color: #059669; font-weight: 700; background: #ecfdf5; padding: 4px 10px; border-radius: 6px;">
                    <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">check_circle</span>Direct 40% Advance Settlement
                </div>
            </div>

            <!-- FULL DESCRIPTION (UNCUT & SCROLLABLE) -->
            <div class="modal-desc-box">
                <h4>About This Service & Deliverables</h4>
                <div class="modal-desc-text" id="mFullDesc">Full description goes here...</div>
            </div>

            <!-- WORK SHOWCASE VIDEOS (EMBEDDED PREVIEW) -->
            <div id="mVideoSection" style="display:none; margin-top: 14px; padding-top: 14px; border-top: 1px solid #f1f5f9;">
                <h4 style="font-size: 13px; font-weight: 800; color: #111111; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; display:flex; align-items:center; gap:6px;">
                    <span class="material-symbols-outlined icon-xs" style="color:#2563eb;">videocam</span> Showcase Videos
                </h4>
                <div id="mVideoClips" style="display: flex; gap: 10px; overflow-x: auto; padding-bottom: 6px;"></div>
            </div>
        </div>

        <div class="modal-frame-footer">
            <a href="#" class="btn-modal-wa" id="mWaBtn" target="_blank" rel="noopener noreferrer">
                <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">chat</span>WhatsApp
            </a>
            <a href="#" class="btn-modal-book" id="mBookBtn">
                Book & Request Quote →
            </a>
        </div>
    </div>
</div>

<!-- SQUARE FRAME SERVICE SHOWCASE VIDEO POP-UP MODAL -->
<div class="service-modal-overlay" id="serviceVideoModalOverlay" onclick="closeVideoModal(event)">
    <div class="service-modal-frame" id="serviceVideoModalFrame" style="max-width: 640px;">
        <div class="modal-frame-header">
            <button type="button" class="modal-close-btn" onclick="closeVideoModal()" aria-label="Close video player"><span class="material-symbols-outlined icon-sm">close</span></button>
            <h3 style="display:flex; align-items:center; gap:6px; font-size:15px; font-weight:800; margin:0;">
                <span class="material-symbols-outlined icon-sm" style="color:#2563eb;">videocam</span>
                <span id="vModalServiceTitle" style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:420px;">Showcase Video</span>
            </h3>
        </div>

        <div class="modal-frame-body" id="serviceVideoModalBody" data-lenis-prevent style="padding: 16px; background:#fafafa;">
            <!-- VIDEO PLAYER CONTAINER -->
            <div id="vPlayerWrap" style="width:100%; background:#000; border-radius:8px; overflow:hidden;">
                <video id="serviceVideoPlayer" controls playsinline preload="auto" style="width:100%; max-height:55vh; background:#000; display:block; border-radius:8px;"></video>
            </div>

            <!-- MULTIPLE VIDEO CLIPS TABS -->
            <div id="vModalTabs" style="display:none; gap:8px; overflow-x:auto; padding:6px 0;"></div>

            <!-- EMPTY VIDEO PLACEHOLDER -->
            <div id="vModalEmpty" style="display:none; padding:36px 16px; text-align:center; background:#ffffff; border:1px dashed #cbd5e1; border-radius:8px;">
                <span class="material-symbols-outlined" style="font-size:38px; color:#94a3b8; margin-bottom:8px;">videocam_off</span>
                <h4 style="font-size:14px; font-weight:800; color:#1e293b; margin-bottom:4px;">No Showcase Video Available</h4>
                <p style="font-size:12px; color:#64748b; margin:0;">The creative professional hasn't uploaded a video clip for this service yet.</p>
            </div>
        </div>

        <div class="modal-frame-footer" style="display:flex; align-items:center; justify-content:space-between; gap:10px;">
            <button type="button" class="btn-card-primary" onclick="closeVideoModal()" style="height:38px; padding:0 18px; border-radius:6px; font-size:12px;">Close</button>
            <a href="#" class="btn-modal-book" id="vModalBookBtn">Book Service →</a>
        </div>
    </div>
</div>

<!-- LENIS & MODAL JAVASCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    const allServices = <?php echo json_encode($services_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    let lenis = null;

    document.addEventListener('DOMContentLoaded', function() {
        if (typeof Lenis !== 'undefined') {
            lenis = new Lenis({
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

        // Modal cursor wheel routing
        const modalFrame = document.getElementById('serviceModalFrame');
        const modalBody = document.getElementById('serviceModalBody');
        if (modalFrame && modalBody) {
            modalFrame.addEventListener('wheel', function(e) {
                if (e.target !== modalBody && !modalBody.contains(e.target)) {
                    e.preventDefault();
                    modalBody.scrollTop += e.deltaY;
                }
            }, { passive: false });
        }

        const vFrame = document.getElementById('serviceVideoModalFrame');
        const vBody = document.getElementById('serviceVideoModalBody');
        if (vFrame && vBody) {
            vFrame.addEventListener('wheel', function(e) {
                if (e.target !== vBody && !vBody.contains(e.target)) {
                    e.preventDefault();
                    vBody.scrollTop += e.deltaY;
                }
            }, { passive: false });
        }
    });

    function openServiceModal(serviceId) {
        const service = allServices.find(s => parseInt(s.id, 10) === parseInt(serviceId, 10));
        if (!service) return;

        // Populate modal data
        document.getElementById('mServiceTitle').textContent = service.service_name;
        document.getElementById('mCategoryBadge').textContent = service.category_name;

        // Provider
        document.getElementById('mProviderName').textContent = service.provider_name;
        document.getElementById('mProviderProf').textContent = service.profession;
        document.getElementById('mProviderLoc').innerHTML = '<span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">location_on</span>' + service.location;
        if (service.experience > 0) {
            document.getElementById('mProviderExp').innerHTML = ' • <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:2px;">work</span>' + service.experience + ' yrs exp';
        } else {
            document.getElementById('mProviderExp').textContent = '';
        }

        // Avatar
        const proImg = document.getElementById('mProAvatar');
        const proPh = document.getElementById('mProAvatarPh');
        if (service.profile_image) {
            proImg.src = '../uploads/profiles/' + service.profile_image;
            proImg.style.display = 'block';
            proPh.style.display = 'none';
        } else {
            proImg.style.display = 'none';
            proPh.style.display = 'flex';
            proPh.textContent = (service.provider_name || 'P').charAt(0).toUpperCase();
        }

        // Rating
        const ratEl = document.getElementById('mRating');
        if (service.review_count > 0) {
            ratEl.innerHTML = '<span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span>' + Number(service.average_rating).toFixed(1) + ' <span style="color:#888; font-weight:500;">(' + service.review_count + ')</span>';
        } else {
            ratEl.innerHTML = '<span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:2px;">star</span><span style="color:#888; font-size:11px; font-weight:600;">Top Talent</span>';
        }

        // Price
        const minP = Math.round(service.min_price);
        const maxP = Math.round(service.max_price);
        let priceText = '₹' + minP.toLocaleString('en-IN');
        if (maxP > minP) {
            priceText += ' - ₹' + maxP.toLocaleString('en-IN');
        }
        document.getElementById('mPriceVal').textContent = priceText;

        // Full description
        document.getElementById('mFullDesc').textContent = service.description || 'No additional description provided.';

        // Showcase videos preview inside service details
        const mVideoSection = document.getElementById('mVideoSection');
        const mVideoClips = document.getElementById('mVideoClips');
        const videos = service.videos || [];
        if (videos.length > 0) {
            mVideoSection.style.display = 'block';
            mVideoClips.innerHTML = '';
            videos.forEach((vid, idx) => {
                const vWrap = document.createElement('div');
                vWrap.style.minWidth = '180px';
                vWrap.style.maxWidth = '220px';
                vWrap.style.flex = '0 0 auto';
                const vSrc = vid.video_url || ('../uploads/services/videos/' + vid.video_path);
                vWrap.innerHTML = `
                    <video src="${vSrc}" controls playsinline preload="metadata" style="width:100%; border-radius:6px; background:#000; height:110px; object-fit:cover; display:block;"></video>
                    <span style="display:block; font-size:11px; font-weight:700; color:#334155; margin-top:4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${vid.title || ('Clip ' + (idx + 1))}</span>
                `;
                mVideoClips.appendChild(vWrap);
            });
        } else {
            mVideoSection.style.display = 'none';
            mVideoClips.innerHTML = '';
        }

        // Book link
        document.getElementById('mBookBtn').href = 'book_service.php?service_id=' + service.id;

        // WhatsApp button
        const waBtn = document.getElementById('mWaBtn');
        if (service.whatsapp_number) {
            waBtn.href = 'https://wa.me/' + service.whatsapp_number;
            waBtn.style.display = 'inline-flex';
        } else {
            waBtn.style.display = 'none';
        }

        // Open modal
        const overlay = document.getElementById('serviceModalOverlay');
        overlay.classList.add('active');

        // Reset scroll to top
        const bodyEl = document.getElementById('serviceModalBody');
        if (bodyEl) bodyEl.scrollTop = 0;

        // Stop Lenis & lock document scroll
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';
    }

    function closeServiceModal(e) {
        if (e && e.target && e.target.id !== 'serviceModalOverlay' && !e.target.classList.contains('modal-close-btn') && !e.target.classList.contains('modal-btn-close')) {
            return;
        }
        const overlay = document.getElementById('serviceModalOverlay');
        if (overlay) {
            overlay.classList.remove('active');
        }

        // Pause any preview videos in details modal
        const vids = document.querySelectorAll('#serviceModalBody video');
        vids.forEach(v => { try { v.pause(); } catch(err){} });

        // Resume Lenis & unlock document scroll
        if (lenis) lenis.start();
        document.body.style.overflow = '';
        document.documentElement.style.overflow = '';
    }

    /* =========================================================
       VIEW VIDEO PLAYER MODAL LOGIC
       ========================================================= */
    function openVideoModal(serviceId) {
        const service = allServices.find(s => parseInt(s.id, 10) === parseInt(serviceId, 10));
        if (!service) return;

        const vPlayer = document.getElementById('serviceVideoPlayer');
        const vTitle = document.getElementById('vModalServiceTitle');
        const vTabs = document.getElementById('vModalTabs');
        const vEmpty = document.getElementById('vModalEmpty');
        const vPlayerWrap = document.getElementById('vPlayerWrap');
        const vBookBtn = document.getElementById('vModalBookBtn');

        vTitle.textContent = service.service_name;
        if (vBookBtn) vBookBtn.href = 'book_service.php?service_id=' + service.id;

        const videos = service.videos || [];
        if (videos.length > 0) {
            vEmpty.style.display = 'none';
            vPlayerWrap.style.display = 'block';

            if (videos.length > 1) {
                vTabs.style.display = 'flex';
                vTabs.innerHTML = '';
                videos.forEach((vid, idx) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'vmodal-tab-btn' + (idx === 0 ? ' active' : '');
                    btn.textContent = vid.title || ('Clip ' + (idx + 1));
                    btn.onclick = function() {
                        document.querySelectorAll('.vmodal-tab-btn').forEach(b => b.classList.remove('active'));
                        btn.classList.add('active');
                        playVideo(vid.video_url || ('../uploads/services/videos/' + vid.video_path));
                    };
                    vTabs.appendChild(btn);
                });
            } else {
                vTabs.style.display = 'none';
                vTabs.innerHTML = '';
            }

            playVideo(videos[0].video_url || ('../uploads/services/videos/' + videos[0].video_path));
        } else {
            vPlayerWrap.style.display = 'none';
            vTabs.style.display = 'none';
            vEmpty.style.display = 'block';
            if (vPlayer) {
                vPlayer.pause();
                vPlayer.removeAttribute('src');
                vPlayer.load();
            }
        }

        const overlay = document.getElementById('serviceVideoModalOverlay');
        overlay.classList.add('active');

        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';
    }

    function playVideo(src) {
        const vPlayer = document.getElementById('serviceVideoPlayer');
        if (vPlayer) {
            vPlayer.src = src;
            vPlayer.load();
            vPlayer.play().catch(function(err) {
                console.log("Autoplay was prevented:", err);
            });
        }
    }

    function closeVideoModal(e) {
        if (e && e.target && e.target.id !== 'serviceVideoModalOverlay' && !e.target.classList.contains('modal-close-btn') && !e.target.classList.contains('btn-card-primary')) {
            return;
        }
        const overlay = document.getElementById('serviceVideoModalOverlay');
        if (overlay) overlay.classList.remove('active');

        const vPlayer = document.getElementById('serviceVideoPlayer');
        if (vPlayer) {
            vPlayer.pause();
            vPlayer.removeAttribute('src');
            vPlayer.load();
        }

        if (lenis) lenis.start();
        document.body.style.overflow = '';
        document.documentElement.style.overflow = '';
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const vOverlay = document.getElementById('serviceVideoModalOverlay');
            if (vOverlay && vOverlay.classList.contains('active')) {
                closeVideoModal();
                return;
            }
            const sOverlay = document.getElementById('serviceModalOverlay');
            if (sOverlay && sOverlay.classList.contains('active')) {
                closeServiceModal();
            }
        }
    });
</script>

<script src="../assets/search_autocomplete.js?v=2.2.3"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initSearchAutocomplete({
            input: '.normal-search-input',
            suggestions: <?php echo json_encode($sugg_browse, JSON_UNESCAPED_UNICODE); ?>,
            liveFilterSelector: '.service-card'
        });
    });
</script>

</body>
</html>