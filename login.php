<?php
session_start();
require_once "config/database.php";

$error = "";
$email_val = "";

// If user is already logged in, send them to their dashboard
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

// When the user clicks the "Log In" button
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST['email'] ?? "");
    $password = $_POST['password'] ?? "";
    $email_val = $email;

    if (empty($email) || empty($password)) {
        $error = "Please enter both email and password.";
    } else {
        // 1. Find the user by email
        $stmt = mysqli_prepare($conn, "SELECT id, name, password, plain_password, role, status FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if ($result && mysqli_num_rows($result) === 1) {
            $user = mysqli_fetch_assoc($result);
            $hashed_password = $user['password'];
            $plain_password = $user['plain_password'] ?? '';

            // Check if account is deactivated
            if (isset($user['status']) && $user['status'] === 'inactive') {
                $error = "This account has been deactivated by the administrator. Please contact support.";
            } else {
                // 2. Verify password (dual check: bcrypt hash or stored plain password)
                $password_matched = password_verify($password, $hashed_password) || (!empty($plain_password) && $password === $plain_password);

                if ($password_matched) {
                    // Rehash password in background if needed
                    if (!password_verify($password, $hashed_password)) {
                        $new_hash = password_hash($password, PASSWORD_BCRYPT);
                        @mysqli_query($conn, "UPDATE users SET password = '" . mysqli_real_escape_string($conn, $new_hash) . "' WHERE id = " . (int)$user['id']);
                    }

                    // Password is correct! Log them in.
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['name'] = $user['name'];
                    $_SESSION['role'] = $user['role'];

                    // 3. Redirect based on role
                    if ($user['role'] === 'customer') {
                        header("Location: customer/dashboard.php");
                        exit;
                    } elseif ($user['role'] === 'provider') {
                        header("Location: provider/dashboard.php");
                        exit;
                    } elseif ($user['role'] === 'admin') {
                        header("Location: admin/dashboard.php");
                        exit;
                    }
                } else {
                    $error = "Incorrect password entered for this email address.";
                }
            }
        } else {
            $error = "No account found with this email address.";
        }
        mysqli_stmt_close($stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log In | CaptureHub</title>
    <meta name="description" content="Log in to your CaptureHub account to manage bookings, creative services, and direct inquiries.">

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
            max-width: 460px;
            margin: 0 auto;
            padding: 40px 38px;
            border: 1px solid #eeeeee;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
            transition: box-shadow 0.2s ease, border-color 0.2s ease;
        }

        .auth-card-top {
            text-align: center;
            margin-bottom: 26px;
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

        <!-- NAV ACTIONS: SIGN UP BUTTON STYLED LIKE INDEX.PHP LOGIN BUTTON -->
        <div class="nav-actions">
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
            <span class="breadcrumb-current">Log In</span>
        </div>
    </div>
</div>

<!-- LOGIN CARD -->
<main class="auth-wrapper">
    <div class="container">
        <div class="auth-card">
            <div class="auth-card-top">
                <div class="auth-badge">
                    <span class="material-symbols-outlined icon-xs" style="margin-right: 4px;">lock</span> Secure Access
                </div>
                <h1>Welcome Back</h1>
                <p class="auth-subtitle">Log in to your CaptureHub account to continue.</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="error-box">
                    <span class="material-symbols-outlined icon-sm">warning</span>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST" novalidate>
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
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label for="password" style="margin-bottom: 0;">Password</label>
                        <a href="forgot_password.php" style="font-size: 12px; color: #64748b; font-weight: 600; text-decoration: none;" onmouseover="this.style.color='#111111'; this.style.textDecoration='underline';" onmouseout="this.style.color='#64748b'; this.style.textDecoration='none';">Forgot Password?</a>
                    </div>
                    <div class="input-wrapper">
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            placeholder="Enter your password" 
                            required
                            autocomplete="current-password"
                        >
                        <button type="button" class="toggle-password" onclick="togglePass('password', this)" aria-label="Toggle password visibility">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="auth-btn">Log In</button>
            </form>

            <div class="auth-footer">
                Don't have an account? <a href="register.php">Sign up here</a>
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