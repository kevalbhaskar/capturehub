<?php
$active_nav = $active_nav ?? '';
$root_prefix = $root_prefix ?? '../';
?>
<!-- CUSTOMER HEADER NAVBAR -->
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
.navbar {
    width: 100%;
    height: 82px;
    background: #ffffff;
    border-bottom: 1px solid #eeeeee;
    position: sticky;
    top: 0;
    z-index: 1000;
    display: flex;
    align-items: center;
}
.container {
    width: 100% !important;
    max-width: 1200px !important;
    margin: 0 auto !important;
    padding: 0 24px !important;
    box-sizing: border-box !important;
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
.logo {
    display: inline-flex;
    align-items: center;
    text-decoration: none;
}
.logo-img {
    height: 38px !important;
    width: auto !important;
    display: block !important;
    object-fit: contain !important;
}
.customer-badge {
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
    text-decoration: none;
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
    text-decoration: none;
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
    text-decoration: none;
}
.logout-btn:hover {
    background: #333333;
}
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
    font-size: 20px;
    line-height: 1;
    user-select: none;
    -webkit-tap-highlight-color: transparent;
}
.mobile-drawer {
    display: none;
    position: fixed;
    top: 82px;
    left: 0;
    right: 0;
    width: 100%;
    box-sizing: border-box !important;
    background: #ffffff;
    border-bottom: 1px solid #eeeeee;
    padding: 16px 20px 24px;
    box-shadow: 0 16px 36px rgba(0,0,0,0.12);
    z-index: 99999;
    flex-direction: column;
    gap: 6px;
    max-height: calc(100vh - 82px);
    overflow-y: auto;
}
.mobile-drawer.active {
    display: flex !important;
}
.mobile-drawer a.drawer-link {
    font-size: 15px;
    font-weight: 600;
    color: #222222;
    padding: 12px 14px;
    border-radius: 8px;
    border-bottom: 1px solid #f4f4f4;
    text-decoration: none;
    display: flex;
    align-items: center;
    justify-content: space-between;
    transition: background 0.15s ease, color 0.15s ease;
}
.mobile-drawer a.drawer-link:hover {
    background: #f8fafc;
    color: #0284c7;
}
.mobile-drawer a.drawer-link.active {
    background: #eff6ff;
    color: #0284c7;
    font-weight: 700;
}
@media (max-width: 890px) {
    .nav-links, .view-site-btn {
        display: none !important;
    }
    .mobile-toggle {
        display: flex !important;
    }
}
@media (max-width: 600px) {
    .logout-btn {
        display: none !important;
    }
    .navbar .container {
        padding: 0 16px !important;
    }
}
</style>

<header class="navbar">
    <div class="container navbar-inner">
        <div class="logo-wrap">
            <a href="dashboard.php" class="logo" aria-label="CaptureHub Customer">
                <img src="<?php echo htmlspecialchars($root_prefix); ?>logo.jpg" alt="CaptureHub" class="logo-img">
            </a>
            <span class="customer-badge">Customer</span>
        </div>

        <nav class="nav-links">
            <a href="dashboard.php" class="<?php echo $active_nav === 'dashboard' ? 'active' : ''; ?>">Dashboard</a>
            <a href="categories.php" class="<?php echo $active_nav === 'categories' ? 'active' : ''; ?>">Categories</a>
            <a href="browse_services.php" class="<?php echo $active_nav === 'browse_services' ? 'active' : ''; ?>">Find Services</a>
            <a href="professionals.php" class="<?php echo $active_nav === 'professionals' ? 'active' : ''; ?>">Professionals</a>
            <a href="my_bookings.php" class="<?php echo $active_nav === 'my_bookings' ? 'active' : ''; ?>">My Bookings</a>
        </nav>

        <div class="nav-actions">
            <a href="<?php echo htmlspecialchars($root_prefix); ?>index.php" class="view-site-btn">Home</a>
            <a href="<?php echo htmlspecialchars($root_prefix); ?>logout.php" class="logout-btn">Logout</a>

            <button class="mobile-toggle" id="mobileToggle" aria-label="Toggle Menu"><span class="material-symbols-outlined">menu</span></button>
        </div>
    </div>
</header>

<div class="mobile-drawer" id="mobileDrawer">
    <a href="dashboard.php" class="drawer-link <?php echo $active_nav === 'dashboard' ? 'active' : ''; ?>">Dashboard <span>→</span></a>
    <a href="categories.php" class="drawer-link <?php echo $active_nav === 'categories' ? 'active' : ''; ?>">Categories <span>→</span></a>
    <a href="browse_services.php" class="drawer-link <?php echo $active_nav === 'browse_services' ? 'active' : ''; ?>">Find Services <span>→</span></a>
    <a href="professionals.php" class="drawer-link <?php echo $active_nav === 'professionals' ? 'active' : ''; ?>">Professionals <span>→</span></a>
    <a href="my_bookings.php" class="drawer-link <?php echo $active_nav === 'my_bookings' ? 'active' : ''; ?>">My Bookings <span>→</span></a>
    <a href="<?php echo htmlspecialchars($root_prefix); ?>index.php" class="drawer-link">Home <span>→</span></a>
    <a href="<?php echo htmlspecialchars($root_prefix); ?>logout.php" class="drawer-link" style="color: #dc2626; font-weight:700;">Logout <span class="material-symbols-outlined icon-sm">logout</span></a>
</div>

<script>
(function() {
    function initNavToggle() {
        const toggle = document.getElementById('mobileToggle');
        const drawer = document.getElementById('mobileDrawer');
        if (!toggle || !drawer) return;
        if (toggle.dataset.navBound === 'true') return;
        toggle.dataset.navBound = 'true';

        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            drawer.classList.toggle('active');
        });

        drawer.querySelectorAll('a').forEach(function(link) {
            link.addEventListener('click', function() {
                drawer.classList.remove('active');
            });
        });

        document.addEventListener('click', function(e) {
            if (drawer.classList.contains('active') && !drawer.contains(e.target) && !toggle.contains(e.target)) {
                drawer.classList.remove('active');
            }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initNavToggle);
    } else {
        initNavToggle();
    }
})();
</script>