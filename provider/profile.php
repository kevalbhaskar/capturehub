<?php
session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
require_once "../config/database.php";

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
$message = "";
$message_type = "info";

$base_upload_dir = dirname(__DIR__) . "/uploads/";
$profile_upload_dir = $base_upload_dir . "profiles/";
$qr_upload_dir = $base_upload_dir . "qr/";

$profile_upload_url = "../uploads/profiles/";
$qr_upload_url = "../uploads/qr/";

if (!is_dir($profile_upload_dir)) {
    @mkdir($profile_upload_dir, 0777, true);
}
if (!is_dir($qr_upload_dir)) {
    @mkdir($qr_upload_dir, 0777, true);
}

$allowed_exts = ["jpg", "jpeg", "png", "webp"];
$max_file_size = 8 * 1024 * 1024;

/* =========================================================
   FETCH OR CREATE PROFILE
========================================================= */
$stmt = mysqli_prepare($conn, "
    SELECT 
        pp.*, 
        u.name AS user_name, 
        u.email AS user_email 
    FROM provider_profiles pp
    RIGHT JOIN users u ON pp.user_id = u.id
    WHERE u.id = ?
");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$data = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (empty($data["id"])) {
    $ins = mysqli_prepare($conn, "INSERT INTO provider_profiles (user_id, profession) VALUES (?, 'Creative Professional')");
    mysqli_stmt_bind_param($ins, "i", $user_id);
    mysqli_stmt_execute($ins);
    $provider_id = mysqli_insert_id($conn);
    mysqli_stmt_close($ins);
} else {
    $provider_id = (int)$data["id"];
}

