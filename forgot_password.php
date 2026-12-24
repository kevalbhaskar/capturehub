<?php
ob_start();
session_start();
require_once "config/database.php";
require_once "config/mail.php";

$message = "";
$message_type = "info";
$email_val = "";

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'customer') {
        header("Location: customer/dashboard.php");
        exit;
    } elseif ($_SESSION['role'] === 'provider') {
        header("Location: provider/dashboard.php");
        exit;
    } elseif ($_SESSION['role'] === 'admin') {
        header("Location: admin/dashboard.php");
        exit;
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST['email'] ?? "");
    $email_val = $email;

    if (empty($email)) {
        $message = "Please enter your registered email address.";
        $message_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address format.";
        $message_type = "error";
    } else {
        // Look up user in users table
        $stmt = mysqli_prepare($conn, "SELECT id, name, email, role FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($user) {
            // Generate 64-character secure token
            $token = bin2hex(random_bytes(32));

            // Invalidate any prior active tokens for this email
            $del = mysqli_prepare($conn, "DELETE FROM password_resets WHERE email = ?");
            mysqli_stmt_bind_param($del, "s", $email);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);

            // Insert new token valid for 1 hour
            $ins = mysqli_prepare($conn, "INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))");
            mysqli_stmt_bind_param($ins, "ss", $email, $token);
            mysqli_stmt_execute($ins);
            mysqli_stmt_close($ins);

            // Construct Reset URL
            $base_url = get_app_base_url();
            $reset_link = $base_url . "/reset_password.php?token=" . urlencode($token);

            $subject = "Reset Your CaptureHub Password";
            $heading = "Password Reset Request";
            
            $body_html = '
            <p class="paragraph">Hello <strong>' . htmlspecialchars($user['name']) . '</strong>,</p>
            <p class="paragraph">
                We received a request to reset the password for your CaptureHub account associated with <code>' . htmlspecialchars($email) . '</code>.
            </p>
            <p class="paragraph">
                To choose a new password and regain access to your account, please click the button below. This link is secure and will expire in <strong>60 minutes</strong>.
            </p>
            <div style="background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 6px; padding: 12px 16px; margin: 20px 0; font-size: 12px; color: #64748b; word-break: break-all;">
                <strong>Direct link:</strong><br>
                <a href="' . htmlspecialchars($reset_link) . '" style="color: #2563eb; text-decoration: underline;">' . htmlspecialchars($reset_link) . '</a>
            </div>
            <p class="paragraph" style="font-size: 12px; color: #71717a; margin-top: 24px;">
                If you did not request this password reset, no further action is required. Your account remains completely secure and your current password will not change.
            </p>';

            try {
                @send_app_mail($user['email'], $user['name'], $subject, get_app_email_template("Reset Password | CaptureHub", $heading, $body_html, "Reset Password", $reset_link));
            } catch (\Throwable $t) {}
        }

        // Generic safe message (security best-practice: avoid user enumeration while being helpful)
        $message = "If an account exists with <strong>" . htmlspecialchars($email) . "</strong>, a password reset link has been dispatched to your email address. Please check your inbox (and spam folder).";
        $message_type = "success";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | CaptureHub</title>
    <meta name="description" content="Reset your CaptureHub account password securely via email.">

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

        .icon-xs { font-size: 14px !important; }
        .icon-sm { font-size: 18px !important; }
        .icon-md { font-size: 22px !important; }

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

        /* NAVBAR */
        .navbar {
            background: #ffffff;
            border-bottom: 1px solid #eeeeee;
            height: 82px;
            display: flex;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .logo {
            display: flex;
            align-items: center;
        }

        .logo-img {
            height: 40px;
            width: auto;
            object-fit: contain;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 28px;
        }

        .nav-links a {
            font-size: 14px;
            font-weight: 600;
            color: #555555;
            transition: color 0.2s;
        }

        .nav-links a:hover {
            color: #111111;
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

        /* BREADCRUMB BAR */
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

        /* AUTH SECTION */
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
            max-width: 480px;
            margin: 0 auto;
            padding: 40px 38px;
            border: 1px solid #eeeeee;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
            transition: box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .auth-card-top {
            margin-bottom: 26px;
        }

        .auth-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f4f4f5;
            color: #18181b;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 12px;
            border: 1px solid #e4e4e7;
        }

        .auth-card h1 {
            font-size: 26px;
            font-weight: 800;
            letter-spacing: -0.6px;
            margin-bottom: 8px;
            color: #111111;
        }

        .auth-subtitle {
            font-size: 14px;
            color: #666666;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
            color: #374151;
        }

        .form-group input {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            color: #111111;
            background: #ffffff;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .form-group input:focus {
            border-color: #111111;
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.06);
        }

        .auth-btn {
            width: 100%;
            height: 48px;
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-top: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
        }

        .auth-btn:hover {
            background: #333333;
            border-color: #333333;
        }

        /* ALERT BOXES */
        .msg-box {
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 22px;
            font-size: 13px;
            line-height: 1.5;
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }

        .msg-box.error {
            color: #991b1b;
            background: #fee2e2;
            border: 1px solid #fecaca;
        }

        .msg-box.success {
            color: #065f46;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
        }

        .auth-footer {
            text-align: center;
            margin-top: 24px;
            font-size: 13px;
            color: #64748b;
        }

        .auth-footer a {
            color: #111111;
            font-weight: 700;
            text-decoration: underline;
        }

        .auth-footer a:hover {
            color: #333333;
        }

        /* DARK THEME SPECIFIC OVERRIDES */
        html.dark-theme body {
            background-color: #0b0f19 !important;
            color: #f8fafc !important;
        }

        html.dark-theme .navbar {
            background-color: #131b2e !important;
            border-bottom-color: #1e293b !important;
        }

        html.dark-theme .nav-links a {
            color: #94a3b8 !important;
        }

        html.dark-theme .nav-links a:hover {
            color: #f8fafc !important;
        }

        html.dark-theme .login-btn,
        html.dark-theme .signup-btn {
            background: #131b2e !important;
            color: #f8fafc !important;
            border-color: #38bdf8 !important;
        }

        html.dark-theme .login-btn:hover,
        html.dark-theme .signup-btn:hover {
            background: #38bdf8 !important;
            color: #0b0f19 !important;
            border-color: #38bdf8 !important;
        }

        html.dark-theme .mobile-drawer {
            background: #131b2e !important;
            border-bottom-color: #1e293b !important;
        }

        html.dark-theme .mobile-drawer a.drawer-link {
            color: #f8fafc !important;
            border-bottom-color: #1e293b !important;
        }

        html.dark-theme .breadcrumb-bar {
            color: #64748b !important;
        }

        html.dark-theme .breadcrumb-inner a {
            color: #94a3b8 !important;
        }

        html.dark-theme .breadcrumb-inner a:hover,
        html.dark-theme .breadcrumb-current {
            color: #f8fafc !important;
        }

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

        html.dark-theme .auth-btn {
            background: #38bdf8 !important;
            color: #0b0f19 !important;
            border-color: #38bdf8 !important;
        }

        html.dark-theme .auth-btn:hover {
            background: #0284c7 !important;
            border-color: #0284c7 !important;
            color: #ffffff !important;
        }

        html.dark-theme .auth-footer {
            color: #94a3b8 !important;
        }

        html.dark-theme .auth-footer a {
            color: #38bdf8 !important;
        }

        /* FOOTER */
        footer {
            background: #ffffff;
            border-top: 1px solid #eeeeee;
            padding: 24px 0;
            text-align: center;
            font-size: 12px;
            color: #888888;
        }

        html.dark-theme footer {
            background: #131b2e !important;
            border-top-color: #1e293b !important;
            color: #64748b !important;
        }

        @media (max-width: 768px) {
            .nav-links, .nav-actions { display: none; }
            .mobile-toggle { display: flex; }
            .auth-card { padding: 32px 24px; border-radius: 10px; }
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

        <!-- NAV ACTIONS -->
        <div class="nav-actions">
            <a href="login.php" class="login-btn">Log In</a>
            <a href="register.php" class="signup-btn">Sign Up</a>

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
            <a href="register.php" class="signup-btn" style="text-align:center;">Sign Up</a>
        </div>
    </div>
</header>

<!-- BREADCRUMB -->
<div class="breadcrumb-bar">
    <div class="container">
        <div class="breadcrumb-inner">
            <a href="index.php">Home</a>
            <span>/</span>
            <span class="breadcrumb-current">Forgot Password</span>
        </div>
    </div>
</div>

<!-- FORGOT PASSWORD CARD -->
<main class="auth-wrapper">
    <div class="container">
        <div class="auth-card">
            <div class="auth-card-top">
                <div class="auth-badge">
                    <span class="material-symbols-outlined icon-xs">mail_lock</span> Password Recovery
                </div>
                <h1>Forgot Password</h1>
                <p class="auth-subtitle">
                    Enter your registered email address and we will dispatch a secure link to reset your account password.
                </p>
            </div>

            <?php if (!empty($message)): ?>
                <div class="msg-box <?php echo $message_type; ?>">
                    <span class="material-symbols-outlined icon-sm"><?php echo ($message_type === 'error') ? 'warning' : 'check_circle'; ?></span>
                    <div><?php echo $message; ?></div>
                </div>
            <?php endif; ?>

            <form action="forgot_password.php" method="POST" novalidate>
                <div class="form-group">
                    <label for="email">Registered Email Address</label>
                    <input 
                        type="email" 
                        id="email" 
                        name="email" 
                        placeholder="you@example.com" 
                        value="<?php echo htmlspecialchars($email_val); ?>"
                        required
                        autofocus
                        autocomplete="email"
                    >
                </div>

                <button type="submit" class="auth-btn">
                    <span>Send Reset Link</span>
                    <span class="material-symbols-outlined icon-xs">send</span>
                </button>
            </form>

            <div class="auth-footer">
                Remember your password? <a href="login.php">Back to Log In</a> &bull; Need an account? <a href="register.php">Sign Up</a>
            </div>
        </div>
    </div>
</main>

<footer>
    <div class="container">
        &copy; <?php echo date("Y"); ?> CaptureHub. All rights reserved. &bull; Creative Services Marketplace
    </div>
</footer>

<!-- Lenis Smooth Scroll Script -->
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    if (typeof Lenis !== 'undefined') {
        const lenis = new Lenis({
            duration: 1.2,
            easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
            smoothWheel: true,
            touchMultiplier: 2
        });
        function raf(time) {
            lenis.raf(time);
            requestAnimationFrame(raf);
        }
        requestAnimationFrame(raf);
    }

    const mobileToggle = document.getElementById('mobileToggle');
    const mobileDrawer = document.getElementById('mobileDrawer');
    if (mobileToggle && mobileDrawer) {
        mobileToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            mobileDrawer.classList.toggle('active');
        });
        document.addEventListener('click', function(e) {
            if (!mobileDrawer.contains(e.target) && !mobileToggle.contains(e.target)) {
                mobileDrawer.classList.remove('active');
            }
        });
    }
</script>

</body>
</html>
