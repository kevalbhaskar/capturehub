<?php
session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
@ini_set('upload_max_filesize', '40M');
@ini_set('post_max_size', '60M');
@ini_set('max_execution_time', '600');
@ini_set('max_input_time', '600');
@ini_set('memory_limit', '512M');
require_once "../config/database.php";

/* =========================================================
   AUTHENTICATION CHECK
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
$message = "";
$message_type = "info";

/* =========================================================
   AUTO-MIGRATION: ENSURE MIN_PRICE & MAX_PRICE COLUMNS EXIST
========================================================= */
$col_check = mysqli_query($conn, "SHOW COLUMNS FROM services LIKE 'min_price'");
if ($col_check && mysqli_num_rows($col_check) === 0) {
    @mysqli_query($conn, "ALTER TABLE services ADD COLUMN min_price DECIMAL(10,2) DEFAULT NULL AFTER price, ADD COLUMN max_price DECIMAL(10,2) DEFAULT NULL AFTER min_price");
    @mysqli_query($conn, "UPDATE services SET min_price = price, max_price = price WHERE min_price IS NULL");
}

/* =========================================================
   AUTO-MIGRATION: ENSURE SERVICE_VIDEOS TABLE EXISTS
========================================================= */
@mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS service_videos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        service_id INT NOT NULL,
        video_path VARCHAR(255) NOT NULL,
        title VARCHAR(150) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (service_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

/* =========================================================
   UPLOAD DIRECTORIES (CANONICAL FILESYSTEM & WEB URLS)
========================================================= */
$base_upload_dir = dirname(__DIR__) . "/uploads/";
$main_upload_dir = $base_upload_dir . "services/";
$portfolio_upload_dir = $base_upload_dir . "services/portfolio/";
$videos_upload_dir = $base_upload_dir . "services/videos/";

$main_upload_url = "../uploads/services/";
$portfolio_upload_url = "../uploads/services/portfolio/";
$videos_upload_url = "../uploads/services/videos/";

$allowed_exts = ["jpg", "jpeg", "png", "webp"];
$allowed_video_exts = ["mp4", "webm", "mov", "mkv"];
$max_file_size = 8 * 1024 * 1024;
$max_video_size = 40 * 1024 * 1024; // 40MB per video

if (!is_dir($main_upload_dir)) {
    @mkdir($main_upload_dir, 0777, true);
}
if (!is_dir($portfolio_upload_dir)) {
    @mkdir($portfolio_upload_dir, 0777, true);
}
if (!is_dir($videos_upload_dir)) {
    @mkdir($videos_upload_dir, 0777, true);
}

/* =========================================================
   GET OR CREATE PROVIDER PROFILE
========================================================= */
$p_stmt = mysqli_prepare($conn, "SELECT id FROM provider_profiles WHERE user_id = ?");
mysqli_stmt_bind_param($p_stmt, "i", $user_id);
mysqli_stmt_execute($p_stmt);
$p_res = mysqli_stmt_get_result($p_stmt);
$profile = mysqli_fetch_assoc($p_res);
mysqli_stmt_close($p_stmt);

if (!$profile) {
    // Automatically create empty profile row so user never gets blocked
    $create_stmt = mysqli_prepare($conn, "INSERT INTO provider_profiles (user_id, profession) VALUES (?, 'Creative Professional')");
    mysqli_stmt_bind_param($create_stmt, "i", $user_id);
    mysqli_stmt_execute($create_stmt);
    $provider_id = mysqli_insert_id($conn);
    mysqli_stmt_close($create_stmt);
} else {
    $provider_id = (int)$profile["id"];
}

/* =========================================================
   TOGGLE STATUS
========================================================= */
if (isset($_GET["toggle_status"])) {
    $toggle_id = intval($_GET["toggle_status"]);
    $st_stmt = mysqli_prepare($conn, "SELECT status FROM services WHERE id = ? AND provider_id = ?");
    mysqli_stmt_bind_param($st_stmt, "ii", $toggle_id, $provider_id);
    mysqli_stmt_execute($st_stmt);
    $res = mysqli_stmt_get_result($st_stmt);
    if ($row = mysqli_fetch_assoc($res)) {
        $new_status = ($row["status"] === "active") ? "inactive" : "active";
        $upd = mysqli_prepare($conn, "UPDATE services SET status = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, "si", $new_status, $toggle_id);
        if (mysqli_stmt_execute($upd)) {
            $message = "Service is now " . ucfirst($new_status) . ".";
            $message_type = "success";
        }
        mysqli_stmt_close($upd);
    }
    mysqli_stmt_close($st_stmt);
}

/* =========================================================
   DELETE SERVICE
========================================================= */
if (isset($_GET["delete"])) {
    $service_id = intval($_GET["delete"]);

    // Verify ownership
    $chk_stmt = mysqli_prepare($conn, "SELECT id, image FROM services WHERE id = ? AND provider_id = ?");
    mysqli_stmt_bind_param($chk_stmt, "ii", $service_id, $provider_id);
    mysqli_stmt_execute($chk_stmt);
    $srv = mysqli_fetch_assoc(mysqli_stmt_get_result($chk_stmt));
    mysqli_stmt_close($chk_stmt);

    if (!$srv) {
        $message = "Service not found or unauthorized.";
        $message_type = "error";
    } else {
        // Check active / in-progress bookings (only pending, quote_sent, and accepted bookings prevent deletion)
        // Completed, cancelled, and rejected bookings do not block deletion
        $b_chk = mysqli_prepare($conn, "SELECT id FROM bookings WHERE service_id = ? AND status IN ('pending', 'quote_sent', 'accepted') LIMIT 1");
        mysqli_stmt_bind_param($b_chk, "i", $service_id);
        mysqli_stmt_execute($b_chk);
        $has_active_booking = mysqli_fetch_assoc(mysqli_stmt_get_result($b_chk));
        mysqli_stmt_close($b_chk);

        if ($has_active_booking) {
            $message = "Cannot delete: This service has ongoing active booking reservations (pending/accepted). Please complete, resolve, or cancel all ongoing bookings first, or deactivate the service instead.";
            $message_type = "error";
        } else {
            // Delete main photo
            if (!empty($srv["image"]) && file_exists($main_upload_dir . $srv["image"])) {
                @unlink($main_upload_dir . $srv["image"]);
            }

            // Delete portfolio images
            $p_res = mysqli_query($conn, "SELECT image FROM service_images WHERE service_id = {$service_id}");
            if ($p_res) {
                while ($pimg = mysqli_fetch_assoc($p_res)) {
                    if (!empty($pimg["image"]) && file_exists($portfolio_upload_dir . $pimg["image"])) {
                        @unlink($portfolio_upload_dir . $pimg["image"]);
                    }
                }
            }
            @mysqli_query($conn, "DELETE FROM service_images WHERE service_id = {$service_id}");

            // Delete service videos
            $v_del_res = mysqli_query($conn, "SELECT video_path FROM service_videos WHERE service_id = {$service_id}");
            if ($v_del_res) {
                while ($v_row = mysqli_fetch_assoc($v_del_res)) {
                    if (!empty($v_row["video_path"]) && file_exists($videos_upload_dir . $v_row["video_path"])) {
                        @unlink($videos_upload_dir . $v_row["video_path"]);
                    }
                }
            }
            @mysqli_query($conn, "DELETE FROM service_videos WHERE service_id = {$service_id}");

            // Clean up payments & reviews for completed bookings of this service
            $pay_res = mysqli_query($conn, "SELECT customer_screenshot, provider_screenshot FROM payments WHERE booking_id IN (SELECT id FROM bookings WHERE service_id = {$service_id})");
            if ($pay_res) {
                while ($pay_row = mysqli_fetch_assoc($pay_res)) {
                    if (!empty($pay_row["customer_screenshot"]) && file_exists(dirname(__DIR__) . "/uploads/payments/" . $pay_row["customer_screenshot"])) {
                        @unlink(dirname(__DIR__) . "/uploads/payments/" . $pay_row["customer_screenshot"]);
                    }
                    if (!empty($pay_row["provider_screenshot"]) && file_exists(dirname(__DIR__) . "/uploads/payments/" . $pay_row["provider_screenshot"])) {
                        @unlink(dirname(__DIR__) . "/uploads/payments/" . $pay_row["provider_screenshot"]);
                    }
                }
            }
            @mysqli_query($conn, "DELETE FROM payments WHERE booking_id IN (SELECT id FROM bookings WHERE service_id = {$service_id})");
            @mysqli_query($conn, "DELETE FROM reviews WHERE booking_id IN (SELECT id FROM bookings WHERE service_id = {$service_id})");
            @mysqli_query($conn, "DELETE FROM bookings WHERE service_id = {$service_id}");

            $del_stmt = mysqli_prepare($conn, "DELETE FROM services WHERE id = ? AND provider_id = ?");
            mysqli_stmt_bind_param($del_stmt, "ii", $service_id, $provider_id);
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
}

/* =========================================================
   DELETE SINGLE SERVICE VIDEO
========================================================= */
if (isset($_GET["delete_video"])) {
    $vid_id = intval($_GET["delete_video"]);
    $v_chk = mysqli_query($conn, "SELECT v.id, v.video_path, v.service_id FROM service_videos v JOIN services s ON v.service_id = s.id WHERE v.id = {$vid_id} AND s.provider_id = {$provider_id}");
    if ($v_data = mysqli_fetch_assoc($v_chk)) {
        if (!empty($v_data["video_path"]) && file_exists($videos_upload_dir . $v_data["video_path"])) {
            @unlink($videos_upload_dir . $v_data["video_path"]);
        }
        mysqli_query($conn, "DELETE FROM service_videos WHERE id = {$vid_id}");
        $message = "Video clip removed successfully.";
        $message_type = "success";
    }
}

/* =========================================================
   SAVE SERVICE (CREATE OR UPDATE WITH MIN & MAX PRICE)
========================================================= */
$edit_service = null;
$existing_videos = [];
if (isset($_GET["edit"])) {
    $edit_id = intval($_GET["edit"]);
    $e_stmt = mysqli_prepare($conn, "SELECT * FROM services WHERE id = ? AND provider_id = ?");
    mysqli_stmt_bind_param($e_stmt, "ii", $edit_id, $provider_id);
    mysqli_stmt_execute($e_stmt);
    $edit_service = mysqli_fetch_assoc(mysqli_stmt_get_result($e_stmt));
    mysqli_stmt_close($e_stmt);

    if ($edit_service) {
        $v_q = mysqli_query($conn, "SELECT id, video_path, title FROM service_videos WHERE service_id = {$edit_service['id']} ORDER BY id ASC");
        if ($v_q) {
            while ($v_item = mysqli_fetch_assoc($v_q)) {
                $existing_videos[] = $v_item;
            }
        }
    }
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["save_service"])) {
    $service_id = intval($_POST["service_id"] ?? 0);
    $category_id = intval($_POST["category_id"] ?? 0);
    $service_name = trim($_POST["service_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $min_price_raw = trim($_POST["min_price"] ?? "");
    $max_price_raw = trim($_POST["max_price"] ?? "");
    $instagram_video_url = trim($_POST["instagram_video_url"] ?? "");
    $status = in_array($_POST["status"] ?? "", ["active", "inactive"]) ? $_POST["status"] : "active";

    // Clean & Parse Prices
    $min_price = is_numeric($min_price_raw) ? (float)$min_price_raw : -1;
    $max_price = is_numeric($max_price_raw) ? (float)$max_price_raw : $min_price;

    if ($max_price < $min_price) {
        $temp = $min_price;
        $min_price = $max_price;
        $max_price = $temp;
    }

    $base_price = $min_price; // Base price stored for backwards compatibility

    /* Validation */
    if ($category_id <= 0 || $service_name === "" || $description === "") {
        $message = "Please fill in all required fields (Category, Name, Description).";
        $message_type = "error";
    } elseif ($min_price < 0) {
        $message = "Please enter a valid price (e.g. Min: 500, Max: 1500).";
        $message_type = "error";
    } else {
        $upload_error = false;
        $main_image_name = null;

        // Handle Main Service Image
        if (isset($_FILES["image"]) && $_FILES["image"]["error"] === UPLOAD_ERR_OK) {
            $f_tmp = $_FILES["image"]["tmp_name"];
            $f_size = $_FILES["image"]["size"];
            $ext = strtolower(pathinfo($_FILES["image"]["name"], PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed_exts) || getimagesize($f_tmp) === false) {
                $message = "Service photo must be a JPG, PNG, or WebP image.";
                $message_type = "error";
                $upload_error = true;
            } elseif ($f_size > $max_file_size) {
                $message = "Service photo exceeds 8MB limit.";
                $message_type = "error";
                $upload_error = true;
            } else {
                $main_image_name = "service_" . uniqid("", true) . "." . $ext;
                if (!move_uploaded_file($f_tmp, $main_upload_dir . $main_image_name)) {
                    $message = "Failed to upload service image.";
                    $message_type = "error";
                    $upload_error = true;
                }
            }
        }

        if (!$upload_error) {
            $existing_srv = null;
            if ($service_id > 0) {
                $chk_stmt = mysqli_prepare($conn, "SELECT * FROM services WHERE id = ? AND provider_id = ?");
                mysqli_stmt_bind_param($chk_stmt, "ii", $service_id, $provider_id);
                mysqli_stmt_execute($chk_stmt);
                $existing_srv = mysqli_fetch_assoc(mysqli_stmt_get_result($chk_stmt));
                mysqli_stmt_close($chk_stmt);
            }

            if ($service_id > 0 && $existing_srv) {
                // UPDATE EXISTING SERVICE
                if ($main_image_name !== null) {
                    if (!empty($existing_srv["image"]) && file_exists($main_upload_dir . $existing_srv["image"])) {
                        @unlink($main_upload_dir . $existing_srv["image"]);
                    }
                    $u_stmt = mysqli_prepare($conn, "UPDATE services SET category_id = ?, service_name = ?, description = ?, price = ?, min_price = ?, max_price = ?, status = ?, instagram_video_url = ?, image = ? WHERE id = ? AND provider_id = ?");
                    mysqli_stmt_bind_param($u_stmt, "issdddsssii", $category_id, $service_name, $description, $base_price, $min_price, $max_price, $status, $instagram_video_url, $main_image_name, $service_id, $provider_id);
                } else {
                    $u_stmt = mysqli_prepare($conn, "UPDATE services SET category_id = ?, service_name = ?, description = ?, price = ?, min_price = ?, max_price = ?, status = ?, instagram_video_url = ? WHERE id = ? AND provider_id = ?");
                    mysqli_stmt_bind_param($u_stmt, "issdddssii", $category_id, $service_name, $description, $base_price, $min_price, $max_price, $status, $instagram_video_url, $service_id, $provider_id);
                }

                if (mysqli_stmt_execute($u_stmt)) {
                    $target_service_id = $service_id;
                    $message = "Service updated successfully with pricing: ₹" . number_format($min_price, 0) . " - ₹" . number_format($max_price, 0);
                    $message_type = "success";
                    $edit_service = null;
                } else {
                    $message = "Database error while updating service.";
                    $message_type = "error";
                }
                mysqli_stmt_close($u_stmt);
            } else {
                // CREATE NEW SERVICE
                $ins = mysqli_prepare($conn, "INSERT INTO services (provider_id, category_id, service_name, description, price, min_price, max_price, status, instagram_video_url, image) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($ins, "iissdddsss", $provider_id, $category_id, $service_name, $description, $base_price, $min_price, $max_price, $status, $instagram_video_url, $main_image_name);

                if (mysqli_stmt_execute($ins)) {
                    $target_service_id = mysqli_insert_id($conn);
                    $message = "New service created successfully! Set budget range: ₹" . number_format($min_price, 0) . " - ₹" . number_format($max_price, 0);
                    $message_type = "success";
                } else {
                    $message = "Database error while creating service.";
                    $message_type = "error";
                }
                mysqli_stmt_close($ins);
            }

            // Handle Video Uploads (Up to 3 Videos: MP4, WebM, MOV)
            if (isset($target_service_id) && isset($_FILES["service_videos"])) {
                $v_cnt_res = mysqli_query($conn, "SELECT COUNT(*) AS c FROM service_videos WHERE service_id = {$target_service_id}");
                $curr_v_count = ($v_cnt_res && $row = mysqli_fetch_assoc($v_cnt_res)) ? (int)$row['c'] : 0;

                if (is_array($_FILES["service_videos"]["name"])) {
                    foreach ($_FILES["service_videos"]["name"] as $idx => $v_name) {
                        if ($curr_v_count >= 3) {
                            break; // Limit to 3 videos
                        }
                        if ($_FILES["service_videos"]["error"][$idx] === UPLOAD_ERR_OK) {
                            $v_tmp = $_FILES["service_videos"]["tmp_name"][$idx];
                            $v_ext = strtolower(pathinfo($v_name, PATHINFO_EXTENSION));
                            $v_size = $_FILES["service_videos"]["size"][$idx];
                            if (in_array($v_ext, $allowed_video_exts) && $v_size <= $max_video_size) {
                                $v_filename = "video_" . uniqid("", true) . "." . $v_ext;
                                if (move_uploaded_file($v_tmp, $videos_upload_dir . $v_filename)) {
                                    $v_title = pathinfo($v_name, PATHINFO_FILENAME);
                                    @mysqli_query($conn, "INSERT INTO service_videos (service_id, video_path, title) VALUES ({$target_service_id}, '{$v_filename}', '" . mysqli_real_escape_string($conn, $v_title) . "')");
                                    $curr_v_count++;
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

/* =========================================================
   FETCH MY SERVICES
========================================================= */
$my_services = mysqli_query($conn, "
    SELECT 
        s.*, 
        c.name AS category_name,
        (SELECT COUNT(*) FROM service_videos WHERE service_id = s.id) AS video_count
    FROM services s
    LEFT JOIN categories c ON s.category_id = c.id
    WHERE s.provider_id = {$provider_id}
    ORDER BY s.id DESC
");

// Categories list for dropdown
$categories_res = mysqli_query($conn, "SELECT id, name FROM categories WHERE status = 'active' ORDER BY name ASC");
$all_categories = [];
if ($categories_res) {
    while ($c = mysqli_fetch_assoc($categories_res)) {
        $all_categories[] = $c;
    }
}

// Fetch all provider services with their attached showcase videos
$services_list = [];
if ($my_services) {
    while ($s = mysqli_fetch_assoc($my_services)) {
        $vid_res = mysqli_query($conn, "SELECT id, video_path, title FROM service_videos WHERE service_id = {$s['id']} ORDER BY id ASC");
        $vids = [];
        if ($vid_res) {
            while ($v = mysqli_fetch_assoc($vid_res)) {
                $vids[] = $v;
            }
        }
        $s['videos'] = $vids;
        $services_list[] = $s;
    }
}

if ($edit_service) {
    $edit_service['videos'] = $existing_videos;
}

// Metrics
$r_tot = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services WHERE provider_id = {$provider_id}");
$stat_total = ($r_tot && $row = mysqli_fetch_assoc($r_tot)) ? (int)$row["total"] : 0;

$r_act = mysqli_query($conn, "SELECT COUNT(*) AS total FROM services WHERE provider_id = {$provider_id} AND status = 'active'");
$stat_active = ($r_act && $row = mysqli_fetch_assoc($r_act)) ? (int)$row["total"] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Services & Pricing | CaptureHub Provider</title>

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
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 24px;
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

        .provider-badge {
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

        /* HEADER & METRICS */
        .page-header {
            padding: 40px 0 25px;
        }

        .header-top small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #777777;
            display: block;
            margin-bottom: 4px;
        }

        .header-top h1 {
            font-size: clamp(26px, 3.5vw, 34px);
            font-weight: 800;
            letter-spacing: -1px;
            color: #111111;
        }

        .metrics-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-top: 20px;
            margin-bottom: 30px;
        }

        .metric-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 12px;
            padding: 22px 26px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
            transition: all 0.2s ease;
        }

        .metric-card:hover {
            border-color: #111111;
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.04);
        }

        .metric-icon-box {
            width: 56px;
            height: 56px;
            border-radius: 10px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #334155;
            flex-shrink: 0;
            transition: all 0.2s ease;
        }

        .metric-card:hover .metric-icon-box {
            background: #111111;
            color: #ffffff;
            border-color: #111111;
        }

        .metric-card h4 {
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #777777;
            margin-bottom: 6px;
        }

        .metric-card .num {
            font-size: 34px;
            font-weight: 800;
            color: #111111;
            line-height: 1;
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

        /* ALERTS */
        .alert-box {
            padding: 14px 18px;
            border-radius: 6px;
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

        /* SERVICES SECTION HEADER */
        .services-header-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 22px;
            padding-bottom: 14px;
            border-bottom: 1px solid #e2e8f0;
        }

        .services-title {
            font-size: 20px;
            font-weight: 800;
            color: #0f172a;
            margin: 0;
        }

        .services-subtitle {
            font-size: 13px;
            color: #64748b;
            margin-top: 2px;
        }

        /* ROUND ADD SERVICE BUTTON (TOP RIGHT) */
        .btn-add-service-round {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            padding: 10px 20px;
            border-radius: 9999px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.15);
            text-decoration: none;
        }

        .btn-add-service-round:hover {
            background: #2563eb;
            border-color: #2563eb;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(37, 99, 235, 0.28);
        }

        .btn-add-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.2);
            font-size: 17px;
            font-weight: 800;
            line-height: 1;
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

        .floating-add-btn:hover {
            transform: scale(1.1) translateY(-3px);
            background: #2563eb;
            box-shadow: 0 14px 32px rgba(37, 99, 235, 0.4);
        }

        /* 3X3 SERVICES CARDS GRID */
        .services-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-bottom: 60px;
        }

        .service-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            cursor: pointer;
            transition: all 0.22s cubic-bezier(0.16, 1, 0.3, 1);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02);
        }

        .service-card:hover {
            transform: translateY(-4px);
            border-color: #111111;
            box-shadow: 0 14px 30px rgba(0, 0, 0, 0.08);
        }

        /* COVER IMAGE & FLOATING BADGES */
        .service-card-cover {
            position: relative;
            width: 100%;
            aspect-ratio: 1 / 1;
            background: #f1f5f9;
            overflow: hidden;
        }

        .service-cover-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.35s ease;
        }

        .service-card:hover .service-cover-img {
            transform: scale(1.04);
        }

        .service-cover-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            gap: 4px;
            background: #f8fafc;
        }

        .cover-floating-badges {
            position: absolute;
            top: 10px;
            left: 10px;
            right: 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            z-index: 2;
        }

        .category-pill {
            font-size: 10px;
            font-weight: 800;
            background: rgba(15, 23, 42, 0.85);
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            color: #ffffff;
            padding: 3px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }

        .status-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            padding: 3px 8px;
            border-radius: 4px;
            white-space: nowrap;
            transition: 0.2s;
            text-decoration: none;
        }

        .status-active {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .status-inactive {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .cover-video-badge {
            position: absolute;
            bottom: 10px;
            right: 10px;
            font-size: 10px;
            font-weight: 700;
            background: rgba(15, 23, 42, 0.85);
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            color: #ffffff;
            padding: 3px 7px;
            border-radius: 4px;
        }

        /* CARD CONTENT BODY */
        .service-card-body {
            padding: 18px 20px;
            display: flex;
            flex-direction: column;
            gap: 14px;
            flex: 1;
            justify-content: space-between;
        }

        .service-card-info {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .service-card-title {
            font-size: 16px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.35;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            margin: 0;
        }

        .service-card-desc {
            font-size: 12px;
            color: #64748b;
            line-height: 1.5;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            margin: 0;
        }

        .service-card-pricing {
            padding-top: 10px;
            border-top: 1px dashed #e2e8f0;
        }

        .service-card-pricing small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
            margin-bottom: 2px;
        }

        .service-card-pricing .price-val {
            font-size: 17px;
            font-weight: 800;
            color: #0f172a;
        }

        .service-card-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding-top: 12px;
            border-top: 1px solid #f1f5f9;
        }

        .btn-card-edit {
            flex: 1;
            padding: 8px 12px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-align: center;
            transition: 0.2s;
        }
        .btn-card-edit:hover {
            background: #333333;
        }

        .btn-card-delete {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            background: #fff5f5;
            border: 1px solid #fecaca;
            border-radius: 6px;
            color: #dc2626;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            padding: 8px 10px;
        }
        .btn-card-delete:hover {
            background: #fee2e2;
            border-color: #f87171;
        }

        .empty-services-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 60px 20px;
            text-align: center;
            color: #64748b;
            margin-bottom: 60px;
        }
        .empty-services-card h4 {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 6px;
        }
        .empty-services-card p {
            font-size: 13px;
            max-width: 440px;
            margin: 0 auto;
        }

        /* SQUARE FRAME POP-UP MODAL */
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

        /* FORM ELEMENTS INSIDE MODAL */
        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            font-size: 11px;
            font-weight: 800;
            color: #334155;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 13px;
            font-family: inherit;
            outline: none;
            background: #ffffff;
            transition: border-color 0.2s;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: #111111;
        }

        .form-group textarea {
            min-height: 80px;
            resize: vertical;
        }

        .price-range-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
            box-sizing: border-box;
            width: 100%;
        }

        .price-range-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
            gap: 10px;
        }

        .price-range-title span {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #0f172a;
        }

        .price-range-badge {
            font-size: 10px;
            font-weight: 700;
            background: #ffffff;
            color: #334155;
            border: 1px solid #cbd5e1;
            padding: 2px 7px;
            border-radius: 4px;
            white-space: nowrap;
        }

        .price-inputs-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            width: 100%;
            box-sizing: border-box;
        }

        .price-input-item {
            min-width: 0;
            width: 100%;
            box-sizing: border-box;
        }

        .price-input-item label {
            font-size: 10px;
            font-weight: 700;
            color: #64748b;
            margin-bottom: 4px;
            display: block;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .price-input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
            box-sizing: border-box;
        }

        .price-currency {
            position: absolute;
            left: 10px;
            font-weight: 700;
            color: #64748b;
            font-size: 13px;
            pointer-events: none;
            z-index: 2;
        }

        .price-input-wrapper input {
            width: 100% !important;
            min-width: 0 !important;
            box-sizing: border-box !important;
            padding: 10px 10px 10px 24px !important;
            border: 1px solid #cbd5e1 !important;
            border-radius: 6px !important;
            font-size: 13px !important;
            background: #ffffff !important;
            color: #0f172a !important;
            outline: none !important;
            transition: border-color 0.2s;
        }

        .price-input-wrapper input:focus {
            border-color: #111111 !important;
        }

        .price-preview-hint {
            margin-top: 10px;
            font-size: 11px;
            color: #065f46;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            border-radius: 6px;
            padding: 6px 10px;
            font-weight: 600;
        }

        .image-upload-wrap {
            border: 1.5px dashed #cbd5e1;
            border-radius: 6px;
            padding: 14px;
            text-align: center;
            background: #f8fafc;
            position: relative;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .image-upload-wrap:hover {
            border-color: #111111;
            background: #ffffff;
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

        .upload-preview-box {
            display: none;
            width: 100%;
            max-width: 220px;
            aspect-ratio: 1 / 1;
            border-radius: 8px;
            overflow: hidden;
            background: #f1f5f9;
            margin: 10px auto 0;
        }

        .upload-preview-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .submit-btn {
            flex: 1;
            padding: 12px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .submit-btn:hover {
            background: #2563eb;
            border-color: #2563eb;
        }

        .btn-cancel-modal {
            padding: 12px 18px;
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s;
        }
        .btn-cancel-modal:hover {
            background: #e2e8f0;
            color: #0f172a;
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
            .services-grid {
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
            .metrics-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {
            .services-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
            .btn-add-service-round {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'services'; require_once __DIR__ . '/../includes/header_provider.php'; ?>

<main class="container">

    <div class="page-header">
        <div class="header-top">
            <small>SERVICE CATALOG & BUDGET RANGE</small>
            <h1>My Services & Pricing</h1>
        </div>

        <div class="metrics-row">
            <div class="metric-card">
                <div>
                    <h4>Total Services</h4>
                    <span class="num"><?php echo $stat_total; ?></span>
                </div>
                <div class="metric-icon-box">
                    <span class="material-symbols-outlined">photo_camera</span>
                </div>
            </div>
            <div class="metric-card">
                <div>
                    <h4>Active on Marketplace</h4>
                    <span class="num"><?php echo $stat_active; ?></span>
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

    <!-- SERVICES HEADER BAR -->
    <div class="services-header-bar">
        <div>
            <h3 class="services-title">My Services (<?php echo count($services_list); ?>)</h3>
            <p class="services-subtitle">Manage your creative offerings, pricing packages, and media showcase.</p>
        </div>
        <button type="button" class="btn-add-service-round" onclick="openServiceModal()" title="Add New Service">
            <span class="btn-add-icon">+</span>
            <span class="btn-add-label">Add Service</span>
        </button>
    </div>

    <!-- 3X3 SERVICES CARDS GRID -->
    <?php if (!empty($services_list)): ?>
        <div class="services-grid">
            <?php foreach ($services_list as $s): ?>
                <?php
                $hasImg = (!empty($s["image"]) && file_exists($main_upload_dir . $s["image"]));
                $is_active = ($s["status"] === "active");

                $minP = !empty($s["min_price"]) ? (float)$s["min_price"] : (float)$s["price"];
                $maxP = !empty($s["max_price"]) ? (float)$s["max_price"] : $minP;

                if ($minP != $maxP && $maxP > $minP) {
                    $price_label = "₹" . number_format($minP, 0) . " - ₹" . number_format($maxP, 0);
                } else {
                    $price_label = "₹" . number_format($minP, 0);
                }
                $jsonService = htmlspecialchars(json_encode($s), ENT_QUOTES, 'UTF-8');
                ?>
                <div class="service-card" onclick="openServiceModal(<?php echo $jsonService; ?>)">
                    <!-- COVER IMAGE / MEDIA PREVIEW -->
                    <div class="service-card-cover">
                        <?php if ($hasImg): ?>
                            <img src="<?php echo htmlspecialchars($main_upload_url . $s["image"]); ?>" alt="<?php echo htmlspecialchars($s["service_name"]); ?>" class="service-cover-img" loading="lazy">
                        <?php else: ?>
                            <div class="service-cover-placeholder">
                                <span class="material-symbols-outlined" style="font-size:36px; color:#94a3b8;">photo_camera</span>
                                <small>No Cover Photo</small>
                            </div>
                        <?php endif; ?>

                        <div class="cover-floating-badges">
                            <span class="category-pill"><?php echo htmlspecialchars($s["category_name"] ?? "General"); ?></span>
                            <a href="services.php?toggle_status=<?php echo (int)$s["id"]; ?>" class="status-badge <?php echo $is_active ? 'status-active' : 'status-inactive'; ?>" onclick="event.stopPropagation();" title="Click to toggle status">
                                <?php echo $is_active ? '● Active' : '○ Inactive'; ?>
                            </a>
                        </div>

                        <?php if (!empty($s["video_count"]) && (int)$s["video_count"] > 0): ?>
                            <span class="cover-video-badge">
                                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">movie</span> <?php echo (int)$s["video_count"]; ?> Video<?php echo (int)$s["video_count"] > 1 ? "s" : ""; ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- CARD CONTENT -->
                    <div class="service-card-body">
                        <div class="service-card-info">
                            <h4 class="service-card-title" title="<?php echo htmlspecialchars($s["service_name"]); ?>">
                                <?php echo htmlspecialchars($s["service_name"]); ?>
                            </h4>
                            <p class="service-card-desc">
                                <?php echo htmlspecialchars($s["description"]); ?>
                            </p>
                        </div>

                        <div class="service-card-pricing">
                            <small>Pricing / Budget Range</small>
                            <div class="price-val"><?php echo htmlspecialchars($price_label); ?></div>
                        </div>

                        <div class="service-card-actions" onclick="event.stopPropagation()">
                            <button type="button" class="btn-card-edit" onclick="openServiceModal(<?php echo $jsonService; ?>)">
                                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">edit</span> Edit Service
                            </button>
                            <a href="services.php?delete=<?php echo (int)$s["id"]; ?>" class="btn-card-delete" onclick="return confirm('Are you sure you want to delete this service?');" title="Delete this service">
                                <span class="material-symbols-outlined icon-xs">delete</span>
                                <span>Delete</span>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-services-card">
            <div style="font-size: 44px; margin-bottom: 12px;"><span class="material-symbols-outlined" style="font-size:48px; color:#94a3b8;">work</span></div>
            <h4>No Services Listed Yet</h4>
            <p>You haven't added any creative services yet. Click the button below to add your first service package!</p>
            <button type="button" class="btn-add-service-round" onclick="openServiceModal()" style="margin-top: 18px;">
                <span class="btn-add-icon">+</span>
                <span class="btn-add-label">Add Your First Service</span>
            </button>
        </div>
    <?php endif; ?>

    </main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<!-- SQUARE FRAME POP-UP MODAL (CREATE / EDIT SERVICE) -->
    <div class="service-modal-overlay" id="serviceModalOverlay" data-lenis-prevent onclick="closeServiceModal(event)">
        <div class="service-modal-frame" data-lenis-prevent onclick="event.stopPropagation()">
            <div class="modal-frame-head">
                <button type="button" class="modal-close-btn" onclick="closeServiceModal()" aria-label="Close modal"><span class="material-symbols-outlined icon-sm">close</span></button>
                <div style="display:flex; align-items:center; gap:10px;">
                    <h3 id="modalHeadTitle" style="margin:0; font-size:17px; font-weight:800; color:#0f172a;">
                        Add New Service
                    </h3>
                </div>
            </div>

            <form method="POST" action="services.php" enctype="multipart/form-data" id="serviceForm" style="display:flex; flex-direction:column; flex:1 1 auto; min-height:0; overflow:hidden; margin:0;">
                <input type="hidden" name="save_service" value="1">
                <input type="hidden" name="service_id" id="modalServiceId" value="">

                <div class="modal-frame-body" id="mServiceBody" data-lenis-prevent>
                    <!-- Category -->
                    <div class="form-group">
                        <label for="modal_category_id">Category *</label>
                        <select id="modal_category_id" name="category_id" required>
                            <option value="">Select Category</option>
                            <?php foreach ($all_categories as $c): ?>
                                <option value="<?php echo (int)$c["id"]; ?>">
                                    <?php echo htmlspecialchars($c["name"]); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Service Name -->
                    <div class="form-group">
                        <label for="modal_service_name">Service Name *</label>
                        <input 
                            type="text" 
                            id="modal_service_name" 
                            name="service_name" 
                            placeholder="e.g. Cinematic Wedding Highlights" 
                            required
                        >
                    </div>

                    <!-- PRICING & BUDGET RANGE -->
                    <div class="price-range-box">
                        <div class="price-range-title">
                            <span><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">payments</span> Pricing & Budget Range *</span>
                            <span class="price-range-badge">Budget Matching</span>
                        </div>

                        <div class="price-inputs-grid">
                            <div class="price-input-item">
                                <label for="modal_min_price">Minimum Price (₹)</label>
                                <div class="price-input-wrapper">
                                    <span class="price-currency">₹</span>
                                    <input 
                                        type="number" 
                                        id="modal_min_price" 
                                        name="min_price" 
                                        min="0" 
                                        step="1" 
                                        placeholder="500" 
                                        required
                                        oninput="updatePricePreview()"
                                    >
                                </div>
                            </div>

                            <div class="price-input-item">
                                <label for="modal_max_price">Maximum Price (₹)</label>
                                <div class="price-input-wrapper">
                                    <span class="price-currency">₹</span>
                                    <input 
                                        type="number" 
                                        id="modal_max_price" 
                                        name="max_price" 
                                        min="0" 
                                        step="1" 
                                        placeholder="1500" 
                                        required
                                        oninput="updatePricePreview()"
                                    >
                                </div>
                            </div>
                        </div>

                        <div class="price-preview-hint" id="pricePreviewText">
                            Client displays: Range under ₹500 - ₹1,500
                        </div>
                    </div>

                    <!-- Description -->
                    <div class="form-group">
                        <label for="modal_description">Description *</label>
                        <textarea 
                            id="modal_description" 
                            name="description" 
                            placeholder="Detail what is included in this package, deliverables, hours, equipment, etc." 
                            required
                        ></textarea>
                    </div>

                    <!-- Instagram Video URL -->
                    <div class="form-group">
                        <label for="modal_instagram_video_url">Instagram Reel / Video (Optional)</label>
                        <input 
                            type="text" 
                            id="modal_instagram_video_url" 
                            name="instagram_video_url" 
                            placeholder="https://www.instagram.com/p/..." 
                        >
                    </div>

                    <!-- Status -->
                    <div class="form-group">
                        <label for="modal_status">Status</label>
                        <select id="modal_status" name="status">
                            <option value="active">Active (Visible to Clients)</option>
                            <option value="inactive">Inactive (Hidden)</option>
                        </select>
                    </div>

                    <!-- Cover Photo -->
                    <div class="form-group">
                        <label>Cover Photo</label>
                        <div id="modalExistingCoverWrap" style="display:none; margin-bottom:8px;">
                            <img id="modalExistingCoverImg" src="" alt="Cover" class="current-img-thumb" style="width:100%; max-width:200px; aspect-ratio:1/1; object-fit:cover; border-radius:8px; margin:0 auto; display:block;">
                            <small style="display:block; color:#64748b; font-size:11px; margin-top:4px;">Current cover photo. Choose a file below to replace.</small>
                        </div>

                        <div class="image-upload-wrap">
                            <input type="file" name="image" id="serviceImageInput" accept="image/jpeg,image/png,image/webp">
                            <div style="font-size:13px; font-weight:700; color:#111;">Select Cover Photo</div>
                            <div style="font-size:11px; color:#888;">JPG, PNG, WebP up to 8MB</div>
                            <div class="upload-preview-box" id="servicePreviewBox">
                                <img id="servicePreviewImg" src="" alt="Preview">
                            </div>
                        </div>
                    </div>

                    <!-- Showcase Videos (Max 3) -->
                    <div class="form-group">
                        <label><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">movie</span> Service Showcase Videos (Up to 3 Videos)</label>
                        <div id="modalExistingVideosList"></div>

                        <div id="modalVideoUploadBox" class="image-upload-wrap" style="border-style: dashed; padding: 20px; margin-top:8px;">
                            <input type="file" name="service_videos[]" id="modalServiceVideos" multiple accept="video/mp4,video/webm,video/quicktime,video/mkv">
                            <div style="font-size:13px; font-weight:700; color:#111;"><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">movie</span> Upload Showcase Videos (Max 3)</div>
                            <div style="font-size:11px; color:#888; margin-top: 2px;">MP4, WebM, MOV up to 40MB each</div>
                        </div>
                    </div>

                    <div id="uploadStatusMsg" style="display: none; margin-bottom: 14px; padding: 12px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; font-size: 12px; color: #166534; text-align: center; font-weight: 600;">
                        <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">hourglass_top</span> Uploading media files (up to 40MB)... Please wait, do not close or refresh this tab.
                    </div>
                </div>

                <!-- PINNED MODAL FOOTER: ALWAYS VISIBLE WITHOUT SCROLLING -->
                <div class="modal-frame-foot">
                    <button type="submit" class="submit-btn" id="serviceSubmitBtn">
                        Publish Service
                    </button>
                    <a href="#" id="modalDeleteServiceBtn" class="btn-modal-delete" onclick="return confirm('Are you sure you want to permanently delete this service listing?');" style="display:none; align-items:center; justify-content:center; gap:6px; padding:10px 16px; font-size:13px; font-weight:700; background:#ef4444; color:#ffffff !important; border-radius:8px; text-decoration:none;">
                        <span class="material-symbols-outlined icon-xs">delete</span>
                        <span>Delete Service</span>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- FLOATING ACTION BUTTON (BOTTOM RIGHT) -->
    <button type="button" class="floating-add-btn" onclick="openServiceModal()" title="Add New Service" aria-label="Add New Service">
        <span>+</span>
    </button>

<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    let lenis = null;

    function updatePricePreview() {
        const minEl = document.getElementById('modal_min_price');
        const maxEl = document.getElementById('modal_max_price');
        const preview = document.getElementById('pricePreviewText');
        if (!minEl || !maxEl || !preview) return;

        const minVal = parseFloat(minEl.value) || 0;
        const maxVal = parseFloat(maxEl.value) || minVal;

        if (minVal > 0 && maxVal > minVal) {
            preview.innerText = `Client displays: Range under ₹${minVal.toLocaleString()} - ₹${maxVal.toLocaleString()}`;
        } else if (minVal > 0) {
            preview.innerText = `Client displays: Fixed rate ₹${minVal.toLocaleString()}`;
        } else {
            preview.innerText = `Client displays: Budget pricing`;
        }
    }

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

        // Live cover photo preview
        const imgInput = document.getElementById('serviceImageInput');
        const previewBox = document.getElementById('servicePreviewBox');
        const previewImg = document.getElementById('servicePreviewImg');
        if (imgInput && previewBox && previewImg) {
            imgInput.addEventListener('change', function() {
                const file = this.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        previewImg.src = e.target.result;
                        previewBox.style.display = 'block';
                    };
                    reader.readAsDataURL(file);
                } else {
                    previewBox.style.display = 'none';
                }
            });
        }

        // Submit form progress indicator
        const sForm = document.getElementById('serviceForm');
        if (sForm) {
            sForm.addEventListener('submit', function() {
                const btn = document.getElementById('serviceSubmitBtn');
                const statusBox = document.getElementById('uploadStatusMsg');
                if (btn) {
                    btn.innerHTML = '<span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">hourglass_top</span> Saving Service & Media... Please wait';
                    btn.style.opacity = "0.75";
                    btn.style.pointerEvents = "none";
                }
                if (statusBox) {
                    statusBox.style.display = "block";
                }
            });
        }

        // Modal scroll isolation & wheel routing
        const modalOverlay = document.getElementById('serviceModalOverlay');
        const modalFrame = document.querySelector('.service-modal-frame');
        const modalBody = document.getElementById('mServiceBody');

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

        <?php if ($edit_service): ?>
            // Auto open modal when edit URL query is present
            openServiceModal(<?php echo json_encode($edit_service); ?>);
        <?php endif; ?>
    });

    // OPEN / CLOSE SERVICE MODAL
    function openServiceModal(service) {
        const modal = document.getElementById('serviceModalOverlay');
        const headTitle = document.getElementById('modalHeadTitle');
        const submitBtn = document.getElementById('serviceSubmitBtn');
        const modalServiceId = document.getElementById('modalServiceId');
        const catSelect = document.getElementById('modal_category_id');
        const nameInput = document.getElementById('modal_service_name');
        const minInput = document.getElementById('modal_min_price');
        const maxInput = document.getElementById('modal_max_price');
        const descInput = document.getElementById('modal_description');
        const instaInput = document.getElementById('modal_instagram_video_url');
        const statusSelect = document.getElementById('modal_status');
        const existingCoverWrap = document.getElementById('modalExistingCoverWrap');
        const existingCoverImg = document.getElementById('modalExistingCoverImg');
        const previewBox = document.getElementById('servicePreviewBox');
        const previewImg = document.getElementById('servicePreviewImg');
        const videosList = document.getElementById('modalExistingVideosList');
        const videoUploadBox = document.getElementById('modalVideoUploadBox');

        // Reset file inputs and preview
        if (previewBox) previewBox.style.display = 'none';
        if (previewImg) previewImg.src = '';
        const imgInput = document.getElementById('serviceImageInput');
        if (imgInput) imgInput.value = '';
        const vidInput = document.getElementById('modalServiceVideos');
        if (vidInput) vidInput.value = '';

        if (service && service.id) {
            // EDIT MODE
            headTitle.innerText = 'Edit Service #' + service.id;
            submitBtn.innerText = 'Update Service Listing';
            modalServiceId.value = service.id;
            catSelect.value = service.category_id || '';
            nameInput.value = service.service_name || '';
            minInput.value = service.min_price || service.price || '';
            maxInput.value = service.max_price || service.min_price || service.price || '';
            descInput.value = service.description || '';
            instaInput.value = service.instagram_video_url || '';
            statusSelect.value = service.status || 'active';

            const delServiceBtn = document.getElementById('modalDeleteServiceBtn');
            if (delServiceBtn) {
                delServiceBtn.style.display = 'inline-flex';
                delServiceBtn.href = 'services.php?delete=' + service.id;
            }

            // Existing cover
            if (service.image) {
                existingCoverWrap.style.display = 'block';
                existingCoverImg.src = '../uploads/services/' + service.image;
            } else {
                existingCoverWrap.style.display = 'none';
            }

            // Existing videos
            if (service.videos && service.videos.length > 0) {
                let vHtml = '<div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 10px; margin-bottom: 12px;">';
                service.videos.forEach(function(v) {
                    vHtml += `
                        <div style="border: 1px solid #e2e8f0; border-radius: 6px; padding: 6px; background: #fafafa; text-align: center;">
                            <video src="../uploads/services/videos/${v.video_path}" style="width: 100%; aspect-ratio: 1/1; object-fit: cover; border-radius: 4px; background: #000;" controls playsinline preload="metadata"></video>
                            <a href="services.php?delete_video=${v.id}&edit=${service.id}" onclick="return confirm('Delete this video clip?');" style="display: inline-flex; align-items: center; gap: 2px; margin-top: 6px; font-size: 11px; color: #dc2626; font-weight: 700; text-decoration: none;"><span class="material-symbols-outlined icon-xs">close</span> Remove</a>
                        </div>
                    `;
                });
                vHtml += '</div>';
                videosList.innerHTML = vHtml;

                if (service.videos.length >= 3) {
                    videoUploadBox.style.display = 'none';
                } else {
                    videoUploadBox.style.display = 'block';
                }
            } else {
                videosList.innerHTML = '';
                videoUploadBox.style.display = 'block';
            }
        } else {
            // ADD NEW MODE
            headTitle.innerText = 'Add New Service';
            submitBtn.innerText = 'Publish Service';
            modalServiceId.value = '';
            catSelect.value = '';
            nameInput.value = '';
            minInput.value = '';
            maxInput.value = '';
            descInput.value = '';
            instaInput.value = '';
            statusSelect.value = 'active';

            const delServiceBtn = document.getElementById('modalDeleteServiceBtn');
            if (delServiceBtn) {
                delServiceBtn.style.display = 'none';
                delServiceBtn.href = '#';
            }

            existingCoverWrap.style.display = 'none';
            videosList.innerHTML = '';
            videoUploadBox.style.display = 'block';
        }

        updatePricePreview();

        // Show modal & stop Lenis
        modal.classList.add('active');
        if (lenis) lenis.stop();
        document.body.style.overflow = 'hidden';
        document.documentElement.style.overflow = 'hidden';

        const modalBody = document.getElementById('mServiceBody');
        if (modalBody) modalBody.scrollTop = 0;
    }

    function closeServiceModal(e) {
        if (e && e.target && e.target.id !== 'serviceModalOverlay' && !e.target.classList.contains('modal-close-btn') && !e.target.classList.contains('btn-cancel-modal')) {
            return;
        }
        const modal = document.getElementById('serviceModalOverlay');
        if (modal) {
            modal.classList.remove('active');
        }

        if (lenis) lenis.start();
        document.body.style.overflow = '';
        document.documentElement.style.overflow = '';
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const modal = document.getElementById('serviceModalOverlay');
            if (modal && modal.classList.contains('active')) {
                closeServiceModal();
            }
        }
    });
</script>

</body>
</html>