<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
require_once __DIR__ . "/../config/database.php";

/* Ensure min_price & max_price columns exist */
$col_check = mysqli_query($conn, "SHOW COLUMNS FROM services LIKE 'min_price'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    @mysqli_query($conn, "ALTER TABLE services ADD COLUMN min_price DECIMAL(10,2) DEFAULT NULL AFTER price, ADD COLUMN max_price DECIMAL(10,2) DEFAULT NULL AFTER min_price");
    @mysqli_query($conn, "UPDATE services SET min_price = price, max_price = price WHERE min_price IS NULL");
}

/* =========================================================
   CHECK LOGIN
========================================================= */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "provider") {
    header("Location: ../login.php");
    exit;
}

$user_id = $_SESSION["user_id"];
$user_name = $_SESSION["name"] ?? "Creative Professional";

/* =========================================================
   GET PROVIDER PROFILE
========================================================= */
$p_stmt = mysqli_prepare($conn, "SELECT id, profession, location, profile_image FROM provider_profiles WHERE user_id = ?");
mysqli_stmt_bind_param($p_stmt, "i", $user_id);
mysqli_stmt_execute($p_stmt);
$profile_res = mysqli_stmt_get_result($p_stmt);
$profile = mysqli_fetch_assoc($profile_res);
mysqli_stmt_close($p_stmt);

if (!$profile) {
    // Automatically create profile record
    $create_stmt = mysqli_prepare($conn, "INSERT INTO provider_profiles (user_id, profession) VALUES (?, 'Creative Professional')");
    mysqli_stmt_bind_param($create_stmt, "i", $user_id);
    mysqli_stmt_execute($create_stmt);
    $provider_id = mysqli_insert_id($conn);
    mysqli_stmt_close($create_stmt);
} else {
    $provider_id = (int)$profile["id"];
}

/* =========================================================
   STATISTICS
========================================================= */
// Total Services
$r_serv = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services WHERE provider_id = {$provider_id}");
$total_services = ($r_serv && $row = mysqli_fetch_assoc($r_serv)) ? (int)$row["total"] : 0;

// Pending Bookings (Bookings accepted where work is remaining)
$r_pend = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE provider_id = {$provider_id} AND status = 'accepted'");
$pending_bookings = ($r_pend && $row = mysqli_fetch_assoc($r_pend)) ? (int)$row["total"] : 0;

// Completed Bookings
$r_comp = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE provider_id = {$provider_id} AND status = 'completed'");
$completed_bookings = ($r_comp && $row = mysqli_fetch_assoc($r_comp)) ? (int)$row["total"] : 0;

// Bookings This Month (Auto-refreshes every month! Cancelled bookings do not count)
$r_month = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE provider_id = {$provider_id} AND status != 'cancelled' AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
$this_month_bookings = ($r_month && $row = mysqli_fetch_assoc($r_month)) ? (int)$row["total"] : 0;

/* =========================================================
   RECENT BOOKINGS (LATEST 3)
========================================================= */
$r_tot_bk = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bookings WHERE provider_id = {$provider_id} AND status != 'cancelled'");
$total_bookings_count = ($r_tot_bk && $row = mysqli_fetch_assoc($r_tot_bk)) ? (int)$row["total"] : 0;

