<?php
ob_start();
session_start();
require_once "config/database.php";

// If user is already logged in, redirect to their dashboard
if (isset($_SESSION["user_id"])) {
    if ($_SESSION["role"] === "customer") {
        header("Location: customer/dashboard.php");
        exit;
    } elseif ($_SESSION["role"] === "provider") {
        header("Location: provider/dashboard.php");
        exit;
    } elseif ($_SESSION["role"] === "admin") {
        header("Location: admin/dashboard.php");
        exit;
    }
}

$message = "";
$message_type = "error";

// Keep form input values in case of validation error
$name_val = "";
$email_val = "";
$role_val = "customer";

/* =========================================================
   REGISTER USER
========================================================= */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";
    $role = trim($_POST["role"] ?? "customer");

    $name_val = $name;
    $email_val = $email;
    $role_val = ($role === "provider") ? "provider" : "customer";

    /* Validation */
    if ($name === "" || $email === "" || $password === "" || $confirm_password === "") {
        $message = "Please fill in all required fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $message = "Password must be at least 6 characters long.";
    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match. Please try again.";
    } elseif ($role !== "customer" && $role !== "provider") {
        $message = "Please select a valid account role.";
    } else {
        /* Check if email already exists */
        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($check, "s", $email);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);

        if (mysqli_stmt_num_rows($check) > 0) {
            $message = "An account with this email already exists. Please log in instead.";
        } else {
            /* Hash Password */
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            /* Create User */
            $stmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password, plain_password, role) VALUES (?, ?, ?, ?, ?)");
            if (!$stmt) {
                $stmt = mysqli_prepare($conn, "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, "ssss", $name, $email, $hashed_password, $role);
            } else {
                mysqli_stmt_bind_param($stmt, "sssss", $name, $email, $hashed_password, $password, $role);
            }

            if (mysqli_stmt_execute($stmt)) {
                $new_user_id = mysqli_insert_id($conn);

                // If registering as provider, initialize a provider_profiles entry with required profession
                if ($role === "provider") {
                    $prof_stmt = mysqli_prepare($conn, "INSERT INTO provider_profiles (user_id, profession) VALUES (?, 'Creative Professional')");
                    if ($prof_stmt) {
                        mysqli_stmt_bind_param($prof_stmt, "i", $new_user_id);
                        mysqli_stmt_execute($prof_stmt);
                        mysqli_stmt_close($prof_stmt);
                    }
                }

                /* Auto Login - Set Session Immediately */
                $_SESSION["user_id"] = $new_user_id;
                $_SESSION["name"] = $name;
                $_SESSION["role"] = $role;

                // Send Welcome Email (Non-blocking)
                try {
                    require_once __DIR__ . "/config/mail.php";
                    if ($role === "provider") {
                        $w_subj = "[CaptureHub] Welcome to CaptureHub — Start Offering Your Creative Services!";
                        $w_heading = "Welcome to CaptureHub, " . htmlspecialchars($name) . "!";
                        $w_body = '
                        <p class="paragraph">Hello <strong>' . htmlspecialchars($name) . '</strong>,</p>
                        <p class="paragraph">
                            Welcome to <strong>CaptureHub</strong>! We are thrilled to welcome you to our professional creator network.
                        </p>
                        <p class="paragraph">
                            CaptureHub connects talented photographers, videographers, and editors directly with clients looking for professional, high-end production.
                        </p>
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #111111; padding: 16px 20px; margin: 20px 0; border-radius: 6px;">
                            <div style="font-weight: 800; margin-bottom: 8px; font-size: 14px; color: #0f172a;">Recommended Next Steps:</div>
                            <ul style="margin: 0; padding-left: 20px; font-size: 13px; color: #475569; line-height: 1.8;">
                                <li><strong>Set Up Your Services:</strong> Define your packages, pricing (minimum / maximum rates), and deliverables.</li>
                                <li><strong>Complete Your Profile:</strong> Add your location, bio, WhatsApp number, and direct UPI ID / QR code for instant advance payments.</li>
                                <li><strong>Manage Client Quotes:</strong> Review booking requests, send tailored price quotes, and manage shoots effortlessly.</li>
                            </ul>
                        </div>
                        <p class="paragraph" style="font-size: 13px; color: #64748b;">
                            If you need any guidance or support setting up your listings, our team is always here to help.
                        </p>';
                        $w_cta = "Go to Provider Dashboard";
                        $w_url = get_app_base_url() . "/provider/dashboard.php";
                    } else {
                        $w_subj = "[CaptureHub] Welcome to CaptureHub — Discover & Book Elite Creatives!";
                        $w_heading = "Welcome to CaptureHub, " . htmlspecialchars($name) . "!";
                        $w_body = '
                        <p class="paragraph">Hello <strong>' . htmlspecialchars($name) . '</strong>,</p>
                        <p class="paragraph">
                            Thank you for joining <strong>CaptureHub</strong>! Your customer account is now active and ready to use.
                        </p>
                        <p class="paragraph">
                            Whether you need a wedding photographer, event videographer, commercial shoot, or professional video editor, CaptureHub makes hiring verified creative pros simple and secure.
                        </p>
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #111111; padding: 16px 20px; margin: 20px 0; border-radius: 6px;">
                            <div style="font-weight: 800; margin-bottom: 8px; font-size: 14px; color: #0f172a;">How CaptureHub Works For You:</div>
                            <ul style="margin: 0; padding-left: 20px; font-size: 13px; color: #475569; line-height: 1.8;">
                                <li><strong>Browse & Compare:</strong> Explore curated portfolios, verified reviews, and transparent pricing.</li>
                                <li><strong>Book with Confidence:</strong> Request your preferred date and receive custom quotes directly from creators.</li>
                                <li><strong>Secure 40/60 Milestone Payments:</strong> Pay 40% advance to lock your date, and pay the remaining 60% balance only after the shoot is completed.</li>
                            </ul>
                        </div>
                        <p class="paragraph" style="font-size: 13px; color: #64748b;">
                            Ready to capture your next unforgettable moments?
                        </p>';
                        $w_cta = "Explore Creative Services";
                        $w_url = get_app_base_url() . "/services.php";
                    }
                    $w_template = get_app_email_template("Welcome to CaptureHub", $w_heading, $w_body, $w_cta, $w_url);
                    @send_app_mail($email, $name, $w_subj, $w_template);
                } catch (\Throwable $t) {
                    // Silently continue so email failures never block user onboarding
                }

                /* Redirect By Role with Both Header and Script Fallback */
                $target_dashboard = ($role === "provider") ? "provider/dashboard.php" : "customer/dashboard.php";
                if (!headers_sent()) {
                    header("Location: " . $target_dashboard);
                }
                echo "<script>window.location.replace('" . $target_dashboard . "');</script>";
                exit;
            } else {
                $message = "Registration failed due to a database error. Please try again.";
            }
            mysqli_stmt_close($stmt);
        }
        mysqli_stmt_close($check);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | CaptureHub</title>
    <meta name="description" content="Register for a CaptureHub account to book photographers, videographers, and editors or offer your creative services.">

    <!-- Lenis Smooth Scroll CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="assets/theme.css?v=2.4.0">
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
            padding: 0 30px;
        }

        /* =========================================================
           NAVBAR (STANDARDIZED HOMEPAGE HEADER)
        ========================================================= */
        .navbar {
            width: 100%;
            height: 82px;
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border-bottom: 1px solid #eeeeee;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 1000;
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

        /* BOTH BUTTONS MATCH THE LOGIN BUTTON OUTLINE LOOK & HOVER CONTRAST */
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

        /* MOBILE BURGER TOGGLE */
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
        }

        .mobile-toggle svg {
            width: 22px;
            height: 22px;
            stroke: #111111;
        }

        /* MOBILE MENU DRAWER */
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
            gap: 14px;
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

        .mobile-drawer-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 8px;
        }

        /* =========================================================
           BREADCRUMB BAR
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
           AUTH SECTION
        ========================================================= */
        .auth-wrapper {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 20px 0 60px;
        }

        .auth-card {
            background: #ffffff;
            width: 100%;
            max-width: 520px;
            margin: 0 auto;
            padding: 40px 38px;
            border: 1px solid #eeeeee;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
            transition: box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .auth-card-top {
            text-align: center;
            margin-bottom: 24px;
        }

        .auth-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 4px 10px;
            border-radius: 4px;
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #e2e8f0;
            margin-bottom: 12px;
        }

        .auth-card h1 {
            font-size: 26px;
            font-weight: 800;
            letter-spacing: -0.6px;
            margin-bottom: 6px;
            color: #111111;
        }

        .auth-subtitle {
            color: #666666;
            font-size: 14px;
            line-height: 1.5;
        }

        /* ROLE SELECTOR CARDS */
        .role-selector-label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 10px;
            color: #222222;
        }

        .role-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 24px;
        }

        .role-card {
            border: 1.5px solid #dddddd;
            border-radius: 8px;
            padding: 14px 16px;
            cursor: pointer;
            transition: 0.2s ease;
            display: flex;
            flex-direction: column;
            gap: 4px;
            background: #ffffff;
            user-select: none;
        }

        .role-card:hover {
            border-color: #777777;
        }

        .role-card.active {
            border-color: #111111;
            background: #fafafa;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .role-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .role-title {
            font-size: 14px;
            font-weight: 800;
            color: #111111;
        }

        .role-radio-dot {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            border: 2px solid #cccccc;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: 0.2s ease;
        }

        .role-card.active .role-radio-dot {
            border-color: #111111;
        }

        .role-card.active .role-radio-dot::after {
            content: '';
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #111111;
        }

        .role-desc {
            font-size: 12px;
            color: #777777;
            line-height: 1.4;
        }

        /* FORM INPUTS */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 7px;
            color: #222222;
        }

        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .form-group input {
            width: 100%;
            padding: 13px 15px;
            border: 1px solid #dddddd;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            outline: none;
            background: #ffffff;
            color: #111111;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .form-group input:focus {
            border-color: #111111;
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.05);
        }

        .form-group input::placeholder {
            color: #aaaaaa;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            background: none;
            border: none;
            cursor: pointer;
            padding: 4px;
            color: #777777;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .toggle-password:hover {
            color: #111111;
        }

        .toggle-password svg {
            width: 18px;
            height: 18px;
            stroke: currentColor;
        }

        .auth-btn {
            width: 100%;
            background: #111111;
            color: #ffffff !important;
            border: 1px solid #111111;
            padding: 13px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 10px;
            transition: 0.2s ease;
        }

        .auth-btn:hover {
            background: #333333;
            border-color: #333333;
            color: #ffffff !important;
        }

        .auth-footer {
            text-align: center;
            margin-top: 24px;
            font-size: 13px;
            color: #777777;
        }

        .auth-footer a {
            color: #111111;
            font-weight: 700;
            text-decoration: underline;
        }

        .auth-footer a:hover {
            color: #333333;
        }

        .error-box {
            color: #991b1b;
            background: #fee2e2;
            padding: 12px 14px;
            border-radius: 6px;
            margin-bottom: 22px;
            font-size: 13px;
            font-weight: 600;
            border: 1px solid #fecaca;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* DARK THEME SPECIFIC OVERRIDES */
        html.dark-theme .auth-card {
            background-color: #131b2e !important;
            border-color: #1e293b !important;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3) !important;
        }

        html.dark-theme .auth-card h1 {
            color: #f8fafc !important;
        }

        html.dark-theme .auth-subtitle {
            color: #94a3b8 !important;
        }

        html.dark-theme .auth-badge {
            background: #1e293b !important;
            color: #38bdf8 !important;
            border-color: #334155 !important;
        }

        html.dark-theme .role-selector-label {
            color: #e2e8f0 !important;
        }

        html.dark-theme .role-card {
            background: #0f172a !important;
            border-color: #334155 !important;
        }

        html.dark-theme .role-card:hover {
            border-color: #64748b !important;
        }

        html.dark-theme .role-card.active {
            border-color: #38bdf8 !important;
            background: #162035 !important;
        }

        html.dark-theme .role-title {
            color: #f8fafc !important;
        }

        html.dark-theme .role-desc {
            color: #94a3b8 !important;
        }

        html.dark-theme .role-card.active .role-radio-dot {
            border-color: #38bdf8 !important;
        }

        html.dark-theme .role-card.active .role-radio-dot::after {
            background: #38bdf8 !important;
        }

        html.dark-theme .form-group label {
            color: #e2e8f0 !important;
        }

        html.dark-theme .form-group input {
            background: #0f172a !important;
            border-color: #334155 !important;
            color: #f8fafc !important;
        }

        html.dark-theme .form-group input:focus {
            border-color: #38bdf8 !important;
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.15) !important;
        }

        html.dark-theme .toggle-password {
            color: #94a3b8 !important;
        }

        html.dark-theme .toggle-password:hover {
            color: #f8fafc !important;
        }

        html.dark-theme .auth-footer {
            color: #94a3b8 !important;
        }

        html.dark-theme .auth-footer a {
            color: #38bdf8 !important;
        }

        html.dark-theme .auth-btn {
            background: #f8fafc !important;
            color: #0b0f17 !important;
            border-color: #ffffff !important;
        }

        html.dark-theme .auth-btn:hover {
            background: #e2e8f0 !important;
            color: #0b0f17 !important;
        }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            .nav-links {
                display: none;
            }

            .mobile-toggle {
                display: inline-flex;
            }
        }

        @media (max-width: 768px) {
            .nav-actions .login-btn,
            .nav-actions .signup-btn {
                display: none !important;
            }

            .mobile-drawer-actions .login-btn,
            .mobile-drawer-actions .signup-btn {
                display: flex !important;
                justify-content: center;
                align-items: center;
                width: 100%;
            }
        }

        @media (max-width: 600px) {
            .container {
                padding: 0 20px;
            }

            .navbar {
                height: 72px;
            }

            .auth-card {
                padding: 30px 22px;
                border-radius: 10px;
            }

            .role-grid {
                grid-template-columns: 1fr;
            }

            .logo-img {
                height: 32px;
            }
        }
    </style>
