<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

require_once __DIR__ . "/../config/database.php";

/* =========================================================
   AUTHENTICATION CHECK
========================================================= */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

$adminName = $_SESSION["name"] ?? "Admin";

/* =========================================================
   GET DASHBOARD STATISTICS
========================================================= */
// Total users (customers + providers)
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role IN ('customer', 'provider')");
$total_users = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

// Total customers
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'customer'");
$total_customers = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

// Total providers
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'provider'");
$total_providers = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

// Total categories
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM categories");
$total_categories = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

// Total services
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services");
$total_services = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

// Total bookings (Cancelled bookings do not count)
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE status != 'cancelled'");
$total_bookings = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

// Pending bookings
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE status IN ('pending', 'quote_sent')");
$pending_bookings = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

// Monthly Auto-Refresh: Bookings this month (Cancelled bookings do not count)
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE status != 'cancelled' AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
$this_month_bookings = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

// Monthly Auto-Refresh: Users joined this month
$res = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role IN ('customer', 'provider') AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
$this_month_users = ($res && $row = mysqli_fetch_assoc($res)) ? (int)$row["total"] : 0;

/* =========================================================
   RECENT BOOKINGS (LATEST 3)
========================================================= */
$recent_bookings_sql = "
    SELECT 
        b.id,
        b.booking_date,
        b.status,
        b.message,
        b.customer_budget,
        b.work_description,
        b.final_price,
        b.final_payment_status,
        b.created_at,
        pay.payment_status AS advance_payment_status,
        pay.amount AS advance_amount,
        u.name AS customer_name,
        u.email AS customer_email,
        pu.name AS provider_name,
        pu.email AS provider_email,
        s.service_name AS service_title,
        s.price AS service_base_price,
        c.name AS category_name
    FROM bookings b
    LEFT JOIN users u ON b.customer_id = u.id
    LEFT JOIN provider_profiles pp ON b.provider_id = pp.id
    LEFT JOIN users pu ON pp.user_id = pu.id
    LEFT JOIN services s ON b.service_id = s.id
    LEFT JOIN categories c ON s.category_id = c.id
    LEFT JOIN (
        SELECT p1.booking_id, p1.payment_status, p1.amount
        FROM payments p1
        INNER JOIN (
            SELECT booking_id, MAX(id) AS max_id
            FROM payments
            GROUP BY booking_id
        ) p2 ON p1.id = p2.max_id
    ) pay ON b.id = pay.booking_id
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 3
";
$recent_bookings_res = mysqli_query($conn, $recent_bookings_sql);
$recent_bookings = [];
if ($recent_bookings_res) {
    while ($r = mysqli_fetch_assoc($recent_bookings_res)) {
        $recent_bookings[] = $r;
    }
}

/* =========================================================
   RECENT REGISTRATIONS (LATEST 3)
========================================================= */
$recent_users_sql = "
    SELECT 
        u.id, 
        u.name, 
        u.email, 
        u.role, 
        u.status, 
        u.created_at,
        pp.profession,
        pp.location,
        pp.experience,
        (SELECT COUNT(*) FROM bookings WHERE customer_id = u.id OR provider_id = pp.id) AS bookings_count
    FROM users u
    LEFT JOIN provider_profiles pp ON pp.user_id = u.id
    WHERE u.role IN ('customer', 'provider')
    ORDER BY u.id DESC 
    LIMIT 3
