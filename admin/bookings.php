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

if (($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

$message = "";
$message_type = "";

/* Note: Admin only views booking information and does not alter status directly */

/* =========================================================
   DELETE BOOKING (CASCADE CLEANUP)
========================================================= */
if (isset($_GET["delete"])) {
    $del_id = intval($_GET["delete"]);
    if ($del_id > 0) {
        @mysqli_query($conn, "DELETE FROM reviews WHERE booking_id = " . intval($del_id));
        @mysqli_query($conn, "DELETE FROM payments WHERE booking_id = " . intval($del_id));
        $del_stmt = mysqli_prepare($conn, "DELETE FROM bookings WHERE id = ?");
        mysqli_stmt_bind_param($del_stmt, "i", $del_id);
        if (mysqli_stmt_execute($del_stmt)) {
            $message = "Booking #{$del_id} removed successfully.";
            $message_type = "success";
        } else {
            $message = "Failed to delete booking record.";
            $message_type = "error";
        }
        mysqli_stmt_close($del_stmt);
    }
}

/* =========================================================
   SIMPLE SEARCH & FETCH BOOKINGS
========================================================= */
$search = trim($_GET["search"] ?? "");

$query = "
    SELECT
        b.id,
        b.booking_date,
        b.status,
        b.message,
        b.customer_budget,
        b.work_description,
        b.final_price,
        b.final_payment_status,
        b.final_paid_at,
        b.final_received_at,
        b.created_at,
        pay.payment_status AS advance_payment_status,
        pay.amount AS advance_amount,
        pay.customer_paid_at AS advance_paid_at,
        COALESCE(customer_users.name, 'Customer') AS customer_name,
        COALESCE(customer_users.email, '') AS customer_email,
        COALESCE(provider_users.name, direct_prov_users.name, 'Creative Provider') AS provider_name,
        COALESCE(provider_users.email, direct_prov_users.email, '') AS provider_email,
        COALESCE(pp.whatsapp_number, '') AS provider_phone,
        COALESCE(pp.location, '') AS provider_location,
        COALESCE(s.service_name, 'Creative Service') AS service_name,
        COALESCE(s.price, 0) AS base_price,
        s.image AS service_image,
        c.name AS category_name
    FROM bookings AS b
    LEFT JOIN users AS customer_users ON b.customer_id = customer_users.id
    LEFT JOIN provider_profiles AS pp ON b.provider_id = pp.id
    LEFT JOIN users AS provider_users ON pp.user_id = provider_users.id
    LEFT JOIN users AS direct_prov_users ON b.provider_id = direct_prov_users.id
    LEFT JOIN services AS s ON b.service_id = s.id
    LEFT JOIN categories AS c ON s.category_id = c.id
    LEFT JOIN (
        SELECT p1.booking_id, p1.payment_status, p1.amount, p1.customer_paid_at
        FROM payments p1
        INNER JOIN (
            SELECT booking_id, MAX(id) AS max_id
            FROM payments
            GROUP BY booking_id
        ) p2 ON p1.id = p2.max_id
    ) pay ON b.id = pay.booking_id
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== "") {
    $clean_search = ltrim($search, '#');
    $status_search = strtolower(str_replace(' ', '_', $search));
    $query .= " AND (customer_users.name LIKE ? OR customer_users.email LIKE ? OR provider_users.name LIKE ? OR direct_prov_users.name LIKE ? OR s.service_name LIKE ? OR b.id LIKE ? OR b.status LIKE ?)";
    $like = "%" . $search . "%";
    $like_id = "%" . $clean_search . "%";
    $like_status = "%" . $status_search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like_id;
    $params[] = $like_status;
    $types .= "sssssss";
}

$query .= " ORDER BY b.created_at DESC, b.id DESC";

$stmt = mysqli_prepare($conn, $query);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$bookings_result = mysqli_stmt_get_result($stmt);

$bookings_list = [];
if ($bookings_result) {
    while ($b = mysqli_fetch_assoc($bookings_result)) {
        $bookings_list[] = $b;
    }
}

/* =========================================================
   COLLECT AUTOCOMPLETE SEARCH KEYWORDS
========================================================= */
$sugg_bookings = [];
try {
    $b_sugg_res = mysqli_query($conn, "
        SELECT DISTINCT 
            b.id,
            b.created_at,
            b.status,
            customer_users.name AS customer_name,
            provider_users.name AS provider_name,
            s.service_name
        FROM bookings AS b
        LEFT JOIN users AS customer_users ON b.customer_id = customer_users.id
        LEFT JOIN provider_profiles AS pp ON b.provider_id = pp.id
        LEFT JOIN users AS provider_users ON pp.user_id = provider_users.id
        LEFT JOIN services AS s ON b.service_id = s.id
        ORDER BY b.created_at DESC, b.id DESC
        LIMIT 200
    ");
    if ($b_sugg_res) {
        while ($row = mysqli_fetch_assoc($b_sugg_res)) {
            if (!empty($row['id'])) {
                $sugg_bookings[] = ['label' => '#' . $row['id'], 'type' => 'Booking ID'];
            }
            if (!empty($row['customer_name'])) {
                $sugg_bookings[] = ['label' => $row['customer_name'], 'type' => 'Customer'];
            }
            if (!empty($row['provider_name'])) {
                $sugg_bookings[] = ['label' => $row['provider_name'], 'type' => 'Provider'];
            }
            if (!empty($row['service_name'])) {
                $sugg_bookings[] = ['label' => $row['service_name'], 'type' => 'Service'];
            }
        }
    }
} catch (Throwable $e) {
    // Graceful fallback for suggestions
}
$static_statuses = ['Pending', 'Quote Sent', 'Accepted', 'Completed', 'Cancelled', 'Rejected'];
foreach ($static_statuses as $st) {
    $sugg_bookings[] = ['label' => $st, 'type' => 'Status'];
}

/* =========================================================
   4 METRICS IN 2X2 GRID (Matching users.php & dashboard.php)
========================================================= */
// 1. Total Bookings (active & confirmed)
$r_all = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE status != 'cancelled'");
$stat_total = ($r_all && $row = mysqli_fetch_assoc($r_all)) ? (int)$row["total"] : 0;

// 2. Pending Bookings
$r_pend = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE status = 'pending'");
$stat_pending = ($r_pend && $row = mysqli_fetch_assoc($r_pend)) ? (int)$row["total"] : 0;

// 3. Completed Shoots
$r_comp = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE status = 'completed'");
$stat_completed = ($r_comp && $row = mysqli_fetch_assoc($r_comp)) ? (int)$row["total"] : 0;

// 4. Bookings This Month
$r_this_month = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE status != 'cancelled' AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
$stat_this_month = ($r_this_month && $row = mysqli_fetch_assoc($r_this_month)) ? (int)$row["total"] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Service Bookings — Admin Panel | CaptureHub</title>

    <link rel="stylesheet" href="../assets/theme.css?v=2.4.0">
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
            --accent-amber: #d97706;
            --accent-amber-bg: #fffbeb;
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
            --accent-amber: #fbbf24;
            --accent-amber-bg: #451a03;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            background-color: var(--bg-page);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        a {
            text-decoration: none;
            color: inherit;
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

        /* =========================================================
           4 METRIC BOXES IN 2X2 GRID (VISIBLE CARDS WITH BOXES)
        ========================================================= */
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
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
        }

        .metric-square-card:hover {
            border-color: var(--border-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.04);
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

        .metric-details {
            flex: 1;
            min-width: 0;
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
            font-size: 30px;
            font-weight: 800;
            line-height: 1.1;
            color: var(--text-main);
        }

        .metric-details .metric-sub {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 4px;
        }

        .metric-alert {
            border-color: #f59e0b !important;
            background: #fffdf7 !important;
        }

        html.dark-theme .metric-alert {
            border-color: #b45309 !important;
            background: #1c1507 !important;
        }

        .metric-alert .num {
            color: #b45309 !important;
        }

        html.dark-theme .metric-alert .num {
            color: #f59e0b !important;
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

        html.dark-theme .alert-success {
            background: #064e3b;
            color: #a7f3d0;
            border-color: #047857;
        }

        html.dark-theme .alert-error {
            background: #7f1d1d;
            color: #fee2e2;
            border-color: #991b1b;
        }

        /* =========================================================
           SIMPLE SEARCH BAR (ENCLOSED BOX WITH RESULT COUNT)
        ========================================================= */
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
            white-space: nowrap;
        }

        .results-count-text {
            font-size: 13px;
            color: var(--text-sub);
        }

        .results-count-text strong {
            color: var(--text-main);
        }

        /* =========================================================
           3X3 SQUARE BOOKINGS CARDS GRID (RESPONSIVE & CLEAN)
        ========================================================= */
        .bookings-cards-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 48px;
        }

        .booking-square-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 22px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.22s cubic-bezier(0.16, 1, 0.3, 1), border-color 0.2s;
            cursor: pointer;
            position: relative;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
            min-height: 250px;
        }

        .booking-square-card:hover {
            transform: translateY(-4px);
            border-color: var(--border-hover);
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08);
        }

        /* Top Row: ID & Status Badge */
        .bc-top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 12px;
        }

        .bc-id-badge {
            font-size: 12px;
            font-weight: 800;
            color: var(--accent-blue);
            background: var(--accent-blue-bg);
            border: 1px solid var(--accent-blue);
            padding: 3px 8px;
            border-radius: 6px;
            letter-spacing: 0.5px;
        }

        .status-badge {
            font-size: 11px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 6px;
            text-transform: capitalize;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }

        .status-pending {
            background: var(--accent-amber-bg);
            color: var(--accent-amber);
            border: 1px solid var(--accent-amber);
        }

        .status-quote {
            background: var(--accent-purple-bg);
            color: var(--accent-purple);
            border: 1px solid var(--accent-purple);
        }

        .status-accepted {
            background: var(--accent-blue-bg);
            color: var(--accent-blue);
            border: 1px solid var(--accent-blue);
        }

        .status-completed {
            background: var(--accent-green-bg);
            color: var(--accent-green);
            border: 1px solid var(--accent-green);
        }

        .status-cancelled,
        .status-rejected {
            background: var(--accent-red-bg);
            color: var(--accent-red);
            border: 1px solid var(--accent-red);
        }

        /* Customer & Provider Row */
        .bc-customer-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .bc-avatar-circle {
            width: 44px;
            height: 44px;
            min-width: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            font-weight: 800;
            box-shadow: 0 4px 10px rgba(2, 132, 199, 0.2);
            flex-shrink: 0;
        }

        .bc-customer-meta {
            flex: 1;
            min-width: 0;
        }

        .bc-customer-name {
            font-size: 15px;
            font-weight: 800;
            color: var(--text-main);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.3;
        }

        .bc-provider-sub {
            font-size: 12px;
            color: var(--text-sub);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 2px;
        }

        .bc-provider-sub strong {
            color: var(--text-main);
        }

        /* Middle Info Box: Service & Shoot Date */
        .bc-service-box {
            background: var(--bg-page);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 10px 12px;
            margin-bottom: 12px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .bc-service-title {
            font-size: 13.5px;
            font-weight: 700;
            color: var(--text-main);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .bc-meta-pills {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            font-size: 11.5px;
        }

        .bc-category-tag {
            color: var(--text-sub);
            background: var(--badge-bg);
            padding: 2px 7px;
            border-radius: 4px;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 140px;
        }

        .bc-shoot-date {
            color: var(--text-main);
            font-weight: 700;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Milestone Chip */
        .bc-milestone-chip {
            font-size: 11px;
            font-weight: 700;
            padding: 5px 9px;
            border-radius: 6px;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 6px;
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .milestone-settled {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .milestone-advance-paid {
            background: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .milestone-verifying {
            background: #eff6ff;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .milestone-pending {
            background: #fffbeb;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .milestone-neutral {
            background: var(--badge-bg);
            color: var(--text-sub);
            border: 1px solid var(--border-color);
        }

        html.dark-theme .milestone-settled {
            background: #064e3b;
            color: #a7f3d0;
            border-color: #047857;
        }

        html.dark-theme .milestone-advance-paid {
            background: #14532d;
            color: #bbf7d0;
            border-color: #16a34a;
        }

        html.dark-theme .milestone-verifying {
            background: #1e3a8a;
            color: #bfdbfe;
            border-color: #2563eb;
        }

        html.dark-theme .milestone-pending {
            background: #78350f;
            color: #fde68a;
            border-color: #b45309;
        }

        /* Card Foot Row */
        .bc-foot-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 12px;
            border-top: 1px solid var(--border-color);
            margin-top: auto;
            gap: 8px;
        }

        .bc-price-box {
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .bc-price-num {
            font-size: 16px;
            font-weight: 800;
            color: var(--accent-green);
            line-height: 1.1;
            white-space: nowrap;
        }

        .bc-price-sub {
            font-size: 10.5px;
            color: var(--text-muted);
            white-space: nowrap;
        }

        .btn-card-inspect {
            padding: 8px 16px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        html.dark-theme .btn-card-inspect {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        .btn-card-inspect:hover {
            background: #2563eb;
            border-color: #2563eb;
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
            transform: translateY(-1px);
        }

        /* EMPTY STATE */
        .empty-state-box {
            grid-column: 1 / -1;
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 48px 24px;
            text-align: center;
        }

        .empty-icon {
            font-size: 40px;
            margin-bottom: 12px;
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
            margin-bottom: 16px;
        }

        /* =========================================================
           MODAL OVERLAY & POP-UP FRAME
        ========================================================= */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100vw;
            height: 100vh;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
            z-index: 99999;
            align-items: center;
            justify-content: center;
            padding: 20px;
            box-sizing: border-box;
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
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.25);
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
            overscroll-behavior: contain;
        }

        .modal-section-title {
            font-size: 11.5px;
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
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .info-box span {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
        }

        .info-box strong {
            font-size: 13.5px;
            color: var(--text-main);
            word-break: break-all;
        }

        .modal-text-box {
            background: var(--bg-page);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 14px 16px;
            font-size: 13px;
            line-height: 1.5;
            color: var(--text-main);
            margin-bottom: 20px;
            white-space: pre-line;
            word-break: break-word;
        }

        /* MILESTONES DISPLAY IN MODAL */
        .milestones-container {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }

        .milestone-card {
            background: var(--bg-page);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 14px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .milestone-title {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
        }

        .milestone-amt {
            font-size: 18px;
            font-weight: 800;
            color: var(--text-main);
        }

        .milestone-status {
            font-size: 12px;
            font-weight: 700;
            display: inline-block;
        }

        .milestone-time {
            font-size: 11px;
            color: var(--text-muted);
            margin-top: 2px;
        }

        /* STATUS UPDATE FORM */
        .status-update-wrap {
            background: var(--bg-page);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 10px;
        }

        .status-update-form {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .status-select {
            flex: 1;
            min-width: 180px;
            height: 38px;
            padding: 0 12px;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            background: var(--bg-card);
            color: var(--text-main);
            outline: none;
        }

        .btn-update-status {
            height: 38px;
            padding: 0 16px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: opacity 0.2s;
            white-space: nowrap;
        }

        html.dark-theme .btn-update-status {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        .btn-update-status:hover {
            opacity: 0.9;
        }

        /* MODAL FOOTER */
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

        .btn-modal-delete {
            padding: 9px 16px;
            border: 1px solid #fecaca;
            border-radius: 6px;
            background: #fff5f5;
            color: #991b1b;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        html.dark-theme .btn-modal-delete {
            background: #450a0a;
            color: #fca5a5;
            border-color: #7f1d1d;
        }

        .btn-modal-delete:hover {
            background: #fee2e2;
        }

        html.dark-theme .btn-modal-delete:hover {
            background: #7f1d1d;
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

        /* =========================================================
           RESPONSIVE RULES (GUARANTEED NEVER BREAKS)
        ========================================================= */
        @media (max-width: 1024px) {
            .bookings-cards-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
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
            .bookings-cards-grid {
                grid-template-columns: 1fr;
                gap: 16px;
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
            .milestones-container {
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
            .bc-foot-row {
                flex-direction: column;
                align-items: stretch;
                gap: 10px;
            }
            .btn-card-inspect {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'bookings'; require_once __DIR__ . '/../includes/header_admin.php'; ?>

<main class="container">

    <div class="page-header">
        <div class="header-top">
            <small>RESERVATIONS & BOOKINGS</small>
            <h1>Manage Service Bookings</h1>
        </div>

        <!-- 4 METRIC BOXES IN 2X2 GRID -->
        <div class="metrics-grid-2x2">
            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Total Bookings</h4>
                    <div class="num"><?php echo $stat_total; ?></div>
                    <div class="metric-sub">Active & confirmed reservations</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">event_note</span>
                </div>
            </div>

            <div class="metric-square-card <?php echo $stat_pending > 0 ? 'metric-alert' : ''; ?>">
                <div class="metric-details">
                    <h4>Pending Confirmation</h4>
                    <div class="num"><?php echo $stat_pending; ?></div>
                    <div class="metric-sub">Awaiting provider action / quotes</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">schedule</span>
                </div>
            </div>

            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Completed Shoots</h4>
                    <div class="num"><?php echo $stat_completed; ?></div>
                    <div class="metric-sub">Finished shoots & projects</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">check_circle</span>
                </div>
            </div>

            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Bookings This Month (<?php echo date('M'); ?>)</h4>
                    <div class="num">+<?php echo $stat_this_month; ?></div>
                    <div class="metric-sub">Created in <?php echo date('F Y'); ?></div>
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

    <!-- SIMPLE SEARCH BAR ENCLOSED IN CARD -->
    <div class="search-bar-wrap">
        <form method="GET" class="simple-search-form">
            <div class="search-input-wrap">
                <input 
                    type="text" 
                    name="search" 
                    class="simple-search-input" 
                    placeholder="Search by customer, provider, service, or booking ID..." 
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
            </div>
            <button type="submit" class="simple-search-btn">
                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">search</span> Search
            </button>
            <?php if ($search !== ""): ?>
                <a href="bookings.php" class="simple-reset-btn">Clear</a>
            <?php endif; ?>
        </form>
        <div class="results-count-text">
            Showing <strong><?php echo count($bookings_list); ?></strong> booking<?php echo count($bookings_list) === 1 ? '' : 's'; ?><?php if ($search !== ""): ?> matching "<em><?php echo htmlspecialchars($search); ?></em>"<?php endif; ?>
        </div>
    </div>

    <!-- 3X3 SQUARE BOOKINGS CARDS GRID -->
    <div class="bookings-cards-grid">
        <?php if (empty($bookings_list)): ?>
            <div class="empty-state-box">
                <div class="empty-icon"><span class="material-symbols-outlined" style="font-size:48px;">calendar_month</span></div>
                <h3>No Bookings Found</h3>
                <p><?php echo $search !== '' ? 'No bookings match your search query.' : 'There are currently no bookings recorded in the system.'; ?></p>
                <?php if ($search !== ""): ?>
                    <a href="bookings.php" class="simple-reset-btn" style="display:inline-block; margin-top:8px;">Clear Search Filter</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php foreach ($bookings_list as $b): ?>
                <?php
                $st = strtolower($b["status"] ?? "pending");
                $st_class = "status-pending";
                if ($st === "quote_sent") $st_class = "status-quote";
                elseif ($st === "accepted") $st_class = "status-accepted";
                elseif ($st === "completed") $st_class = "status-completed";
                elseif ($st === "cancelled" || $st === "rejected") $st_class = "status-cancelled";

                $has_quote = !empty($b["final_price"]) && (float)$b["final_price"] > 0;
                $effective_price = $has_quote ? (float)$b["final_price"] : (float)$b["base_price"];
                $advance_req = round($effective_price * 0.40, 2);

                $eventDate = !empty($b["booking_date"]) ? date("M d, Y", strtotime($b["booking_date"])) : "Date TBD";
                $createdDate = !empty($b["created_at"]) ? date("M d, Y", strtotime($b["created_at"])) : "N/A";

                $adv_st = strtolower($b["advance_payment_status"] ?? "");
                $fin_st = strtolower($b["final_payment_status"] ?? "");
                $adv_amt = !empty($b["advance_amount"]) ? (float)$b["advance_amount"] : $advance_req;
                $bal_amt = max(0, $effective_price - $adv_amt);

                // Milestone status chip determination
                $chip_class = "milestone-neutral";
                $chip_icon = "assignment";
                $chip_text = "Quote / Discussion";

                if ($adv_st === "completed" && $fin_st === "completed") {
                    $chip_class = "milestone-settled";
                    $chip_icon = "check_circle";
                    $chip_text = "100% Fully Settled";
                } elseif ($adv_st === "provider_received" || $adv_st === "completed") {
                    if ($st === "completed") {
                        if ($fin_st === "customer_paid") {
                            $chip_class = "milestone-verifying";
                            $chip_icon = "schedule";
                            $chip_text = "60% Bal Sent (Verifying)";
                        } else {
                            $chip_class = "milestone-pending";
                            $chip_icon = "credit_card";
                            $chip_text = "60% Bal Due (₹" . number_format($bal_amt, 0) . ")";
                        }
                    } else {
                        $chip_class = "milestone-advance-paid";
                        $chip_icon = "check_circle";
                        $chip_text = "40% Adv Paid (₹" . number_format($adv_amt, 0) . ")";
                    }
                } elseif ($adv_st === "customer_paid") {
                    $chip_class = "milestone-verifying";
                    $chip_icon = "schedule";
                    $chip_text = "40% Adv Paid (Verifying)";
                } elseif ($st === "accepted") {
                    $chip_class = "milestone-pending";
                    $chip_icon = "schedule";
                    $chip_text = "40% Adv Due (₹" . number_format($advance_req, 0) . ")";
                }

                // Initial for customer avatar
                $cust_name = trim($b["customer_name"] ?? "Customer");
                $parts = explode(" ", $cust_name);
                $initials = strtoupper(substr($parts[0], 0, 1));
                if (count($parts) > 1) {
                    $initials .= strtoupper(substr($parts[1], 0, 1));
                }

                // Encode details for Modal
                $modal_data = [
                    'id' => (int)$b['id'],
                    'status' => $st,
                    'status_label' => ucfirst(str_replace('_', ' ', $st)),
                    'status_class' => $st_class,
                    'service_name' => $b['service_name'],
                    'category_name' => $b['category_name'] ?? 'General Photography',
                    'base_price' => number_format((float)$b['base_price'], 2),
                    'final_price' => $has_quote ? number_format((float)$b['final_price'], 2) : 'Awaiting Quote',
                    'effective_price' => number_format($effective_price, 2),
                    'customer_budget' => !empty($b['customer_budget']) ? number_format((float)$b['customer_budget'], 2) : 'Not specified',
                    'customer_name' => $b['customer_name'],
                    'customer_email' => $b['customer_email'],
                    'provider_name' => $b['provider_name'],
                    'provider_email' => $b['provider_email'],
                    'provider_phone' => !empty($b['provider_phone']) ? $b['provider_phone'] : 'Not provided',
                    'provider_location' => !empty($b['provider_location']) ? $b['provider_location'] : 'Location N/A',
                    'booking_date' => $eventDate,
                    'created_at' => $createdDate,
                    'message' => !empty($b['message']) ? $b['message'] : '',
                    'work_description' => !empty($b['work_description']) ? $b['work_description'] : '',
                    'advance_amount' => number_format($adv_amt, 2),
                    'advance_status' => !empty($adv_st) ? ucfirst(str_replace('_', ' ', $adv_st)) : 'Pending Payment',
                    'advance_paid_at' => !empty($b['advance_paid_at']) ? date("M d, Y, h:i A", strtotime($b['advance_paid_at'])) : 'Not paid yet',
                    'balance_amount' => number_format($bal_amt, 2),
                    'balance_status' => !empty($fin_st) ? ucfirst(str_replace('_', ' ', $fin_st)) : 'Pending Shoot Completion',
                    'balance_paid_at' => !empty($b['final_paid_at']) ? date("M d, Y, h:i A", strtotime($b['final_paid_at'])) : 'Pending payment'
                ];
                $json_data = htmlspecialchars(json_encode($modal_data), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="booking-square-card" onclick="openBookingModal(<?php echo $json_data; ?>)">
                    <div>
                        <!-- TOP ROW: ID & STATUS BADGE -->
                        <div class="bc-top-row">
                            <span class="bc-id-badge">#<?php echo (int)$b["id"]; ?></span>
                            <span class="status-badge <?php echo $st_class; ?>">
                                <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $st))); ?>
                            </span>
                        </div>

                        <!-- CUSTOMER AVATAR & PROVIDER SUBTEXT -->
                        <div class="bc-customer-row">
                            <div class="bc-avatar-circle"><?php echo htmlspecialchars($initials); ?></div>
                            <div class="bc-customer-meta">
                                <div class="bc-customer-name" title="<?php echo htmlspecialchars($b['customer_name']); ?>">
                                    <?php echo htmlspecialchars($b['customer_name']); ?>
                                </div>
                                <div class="bc-provider-sub" title="Provider: <?php echo htmlspecialchars($b['provider_name']); ?>">
                                    Provider: <strong><?php echo htmlspecialchars($b['provider_name']); ?></strong>
                                </div>
                            </div>
                        </div>

                        <!-- MIDDLE SERVICE & DATE BOX -->
                        <div class="bc-service-box">
                            <div class="bc-service-title" title="<?php echo htmlspecialchars($b['service_name']); ?>">
                                <?php echo htmlspecialchars($b['service_name']); ?>
                            </div>
                            <div class="bc-meta-pills">
                                <span class="bc-category-tag" title="<?php echo htmlspecialchars($b['category_name'] ?? 'General'); ?>">
                                    <?php echo htmlspecialchars($b['category_name'] ?? 'General'); ?>
                                </span>
                                <span class="bc-shoot-date">
                                    <span class="material-symbols-outlined icon-xs">calendar_month</span> <?php echo htmlspecialchars($eventDate); ?>
                                </span>
                            </div>
                        </div>

                        <!-- MILESTONE PROGRESS CHIP -->
                        <div class="bc-milestone-chip <?php echo $chip_class; ?>" title="<?php echo htmlspecialchars($chip_text); ?>">
                            <span class="material-symbols-outlined icon-chip"><?php echo $chip_icon; ?></span> <?php echo htmlspecialchars($chip_text); ?>
                        </div>
                    </div>

                    <!-- FOOT ROW: PRICE & INSPECT BUTTON -->
                    <div class="bc-foot-row" onclick="event.stopPropagation();">
                        <div class="bc-price-box">
                            <span class="bc-price-num">₹<?php echo number_format($effective_price, 2); ?></span>
                            <span class="bc-price-sub">
                                <?php echo $has_quote ? 'Agreed Quote' : 'Base Price: ₹' . number_format((float)$b['base_price'], 0); ?>
                            </span>
                        </div>
                        <button type="button" class="btn-card-inspect" onclick="openBookingModal(<?php echo $json_data; ?>)">
                            Inspect →
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

</main>

<!-- =========================================================
   INTERACTIVE BOOKING DETAILS POP-UP MODAL
========================================================= -->
<div class="modal-overlay" id="bookingModalOverlay" onclick="handleOverlayClick(event)">
    <div class="modal-frame" id="bookingModalFrame" data-lenis-prevent>
        <div class="modal-header">
            <button type="button" class="modal-close-btn" onclick="closeBookingModal()" title="Close" aria-label="Close modal">&times;</button>
            <div class="modal-header-left">
                <h2>Booking Details <span id="modalBookingId" style="color:var(--text-muted); font-size:16px;">#0</span></h2>
                <span id="modalStatusBadge" class="status-badge">Status</span>
            </div>
        </div>

        <div class="modal-body" data-lenis-prevent>
            <!-- 1. TWO COLUMN CLIENT & PROVIDER -->
            <div class="modal-section-title"><span class="material-symbols-outlined icon-sm" style="vertical-align:-2px;">person</span> Client & Creative Provider</div>
            <div class="info-grid">
                <div class="info-box">
                    <span>Customer Details</span>
                    <strong id="modalCustomerName">-</strong>
                    <div style="font-size:12px; color:var(--text-sub);" id="modalCustomerEmail">-</div>
                </div>
                <div class="info-box">
                    <span>Creative Provider</span>
                    <strong id="modalProviderName">-</strong>
                    <div style="font-size:12px; color:var(--text-sub);" id="modalProviderContact">-</div>
                </div>
            </div>

            <!-- 2. SERVICE & SHOOT DATE -->
            <div class="modal-section-title"><span class="material-symbols-outlined icon-sm" style="vertical-align:-2px;">photo_camera</span> Service & Shoot Schedule</div>
            <div class="info-grid">
                <div class="info-box">
                    <span>Service Package</span>
                    <strong id="modalServiceName">-</strong>
                    <div style="font-size:12px; color:var(--text-sub);" id="modalCategoryName">-</div>
                </div>
                <div class="info-box">
                    <span>Scheduled Shoot Date</span>
                    <strong id="modalEventDate" style="color:var(--accent-blue);">-</strong>
                    <div style="font-size:12px; color:var(--text-muted);">Requested: <span id="modalCreatedAt">-</span></div>
                </div>
            </div>

            <!-- 3. FINANCIAL & QUOTE -->
            <div class="modal-section-title"><span class="material-symbols-outlined icon-sm" style="vertical-align:-2px;">credit_card</span> Financial & Quote Breakdown</div>
            <div class="info-grid">
                <div class="info-box">
                    <span>Client Initial Budget</span>
                    <strong id="modalCustomerBudget" style="color:var(--accent-blue);">-</strong>
                </div>
                <div class="info-box">
                    <span>Agreed / Effective Price</span>
                    <strong id="modalEffectivePrice" style="color:var(--accent-green); font-size:15px;">-</strong>
                    <div style="font-size:11px; color:var(--text-muted);">Base Package: ₹<span id="modalBasePrice">0.00</span></div>
                </div>
            </div>

            <!-- 4. WORK DESCRIPTION & SPECIAL BRIEF -->
            <div class="modal-section-title"><span class="material-symbols-outlined icon-sm" style="vertical-align:-2px;">description</span> Work Description & Client Brief</div>
            <div class="modal-text-box" id="modalWorkDescription">
                No extra brief or work description specified.
            </div>

            <!-- 5. TWO-STAGE PAYMENT MILESTONES -->
            <div class="modal-section-title"><span class="material-symbols-outlined icon-sm" style="vertical-align:-2px;">balance</span> Two-Stage Milestone Payments</div>
            <div class="milestones-container">
                <div class="milestone-card">
                    <div class="milestone-title">Stage 1: 40% Advance Payment</div>
                    <div class="milestone-amt" id="modalAdvAmt">₹0.00</div>
                    <div class="milestone-status" id="modalAdvStatus">-</div>
                    <div class="milestone-time" id="modalAdvPaidAt">-</div>
                </div>

                <div class="milestone-card">
                    <div class="milestone-title">Stage 2: 60% Final Settlement</div>
                    <div class="milestone-amt" id="modalBalAmt">₹0.00</div>
                    <div class="milestone-status" id="modalBalStatus">-</div>
                    <div class="milestone-time" id="modalBalPaidAt">-</div>
                </div>
            </div>

        </div>

        <div class="modal-footer" style="display: grid; grid-template-columns: 1fr; width: 100%; box-sizing: border-box; padding: 16px 24px;">
            <a href="#" id="modalDeleteBtn" class="btn-modal-delete" onclick="return confirmBookingDelete();" style="width: 100%; min-height: 44px; padding: 10px 14px; font-size: 13px; font-weight: 700; border-radius: 8px; background: #ef4444; color: #ffffff !important; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 6px; box-sizing: border-box;">
                <span class="material-symbols-outlined icon-sm">delete</span> Delete Booking
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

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
    });

    let activeBookingId = 0;

    function openBookingModal(data) {
        activeBookingId = data.id;

        document.getElementById('modalBookingId').textContent = '#' + data.id;
        
        const badge = document.getElementById('modalStatusBadge');
        badge.className = 'status-badge ' + data.status_class;
        badge.textContent = data.status_label;

        document.getElementById('modalCustomerName').textContent = data.customer_name;
        document.getElementById('modalCustomerEmail').textContent = data.customer_email;

        document.getElementById('modalProviderName').textContent = data.provider_name;
        let contactStr = data.provider_location;
        if (data.provider_phone && data.provider_phone !== 'Not provided') {
            contactStr += ' • ' + data.provider_phone;
        }
        document.getElementById('modalProviderContact').textContent = contactStr;

        document.getElementById('modalServiceName').textContent = data.service_name;
        document.getElementById('modalCategoryName').textContent = data.category_name;

        document.getElementById('modalEventDate').textContent = data.booking_date;
        document.getElementById('modalCreatedAt').textContent = data.created_at;

        document.getElementById('modalCustomerBudget').textContent = data.customer_budget !== 'Not specified' ? '₹' + data.customer_budget : 'Not specified';
        document.getElementById('modalEffectivePrice').textContent = '₹' + data.effective_price;
        document.getElementById('modalBasePrice').textContent = data.base_price;

        let briefContent = '';
        if (data.work_description && data.work_description.trim() !== '') {
            briefContent += 'Project Scope:\n' + data.work_description.trim();
        }
        if (data.message && data.message.trim() !== '') {
            if (briefContent !== '') briefContent += '\n\nCustomer Note:\n';
            briefContent += data.message.trim();
        }
        if (!briefContent) {
            briefContent = 'No special requirements or client brief recorded for this booking.';
        }
        document.getElementById('modalWorkDescription').textContent = briefContent;

        // Milestones
        document.getElementById('modalAdvAmt').textContent = '₹' + data.advance_amount;
        document.getElementById('modalAdvStatus').textContent = data.advance_status;
        document.getElementById('modalAdvPaidAt').textContent = data.advance_paid_at;

        document.getElementById('modalBalAmt').textContent = '₹' + data.balance_amount;
        document.getElementById('modalBalStatus').textContent = data.balance_status;
        document.getElementById('modalBalPaidAt').textContent = data.balance_paid_at;

        // Form fields (Admin only views details - status editing disabled)
        if (document.getElementById('formBookingId')) document.getElementById('formBookingId').value = data.id;
        if (document.getElementById('formStatusSelect')) document.getElementById('formStatusSelect').value = data.status;

        // Delete link
        document.getElementById('modalDeleteBtn').href = 'bookings.php?delete=' + data.id;

        // Show modal & prevent background scroll
        const overlay = document.getElementById('bookingModalOverlay');
        overlay.classList.add('active');
        document.body.style.overflow = 'hidden';

        if (globalLenis) {
            globalLenis.stop();
        }
    }

    function closeBookingModal() {
        const overlay = document.getElementById('bookingModalOverlay');
        overlay.classList.remove('active');
        document.body.style.overflow = '';

        if (globalLenis) {
            globalLenis.start();
        }
    }

    function handleOverlayClick(e) {
        if (e.target.id === 'bookingModalOverlay') {
            closeBookingModal();
        }
    }

    function confirmBookingDelete() {
        return confirm('Are you sure you want to permanently delete Booking #' + activeBookingId + '?\n\nThis will also remove all linked payments and reviews.');
    }

    // Escape key listener to close modal
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const overlay = document.getElementById('bookingModalOverlay');
            if (overlay && overlay.classList.contains('active')) {
                closeBookingModal();
            }
        }
    });
</script>

<script src="../assets/search_autocomplete.js?v=2.2.3"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initSearchAutocomplete({
            input: '.simple-search-input',
            suggestions: <?php echo json_encode($sugg_bookings, JSON_UNESCAPED_UNICODE); ?>,
            liveFilterSelector: '.booking-square-card'
        });
    });
</script>

</body>
</html>