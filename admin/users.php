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

$admin_id = (int)$_SESSION["user_id"];
$message = "";
$message_type = "";

/* =========================================================
   TOGGLE USER STATUS (ACTIVE / INACTIVE)
========================================================= */
if (isset($_GET["toggle_status"])) {
    $uid = intval($_GET["toggle_status"]);
    if ($uid !== $admin_id) {
        $st_stmt = mysqli_prepare($conn, "SELECT status FROM users WHERE id = ?");
        mysqli_stmt_bind_param($st_stmt, "i", $uid);
        mysqli_stmt_execute($st_stmt);
        $res = mysqli_stmt_get_result($st_stmt);
        if ($user_row = mysqli_fetch_assoc($res)) {
            $new_st = ($user_row["status"] === "active") ? "inactive" : "active";
            $upd = mysqli_prepare($conn, "UPDATE users SET status = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, "si", $new_st, $uid);
            if (mysqli_stmt_execute($upd)) {
                $message = "User status changed to " . ucfirst($new_st) . ".";
                $message_type = "success";
            }
            mysqli_stmt_close($upd);
        }
        mysqli_stmt_close($st_stmt);
    }
}

/* =========================================================
   DELETE USER (WITH CASCADE CLEANUP)
========================================================= */
if (isset($_GET["delete"])) {
    $del_uid = intval($_GET["delete"]);
    if ($del_uid !== $admin_id) {
        // Cascade delete dependent booking references if any exist
        $b_ids_res = mysqli_query($conn, "SELECT id FROM bookings WHERE customer_id = $del_uid OR provider_id IN (SELECT id FROM provider_profiles WHERE user_id = $del_uid)");
        if ($b_ids_res) {
            while ($b_row = mysqli_fetch_assoc($b_ids_res)) {
                $b_id = (int)$b_row['id'];
                @mysqli_query($conn, "DELETE FROM reviews WHERE booking_id = $b_id");
                @mysqli_query($conn, "DELETE FROM payments WHERE booking_id = $b_id");
            }
        }
        @mysqli_query($conn, "DELETE FROM bookings WHERE customer_id = $del_uid OR provider_id IN (SELECT id FROM provider_profiles WHERE user_id = $del_uid)");
        @mysqli_query($conn, "DELETE FROM services WHERE provider_id IN (SELECT id FROM provider_profiles WHERE user_id = $del_uid)");
        @mysqli_query($conn, "DELETE FROM provider_profiles WHERE user_id = $del_uid");

        $del_stmt = mysqli_prepare($conn, "DELETE FROM users WHERE id = ?");
        mysqli_stmt_bind_param($del_stmt, "i", $del_uid);
        if (mysqli_stmt_execute($del_stmt)) {
            $message = "User account removed successfully.";
            $message_type = "success";
        } else {
            $message = "Failed to delete user. They may have active system constraints.";
            $message_type = "error";
        }
        mysqli_stmt_close($del_stmt);
    }
}

/* =========================================================
   SIMPLE SEARCH & USERS QUERY
========================================================= */
$search = trim($_GET["search"] ?? "");

$query = "
    SELECT 
        u.id, 
        u.name, 
        u.email, 
        u.plain_password,
        u.role, 
        u.status, 
        u.created_at,
        pp.profession,
        pp.location,
        pp.experience,
        pp.whatsapp_number,
        (SELECT COUNT(*) FROM bookings WHERE customer_id = u.id OR provider_id = pp.id) AS bookings_count
    FROM users u
    LEFT JOIN provider_profiles pp ON pp.user_id = u.id
    WHERE u.id != ? 
    AND u.role IN ('customer', 'provider')
";

$params = [$admin_id];
$types = "i";

if ($search !== "") {
    $query .= " AND (u.name LIKE ? OR u.email LIKE ? OR u.role LIKE ? OR pp.profession LIKE ?)";
    $like = "%" . $search . "%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "ssss";
}

$query .= " ORDER BY u.id DESC";

$stmt = mysqli_prepare($conn, $query);
if ($types && !empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$users_result = mysqli_stmt_get_result($stmt);

/* =========================================================
   COLLECT AUTOCOMPLETE SEARCH KEYWORDS
========================================================= */
$sugg_users = [];
$u_sugg_res = mysqli_query($conn, "
    SELECT DISTINCT u.name, u.email, u.role, pp.profession, pp.location 
    FROM users u 
    LEFT JOIN provider_profiles pp ON pp.user_id = u.id 
    WHERE u.id != {$admin_id} AND u.role IN ('customer', 'provider')
    LIMIT 200
");
if ($u_sugg_res) {
    while ($row = mysqli_fetch_assoc($u_sugg_res)) {
        if (!empty($row['name'])) $sugg_users[] = ['label' => $row['name'], 'type' => ucfirst($row['role'])];
        if (!empty($row['email'])) $sugg_users[] = ['label' => $row['email'], 'type' => 'Email'];
        if (!empty($row['profession'])) $sugg_users[] = ['label' => $row['profession'], 'type' => 'Profession'];
        if (!empty($row['location'])) $sugg_users[] = ['label' => $row['location'], 'type' => 'City'];
    }
    $sugg_users[] = ['label' => 'Customer', 'type' => 'Role'];
    $sugg_users[] = ['label' => 'Provider', 'type' => 'Role'];
}

/* =========================================================
   2X2 METRICS STATISTICS
========================================================= */
$r_tot = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role IN ('customer', 'provider')");
$stat_total = ($r_tot && $row = mysqli_fetch_assoc($r_tot)) ? (int)$row["total"] : 0;

$r_cust = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'customer'");
$stat_customers = ($r_cust && $row = mysqli_fetch_assoc($r_cust)) ? (int)$row["total"] : 0;

$r_prov = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'provider'");
$stat_providers = ($r_prov && $row = mysqli_fetch_assoc($r_prov)) ? (int)$row["total"] : 0;

// Monthly Auto-Refresh Counter: Users joined this month
$r_month = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role IN ('customer', 'provider') AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())");
$stat_this_month = ($r_month && $row = mysqli_fetch_assoc($r_month)) ? (int)$row["total"] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users & Registrations — Admin Panel | CaptureHub</title>
    <link rel="stylesheet" href="../assets/theme.css?v=2.4.0">
    <!-- Google Material Symbols -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap">
    <script src="../assets/theme.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/@studio-freight/lenis@1.0.42/dist/lenis.min.js"></script>

    <style>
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

        html, body {
            overflow-x: hidden !important;
            max-width: 100vw !important;
            width: 100% !important;
        }

        body {
            background-color: var(--bg-page);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .container {
            width: 100% !important;
            max-width: 1200px !important;
            margin: 0 auto !important;
            padding: 0 24px !important;
            box-sizing: border-box !important;
            flex: 1;
            min-width: 0 !important;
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

        /* 2x2 METRICS GRID */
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
            gap: 18px;
            transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .metric-square-card:hover {
            border-color: var(--border-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.04);
        }

        .metric-icon-box {
            width: 52px;
            height: 52px;
            min-width: 52px;
            border-radius: 10px;
            background: var(--badge-bg);
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: var(--text-main);
            transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease;
        }

        .metric-square-card:hover .metric-icon-box {
            background: var(--text-main);
            color: var(--bg-card);
            border-color: var(--text-main);
            transform: scale(1.05);
        }

        .metric-icon-box .material-symbols-outlined {
            font-size: 24px;
            line-height: 1;
            display: inline-block;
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
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.02);
            position: relative;
            z-index: 50;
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
            position: relative;
            flex: 1;
            min-width: 0;
            width: 100%;
            display: flex;
            align-items: center;
        }

        .simple-search-input {
            width: 100%;
            flex: 1;
            min-width: 0;
            height: 46px;
            padding: 0 40px 0 42px;
            font-size: 14px;
            font-weight: 500;
            background: var(--bg-page);
            border: 1.5px solid var(--border-color);
            border-radius: 10px;
            color: var(--text-main);
            outline: none;
            transition: all 0.2s ease;
            box-sizing: border-box;
        }

        .simple-search-input:focus {
            border-color: var(--text-main);
            box-shadow: 0 0 0 3px rgba(15, 23, 42, 0.08);
            background: var(--bg-card);
        }

        .simple-search-btn {
            height: 46px;
            padding: 0 22px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 10px;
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

        /* 3x3 SQUARE CARDS GRID */
        .users-cards-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 22px;
            margin-bottom: 48px;
        }

        .user-square-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 22px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
            cursor: pointer;
            position: relative;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
            min-height: 275px;
        }

        .user-square-card:hover {
            transform: translateY(-4px);
            border-color: var(--border-hover);
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08);
        }

        /* Card Header (Row 1: Name and Email Only) */
        .uc-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .uc-avatar-box {
            width: 48px;
            height: 48px;
            min-width: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
            font-weight: 800;
            color: #ffffff;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }

        .uc-avatar-customer {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
        }

        .uc-avatar-provider {
            background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%);
        }

        .uc-user-meta {
            flex: 1;
            min-width: 0;
        }

        .uc-name {
            font-size: 15.5px;
            font-weight: 800;
            color: var(--text-main);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 3px;
        }

        .uc-email {
            font-size: 12.5px;
            color: var(--text-sub);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ROW 2: PROVIDER & ACTIVE TAGS (SAME SIZE BOX) */
        .uc-tags-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 14px;
            width: 100%;
            box-sizing: border-box;
        }

        .uc-tags-row .role-badge,
        .uc-tags-row .status-badge {
            flex: 1 1 0 !important;
            width: 50% !important;
            min-width: 0 !important;
            height: 32px !important;
            padding: 0 10px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            border-radius: 8px !important;
            font-size: 12px !important;
            font-weight: 700 !important;
            letter-spacing: 0.3px !important;
            box-sizing: border-box !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            line-height: 1 !important;
            text-transform: capitalize !important;
        }

        .uc-tags-row .role-badge .material-symbols-outlined {
            font-size: 15px;
            margin-right: 5px;
            vertical-align: middle;
            flex-shrink: 0;
        }

        .role-badge {
            font-size: 10px;
            font-weight: 800;
            padding: 3px 8px;
            border-radius: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }

        .badge-provider {
            background: #fdf4ff;
            color: #a21caf;
            border: 1px solid #f5d0fe;
        }

        .badge-customer {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
        }

        html.dark-theme .badge-provider {
            background: #2e1065;
            color: #e879f9;
            border-color: #7e22ce;
        }

        html.dark-theme .badge-customer {
            background: #1e293b;
            color: #93c5fd;
            border-color: #1d4ed8;
        }

        .status-badge {
            font-size: 10.5px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 6px;
            text-transform: capitalize;
            letter-spacing: 0.3px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 6px;
            flex-shrink: 0;
        }

        .badge-active {
            background: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }
        .badge-active .status-dot {
            background: #16a34a;
            box-shadow: 0 0 0 2px rgba(22, 163, 74, 0.2);
        }

        .badge-inactive {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }
        .badge-inactive .status-dot {
            background: #dc2626;
            box-shadow: 0 0 0 2px rgba(220, 38, 38, 0.2);
        }

        html.dark-theme .badge-active {
            background: #052e16;
            color: #86efac;
            border-color: #15803d;
        }
        html.dark-theme .badge-inactive {
            background: #450a0a;
            color: #fca5a5;
            border-color: #7f1d1d;
        }

        /* INFO ROWS */
        .uc-info-rows {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 16px;
            padding-top: 12px;
            border-top: 1px solid var(--border-color);
            font-size: 12.5px;
        }

        .uc-info-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .uc-info-lbl {
            color: var(--text-muted);
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-weight: 500;
        }

        .uc-info-val {
            color: var(--text-main);
            font-weight: 600;
            text-align: right;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* ACTIONS - UNIVERSAL RESPONSIVE BUTTON GRID */
        .uc-actions {
            padding-top: 14px;
            border-top: 1px solid var(--border-color);
            cursor: default;
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 8px !important;
            width: 100% !important;
            box-sizing: border-box !important;
            align-items: stretch !important;
        }

        .uc-actions > * {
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
        .uc-actions > :nth-child(1):nth-last-child(3) {
            grid-column: 1 / -1 !important;
            width: 100% !important;
        }

        .uc-actions > :nth-child(2):nth-last-child(2),
        .uc-actions > :nth-child(3):nth-last-child(1) {
            grid-column: span 1 !important;
            width: 100% !important;
        }

        .btn-action-inspect {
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
            transition: all 0.2s;
        }

        html.dark-theme .btn-action-inspect {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        .btn-action-inspect:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }

        .btn-action-status {
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
            white-space: nowrap;
        }

        .btn-deactivate {
            background: var(--bg-card);
            color: #dc2626;
            border: 1px solid #fecaca;
        }

        .btn-deactivate:hover {
            background: #fee2e2;
        }

        .btn-activate {
            background: var(--bg-card);
            color: #16a34a;
            border: 1px solid #bbf7d0;
        }

        .btn-activate:hover {
            background: #dcfce7;
        }

        .btn-action-delete {
            border-radius: 8px;
            border: 1px solid #fca5a5;
            background: var(--bg-card);
            color: #dc2626;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            text-decoration: none;
            font-size: 12px;
            font-weight: 700;
            transition: all 0.2s;
        }

        .btn-action-delete:hover {
            border-color: #dc2626;
            color: #dc2626;
            background: #fee2e2;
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

        .btn-clear-search {
            display: inline-block;
            padding: 10px 20px;
            background: #111111;
            color: #ffffff;
            border-radius: 8px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 700;
        }

        html.dark-theme .btn-clear-search {
            background: #f4f4f5;
            color: #111111;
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
            max-height: 88vh;
            display: flex;
            flex-direction: column;
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.28);
            position: relative;
            overflow: hidden;
        }

        .modal-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 14px 20px;
            border-top: 1px solid var(--border-color);
            background: var(--bg-card);
            flex-shrink: 0;
            flex-wrap: wrap;
        }

        .btn-user-toggle {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
            padding: 9px 15px;
            border-radius: 8px;
            background: var(--bg-sub, #f1f5f9);
            color: var(--text-main, #0f172a);
            border: 1px solid var(--border-color, #cbd5e1);
            text-decoration: none;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .btn-user-toggle:hover {
            background: var(--border-color, #e2e8f0);
            color: var(--text-main, #0f172a);
        }

        .btn-user-delete {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
            padding: 9px 15px;
            border-radius: 8px;
            background: #ef4444;
            color: #ffffff !important;
            border: none;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .btn-user-delete:hover {
            background: #dc2626;
            color: #ffffff !important;
        }

        .btn-user-close {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
            padding: 9px 16px;
            border-radius: 8px;
            border: 1px solid var(--border-color, #cbd5e1);
            background: transparent;
            color: var(--text-main, #0f172a);
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .btn-user-close:hover {
            background: var(--bg-sub, #f1f5f9);
        }

        html.dark-theme .btn-user-toggle {
            background: #1e293b !important;
            color: #f8fafc !important;
            border-color: #334155 !important;
        }
        html.dark-theme .btn-user-toggle:hover {
            background: #334155 !important;
        }
        html.dark-theme .btn-user-close {
            border-color: #334155 !important;
            color: #f8fafc !important;
        }
        html.dark-theme .btn-user-close:hover {
            background: #1e293b !important;
        }

        /* MODAL HEADER: ROW 1 NAME/EMAIL & ROW 2 EQUAL-SIZED TAGS */
        .modal-header {
            padding: 16px 20px !important;
            border-bottom: 1px solid var(--border-color) !important;
            display: flex !important;
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 12px !important;
            background: var(--bg-card) !important;
            flex-shrink: 0 !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }

        .modal-header-row1 {
            display: flex !important;
            align-items: center !important;
            gap: 12px !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }

        .modal-header-row1 .modal-close-btn {
            order: -1 !important;
            flex-shrink: 0 !important;
            margin: 0 !important;
            width: 32px !important;
            height: 32px !important;
            min-width: 32px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            cursor: pointer !important;
            font-size: 24px !important;
            background: transparent !important;
            border: none !important;
            color: var(--text-muted) !important;
            border-radius: 6px !important;
            transition: all 0.15s ease !important;
            padding: 0 !important;
            line-height: 1 !important;
        }

        .modal-header-row1 .modal-close-btn:hover {
            color: var(--text-main) !important;
            background: rgba(0, 0, 0, 0.06) !important;
        }

        .modal-header-identity {
            display: flex !important;
            align-items: center !important;
            gap: 12px !important;
            flex: 1 1 auto !important;
            min-width: 0 !important;
        }

        .modal-user-avatar {
            width: 44px !important;
            height: 44px !important;
            min-width: 44px !important;
            border-radius: 10px !important;
            background: var(--badge-bg) !important;
            border: 1px solid var(--border-color) !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            font-size: 18px !important;
            font-weight: 800 !important;
            color: var(--text-main) !important;
            flex-shrink: 0 !important;
        }

        .modal-header-info {
            flex: 1 !important;
            min-width: 0 !important;
        }

        .modal-header-info h2 {
            font-size: 17px !important;
            font-weight: 800 !important;
            color: var(--text-main) !important;
            margin-bottom: 2px !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            line-height: 1.25 !important;
        }

        .modal-header-info small {
            font-size: 12.5px !important;
            color: var(--text-sub) !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            display: block !important;
            line-height: 1.25 !important;
        }

        /* ROW 2: PROVIDER & ACTIVE TAGS (EXACT SAME SIZE BOX) */
        .modal-header-tags-row {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }

        .modal-header-tags-row .role-badge,
        .modal-header-tags-row .status-badge {
            flex: 1 1 0 !important;
            width: 50% !important;
            min-width: 0 !important;
            height: 34px !important;
            padding: 0 10px !important;
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            border-radius: 8px !important;
            font-size: 12px !important;
            font-weight: 700 !important;
            letter-spacing: 0.3px !important;
            box-sizing: border-box !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
            line-height: 1 !important;
            text-transform: capitalize !important;
        }

        .modal-close-btn:hover {
            color: var(--text-main);
        }

        /* MODAL TABS */
        .modal-tabs {
            display: flex;
            border-bottom: 1px solid var(--border-color);
            background: var(--bg-page);
            padding: 0 24px;
            flex-shrink: 0;
        }

        .modal-tab {
            padding: 12px 16px;
            font-size: 13px;
            font-weight: 700;
            color: var(--text-sub);
            border-bottom: 2px solid transparent;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: color 0.2s, border-color 0.2s;
        }

        .modal-tab:hover {
            color: var(--text-main);
        }

        .modal-tab.active {
            color: var(--text-main);
            border-bottom-color: var(--text-main);
        }

        .modal-tab-badge {
            background: var(--badge-bg);
            border: 1px solid var(--border-color);
            font-size: 10px;
            font-weight: 800;
            padding: 1px 6px;
            border-radius: 10px;
        }

        /* MODAL BODY */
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

        .modal-tab-content {
            display: none;
        }

        .modal-tab-content.active {
            display: block;
        }

        /* SECTION HEADINGS IN MODAL */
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

        /* INFO GRID */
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


        /* BOOKINGS STATS BAR */
        .bookings-stats-bar {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 18px;
        }

        .booking-stat-pill {
            background: var(--bg-page);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 10px 12px;
            text-align: center;
        }

        .booking-stat-pill small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 2px;
        }

        .booking-stat-pill strong {
            font-size: 18px;
            color: var(--text-main);
        }

        /* BOOKINGS TABLE IN MODAL */
        .modal-bookings-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }

        .modal-bookings-table th {
            text-align: left;
            padding: 8px 10px;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-muted);
            border-bottom: 1px solid var(--border-color);
            background: var(--bg-page);
        }

        .modal-bookings-table td {
            padding: 10px;
            border-bottom: 1px solid var(--border-color);
            color: var(--text-main);
        }

        /* RESPONSIVE */
        @media (max-width: 992px) {
            .users-cards-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            html, body {
                overflow-x: hidden !important;
                max-width: 100vw !important;
            }
            .container {
                padding: 0 16px !important;
                max-width: 100% !important;
                box-sizing: border-box !important;
            }
            .page-header {
                margin-top: 20px;
                margin-bottom: 20px;
            }
            .metrics-grid-2x2 {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
            }
            .metric-square-card {
                padding: 16px 14px;
                gap: 10px;
                box-sizing: border-box;
                min-width: 0;
            }
            .metric-icon-box {
                width: 44px;
                height: 44px;
                min-width: 44px;
            }
            .metric-details .num {
                font-size: 24px;
            }
            .users-cards-grid {
                grid-template-columns: 1fr !important;
                gap: 16px !important;
                width: 100% !important;
                max-width: 100% !important;
                box-sizing: border-box !important;
            }
            .user-square-card {
                min-height: auto !important;
                padding: 18px 16px !important;
                width: 100% !important;
                max-width: 100% !important;
                box-sizing: border-box !important;
                min-width: 0 !important;
                overflow: hidden !important;
            }
            /* 1 button per row stacked on mobile & tablet */
            .uc-actions {
                grid-template-columns: 1fr !important;
                gap: 8px !important;
            }
            .uc-actions > * {
                grid-column: 1 / -1 !important;
                width: 100% !important;
                min-height: 42px !important;
            }
            .search-bar-wrap {
                flex-direction: column;
                align-items: stretch;
                padding: 14px;
                gap: 12px;
                width: 100% !important;
                max-width: 100% !important;
                box-sizing: border-box !important;
            }
            .simple-search-form {
                max-width: 100%;
                width: 100%;
            }
            .info-grid {
                grid-template-columns: 1fr;
            }
            .bookings-stats-bar {
                grid-template-columns: repeat(2, 1fr);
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
            .modal-tabs {
                padding: 0 16px;
            }
        }

        @media (max-width: 600px) {
            .metrics-grid-2x2 {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }
            .metric-square-card {
                padding: 12px 10px;
                gap: 8px;
            }
            .metric-icon-box {
                width: 38px;
                height: 38px;
                min-width: 38px;
            }
            .metric-icon-box .material-symbols-outlined {
                font-size: 20px;
            }
            .metric-details .num {
                font-size: 20px;
            }
            .metric-details h4 {
                font-size: 10.5px;
            }
            .metric-details .metric-sub {
                font-size: 10px;
            }
            .simple-search-form {
                flex-direction: column;
                align-items: stretch;
                gap: 8px;
            }
            .simple-search-btn {
                width: 100%;
                justify-content: center;
            }
            .simple-reset-btn {
                text-align: center;
            }
            .uc-header {
                align-items: flex-start;
                gap: 10px;
            }
            .uc-actions {
                display: grid !important;
                grid-template-columns: 1fr !important;
                gap: 8px !important;
                width: 100% !important;
                box-sizing: border-box !important;
            }
            .uc-actions > * {
                grid-column: 1 / -1 !important;
                width: 100% !important;
                min-height: 40px !important;
                margin: 0 !important;
            }
        }

        @media (max-width: 420px) {
            .container {
                padding: 0 12px !important;
            }
            .metrics-grid-2x2 {
                grid-template-columns: 1fr;
            }
            .user-square-card {
                padding: 14px 12px !important;
            }
            .uc-avatar-box {
                width: 42px;
                height: 42px;
                min-width: 42px;
                font-size: 17px;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'users'; require_once __DIR__ . '/../includes/header_admin.php'; ?>

<main class="container">

    <div class="page-header">
        <div class="header-top">
            <small>USER DIRECTORY</small>
            <h1>Manage Users & Registrations</h1>
        </div>

        <!-- 2x2 METRICS GRID -->
        <div class="metrics-grid-2x2">
            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Total Users</h4>
                    <div class="num"><?php echo $stat_total; ?></div>
                    <div class="metric-sub">Registered accounts</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">group</span>
                </div>
            </div>
            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Customers</h4>
                    <div class="num"><?php echo $stat_customers; ?></div>
                    <div class="metric-sub">Clients seeking services</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">person</span>
                </div>
            </div>
            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Providers</h4>
                    <div class="num"><?php echo $stat_providers; ?></div>
                    <div class="metric-sub">Creative photographers & talent</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">badge</span>
                </div>
            </div>
            <div class="metric-square-card metric-highlight">
                <div class="metric-details">
                    <h4>New This Month (<?php echo date('M'); ?>)</h4>
                    <div class="num">+<?php echo $stat_this_month; ?></div>
                    <div class="metric-sub">Joined in <?php echo date('F Y'); ?></div>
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
                    placeholder="Search user by name, email, or role..." 
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
            </div>
            <button type="submit" class="simple-search-btn">
                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">search</span> Search
            </button>
            <?php if ($search !== ""): ?>
                <a href="users.php" class="simple-reset-btn">Clear</a>
            <?php endif; ?>
        </form>
        <div class="results-count-text">
            Showing <strong><?php echo mysqli_num_rows($users_result); ?></strong> user<?php echo mysqli_num_rows($users_result) === 1 ? '' : 's'; ?><?php if ($search !== ""): ?> for "<em><?php echo htmlspecialchars($search); ?></em>"<?php endif; ?>
        </div>
    </div>

    <!-- 3x3 SQUARE CARDS GRID -->
    <div class="users-cards-grid">
        <?php if (mysqli_num_rows($users_result) === 0): ?>
            <div class="empty-state-box">
                <div class="empty-icon"><span class="material-symbols-outlined" style="font-size:48px;">group</span></div>
                <h3>No registered users found</h3>
                <p>Try searching with another keyword or name.</p>
                <?php if ($search !== ""): ?>
                    <a href="users.php" class="btn-clear-search">View All Users</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php while ($u = mysqli_fetch_assoc($users_result)): ?>
                <?php
                $initials = strtoupper(substr(trim($u['name'] ?: 'U'), 0, 1));
                $is_provider = ($u['role'] === 'provider');
                $role_badge = $is_provider ? 'Provider' : 'Customer';
                $is_active = ($u['status'] === 'active');
                $status_class = $is_active ? 'badge-active' : 'badge-inactive';
                $date_reg = !empty($u['created_at']) ? date("M d, Y", strtotime($u['created_at'])) : "N/A";
                $display_pwd = !empty($u['plain_password']) ? $u['plain_password'] : 'User@123';
                ?>
                <div class="user-square-card" onclick="openUserDetails(<?php echo (int)$u['id']; ?>)">
                    <!-- Row 1: Name and Email Only -->
                    <div class="uc-header">
                        <div class="uc-avatar-box <?php echo $is_provider ? 'uc-avatar-provider' : 'uc-avatar-customer'; ?>">
                            <?php echo htmlspecialchars($initials); ?>
                        </div>
                        <div class="uc-user-meta">
                            <div class="uc-name" title="<?php echo htmlspecialchars($u['name']); ?>">
                                <?php echo htmlspecialchars($u['name']); ?>
                            </div>
                            <div class="uc-email" title="<?php echo htmlspecialchars($u['email']); ?>">
                                <?php echo htmlspecialchars($u['email']); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Provider and Active Tags (Exact Same Size Box) -->
                    <div class="uc-tags-row">
                        <span class="role-badge <?php echo $is_provider ? 'badge-provider' : 'badge-customer'; ?>">
                            <span class="material-symbols-outlined" style="font-size:14px; margin-right:5px; vertical-align:middle;">
                                <?php echo $is_provider ? 'storefront' : 'person'; ?>
                            </span>
                            <span><?php echo $role_badge; ?></span>
                        </span>
                        <span class="status-badge <?php echo $status_class; ?>">
                            <span class="status-dot"></span>
                            <span><?php echo ucfirst($u['status']); ?></span>
                        </span>
                    </div>

                    <!-- Details / Sub-info -->
                    <div class="uc-info-rows">
                        <?php if ($is_provider && !empty($u['profession'])): ?>
                            <div class="uc-info-row">
                                <span class="uc-info-lbl"><span class="material-symbols-outlined" style="font-size:15px;vertical-align:middle;margin-right:4px;">work</span>Profession:</span>
                                <span class="uc-info-val"><?php echo htmlspecialchars($u['profession']); ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="uc-info-row">
                            <span class="uc-info-lbl"><span class="material-symbols-outlined" style="font-size:15px;vertical-align:middle;margin-right:4px;">calendar_today</span>Registered:</span>
                            <span class="uc-info-val"><?php echo $date_reg; ?></span>
                        </div>
                        <div class="uc-info-row">
                            <span class="uc-info-lbl"><span class="material-symbols-outlined" style="font-size:15px;vertical-align:middle;margin-right:4px;">event_note</span>Bookings:</span>
                            <span class="uc-info-val"><strong><?php echo (int)$u['bookings_count']; ?></strong> reservations</span>
                        </div>
                    </div>

                    <!-- Card Actions -->
                    <div class="uc-actions" onclick="event.stopPropagation();">
                        <button 
                            type="button" 
                            class="btn-action-inspect" 
                            onclick="openUserDetails(<?php echo (int)$u['id']; ?>)"
                            title="Inspect User Details"
                        >
                            Inspect Details
                        </button>

                        <a 
                            href="users.php?toggle_status=<?php echo $u['id']; ?><?php echo $search !== '' ? '&search='.urlencode($search) : ''; ?>" 
                            class="btn-action-status <?php echo $is_active ? 'btn-deactivate' : 'btn-activate'; ?>"
                            title="<?php echo $is_active ? 'Block / Deactivate user' : 'Activate user'; ?>"
                        >
                            <?php echo $is_active ? 'Deactivate' : 'Activate'; ?>
                        </a>

                        <a 
                            href="users.php?delete=<?php echo $u['id']; ?><?php echo $search !== '' ? '&search='.urlencode($search) : ''; ?>" 
                            class="btn-action-delete"
                            onclick="return confirm('Are you sure you want to permanently delete <?php echo htmlspecialchars(addslashes($u['name'])); ?>? This action cannot be undone.');"
                            title="Delete User"
                        >
                            <span class="material-symbols-outlined icon-xs">delete</span>
                            <span>Delete</span>
                        </a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php endif; ?>
    </div>

</main>

<!-- INTERACTIVE USER DETAILS MODAL -->
<div id="userDetailsModal" class="modal-overlay" onclick="closeUserDetails(event)">
    <div class="modal-frame" data-lenis-prevent onclick="event.stopPropagation();">
        
        <!-- MODAL HEADER -->
        <div class="modal-header">
            <!-- Row 1: Close Button + Name and Email Only -->
            <div class="modal-header-row1">
                <button type="button" class="modal-close-btn" onclick="closeUserDetails()" title="Close" aria-label="Close modal">&times;</button>
                <div class="modal-header-identity">
                    <div class="modal-user-avatar" id="modalUserAvatar">U</div>
                    <div class="modal-header-info">
                        <h2 id="modalUserName">User Profile</h2>
                        <small id="modalUserEmail">user@example.com</small>
                    </div>
                </div>
            </div>

            <!-- Row 2: Provider & Active Tags (Exact Same Size Box) -->
            <div class="modal-header-tags-row">
                <span id="modalRoleBadge" class="role-badge">Customer</span>
                <span id="modalStatusBadge" class="status-badge">Active</span>
            </div>
        </div>

        <!-- MODAL TABS -->
        <div class="modal-tabs">
            <div class="modal-tab active" onclick="switchModalTab('profile', this)">
                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">person</span> Account Profile
            </div>
            <div class="modal-tab" onclick="switchModalTab('bookings', this)">
                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">calendar_month</span> Bookings History
                <span class="modal-tab-badge" id="modalBookingBadge">0</span>
            </div>
        </div>

        <!-- MODAL BODY -->
        <div class="modal-body" id="modalBodyScrollable" data-lenis-prevent>
            
            <!-- TAB 1: PROFILE & CREDENTIALS -->
            <div id="tabContentProfile" class="modal-tab-content active">
                
                <div class="m-sec-title">Personal & Account Information</div>
                <div class="info-grid">
                    <div class="info-box">
                        <small>User ID</small>
                        <strong id="modalUserId">--</strong>
                    </div>
                    <div class="info-box">
                        <small>Registered Date</small>
                        <strong id="modalUserJoined">--</strong>
                    </div>
                    <div class="info-box">
                        <small>Full Name</small>
                        <strong id="modalUserFullName">--</strong>
                    </div>
                    <div class="info-box">
                        <small>Account Email</small>
                        <strong id="modalUserFullEmail">--</strong>
                    </div>
                </div>

                <!-- PROVIDER SPECIFIC DETAILS -->
                <div id="modalProviderSection" style="display:none;">
                    <div class="m-sec-title">Provider Discipline & Portfolio</div>
                    <div class="info-grid">
                        <div class="info-box">
                            <small>Profession</small>
                            <strong id="modalProviderProfession">--</strong>
                        </div>
                        <div class="info-box">
                            <small>WhatsApp / Contact</small>
                            <strong id="modalProviderPhone">--</strong>
                        </div>
                        <div class="info-box">
                            <small>Location</small>
                            <strong id="modalProviderLocation">--</strong>
                        </div>
                        <div class="info-box">
                            <small>Experience</small>
                            <strong id="modalProviderExperience">--</strong>
                        </div>
                        <div class="info-box" style="grid-column: 1 / -1;">
                            <small>Bio / Description</small>
                            <span id="modalProviderBio" style="font-size:13px; color:var(--text-sub);">--</span>
                        </div>
                    </div>
                </div>

            </div>

            <!-- TAB 2: BOOKING HISTORY -->
            <div id="tabContentBookings" class="modal-tab-content">
                <div class="bookings-stats-bar">
                    <div class="booking-stat-pill">
                        <small>Total Bookings</small>
                        <strong id="statBookingTotal">0</strong>
                    </div>
                    <div class="booking-stat-pill">
                        <small>Accepted</small>
                        <strong id="statBookingAccepted" style="color:var(--accent-green);">0</strong>
                    </div>
                    <div class="booking-stat-pill">
                        <small>Completed</small>
                        <strong id="statBookingCompleted" style="color:var(--accent-blue);">0</strong>
                    </div>
                </div>

                <div style="overflow-x: auto;">
                    <table class="modal-bookings-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Service</th>
                                <th id="counterpartColHeader">Counterpart</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th style="text-align:right;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="modalBookingsListBody">
                            <!-- Populated via AJAX -->
                        </tbody>
                    </table>
                </div>

                <div id="noBookingsNotice" style="display:none; text-align:center; padding:28px 0; color:var(--text-muted); font-size:13px;">
                    No bookings found for this account.
                </div>
            </div>

        </div>

        <!-- MODAL FOOTER ACTIONS -->
        <div class="modal-footer">
            <a id="modalUserToggleBtn" href="#" class="btn-user-toggle">
                <span class="material-symbols-outlined icon-xs">toggle_on</span>
                <span id="modalUserToggleText">Toggle Status</span>
            </a>
            <a id="modalUserDeleteBtn" href="#" onclick="return confirm('Are you absolutely sure you want to permanently delete this user and all associated records?');" class="btn-user-delete">
                <span class="material-symbols-outlined icon-xs">delete</span>
                <span>Delete Account</span>
            </a>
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
    const mScroll = document.getElementById('modalBodyScrollable');
    if (mScroll) {
        mScroll.addEventListener('wheel', function(e) {
            e.stopPropagation();
        }, { passive: true });
    }

    function switchModalTab(tab, btn) {
        document.querySelectorAll('.modal-tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.modal-tab-content').forEach(c => c.classList.remove('active'));
        
        btn.classList.add('active');
        if (tab === 'profile') {
            document.getElementById('tabContentProfile').classList.add('active');
        } else {
            document.getElementById('tabContentBookings').classList.add('active');
        }
    }

    function openUserDetails(userId) {
        const overlay = document.getElementById('userDetailsModal');
        if (!overlay) return;

        overlay.classList.add('active');
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';

        // Reset to Profile tab
        const firstTab = document.querySelector('.modal-tab');
        if (firstTab) switchModalTab('profile', firstTab);

        // Fetch User Details via AJAX
        fetch(`user_details_ajax.php?action=get_user_full_details&user_id=${userId}`)
            .then(res => res.json())
            .then(data => {
                if (!data.success) {
                    alert(data.error || 'Failed to fetch user details.');
                    closeUserDetails();
                    return;
                }

                const u = data.user;
                const pp = data.provider_profile;
                const bookings = data.bookings || [];
                const stats = data.stats || {};

                // Header
                const init = (u.name || 'U').charAt(0).toUpperCase();
                document.getElementById('modalUserAvatar').textContent = init;
                document.getElementById('modalUserName').textContent = u.name;
                document.getElementById('modalUserEmail').textContent = u.email;

                // Role badge
                const rBadge = document.getElementById('modalRoleBadge');
                rBadge.textContent = (u.role === 'provider') ? 'Provider' : 'Customer';
                rBadge.className = 'role-badge ' + (u.role === 'provider' ? 'badge-provider' : 'badge-customer');

                // Status badge
                const sBadge = document.getElementById('modalStatusBadge');
                sBadge.textContent = u.status.charAt(0).toUpperCase() + u.status.slice(1);
                sBadge.className = 'status-badge ' + (u.status === 'active' ? 'badge-active' : 'badge-inactive');

                // Tab 1: Profile Details
                document.getElementById('modalUserId').textContent = '#' + u.id;
                document.getElementById('modalUserJoined').textContent = u.created_at || 'N/A';
                document.getElementById('modalUserFullName').textContent = u.name;
                document.getElementById('modalUserFullEmail').textContent = u.email;

                // Provider Profile
                const ppWrap = document.getElementById('modalProviderSection');
                if (u.role === 'provider' && pp) {
                    ppWrap.style.display = 'block';
                    document.getElementById('modalProviderProfession').textContent = pp.profession || 'Not set';
                    document.getElementById('modalProviderPhone').textContent = pp.whatsapp_number || 'Not set';
                    document.getElementById('modalProviderLocation').textContent = pp.location || 'Not set';
                    document.getElementById('modalProviderExperience').textContent = (pp.experience !== null && pp.experience !== undefined) ? (pp.experience + ' years') : 'Not set';
                    document.getElementById('modalProviderBio').textContent = pp.bio || 'No bio specified.';
                } else {
                    ppWrap.style.display = 'none';
                }

                // Password field check (if element exists)
                const pwdField = document.getElementById('userPlainPwdField');
                if (pwdField) pwdField.value = u.plain_password || 'User@123';

                // Footer Action Buttons
                const toggleBtn = document.getElementById('modalUserToggleBtn');
                const toggleText = document.getElementById('modalUserToggleText');
                const delBtn = document.getElementById('modalUserDeleteBtn');
                if (toggleBtn && toggleText) {
                    toggleBtn.href = `users.php?toggle_status=${u.id}`;
                    toggleText.textContent = (u.status === 'active') ? 'Deactivate Account' : 'Activate Account';
                }
                if (delBtn) {
                    if (parseInt(u.id) === <?php echo $admin_id; ?>) {
                        delBtn.style.display = 'none';
                    } else {
                        delBtn.style.display = 'inline-flex';
                        delBtn.href = `users.php?delete=${u.id}`;
                    }
                }

                // Bookings Tab
                document.getElementById('modalBookingBadge').textContent = bookings.length;
                document.getElementById('statBookingTotal').textContent = stats.total || 0;
                document.getElementById('statBookingAccepted').textContent = stats.accepted || 0;
                document.getElementById('statBookingCompleted').textContent = stats.completed || 0;

                document.getElementById('counterpartColHeader').textContent = (u.role === 'provider') ? 'Client' : 'Provider';

                const tbody = document.getElementById('modalBookingsListBody');
                const noNotice = document.getElementById('noBookingsNotice');
                tbody.innerHTML = '';

                if (bookings.length === 0) {
                    noNotice.style.display = 'block';
                } else {
                    noNotice.style.display = 'none';
                    bookings.forEach(b => {
                        const tr = document.createElement('tr');
                        const counterpart = (u.role === 'provider') ? (b.customer_name || 'Client') : (b.provider_name || 'Provider');
                        const bDate = b.booking_date || 'N/A';
                        const bStatus = b.status || 'pending';
                        
                        tr.innerHTML = `
                            <td><strong>#${b.id}</strong></td>
                            <td>${b.service_title || 'Custom Service'}</td>
                            <td>${counterpart}</td>
                            <td>${bDate}</td>
                            <td><span class="status-badge" style="background:var(--badge-bg);">${bStatus}</span></td>
                            <td style="text-align:right;">
                                <a href="bookings.php?search=${b.id}" style="color:var(--text-main); font-weight:700; text-decoration:underline;">View <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">arrow_outward</span></a>
                            </td>
                        `;
                        tbody.appendChild(tr);
                    });
                }
            })
            .catch(err => {
                console.error(err);
                alert('An error occurred while loading user profile.');
                closeUserDetails();
            });
    }

    function closeUserDetails(e) {
        if (e && e.target && e.target.id !== 'userDetailsModal' && !e.target.classList.contains('modal-close-btn')) {
            return;
        }
        const overlay = document.getElementById('userDetailsModal');
        if (overlay) overlay.classList.remove('active');

        if (lenis) lenis.start();
        document.body.style.overflow = '';
    }

    // Copy Card Password
    function copyCardPassword(pwd, btn) {
        navigator.clipboard.writeText(pwd).then(() => {
            const orig = btn.innerHTML;
            btn.innerHTML = '<span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check</span> Copied!';
            setTimeout(() => { btn.innerHTML = orig; }, 1500);
        }).catch(() => {
            alert('Failed to copy password.');
        });
    }

    // Copy Modal Password
    function copyModalPassword() {
        const field = document.getElementById('userPlainPwdField');
        if (!field) return;
        navigator.clipboard.writeText(field.value).then(() => {
            const btn = document.getElementById('copyModalPwdBtn');
            const orig = btn.innerHTML;
            btn.innerHTML = '<span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">check</span> Copied!';
            setTimeout(() => { btn.innerHTML = orig; }, 1500);
        }).catch(() => {
            alert('Failed to copy password.');
        });
    }

    // ESC key listener
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeUserDetails();
        }
    });
</script>

<script src="../assets/search_autocomplete.js?v=2.3.4"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initSearchAutocomplete({
            input: '.simple-search-input',
            suggestions: <?php echo json_encode($sugg_users, JSON_UNESCAPED_UNICODE); ?>,
            liveFilterSelector: '.user-square-card'
        });
    });
</script>

</body>
</html>