";
$recent_users_res = mysqli_query($conn, $recent_users_sql);
$recent_users = [];
if ($recent_users_res) {
    while ($u = mysqli_fetch_assoc($recent_users_res)) {
        $recent_users[] = $u;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | CaptureHub</title>
    <meta name="description" content="CaptureHub Administrator Management Console">

    <!-- Lenis Smooth Scroll CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="../assets/theme.css?v=2.5.0">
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

        html, body {
            overflow-x: hidden !important;
            width: 100% !important;
            max-width: 100% !important;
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
            overflow-x: hidden !important;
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
            width: 100% !important;
            max-width: 1200px !important;
            margin: 0 auto !important;
            padding: 0 24px !important;
            box-sizing: border-box !important;
        }

        /* =========================================================
           DASHBOARD HEADER & WELCOME
        ========================================================= */
        .dashboard-header {
            padding: 36px 0 24px;
        }

        .welcome-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .welcome-meta-text small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #777777;
            display: block;
            margin-bottom: 4px;
        }

        .welcome-meta-text h1 {
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.5px;
            color: #111111;
        }

        .admin-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 14px;
            background: #ffffff;
            border: 1px solid #e0e0e0;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            color: #333333;
        }

        .pulse-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            animation: pulse 1.8s infinite cubic-bezier(0.66, 0, 0, 1);
        }

        @keyframes pulse {
            to {
                box-shadow: 0 0 0 8px rgba(16, 185, 129, 0);
            }
        }

        /* =========================================================
           SECTION HEADERS WITH SEE MORE ACTION
        ========================================================= */
        .section-header-wrap {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .section-label {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: #888888;
        }

        .btn-see-more {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 700;
            color: #111111;
            text-decoration: none;
            padding: 8px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            background: #ffffff;
            transition: 0.2s ease;
        }

        .btn-see-more:hover {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
            transform: translateY(-1px);
        }

        /* =========================================================
           1. CORE MANAGEMENT MODULES (2x2 GRID SQUARE)
        ========================================================= */
        .mgmt-section {
            margin-bottom: 40px;
        }

        .mgmt-grid-2x2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .mgmt-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 10px;
            padding: 24px 26px;
            transition: 0.2s ease;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 180px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
        }

        .mgmt-card:hover {
            transform: translateY(-3px);
            border-color: #111111;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.07);
        }

        .mgmt-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }

        .mgmt-icon {
            width: 44px;
            height: 44px;
            border-radius: 8px;
            background: #111111;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .mgmt-icon svg {
            width: 22px;
            height: 22px;
            stroke: currentColor;
        }

        .mgmt-count {
            font-size: 24px;
            font-weight: 800;
            color: #111111;
        }

        .mgmt-card h3 {
            font-size: 17px;
            font-weight: 800;
            letter-spacing: -0.3px;
            color: #111111;
            margin-bottom: 6px;
        }

        .mgmt-card p {
            font-size: 13px;
            color: #64748b;
            margin-bottom: 18px;
            line-height: 1.5;
        }

        .mgmt-card-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 12px;
            font-weight: 700;
            color: #111111;
            border-top: 1px solid #f1f5f9;
            padding-top: 14px;
            margin-top: auto;
        }

        /* =========================================================
           2. SYSTEM METRICS & OVERVIEW (2x2 GRID SQUARE)
        ========================================================= */
        .stats-section {
            margin-bottom: 40px;
        }

        .stats-grid-2x2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .stat-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 10px;
            padding: 24px 26px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 170px;
            transition: 0.2s ease;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
        }

        .stat-card:hover {
            border-color: #cccccc;
            transform: translateY(-2px);
        }

        .stat-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
        }

        .stat-card-head h4 {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #64748b;
        }

        .stat-card-head .stat-icon {
            font-size: 20px;
        }

        .stat-number {
            font-size: 34px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -1px;
            line-height: 1;
            margin-bottom: 6px;
        }

        .stat-subtext {
            font-size: 12px;
            color: #64748b;
        }

        .stat-card.stat-alert {
            border-color: #f59e0b;
            background: #fffbeb;
        }

        .stat-card.stat-alert .stat-number {
            color: #b45309;
        }

        /* =========================================================
           3 & 4. SQUARE 3 GRID FOR BOOKINGS & REGISTRATIONS
        ========================================================= */
        .dashboard-section-block {
            margin-bottom: 40px;
        }

        .square-cards-3grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
        }

        .dash-square-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 10px;
            padding: 20px;
            cursor: pointer;
            transition: 0.2s ease;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            position: relative;
            min-height: 230px;
            min-width: 0 !important;
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            overflow: hidden !important;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
        }

        .dash-square-card:hover {
            border-color: #111111;
            transform: translateY(-3px);
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.08);
        }

        .card-top-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }

        .badge-id {
            font-size: 12px;
            font-weight: 800;
            color: #2563eb;
            background: #eff6ff;
            padding: 3px 8px;
            border-radius: 4px;
        }

        .badge-date {
            font-size: 11.5px;
            font-weight: 600;
            color: #64748b;
        }

        .card-meta-box {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 12px;
        }

        .card-avatar-circle {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #f1f5f9;
            color: #1e293b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 14px;
            flex-shrink: 0;
            border: 1px solid #e2e8f0;
        }

        .card-avatar-circle.avatar-provider {
            background: #ede9fe;
            color: #6d28d9;
            border-color: #ddd6fe;
        }

        .card-avatar-circle.avatar-customer {
            background: #e0f2fe;
            color: #0369a1;
            border-color: #bae6fd;
        }

        .card-person-name {
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.3;
        }

        .card-person-sub {
            font-size: 11.5px;
            color: #64748b;
            word-break: break-all;
            margin-top: 2px;
        }

        .card-middle-info {
            padding: 10px 12px;
            background: #f8fafc;
            border: 1px solid #f1f5f9;
            border-radius: 6px;
            margin-bottom: 14px;
            min-width: 0 !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            overflow: hidden !important;
        }

        .card-service-title {
            font-size: 13px;
            font-weight: 700;
            color: #111111;
            display: block;
            margin-bottom: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            min-width: 0;
            max-width: 100%;
        }

        .card-chips-row {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px;
            font-size: 11px;
            color: #64748b;
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
        }

        .card-foot-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
            margin-top: auto;
        }

        .card-price-amount {
            font-size: 15px;
            font-weight: 800;
            color: #0f172a;
        }

        .btn-card-popup {
            font-size: 11.5px;
            font-weight: 700;
            color: #111111;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 5px 11px;
            border-radius: 5px;
            transition: 0.2s ease;
        }

        .dash-square-card:hover .btn-card-popup {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }

        /* STATUS BADGES */
        .status-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 4px;
            text-transform: capitalize;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status-quote {
            background: #ede9fe;
            color: #6d28d9;
        }

        .status-confirmed,
        .status-accepted,
        .status-completed,
        .status-active {
            background: #d1fae5;
            color: #065f46;
        }

        .status-cancelled,
        .status-rejected,
        .status-blocked {
            background: #fee2e2;
            color: #991b1b;
        }

        .role-pill {
            display: inline-block;
            font-size: 10.5px;
            font-weight: 800;
            padding: 3px 7px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .role-customer {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .role-provider {
            background: #faf5ff;
            color: #7e22ce;
            border: 1px solid #e9d5ff;
        }

        .dash-user-tags {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
            width: 100% !important;
            max-width: 100% !important;
            min-width: 0 !important;
            box-sizing: border-box;
        }

        .dash-user-tags .role-pill,
        .dash-user-tags .status-badge {
            flex: 1 1 0 !important;
            width: 50% !important;
            min-width: 0 !important;
            height: 30px !important;
            padding: 0 8px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            border-radius: 6px !important;
            font-size: 11.5px !important;
            font-weight: 700 !important;
            letter-spacing: 0.3px !important;
            box-sizing: border-box !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            text-transform: capitalize !important;
        }

        /* =========================================================
           INTERACTIVE POP-UP MODALS
        ========================================================= */
        .dash-modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 20px;
            box-sizing: border-box;
        }

        .dash-modal-overlay.active {
            display: flex;
        }

        .dash-modal-frame {
            background: #ffffff;
            width: 100%;
            max-width: 620px;
            border-radius: 14px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            overflow: hidden;
            display: flex;
            flex-direction: column;
            max-height: 88vh;
            border: 1px solid #e2e8f0;
            animation: modalFadeIn 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.96) translateY(8px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }

        .dash-modal-head {
            padding: 16px 20px;
            background: #ffffff;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .dash-modal-head h3 {
            margin: 0;
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
        }

        .dash-modal-close-btn {
            background: #f1f5f9;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 6px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            color: #64748b;
            transition: 0.2s ease;
        }

        .dash-modal-close-btn:hover {
            background: #e2e8f0;
            color: #0f172a;
        }

        .dash-modal-body {
            padding: 22px 24px;
            overflow-y: auto;
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .dash-modal-foot {
            padding: 14px 20px;
            background: #f8fafc;
            border-top: 1px solid #eeeeee;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
        }

        .modal-btn-close {
            padding: 8px 16px;
            font-size: 12px;
            font-weight: 700;
            color: #475569;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            cursor: pointer;
            transition: 0.2s;
        }

        .modal-btn-close:hover {
            background: #f1f5f9;
            color: #0f172a;
        }

        .modal-btn-primary {
            padding: 8px 16px;
            font-size: 12px;
            font-weight: 700;
            color: #ffffff;
            background: #111111;
            border: 1px solid #111111;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .modal-btn-primary:hover {
            background: #333333;
        }

        /* MODAL CONTENT PILLS */
        .modal-pill-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }

        .modal-pill-item {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
        }

        .modal-pill-item small {
            display: block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            margin-bottom: 2px;
        }

        .modal-pill-item strong {
            font-size: 13.5px;
            color: #0f172a;
            word-break: break-word;
        }

        .modal-info-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px 14px;
        }

        .modal-info-box h5 {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            margin-bottom: 6px;
        }

        /* RESPONSIVE LAYOUT */
        @media (min-width: 651px) and (max-width: 1024px) {
            .square-cards-3grid {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 18px !important;
            }
        }

        @media (max-width: 650px) {
            .mgmt-grid-2x2,
            .stats-grid-2x2 {
                grid-template-columns: minmax(0, 1fr) !important;
                gap: 16px !important;
            }
            .square-cards-3grid {
                grid-template-columns: minmax(0, 1fr) !important;
                gap: 16px !important;
            }
            .modal-pill-grid {
                grid-template-columns: minmax(0, 1fr) !important;
            }
            .dashboard-header {
                padding: 24px 0 16px !important;
            }
            .welcome-meta {
                flex-direction: column !important;
                align-items: flex-start !important;
                gap: 12px !important;
            }
            .section-header-wrap {
                flex-direction: column !important;
                align-items: flex-start !important;
                gap: 8px !important;
            }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<?php $active_nav = 'dashboard'; require_once __DIR__ . '/../includes/header_admin.php'; ?>

<!-- MAIN CONTENT -->
<main class="container">
    
    <!-- HEADER -->
    <div class="dashboard-header">
        <div class="welcome-meta">
            <div class="welcome-meta-text">
                <small>ADMINISTRATOR CONSOLE</small>
                <h1>Welcome Back, <?php echo htmlspecialchars($adminName); ?></h1>
            </div>
            <div class="admin-status-pill">
                <span class="pulse-dot"></span>
                <span>System Operational</span>
            </div>
        </div>
    </div>

    <!-- 1. CORE MANAGEMENT MODULES (2x2 GRID SQUARE) -->
    <section class="mgmt-section">
        <div class="section-header-wrap">
            <span class="section-label">Core Management Modules</span>
        </div>
        <div class="mgmt-grid-2x2">

            <!-- USERS -->
            <a href="users.php" class="mgmt-card">
                <div>
                    <div class="mgmt-card-top">
                        <div class="mgmt-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                            </svg>
                        </div>
                        <span class="mgmt-count"><?php echo $total_users; ?></span>
                    </div>
                    <h3>Users</h3>
                    <p>Manage customer and provider accounts, review roles, credentials, and statuses.</p>
                </div>
                <div class="mgmt-card-link">
                    <span>Manage Users</span>
                    <span>→</span>
                </div>
            </a>

            <!-- CATEGORIES -->
            <a href="categories.php" class="mgmt-card">
                <div>
                    <div class="mgmt-card-top">
                        <div class="mgmt-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7"></rect>
                                <rect x="14" y="3" width="7" height="7"></rect>
                                <rect x="14" y="14" width="7" height="7"></rect>
                                <rect x="3" y="14" width="7" height="7"></rect>
                            </svg>
                        </div>
                        <span class="mgmt-count"><?php echo $total_categories; ?></span>
                    </div>
                    <h3>Categories</h3>
                    <p>Add, edit, upload category photos and manage creative disciplines.</p>
                </div>
                <div class="mgmt-card-link">
                    <span>Manage Categories</span>
                    <span>→</span>
                </div>
            </a>

            <!-- SERVICES -->
            <a href="services.php" class="mgmt-card">
                <div>
                    <div class="mgmt-card-top">
                        <div class="mgmt-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>
                                <circle cx="12" cy="13" r="4"></circle>
                            </svg>
                        </div>
                        <span class="mgmt-count"><?php echo $total_services; ?></span>
                    </div>
                    <h3>Services</h3>
                    <p>Inspect provider service listings, prices, showcase packages, and approvals.</p>
                </div>
                <div class="mgmt-card-link">
                    <span>Manage Services</span>
                    <span>→</span>
                </div>
            </a>

            <!-- BOOKINGS -->
            <a href="bookings.php" class="mgmt-card">
                <div>
                    <div class="mgmt-card-top">
                        <div class="mgmt-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                        </div>
                        <span class="mgmt-count"><?php echo $total_bookings; ?></span>
                    </div>
                    <h3>Bookings</h3>
                    <p>Monitor platform reservations, direct advance settlements, and completed shoots.</p>
                </div>
                <div class="mgmt-card-link">
                    <span>Manage Bookings</span>
                    <span>→</span>
                </div>
            </a>

        </div>
    </section>

    <!-- 2. SYSTEM METRICS & OVERVIEW (2x2 GRID SQUARE) -->
    <section class="stats-section">
        <div class="section-header-wrap">
            <span class="section-label">System Metrics & Overview</span>
        </div>
        <div class="stats-grid-2x2">

            <!-- Total Customers -->
            <div class="stat-card">
                <div class="stat-card-head">
                    <h4>Total Customers</h4>
                    <span class="stat-icon"><span class="material-symbols-outlined">person</span></span>
                </div>
                <div class="stat-number"><?php echo $total_customers; ?></div>
                <div class="stat-subtext">Registered clients & creative commissioners</div>
            </div>

            <!-- Total Providers -->
            <div class="stat-card">
                <div class="stat-card-head">
                    <h4>Total Providers</h4>
                    <span class="stat-icon"><span class="material-symbols-outlined">photo_camera</span></span>
                </div>
                <div class="stat-number"><?php echo $total_providers; ?></div>
                <div class="stat-subtext">Active verified creative professionals</div>
            </div>

            <!-- Bookings This Month -->
            <div class="stat-card" style="border-color: #111111;">
                <div class="stat-card-head">
                    <h4>Bookings (<?php echo date('M Y'); ?>)</h4>
                    <span class="stat-icon"><span class="material-symbols-outlined">calendar_month</span></span>
                </div>
                <div class="stat-number">+<?php echo $this_month_bookings; ?></div>
                <div class="stat-subtext">Reservations placed in current calendar month</div>
            </div>

            <!-- Pending Bookings -->
            <div class="stat-card <?php echo $pending_bookings > 0 ? 'stat-alert' : ''; ?>">
                <div class="stat-card-head">
                    <h4>Pending Bookings</h4>
                    <span class="stat-icon"><span class="material-symbols-outlined">schedule</span></span>
                </div>
                <div class="stat-number"><?php echo $pending_bookings; ?></div>
                <div class="stat-subtext">
                    <?php echo $pending_bookings > 0 ? 'Requires attention / quotation action' : 'All reservations up to date'; ?>
                </div>
            </div>

        </div>
    </section>

    <!-- 3. RECENT BOOKINGS (3-COLUMN SQUARE CARDS GRID + SEE MORE + POPUP) -->
    <section class="dashboard-section-block">
        <div class="section-header-wrap">
            <div>
                <span class="section-label">Recent Reservations</span>
                <h3 style="font-size: 18px; font-weight: 800; color: #0f172a; margin-top: 2px;">Recent Bookings</h3>
            </div>
            <a href="bookings.php" class="btn-see-more">See More Bookings →</a>
        </div>

        <div class="square-cards-3grid">
            <?php if (!empty($recent_bookings)): ?>
                <?php foreach ($recent_bookings as $b): ?>
                    <?php
                    $st = strtolower($b["status"] ?? "pending");
                    $st_class = "status-pending";
                    if ($st === "quote_sent") $st_class = "status-quote";
                    elseif ($st === "accepted" || $st === "confirmed") $st_class = "status-accepted";
                    elseif ($st === "completed") $st_class = "status-completed";
                    elseif ($st === "cancelled" || $st === "rejected") $st_class = "status-cancelled";

                    $has_quote = !empty($b["final_price"]) && (float)$b["final_price"] > 0;
                    $effective_price = $has_quote ? (float)$b["final_price"] : (float)$b["service_base_price"];
                    $advance_req = round($effective_price * 0.40, 2);

                    $eventDate = !empty($b["booking_date"]) ? date("M d, Y", strtotime($b["booking_date"])) : "TBD";
                    $createdDate = !empty($b["created_at"]) ? date("M d, Y", strtotime($b["created_at"])) : "";

                    $adv_st = strtolower($b["advance_payment_status"] ?? "");
                    $fin_st = strtolower($b["final_payment_status"] ?? "");
                    $adv_amt = !empty($b["advance_amount"]) ? (float)$b["advance_amount"] : $advance_req;
                    $bal_amt = max(0, $effective_price - $adv_amt);

                    $jsonBooking = htmlspecialchars(json_encode([
                        'id' => (int)$b['id'],
                        'booking_date' => $eventDate,
                        'status' => $st,
                        'customer_name' => $b['customer_name'] ?? 'Customer',
                        'customer_email' => $b['customer_email'] ?? '',
                        'provider_name' => $b['provider_name'] ?? 'Creative Specialist',
                        'provider_email' => $b['provider_email'] ?? '',
                        'service_title' => $b['service_title'] ?? 'Service Package',
                        'category_name' => $b['category_name'] ?? 'General',
                        'price' => number_format($effective_price, 0),
                        'has_quote' => $has_quote,
                        'base_price' => number_format((float)$b['service_base_price'], 0),
                        'customer_budget' => !empty($b['customer_budget']) ? number_format((float)$b['customer_budget'], 0) : null,
                        'work_description' => $b['work_description'] ?? '',
                        'advance_status' => $adv_st,
                        'advance_amount' => number_format($adv_amt, 0),
                        'final_status' => $fin_st,
                        'balance_amount' => number_format($bal_amt, 0),
                        'created_at' => $createdDate
                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
                    ?>
                    <div class="dash-square-card" onclick="openAdminBookingModal(<?php echo $jsonBooking; ?>)">
                        <div class="card-top-row">
                            <span class="badge-id">#<?php echo (int)$b["id"]; ?></span>
                            <span class="badge-date"><span class="material-symbols-outlined icon-xs">calendar_month</span> <?php echo htmlspecialchars($eventDate); ?></span>
                        </div>

                        <div class="card-meta-box">
                            <div class="card-avatar-circle avatar-customer">
                                <?php echo strtoupper(substr($b['customer_name'] ?? 'C', 0, 1)); ?>
                            </div>
                            <div style="flex:1; min-width:0;">
                                <div class="card-person-name" title="<?php echo htmlspecialchars($b['customer_name'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($b['customer_name'] ?? 'Customer'); ?>
                                </div>
                                <div class="card-person-sub">
                                    Provider: <strong><?php echo htmlspecialchars($b['provider_name'] ?? 'Provider'); ?></strong>
                                </div>
                            </div>
                        </div>

                        <div class="card-middle-info">
                            <span class="card-service-title" title="<?php echo htmlspecialchars($b['service_title'] ?? ''); ?>">
                                <?php echo htmlspecialchars($b['service_title'] ?? 'Service'); ?>
                            </span>
                            <div class="card-chips-row">
                                <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">folder</span> <?php echo htmlspecialchars($b['category_name'] ?? 'General'); ?></span>
                                <span>•</span>
                                <span class="status-badge <?php echo $st_class; ?>">
                                    <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $st))); ?>
                                </span>
                            </div>
                        </div>

                        <div class="card-foot-row">
                            <div>
                                <span style="font-size:10px; color:#64748b; font-weight:700; text-transform:uppercase;">Agreed / Quote</span>
                                <div class="card-price-amount">₹<?php echo number_format($effective_price, 0); ?></div>
                            </div>
                            <button type="button" class="btn-card-popup">Details <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">arrow_outward</span></button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="grid-column: 1 / -1; padding: 40px; text-align: center; color: #888; background: #fff; border: 1px solid #e8e8e8; border-radius: 8px;">
                    No bookings recorded yet.
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- 4. LATEST REGISTRATIONS (3-COLUMN SQUARE CARDS GRID + SEE MORE + POPUP) -->
    <section class="dashboard-section-block">
        <div class="section-header-wrap">
            <div>
                <span class="section-label">User Management</span>
                <h3 style="font-size: 18px; font-weight: 800; color: #0f172a; margin-top: 2px;">Latest Registrations</h3>
            </div>
            <a href="users.php" class="btn-see-more">See More Users →</a>
        </div>

        <div class="square-cards-3grid">
            <?php if (!empty($recent_users)): ?>
                <?php foreach ($recent_users as $u): ?>
                    <?php
                    $role = strtolower($u['role'] ?? 'customer');
                    $ust = strtolower($u['status'] ?? 'active');
                    $st_class = ($ust === 'blocked') ? 'status-blocked' : 'status-active';
                    $role_avatar_cls = ($role === 'provider') ? 'avatar-provider' : 'avatar-customer';
                    $joinedDate = !empty($u['created_at']) ? date("M d, Y", strtotime($u['created_at'])) : "Recent";

                    $jsonUser = htmlspecialchars(json_encode([
                        'id' => (int)$u['id'],
                        'name' => $u['name'] ?? 'User',
                        'email' => $u['email'] ?? '',
                        'role' => $role,
                        'status' => $ust,
                        'joined_date' => $joinedDate,
                        'profession' => $u['profession'] ?? '',
                        'location' => $u['location'] ?? 'India',
                        'experience' => (int)($u['experience'] ?? 0),
                        'bookings_count' => (int)($u['bookings_count'] ?? 0)
                    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
                    ?>
                    <div class="dash-square-card" onclick="openAdminUserModal(<?php echo $jsonUser; ?>)">
                        <!-- Row 1: Name and Email Only -->
                        <div class="card-meta-box" style="margin-bottom: 12px;">
                            <div class="card-avatar-circle <?php echo $role_avatar_cls; ?>">
                                <?php echo strtoupper(substr($u['name'] ?? 'U', 0, 1)); ?>
                            </div>
                            <div style="flex:1; min-width:0;">
                                <div class="card-person-name" title="<?php echo htmlspecialchars($u['name'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($u['name'] ?? 'User'); ?>
                                </div>
                                <div class="card-person-sub" title="<?php echo htmlspecialchars($u['email'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($u['email'] ?? ''); ?>
                                </div>
                            </div>
                        </div>

                        <!-- Row 2: Provider and Active Tags (Exact Same Size Box) -->
                        <div class="dash-user-tags">
                            <span class="role-pill role-<?php echo $role; ?>">
                                <span class="material-symbols-outlined" style="font-size:14px; margin-right:4px; vertical-align:middle;">
                                    <?php echo $role === 'provider' ? 'storefront' : 'person'; ?>
                                </span>
                                <?php echo ucfirst($role); ?>
                            </span>
                            <span class="status-badge <?php echo $st_class; ?>">
                                <span class="status-dot" style="width:6px; height:6px; border-radius:50%; display:inline-block; margin-right:5px; background:currentColor;"></span>
                                <?php echo ucfirst($ust); ?>
                            </span>
                        </div>

                        <div class="card-middle-info">
                            <?php if ($role === 'provider'): ?>
                                <span class="card-service-title">
                                    <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">work</span> <?php echo htmlspecialchars(!empty($u['profession']) ? $u['profession'] : 'Creative Specialist'); ?>
                                </span>
                                <div class="card-chips-row">
                                    <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">location_on</span> <?php echo htmlspecialchars(!empty($u['location']) ? $u['location'] : 'India'); ?></span>
                                    <?php if (!empty($u['experience']) && (int)$u['experience'] > 0): ?>
                                        <span>•</span>
                                        <span><?php echo (int)$u['experience']; ?>+ Yrs Exp</span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="card-service-title">
                                    <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">person</span> Creative Commissioner
                                </span>
                                <div class="card-chips-row">
                                    <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">assignment</span> <?php echo (int)$u['bookings_count']; ?> Bookings Placed</span>
                                    <span>•</span>
                                    <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> Verified Client</span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="card-foot-row">
                            <div>
                                <span style="font-size:10px; color:#64748b; font-weight:700; text-transform:uppercase;">Joined On</span>
                                <div style="font-size:12px; font-weight:700; color:#334155;"><?php echo htmlspecialchars($joinedDate); ?></div>
                            </div>
                            <button type="button" class="btn-card-popup">Inspect <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">arrow_outward</span></button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="grid-column: 1 / -1; padding: 40px; text-align: center; color: #888; background: #fff; border: 1px solid #e8e8e8; border-radius: 8px;">
                    No registered users recorded yet.
                </div>
            <?php endif; ?>
        </div>
    </section>

</main>

<!-- =========================================================
     POP-UP MODAL 1: BOOKING DETAILS MODAL
========================================================= -->
<div class="dash-modal-overlay" id="adminBookingModalOverlay" onclick="closeAdminBookingModal(event)">
    <div class="dash-modal-frame" data-lenis-prevent onclick="event.stopPropagation()">
        <div class="dash-modal-head">
            <button type="button" class="dash-modal-close-btn" onclick="closeAdminBookingModal()" aria-label="Close modal"><span class="material-symbols-outlined icon-sm">close</span></button>
            <div style="display:flex; align-items:center; gap:10px;">
                <h3 id="bmBookingId">Reservation #000</h3>
                <span id="bmStatusBadge" class="status-badge">Pending</span>
            </div>
        </div>

        <div class="dash-modal-body" id="bmModalBody" data-lenis-prevent>
            <!-- 4-Pill Overview Grid -->
            <div class="modal-pill-grid">
                <div class="modal-pill-item">
                    <small>Service Package</small>
                    <strong id="bmServiceTitle">—</strong>
                </div>
                <div class="modal-pill-item">
                    <small>Scheduled Shoot Date</small>
                    <strong id="bmEventDate">—</strong>
                </div>
                <div class="modal-pill-item">
                    <small>Customer Details</small>
                    <strong id="bmCustomerName">—</strong>
                    <div id="bmCustomerEmail" style="font-size:11px; color:#64748b; margin-top:2px;"></div>
                </div>
                <div class="modal-pill-item">
                    <small>Creative Provider</small>
                    <strong id="bmProviderName">—</strong>
                    <div id="bmProviderEmail" style="font-size:11px; color:#64748b; margin-top:2px;"></div>
                </div>
            </div>

            <!-- Customer Work Requirements & Budget -->
            <div class="modal-info-box" id="bmReqBox">
                <h5>Customer Work Requirements & Budget</h5>
                <div id="bmBudgetRow" style="font-size:12px; font-weight:700; color:#0369a1; margin-bottom:4px;"></div>
                <div id="bmWorkDesc" style="font-size:12px; color:#334155; line-height:1.5;"></div>
            </div>

            <!-- Financials & Milestones -->
            <div class="modal-info-box">
                <h5>Pricing & Settlement Breakdown</h5>
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:6px;">
                    <span style="font-size:12px; color:#64748b;">Agreed Total Price:</span>
                    <strong id="bmPriceVal" style="font-size:16px; color:#0f172a;">₹0</strong>
                </div>
                <div style="display:flex; align-items:center; justify-content:space-between; font-size:12px; color:#64748b; padding-top:6px; border-top:1px dashed #e2e8f0;">
                    <span>40% Advance Settlement:</span>
                    <span id="bmAdvanceStatus" style="font-weight:700;">—</span>
                </div>
                <div style="display:flex; align-items:center; justify-content:space-between; font-size:12px; color:#64748b; padding-top:4px;">
                    <span>60% Balance Settlement:</span>
                    <span id="bmBalanceStatus" style="font-weight:700;">—</span>
                </div>
            </div>
        </div>

        <div class="dash-modal-foot">
            <a href="bookings.php" id="bmGoToBookingBtn" class="modal-btn-primary">Open in Bookings →</a>
        </div>
    </div>
</div>

<!-- =========================================================
     POP-UP MODAL 2: USER DETAILS MODAL
========================================================= -->
<div class="dash-modal-overlay" id="adminUserModalOverlay" onclick="closeAdminUserModal(event)">
    <div class="dash-modal-frame" data-lenis-prevent onclick="event.stopPropagation()">
        <div class="dash-modal-head">
            <button type="button" class="dash-modal-close-btn" onclick="closeAdminUserModal()" aria-label="Close modal"><span class="material-symbols-outlined icon-sm">close</span></button>
            <div style="display:flex; align-items:center; gap:10px;">
                <h3 id="umUserId">User #000</h3>
                <span id="umRoleBadge" class="role-pill">Customer</span>
                <span id="umStatusBadge" class="status-badge">Active</span>
            </div>
        </div>

        <div class="dash-modal-body" id="umModalBody" data-lenis-prevent>
            <!-- User Header Row -->
            <div style="display:flex; align-items:center; gap:14px; padding-bottom:12px; border-bottom:1px solid #f1f5f9;">
                <div id="umAvatarCircle" class="card-avatar-circle" style="width:48px; height:48px; font-size:18px;">U</div>
                <div>
                    <h4 id="umUserName" style="font-size:16px; font-weight:800; color:#0f172a; margin:0;">User Name</h4>
                    <div id="umUserEmail" style="font-size:12px; color:#64748b; margin-top:2px;">user@example.com</div>
                </div>
            </div>

            <!-- User Info Grid -->
            <div class="modal-pill-grid">
                <div class="modal-pill-item">
                    <small>User ID</small>
                    <strong id="umPillId">#0</strong>
                </div>
                <div class="modal-pill-item">
                    <small>Member Since</small>
                    <strong id="umPillJoined">—</strong>
                </div>
                <div class="modal-pill-item">
                    <small>Platform Role</small>
                    <strong id="umPillRole">—</strong>
                </div>
                <div class="modal-pill-item">
                    <small>Total Bookings</small>
                    <strong id="umPillBookings">0</strong>
                </div>
            </div>

            <!-- Provider Specific Details (if provider) -->
            <div class="modal-info-box" id="umProviderMetaBox" style="display:none;">
                <h5>Professional Talent Credentials</h5>
                <div style="font-size:12.5px; color:#334155; line-height:1.6;">
                    <div><strong>Profession:</strong> <span id="umProf">—</span></div>
                    <div><strong>Location:</strong> <span id="umLoc">—</span></div>
                    <div><strong>Experience:</strong> <span id="umExp">—</span></div>
                </div>
            </div>
        </div>

        <div class="dash-modal-foot">
            <a href="users.php" id="umGoToUserBtn" class="modal-btn-primary">Manage in Users →</a>
        </div>
    </div>
</div>

<!-- FOOTER -->
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<!-- SCRIPTS -->
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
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
    });

    /* =========================================================
       BOOKING POPUP MODAL LOGIC
    ========================================================= */
    function openAdminBookingModal(booking) {
        if (!booking) return;

        document.getElementById('bmBookingId').textContent = 'Reservation #' + booking.id;
        
        const badge = document.getElementById('bmStatusBadge');
        badge.className = 'status-badge status-' + (booking.status === 'accepted' ? 'accepted' : (booking.status === 'completed' ? 'completed' : (booking.status === 'quote_sent' ? 'quote' : (booking.status === 'cancelled' || booking.status === 'rejected' ? 'cancelled' : 'pending'))));
        badge.textContent = booking.status.replace('_', ' ').toUpperCase();

        document.getElementById('bmServiceTitle').textContent = booking.service_title + ' (' + booking.category_name + ')';
        document.getElementById('bmEventDate').textContent = booking.booking_date;
        document.getElementById('bmCustomerName').textContent = booking.customer_name;
        document.getElementById('bmCustomerEmail').textContent = booking.customer_email;
        document.getElementById('bmProviderName').textContent = booking.provider_name;
        document.getElementById('bmProviderEmail').textContent = booking.provider_email;

        // Requirements & Budget
        const bRow = document.getElementById('bmBudgetRow');
        if (booking.customer_budget) {
            bRow.textContent = 'Proposed Client Budget: ₹' + booking.customer_budget;
            bRow.style.display = 'block';
        } else {
            bRow.style.display = 'none';
        }

        const wDesc = document.getElementById('bmWorkDesc');
        wDesc.textContent = booking.work_description || 'No custom work requirements specified.';

        // Financials
        document.getElementById('bmPriceVal').textContent = '₹' + booking.price + (booking.has_quote ? ' (Custom Quote)' : '');
        
        const advEl = document.getElementById('bmAdvanceStatus');
        if (booking.advance_status === 'provider_received' || booking.advance_status === 'completed') {
            advEl.innerHTML = '<span style="color:#059669;"><span class="material-symbols-outlined icon-chip">check_circle</span> ₹' + booking.advance_amount + ' (Confirmed Received)</span>';
        } else if (booking.advance_status === 'customer_paid') {
            advEl.innerHTML = '<span style="color:#2563eb;"><span class="material-symbols-outlined icon-chip">schedule</span> Paid by Client (Verifying)</span>';
        } else {
            advEl.innerHTML = '<span style="color:#d97706;"><span class="material-symbols-outlined icon-chip">schedule</span> Awaiting 40% Advance (₹' + booking.advance_amount + ')</span>';
        }

        const finEl = document.getElementById('bmBalanceStatus');
        if (booking.final_status === 'completed' && booking.advance_status === 'completed') {
            finEl.innerHTML = '<span style="color:#059669;"><span class="material-symbols-outlined icon-chip">check_circle</span> 100% Fully Settled</span>';
        } else if (booking.final_status === 'customer_paid') {
            finEl.innerHTML = '<span style="color:#2563eb;"><span class="material-symbols-outlined icon-chip">schedule</span> 60% Sent by Client</span>';
        } else if (booking.status === 'completed') {
            finEl.innerHTML = '<span style="color:#b45309;"><span class="material-symbols-outlined icon-chip">credit_card</span> 60% Balance Due (₹' + booking.balance_amount + ')</span>';
        } else {
            finEl.innerHTML = '<span style="color:#64748b;">Pending Shoot Completion</span>';
        }

        // Link button
        document.getElementById('bmGoToBookingBtn').href = 'bookings.php?search=' + encodeURIComponent(booking.id);

        const overlay = document.getElementById('adminBookingModalOverlay');
        overlay.classList.add('active');

        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';

        const mBody = document.getElementById('bmModalBody');
        if (mBody) mBody.scrollTop = 0;
    }

    function closeAdminBookingModal(e) {
        if (e && e.target && e.target.id !== 'adminBookingModalOverlay' && !e.target.classList.contains('dash-modal-close-btn') && !e.target.classList.contains('modal-btn-close')) {
            return;
        }
        const overlay = document.getElementById('adminBookingModalOverlay');
        if (overlay) overlay.classList.remove('active');

        if (lenis) lenis.start();
        document.body.style.overflow = '';
    }

    /* =========================================================
       USER POPUP MODAL LOGIC
    ========================================================= */
    function openAdminUserModal(user) {
        if (!user) return;

        document.getElementById('umUserId').textContent = 'User #' + user.id;
        
        const rBadge = document.getElementById('umRoleBadge');
        rBadge.className = 'role-pill role-' + user.role;
        rBadge.textContent = user.role.toUpperCase();

        const sBadge = document.getElementById('umStatusBadge');
        sBadge.className = 'status-badge status-' + (user.status === 'blocked' ? 'blocked' : 'active');
        sBadge.textContent = user.status.toUpperCase();

        const av = document.getElementById('umAvatarCircle');
        av.className = 'card-avatar-circle avatar-' + user.role;
        av.textContent = (user.name || 'U').charAt(0).toUpperCase();

        document.getElementById('umUserName').textContent = user.name;
        document.getElementById('umUserEmail').textContent = user.email;

        document.getElementById('umPillId').textContent = '#' + user.id;
        document.getElementById('umPillJoined').textContent = user.joined_date;
        document.getElementById('umPillRole').textContent = user.role.toUpperCase();
        document.getElementById('umPillBookings').textContent = user.bookings_count;

        const pBox = document.getElementById('umProviderMetaBox');
        if (user.role === 'provider') {
            pBox.style.display = 'block';
            document.getElementById('umProf').textContent = user.profession || 'Creative Professional';
            document.getElementById('umLoc').textContent = user.location || 'India';
            document.getElementById('umExp').textContent = (user.experience > 0 ? user.experience + ' Years Experience' : 'Not Specified');
        } else {
            pBox.style.display = 'none';
        }

        document.getElementById('umGoToUserBtn').href = 'users.php?search=' + encodeURIComponent(user.email);

        const overlay = document.getElementById('adminUserModalOverlay');
        overlay.classList.add('active');

        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';

        const mBody = document.getElementById('umModalBody');
        if (mBody) mBody.scrollTop = 0;
    }

    function closeAdminUserModal(e) {
        if (e && e.target && e.target.id !== 'adminUserModalOverlay' && !e.target.classList.contains('dash-modal-close-btn') && !e.target.classList.contains('modal-btn-close')) {
            return;
        }
        const overlay = document.getElementById('adminUserModalOverlay');
        if (overlay) overlay.classList.remove('active');

        if (lenis) lenis.start();
        document.body.style.overflow = '';
    }

    // ESC key listener to close active modals
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const bModal = document.getElementById('adminBookingModalOverlay');
            if (bModal && bModal.classList.contains('active')) {
                closeAdminBookingModal();
            }
            const uModal = document.getElementById('adminUserModalOverlay');
            if (uModal && uModal.classList.contains('active')) {
                closeAdminUserModal();
            }
        }
    });
</script>

</body>
</html>