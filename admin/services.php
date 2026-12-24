<?php
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . "/../config/database.php";

/* =========================================================
   ADMIN LOGIN CHECK
========================================================= */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

$message = "";
$message_type = "";

/* =========================================================
   UPDATE SERVICE STATUS (ACTIVE / INACTIVE)
========================================================= */
if (isset($_GET["toggle_status"])) {
    $service_id = intval($_GET["toggle_status"]);
    $stmt = mysqli_prepare($conn, "SELECT status FROM services WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $service_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($s_row = mysqli_fetch_assoc($res)) {
        $new_st = ($s_row["status"] === "active") ? "inactive" : "active";
        $upd = mysqli_prepare($conn, "UPDATE services SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, "si", $new_st, $service_id);
        if (mysqli_stmt_execute($upd)) {
            $message = "Service status changed to " . ucfirst($new_st) . ".";
            $message_type = "success";
        }
        mysqli_stmt_close($upd);
    }
    mysqli_stmt_close($stmt);
}

/* =========================================================
   DELETE SERVICE
========================================================= */
if (isset($_GET["delete"])) {
    $del_id = intval($_GET["delete"]);

    // Check if active / in-progress bookings exist for this service (pending, quote_sent, accepted)
    $chk_stmt = mysqli_prepare($conn, "SELECT id FROM bookings WHERE service_id = ? AND status IN ('pending', 'quote_sent', 'accepted') LIMIT 1");
    mysqli_stmt_bind_param($chk_stmt, "i", $del_id);
    mysqli_stmt_execute($chk_stmt);
    $has_active_bookings = mysqli_fetch_assoc(mysqli_stmt_get_result($chk_stmt));
    mysqli_stmt_close($chk_stmt);

    if ($has_active_bookings) {
        $message = "Cannot delete: Service has active or ongoing booking reservations (pending/accepted). Deactivate it instead.";
        $message_type = "error";
    } else {
        // Fetch files to remove
        $img_stmt = mysqli_prepare($conn, "SELECT image FROM services WHERE id = ?");
        mysqli_stmt_bind_param($img_stmt, "i", $del_id);
        mysqli_stmt_execute($img_stmt);
        $s_data = mysqli_fetch_assoc(mysqli_stmt_get_result($img_stmt));
        mysqli_stmt_close($img_stmt);

        if (!empty($s_data["image"]) && file_exists(__DIR__ . "/../uploads/services/" . $s_data["image"])) {
            @unlink(__DIR__ . "/../uploads/services/" . $s_data["image"]);
        }

        // Delete videos
        $v_res = mysqli_query($conn, "SELECT video_path FROM service_videos WHERE service_id = $del_id");
        if ($v_res) {
            while ($v_row = mysqli_fetch_assoc($v_res)) {
                if (!empty($v_row["video_path"]) && file_exists(__DIR__ . "/../uploads/services/videos/" . $v_row["video_path"])) {
                    @unlink(__DIR__ . "/../uploads/services/videos/" . $v_row["video_path"]);
                }
            }
        }
        @mysqli_query($conn, "DELETE FROM service_videos WHERE service_id = $del_id");
        @mysqli_query($conn, "DELETE FROM service_images WHERE service_id = $del_id");

        // Clean up payments screenshots & records for completed bookings of this service
        $pay_res = mysqli_query($conn, "SELECT customer_screenshot, provider_screenshot FROM payments WHERE booking_id IN (SELECT id FROM bookings WHERE service_id = $del_id)");
        if ($pay_res) {
            while ($pay_row = mysqli_fetch_assoc($pay_res)) {
                if (!empty($pay_row["customer_screenshot"]) && file_exists(__DIR__ . "/../uploads/payments/" . $pay_row["customer_screenshot"])) {
                    @unlink(__DIR__ . "/../uploads/payments/" . $pay_row["customer_screenshot"]);
                }
                if (!empty($pay_row["provider_screenshot"]) && file_exists(__DIR__ . "/../uploads/payments/" . $pay_row["provider_screenshot"])) {
                    @unlink(__DIR__ . "/../uploads/payments/" . $pay_row["provider_screenshot"]);
                }
            }
        }
        @mysqli_query($conn, "DELETE FROM payments WHERE booking_id IN (SELECT id FROM bookings WHERE service_id = $del_id)");
        @mysqli_query($conn, "DELETE FROM reviews WHERE booking_id IN (SELECT id FROM bookings WHERE service_id = $del_id)");
        @mysqli_query($conn, "DELETE FROM bookings WHERE service_id = $del_id");

        $del_stmt = mysqli_prepare($conn, "DELETE FROM services WHERE id = ?");
        mysqli_stmt_bind_param($del_stmt, "i", $del_id);
        if (mysqli_stmt_execute($del_stmt)) {
            $message = "Service listing deleted successfully.";
            $message_type = "success";
        } else {
            $message = "Failed to delete service listing.";
            $message_type = "error";
        }
        mysqli_stmt_close($del_stmt);
    }
}

/* =========================================================
   SIMPLE SEARCH & FETCH SERVICES
========================================================= */
$search = trim($_GET["search"] ?? "");

$query = "
    SELECT 
        s.id,
        s.service_name,
        s.description,
        s.image,
        s.price,
        s.min_price,
        s.max_price,
        s.status,
        s.instagram_video_url,
        s.created_at,
        u.name AS provider_name,
        u.email AS provider_email,
        pp.whatsapp_number AS provider_phone,
        pp.location AS provider_location,
        c.name AS category_name,
        (SELECT COUNT(*) FROM service_videos WHERE service_id = s.id) AS video_count,
        (SELECT COUNT(*) FROM bookings WHERE service_id = s.id) AS booking_count
    FROM services s
    LEFT JOIN provider_profiles pp ON s.provider_id = pp.id
    LEFT JOIN users u ON pp.user_id = u.id
    LEFT JOIN categories c ON s.category_id = c.id
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== "") {
    $query .= " AND (s.service_name LIKE ? OR s.description LIKE ? OR u.name LIKE ? OR c.name LIKE ? OR s.status LIKE ? OR pp.location LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "ssssss";
}