$recent_bookings = mysqli_query($conn, "
    SELECT 
        b.id,
        b.booking_date,
        b.status,
        b.customer_budget,
        b.work_description,
        b.final_price,
        b.message,
        b.created_at,
        u.name AS customer_name,
        u.email AS customer_email,
        s.service_name,
        s.price,
        s.min_price,
        s.max_price,
        c.name AS category_name,
        pay.id AS payment_id,
        pay.amount AS paid_amount,
        pay.payment_status,
        pay.transaction_reference,
        pay.customer_screenshot,
        pay.customer_paid_at,
        pay.provider_received_at,
        b.final_payment_status,
        b.final_paid_at,
        b.final_received_at
    FROM bookings b
    INNER JOIN users u ON b.customer_id = u.id
    INNER JOIN services s ON b.service_id = s.id
    LEFT JOIN categories c ON s.category_id = c.id
    LEFT JOIN (
        SELECT p1.*
        FROM payments p1
        INNER JOIN (
            SELECT booking_id, MAX(id) AS max_id
            FROM payments
            GROUP BY booking_id
        ) p2 ON p1.id = p2.max_id
    ) pay ON b.id = pay.booking_id
    WHERE b.provider_id = {$provider_id}
      AND b.status != 'cancelled'
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 3
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Provider Dashboard | CaptureHub</title>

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
            color: #ffffff;
        }

        .welcome-text p {
            font-size: 14px;
            color: #cccccc;
            max-width: 550px;
            line-height: 1.5;
        }

        .profile-btn {
            background: #ffffff;
            color: #111111;
            font-size: 13px;
            font-weight: 700;
            padding: 12px 22px;
            border-radius: 6px;
            transition: 0.2s ease;
            white-space: nowrap;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }

        .profile-btn:hover {
            background: #e8e8e8;
            color: #111111;
        }

        /* METRICS (2X2 SQUARE GRID: 2 UPPER, 2 DOWN) */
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
            padding: 28px 30px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: 0.2s ease;
        }

        .metric-card:hover {
            transform: translateY(-2px);
            border-color: #111111;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.04);
        }

        .metric-card h4 {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #777777;
            margin-bottom: 6px;
        }

        .metric-card .num {
            font-size: 36px;
            font-weight: 800;
            color: #111111;
            line-height: 1;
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

        .metric-icon-box .material-symbols-outlined {
            font-size: 28px !important;
        }

        /* RECENT BOOKINGS SECTION & HEADER */
        .recent-bookings-section {
            margin-bottom: 60px;
        }

        .recent-bookings-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid #e8e8e8;
        }

        .recent-header-left small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #777777;
            display: block;
            margin-bottom: 4px;
        }

        .recent-header-left h3 {
            font-size: 20px;
            font-weight: 800;
            color: #111111;
        }

        .recent-header-left p {
            font-size: 13px;
            color: #666666;
            margin-top: 2px;
        }

        .btn-view-all-header {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 18px;
            background: #111111;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            border-radius: 8px;
            border: 1px solid #111111;
            transition: all 0.2s ease;
            text-decoration: none;
        }

        .btn-view-all-header:hover {
            background: #333333;
            transform: translateY(-1px);
        }

        html.dark-theme .recent-bookings-header {
            border-bottom-color: #1e293b;
        }

        html.dark-theme .recent-header-left small {
            color: #94a3b8;
        }

        html.dark-theme .recent-header-left h3 {
            color: #f8fafc;
        }

        html.dark-theme .recent-header-left p {
            color: #94a3b8;
        }

        html.dark-theme .btn-view-all-header {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        html.dark-theme .btn-view-all-header:hover {
            background: #ffffff;
        }

        /* 3-COLUMN RECENT BOOKINGS CARDS GRID */
        .orders-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 24px;
        }

        .order-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 16px;
            cursor: pointer;
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
            min-height: 250px;
        }

        .order-card:hover {
            transform: translateY(-3px);
            border-color: #111111;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.07);
        }

        /* CARD ROW 1: ID, DATE, NAME, EMAIL, SERVICE */
        .card-row-top {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .card-header-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 2px;
        }

        .card-id-badge {
            font-size: 11px;
            font-weight: 800;
            background: #f1f5f9;
            color: #475569;
            padding: 3px 8px;
            border-radius: 4px;
            letter-spacing: 0.5px;
        }

        .card-event-date {
            font-size: 11px;
            font-weight: 700;
            color: #1e293b;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 3px 8px;
            border-radius: 4px;
            white-space: nowrap;
        }

        .card-client-name {
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .card-client-email {
            font-size: 12px;
            color: #64748b;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .card-service-title {
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            background: #f8fafc;
            padding: 6px 10px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            margin-top: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* CARD ROW 2: STATUS & PAYMENT BADGES */
        .card-row-status {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            padding-top: 10px;
            border-top: 1px dashed #e2e8f0;
        }

        .status-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 8px;
            border-radius: 4px;
            text-transform: capitalize;
            line-height: 1.2;
        }

        .status-pending {
            background: #fef3c7;
            color: #92400e;
            border: 1px solid #fde68a;
        }

        .status-quote {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        .status-accepted {
            background: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }

        .status-completed {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .status-cancelled,
        .status-rejected {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .pay-chip {
            font-size: 10px;
            font-weight: 700;
            padding: 3px 7px;
            border-radius: 4px;
            line-height: 1.2;
        }
        .pay-chip-confirmed {
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
        }
        .pay-chip-pending {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        /* CARD ROW 3: FINAL PRICE & ACTION */
        .card-row-bottom {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
        }

        .card-price-wrap small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            margin-bottom: 2px;
        }

        .card-price-wrap .price-val {
            font-size: 17px;
            font-weight: 800;
            color: #0f172a;
            white-space: nowrap;
        }

        .card-actions-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .card-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s ease;
            text-decoration: none;
            white-space: nowrap;
        }

        .card-btn-primary {
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
        }
        .card-btn-primary:hover {
            background: #333333;
        }

        .card-btn-green {
            background: #059669;
            color: #ffffff;
            border: 1px solid #059669;
        }
        .card-btn-green:hover {
            background: #047857;
        }

        .card-btn-emerald {
            background: #10b981;
            color: #ffffff;
            border: 1px solid #10b981;
        }
        .card-btn-emerald:hover {
            background: #059669;
        }

        .card-btn-locked {
            background: #f1f5f9;
            color: #64748b;
            border: 1px dashed #cbd5e1;
            cursor: not-allowed;
            font-size: 11px;
            padding: 6px 10px;
        }

        .card-btn-outline {
            background: #ffffff;
            color: #111111;
            border: 1px solid #cbd5e1;
        }
        .card-btn-outline:hover {
            background: #f8fafc;
            border-color: #111111;
        }

        /* EMPTY STATE CARD */
        .empty-bookings-card {
            grid-column: 1 / -1;
            background: #ffffff;
            border: 1px dashed #d1d5db;
            border-radius: 12px;
            padding: 48px 24px;
            text-align: center;
        }

        .empty-bookings-icon {
            font-size: 42px;
            margin-bottom: 12px;
        }

        .empty-bookings-card h4 {
            font-size: 18px;
            font-weight: 800;
            color: #111111;
            margin-bottom: 6px;
        }

        .empty-bookings-card p {
            font-size: 14px;
            color: #666666;
            margin-bottom: 20px;
        }

        html.dark-theme .empty-bookings-card {
            background: #0f172a;
            border-color: #1e293b;
        }

        html.dark-theme .empty-bookings-card h4 {
            color: #f8fafc;
        }

        html.dark-theme .empty-bookings-card p {
            color: #94a3b8;
        }

        /* SEE MORE FOOTER BAR */
        .see-more-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-top: 8px;
        }

        .btn-see-more {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 13px 28px;
            background: #ffffff;
            border: 1.5px solid #111111;
            border-radius: 10px;
            color: #111111;
            font-size: 14px;
            font-weight: 800;
            text-decoration: none;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
            transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .btn-see-more:hover {
            background: #111111;
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
        }

        html.dark-theme .btn-see-more {
            background: #141416;
            border-color: #3f3f46;
            color: #f4f4f5;
        }

        html.dark-theme .btn-see-more:hover {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        /* SQUARE FRAME POP-UP MODAL */
        .booking-modal-overlay {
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

        .booking-modal-overlay.active {
            display: flex;
            animation: modalFadeIn 0.2s ease-out;
        }

        .booking-modal-frame {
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

        .modal-frame-head {
            padding: 18px 22px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: #fafafa;
            flex-shrink: 0;
        }

        .modal-close-btn {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            color: #475569;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .modal-close-btn:hover {
            background: #fee2e2;
            color: #dc2626;
            border-color: #fca5a5;
        }

        .modal-frame-body {
            padding: 22px;
            overflow-y: auto !important;
            overflow-x: hidden;
            flex: 1 1 auto;
            min-height: 0;
            max-height: calc(88vh - 72px);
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

        .modal-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 14px 16px;
        }

        .modal-grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .modal-pill {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
        }

        .modal-pill small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }

        .modal-pill strong {
            font-size: 15px;
            color: #0f172a;
        }

        .modal-footer-actions {
            padding-top: 14px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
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

        @media (max-width: 990px) {
            .orders-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 18px;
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
            .welcome-hero {
                padding: 30px 24px;
            }
        }

        @media (max-width: 650px) {
            .metrics-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }
            .orders-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            .recent-bookings-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }
            .btn-view-all-header {
                width: 100%;
                justify-content: center;
            }
            .btn-see-more {
                width: 100%;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'dashboard'; require_once __DIR__ . '/../includes/header_provider.php'; ?>

<main class="container">

    <!-- WELCOME BANNER -->
    <div class="welcome-hero">
        <div class="welcome-text">
            <small>CREATIVE TALENT PORTAL</small>
            <h1>Welcome, <?php echo htmlspecialchars($user_name); ?>!</h1>
            <p>Manage your photography & videography packages, set price ranges for client budgets, and track incoming booking requests.</p>
        </div>
        <a href="profile.php" class="profile-btn">Edit My Profile & Portfolio →</a>
    </div>

    <!-- METRICS (2X2 SQUARE GRID: 2 UPPER, 2 DOWN) -->
    <div class="metrics-grid">
        <!-- UPPER ROW 1: TOTAL SERVICES -->
        <a href="services.php" class="metric-card" title="Manage Services">
            <div>
                <h4>Total Services</h4>
                <span class="num"><?php echo $total_services; ?></span>
            </div>
            <div class="metric-icon-box">
                <span class="material-symbols-outlined">photo_camera</span>
            </div>
        </a>

        <!-- UPPER ROW 2: PENDING BOOKINGS -->
        <a href="bookings.php?status=accepted" class="metric-card <?php echo $pending_bookings > 0 ? 'metric-alert' : ''; ?>" title="Pending Bookings">
            <div>
                <h4>Pending Bookings</h4>
                <span class="num"><?php echo $pending_bookings; ?></span>
            </div>
            <div class="metric-icon-box">
                <span class="material-symbols-outlined">schedule</span>
            </div>
        </a>

        <!-- LOWER ROW 1: COMPLETED BOOKINGS -->
        <a href="bookings.php?status=completed" class="metric-card" title="Completed Bookings">
            <div>
                <h4>Completed Bookings</h4>
                <span class="num"><?php echo $completed_bookings; ?></span>
            </div>
            <div class="metric-icon-box">
                <span class="material-symbols-outlined">check_circle</span>
            </div>
        </a>

        <!-- LOWER ROW 2: BOOKINGS THIS MONTH -->
        <a href="bookings.php" class="metric-card" title="Bookings This Month">
            <div>
                <h4>Bookings This Month (<?php echo date('M'); ?>)</h4>
                <span class="num">+<?php echo $this_month_bookings; ?></span>
            </div>
            <div class="metric-icon-box">
                <span class="material-symbols-outlined">trending_up</span>
            </div>
        </a>
    </div>

    <!-- RECENT BOOKINGS (3 SQUARE CARDS & POP-UP MODAL) -->
    <div class="recent-bookings-section">
        <div class="recent-bookings-header">
            <div class="recent-header-left">
                <small>RECENT INQUIRIES</small>
                <h3>Recent Booking Requests</h3>
                <p>Showing your 3 most recent client requests. Click any card to inspect full details & manage quotes.</p>
            </div>
        </div>

        <?php if ($recent_bookings && mysqli_num_rows($recent_bookings) > 0): ?>
            <div class="orders-grid">
                <?php while ($b = mysqli_fetch_assoc($recent_bookings)): ?>
                    <?php
                    $st = strtolower($b["status"] ?? "pending");
                    $st_class = "status-pending";
                    $st_label = '<span class="material-symbols-outlined icon-status">schedule</span> Pending Review';
                    if ($st === "quote_sent") {
                        $st_class = "status-quote";
                        $st_label = '<span class="material-symbols-outlined icon-status">chat</span> Quote Sent';
                    } elseif ($st === "accepted") {
                        $st_class = "status-accepted";
                        $st_label = (($b["payment_status"] ?? "") === "provider_received" || ($b["payment_status"] ?? "") === "completed") ? '<span class="material-symbols-outlined icon-status">celebration</span> Final Booked' : '<span class="material-symbols-outlined icon-status">schedule</span> Advance Pending';
                    } elseif ($st === "completed") {
                        $st_class = "status-completed";
                        $st_label = '<span class="material-symbols-outlined icon-status">check_circle</span> Completed';
                    } elseif ($st === "cancelled" || $st === "rejected") {
                        $st_class = "status-cancelled";
                        $st_label = '<span class="material-symbols-outlined icon-status">cancel</span> Declined';
                    } else {
                        $st_label = ucfirst($st);
                    }

                    $bMin = !empty($b["min_price"]) ? (float)$b["min_price"] : (float)$b["price"];
                    $bMax = !empty($b["max_price"]) ? (float)$b["max_price"] : $bMin;
                    $priceRange = ($bMin != $bMax && $bMax > $bMin) ? "₹" . number_format($bMin, 0) . " - ₹" . number_format($bMax, 0) : "₹" . number_format($bMin, 0);

                    $finalP = !empty($b["final_price"]) ? (float)$b["final_price"] : 0;
                    $budgetP = !empty($b["customer_budget"]) ? (float)$b["customer_budget"] : 0;
                    $effective_price = ($finalP > 0) ? $finalP : ((float)$b["price"] > 0 ? (float)$b["price"] : $bMin);
                    $adv_40 = round($effective_price * 0.40, 2);
                    $bal_due = max(0, $effective_price - $adv_40);

                    $eventDate = !empty($b["booking_date"]) ? date("M d, Y", strtotime($b["booking_date"])) : "TBD";
                    $createdAt = !empty($b["created_at"]) ? date("M d, Y h:i A", strtotime($b["created_at"])) : "";

                    $pay_status = $b["payment_status"] ?? "";
                    $pay_ref = $b["transaction_reference"] ?? "";
                    $pay_date = !empty($b["customer_paid_at"]) ? date("M d, Y h:i A", strtotime($b["customer_paid_at"])) : "";
                    $rec_date = !empty($b["provider_received_at"]) ? date("M d, Y h:i A", strtotime($b["provider_received_at"])) : "";

                    $bDate = $b["booking_date"] ?? "";
                    $todayStr = date('Y-m-d');
                    $canComplete = ($st === 'accepted') && (empty($bDate) || ($bDate <= $todayStr));

                    $modalPayload = [
                        'id' => (int)$b['id'],
                        'status' => $st,
                        'status_label' => $st_label,
                        'status_class' => $st_class,
                        'customer_name' => $b['customer_name'] ?? '',
                        'customer_email' => $b['customer_email'] ?? '',
                        'service_name' => $b['service_name'] ?? '',
                        'category_name' => $b['category_name'] ?? 'General',
                        'event_date' => $eventDate,
                        'created_at' => $createdAt,
                        'price_text' => ($finalP > 0) ? '₹' . number_format($finalP, 0) : $priceRange,
                        'final_price' => $finalP,
                        'budget_price' => $budgetP,
                        'base_price' => $bMin,
                        'advance_40' => $adv_40,
                        'balance_due' => $bal_due,
                        'work_description' => $b['work_description'] ?? '',
                        'message' => $b['message'] ?? '',
                        'pay_status' => $pay_status,
                        'pay_ref' => $pay_ref,
                        'pay_date' => $pay_date,
                        'can_complete' => $canComplete,
                        'final_payment_status' => $b['final_payment_status'] ?? 'pending',
                        'final_paid_at' => !empty($b['final_paid_at']) ? date("M d, Y h:i A", strtotime($b['final_paid_at'])) : '',
                        'final_received_at' => !empty($b['final_received_at']) ? date("M d, Y h:i A", strtotime($b['final_received_at'])) : ''
                    ];
                    $jsonModal = htmlspecialchars(json_encode($modalPayload), ENT_QUOTES, 'UTF-8');
                    ?>

                    <div class="order-card" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                        <!-- ROW 1: ID, DATE, NAME, EMAIL, SERVICE -->
                        <div class="card-row-top">
                            <div class="card-header-meta">
                                <span class="card-id-badge">#<?php echo (int)$b["id"]; ?></span>
                                <span class="card-event-date"><span class="material-symbols-outlined icon-xs">calendar_month</span> <?php echo htmlspecialchars($eventDate); ?></span>
                            </div>
                            <div class="card-client-name" title="<?php echo htmlspecialchars($b["customer_name"]); ?>">
                                <?php echo htmlspecialchars($b["customer_name"]); ?>
                            </div>
                            <div class="card-client-email" title="<?php echo htmlspecialchars($b["customer_email"]); ?>">
                                <?php echo htmlspecialchars($b["customer_email"]); ?>
                            </div>
                            <div class="card-service-title" title="<?php echo htmlspecialchars($b["service_name"]); ?>">
                                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">work</span> <?php echo htmlspecialchars($b["service_name"]); ?>
                            </div>
                        </div>

                        <!-- ROW 2: STATUS & PAYMENT BADGES -->
                        <div class="card-row-status">
                            <span class="status-badge <?php echo $st_class; ?>">
                                <?php echo $st_label; ?>
                            </span>

                            <?php if ($st === "completed"): ?>
                                <?php if (($b["final_payment_status"] ?? "") === "customer_paid"): ?>
                                    <span class="pay-chip pay-chip-pending" style="color:#047857; background:#dcfce7; border-color:#86efac;"><span class="material-symbols-outlined icon-chip">credit_card</span> 60% Paid by Client</span>
                                <?php elseif (($b["final_payment_status"] ?? "") === "completed"): ?>
                                    <span class="pay-chip pay-chip-confirmed"><span class="material-symbols-outlined icon-chip">check_circle</span> 100% Fully Settled</span>
                                <?php else: ?>
                                    <span class="pay-chip pay-chip-pending" style="color:#991b1b; background:#fee2e2; border-color:#fecaca;"><span class="material-symbols-outlined icon-chip">schedule</span> 60% Balance Due</span>
                                <?php endif; ?>
                            <?php elseif ($pay_status === "provider_received" || $pay_status === "completed"): ?>
                                <span class="pay-chip pay-chip-confirmed"><span class="material-symbols-outlined icon-chip">check_circle</span> 40% Confirmed</span>
                            <?php elseif ($pay_status === "customer_paid"): ?>
                                <span class="pay-chip pay-chip-pending"><span class="material-symbols-outlined icon-chip">credit_card</span> 40% Paid</span>
                            <?php elseif ($st === "accepted"): ?>
                                <span class="pay-chip pay-chip-pending" style="color:#d97706; background:#fffbeb; border-color:#fef3c7;"><span class="material-symbols-outlined icon-chip">schedule</span> Dep. Due</span>
                            <?php endif; ?>
                        </div>

                        <!-- ROW 3: FINAL PRICE & ACTION -->
                        <div class="card-row-bottom">
                            <div class="card-price-wrap">
                                <small><?php echo ($finalP > 0) ? 'Final Price' : 'Package Price'; ?></small>
                                <div class="price-val">
                                    <?php echo ($finalP > 0) ? '₹' . number_format($finalP, 0) : htmlspecialchars($priceRange); ?>
                                </div>
                            </div>

                            <div class="card-actions-wrap" onclick="event.stopPropagation()">
                                <?php if ($st === "pending"): ?>
                                    <button type="button" class="card-btn card-btn-primary" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                                        Send Quote →
                                    </button>
                                <?php elseif ($st === "quote_sent"): ?>
                                    <button type="button" class="card-btn card-btn-outline" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">chat</span> Quote Sent
                                    </button>
                                <?php elseif ($st === "accepted" && $pay_status === "customer_paid"): ?>
                                    <a href="bookings.php?action=receive_payment&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-green" onclick="return confirm('Confirm that 40% advance (₹<?php echo number_format($adv_40, 0); ?>) has been received? This will mark the service as Final Booked.');">
                                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> Payment
                                    </a>
                                <?php elseif ($st === "accepted"): ?>
                                    <?php if ($canComplete): ?>
                                        <a href="bookings.php?action=complete&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-emerald" onclick="return confirm('Confirm that shoot work has been completed?');">
                                            <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> Complete
                                        </a>
                                    <?php else: ?>
                                        <span class="card-btn card-btn-locked" title="Work completion unlocks on or after <?php echo htmlspecialchars($eventDate); ?>">
                                            <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">lock</span> Complete
                                        </span>
                                    <?php endif; ?>
                                <?php elseif ($st === "completed" && ($b["final_payment_status"] ?? "") === "customer_paid"): ?>
                                    <a href="bookings.php?action=receive_60_payment&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-green" onclick="return confirm('Confirm that 60% balance (₹<?php echo number_format($bal_due, 0); ?>) has been received? This will mark the booking and service completely completed.');">
                                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> 60% Received
                                    </a>
                                <?php elseif ($st === "completed" && ($b["final_payment_status"] ?? "") === "pending"): ?>
                                    <a href="bookings.php?action=receive_60_payment&id=<?php echo (int)$b['id']; ?>" class="card-btn card-btn-outline" style="border-color:#059669; color:#059669;" onclick="return confirm('Confirm that 60% balance (₹<?php echo number_format($bal_due, 0); ?>) has been received?');">
                                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check_circle</span> 60% Received
                                    </a>
                                <?php else: ?>
                                    <button type="button" class="card-btn card-btn-outline" onclick="openBookingModal(<?php echo $jsonModal; ?>)">
                                        Details →
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>

            <!-- SEE MORE BOOKINGS BAR -->
            <div class="see-more-wrap">
                <a href="bookings.php" class="btn-see-more">
                    See More Bookings (View All <?= $total_bookings_count; ?>) →
                </a>
            </div>
        <?php else: ?>
            <div class="empty-bookings-card">
                <div class="empty-bookings-icon"><span class="material-symbols-outlined" style="font-size:48px;">assignment</span></div>
                <h4>No booking requests received yet</h4>
                <p>When clients send you booking inquiries or request custom quotes, the 3 latest requests will appear here as quick square cards.</p>
                <a href="services.php" class="btn-see-more">Create / Manage Services →</a>
            </div>
        <?php endif; ?>
    </div>

    <!-- SQUARE FRAME POP-UP MODAL -->
    <div class="booking-modal-overlay" id="bookingModalOverlay" onclick="closeBookingModal(event)">
        <div class="booking-modal-frame" onclick="event.stopPropagation()">
            <!-- Modal Header -->
            <div class="modal-frame-head">
                <button type="button" class="modal-close-btn" onclick="closeBookingModal()" aria-label="Close modal"><span class="material-symbols-outlined icon-sm">close</span></button>
                <div style="display:flex; align-items:center; gap:10px;">
                    <span style="font-size:18px; font-weight:800; color:#111111;" id="mBookingId">#0</span>
                    <span class="status-badge" id="mStatusBadge">Pending</span>
                </div>
            </div>

            <!-- Modal Scrollable Body -->
            <div class="modal-frame-body" id="mFrameBody">
                <!-- Client & Service 2x2 Pills -->
                <div class="modal-grid-2">
                    <div class="modal-pill">
                        <small>Client Name</small>
                        <strong id="mClientName">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Client Email</small>
                        <strong id="mClientEmail" style="font-size:13px; word-break:break-all;">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Service Package</small>
                        <strong id="mServiceName">—</strong>
                    </div>
                    <div class="modal-pill">
                        <small>Event Shoot Date</small>
                        <strong id="mEventDate">—</strong>
                    </div>
                </div>

                <!-- Work Description / Client Message -->
                <div class="modal-box" id="mWorkBox">
                    <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#64748b; margin-bottom:6px;">
                        Work Details & Client Request
                    </div>
                    <div id="mBudgetWrap" style="display:none; font-size:12px; font-weight:700; color:#065f46; margin-bottom:8px; background:#ecfdf5; padding:6px 10px; border-radius:6px; border:1px solid #a7f3d0;">
                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">payments</span> Client Budget: ₹<span id="mBudget">0</span>
                    </div>
                    <div id="mWorkDesc" style="font-size:13px; color:#334155; line-height:1.5; white-space:pre-wrap;">
                        —
                    </div>
                </div>

                <!-- Price & Settlement Breakdown -->
                <div class="modal-box">
                    <div style="font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:#64748b; margin-bottom:10px;">
                        Financial & Advance Deposit Breakdown
                    </div>
                    <div class="modal-grid-2">
                        <div class="modal-pill">
                            <small>Total / Quoted Price</small>
                            <strong id="mFinalPrice" style="color:#0f172a;">₹0</strong>
                        </div>
                        <div class="modal-pill">
                            <small>40% Required Advance</small>
                            <strong id="mAdvPrice" style="color:#2563eb;">₹0</strong>
                        </div>
                        <div class="modal-pill">
                            <small>Balance Due on Shoot</small>
                            <strong id="mBalPrice" style="color:#059669;">₹0</strong>
                        </div>
                        <div class="modal-pill">
                            <small>Payment Status</small>
                            <strong id="mPayStatus" style="font-size:13px;">—</strong>
                        </div>
                    </div>
                    <div id="mPayDetails" style="display:none; margin-top:10px; font-size:11px; color:#475569; background:#ffffff; border:1px solid #e2e8f0; border-radius:6px; padding:8px 12px; line-height:1.4;">
                    </div>
                </div>
            </div>

            <!-- PINNED ACTION FOOTER: ALWAYS VISIBLE WITHOUT SCROLLING -->
            <div class="modal-frame-foot" id="mFooterActions">
            </div>
        </div>
    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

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

        // Prevent wheel / touchmove on modal overlay from scrolling background webpage
        const modalOverlay = document.getElementById('bookingModalOverlay');
        const modalFrame = document.querySelector('.booking-modal-frame');
        const modalBody = document.getElementById('mFrameBody');

        if (modalOverlay) {
            modalOverlay.addEventListener('wheel', function(e) {
                if (!modalFrame || !modalFrame.contains(e.target)) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            }, { passive: false });

            modalOverlay.addEventListener('touchmove', function(e) {
                if (!modalFrame || !modalFrame.contains(e.target)) {
                    e.preventDefault();
                    e.stopPropagation();
                }
            }, { passive: false });
        }

        if (modalFrame && modalBody) {
            modalFrame.addEventListener('wheel', function(e) {
                e.stopPropagation();
                if (!modalBody.contains(e.target)) {
                    e.preventDefault();
                    modalBody.scrollTop += e.deltaY;
                }
            }, { passive: false });
        }
    });

    // SQUARE FRAME MODAL LOGIC
    function openBookingModal(data) {
        if (!data) return;
        document.getElementById('mBookingId').innerText = '#' + data.id;
        
        // Status Badge
        const statusBadge = document.getElementById('mStatusBadge');
        statusBadge.className = 'status-badge ' + (data.status_class || '');
        statusBadge.innerHTML = data.status_label || data.status;

        // Client & Service
        document.getElementById('mClientName').innerText = data.customer_name || '—';
        document.getElementById('mClientEmail').innerText = data.customer_email || '—';
        document.getElementById('mServiceName').innerText = data.service_name || '—';
        document.getElementById('mEventDate').innerText = data.event_date || 'TBD';

        // Work Details & Budget
        const budgetWrap = document.getElementById('mBudgetWrap');
        if (data.budget_price && parseFloat(data.budget_price) > 0) {
            budgetWrap.style.display = 'block';
            document.getElementById('mBudget').innerText = Number(data.budget_price).toLocaleString();
        } else {
            budgetWrap.style.display = 'none';
        }

        const workDesc = document.getElementById('mWorkDesc');
        if (data.work_description && data.work_description.trim() !== '') {
            workDesc.innerText = data.work_description;
        } else if (data.message && data.message.trim() !== '') {
            workDesc.innerText = data.message;
        } else {
            workDesc.innerText = 'No special client note provided.';
        }

        // Financial Breakdown
        document.getElementById('mFinalPrice').innerText = data.price_text || '₹0';
        document.getElementById('mAdvPrice').innerText = '₹' + Number(data.advance_40 || 0).toLocaleString();
        document.getElementById('mBalPrice').innerText = '₹' + Number(data.balance_due || 0).toLocaleString();
        
        // Payment Status
        const payStatusEl = document.getElementById('mPayStatus');
        const payDetailsEl = document.getElementById('mPayDetails');
        if (data.pay_status === 'provider_received' || data.pay_status === 'completed') {
            payStatusEl.innerHTML = '<span style="color:#047857; font-weight:700;"><span class="material-symbols-outlined icon-chip">check_circle</span> 40% Confirmed</span>';
            payDetailsEl.style.display = 'block';
            payDetailsEl.innerHTML = '<strong>Advance Settlement:</strong> 40% deposit received. Remaining 60% balance payable upon shoot delivery.';
        } else if (data.pay_status === 'customer_paid') {
            payStatusEl.innerHTML = '<span style="color:#1d4ed8; font-weight:700;"><span class="material-symbols-outlined icon-chip">credit_card</span> Client Paid</span>';
            payDetailsEl.style.display = 'block';
            payDetailsEl.innerHTML = '<strong>Client Submitted:</strong> ' + (data.pay_date || 'Recently') + (data.pay_ref ? ' • Ref: ' + data.pay_ref : '');
        } else if (data.status === 'accepted') {
            payStatusEl.innerHTML = '<span style="color:#d97706; font-weight:700;"><span class="material-symbols-outlined icon-chip">schedule</span> Awaiting Advance</span>';
            payDetailsEl.style.display = 'block';
            payDetailsEl.innerHTML = 'Waiting for client to pay 40% advance deposit.';
        } else {
            payStatusEl.innerHTML = '<span style="color:#64748b;">—</span>';
            payDetailsEl.style.display = 'none';
        }

        // Action Buttons in Modal
        const footerActions = document.getElementById('mFooterActions');
        let actionsHtml = '';

        if (data.status === 'pending') {
            const defaultQuote = (data.budget_price && parseFloat(data.budget_price) > 0) ? Math.round(data.budget_price) : Math.round(data.base_price || 0);
            actionsHtml = `
                <form method="POST" action="bookings.php?action=send_quote&id=${data.id}" style="display:contents;">
                    <div style="grid-column:1/-1; width:100%; display:flex; align-items:center; gap:8px;">
                        <label style="font-size:12px; font-weight:700; color:#334155; white-space:nowrap;">Set Final Quote: ₹</label>
                        <input type="number" name="final_price" min="1" step="any" value="${defaultQuote}" required style="flex:1; padding:10px 12px; border:1px solid var(--border-color); border-radius:8px; font-size:13px; font-weight:700; min-height:44px; box-sizing:border-box;">
                    </div>
                    <button type="submit" class="card-btn card-btn-primary" style="width:100%; min-height:44px;" onclick="return confirm('Send final quote to client?');">Send Final Price →</button>
                    <a href="bookings.php?action=decline&id=${data.id}" class="card-btn card-btn-outline" style="color:#dc2626; border-color:#fca5a5; width:100%; min-height:44px;" onclick="return confirm('Decline this booking request?');">Decline Request</a>
                </form>
            `;
        } else if (data.status === 'quote_sent') {
            actionsHtml = `
                <a href="bookings.php?action=decline&id=${data.id}" class="card-btn card-btn-outline" style="grid-column:1/-1; width:100%; min-height:44px; color:#dc2626; border-color:#fca5a5;" onclick="return confirm('Withdraw this quote?');">Withdraw Quote</a>
            `;
        } else if (data.status === 'accepted' && data.pay_status === 'customer_paid') {
            actionsHtml = `
                <a href="bookings.php?action=receive_payment&id=${data.id}" class="card-btn card-btn-green" style="grid-column:1/-1; width:100%; min-height:44px;" onclick="return confirm('Confirm that 40% advance has been received?');"><span class="material-symbols-outlined icon-xs">check_circle</span> Confirm 40% Payment Received</a>
            `;
        } else if (data.status === 'accepted') {
            if (data.can_complete) {
                actionsHtml = `
                    <a href="bookings.php?action=complete&id=${data.id}" class="card-btn card-btn-emerald" style="grid-column:1/-1; width:100%; min-height:44px;" onclick="return confirm('Confirm that shoot work has been completed?');"><span class="material-symbols-outlined icon-xs">check_circle</span> Mark Work Completed</a>
                `;
            } else {
                actionsHtml = `
                    <span class="card-btn card-btn-locked" style="grid-column:1/-1; width:100%; min-height:44px;" title="Unlocks on or after shoot date"><span class="material-symbols-outlined icon-xs">lock</span> Work Completed (Unlocks on ${data.event_date})</span>
                `;
            }
        } else if (data.status === 'completed') {
            if (data.final_payment_status === 'customer_paid') {
                actionsHtml = `
                    <a href="bookings.php?action=receive_60_payment&id=${data.id}" class="card-btn card-btn-green" style="grid-column:1/-1; width:100%; min-height:44px;" onclick="return confirm('Confirm that 60% balance (₹' + Number(data.balance_due || 0).toLocaleString() + ') has been received? This will mark the booking 100% completed.');"><span class="material-symbols-outlined icon-xs">check_circle</span> I Received 60% Balance Payment</a>
                `;
            } else if (data.final_payment_status === 'completed') {
                actionsHtml = `
                    <div style="grid-column:1/-1; width:100%; text-align:center; font-size:13px; color:#047857; font-weight:700; display:inline-flex; align-items:center; justify-content:center; gap:4px; min-height:44px;">
                        <span class="material-symbols-outlined icon-xs">check_circle</span> 100% Fully Settled & Completed
                    </div>
                `;
            } else {
                actionsHtml = `
                    <a href="bookings.php?action=receive_60_payment&id=${data.id}" class="card-btn card-btn-outline" style="grid-column:1/-1; width:100%; min-height:44px; border-color:#059669; color:#059669;" onclick="return confirm('Confirm that 60% balance (₹' + Number(data.balance_due || 0).toLocaleString() + ') has been received?');"><span class="material-symbols-outlined icon-xs">check_circle</span> I Received 60% Payment (₹${Number(data.balance_due || 0).toLocaleString()})</a>
                `;
            }
        } else {
            actionsHtml = `
                <a href="bookings.php" class="card-btn card-btn-primary" style="grid-column:1/-1; width:100%; min-height:44px;">View in Bookings Page →</a>
            `;
        }

        footerActions.innerHTML = actionsHtml;

        const modal = document.getElementById('bookingModalOverlay');
        modal.classList.add('active');

        // Stop Lenis and lock document scroll
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';

        // Reset scroll position to top
        const modalBody = document.getElementById('mFrameBody');
        if (modalBody) modalBody.scrollTop = 0;
    }

    function closeBookingModal(e) {
        if (e && e.target && e.target.id !== 'bookingModalOverlay' && !e.target.classList.contains('modal-close-btn')) {
            return;
        }
        const modal = document.getElementById('bookingModalOverlay');
        if (modal) {
            modal.classList.remove('active');
        }

        // Resume Lenis and unlock document scroll
        if (lenis) lenis.start();
        document.body.style.overflow = '';
        document.documentElement.style.overflow = '';
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('bookingModalOverlay');
            if (modal && modal.classList.contains('active')) {
                closeBookingModal();
            }
        }
    });
</script>

</body>
</html>