/* =========================================================
   DELETE ACCOUNT POST
========================================================= */
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["delete_account"])) {
    // 0. Block deletion if any bookings or services are pending / accepted / quote_sent
    $chk_pend = mysqli_query($conn, "
        SELECT COUNT(*) AS total 
        FROM bookings 
        WHERE (provider_id = {$provider_id} OR customer_id = {$user_id}) 
          AND status IN ('pending', 'quote_sent', 'accepted')
    ");
    $pend_count = ($chk_pend && $prow = mysqli_fetch_assoc($chk_pend)) ? (int)$prow["total"] : 0;

    if ($pend_count > 0) {
        $message = "Cannot delete account: You have {$pend_count} active or pending booking service(s). Please complete, resolve, or cancel all ongoing services before deleting your account.";
        $message_type = "error";
    } else {
        // 1. Delete associated uploaded files
        $img_res = mysqli_query($conn, "SELECT profile_image, payment_qr FROM provider_profiles WHERE user_id = " . intval($user_id));
    if ($img_res && $row = mysqli_fetch_assoc($img_res)) {
        if (!empty($row["profile_image"]) && file_exists($profile_upload_dir . $row["profile_image"])) {
            @unlink($profile_upload_dir . $row["profile_image"]);
        }
        if (!empty($row["payment_qr"]) && file_exists($qr_upload_dir . $row["payment_qr"])) {
            @unlink($qr_upload_dir . $row["payment_qr"]);
        }
    }

    // Delete portfolio images if any
    if ($provider_id > 0) {
        $port_res = mysqli_query($conn, "SELECT image_path FROM portfolio WHERE provider_id = " . intval($provider_id));
        if ($port_res) {
            while ($p_row = mysqli_fetch_assoc($port_res)) {
                if (!empty($p_row["image_path"]) && file_exists(dirname(__DIR__) . "/" . $p_row["image_path"])) {
                    @unlink(dirname(__DIR__) . "/" . $p_row["image_path"]);
                }
            }
        }
    }

    // 2. Perform DB Deletion with foreign key checks managed
    mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 0");
    if ($provider_id > 0) {
        mysqli_query($conn, "DELETE FROM availability WHERE provider_id = " . intval($provider_id));
        mysqli_query($conn, "DELETE FROM portfolio WHERE provider_id = " . intval($provider_id));
        mysqli_query($conn, "DELETE FROM payments WHERE provider_id = " . intval($provider_id));
        mysqli_query($conn, "DELETE FROM reviews WHERE provider_id = " . intval($provider_id));
        mysqli_query($conn, "DELETE FROM bookings WHERE provider_id = " . intval($provider_id));
        mysqli_query($conn, "DELETE FROM service_videos WHERE service_id IN (SELECT id FROM services WHERE provider_id = " . intval($provider_id) . ")");
        mysqli_query($conn, "DELETE FROM service_images WHERE service_id IN (SELECT id FROM services WHERE provider_id = " . intval($provider_id) . ")");
        mysqli_query($conn, "DELETE FROM services WHERE provider_id = " . intval($provider_id));
        mysqli_query($conn, "DELETE FROM provider_profiles WHERE user_id = " . intval($user_id));
    }
    mysqli_query($conn, "DELETE FROM users WHERE id = " . intval($user_id));
    mysqli_query($conn, "SET FOREIGN_KEY_CHECKS = 1");

    // 3. Destroy session
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();

        // 4. Redirect to home page with confirmation
        header("Location: ../index.php?account_deleted=1");
        exit;
    }
}

/* =========================================================
   SAVE PROFILE POST
========================================================= */
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST" && isset($_POST["save_profile"])) {
    $name = trim($_POST["name"] ?? "");
    $profession = trim($_POST["profession"] ?? "");
    $bio = trim($_POST["bio"] ?? "");
    $location = trim($_POST["location"] ?? "");
    $experience = intval($_POST["experience"] ?? 0);
    $whatsapp_number = trim($_POST["whatsapp_number"] ?? "");
    $upi_id = trim($_POST["upi_id"] ?? "");

    if ($name === "") {
        $message = "Your name is required.";
        $message_type = "error";
    } else {
        // Update User Name
        $u_upd = mysqli_prepare($conn, "UPDATE users SET name = ? WHERE id = ?");
        mysqli_stmt_bind_param($u_upd, "si", $name, $user_id);
        mysqli_stmt_execute($u_upd);
        mysqli_stmt_close($u_upd);
        $_SESSION["name"] = $name;

        $new_avatar = null;
        $upload_error = false;

        // Profile Avatar Upload
        if (isset($_FILES["profile_image"]) && $_FILES["profile_image"]["error"] === UPLOAD_ERR_OK) {
            $f_tmp = $_FILES["profile_image"]["tmp_name"];
            $f_ext = strtolower(pathinfo($_FILES["profile_image"]["name"], PATHINFO_EXTENSION));

            if (!in_array($f_ext, $allowed_exts) || getimagesize($f_tmp) === false) {
                $message = "Profile photo must be a JPG, PNG, or WebP image.";
                $message_type = "error";
                $upload_error = true;
            } elseif ($_FILES["profile_image"]["size"] > $max_file_size) {
                $message = "Profile photo exceeds 8MB limit.";
                $message_type = "error";
                $upload_error = true;
            } else {
                $new_avatar = "avatar_" . uniqid("", true) . "." . $f_ext;
                if (!move_uploaded_file($f_tmp, $profile_upload_dir . $new_avatar)) {
                    $message = "Failed to save profile picture.";
                    $message_type = "error";
                    $upload_error = true;
                } else {
                    if (!empty($data["profile_image"]) && file_exists($profile_upload_dir . $data["profile_image"])) {
                        @unlink($profile_upload_dir . $data["profile_image"]);
                    }
                }
            }
        }

        if (!$upload_error) {
            // Build dynamic update for provider_profiles
            $sql_upd = "UPDATE provider_profiles SET profession = ?, bio = ?, location = ?, experience = ?, whatsapp_number = ?, upi_id = ?";
            $params = [$profession, $bio, $location, $experience, $whatsapp_number, $upi_id];
            $types = "sssiis";

            if ($new_avatar !== null) {
                $sql_upd .= ", profile_image = ?";
                $params[] = $new_avatar;
                $types .= "s";
            }

            $sql_upd .= " WHERE user_id = ?";
            $params[] = $user_id;
            $types .= "i";

            $p_upd = mysqli_prepare($conn, $sql_upd);
            mysqli_stmt_bind_param($p_upd, $types, ...$params);
            if (mysqli_stmt_execute($p_upd)) {
                $message = "Profile updated successfully!";
                $message_type = "success";

                // Refresh data
                $data["user_name"] = $name;
                $data["profession"] = $profession;
                $data["bio"] = $bio;
                $data["location"] = $location;
                $data["experience"] = $experience;
                $data["whatsapp_number"] = $whatsapp_number;
                $data["upi_id"] = $upi_id;
                if ($new_avatar) $data["profile_image"] = $new_avatar;
            } else {
                $message = "Failed to update profile in database.";
                $message_type = "error";
            }
            mysqli_stmt_close($p_upd);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile & Portfolio Details | CaptureHub Provider</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="../assets/theme.css?v=2.4.0">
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
            max-width: 1100px;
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

        /* HEADER */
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

        /* PROFILE FORM CARD */
        .profile-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 8px;
            padding: 35px;
            margin-bottom: 60px;
        }

        /* TOP SECTION: Avatar on Left, Name & Email on Right */
        .profile-top-section {
            display: flex;
            gap: 36px;
            align-items: center;
            margin-bottom: 28px;
            padding-bottom: 28px;
            border-bottom: 1px solid #eeeeee;
        }

        .avatar-column {
            flex: 0 0 160px;
            text-align: center;
        }

        .avatar-preview-box {
            width: 160px;
            height: 160px;
            aspect-ratio: 1 / 1;
            border-radius: 8px;
            margin: 0 auto 14px;
            overflow: hidden;
            background: #111111;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            font-weight: 800;
            border: 3px solid #eeeeee;
        }

        .avatar-preview-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .file-upload-btn {
            display: inline-block;
            padding: 8px 16px;
            font-size: 12px;
            font-weight: 700;
            border: 1px solid #dddddd;
            border-radius: 6px;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .file-upload-btn:hover {
            border-color: #111111;
            background: #fafafa;
        }

        .file-upload-btn input[type="file"] {
            display: none;
        }

        .top-fields-column {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .top-fields-column .form-group {
            margin-bottom: 0;
        }

        /* BOTTOM FIELDS: Starts under photo box & email, 2 fields per row */
        .profile-bottom-fields {
            width: 100%;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
            margin-bottom: 18px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: #222222;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 11px 14px;
            border: 1px solid #dddddd;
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
            min-height: 100px;
            resize: vertical;
        }

        .payment-section {
            background: #fafafa;
            border: 1px solid #eeeeee;
            border-radius: 6px;
            padding: 18px 20px;
            margin-top: 10px;
            margin-bottom: 24px;
        }

        .payment-section h4 {
            font-size: 13px;
            font-weight: 800;
            margin-bottom: 4px;
            color: #111111;
        }

        .payment-section p {
            font-size: 12px;
            color: #777777;
            margin-bottom: 14px;
        }

        .profile-actions-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-top: 28px;
            padding-top: 24px;
            border-top: 1px solid #eeeeee;
            flex-wrap: wrap;
        }

        .save-btn {
            padding: 14px 28px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .save-btn:hover {
            background: #333333;
        }

        .delete-acc-btn {
            padding: 13px 22px;
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            transition: 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .delete-acc-btn:hover {
            background: #dc2626;
            color: #ffffff;
            border-color: #dc2626;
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

        @media (max-width: 850px) {
            .profile-top-section {
                flex-direction: column;
                align-items: center;
                gap: 20px;
            }
            .avatar-column {
                flex: 0 0 auto;
                width: 100%;
            }
            .top-fields-column {
                width: 100%;
            }
            .form-row {
                grid-template-columns: 1fr;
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
            .profile-card {
                padding: 24px;
            }
            .profile-actions-bar {
                flex-direction: column-reverse;
                align-items: stretch;
            }
            .save-btn, .delete-acc-btn {
                width: 100%;
                justify-content: center;
                text-align: center;
            }
        }
    </style>
</head>
<body>

<?php $active_nav = 'profile'; require_once __DIR__ . '/../includes/header_provider.php'; ?>

<main class="container">

    <div class="page-header">
        <div class="header-top">
            <small>CREATIVE PROFILE</small>
            <h1>My Professional Profile</h1>
        </div>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert-box <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <span><span class="material-symbols-outlined icon-sm"><?php echo $message_type === 'success' ? 'check_circle' : 'warning'; ?></span></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
    <?php endif; ?>

    <div class="profile-card">
        <form method="POST" enctype="multipart/form-data">

            <!-- TOP SECTION: Photo Box on Left, Name & Email on Right -->
            <div class="profile-top-section">
                <div class="avatar-column">
                    <div class="avatar-preview-box" id="avatarBox">
                        <?php if (!empty($data["profile_image"]) && file_exists($profile_upload_dir . $data["profile_image"])): ?>
                            <img src="<?php echo htmlspecialchars($profile_upload_url . $data["profile_image"]); ?>" alt="Profile Photo" id="avatarImg">
                        <?php else: ?>
                            <span id="avatarInit"><?php echo strtoupper(substr($data["user_name"] ?? "P", 0, 1)); ?></span>
                            <img src="" alt="Profile Photo" id="avatarImg" style="display:none;">
                        <?php endif; ?>
                    </div>

                    <label class="file-upload-btn">
                        <span>Change Photo</span>
                        <input type="file" name="profile_image" id="avatarInput" accept="image/jpeg,image/png,image/webp">
                    </label>
                    <div style="font-size:11px; color:#888; margin-top:6px;">JPG, PNG, WebP up to 8MB</div>
                </div>

                <div class="top-fields-column">
                    <div class="form-group">
                        <label for="name">Full Name *</label>
                        <input 
                            type="text" 
                            id="name" 
                            name="name" 
                            value="<?php echo htmlspecialchars($data["user_name"] ?? ""); ?>" 
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="email">Account Email</label>
                        <input 
                            type="email" 
                            id="email" 
                            value="<?php echo htmlspecialchars($data["user_email"] ?? ""); ?>" 
                            disabled
                            style="background:#f4f4f4; color:#777;"
                        >
                    </div>
                </div>
            </div>

            <!-- BOTTOM FIELDS: Full-width container starting beneath avatar & email -->
            <div class="profile-bottom-fields">
                <div class="form-row">
                    <div class="form-group">
                        <label for="profession">Profession / Title *</label>
                        <input 
                            type="text" 
                            id="profession" 
                            name="profession" 
                            placeholder="e.g. Wedding Photographer, Drone Cinematographer" 
                            value="<?php echo htmlspecialchars($data["profession"] ?? ""); ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="location">Location / City</label>
                        <input 
                            type="text" 
                            id="location" 
                            name="location" 
                            placeholder="e.g. Mumbai, Maharashtra" 
                            value="<?php echo htmlspecialchars($data["location"] ?? ""); ?>"
                        >
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="experience">Experience (Years)</label>
                        <input 
                            type="number" 
                            id="experience" 
                            name="experience" 
                            min="0" 
                            max="50" 
                            placeholder="e.g. 5" 
                            value="<?php echo htmlspecialchars((string)($data["experience"] ?? 0)); ?>"
                        >
                    </div>

                    <div class="form-group">
                        <label for="whatsapp_number">WhatsApp Number</label>
                        <input 
                            type="text" 
                            id="whatsapp_number" 
                            name="whatsapp_number" 
                            placeholder="+91 9876543210" 
                            value="<?php echo htmlspecialchars($data["whatsapp_number"] ?? ""); ?>"
                        >
                    </div>
                </div>

                <div class="form-group">
                    <label for="bio">Bio & Creative Background</label>
                    <textarea 
                        id="bio" 
                        name="bio" 
                        placeholder="Tell clients about your shooting style, creative vision, equipment used, and past experience..."
                    ><?php echo htmlspecialchars($data["bio"] ?? ""); ?></textarea>
                </div>

                <!-- PAYMENT INFORMATION: Clean UPI ID only -->
                <div class="payment-section">
                    <h4>Payment Information (Direct Client Settlements)</h4>
                    <p>Clients can use your UPI ID for direct payments and booking settlements.</p>

                    <div class="form-group" style="margin-bottom:0;">
                        <label for="upi_id">UPI ID / VPA</label>
                        <input 
                            type="text" 
                            id="upi_id" 
                            name="upi_id" 
                            placeholder="e.g. yourname@okhdfcbank" 
                            value="<?php echo htmlspecialchars($data["upi_id"] ?? ""); ?>"
                        >
                    </div>
                </div>

                <!-- ACTION BUTTONS: Save Profile & Delete Account -->
                <?php
                $chk_pend_ui = mysqli_query($conn, "
                    SELECT COUNT(*) AS total 
                    FROM bookings 
                    WHERE (provider_id = {$provider_id} OR customer_id = {$user_id}) 
                      AND status IN ('pending', 'quote_sent', 'accepted')
                ");
                $ui_pending_count = ($chk_pend_ui && $p_ui_row = mysqli_fetch_assoc($chk_pend_ui)) ? (int)$p_ui_row["total"] : 0;
                ?>
                <div class="profile-actions-bar">
                    <button type="submit" name="save_profile" value="1" class="save-btn">Save Profile Information</button>
                    
                    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                        <?php if ($ui_pending_count > 0): ?>
                            <span style="font-size:12px; color:#dc2626; font-weight:600;">
                                <span class="material-symbols-outlined icon-xs" style="vertical-align:-2px;">warning</span> <?php echo $ui_pending_count; ?> pending service(s) remaining
                            </span>
                            <button 
                                type="button" 
                                class="delete-acc-btn" 
                                style="opacity:0.65; cursor:not-allowed;"
                                onclick="alert('You cannot delete your account while you have <?php echo $ui_pending_count; ?> active or pending booking service(s). Please complete, resolve, or cancel all ongoing services first.');"
                            >
                                Delete Account
                            </button>
                        <?php else: ?>
                            <button 
                                type="submit" 
                                name="delete_account" 
                                value="1" 
                                class="delete-acc-btn" 
                                onclick="return confirm('Are you sure you want to permanently delete your account? This action cannot be undone and will delete all your services, bookings, and profile data.');"
                            >
                                Delete Account
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </form>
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

        const avatarInput = document.getElementById('avatarInput');
        const avatarImg = document.getElementById('avatarImg');
        const avatarInit = document.getElementById('avatarInit');

        if (avatarInput && avatarImg) {
            avatarInput.addEventListener('change', function() {
                const file = this.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        avatarImg.src = e.target.result;
                        avatarImg.style.display = 'block';
                        if (avatarInit) avatarInit.style.display = 'none';
                    }
                    reader.readAsDataURL(file);
                }
            });
        }
    });
</script>

</body>
</html>