</head>
<body>

<!-- NAVBAR -->
<header class="navbar">
    <div class="container navbar-inner">
        <a href="index.php" class="logo" aria-label="CaptureHub Home">
            <img src="logo.jpg" alt="CaptureHub" class="logo-img">
        </a>

        <!-- DESKTOP NAVIGATION -->
        <div class="nav-links">
            <a href="index.php">Home</a>
            <a href="categories.php">Categories</a>
            <a href="professionals.php">Professionals</a>
            <a href="index.php#how-it-works">How It Works</a>
            <a href="index.php#contact">Contact</a>
        </div>

        <!-- NAV ACTIONS: LOG IN BUTTON STYLED LIKE INDEX.PHP LOGIN BUTTON -->
        <div class="nav-actions">
            <a href="login.php" class="login-btn">Log In</a>

            <!-- MOBILE BURGER TOGGLE -->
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
            <a href="login.php" class="login-btn" style="text-align:center;">Log In</a>
        </div>
    </div>
</header>

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
    <div class="container">
        <div class="breadcrumb-inner">
            <a href="index.php">Home</a>
            <span>/</span>
            <span class="breadcrumb-current">Create Account</span>
        </div>
    </div>
</div>

<!-- REGISTER CARD -->
<main class="auth-wrapper">
    <div class="container">
        <div class="auth-card">
            <div class="auth-card-top">
                <div class="auth-badge">
                    <span class="material-symbols-outlined icon-xs" style="margin-right: 4px;">auto_awesome</span> Creative Network
                </div>
                <h1>Create Account</h1>
                <p class="auth-subtitle">Join CaptureHub to book creative services or offer your talent.</p>
            </div>

            <?php if ($message !== ""): ?>
                <div class="error-box">
                    <span class="material-symbols-outlined icon-sm">warning</span>
                    <span><?php echo htmlspecialchars($message); ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" id="registerForm" novalidate>
                <!-- HIDDEN ROLE INPUT -->
                <input type="hidden" name="role" id="roleInput" value="<?php echo htmlspecialchars($role_val); ?>">

                <!-- ROLE SELECTOR CARDS -->
                <span class="role-selector-label">I want to join as a:</span>
                <div class="role-grid">
                    <div 
                        class="role-card <?php echo $role_val === 'customer' ? 'active' : ''; ?>" 
                        id="cardCustomer"
                        onclick="selectRole('customer')"
                        role="button"
                        tabindex="0"
                    >
                        <div class="role-card-header">
                            <span class="role-title">Customer</span>
                            <span class="role-radio-dot"></span>
                        </div>
                        <span class="role-desc">Looking to hire photographers, videographers & editors.</span>
                    </div>

                    <div 
                        class="role-card <?php echo $role_val === 'provider' ? 'active' : ''; ?>" 
                        id="cardProvider"
                        onclick="selectRole('provider')"
                        role="button"
                        tabindex="0"
                    >
                        <div class="role-card-header">
                            <span class="role-title">Provider</span>
                            <span class="role-radio-dot"></span>
                        </div>
                        <span class="role-desc">Creative professional offering services & packages.</span>
                    </div>
                </div>

                <!-- FULL NAME -->
                <div class="form-group">
                    <label for="name">Full Name</label>
                    <input 
                        type="text" 
                        id="name" 
                        name="name" 
                        placeholder="e.g. Alex Morgan" 
                        value="<?php echo htmlspecialchars($name_val); ?>"
                        required
                        autocomplete="name"
                    >
                </div>

                <!-- EMAIL -->
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input 
                        type="email" 
                        id="email" 
                        name="email" 
                        placeholder="you@example.com" 
                        value="<?php echo htmlspecialchars($email_val); ?>"
                        required
                        autocomplete="email"
                    >
                </div>

                <!-- PASSWORD -->
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrapper">
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            placeholder="At least 6 characters" 
                            required
                            autocomplete="new-password"
                        >
                        <button type="button" class="toggle-password" onclick="togglePass('password', this)" aria-label="Toggle password visibility">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- CONFIRM PASSWORD -->
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <div class="input-wrapper">
                        <input 
                            type="password" 
                            id="confirm_password" 
                            name="confirm_password" 
                            placeholder="Re-enter your password" 
                            required
                            autocomplete="new-password"
                        >
                        <button type="button" class="toggle-password" onclick="togglePass('confirm_password', this)" aria-label="Toggle confirm password visibility">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="auth-btn">Create Account</button>
            </form>

            <div class="auth-footer">
                Already have an account? <a href="login.php">Log in here</a>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<!-- Lenis Smooth Scroll -->
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    // Initialize Lenis Smooth Scroll
    let lenis;
    try {
        lenis = new Lenis({
            duration: 1.2,
            easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
            direction: 'vertical',
            smooth: true,
            wheelMultiplier: 1
        });
        function raf(time) {
            lenis.raf(time);
            requestAnimationFrame(raf);
        }
        requestAnimationFrame(raf);
    } catch(e) {
        console.warn('Lenis scroll failed to initialize:', e);
    }

    // Role Selection
    function selectRole(role) {
        document.getElementById('roleInput').value = role;
        const cardCustomer = document.getElementById('cardCustomer');
        const cardProvider = document.getElementById('cardProvider');

        if (role === 'customer') {
            cardCustomer.classList.add('active');
            cardProvider.classList.remove('active');
        } else {
            cardProvider.classList.add('active');
            cardCustomer.classList.remove('active');
        }
    }

    // Mobile Navigation Drawer Toggle
    const mobileToggle = document.getElementById('mobileToggle');
    const mobileDrawer = document.getElementById('mobileDrawer');
    if (mobileToggle && mobileDrawer) {
        mobileToggle.addEventListener('click', () => {
            mobileDrawer.classList.toggle('active');
        });
        document.addEventListener('click', (e) => {
            if (!mobileToggle.contains(e.target) && !mobileDrawer.contains(e.target)) {
                mobileDrawer.classList.remove('active');
            }
        });
    }

    // Password Visibility Toggle
    function togglePass(inputId, btn) {
        const input = document.getElementById(inputId);
        if (input.type === 'password') {
            input.type = 'text';
            btn.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                <line x1="1" y1="1" x2="23" y2="23"></line>
            </svg>`;
        } else {
            input.type = 'password';
            btn.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            </svg>`;
        }
    }
</script>

</body>
</html>