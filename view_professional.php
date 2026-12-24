<?php
session_start();
require_once "config/database.php";

/* =========================================================
   LOGIN STATE
========================================================= */
$isLoggedIn = isset($_SESSION['user_id']);
$role = $_SESSION['role'] ?? '';
$userName = $_SESSION['name'] ?? '';

// Provider profile ID from GET
$profile_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$user_id_param = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

if ($profile_id <= 0 && $user_id_param <= 0) {
    header("Location: professionals.php");
    exit;
}

// Query Provider Profile + User
if ($profile_id > 0) {
    $p_stmt = mysqli_prepare($conn, "
        SELECT 
            p.id AS profile_id,
            p.user_id,
            p.profession,
            p.bio,
            p.location,
            p.experience,
            p.profile_image,
            p.whatsapp_number,
            p.upi_id,
            p.advance_percentage,
            u.name AS provider_name,
            u.email AS provider_email,
            u.created_at AS member_since
        FROM provider_profiles p
        INNER JOIN users u ON p.user_id = u.id
        WHERE p.id = ? AND u.status = 'active'
        LIMIT 1
    ");
    mysqli_stmt_bind_param($p_stmt, "i", $profile_id);
} else {
    $p_stmt = mysqli_prepare($conn, "
        SELECT 
            p.id AS profile_id,
            p.user_id,
            p.profession,
            p.bio,
            p.location,
            p.experience,
            p.profile_image,
            p.whatsapp_number,
            p.upi_id,
            p.advance_percentage,
            u.name AS provider_name,
            u.email AS provider_email,
            u.created_at AS member_since
        FROM provider_profiles p
        INNER JOIN users u ON p.user_id = u.id
        WHERE p.user_id = ? AND u.status = 'active'
        LIMIT 1
    ");
    mysqli_stmt_bind_param($p_stmt, "i", $user_id_param);
}

mysqli_stmt_execute($p_stmt);
$provider = mysqli_fetch_assoc(mysqli_stmt_get_result($p_stmt));
mysqli_stmt_close($p_stmt);

if (!$provider) {
    header("Location: professionals.php");
    exit;
}

$p_id = (int)$provider['profile_id'];

// Query Services for this Provider
$s_stmt = mysqli_prepare($conn, "
    SELECT 
        s.id,
        s.service_name,
        s.description,
        s.price,
        s.min_price,
        s.max_price,
        s.image,
        c.name AS category_name
    FROM services s
    LEFT JOIN categories c ON s.category_id = c.id
    WHERE s.provider_id = ? AND s.status = 'active'
    ORDER BY s.id DESC
");
mysqli_stmt_bind_param($s_stmt, "i", $p_id);
mysqli_stmt_execute($s_stmt);
$services_result = mysqli_stmt_get_result($s_stmt);
$services_list = [];
if ($services_result) {
    while ($row = mysqli_fetch_assoc($services_result)) {
        $services_list[] = $row;
    }
}

// Pre-fetch service showcase videos for this provider
$srv_ids = array_column($services_list, 'id');
$service_videos_map = [];
if (!empty($srv_ids)) {
    $ids_str = implode(',', array_map('intval', $srv_ids));
    $v_res = mysqli_query($conn, "SELECT id, service_id, video_path, title FROM service_videos WHERE service_id IN ($ids_str) ORDER BY id ASC");
    if ($v_res) {
        while ($v = mysqli_fetch_assoc($v_res)) {
            if (!empty($v['video_path'])) {
                $service_videos_map[$v['service_id']][] = [
                    'id' => (int)$v['id'],
                    'video_path' => $v['video_path'],
                    'video_url' => 'uploads/services/videos/' . $v['video_path'],
                    'title' => !empty($v['title']) ? $v['title'] : 'Showcase Video'
                ];
            }
        }
    }
}

// Query Reviews for this Provider
$rev_stmt = mysqli_prepare($conn, "
    SELECT 
        r.id,
        r.rating,
        r.review_text,
        r.created_at,
        u.name AS customer_name
    FROM reviews r
    INNER JOIN users u ON r.customer_id = u.id
    WHERE r.provider_id = ?
    ORDER BY r.id DESC
");
mysqli_stmt_bind_param($rev_stmt, "i", $p_id);
mysqli_stmt_execute($rev_stmt);
$reviews_result = mysqli_stmt_get_result($rev_stmt);
$reviews_list = [];
$totalScore = 0;
if ($reviews_result) {
    while ($rev = mysqli_fetch_assoc($reviews_result)) {
        $reviews_list[] = $rev;
        $totalScore += (int)$rev['rating'];
    }
}
$totalReviews = count($reviews_list);
$avgRating = $totalReviews > 0 ? number_format($totalScore / $totalReviews, 1) : null;

// Images and contact details
$proImg = trim($provider['profile_image'] ?? '');
$proImgPath = "uploads/profiles/" . $proImg;
$hasProviderPhoto = (!empty($proImg) && file_exists(__DIR__ . "/uploads/profiles/" . $proImg));

$waRaw = trim($provider['whatsapp_number'] ?? '');
$waNumber = preg_replace('/[^0-9]/', '', $waRaw);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($provider['provider_name']); ?> — Creative Professional | CaptureHub</title>
    <meta name="description" content="View <?php echo htmlspecialchars($provider['provider_name']); ?>'s verified photography and videography portfolio, services, and pricing on CaptureHub.">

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
            background: #fafafa;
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
           NAVBAR (IDENTICAL TO INDEX.PHP, CATEGORIES.PHP, PROFESSIONALS.PHP)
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
           BREADCRUMB
        ========================================================= */
        .breadcrumb-bar {
            padding: 16px 0;
            font-size: 13px;
            color: #777777;
        }

        .breadcrumb-inner {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .breadcrumb-inner a {
            color: #777777;
            transition: color 0.2s;
        }

        .breadcrumb-inner a:hover {
            color: #111111;
            text-decoration: underline;
        }

        .breadcrumb-current {
            color: #111111;
            font-weight: 700;
        }

        /* =========================================================
           ELEVATED PROFILE CARD (MATCHING OTHER PAGE STRUCTURE)
        ========================================================= */
        .profile-card-container {
            background: #ffffff;
            border: 1px solid #eeeeee;
            border-radius: 12px;
            padding: 36px 40px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
            margin-bottom: 48px;
        }

        .profile-header-grid {
            display: grid;
            grid-template-columns: 240px 1fr;
            gap: 36px;
            align-items: flex-start;
        }

        .profile-photo-wrap {
            width: 100%;
            aspect-ratio: 1 / 1;
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            position: relative;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.04);
        }

        .profile-photo-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-initials-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 64px;
            font-weight: 800;
            color: #64748b;
            background: #f1f5f9;
        }

        .profile-details {
            display: flex;
            flex-direction: column;
        }

        .profile-badges {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
        }

        .badge-chip {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 4px 10px;
            border-radius: 4px;
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
        }

        .badge-chip.verified {
            background: #eff6ff;
            color: #1d4ed8;
            border-color: #bfdbfe;
        }

        .badge-chip.exp {
            background: #ecfdf5;
            color: #065f46;
            border-color: #a7f3d0;
        }

        .badge-chip.rating {
            background: #fffbeb;
            color: #b45309;
            border-color: #fde68a;
        }

        .profile-details h1 {
            font-size: 32px;
            font-weight: 800;
            letter-spacing: -0.8px;
            color: #111111;
            margin-bottom: 4px;
        }

        .profile-profession {
            font-size: 15px;
            font-weight: 700;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            color: #2563eb;
            margin-bottom: 14px;
        }

        .profile-meta-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 20px;
            font-size: 13px;
            color: #64748b;
            margin-bottom: 16px;
        }

        .profile-meta-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .profile-bio-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 16px 20px;
            font-size: 14px;
            line-height: 1.7;
            color: #334155;
            margin-bottom: 24px;
            white-space: pre-line;
        }

        .profile-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
        }

        .btn-whatsapp {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #25d366;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            padding: 11px 22px;
            border-radius: 6px;
            transition: opacity 0.2s;
            border: 1px solid #25d366;
        }

        .btn-whatsapp:hover {
            opacity: 0.9;
        }

        .btn-explore {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #111111;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            padding: 11px 22px;
            border-radius: 6px;
            border: 1px solid #111111;
            transition: background 0.2s;
        }

        .btn-explore:hover {
            background: #333333;
        }

        /* =========================================================
           SERVICES SECTION & 3-COLUMN SQUARE CARDS GRID
        ========================================================= */
        .section-title-wrap {
            margin-bottom: 24px;
        }

        .section-title-wrap h2 {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.5px;
            color: #111111;
        }

        .section-title-wrap p {
            font-size: 14px;
            color: #64748b;
            margin-top: 4px;
        }

        .services-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 28px;
            margin-bottom: 60px;
        }

        .service-card {
            background: #ffffff;
            border: 1px solid #eeeeee;
            border-radius: 8px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
            cursor: pointer;
        }

        .service-card:hover {
            transform: translateY(-4px);
            border-color: #222222;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.05);
        }

        .service-img-wrap {
            width: 100%;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            background: #f4f4f4;
            border-bottom: 1px solid #eeeeee;
            position: relative;
        }

        .service-img-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }

        .service-card:hover .service-img-wrap img {
            transform: scale(1.04);
        }

        .service-cat-pill {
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

        .service-content {
            padding: 24px;
            display: flex;
            flex-direction: column;
            flex: 1;
            justify-content: space-between;
        }

        .service-content h3 {
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -0.4px;
            color: #111111;
            margin-bottom: 6px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .service-desc {
            font-size: 13.5px;
            color: #64748b;
            line-height: 1.6;
            margin-bottom: 16px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            height: 42px;
        }

        .service-price-box {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            margin-bottom: 16px;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
        }

        .service-price-label {
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .service-price-val {
            font-size: 16px;
            font-weight: 800;
            color: #059669;
        }

        .service-action-row {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-card-details {
            flex: 1;
            height: 40px;
            background: #ffffff;
            color: #111111;
            font-size: 13px;
            font-weight: 700;
            border-radius: 6px;
            border: 1px solid #222222;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            cursor: pointer;
        }

        .btn-card-details:hover {
            background: #111111;
            color: #ffffff;
        }

        .btn-card-book {
            flex: 1;
            height: 40px;
            background: #111111;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            border-radius: 6px;
            border: 1px solid #111111;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            text-decoration: none;
        }

        .btn-card-book:hover {
            background: #333333;
        }

        /* REVIEWS SECTION */
        .reviews-section {
            margin-bottom: 60px;
        }

        .reviews-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .review-card {
            background: #ffffff;
            border: 1px solid #eeeeee;
            border-radius: 8px;
            padding: 22px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
        }

        .review-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .reviewer-name {
            font-size: 14px;
            font-weight: 800;
            color: #111111;
        }

        .review-stars {
            color: #f59e0b;
            font-size: 14px;
            letter-spacing: 2px;
        }

        .review-text {
            font-size: 13.5px;
            color: #475569;
            line-height: 1.6;
        }

        .empty-box {
            background: #ffffff;
            border: 1px dashed #cbd5e1;
            border-radius: 8px;
            padding: 48px 24px;
            text-align: center;
            color: #64748b;
            font-size: 14px;
        }

        /* =========================================================
           POP-UP MODAL (FOR SERVICE DETAILS INSPECTION)
        ========================================================= */
        .srv-modal-overlay {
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

        .srv-modal-overlay.active {
            display: flex;
        }

        .srv-modal-frame {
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

        .srv-modal-header {
            padding: 18px 24px;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: #ffffff;
            flex-shrink: 0;
        }

        .srv-modal-header h2 {
            font-size: 18px;
            font-weight: 800;
            color: #111111;
            margin: 0;
        }

        .srv-modal-close-btn {
            background: transparent;
            border: none;
            font-size: 26px;
            color: #888888;
            cursor: pointer;
            line-height: 1;
            padding: 4px;
            transition: color 0.2s;
        }

        .srv-modal-close-btn:hover {
            color: #111111;
        }

        .srv-modal-body {
            padding: 24px;
            overflow-y: auto;
            flex: 1;
            overscroll-behavior: contain;
        }

        .srv-modal-cover {
            width: 100%;
            max-width: 360px;
            aspect-ratio: 1 / 1;
            margin: 0 auto 18px auto;
            border-radius: 8px;
            overflow: hidden;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
        }

        .srv-modal-cover img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .srv-modal-title-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 8px;
        }

        .srv-modal-title {
            font-size: 20px;
            font-weight: 800;
            color: #111111;
        }

        .srv-modal-cat {
            background: #eff6ff;
            color: #2563eb;
            font-size: 11px;
            font-weight: 800;
            padding: 3px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }

        .srv-modal-price {
            font-size: 18px;
            font-weight: 800;
            color: #059669;
            margin-bottom: 16px;
        }

        .srv-modal-desc {
            font-size: 14px;
            line-height: 1.6;
            color: #334155;
            margin-bottom: 20px;
            white-space: pre-line;
        }

        .srv-modal-footer {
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

        /* =========================================================
           RESPONSIVE
        ========================================================= */
        @media (max-width: 992px) {
            .services-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 20px;
            }
            .profile-header-grid {
                grid-template-columns: 200px 1fr;
                gap: 24px;
            }
            .profile-card-container {
                padding: 28px;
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

            .container {
                padding: 0 20px;
            }

            .profile-header-grid {
                grid-template-columns: 1fr;
                text-align: center;
                gap: 20px;
            }

            .profile-photo-wrap {
                max-width: 200px;
                margin: 0 auto;
            }

            .profile-badges, .profile-meta-row, .profile-actions {
                justify-content: center;
            }

            .services-grid {
                grid-template-columns: 1fr;
            }

            .reviews-grid {
                grid-template-columns: 1fr;
            }

            .srv-modal-footer {
                flex-direction: column;
                align-items: stretch;
            }
        }
    </style>
</head>
<body>

<!-- NAVBAR (HOMEPAGE & CATEGORIES IDENTICAL NAVBAR) -->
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

<!-- MAIN CONTAINER -->
<main class="container" style="flex:1;">

    <!-- BREADCRUMB -->
    <div class="breadcrumb-bar">
        <div class="breadcrumb-inner">
            <a href="index.php">Home</a>
            <span>/</span>
            <a href="professionals.php">Professionals</a>
            <span>/</span>
            <span class="breadcrumb-current"><?php echo htmlspecialchars($provider['provider_name']); ?></span>
        </div>
    </div>

    <!-- ELEVATED PROFILE CARD -->
    <section class="profile-card-container">
        <div class="profile-header-grid">
            <!-- PHOTO -->
            <div class="profile-photo-wrap">
                <?php if ($hasProviderPhoto): ?>
                    <img src="<?php echo htmlspecialchars($proImgPath); ?>" alt="<?php echo htmlspecialchars($provider['provider_name']); ?>">
                <?php else: ?>
                    <div class="profile-initials-placeholder">
                        <?php echo strtoupper(substr(trim($provider['provider_name']), 0, 1)); ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- DETAILS -->
            <div class="profile-details">
                <div class="profile-badges">
                    <span class="badge-chip verified"><span class="material-symbols-outlined icon-xs" style="margin-right:3px;">verified</span>Verified Creative</span>
                    <?php if (!empty($provider['experience'])): ?>
                        <span class="badge-chip exp"><span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:3px;">star</span><?php echo (int)$provider['experience']; ?>+ Years Experience</span>
                    <?php endif; ?>
                    <?php if ($totalReviews > 0): ?>
                        <span class="badge-chip rating">
                            <span class="material-symbols-outlined star-icon" style="font-size:14px; margin-right:3px;">star</span><?php echo $avgRating; ?> (<?php echo $totalReviews; ?> <?php echo $totalReviews === 1 ? 'Review' : 'Reviews'; ?>)
                        </span>
                    <?php endif; ?>
                </div>

                <h1><?php echo htmlspecialchars($provider['provider_name']); ?></h1>
                <div class="profile-profession">
                    <?php echo htmlspecialchars($provider['profession'] ?: 'Creative Professional'); ?>
                </div>

                <div class="profile-meta-row">
                    <?php if (!empty($provider['location'])): ?>
                        <div class="profile-meta-item">
                            <span><span class="material-symbols-outlined icon-xs">location_on</span></span>
                            <span><?php echo htmlspecialchars($provider['location']); ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="profile-meta-item">
                        <span><span class="material-symbols-outlined icon-xs">calendar_today</span></span>
                        <span>Member since <?php echo date("M Y", strtotime($provider['member_since'])); ?></span>
                    </div>
                    <div class="profile-meta-item">
                        <span><span class="material-symbols-outlined icon-xs">assignment</span></span>
                        <span><?php echo count($services_list); ?> Active <?php echo count($services_list) === 1 ? 'Service' : 'Services'; ?></span>
                    </div>
                </div>

                <?php if (!empty($provider['bio'])): ?>
                    <div class="profile-bio-card">
                        <?php echo nl2br(htmlspecialchars($provider['bio'])); ?>
                    </div>
                <?php endif; ?>

                <div class="profile-actions">
                    <?php if (!empty($waNumber)): ?>
                        <a href="https://wa.me/<?php echo $waNumber; ?>?text=<?php echo urlencode('Hi ' . $provider['provider_name'] . ', I saw your profile on CaptureHub and would like to discuss a project!'); ?>" target="_blank" rel="noopener noreferrer" class="btn-whatsapp">
                            <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">chat</span> Chat on WhatsApp
                        </a>
                    <?php endif; ?>
                    <a href="#services" class="btn-explore">
                        View Services & Pricing <span class="material-symbols-outlined icon-xs" style="margin-left:4px;">arrow_downward</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <!-- SERVICES SECTION -->
    <section id="services" style="margin-bottom: 40px;">
        <div class="section-title-wrap">
            <h2>Services by <?php echo htmlspecialchars($provider['provider_name']); ?></h2>
            <p>Select a service below to view pricing and initiate a booking request.</p>
        </div>

        <?php if (!empty($services_list)): ?>
            <div class="services-grid">
                <?php foreach ($services_list as $s): ?>
                    <?php
                    $sImg = trim($s['image'] ?? '');
                    $sImgPath = "uploads/services/" . $sImg;
                    $hasServiceImg = (!empty($sImg) && file_exists(__DIR__ . "/uploads/services/" . $sImg));

                    $minP = (float)($s['min_price'] ?? 0);
                    $maxP = (float)($s['max_price'] ?? 0);
                    $baseP = (float)($s['price'] ?? 0);

                    if ($minP > 0 && $maxP > 0 && $minP != $maxP) {
                        $priceText = "₹" . number_format($minP, 0) . " - ₹" . number_format($maxP, 0);
                    } elseif ($minP > 0) {
                        $priceText = "₹" . number_format($minP, 0);
                    } else {
                        $priceText = "₹" . number_format($baseP, 0);
                    }

                    // Booking destination link
                    if ($isLoggedIn && $role === 'customer') {
                        $bookUrl = "customer/book_service.php?service_id=" . (int)$s['id'];
                        $bookBtnText = "Book Service →";
                    } elseif ($isLoggedIn && $role !== 'customer') {
                        $bookUrl = "customer/service_details.php?id=" . (int)$s['id'];
                        $bookBtnText = "View Details →";
                    } else {
                        $bookUrl = "login.php?redirect=" . urlencode('customer/book_service.php?service_id=' . $s['id']);
                        $bookBtnText = "Book Service (Log In) →";
                    }

                    // Modal payload
                    $waInquiryText = "Hi " . $provider['provider_name'] . ", I am interested in your service '" . $s['service_name'] . "' on CaptureHub. Could we discuss details?";
                    $srvWaUrl = !empty($waNumber) ? "https://wa.me/" . $waNumber . "?text=" . urlencode($waInquiryText) : "";
                    $modalSrvData = [
                        'id' => (int)$s['id'],
                        'title' => $s['service_name'],
                        'category' => $s['category_name'] ?? 'General',
                        'price' => $priceText,
                        'description' => !empty($s['description']) ? $s['description'] : 'Dedicated creative service provided by ' . $provider['provider_name'] . '.',
                        'has_image' => $hasServiceImg,
                        'image_url' => $hasServiceImg ? $sImgPath : '',
                        'book_url' => $bookUrl,
                        'book_text' => $bookBtnText,
                        'wa_url' => $srvWaUrl,
                        'videos' => $service_videos_map[$s['id']] ?? []
                    ];
                    $srvJson = htmlspecialchars(json_encode($modalSrvData), ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="service-card" onclick="openServiceModal(<?php echo $srvJson; ?>)">
                        <div class="service-img-wrap">
                            <?php if ($hasServiceImg): ?>
                                <img src="<?php echo htmlspecialchars($sImgPath); ?>" alt="<?php echo htmlspecialchars($s['service_name']); ?>" loading="lazy">
                            <?php else: ?>
                                <div style="width:100%; height:100%; display:flex; align-items:center; justify-content:center; color:#94a3b8; font-size:13px; font-weight:700;">
                                    <span class="material-symbols-outlined icon-sm" style="margin-right:4px;">photo_camera</span> CaptureHub Service
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($s['category_name'])): ?>
                                <span class="service-cat-pill"><?php echo htmlspecialchars($s['category_name']); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="service-content">
                            <div>
                                <h3 title="<?php echo htmlspecialchars($s['service_name']); ?>">
                                    <?php echo htmlspecialchars($s['service_name']); ?>
                                </h3>
                                <p class="service-desc">
                                    <?php echo htmlspecialchars(!empty($s['description']) ? $s['description'] : 'Dedicated creative photography & videography service.'); ?>
                                </p>
                            </div>

                            <div>
                                <div class="service-price-box">
                                    <span class="service-price-label">Starting Price</span>
                                    <span class="service-price-val"><?php echo $priceText; ?></span>
                                </div>

                                <div class="service-action-row" onclick="event.stopPropagation();">
                                    <button type="button" class="btn-card-details" onclick="openServiceModal(<?php echo $srvJson; ?>)">
                                        Details
                                    </button>
                                    <a href="<?php echo htmlspecialchars($bookUrl); ?>" class="btn-card-book">
                                        <?php echo htmlspecialchars($bookBtnText); ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-box" style="margin-bottom: 50px;">
                This creative professional has not published active services yet.
            </div>
        <?php endif; ?>
    </section>

    <!-- REVIEWS SECTION -->
    <?php if (!empty($reviews_list)): ?>
        <section class="reviews-section">
            <div class="section-title-wrap">
                <h2>Client Reviews (<?php echo $totalReviews; ?>)</h2>
                <p>Verified feedback from clients who booked with <?php echo htmlspecialchars($provider['provider_name']); ?>.</p>
            </div>

            <div class="reviews-grid">
                <?php foreach ($reviews_list as $rev): ?>
                    <div class="review-card">
                        <div class="review-header">
                            <div class="reviewer-name"><?php echo htmlspecialchars($rev['customer_name'] ?: 'Verified Client'); ?></div>
                            <div class="review-stars">
                                <?php
                                $rNum = (int)$rev['rating'];
                                for ($si = 1; $si <= 5; $si++) {
                                    if ($si <= $rNum) {
                                        echo '<span class="material-symbols-outlined star-icon" style="font-size:15px;">star</span>';
                                    } else {
                                        echo '<span class="material-symbols-outlined star-icon-empty" style="font-size:15px;">star</span>';
                                    }
                                }
                                ?>
                            </div>
                        </div>
                        <?php if (!empty($rev['review_text'])): ?>
                            <p class="review-text">"<?php echo htmlspecialchars($rev['review_text']); ?>"</p>
                        <?php endif; ?>
                        <div style="font-size:11px; color:#94a3b8; margin-top:8px;">
                            <?php echo date("M d, Y", strtotime($rev['created_at'])); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

</main>

<!-- =========================================================
   SERVICE DETAILS POP-UP MODAL
========================================================= -->
<div class="srv-modal-overlay" id="serviceModalOverlay" onclick="handleServiceOverlayClick(event)">
    <div class="srv-modal-frame" id="serviceModalFrame" data-lenis-prevent>
        <div class="srv-modal-header">
            <button type="button" class="srv-modal-close-btn" onclick="closeServiceModal()" title="Close" aria-label="Close modal">&times;</button>
            <h2 id="modalSrvTitle">Service Details</h2>
        </div>

        <div class="srv-modal-body" data-lenis-prevent>
            <div class="srv-modal-cover" id="modalSrvCoverWrap">
                <img id="modalSrvCoverImg" src="" alt="Service Cover">
            </div>

            <div class="srv-modal-title-row">
                <div class="srv-modal-title" id="modalSrvHeading">-</div>
                <span class="srv-modal-cat" id="modalSrvCategory">-</span>
            </div>

            <div class="srv-modal-price" id="modalSrvPrice">-</div>

            <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.8px; color:#888; margin-bottom:6px;">
                Description & Package Overview
            </div>
            <div class="srv-modal-desc" id="modalSrvDesc">
                -
            </div>

            <!-- WORK SHOWCASE VIDEOS SECTION -->
            <div id="modalSrvVideosWrap" style="display:none; margin-top:14px; padding-top:14px; border-top:1px solid #e2e8f0;">
                <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.8px; color:#64748b; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                    <span class="material-symbols-outlined icon-xs" style="color:#2563eb;">videocam</span> Showcase Videos
                </div>
                <div id="modalSrvVideosList" style="display:flex; gap:10px; overflow-x:auto; padding-bottom:6px;"></div>
            </div>
        </div>

        <div class="srv-modal-footer">
            <a href="#" id="modalSrvBookBtn" class="signup-btn" style="text-decoration:none; display:inline-flex; align-items:center; justify-content:center; gap:6px;">
                Book This Service →
            </a>
            <a href="#" id="modalSrvWaBtn" target="_blank" rel="noopener noreferrer" class="btn-whatsapp" style="display:none; border-radius:8px; font-weight:700; font-size:13px; text-decoration:none; align-items:center; justify-content:center; gap:6px; background:#25D366; color:#ffffff !important;">
                <span class="material-symbols-outlined icon-sm" style="font-size:18px;">chat</span>
                <span>WhatsApp</span>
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

    /* SERVICE MODAL HANDLERS */
    function openServiceModal(data) {
        document.getElementById('modalSrvTitle').textContent = data.title;
        document.getElementById('modalSrvHeading').textContent = data.title;
        document.getElementById('modalSrvCategory').textContent = data.category;
        document.getElementById('modalSrvPrice').textContent = 'Starting Rate: ' + data.price;
        document.getElementById('modalSrvDesc').textContent = data.description;

        const coverWrap = document.getElementById('modalSrvCoverWrap');
        const coverImg = document.getElementById('modalSrvCoverImg');
        if (data.has_image && data.image_url) {
            coverImg.src = data.image_url;
            coverWrap.style.display = 'block';
        } else {
            coverWrap.style.display = 'none';
        }

        // Showcase Videos preview
        const vWrap = document.getElementById('modalSrvVideosWrap');
        const vList = document.getElementById('modalSrvVideosList');
        if (data.videos && data.videos.length > 0) {
            vWrap.style.display = 'block';
            vList.innerHTML = '';
            data.videos.forEach((vid, idx) => {
                const box = document.createElement('div');
                box.style.minWidth = '180px';
                box.style.maxWidth = '220px';
                box.style.flex = '0 0 auto';
                box.innerHTML = `
                    <video src="${vid.video_url || ('uploads/services/videos/' + vid.video_path)}" controls playsinline preload="metadata" style="width:100%; border-radius:6px; background:#000; height:110px; object-fit:cover; display:block;"></video>
                    <span style="display:block; font-size:11px; font-weight:700; color:#334155; margin-top:4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${vid.title || ('Clip ' + (idx + 1))}</span>
                `;
                vList.appendChild(box);
            });
        } else {
            vWrap.style.display = 'none';
            vList.innerHTML = '';
        }

        const bookBtn = document.getElementById('modalSrvBookBtn');
        bookBtn.href = data.book_url;
        bookBtn.textContent = data.book_text;

        const waBtn = document.getElementById('modalSrvWaBtn');
        if (waBtn) {
            if (data.wa_url) {
                waBtn.href = data.wa_url;
                waBtn.style.display = 'inline-flex';
            } else {
                waBtn.style.display = 'none';
                waBtn.href = '#';
            }
        }

        const overlay = document.getElementById('serviceModalOverlay');
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';

        if (globalLenis) {
            globalLenis.stop();
        }
    }

    function closeServiceModal() {
        const overlay = document.getElementById('serviceModalOverlay');
        overlay.classList.remove('active');

        // Pause any playing videos
        const vids = document.querySelectorAll('#serviceModalFrame video');
        vids.forEach(v => { try { v.pause(); } catch(err){} });

        document.body.style.overflow = '';

        if (globalLenis) {
            globalLenis.start();
        }
    }

    function handleServiceOverlayClick(e) {
        if (e.target.id === 'serviceModalOverlay') {
            closeServiceModal();
        }
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const overlay = document.getElementById('serviceModalOverlay');
            if (overlay && overlay.classList.contains('active')) {
                closeServiceModal();
            }
        }
    });
</script>

</body>
</html>