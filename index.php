<?php
session_start();

require_once "config/database.php";

/* =========================================================
   LOGIN STATE
========================================================= */
$isLoggedIn = isset($_SESSION['user_id']);
$role = $_SESSION['role'] ?? '';
$userName = $_SESSION['name'] ?? '';

/* =========================================================
   FETCH 3 ACTIVE CATEGORIES
   Prioritize categories with admin-uploaded images
========================================================= */
$categories_result = mysqli_query(
    $conn,
    "SELECT id, name, description, image
     FROM categories
     WHERE status = 'active'
     ORDER BY (CASE WHEN image IS NOT NULL AND image != '' THEN 0 ELSE 1 END), id DESC
     LIMIT 3"
);

/* =========================================================
   FETCH TOP 3 MOST RATED ACTIVE CREATIVES (MEET OUR CREATIVES)
========================================================= */
$providers_result = mysqli_query(
    $conn,
    "SELECT 
        u.id AS user_id,
        u.name,
        p.id AS profile_id,
        p.profession,
        p.profile_image,
        p.location,
        p.bio,
        p.experience,
        COALESCE(AVG(r.rating), 0) AS avg_rating,
        COUNT(r.id) AS review_count
     FROM users u
     INNER JOIN provider_profiles p ON u.id = p.user_id
     LEFT JOIN reviews r ON r.provider_id = p.id
     WHERE u.role = 'provider' AND u.status = 'active'
     GROUP BY u.id, u.name, p.id, p.profession, p.profile_image, p.location, p.bio, p.experience
     ORDER BY avg_rating DESC, review_count DESC, (CASE WHEN p.profile_image IS NOT NULL AND p.profile_image != '' THEN 0 ELSE 1 END), p.id DESC
     LIMIT 3"
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>CaptureHub | Find Creative Professionals</title>

    <meta
        name="description"
        content="CaptureHub connects customers with photographers, videographers and photo/video editors."
    >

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

        /* =========================================================
           RESET
        ========================================================= */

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
            background: #ffffff;
            color: #111111;
            line-height: 1.5;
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

        button,
        input {
            font-family: inherit;
        }

        .container {
            width: 100%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 30px;
        }


        /* =========================================================
           NAVBAR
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


        /* =========================================================
           LENS LOGO
        ========================================================= */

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


        /* =========================================================
           NAVIGATION
        ========================================================= */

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

        .nav-links a:hover {
            color: #000000;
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
           HERO
        ========================================================= */

        .hero {
            padding: 75px 0 80px;
        }

        .hero-grid {
            display: grid;
            grid-template-columns: 1.05fr 0.95fr;
            gap: 60px;
            align-items: center;
        }

        .hero-label {
            display: inline-block;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
            color: #777777;
            margin-bottom: 18px;
            text-transform: uppercase;
        }

        .hero h1 {
            max-width: 720px;
            font-size: clamp(38px, 5vw, 66px);
            line-height: 1.02;
            letter-spacing: -2.5px;
            margin-bottom: 25px;
            font-weight: 800;
        }

        .hero h1 span {
            display: block;
            color: #777777;
        }

        .hero-description {
            max-width: 590px;
            color: #666666;
            font-size: 16px;
            line-height: 1.8;
            margin-bottom: 28px;
        }


        /* =========================================================
           HERO BUTTONS
        ========================================================= */

        .hero-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            margin-top: 10px;
        }

        .hero-btn {
            display: inline-flex;
            align-items: center;
            padding: 12px 20px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            transition: 0.2s ease;
        }

        .hero-primary {
            background: #111111;
            color: #ffffff;
            border: 1px solid #111111;
        }

        .hero-primary:hover {
            background: #333333;
        }

        .hero-secondary {
            border: 1px solid #dddddd;
            background: #ffffff;
            color: #111111;
        }

        .hero-secondary:hover {
            border-color: #111111;
        }


        /* =========================================================
           HERO IMAGE
        ========================================================= */

        .hero-image {
            width: 100%;
            max-width: 480px;
            aspect-ratio: 1 / 1;
            margin: 0 auto;
            overflow: hidden;
            background: #eeeeee;
            border-radius: 10px;
            border: 1px solid #eeeeee;
        }

        .hero-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .hero-placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f7f7f7;
            color: #888888;
            font-weight: 700;
            font-size: 15px;
        }




        /* =========================================================
           SECTION COMMON
        ========================================================= */

        .section {
            padding: 85px 0;
        }

        .section-heading.center {
            text-align: center;
            max-width: 600px;
            margin: 0 auto 50px;
        }

        .section-heading small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: #888888;
            display: block;
            margin-bottom: 8px;
        }

        .section-heading h2 {
            font-size: clamp(28px, 3.5vw, 40px);
            letter-spacing: -1.5px;
            margin-bottom: 10px;
            font-weight: 800;
        }

        .section-heading p {
            color: #777777;
            font-size: 15px;
            line-height: 1.6;
        }


        /* =========================================================
           CATEGORIES SECTION (3 on homepage + View All)
        ========================================================= */

        .categories {
            background: #fafafa;
            border-top: 1px solid #eeeeee;
            border-bottom: 1px solid #eeeeee;
        }

        .category-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 30px;
        }

        .category-card {
            background: #ffffff;
            border: 1px solid #eeeeee;
            border-radius: 8px;
            overflow: hidden;
            transition: 0.2s ease;
            display: flex;
            flex-direction: column;
        }

        .category-card:hover {
            transform: translateY(-4px);
            border-color: #222222;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.05);
        }

        .category-image {
            width: 100%;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            background: #f4f4f4;
            border-bottom: 1px solid #eeeeee;
        }

        .category-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: 0.3s ease;
        }

        .category-card:hover .category-image img {
            transform: scale(1.04);
        }

        /* Clean placeholder when admin hasn't uploaded photo yet */
        .category-placeholder {
            width: 100%;
            aspect-ratio: 1 / 1;
            background: #f7f7f7;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            color: #888888;
        }

        .category-placeholder svg {
            width: 36px;
            height: 36px;
            stroke: #aaaaaa;
        }

        .category-placeholder span {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: capitalize;
            color: #666666;
        }

        .category-content {
            padding: 24px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }

        .category-content h3 {
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 8px;
            text-transform: capitalize;
        }

        .category-content p {
            color: #666666;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 20px;
            flex: 1;
        }

        .category-link {
            font-size: 13px;
            font-weight: 800;
            color: #111111;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: 0.2s ease;
        }

        .category-link:hover {
            gap: 8px;
        }

        .view-all {
            text-align: center;
            margin-top: 45px;
        }

        .outline-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 12px 26px;
            border: 1px solid #222222;
            border-radius: 6px;
            background: #ffffff;
            color: #111111;
            font-size: 13px;
            font-weight: 700;
            transition: 0.2s ease;
        }

        .outline-btn:hover {
            background: #111111;
            color: #ffffff;
        }


        /* =========================================================
           PROFESSIONALS SECTION (Same layout as Category Card)
        ========================================================= */

        .professional-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 30px;
            align-items: stretch;
        }

        .professional-card {
            background: #ffffff;
            border: 1px solid #eeeeee;
            border-radius: 8px;
            overflow: hidden;
            transition: 0.2s ease;
            display: flex;
            flex-direction: column;
            height: 100%;
            position: relative;
        }

        .professional-card:hover {
            transform: translateY(-4px);
            border-color: #222222;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.05);
        }

        .professional-image-link {
            display: block;
            position: relative;
            text-decoration: none;
            overflow: hidden;
        }

        .professional-image {
            width: 100%;
            aspect-ratio: 1 / 1;
            overflow: hidden;
            background: #f4f4f4;
            border-bottom: 1px solid #eeeeee;
            position: relative;
        }

        .professional-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: 0.3s ease;
            display: block;
        }

        .professional-card:hover .professional-image img {
            transform: scale(1.04);
        }

        .professional-badge {
            position: absolute;
            top: 14px;
            right: 14px;
            background: rgba(17, 17, 17, 0.85);
            backdrop-filter: blur(6px);
            color: #ffffff;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 4px;
            z-index: 2;
        }

        .professional-placeholder {
            width: 100%;
            aspect-ratio: 1 / 1;
            background: #f7f7f7;
            border-bottom: 1px solid #eeeeee;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 12px;
            color: #888888;
            position: relative;
        }

        .professional-initials {
            width: 76px;
            height: 76px;
            border-radius: 50%;
            background: #111111;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            font-weight: 800;
            user-select: none;
        }

        .professional-content {
            padding: 24px;
            display: flex;
            flex-direction: column;
            flex: 1;
            box-sizing: border-box;
        }

        .professional-content h3 {
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 6px;
            text-transform: capitalize;
            color: #111111;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .professional-profession {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #888888;
            margin-bottom: 8px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .professional-location {
            font-size: 13px;
            color: #666666;
            margin-bottom: 20px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .professional-action {
            margin-top: auto;
            padding-top: 4px;
        }

        .professional-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            padding: 11px 16px;
            border: 1px solid #111111;
            border-radius: 6px;
            background: #111111;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .professional-btn:hover {
            background: #ffffff;
            color: #111111;
            border-color: #111111;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
        }


        /* =========================================================
           HOW IT WORKS (01, 02, 03, 04)
        ========================================================= */

        .how {
            background: #ffffff;
        }

        .steps {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            border: 1px solid #eeeeee;
            border-radius: 8px;
            overflow: hidden;
        }

        .step {
            padding: 36px 28px;
            border-right: 1px solid #eeeeee;
        }

        .step:last-child {
            border-right: none;
        }

        .step-number {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
            color: #888888;
            margin-bottom: 12px;
        }

        .step h3 {
            font-size: 18px;
            letter-spacing: -0.5px;
            margin-bottom: 8px;
            font-weight: 800;
        }

        .step p {
            color: #666666;
            font-size: 14px;
            line-height: 1.6;
        }


        /* =========================================================
           CTA
        ========================================================= */

        .cta {
            padding: 70px 0;
            background: #ffffff;
        }

        .cta-box {
            background: #111111;
            color: #ffffff;
            border-radius: 10px;
            padding: 56px 40px;
            text-align: center;
        }

        .cta-box h2 {
            font-size: clamp(26px, 3.5vw, 40px);
            letter-spacing: -1.2px;
            margin-bottom: 12px;
            font-weight: 800;
        }

        .cta-box p {
            color: #aaaaaa;
            font-size: 16px;
            max-width: 560px;
            margin: 0 auto 30px;
            line-height: 1.7;
        }

        .dark-btn {
            display: inline-flex;
            align-items: center;
            background: #ffffff;
            color: #111111;
            padding: 12px 24px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            transition: 0.2s ease;
        }

        .dark-btn:hover {
            background: #dddddd;
        }


        /* =========================================================
           CONTACT
        ========================================================= */

        .contact {
            background: #f7f7f7;
            border-top: 1px solid #eeeeee;
        }

        .contact-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 60px;
            align-items: start;
        }

        .contact-text small {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 2px;
            color: #888888;
        }

        .contact-text h2 {
            font-size: 38px;
            letter-spacing: -1.2px;
            margin: 8px 0 12px;
            font-weight: 800;
        }

        .contact-text p {
            max-width: 540px;
            color: #777777;
            font-size: 14px;
            line-height: 1.8;
        }

        .contact-details {
            display: grid;
            gap: 1px;
            background: #dddddd;
            border: 1px solid #dddddd;
            border-radius: 8px;
            overflow: hidden;
        }

        .contact-item {
            background: #ffffff;
            padding: 22px 24px;
        }

        .contact-item small {
            display: block;
            color: #999999;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.5px;
            margin-bottom: 4px;
        }

        .contact-item strong {
            font-size: 14px;
            color: #111111;
        }


        /* =========================================================
           FOOTER
        ========================================================= */

        footer {
            background: #ffffff;
            border-top: 1px solid #eeeeee;
        }

        .footer-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr;
            gap: 45px;
            padding: 60px 0 45px;
        }

        .footer-brand p {
            max-width: 400px;
            color: #777777;
            font-size: 13px;
            line-height: 1.7;
            margin-top: 16px;
        }

        .footer-column {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .footer-column h4 {
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #111111;
            margin-bottom: 6px;
        }

        .footer-column a {
            color: #777777;
            font-size: 13px;
            transition: 0.2s ease;
        }

        .footer-column a:hover {
            color: #111111;
            padding-left: 2px;
        }

        .footer-bottom {
            border-top: 1px solid #eeeeee;
            padding: 22px 0;
            color: #999999;
            font-size: 12px;
            text-align: center;
        }


        /* =========================================================
           EMPTY STATE
        ========================================================= */

        .empty-state {
            grid-column: 1 / -1;
            padding: 45px 20px;
            text-align: center;
            background: #ffffff;
            border: 1px dashed #dddddd;
            border-radius: 8px;
            color: #888888;
            font-size: 14px;
        }


        /* =========================================================
           PERFECT MOBILE & TABLET RESPONSIVENESS
        ========================================================= */

        @media (max-width: 1000px) {

            .nav-links {
                display: none;
            }

            .mobile-toggle {
                display: inline-flex;
            }

            .hero-grid {
                grid-template-columns: 1fr;
                gap: 36px;
            }

            .hero-image {
                height: auto;
                aspect-ratio: 1 / 1;
                max-width: 420px;
                margin: 0 auto;
            }

            .category-grid,
            .professional-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 24px;
            }

            .steps {
                grid-template-columns: repeat(2, 1fr);
            }

            .step:nth-child(2) {
                border-right: none;
            }

            .step:nth-child(-n+2) {
                border-bottom: 1px solid #eeeeee;
            }

            .contact-grid {
                grid-template-columns: 1fr;
                gap: 35px;
            }

            .footer-grid {
                grid-template-columns: 2fr 1fr 1fr;
                gap: 35px;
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

        @media (max-width: 700px) {

            .container {
                padding: 0 20px;
            }

            .navbar {
                height: 74px;
            }

            .mobile-drawer {
                top: 74px;
            }

            .hero {
                padding: 45px 0 55px;
            }

            .hero h1 {
                letter-spacing: -1.5px;
                margin-bottom: 16px;
            }

            .hero-image {
                height: auto;
                aspect-ratio: 1 / 1;
                max-width: 320px;
                margin: 0 auto;
            }


            .section {
                padding: 60px 0;
            }

            .category-grid,
            .professional-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }

            .category-image,
            .category-placeholder,
            .professional-image,
            .professional-placeholder {
                height: auto;
                aspect-ratio: 1 / 1;
            }

            .steps {
                grid-template-columns: 1fr;
            }

            .step,
            .step:nth-child(2) {
                border-right: none;
                border-bottom: 1px solid #eeeeee;
                padding: 24px 20px;
            }

            .step:last-child {
                border-bottom: none;
            }

            .cta {
                padding-bottom: 60px;
            }

            .cta-box {
                padding: 40px 20px;
            }

            .footer-grid {
                grid-template-columns: 1fr 1fr;
                gap: 30px;
            }

            .footer-brand {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 480px) {

            .logo-img {
                height: 32px;
            }

            .nav-actions {
                gap: 6px;
            }

            .mobile-drawer-actions .login-btn,
            .mobile-drawer-actions .signup-btn {
                padding: 10px 14px;
                font-size: 13px;
            }

            .hero-buttons {
                flex-direction: column;
            }

            .hero-btn {
                width: 100%;
                justify-content: center;
            }

            .hero-image {
                height: auto;
                aspect-ratio: 1 / 1;
                max-width: 260px;
                margin: 0 auto;
            }

            .footer-grid {
                grid-template-columns: 1fr;
            }
        }

        .account-deleted-banner {
            background: #fef2f2;
            border-bottom: 1px solid #fecaca;
            color: #991b1b;
            padding: 14px 20px;
            font-size: 14px;
            font-weight: 600;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

    </style>
</head>

<body>


<!-- =========================================================
     NAVBAR
========================================================= -->

<header class="navbar">

    <div class="container navbar-inner">

        <!-- LENS LOGO -->
        <a href="index.php" class="logo" aria-label="CaptureHub Home">
            <img src="logo.jpg" alt="CaptureHub" class="logo-img">
        </a>


        <!-- NAV LINKS -->
        <nav class="nav-links">
            <a href="index.php">Home</a>
            <a href="#categories">Categories</a>
            <a href="#professionals">Professionals</a>
            <a href="#how-it-works">How It Works</a>
            <a href="#contact">Contact</a>
        </nav>


        <!-- ACTIONS -->
        <div class="nav-actions">

            <?php if ($isLoggedIn): ?>

                <?php if ($role === 'customer'): ?>
                    <a href="customer/dashboard.php" class="login-btn">Dashboard</a>
                <?php elseif ($role === 'provider'): ?>
                    <a href="provider/dashboard.php" class="login-btn">Dashboard</a>
                <?php elseif ($role === 'admin'): ?>
                    <a href="admin/dashboard.php" class="login-btn">Dashboard</a>
                <?php endif; ?>

                <a href="logout.php" class="signup-btn">Logout</a>

            <?php else: ?>

                <a href="login.php" class="login-btn">Login</a>
                <a href="register.php" class="signup-btn">Sign Up</a>

            <?php endif; ?>

            <!-- MOBILE TOGGLE -->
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
        <a href="#categories" class="drawer-link">Categories</a>
        <a href="#professionals" class="drawer-link">Professionals</a>
        <a href="#how-it-works" class="drawer-link">How It Works</a>
        <a href="#contact" class="drawer-link">Contact</a>

        <div class="mobile-drawer-actions">
            <?php if ($isLoggedIn): ?>
                <?php if ($role === 'customer'): ?>
                    <a href="customer/dashboard.php" class="login-btn" style="text-align:center;">Dashboard</a>
                <?php elseif ($role === 'provider'): ?>
                    <a href="provider/dashboard.php" class="login-btn" style="text-align:center;">Dashboard</a>
                <?php elseif ($role === 'admin'): ?>
                    <a href="admin/dashboard.php" class="login-btn" style="text-align:center;">Admin Panel</a>
                <?php endif; ?>
                <a href="logout.php" class="signup-btn" style="text-align:center;">Logout</a>
            <?php else: ?>
                <a href="login.php" class="login-btn" style="text-align:center;">Login</a>
                <a href="register.php" class="signup-btn" style="text-align:center;">Sign Up</a>
            <?php endif; ?>
        </div>
    </div>

</header>
 
<?php if (isset($_GET['account_deleted'])): ?>
    <div class="account-deleted-banner">
        <span class="material-symbols-outlined icon-sm">check_circle</span>
        <span>Your account and associated profile data have been permanently deleted. We are sorry to see you go!</span>
    </div>
<?php endif; ?>


<!-- =========================================================
     HERO
========================================================= -->

<section class="hero">

    <div class="container">

        <div class="hero-grid">


            <div class="hero-content">

                <span class="hero-label">
                    CREATIVE SERVICES MARKETPLACE
                </span>

                <h1>
                    Your Moment.
                    <span>Your Creative Professional.</span>
                </h1>

                <p class="hero-description">
                    CaptureHub helps you discover photographers,
                    videographers and photo/video editors for your
                    next event, project or creative idea.
                </p>


                <div class="hero-buttons">

                    <a
                        href="<?php echo $isLoggedIn ? 'customer/browse_services.php' : 'categories.php'; ?>"
                        class="hero-btn hero-primary"
                    >
                        Explore Services →
                    </a>

                    <a
                        href="<?php echo $isLoggedIn ? ($role === 'provider' ? 'provider/dashboard.php' : ($role === 'admin' ? 'admin/dashboard.php' : 'customer/dashboard.php')) : 'register.php'; ?>"
                        class="hero-btn hero-primary"
                    >
                        Get Started →
                    </a>

                </div>

            </div>


            <div class="hero-image">

                <?php if (file_exists("hero.jpg")): ?>

                    <img
                        src="hero.jpg"
                        alt="Creative photography and videography"
                    >

                <?php else: ?>

                    <div class="hero-placeholder">
                        CaptureHub Creative Services
                    </div>

                <?php endif; ?>

            </div>


        </div>

    </div>

</section>



<!-- =========================================================
     CATEGORIES
     SHOW ONLY 3 ON HOMEPAGE
     ONLY SHOWS ADMIN UPLOADED PHOTOS
========================================================= -->

<section class="section categories" id="categories">

    <div class="container">

        <div class="section-heading center">

            <small>
                CATEGORIES
            </small>

            <h2>
                Explore Creative Services
            </h2>

            <p>
                Choose a category and find the service that fits your project.
            </p>

        </div>


        <div class="category-grid">

            <?php if ($categories_result && mysqli_num_rows($categories_result) > 0): ?>

                <?php while ($category = mysqli_fetch_assoc($categories_result)): ?>

                    <?php
                    $catImg = trim($category['image'] ?? '');
                    $catImgPath = "uploads/categories/" . $catImg;
                    $hasAdminPhoto = (!empty($catImg) && file_exists(__DIR__ . "/uploads/categories/" . $catImg));
                    ?>

                    <div class="category-card">

                        <a href="customer/browse_services.php?category=<?php echo (int)$category['id']; ?>">

                            <?php if ($hasAdminPhoto): ?>
                                <!-- REAL ADMIN UPLOADED PHOTO -->
                                <div class="category-image">
                                    <img
                                        src="<?php echo htmlspecialchars($catImgPath); ?>"
                                        alt="<?php echo htmlspecialchars($category['name']); ?>"
                                        loading="lazy"
                                    >
                                </div>
                            <?php else: ?>
                                <!-- NO RANDOM PHOTO: CLEAN ICON PLACEHOLDER UNTIL ADMIN UPLOADS -->
                                <div class="category-placeholder">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                        <circle cx="8.5" cy="8.5" r="1.5"></circle>
                                        <polyline points="21 15 16 10 5 21"></polyline>
                                    </svg>
                                    <span><?php echo htmlspecialchars($category['name']); ?></span>
                                </div>
                            <?php endif; ?>

                        </a>


                        <div class="category-content">

                            <h3>
                                <?php echo htmlspecialchars($category['name']); ?>
                            </h3>

                            <p>
                                <?php
                                $description = trim($category['description'] ?? '');
                                echo htmlspecialchars(
                                    $description !== ''
                                        ? $description
                                        : 'Explore professional services in this category.'
                                );
                                ?>
                            </p>


                            <a
                                href="customer/browse_services.php?category=<?php echo (int)$category['id']; ?>"
                                class="category-link"
                            >
                                Explore Category →
                            </a>

                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty-state">
                    No categories are available right now.
                </div>

            <?php endif; ?>

        </div>


        <!-- VIEW ALL CATEGORIES -->

        <div class="view-all">

            <a
                href="categories.php"
                class="outline-btn"
            >
                View All Categories →
            </a>

        </div>

    </div>

</section>


<!-- =========================================================
     MEET CREATIVES
     SHOW ONLY 3 ON HOMEPAGE
     SAME CARD DESIGN AS CATEGORY CARD
========================================================= -->

<section class="section" id="professionals">

    <div class="container">

        <div class="section-heading center">

            <small>
                CREATIVES
            </small>

            <h2>
                Meet Our Creatives
            </h2>

            <p>
                Discover photographers, videographers and editors ready for your next project.
            </p>

        </div>


        <div class="professional-grid">

            <?php if ($providers_result && mysqli_num_rows($providers_result) > 0): ?>

                <?php while ($provider = mysqli_fetch_assoc($providers_result)): ?>

                    <?php
                    $proImg = trim($provider['profile_image'] ?? '');
                    $proImgPath = "uploads/profiles/" . $proImg;
                    $hasProviderPhoto = (!empty($proImg) && file_exists(__DIR__ . "/uploads/profiles/" . $proImg));
                    $profId = (int)$provider['profile_id'];
                    $profLink = "view_professional.php?id=" . $profId;
                    ?>

                    <div class="professional-card">

                        <a href="<?php echo htmlspecialchars($profLink); ?>" class="professional-image-link" aria-label="<?php echo htmlspecialchars($provider['name']); ?>">

                            <?php if ($hasProviderPhoto): ?>
                                <!-- REAL PROVIDER UPLOADED COVER PHOTO (1:1 SQUARE) -->
                                <div class="professional-image">
                                    <img
                                        src="<?php echo htmlspecialchars($proImgPath); ?>"
                                        alt="<?php echo htmlspecialchars($provider['name']); ?>"
                                        loading="lazy"
                                    >
                                    <span class="professional-badge">Creative</span>
                                </div>
                            <?php else: ?>
                                <!-- CLEAN INITIALS PLACEHOLDER (1:1 SQUARE) -->
                                <div class="professional-placeholder">
                                    <div class="professional-initials">
                                        <?php
                                        $initial = strtoupper(substr(trim($provider['name']), 0, 1));
                                        echo htmlspecialchars($initial ?: 'P');
                                        ?>
                                    </div>
                                    <span class="professional-badge">Creative</span>
                                </div>
                            <?php endif; ?>

                        </a>


                        <div class="professional-content">

                            <h3 title="<?php echo htmlspecialchars($provider['name']); ?>">
                                <?php echo htmlspecialchars($provider['name']); ?>
                            </h3>


                            <div class="professional-profession" title="<?php echo htmlspecialchars(!empty($provider['profession']) ? $provider['profession'] : 'Creative Professional'); ?>">
                                <?php
                                echo htmlspecialchars(
                                    !empty($provider['profession'])
                                        ? $provider['profession']
                                        : 'Creative Professional'
                                );
                                ?>
                            </div>

                            <!-- RATING BADGE -->
                            <div class="professional-rating" style="display:flex; align-items:center; gap:4px; font-size:12.5px; font-weight:700; color:#d97706; margin-bottom:6px;">
                                <?php if ((float)$provider['avg_rating'] > 0): ?>
                                    <span class="material-symbols-outlined star-icon" style="font-size:15px; color:#d97706;">star</span>
                                    <span><?php echo number_format((float)$provider['avg_rating'], 1); ?></span>
                                    <span style="color:#888888; font-weight:500; font-size:11px;">(<?php echo (int)$provider['review_count']; ?>)</span>
                                <?php else: ?>
                                    <span class="material-symbols-outlined star-icon" style="font-size:14px; color:#d97706;">star</span>
                                    <span style="color:#64748b; font-size:11.5px; font-weight:600;">Top Rated Creative</span>
                                <?php endif; ?>
                            </div>

                            <div class="professional-location" title="<?php echo htmlspecialchars(!empty($provider['location']) ? $provider['location'] : 'Available across India'); ?>">
                                <span class="material-symbols-outlined icon-xs" style="vertical-align: -2px; margin-right: 2px;">location_on</span><?php echo htmlspecialchars(!empty($provider['location']) ? $provider['location'] : 'Available across India'); ?>
                            </div>


                            <div class="professional-action">
                                <a
                                    href="<?php echo htmlspecialchars($profLink); ?>"
                                    class="professional-btn"
                                >
                                    View Professional →
                                </a>
                            </div>

                        </div>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty-state">
                    No creative professionals are available right now.
                </div>

            <?php endif; ?>

        </div>


        <!-- VIEW ALL PROFESSIONALS (PUBLIC LINK, NO LOGIN REQUIRED) -->

        <div class="view-all">

            <a
                href="professionals.php"
                class="outline-btn"
            >
                View All Professionals →
            </a>

        </div>

    </div>

</section>


<!-- =========================================================
     HOW IT WORKS
========================================================= -->

<section class="section how" id="how-it-works">

    <div class="container">

        <div class="section-heading center">

            <small>
                HOW IT WORKS
            </small>

            <h2>
                Simple From Start to Finish
            </h2>

            <p>
                Find the right creative professional without unnecessary steps.
            </p>

        </div>


        <div class="steps">

            <div class="step">

                <div class="step-number">
                    01
                </div>

                <h3>
                    Discover
                </h3>

                <p>
                    Browse categories and creative professionals.
                </p>

            </div>


            <div class="step">

                <div class="step-number">
                    02
                </div>

                <h3>
                    Explore
                </h3>

                <p>
                    View profiles, portfolios, services and pricing.
                </p>

            </div>


            <div class="step">

                <div class="step-number">
                    03
                </div>

                <h3>
                    Book
                </h3>

                <p>
                    Choose your service and submit your booking request.
                </p>

            </div>


            <div class="step">

                <div class="step-number">
                    04
                </div>

                <h3>
                    Connect
                </h3>

                <p>
                    Work directly with your selected professional.
                </p>

            </div>

        </div>

    </div>

</section>


<!-- =========================================================
     CTA
========================================================= -->

<section class="cta">

    <div class="container">

        <div class="cta-box">

            <h2>
                Ready to Capture Your Moment?
            </h2>

            <p>
                Explore CaptureHub and find the right professional for your project.
            </p>


            <?php if ($isLoggedIn): ?>

                <?php if ($role === 'customer'): ?>

                    <a
                        href="customer/browse_services.php"
                        class="dark-btn"
                    >
                        Browse Services →
                    </a>

                <?php elseif ($role === 'provider'): ?>

                    <a
                        href="provider/dashboard.php"
                        class="dark-btn"
                    >
                        Open Dashboard →
                    </a>

                <?php elseif ($role === 'admin'): ?>

                    <a
                        href="admin/dashboard.php"
                        class="dark-btn"
                    >
                        Open Admin Panel →
                    </a>

                <?php endif; ?>

            <?php else: ?>

                <a
                    href="register.php"
                    class="dark-btn"
                >
                    Get Started →
                </a>

            <?php endif; ?>

        </div>

    </div>

</section>


<!-- =========================================================
     CONTACT
========================================================= -->

<section class="section contact" id="contact">

    <div class="container contact-grid">


        <div class="contact-text">

            <small>
                CONTACT
            </small>

            <h2>
                Need Help?
            </h2>

            <p>
                Have a question about CaptureHub, booking a service
                or becoming a professional? Get in touch with us.
            </p>

        </div>


        <div class="contact-details">

            <div class="contact-item">

                <small>
                    EMAIL
                </small>

                <strong>
                    support@capturehub.com
                </strong>

            </div>


            <div class="contact-item">

                <small>
                    WHATSAPP
                </small>

                <strong>
                    Contact CaptureHub
                </strong>

            </div>


            <div class="contact-item">

                <small>
                    SUPPORT
                </small>

                <strong>
                    We're here to help.
                </strong>

            </div>

        </div>

    </div>

</section>


<!-- =========================================================
     FOOTER
========================================================= -->

<footer>

    <div class="container">

        <div class="footer-grid">


            <!-- BRAND -->

            <div class="footer-brand">

                <a
                    href="index.php"
                    class="logo"
                >
                    <img src="logo.jpg" alt="CaptureHub" class="logo-img">
                </a>


                <p>
                    CaptureHub connects customers with professional
                    photographers, videographers and photo/video editors.
                </p>

            </div>


            <!-- EXPLORE -->

            <div class="footer-column">

                <h4>
                    Explore
                </h4>

                <a href="index.php">
                    Home
                </a>

                <a href="categories.php">
                    Categories
                </a>

                <a href="customer/browse_services.php">
                    Professionals
                </a>

                <a href="#how-it-works">
                    How It Works
                </a>

            </div>


            <!-- ACCOUNT -->

            <div class="footer-column">

                <h4>
                    Account
                </h4>

                <?php if ($isLoggedIn): ?>

                    <?php if ($role === 'customer'): ?>

                        <a href="customer/dashboard.php">
                            Dashboard
                        </a>

                    <?php elseif ($role === 'provider'): ?>

                        <a href="provider/dashboard.php">
                            Dashboard
                        </a>

                    <?php elseif ($role === 'admin'): ?>

                        <a href="admin/dashboard.php">
                            Dashboard
                        </a>

                    <?php endif; ?>

                    <a href="logout.php">
                        Logout
                    </a>

                <?php else: ?>

                    <a href="login.php">
                        Login
                    </a>

                    <a href="register.php">
                        Sign Up
                    </a>

                <?php endif; ?>

            </div>


            <!-- SUPPORT -->

            <div class="footer-column">

                <h4>
                    Support
                </h4>

                <a href="#contact">
                    Contact
                </a>

                <a href="#how-it-works">
                    How It Works
                </a>

                <a href="customer/browse_services.php">
                    Browse Services
                </a>

            </div>


        </div>


        <div class="footer-bottom">

            © <?php echo date("Y"); ?>
            CaptureHub —
            Photography, Videography & Editing Service Marketplace

        </div>

    </div>

</footer>


<!-- =========================================================
     LENIS SMOOTH SCROLL & MOBILE DRAWER SCRIPT
========================================================= -->
<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // 1. Lenis Smooth Scroll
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

            // Anchor links smooth navigation
            document.querySelectorAll('a[href^="#"]').forEach(function(anchor) {
                anchor.addEventListener('click', function(e) {
                    const targetId = this.getAttribute('href');
                    if (targetId && targetId !== '#') {
                        const targetElem = document.querySelector(targetId);
                        if (targetElem) {
                            e.preventDefault();
                            lenis.scrollTo(targetElem, { offset: -70 });
                        }
                    }
                });
            });
        }

        // 2. Mobile Drawer Toggle
        const toggleBtn = document.getElementById('mobileToggle');
        const drawer = document.getElementById('mobileDrawer');

        if (toggleBtn && drawer) {
            toggleBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                drawer.classList.toggle('active');
            });

            drawer.querySelectorAll('a').forEach(function(link) {
                link.addEventListener('click', function() {
                    drawer.classList.remove('active');
                });
            });

            document.addEventListener('click', function(e) {
                if (!drawer.contains(e.target) && !toggleBtn.contains(e.target)) {
                    drawer.classList.remove('active');
                }
            });
        }
    });
</script>

</body>
</html>