$query .= " ORDER BY s.id DESC";

$stmt = mysqli_prepare($conn, $query);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$services_result = mysqli_stmt_get_result($stmt);

$services_list = [];
if ($services_result) {
    while ($s = mysqli_fetch_assoc($services_result)) {
        // Fetch videos if available
        $v_res = mysqli_query($conn, "SELECT video_path, title FROM service_videos WHERE service_id = {$s['id']} ORDER BY id ASC");
        $vids = [];
        if ($v_res) {
            while ($v = mysqli_fetch_assoc($v_res)) {
                $vids[] = $v;
            }
        }
        $s['videos'] = $vids;
        $services_list[] = $s;
    }
}

/* =========================================================
   COLLECT AUTOCOMPLETE SEARCH KEYWORDS
========================================================= */
$sugg_services = [];
try {
    $s_sugg_res = mysqli_query($conn, "
        SELECT DISTINCT 
            s.id,
            s.service_name,
            c.name AS category_name,
            u.name AS provider_name,
            pp.location AS provider_location
        FROM services s
        LEFT JOIN provider_profiles pp ON s.provider_id = pp.id
        LEFT JOIN users u ON pp.user_id = u.id
        LEFT JOIN categories c ON s.category_id = c.id
        ORDER BY s.id DESC
        LIMIT 250
    ");
    if ($s_sugg_res) {
        while ($row = mysqli_fetch_assoc($s_sugg_res)) {
            if (!empty($row['service_name'])) {
                $sugg_services[] = ['label' => $row['service_name'], 'type' => 'Service'];
            }
            if (!empty($row['category_name'])) {
                $sugg_services[] = ['label' => $row['category_name'], 'type' => 'Category'];
            }
            if (!empty($row['provider_name'])) {
                $sugg_services[] = ['label' => $row['provider_name'], 'type' => 'Provider'];
            }
            if (!empty($row['provider_location'])) {
                $sugg_services[] = ['label' => $row['provider_location'], 'type' => 'City'];
            }
        }
    }
} catch (Throwable $e) {
    // Graceful fallback if suggestions query encounters an issue
}
$sugg_services[] = ['label' => 'Active', 'type' => 'Status'];
$sugg_services[] = ['label' => 'Inactive', 'type' => 'Status'];

/* =========================================================
   4 METRICS IN 2X2 GRID
========================================================= */
$stat_total = 0;
$stat_active = 0;
$stat_inactive = 0;
$stat_month = 0;

try {
    // 1. Total Services
    $r_tot = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services");
    $stat_total = ($r_tot && $row = mysqli_fetch_assoc($r_tot)) ? (int)$row["total"] : 0;

    // 2. Active Listings
    $r_act = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services WHERE status = 'active'");
    $stat_active = ($r_act && $row = mysqli_fetch_assoc($r_act)) ? (int)$row["total"] : 0;

    // 3. Inactive / Paused
    $r_inact = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services WHERE status = 'inactive'");
    $stat_inactive = ($r_inact && $row = mysqli_fetch_assoc($r_inact)) ? (int)$row["total"] : 0;

    // 4. New This Month
    $r_month = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services WHERE MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
    $stat_month = ($r_month && $row = mysqli_fetch_assoc($r_month)) ? (int)$row["total"] : 0;
} catch (Throwable $e) {
    // Fallback defaults to 0
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Provider Services — Admin Panel | CaptureHub</title>
    <link rel="stylesheet" href="../assets/theme.css?v=2.5.0">
    <script src="../assets/theme.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@studio-freight/lenis@1.0.42/dist/lenis.min.js"></script>

    <!-- Google Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap">

    <style>
        :root {
            --bg-page: #f8f9fa;
            --bg-card: #ffffff;
            --text-main: #111111;
            --text-sub: #666666;
            --text-muted: #888888;
            --border-color: #e8e8e8;
            --border-hover: #111111;
            --badge-bg: #f3f4f6;
            --accent-green: #059669;
            --accent-green-bg: #ecfdf5;
            --accent-red: #dc2626;
            --accent-red-bg: #fef2f2;
            --accent-purple: #7c3aed;
            --accent-purple-bg: #f5f3ff;
            --accent-blue: #2563eb;
            --accent-blue-bg: #eff6ff;
        }

        html.dark-theme {
            --bg-page: #0a0a0c;
            --bg-card: #141416;
            --text-main: #f4f4f5;
            --text-sub: #a1a1aa;
            --text-muted: #71717a;
            --border-color: #27272a;
            --border-hover: #3f3f46;
            --badge-bg: #1f1f23;
            --accent-green: #34d399;
            --accent-green-bg: #064e3b;
            --accent-red: #f87171;
            --accent-red-bg: #450a0a;
            --accent-purple: #a78bfa;
            --accent-purple-bg: #2e1065;
            --accent-blue: #60a5fa;
            --accent-blue-bg: #1e3a8a;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }

        body {
            background-color: var(--bg-page);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .container {
            width: 100% !important;
            max-width: 1200px !important;
            margin: 0 auto !important;
            padding: 0 24px !important;
            box-sizing: border-box !important;
            flex: 1;
        }

        /* PAGE HEADER */
        .page-header {
            margin-top: 36px;
            margin-bottom: 24px;
        }

        .header-top {
            margin-bottom: 24px;
        }

        .header-top small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--text-muted);
            display: block;
            margin-bottom: 6px;
        }

        .header-top h1 {
            font-size: clamp(26px, 3.5vw, 34px);
            font-weight: 800;
            letter-spacing: -1px;
            color: var(--text-main);
        }

        /* 4 METRIC BOXES IN 2X2 GRID */
        .metrics-grid-2x2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-bottom: 28px;
        }

        .metric-square-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 22px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .metric-square-card:hover {
            border-color: var(--border-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.04);
        }

        .metric-icon-box {
            width: 54px;
            height: 54px;
            min-width: 54px;
            border-radius: 10px;
            background: var(--badge-bg);
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-main);
            flex-shrink: 0;
            transition: all 0.2s ease;
        }

        .metric-square-card:hover .metric-icon-box {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }

        html.dark-theme .metric-square-card:hover .metric-icon-box {
            background: #38bdf8;
            color: #0b0f17;
            border-color: #38bdf8;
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

        .metric-icon-box .material-symbols-outlined {
            font-size: 28px !important;
        }

        .metric-details h4 {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            color: var(--text-sub);
            margin-bottom: 4px;
        }

        .metric-details .num {
            font-size: 32px;
            font-weight: 800;
            line-height: 1.1;
            color: var(--text-main);
        }

        .metric-details .metric-sub {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 4px;
        }

        .metric-highlight {
            border-color: var(--border-hover);
            background: linear-gradient(135deg, var(--bg-card) 0%, var(--badge-bg) 100%);
        }

        /* ALERTS */
        .alert-box {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 24px;
            font-size: 14px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        /* SIMPLE SEARCH BAR */
        .search-bar-wrap {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 16px 20px;
            margin-bottom: 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 14px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.03);
        }

        .simple-search-form {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 1;
            max-width: 680px;
            position: relative;
        }

        .search-input-wrap {
            flex: 1;
            position: relative;
            width: 100%;
            min-width: 0;
        }

        .simple-search-input {
            width: 100%;
            height: 44px;
            padding: 0 16px;
            font-size: 14px;
            background: var(--bg-page);
            border: 1px solid var(--border-color);
            border-radius: 9px;
            color: var(--text-main);
            outline: none;
            box-sizing: border-box;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .simple-search-input:focus {
            border-color: var(--text-main);
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.05);
        }

        .simple-search-btn {
            height: 44px;
            padding: 0 22px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 9px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: opacity 0.2s, transform 0.15s;
            white-space: nowrap;
        }

        html.dark-theme .simple-search-btn {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        .simple-search-btn:hover {
            opacity: 0.92;
            transform: translateY(-1px);
        }

        .simple-reset-btn {
            font-size: 13px;
            color: var(--text-sub);
            text-decoration: underline;
            padding: 6px 10px;
            cursor: pointer;
        }

        .results-count-text {
            font-size: 13px;
            color: var(--text-sub);
        }

        /* 3X3 SQUARE SERVICES CARDS GRID */
        .services-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-bottom: 60px;
        }

        .service-square-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.22s cubic-bezier(0.16, 1, 0.3, 1), border-color 0.2s;
            cursor: pointer;
            position: relative;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
        }

        .service-square-card:hover {
            transform: translateY(-4px);
            border-color: var(--border-hover);
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08);
        }

        /* 1:1 SQUARE COVER PHOTO */
        .srv-card-cover {
            position: relative;
            width: 100%;
            aspect-ratio: 1 / 1;
            background: var(--badge-bg);
            overflow: hidden;
        }

        .srv-cover-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.35s ease;
        }

        .service-square-card:hover .srv-cover-img {
            transform: scale(1.04);
        }

        .srv-cover-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            gap: 6px;
            background: var(--badge-bg);
        }

        .srv-cover-placeholder span {
            font-size: 40px;
        }

        .cover-floating-badges {
            position: absolute;
            top: 12px;
            left: 12px;
            right: 12px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 8px;
            z-index: 2;
            pointer-events: none;
        }

        .cover-floating-badges > * {
            pointer-events: auto;
        }

        .category-pill {
            font-size: 11px;
            font-weight: 800;
            background: rgba(15, 23, 42, 0.85);
            color: #ffffff;
            padding: 4px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            backdrop-filter: blur(4px);
            white-space: nowrap;
            max-width: calc(100% - 85px);
            overflow: hidden;
            text-overflow: ellipsis;
            display: inline-block;
        }

        .status-badge {
            font-size: 11px;
            font-weight: 800;
            padding: 4px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
            display: inline-block;
        }

        .badge-active {
            background: rgba(16, 185, 129, 0.9);
            color: #ffffff;
            backdrop-filter: blur(4px);
        }

        .badge-inactive {
            background: rgba(239, 68, 68, 0.9);
            color: #ffffff;
            backdrop-filter: blur(4px);
        }

        .cover-bottom-badges {
            position: absolute;
            bottom: 12px;
            left: 12px;
            right: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            z-index: 2;
        }

        .video-chip {
            font-size: 11px;
            font-weight: 700;
            background: rgba(0, 0, 0, 0.75);
            color: #ffffff;
            padding: 3px 8px;
            border-radius: 4px;
            backdrop-filter: blur(4px);
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .booking-chip {
            font-size: 11px;
            font-weight: 700;
            background: rgba(37, 99, 235, 0.9);
            color: #ffffff;
            padding: 3px 8px;
            border-radius: 4px;
            backdrop-filter: blur(4px);
        }

        /* CARD BODY */
        .srv-card-body {
            padding: 18px 20px 14px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .srv-card-title {
            font-size: 17px;
            font-weight: 800;
            color: var(--text-main);
            margin-bottom: 6px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .srv-provider-meta {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--text-sub);
            margin-bottom: 10px;
        }

        .srv-provider-avatar {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            background: var(--badge-bg);
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 800;
            color: var(--text-main);
        }

        .srv-price-box {
            font-size: 15px;
            font-weight: 800;
            color: var(--accent-green);
            margin-bottom: 8px;
        }

        .srv-card-desc {
            font-size: 13px;
            color: var(--text-sub);
            line-height: 1.45;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            height: 38px;
        }

        /* CARD ACTIONS - UNIVERSAL RESPONSIVE BUTTON GRID */
        .srv-card-actions {
            padding: 14px 18px 16px;
            border-top: 1px solid var(--border-color);
            background: var(--bg-card);
            cursor: default;
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 8px !important;
            width: 100% !important;
            box-sizing: border-box !important;
            align-items: stretch !important;
        }

        .srv-card-actions > * {
            width: 100% !important;
            min-width: 0 !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            min-height: 38px !important;
            height: auto !important;
            padding: 8px 10px !important;
            font-size: 12.5px !important;
            font-weight: 700 !important;
            line-height: 1.35 !important;
            white-space: normal !important;
            word-break: break-word !important;
            overflow-wrap: break-word !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            border-radius: 8px !important;
            text-decoration: none !important;
            margin: 0 !important;
            cursor: pointer !important;
            transition: all 0.2s ease !important;
        }

        /* 3 buttons: 1 upper full-width, 2 below side-by-side */
        .srv-card-actions > :nth-child(1):nth-last-child(3) {
            grid-column: 1 / -1 !important;
            width: 100% !important;
        }

        .srv-card-actions > :nth-child(2):nth-last-child(2),
        .srv-card-actions > :nth-child(3):nth-last-child(1) {
            grid-column: span 1 !important;
            width: 100% !important;
        }

        .btn-srv-inspect {
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: opacity 0.2s;
        }

        html.dark-theme .btn-srv-inspect {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        .btn-srv-inspect:hover {
            opacity: 0.9;
        }

        .btn-srv-status {
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }

        .btn-status-deactivate {
            background: var(--bg-card);
            color: var(--accent-red);
            border: 1px solid var(--accent-red);
        }

        .btn-status-deactivate:hover {
            background: var(--accent-red-bg);
        }

        .btn-status-activate {
            background: var(--bg-card);
            color: var(--accent-green);
            border: 1px solid var(--accent-green);
        }

        .btn-status-activate:hover {
            background: var(--accent-green-bg);
        }

        .btn-srv-del-action {
            background: var(--bg-card);
            color: var(--accent-red);
            border: 1px solid #fca5a5;
            border-radius: 8px;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 12px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
        }

        .btn-srv-del-action:hover {
            border-color: var(--accent-red);
            background: var(--accent-red-bg);
        }

        /* EMPTY STATE */
        .empty-state-box {
            grid-column: 1 / -1;
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 56px 24px;
            text-align: center;
        }

        .empty-icon {
            font-size: 44px;
            margin-bottom: 14px;
        }

        .empty-state-box h3 {
            font-size: 18px;
            font-weight: 800;
            margin-bottom: 6px;
            color: var(--text-main);
        }

        .empty-state-box p {
            font-size: 14px;
            color: var(--text-sub);
            margin-bottom: 20px;
        }

        /* MODAL OVERLAY & FRAME */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(0, 0, 0, 0.65);
            backdrop-filter: blur(4px);
            z-index: 99999;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-frame {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            width: 100%;
            max-width: 620px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.28);
            position: relative;
            overflow: hidden;
        }

        .modal-header {
            padding: 18px 24px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: var(--bg-card);
            flex-shrink: 0;
        }

        .modal-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .modal-header h2 {
            font-size: 18px;
            font-weight: 800;
            color: var(--text-main);
            margin: 0;
        }

        .modal-close-btn {
            background: transparent;
            border: none;
            font-size: 24px;
            color: var(--text-muted);
            cursor: pointer;
            line-height: 1;
            padding: 4px;
            transition: color 0.2s;
        }

        .modal-close-btn:hover {
            color: var(--text-main);
        }

        .modal-body {
            padding: 24px;
            overflow-y: auto;
            flex: 1;
            min-height: 0;
            overscroll-behavior: contain;
        }

        .modal-body::-webkit-scrollbar {
            width: 6px;
        }
        .modal-body::-webkit-scrollbar-thumb {
            background: var(--border-color);
            border-radius: 3px;
        }

        .modal-cover-preview {
            width: 100%;
            max-width: 320px;
            aspect-ratio: 1 / 1;
            height: auto;
            margin: 0 auto 20px auto;
            border-radius: 10px;
            overflow: hidden;
            background: var(--badge-bg);
            border: 1px solid var(--border-color);
        }

        .modal-cover-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .m-sec-title {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }

        .info-box {
            background: var(--bg-page);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 12px 14px;
        }

        .info-box small {
            display: block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
            margin-bottom: 4px;
        }

        .info-box strong {
            font-size: 13px;
            color: var(--text-main);
            word-break: break-all;
        }

        .modal-desc-box {
            background: var(--bg-page);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 14px 16px;
            font-size: 13px;
            line-height: 1.5;
            color: var(--text-main);
            margin-bottom: 20px;
            white-space: pre-line;
        }

        .modal-footer {
            padding: 16px 24px;
            border-top: 1px solid var(--border-color);
            background: var(--bg-page);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-shrink: 0;
            flex-wrap: wrap;
        }

        .modal-footer-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-modal-close {
            padding: 9px 18px;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            background: var(--bg-card);
            color: var(--text-main);
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-modal-close:hover {
            border-color: var(--text-main);
        }

        /* RESPONSIVE */
        @media (max-width: 992px) {
            .services-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            /* Up-Down stacking on tablet so category and active badge never collide */
            .cover-floating-badges {
                flex-direction: column !important;
                align-items: flex-start !important;
                gap: 6px !important;
            }
            .category-pill {
                max-width: 100% !important;
                white-space: normal !important;
                word-break: break-word !important;
                line-height: 1.3 !important;
            }
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 16px !important;
            }
            .page-header {
                margin-top: 20px;
                margin-bottom: 20px;
            }
            .metrics-grid-2x2 {
                grid-template-columns: 1fr;
                gap: 14px;
            }
            .services-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            /* Up-Down stacking on phone */
            .cover-floating-badges {
                flex-direction: column !important;
                align-items: flex-start !important;
                gap: 6px !important;
            }
            .category-pill {
                max-width: 100% !important;
                white-space: normal !important;
                word-break: break-word !important;
                line-height: 1.3 !important;
            }
            /* 1 button per row stacked on mobile */
            .srv-card-actions {
                grid-template-columns: 1fr !important;
                gap: 8px !important;
            }
            .srv-card-actions > * {
                grid-column: 1 / -1 !important;
                width: 100% !important;
                min-height: 42px !important;
            }
            .search-bar-wrap {
                flex-direction: column;
                align-items: stretch;
                padding: 14px;
                gap: 12px;
            }
            .simple-search-form {
                max-width: 100%;
            }
            .info-grid {
                grid-template-columns: 1fr;
            }
            .modal-overlay {
                padding: 10px;
            }
            .modal-frame {
                max-height: 92vh;
            }
            .modal-header {
                padding: 14px 16px;
            }
            .modal-body {
                padding: 16px;
            }
        }

        @media (max-width: 520px) {
            .simple-search-form {
                flex-direction: column;
                align-items: stretch;
            }
            .simple-search-btn {
                width: 100%;
                justify-content: center;
            }
            .simple-reset-btn {
                text-align: center;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'services'; require_once __DIR__ . '/../includes/header_admin.php'; ?>

<main class="container">

    <div class="page-header">
        <div class="header-top">
            <small>SERVICE CATALOG</small>
            <h1>Manage Provider Services</h1>
        </div>

        <!-- 4 METRIC BOXES IN 2X2 GRID -->
        <div class="metrics-grid-2x2">
            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Total Services</h4>
                    <div class="num"><?php echo $stat_total; ?></div>
                    <div class="metric-sub">Creative packages published</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">photo_camera</span>
                </div>
            </div>

            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Active Listings</h4>
                    <div class="num"><?php echo $stat_active; ?></div>
                    <div class="metric-sub">Open for client bookings</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">toggle_on</span>
                </div>
            </div>

            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Inactive / Paused</h4>
                    <div class="num"><?php echo $stat_inactive; ?></div>
                    <div class="metric-sub">Temporarily hidden listings</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">visibility_off</span>
                </div>
            </div>

            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>New This Month (<?php echo date('M'); ?>)</h4>
                    <div class="num">+<?php echo $stat_month; ?></div>
                    <div class="metric-sub">Added in <?php echo date('F Y'); ?></div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">trending_up</span>
                </div>
            </div>
        </div>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert-box <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <span><span class="material-symbols-outlined icon-sm"><?php echo $message_type === 'success' ? 'check_circle' : 'warning'; ?></span></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <!-- SIMPLE SEARCH BAR -->
    <div class="search-bar-wrap">
        <form method="GET" class="simple-search-form">
            <div class="search-input-wrap">
                <input 
                    type="text" 
                    name="search" 
                    class="simple-search-input" 
                    placeholder="Search services by title, description, or provider..." 
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
            </div>
            <button type="submit" class="simple-search-btn">
                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">search</span> Search
            </button>
            <?php if ($search !== ""): ?>
                <a href="services.php" class="simple-reset-btn">Clear</a>
            <?php endif; ?>
        </form>
        <div class="results-count-text">
            Showing <strong><?php echo count($services_list); ?></strong> service<?php echo count($services_list) === 1 ? '' : 's'; ?><?php if ($search !== ""): ?> matching "<em><?php echo htmlspecialchars($search); ?></em>"<?php endif; ?>
        </div>
    </div>

    <!-- 3X3 SQUARE SERVICES CARDS GRID -->
    <div class="services-grid">
        <?php if (empty($services_list)): ?>
            <div class="empty-state-box">
                <div class="empty-icon"><span class="material-symbols-outlined" style="font-size:48px;">assignment</span></div>
                <h3>No service packages found</h3>
                <p>Try searching with another keyword or name.</p>
                <?php if ($search !== ""): ?>
                    <a href="services.php" class="btn-srv-inspect" style="display:inline-block; text-decoration:none; padding:10px 20px; height:auto;">View All Services</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php foreach ($services_list as $srv): ?>
                <?php
                $is_active = ($srv["status"] === "active");
                $status_class = $is_active ? "badge-active" : "badge-inactive";
                $srv_img = !empty($srv["image"]) ? ("../uploads/services/" . htmlspecialchars($srv["image"])) : "";
                $provider_initial = strtoupper(substr(trim($srv['provider_name'] ?: 'P'), 0, 1));
                
                // Price formatting
                $min_p = floatval($srv["min_price"] ?? ($srv["price"] ?? 0));
                $max_p = floatval($srv["max_price"] ?? ($srv["price"] ?? 0));
                if ($min_p > 0 && $max_p > 0 && $min_p != $max_p) {
                    $price_display = "₹" . number_format($min_p) . " – ₹" . number_format($max_p);
                } else {
                    $price_display = "₹" . number_format((float)($srv["price"] ?? 0));
                }

                // JSON payload for modal
                $srv_json = htmlspecialchars(json_encode([
                    'id' => (int)$srv['id'],
                    'title' => $srv['service_name'],
                    'description' => $srv['description'] ?: 'No description provided.',
                    'price' => $srv['price'],
                    'price_display' => $price_display,
                    'category' => $srv['category_name'] ?: 'General Creative',
                    'status' => $srv['status'],
                    'image' => $srv_img,
                    'provider_name' => $srv['provider_name'] ?: 'Creative Provider',
                    'provider_email' => $srv['provider_email'] ?: 'Not set',
                    'provider_phone' => $srv['provider_phone'] ?: 'Not set',
                    'provider_location' => $srv['provider_location'] ?: 'Not set',
                    'video_count' => (int)$srv['video_count'],
                    'booking_count' => (int)$srv['booking_count'],
                    'created_at' => !empty($srv['created_at']) ? date("M d, Y", strtotime($srv['created_at'])) : "N/A",
                    'videos' => $srv['videos'] ?? []
                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="service-square-card" onclick="openServiceModal(<?php echo $srv_json; ?>)">
                    <!-- 1:1 Square Cover Photo -->
                    <div class="srv-card-cover">
                        <?php if (!empty($srv_img)): ?>
                            <img src="<?php echo $srv_img; ?>" alt="<?php echo htmlspecialchars($srv["service_name"]); ?>" class="srv-cover-img" loading="lazy">
                        <?php else: ?>
                            <div class="srv-cover-placeholder">
                                <span class="material-symbols-outlined" style="font-size:36px; color:#94a3b8;">photo_camera</span>
                                <small>No Photo Uploaded</small>
                            </div>
                        <?php endif; ?>

                        <!-- Floating Top Badges -->
                        <div class="cover-floating-badges" onclick="event.stopPropagation();">
                            <span class="category-pill">
                                <?php echo htmlspecialchars($srv["category_name"] ?: "General"); ?>
                            </span>
                            <span class="status-badge <?php echo $status_class; ?>">
                                <?php echo ucfirst($srv["status"]); ?>
                            </span>
                        </div>

                        <!-- Floating Bottom Badges -->
                        <div class="cover-bottom-badges" onclick="event.stopPropagation();">
                            <?php if ((int)$srv["video_count"] > 0): ?>
                                <span class="video-chip">
                                    <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">movie</span> <?php echo (int)$srv["video_count"]; ?> Video<?php echo (int)$srv["video_count"] === 1 ? '' : 's'; ?>
                                </span>
                            <?php else: ?>
                                <span></span>
                            <?php endif; ?>

                            <span class="booking-chip">
                                <?php echo (int)$srv["booking_count"]; ?> Booking<?php echo (int)$srv["booking_count"] === 1 ? '' : 's'; ?>
                            </span>
                        </div>
                    </div>

                    <!-- Card Body -->
                    <div class="srv-card-body">
                        <div class="srv-card-title" title="<?php echo htmlspecialchars($srv["service_name"]); ?>">
                            <?php echo htmlspecialchars($srv["service_name"]); ?>
                        </div>
                        
                        <div class="srv-provider-meta">
                            <div class="srv-provider-avatar"><?php echo $provider_initial; ?></div>
                            <span><?php echo htmlspecialchars($srv["provider_name"] ?: "Creative Talent"); ?></span>
                        </div>

                        <div class="srv-price-box">
                            <?php echo $price_display; ?>
                        </div>

                        <div class="srv-card-desc">
                            <?php echo htmlspecialchars($srv["description"] ?: "No description provided for this service package."); ?>
                        </div>
                    </div>

                    <!-- Card Actions -->
                    <div class="srv-card-actions" onclick="event.stopPropagation();">
                        <button 
                            type="button" 
                            class="btn-srv-inspect" 
                            onclick="openServiceModal(<?php echo $srv_json; ?>)"
                            title="Inspect Service Details"
                        >
                            View Details
                        </button>

                        <a 
                            href="services.php?toggle_status=<?php echo $srv['id']; ?><?php echo $search !== '' ? '&search='.urlencode($search) : ''; ?>" 
                            class="btn-srv-status <?php echo $is_active ? 'btn-status-deactivate' : 'btn-status-activate'; ?>"
                            title="<?php echo $is_active ? 'Deactivate service' : 'Activate service'; ?>"
                        >
                            <?php echo $is_active ? 'Deactivate' : 'Activate'; ?>
                        </a>

                        <a 
                            href="services.php?delete=<?php echo $srv['id']; ?><?php echo $search !== '' ? '&search='.urlencode($search) : ''; ?>" 
                            class="btn-srv-del-action"
                            onclick="return confirm('Are you sure you want to permanently delete \'<?php echo htmlspecialchars(addslashes($srv['service_name'])); ?>\'?');"
                            title="Delete Service"
                        >
                            <span class="material-symbols-outlined icon-xs">delete</span>
                            <span>Delete</span>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</main>

<!-- INTERACTIVE SERVICE DETAILS MODAL -->
<div id="adminServiceModalOverlay" class="modal-overlay" onclick="closeServiceModal(event)">
    <div class="modal-frame" data-lenis-prevent onclick="event.stopPropagation();">
        
        <div class="modal-header">
            <button type="button" class="modal-close-btn" onclick="closeServiceModal()" title="Close" aria-label="Close modal">&times;</button>
            <div class="modal-header-left">
                <h2 id="modalSrvTitle">Service Details</h2>
                <span id="modalSrvCategory" class="category-pill">General</span>
                <span id="modalSrvStatus" class="status-badge">Active</span>
            </div>
        </div>

        <div class="modal-body" id="modalSrvBody" data-lenis-prevent>
            
            <!-- Cover Photo Preview -->
            <div class="modal-cover-preview" id="modalCoverWrap" style="display:none;">
                <img id="modalCoverImg" src="" alt="Service Cover">
            </div>

            <!-- Service Details -->
            <div class="m-sec-title">Service Package Information</div>
            <div class="info-grid">
                <div class="info-box">
                    <small>Package ID</small>
                    <strong id="modalSrvId">--</strong>
                </div>
                <div class="info-box">
                    <small>Pricing / Budget Range</small>
                    <strong id="modalSrvPrice" style="color:var(--accent-green);">--</strong>
                </div>
                <div class="info-box">
                    <small>Showcase Videos</small>
                    <strong id="modalSrvVideos">0 attached</strong>
                </div>
                <div class="info-box">
                    <small>Total Reservations</small>
                    <strong id="modalSrvBookings">0 placed</strong>
                </div>
            </div>

            <!-- Full Description -->
            <div class="m-sec-title">Full Scope & Description</div>
            <div class="modal-desc-box" id="modalSrvDesc">
                No description provided.
            </div>

            <!-- Attached Showcase Videos -->
            <div id="modalSrvVideosSec" style="display:none; margin-top:16px;">
                <div class="m-sec-title"><span class="material-symbols-outlined icon-xs" style="color:#2563eb; vertical-align:-2px;">videocam</span> Attached Showcase Videos</div>
                <div id="modalSrvVideosList" style="display:flex; gap:12px; overflow-x:auto; padding-bottom:8px;"></div>
            </div>

            <!-- Provider Profile Section -->
            <div class="m-sec-title">Assigned Creative Professional</div>
            <div class="info-grid">
                <div class="info-box">
                    <small>Provider Name</small>
                    <strong id="modalProviderName">--</strong>
                </div>
                <div class="info-box">
                    <small>Provider Email</small>
                    <strong id="modalProviderEmail">--</strong>
                </div>
                <div class="info-box">
                    <small>WhatsApp / Contact</small>
                    <strong id="modalProviderPhone">--</strong>
                </div>
                <div class="info-box">
                    <small>Operating Location</small>
                    <strong id="modalProviderLocation">--</strong>
                </div>
            </div>

        </div>

        <div class="modal-footer">
            <a id="modalActionBookings" href="#" class="btn-srv-inspect" style="text-decoration:none;">View Service Bookings <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">arrow_outward</span></a>
            <a id="modalActionToggle" href="#" class="btn-srv-status btn-status-activate">Toggle Status</a>
            <a id="modalActionDelete" href="#" class="btn-modal-delete" onclick="return confirm('Permanently delete this service?');" style="display:inline-flex; align-items:center; justify-content:center;"><span class="material-symbols-outlined icon-sm">delete</span> Delete Service</a>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<!-- SCRIPTS & LENIS SCROLL -->
<script>
    let lenis;
    try {
        lenis = new Lenis({
            duration: 1.1,
            easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
            smooth: true
        });
        function raf(time) {
            lenis.raf(time);
            requestAnimationFrame(raf);
        }
        requestAnimationFrame(raf);
    } catch(e) {
        console.log("Lenis initialization error:", e);
    }

    // Modal Scroll Isolation & Wheel Routing
    const mScroll = document.getElementById('modalSrvBody');
    if (mScroll) {
        mScroll.addEventListener('wheel', function(e) {
            e.stopPropagation();
        }, { passive: true });
    }

    function openServiceModal(srv) {
        if (!srv) return;

        document.getElementById('modalSrvTitle').textContent = srv.title || 'Service Details';
        document.getElementById('modalSrvCategory').textContent = srv.category || 'General';
        
        const stBadge = document.getElementById('modalSrvStatus');
        stBadge.textContent = (srv.status === 'active' ? 'Active' : 'Inactive');
        stBadge.className = 'status-badge ' + (srv.status === 'active' ? 'badge-active' : 'badge-inactive');

        document.getElementById('modalSrvId').textContent = '#' + srv.id;
        document.getElementById('modalSrvPrice').textContent = srv.price_display || ('₹' + srv.price);
        document.getElementById('modalSrvVideos').textContent = srv.video_count + ' video' + (srv.video_count === 1 ? '' : 's') + ' attached';
        document.getElementById('modalSrvBookings').textContent = srv.booking_count + ' booking' + (srv.booking_count === 1 ? '' : 's') + ' placed';
        document.getElementById('modalSrvDesc').textContent = srv.description || 'No description provided.';

        document.getElementById('modalProviderName').textContent = srv.provider_name || 'Not set';
        document.getElementById('modalProviderEmail').textContent = srv.provider_email || 'Not set';
        document.getElementById('modalProviderPhone').textContent = srv.provider_phone || 'Not set';
        document.getElementById('modalProviderLocation').textContent = srv.provider_location || 'Not set';

        // Cover Photo
        const cWrap = document.getElementById('modalCoverWrap');
        const cImg = document.getElementById('modalCoverImg');
        if (srv.image) {
            cImg.src = srv.image;
            cWrap.style.display = 'block';
        } else {
            cWrap.style.display = 'none';
            cImg.src = '';
        }

        // Showcase Videos
        const vSec = document.getElementById('modalSrvVideosSec');
        const vList = document.getElementById('modalSrvVideosList');
        if (srv.videos && srv.videos.length > 0) {
            vSec.style.display = 'block';
            vList.innerHTML = '';
            srv.videos.forEach((vid, idx) => {
                const box = document.createElement('div');
                box.style.minWidth = '180px';
                box.style.maxWidth = '220px';
                box.style.flex = '0 0 auto';
                box.innerHTML = `
                    <video src="../uploads/services/videos/${vid.video_path}" controls playsinline preload="metadata" style="width:100%; border-radius:6px; background:#000; height:110px; object-fit:cover; display:block;"></video>
                    <span style="display:block; font-size:11px; font-weight:700; color:#334155; margin-top:4px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">${vid.title || ('Video Clip ' + (idx + 1))}</span>
                `;
                vList.appendChild(box);
            });
        } else {
            vSec.style.display = 'none';
            vList.innerHTML = '';
        }

        // Actions
        const toggleBtn = document.getElementById('modalActionToggle');
        const isAct = (srv.status === 'active');
        toggleBtn.href = 'services.php?toggle_status=' + srv.id;
        toggleBtn.textContent = isAct ? 'Deactivate Service' : 'Activate Service';
        toggleBtn.className = 'btn-srv-status ' + (isAct ? 'btn-status-deactivate' : 'btn-status-activate');

        const deleteBtn = document.getElementById('modalActionDelete');
        deleteBtn.href = 'services.php?delete=' + srv.id;

        const bookingsBtn = document.getElementById('modalActionBookings');
        bookingsBtn.href = 'bookings.php?search=' + srv.id;

        // Open Modal
        const overlay = document.getElementById('adminServiceModalOverlay');
        overlay.classList.add('active');
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';

        mScroll.scrollTop = 0;
    }

    function closeServiceModal(e) {
        if (e && e.target && e.target.id !== 'adminServiceModalOverlay' && !e.target.classList.contains('modal-close-btn') && !e.target.classList.contains('btn-modal-close')) {
            return;
        }
        const overlay = document.getElementById('adminServiceModalOverlay');
        if (overlay) overlay.classList.remove('active');

        // Pause any playing videos
        const vids = document.querySelectorAll('#modalSrvBody video');
        vids.forEach(v => { try { v.pause(); } catch(err){} });

        if (lenis) lenis.start();
        document.body.style.overflow = '';
    }

    // ESC key listener
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeServiceModal();
        }
    });
</script>

<script src="../assets/search_autocomplete.js?v=2.2.3"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initSearchAutocomplete({
            input: '.simple-search-input',
            suggestions: <?php echo json_encode($sugg_services, JSON_UNESCAPED_UNICODE) ?: '[]'; ?>,
            liveFilterSelector: '.service-square-card'
        });
    });
</script>

</body>
</html>