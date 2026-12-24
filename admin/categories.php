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
$edit_category = null;

$upload_dir = __DIR__ . "/../uploads/categories/";
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

$allowed_types = ["image/jpeg", "image/png", "image/webp"];
$max_file_size = 8 * 1024 * 1024; // 8MB

/* =========================================================
   TOGGLE STATUS
========================================================= */
if (isset($_GET["toggle_status"])) {
    $cat_id = intval($_GET["toggle_status"]);
    $stmt = mysqli_prepare($conn, "SELECT status FROM categories WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $cat_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($row = mysqli_fetch_assoc($res)) {
        $new_status = ($row["status"] === "active") ? "inactive" : "active";
        $upd = mysqli_prepare($conn, "UPDATE categories SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, "si", $new_status, $cat_id);
        if (mysqli_stmt_execute($upd)) {
            $message = "Category status updated to " . ucfirst($new_status) . ".";
            $message_type = "success";
        }
        mysqli_stmt_close($upd);
    }
    mysqli_stmt_close($stmt);
}

/* =========================================================
   DELETE CATEGORY
========================================================= */
if (isset($_GET["delete"])) {
    $category_id = intval($_GET["delete"]);

    // Check if category is used by services
    $check_stmt = mysqli_prepare($conn, "SELECT id FROM services WHERE category_id = ? LIMIT 1");
    mysqli_stmt_bind_param($check_stmt, "i", $category_id);
    mysqli_stmt_execute($check_stmt);
    $check_res = mysqli_stmt_get_result($check_stmt);
    $is_used = mysqli_fetch_assoc($check_res);
    mysqli_stmt_close($check_stmt);

    if ($is_used) {
        $message = "Cannot delete: This category has active services associated with it. Deactivate it instead.";
        $message_type = "error";
    } else {
        // Fetch image name to delete file
        $img_stmt = mysqli_prepare($conn, "SELECT image FROM categories WHERE id = ?");
        mysqli_stmt_bind_param($img_stmt, "i", $category_id);
        mysqli_stmt_execute($img_stmt);
        $img_res = mysqli_stmt_get_result($img_stmt);
        $cat_data = mysqli_fetch_assoc($img_res);
        mysqli_stmt_close($img_stmt);

        $del_stmt = mysqli_prepare($conn, "DELETE FROM categories WHERE id = ?");
        mysqli_stmt_bind_param($del_stmt, "i", $category_id);
        if (mysqli_stmt_execute($del_stmt)) {
            if (!empty($cat_data["image"]) && file_exists($upload_dir . $cat_data["image"])) {
                @unlink($upload_dir . $cat_data["image"]);
            }
            $message = "Category deleted successfully.";
            $message_type = "success";
        } else {
            $message = "Failed to delete category.";
            $message_type = "error";
        }
        mysqli_stmt_close($del_stmt);
    }
}

/* =========================================================
   FETCH CATEGORY FOR EDIT (VIA GET URL PARAM)
========================================================= */
if (isset($_GET["edit"])) {
    $edit_id = intval($_GET["edit"]);
    $edit_stmt = mysqli_prepare($conn, "SELECT * FROM categories WHERE id = ?");
    mysqli_stmt_bind_param($edit_stmt, "i", $edit_id);
    mysqli_stmt_execute($edit_stmt);
    $edit_res = mysqli_stmt_get_result($edit_stmt);
    $edit_category = mysqli_fetch_assoc($edit_res);
    mysqli_stmt_close($edit_stmt);
}

/* =========================================================
   HANDLE ADD OR UPDATE POST (GUARANTEED UPDATE ON EXISTING)
========================================================= */
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["save_category"])) {
    $category_id = isset($_POST["category_id"]) ? intval($_POST["category_id"]) : 0;
    $name = trim($_POST["name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $status = in_array($_POST["status"] ?? "", ["active", "inactive"]) ? $_POST["status"] : "active";

    if ($name === "") {
        $message = "Category name is required.";
        $message_type = "error";
    } else {
        $new_image_name = null;
        $image_error = false;

        // Check file upload
        if (isset($_FILES["image"]) && $_FILES["image"]["error"] === UPLOAD_ERR_OK) {
            $file_tmp = $_FILES["image"]["tmp_name"];
            $file_size = $_FILES["image"]["size"];
            $file_info = getimagesize($file_tmp);

            if ($file_info === false || !in_array($file_info["mime"], $allowed_types)) {
                $message = "Invalid image format. Please upload JPG, PNG, or WebP.";
                $message_type = "error";
                $image_error = true;
            } elseif ($file_size > $max_file_size) {
                $message = "Image size exceeds 8MB limit.";
                $message_type = "error";
                $image_error = true;
            } else {
                $ext = pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION);
                $new_image_name = "category_" . uniqid("", true) . "." . strtolower($ext);
                if (!move_uploaded_file($file_tmp, $upload_dir . $new_image_name)) {
                    $message = "Failed to upload image file.";
                    $message_type = "error";
                    $image_error = true;
                }
            }
        }

        if (!$image_error) {
            if ($category_id > 0) {
                // STRICT UPDATE EXISTING CATEGORY (NEVER INSERT NEW)
                if ($new_image_name !== null) {
                    // Fetch old image to remove
                    $old_stmt = mysqli_prepare($conn, "SELECT image FROM categories WHERE id = ?");
                    mysqli_stmt_bind_param($old_stmt, "i", $category_id);
                    mysqli_stmt_execute($old_stmt);
                    $old_res = mysqli_stmt_get_result($old_stmt);
                    if ($old_row = mysqli_fetch_assoc($old_res)) {
                        if (!empty($old_row["image"]) && file_exists($upload_dir . $old_row["image"])) {
                            @unlink($upload_dir . $old_row["image"]);
                        }
                    }
                    mysqli_stmt_close($old_stmt);

                    $upd = mysqli_prepare($conn, "UPDATE categories SET name = ?, description = ?, status = ?, image = ? WHERE id = ?");
                    mysqli_stmt_bind_param($upd, "ssssi", $name, $description, $status, $new_image_name, $category_id);
                } else {
                    $upd = mysqli_prepare($conn, "UPDATE categories SET name = ?, description = ?, status = ? WHERE id = ?");
                    mysqli_stmt_bind_param($upd, "sssi", $name, $description, $status, $category_id);
                }

                if (mysqli_stmt_execute($upd)) {
                    $message = "Category \"$name\" updated successfully!";
                    $message_type = "success";
                    $edit_category = null;
                } else {
                    $message = "Failed to update category in database.";
                    $message_type = "error";
                }
                mysqli_stmt_close($upd);
            } else {
                // INSERT NEW CATEGORY
                $ins = mysqli_prepare($conn, "INSERT INTO categories (name, description, status, image) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($ins, "ssss", $name, $description, $status, $new_image_name);
                if (mysqli_stmt_execute($ins)) {
                    $message = "New category \"$name\" created successfully!";
                    $message_type = "success";
                } else {
                    $message = "Failed to create category.";
                    $message_type = "error";
                }
                mysqli_stmt_close($ins);
            }
        }
    }
}

/* =========================================================
   SEARCH & FETCH CATEGORIES
========================================================= */
$search = trim($_GET["search"] ?? "");

$query = "
    SELECT 
        c.*, 
        COUNT(s.id) AS service_count 
    FROM categories c
    LEFT JOIN services s ON c.id = s.category_id
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== "") {
    $query .= " AND (c.name LIKE ? OR c.description LIKE ? OR c.status LIKE ?)";
    $like_search = "%" . $search . "%";
    $params[] = $like_search;
    $params[] = $like_search;
    $params[] = $like_search;
    $types .= "sss";
}

$query .= " GROUP BY c.id ORDER BY c.id DESC";

$stmt = mysqli_prepare($conn, $query);
if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$categories_result = mysqli_stmt_get_result($stmt);

$categories_list = [];
if ($categories_result) {
    while ($c = mysqli_fetch_assoc($categories_result)) {
        $categories_list[] = $c;
    }
}

/* =========================================================
   COLLECT AUTOCOMPLETE SEARCH KEYWORDS
========================================================= */
$sugg_categories = [];
$cat_sugg_res = mysqli_query($conn, "SELECT DISTINCT name FROM categories ORDER BY name ASC");
if ($cat_sugg_res) {
    while ($row = mysqli_fetch_assoc($cat_sugg_res)) {
        if (!empty($row['name'])) {
            $sugg_categories[] = ['label' => $row['name'], 'type' => 'Category'];
        }
    }
}
$sugg_categories[] = ['label' => 'Active', 'type' => 'Status'];
$sugg_categories[] = ['label' => 'Inactive', 'type' => 'Status'];

/* =========================================================
   TWO SQUARE METRICS ONLY
========================================================= */
// 1. Total Categories
$res_total = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM categories");
$stat_total = ($res_total && $r = mysqli_fetch_assoc($res_total)) ? (int)$r["cnt"] : 0;

// 2. Total Active Categories
$res_active = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM categories WHERE status = 'active'");
$stat_active = ($res_active && $r = mysqli_fetch_assoc($res_active)) ? (int)$r["cnt"] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Service Categories — Admin Panel | CaptureHub</title>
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

        /* 2 SQUARE METRIC BOXES ONLY */
        .metrics-grid-2 {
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

        /* SECTION HEADER BAR */
        .section-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border-color);
        }

        .section-header-left h3 {
            font-size: 20px;
            font-weight: 800;
            color: var(--text-main);
        }

        .section-header-left p {
            font-size: 13px;
            color: var(--text-sub);
            margin-top: 2px;
        }

        /* ROUND ADD CATEGORY BUTTON */
        .btn-add-cat-round {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            padding: 10px 22px;
            border-radius: 9999px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.15);
            text-decoration: none;
        }

        html.dark-theme .btn-add-cat-round {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        .btn-add-cat-round:hover {
            transform: translateY(-2px);
            opacity: 0.9;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.25);
        }

        .btn-add-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.25);
            font-size: 16px;
            font-weight: 800;
            line-height: 1;
        }

        html.dark-theme .btn-add-icon {
            background: rgba(0, 0, 0, 0.15);
        }

        /* FLOATING ACTION BUTTON (BOTTOM RIGHT) */
        .floating-add-btn {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 58px;
            height: 58px;
            border-radius: 50%;
            background: #111111;
            color: #ffffff;
            border: none;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.28);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            cursor: pointer;
            z-index: 99;
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        html.dark-theme .floating-add-btn {
            background: #f4f4f5;
            color: #111111;
        }

        .floating-add-btn:hover {
            transform: scale(1.1) translateY(-3px);
            box-shadow: 0 14px 32px rgba(0, 0, 0, 0.35);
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

        /* 3X3 SQUARE CATEGORY CARDS GRID */
        .categories-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-bottom: 60px;
        }

        .category-square-card {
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

        .category-square-card:hover {
            transform: translateY(-4px);
            border-color: var(--border-hover);
            box-shadow: 0 16px 36px rgba(0, 0, 0, 0.08);
        }

        /* 1:1 SQUARE COVER PHOTO */
        .cat-card-cover {
            position: relative;
            width: 100%;
            aspect-ratio: 1 / 1;
            background: var(--badge-bg);
            overflow: hidden;
        }

        .cat-cover-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.35s ease;
        }

        .category-square-card:hover .cat-cover-img {
            transform: scale(1.04);
        }

        .cat-cover-placeholder {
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

        .cat-cover-placeholder span {
            font-size: 40px;
        }

        .cover-floating-badges {
            position: absolute;
            top: 12px;
            left: 12px;
            right: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            z-index: 2;
        }

        .status-badge {
            font-size: 11px;
            font-weight: 800;
            padding: 3px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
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

        .service-count-chip {
            font-size: 11px;
            font-weight: 800;
            background: rgba(15, 23, 42, 0.85);
            color: #ffffff;
            padding: 3px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            backdrop-filter: blur(4px);
            white-space: nowrap;
        }

        /* CARD BODY */
        .cat-card-body {
            padding: 18px 20px 14px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .cat-card-title {
            font-size: 17px;
            font-weight: 800;
            color: var(--text-main);
            margin-bottom: 6px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .cat-card-desc {
            font-size: 13px;
            color: var(--text-sub);
            line-height: 1.45;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            height: 38px;
            margin-bottom: 14px;
        }

        /* CARD ACTIONS - UNIVERSAL RESPONSIVE BUTTON GRID */
        .cat-card-actions {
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

        .cat-card-actions > * {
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
        .cat-card-actions > :nth-child(1):nth-last-child(3) {
            grid-column: 1 / -1 !important;
            width: 100% !important;
        }

        .cat-card-actions > :nth-child(2):nth-last-child(2),
        .cat-card-actions > :nth-child(3):nth-last-child(1) {
            grid-column: span 1 !important;
            width: 100% !important;
        }

        .btn-cat-edit {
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

        html.dark-theme .btn-cat-edit {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        .btn-cat-edit:hover {
            opacity: 0.9;
        }

        .btn-cat-status {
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

        .btn-cat-del-action {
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

        .btn-cat-del-action:hover {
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

        .modal-header h2 {
            font-size: 18px;
            font-weight: 800;
            color: var(--text-main);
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

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--text-sub);
            margin-bottom: 6px;
        }

        .form-group input[type="text"],
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 14px;
            background: var(--bg-page);
            color: var(--text-main);
            outline: none;
            transition: border-color 0.2s;
        }

        .form-group input[type="text"]:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: var(--text-main);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        /* 1:1 SQUARE IMAGE UPLOAD DROPZONE */
        .image-upload-wrap {
            border: 1.5px dashed var(--border-color);
            border-radius: 10px;
            padding: 16px;
            text-align: center;
            background: var(--bg-page);
            position: relative;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .image-upload-wrap:hover {
            border-color: var(--text-main);
            background: var(--badge-bg);
        }

        .image-upload-wrap input[type="file"] {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        .upload-preview-square {
            width: 120px;
            height: 120px;
            aspect-ratio: 1 / 1;
            margin: 10px auto 0;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            overflow: hidden;
            background: var(--badge-bg);
            display: none;
        }

        .upload-preview-square img {
            width: 100%;
            height: 100%;
            object-fit: cover;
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

        .btn-modal-cancel {
            padding: 10px 18px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            background: var(--bg-card);
            color: var(--text-main);
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-modal-cancel:hover {
            border-color: var(--text-main);
        }

        .btn-modal-submit {
            padding: 10px 22px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: opacity 0.2s;
        }

        html.dark-theme .btn-modal-submit {
            background: #f4f4f5;
            color: #111111;
            border-color: #f4f4f5;
        }

        .btn-modal-submit:hover {
            opacity: 0.9;
        }

        .btn-cat-del-action {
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

        .btn-cat-del-action:hover {
            border-color: var(--accent-red);
            background: var(--accent-red-bg);
        }

        .btn-modal-delete {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 16px;
            font-size: 13px;
            font-weight: 700;
            background: #ef4444;
            color: #ffffff !important;
            border-radius: 8px;
            text-decoration: none;
            cursor: pointer;
            width: 100%;
            min-height: 44px;
            box-sizing: border-box;
            transition: background 0.15s;
        }
        .btn-modal-delete:hover {
            background: #dc2626;
            color: #ffffff !important;
        }

        /* RESPONSIVE */
        @media (max-width: 992px) {
            .categories-grid {
                grid-template-columns: repeat(2, 1fr);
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
            .metrics-grid-2 {
                grid-template-columns: 1fr;
                gap: 14px;
            }
            .categories-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            /* 1 button per row stacked on mobile */
            .cat-card-actions {
                grid-template-columns: 1fr !important;
                gap: 8px !important;
            }
            .cat-card-actions > * {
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

<?php $active_nav = 'categories'; require_once __DIR__ . '/../includes/header_admin.php'; ?>

<main class="container">

    <div class="page-header">
        <div class="header-top">
            <small>CATEGORY TAXONOMY</small>
            <h1>Manage Service Categories</h1>
        </div>

        <!-- TWO SQUARE METRIC BOXES ONLY -->
        <div class="metrics-grid-2">
            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Total Categories</h4>
                    <div class="num"><?php echo $stat_total; ?></div>
                    <div class="metric-sub">Disciplines defined across CaptureHub</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">category</span>
                </div>
            </div>

            <div class="metric-square-card">
                <div class="metric-details">
                    <h4>Total Active</h4>
                    <div class="num"><?php echo $stat_active; ?></div>
                    <div class="metric-sub">Live disciplines accepting services</div>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">toggle_on</span>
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

    <!-- SECTION HEADER BAR WITH ROUND ADD BUTTON -->
    <div class="section-header-bar">
        <div class="section-header-left">
            <h3>Category Catalog</h3>
            <p>Review, create, and maintain active photography and videography disciplines.</p>
        </div>
        <button type="button" class="btn-add-cat-round" onclick="openAddCategoryModal()">
            <span class="btn-add-icon">+</span>
            <span>Add New Category</span>
        </button>
    </div>

    <!-- SIMPLE SEARCH BAR -->
    <div class="search-bar-wrap">
        <form method="GET" class="simple-search-form">
            <div class="search-input-wrap">
                <input 
                    type="text" 
                    name="search" 
                    class="simple-search-input" 
                    placeholder="Search category by title or description..." 
                    value="<?php echo htmlspecialchars($search); ?>"
                    autocomplete="off"
                >
            </div>
            <button type="submit" class="simple-search-btn">
                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">search</span> Search
            </button>
            <?php if ($search !== ""): ?>
                <a href="categories.php" class="simple-reset-btn">Clear</a>
            <?php endif; ?>
        </form>
        <div class="results-count-text">
            Showing <strong><?php echo count($categories_list); ?></strong> categor<?php echo count($categories_list) === 1 ? 'y' : 'ies'; ?><?php if ($search !== ""): ?> matching "<em><?php echo htmlspecialchars($search); ?></em>"<?php endif; ?>
        </div>
    </div>

    <!-- 3X3 SQUARE CATEGORY CARDS GRID -->
    <div class="categories-grid">
        <?php if (empty($categories_list)): ?>
            <div class="empty-state-box">
                <div class="empty-icon"><span class="material-symbols-outlined" style="font-size:48px;">folder</span></div>
                <h3>No categories found</h3>
                <p>No creative disciplines match your current filter or search criteria.</p>
                <?php if ($search !== ""): ?>
                    <a href="categories.php" class="btn-modal-submit" style="display:inline-block; text-decoration:none;">View All Categories</a>
                <?php else: ?>
                    <button type="button" class="btn-modal-submit" onclick="openAddCategoryModal()">Create First Category</button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php foreach ($categories_list as $cat): ?>
                <?php
                $is_active = ($cat["status"] === "active");
                $status_class = $is_active ? "badge-active" : "badge-inactive";
                $cat_img = !empty($cat["image"]) ? ("../uploads/categories/" . htmlspecialchars($cat["image"])) : "";
                
                // Safe JSON payload for modal editing
                $cat_json = htmlspecialchars(json_encode([
                    'id' => (int)$cat['id'],
                    'name' => $cat['name'],
                    'description' => $cat['description'] ?? '',
                    'status' => $cat['status'],
                    'image_url' => $cat_img
                ]), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="category-square-card" onclick="openEditCategoryModal(<?php echo $cat_json; ?>)">
                    <!-- 1:1 Square Cover Image -->
                    <div class="cat-card-cover">
                        <?php if (!empty($cat_img)): ?>
                            <img src="<?php echo $cat_img; ?>" alt="<?php echo htmlspecialchars($cat["name"]); ?>" class="cat-cover-img" loading="lazy">
                        <?php else: ?>
                            <div class="cat-cover-placeholder">
                                <span class="material-symbols-outlined" style="font-size:36px; color:#94a3b8;">palette</span>
                                <small>No Cover Image</small>
                            </div>
                        <?php endif; ?>

                        <!-- Floating Badges -->
                        <div class="cover-floating-badges" onclick="event.stopPropagation();">
                            <span class="status-badge <?php echo $status_class; ?>">
                                <?php echo ucfirst($cat["status"]); ?>
                            </span>
                            <span class="service-count-chip">
                                <?php echo (int)$cat["service_count"]; ?> Service<?php echo (int)$cat["service_count"] === 1 ? "" : "s"; ?>
                            </span>
                        </div>
                    </div>

                    <!-- Card Body -->
                    <div class="cat-card-body">
                        <div class="cat-card-title" title="<?php echo htmlspecialchars($cat["name"]); ?>">
                            <?php echo htmlspecialchars($cat["name"]); ?>
                        </div>
                        <div class="cat-card-desc">
                            <?php echo htmlspecialchars($cat["description"] ?: "No description provided for this creative discipline."); ?>
                        </div>
                    </div>

                    <!-- Card Actions -->
                    <div class="cat-card-actions" onclick="event.stopPropagation();">
                        <button 
                            type="button" 
                            class="btn-cat-edit" 
                            onclick="openEditCategoryModal(<?php echo $cat_json; ?>)"
                            title="Edit Category Details"
                        >
                            <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">edit</span> Edit
                        </button>

                        <a 
                            href="categories.php?toggle_status=<?php echo $cat['id']; ?><?php echo $search !== '' ? '&search='.urlencode($search) : ''; ?>" 
                            class="btn-cat-status <?php echo $is_active ? 'btn-status-deactivate' : 'btn-status-activate'; ?>"
                            title="<?php echo $is_active ? 'Deactivate category' : 'Activate category'; ?>"
                        >
                            <?php echo $is_active ? 'Deactivate' : 'Activate'; ?>
                        </a>

                        <a 
                            href="categories.php?delete=<?php echo $cat['id']; ?><?php echo $search !== '' ? '&search='.urlencode($search) : ''; ?>" 
                            class="btn-cat-del-action"
                            onclick="return confirm('Are you sure you want to delete category \'<?php echo htmlspecialchars(addslashes($cat['name'])); ?>\'?');"
                            title="Delete Category"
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

<!-- FLOATING ADD BUTTON -->
<button type="button" class="floating-add-btn" onclick="openAddCategoryModal()" title="Add New Category">
    +
</button>

<!-- INTERACTIVE ADD / EDIT CATEGORY MODAL -->
<div id="categoryModalOverlay" class="modal-overlay" onclick="closeCategoryModal(event)">
    <div class="modal-frame" data-lenis-prevent onclick="event.stopPropagation();">
        
        <div class="modal-header">
            <button type="button" class="modal-close-btn" onclick="closeCategoryModal()" title="Close" aria-label="Close modal">&times;</button>
            <h2 id="modalCategoryTitle">Add New Category</h2>
        </div>

        <form method="POST" action="categories.php<?php echo $search !== '' ? '?search='.urlencode($search) : ''; ?>" enctype="multipart/form-data" id="categoryForm">
            <!-- STRICT CATEGORY ID: 0 = INSERT NEW, >0 = UPDATE EXISTING -->
            <input type="hidden" name="category_id" id="modalCatId" value="0">

            <div class="modal-body" id="modalCatBody" data-lenis-prevent>
                
                <div class="form-group">
                    <label for="modalCatName">Category Name *</label>
                    <input 
                        type="text" 
                        name="name" 
                        id="modalCatName" 
                        required 
                        placeholder="e.g. Wedding Photography, Drone Videography"
                    >
                </div>

                <div class="form-group">
                    <label for="modalCatDesc">Description</label>
                    <textarea 
                        name="description" 
                        id="modalCatDesc" 
                        rows="3" 
                        placeholder="Describe what services and creative coverage fall under this category..."
                    ></textarea>
                </div>

                <div class="form-group">
                    <label for="modalCatStatus">Status</label>
                    <select name="status" id="modalCatStatus">
                        <option value="active">Active (Visible to public & providers)</option>
                        <option value="inactive">Inactive (Hidden from new listings)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Category Cover Image (1:1 Ratio)</label>
                    <div class="image-upload-wrap">
                        <input type="file" name="image" id="modalCatImage" accept="image/jpeg,image/png,image/webp" onchange="previewUploadImage(this)">
                        <div style="margin-bottom: 4px;"><span class="material-symbols-outlined" style="font-size: 32px; color: var(--text-muted);">photo_camera</span></div>
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-main);">Click or drag image here to upload</div>
                        <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">Supported: JPG, PNG, WebP (Max 8MB, 1:1 Recommended)</div>
                    </div>

                    <!-- Image Preview Box -->
                    <div class="upload-preview-square" id="modalPreviewBox">
                        <img id="modalPreviewImg" src="" alt="Cover preview">
                    </div>
                </div>

            </div>

            <div class="modal-footer">
                <button type="submit" name="save_category" class="btn-modal-submit" id="modalCatSubmitBtn">Save Category</button>
                <a href="#" id="modalDeleteCatBtn" onclick="return confirm('Are you sure you want to delete this category?');" class="btn-modal-delete" style="display:none;">
                    <span class="material-symbols-outlined icon-xs">delete</span>
                    <span>Delete Category</span>
                </a>
            </div>
        </form>

    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<!-- SCRIPTS & MODAL LOGIC -->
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
    const mScroll = document.getElementById('modalCatBody');
    if (mScroll) {
        mScroll.addEventListener('wheel', function(e) {
            e.stopPropagation();
        }, { passive: true });
    }

    // OPEN MODAL FOR NEW CATEGORY (ID = 0)
    function openAddCategoryModal() {
        document.getElementById('modalCategoryTitle').textContent = 'Add New Category';
        document.getElementById('modalCatSubmitBtn').textContent = 'Create Category';
        document.getElementById('modalCatId').value = '0';
        document.getElementById('modalCatName').value = '';
        document.getElementById('modalCatDesc').value = '';
        document.getElementById('modalCatStatus').value = 'active';
        document.getElementById('modalCatImage').value = '';

        const delBtn = document.getElementById('modalDeleteCatBtn');
        if (delBtn) {
            delBtn.style.display = 'none';
            delBtn.href = '#';
        }

        const pBox = document.getElementById('modalPreviewBox');
        const pImg = document.getElementById('modalPreviewImg');
        pBox.style.display = 'none';
        pImg.src = '';

        const overlay = document.getElementById('categoryModalOverlay');
        overlay.classList.add('active');
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';
    }

    // OPEN MODAL TO EDIT EXISTING CATEGORY (ID > 0 -> STRICT UPDATE)
    function openEditCategoryModal(cat) {
        if (!cat || !cat.id) return;

        document.getElementById('modalCategoryTitle').textContent = 'Edit Category — ' + cat.name;
        document.getElementById('modalCatSubmitBtn').textContent = 'Update Category';
        
        // CRITICAL: Set category_id so PHP executes UPDATE, not INSERT
        document.getElementById('modalCatId').value = cat.id;
        document.getElementById('modalCatName').value = cat.name || '';
        document.getElementById('modalCatDesc').value = cat.description || '';
        document.getElementById('modalCatStatus').value = cat.status || 'active';
        document.getElementById('modalCatImage').value = '';

        const delBtn = document.getElementById('modalDeleteCatBtn');
        if (delBtn) {
            delBtn.style.display = 'inline-flex';
            delBtn.href = 'categories.php?delete=' + cat.id;
        }

        const pBox = document.getElementById('modalPreviewBox');
        const pImg = document.getElementById('modalPreviewImg');
        if (cat.image_url) {
            pImg.src = cat.image_url;
            pBox.style.display = 'block';
        } else {
            pBox.style.display = 'none';
            pImg.src = '';
        }

        const overlay = document.getElementById('categoryModalOverlay');
        overlay.classList.add('active');
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';
    }

    function closeCategoryModal(e) {
        if (e && e.target && e.target.id !== 'categoryModalOverlay' && !e.target.classList.contains('modal-close-btn') && !e.target.classList.contains('btn-modal-cancel')) {
            return;
        }
        const overlay = document.getElementById('categoryModalOverlay');
        if (overlay) overlay.classList.remove('active');

        if (lenis) lenis.start();
        document.body.style.overflow = '';
    }

    // Preview Uploaded Image
    function previewUploadImage(input) {
        const pBox = document.getElementById('modalPreviewBox');
        const pImg = document.getElementById('modalPreviewImg');
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                pImg.src = e.target.result;
                pBox.style.display = 'block';
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    // ESC key listener
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeCategoryModal();
        }
    });

    <?php if ($edit_category): ?>
    // Auto-open modal if URL has ?edit=ID
    window.addEventListener('DOMContentLoaded', function() {
        openEditCategoryModal({
            id: <?php echo (int)$edit_category['id']; ?>,
            name: <?php echo json_encode($edit_category['name']); ?>,
            description: <?php echo json_encode($edit_category['description'] ?? ''); ?>,
            status: <?php echo json_encode($edit_category['status']); ?>,
            image_url: <?php echo json_encode(!empty($edit_category['image']) ? ("../uploads/categories/" . $edit_category['image']) : ""); ?>
        });
    });
    <?php endif; ?>
</script>

<script src="../assets/search_autocomplete.js?v=2.2.3"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        initSearchAutocomplete({
            input: '.simple-search-input',
            suggestions: <?php echo json_encode($sugg_categories, JSON_UNESCAPED_UNICODE); ?>,
            liveFilterSelector: '.category-square-card'
        });
    });
</script>

</body>
</html>