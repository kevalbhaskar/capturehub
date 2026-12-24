<?php
session_start();
require_once "../config/database.php";

/* Check login */
if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "customer") {
    header("Location: ../login.php");
    exit;
}

if (!isset($_GET["service_id"]) || !is_numeric($_GET["service_id"])) {
    header("Location: browse_services.php");
    exit;
}

$service_id = intval($_GET["service_id"]);
$customer_id = (int)$_SESSION["user_id"];
$message = "";
$message_type = "info";

/* Fetch Service and Provider info */
$stmt = mysqli_prepare($conn, "
    SELECT
        s.id,
        s.service_name,
        s.price,
        s.min_price,
        s.max_price,
        s.provider_id,
        s.category_id,
        c.name AS category_name,
        pp.profession,
        u.name AS provider_name
    FROM services s
    INNER JOIN provider_profiles pp ON s.provider_id = pp.id
    INNER JOIN users u ON pp.user_id = u.id
    LEFT JOIN categories c ON s.category_id = c.id
    WHERE s.id = ? AND s.status = 'active' AND u.status = 'active'
");
mysqli_stmt_bind_param($stmt, "i", $service_id);
mysqli_stmt_execute($stmt);
$service = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$service) {
    header("Location: browse_services.php");
    exit;
}

$provider_id = (int)$service["provider_id"];

/* Fetch all currently active/accepted booked dates for this provider (Completed, cancelled, or past dates are available) */
$bd_stmt = mysqli_prepare($conn, "
    SELECT DISTINCT booking_date 
    FROM bookings 
    WHERE provider_id = ? 
      AND booking_date >= CURDATE() 
      AND status = 'accepted'
    ORDER BY booking_date ASC
");
mysqli_stmt_bind_param($bd_stmt, "i", $provider_id);
mysqli_stmt_execute($bd_stmt);
$bd_res = mysqli_stmt_get_result($bd_stmt);
$booked_dates = [];
while ($bd_row = mysqli_fetch_assoc($bd_res)) {
    $booked_dates[] = $bd_row["booking_date"];
}
mysqli_stmt_close($bd_stmt);

/* Pricing string */
$minP = !empty($service["min_price"]) ? (float)$service["min_price"] : (float)$service["price"];
$maxP = !empty($service["max_price"]) ? (float)$service["max_price"] : $minP;
if ($minP != $maxP && $maxP > $minP) {
    $priceDisplay = "₹" . number_format($minP, 0) . " - ₹" . number_format($maxP, 0);
} else {
    $priceDisplay = "₹" . number_format($minP, 0);
}

/* Handle Booking Request */
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $booking_date = trim($_POST["booking_date"] ?? "");
    $customer_budget = isset($_POST["customer_budget"]) ? floatval($_POST["customer_budget"]) : 0;
    $work_description = trim($_POST["work_description"] ?? "");
    $booking_message = $work_description;

    if ($booking_date === "") {
        $message = "Please select a booking date for your shoot.";
        $message_type = "error";
    } elseif ($booking_date < date("Y-m-d")) {
        $message = "Please select a present or future date.";
        $message_type = "error";
    } elseif ($customer_budget <= 0) {
        $message = "Please enter a valid service budget for this project.";
        $message_type = "error";
    } elseif ($minP > 0 && $maxP > $minP && ($customer_budget < $minP || $customer_budget > $maxP)) {
        $message = "You need to select your budget between ₹" . number_format($minP, 0) . " and ₹" . number_format($maxP, 0) . ". You can enter any price between this range.";
        $message_type = "error";
    } elseif ($minP > 0 && $customer_budget < $minP) {
        $message = "Your proposed budget must be at least the provider's base rate of ₹" . number_format($minP, 0) . ".";
        $message_type = "error";
    } elseif ($work_description === "") {
        $message = "Please describe the work and deliverables you need from the provider.";
        $message_type = "error";
    } else {
        // Prevent double booking: Check if provider already has an accepted/confirmed booking on this date
        // Completed, cancelled, or rejected bookings do NOT block the date
        $chk_stmt = mysqli_prepare($conn, "
            SELECT id FROM bookings 
            WHERE provider_id = ? 
              AND booking_date = ? 
              AND status = 'accepted'
        ");
        mysqli_stmt_bind_param($chk_stmt, "is", $provider_id, $booking_date);
        mysqli_stmt_execute($chk_stmt);
        $already_booked = mysqli_fetch_assoc(mysqli_stmt_get_result($chk_stmt));
        mysqli_stmt_close($chk_stmt);

        // Prevent duplicate clone booking by same customer for same service on same date
        $dup_stmt = mysqli_prepare($conn, "
            SELECT id FROM bookings 
            WHERE customer_id = ? 
              AND service_id = ? 
              AND booking_date = ? 
              AND status IN ('pending', 'quote_sent', 'accepted')
            LIMIT 1
        ");
        mysqli_stmt_bind_param($dup_stmt, "iis", $customer_id, $service_id, $booking_date);
        mysqli_stmt_execute($dup_stmt);
        $dup_booking = mysqli_fetch_assoc(mysqli_stmt_get_result($dup_stmt));
        mysqli_stmt_close($dup_stmt);

        if ($already_booked) {
            $formattedDate = date('F d, Y', strtotime($booking_date));
            $message = "Provider {$service['provider_name']} is already booked on {$formattedDate}! Please choose an alternate date or try another provider.";
            $message_type = "error";
        } elseif ($dup_booking) {
            $formattedDate = date('F d, Y', strtotime($booking_date));
            $message = "You already placed an active booking request for this service on {$formattedDate} (Booking #{$dup_booking['id']}). Please view My Bookings.";
            $message_type = "error";
        } else {
            // Generate a unique random booking ID every time (6-digit integer)
            $new_booking_id = null;
            for ($attempt = 0; $attempt < 15; $attempt++) {
                $candidate_id = mt_rand(100000, 999999);
                $chk_id = mysqli_prepare($conn, "SELECT id FROM bookings WHERE id = ?");
                mysqli_stmt_bind_param($chk_id, "i", $candidate_id);
                mysqli_stmt_execute($chk_id);
                $id_exists = mysqli_fetch_assoc(mysqli_stmt_get_result($chk_id));
                mysqli_stmt_close($chk_id);
                if (!$id_exists) {
                    $new_booking_id = $candidate_id;
                    break;
                }
            }
            if (!$new_booking_id) {
                $new_booking_id = mt_rand(1000000, 9999999);
            }

            $ins = mysqli_prepare($conn, "
                INSERT INTO bookings (id, customer_id, provider_id, service_id, booking_date, message, customer_budget, work_description, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            mysqli_stmt_bind_param($ins, "iiiissds", $new_booking_id, $customer_id, $provider_id, $service_id, $booking_date, $booking_message, $customer_budget, $work_description);
            $inserted = mysqli_stmt_execute($ins);
            mysqli_stmt_close($ins);

            if (!$inserted) {
                // Fallback to MySQL auto-increment ID if random candidate ID had a constraint or collision
                $ins_fallback = mysqli_prepare($conn, "
                    INSERT INTO bookings (customer_id, provider_id, service_id, booking_date, message, customer_budget, work_description, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
                ");
                if ($ins_fallback) {
                    mysqli_stmt_bind_param($ins_fallback, "iiissds", $customer_id, $provider_id, $service_id, $booking_date, $booking_message, $customer_budget, $work_description);
                    if (mysqli_stmt_execute($ins_fallback)) {
                        $new_booking_id = mysqli_insert_id($conn);
                        $inserted = true;
                    }
                    mysqli_stmt_close($ins_fallback);
                }
            }

            if ($inserted) {
                // Send email notification to Provider
                try {
                    require_once __DIR__ . "/../config/mail.php";
                    $p_email_stmt = mysqli_prepare($conn, "
                        SELECT u.email, u.name 
                        FROM provider_profiles pp 
                        INNER JOIN users u ON pp.user_id = u.id 
                        WHERE pp.id = ? LIMIT 1
                    ");
                    if ($p_email_stmt) {
                        mysqli_stmt_bind_param($p_email_stmt, "i", $provider_id);
                        mysqli_stmt_execute($p_email_stmt);
                        $prov_user = mysqli_fetch_assoc(mysqli_stmt_get_result($p_email_stmt));
                        mysqli_stmt_close($p_email_stmt);

                        if ($prov_user && !empty($prov_user["email"])) {
                            $c_name = $_SESSION["name"] ?? "Client";
                            $p_name = $prov_user["name"];
                            $p_email = $prov_user["email"];
                            $s_name = $service["service_name"];
                            $fmtDate = date("F j, Y", strtotime($booking_date));

                            $mail_subj = "[CaptureHub] New Booking Quote Request: #{$new_booking_id} ({$s_name})";
                            $mail_heading = "New Booking Quote Request";
                            $mail_html = '
                            <p class="paragraph">Dear <strong>' . htmlspecialchars($p_name) . '</strong>,</p>
                            <p class="paragraph">
                                You have received a new booking quote request from <strong>' . htmlspecialchars($c_name) . '</strong> for your service <strong>' . htmlspecialchars($s_name) . '</strong>.
                            </p>
                            <table width="100%" cellpadding="0" cellspacing="0" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin: 20px 0; overflow: hidden;">
                                <tr>
                                    <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; font-size: 12px; color: #64748b; font-weight: 700; text-transform: uppercase;">Request Details</td>
                                    <td style="padding: 12px 18px; border-bottom: 1px solid #e2e8f0; text-align: right; font-size: 12px; color: #0284c7; font-weight: 800;">Booking #' . $new_booking_id . '</td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Requested Date:</td>
                                    <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 600; color: #0f172a;">' . htmlspecialchars($fmtDate) . '</td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Client Proposed Budget:</td>
                                    <td style="padding: 10px 18px; text-align: right; font-size: 13px; font-weight: 700; color: #166534;">₹' . number_format($customer_budget, 2) . '</td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 18px; font-size: 13px; color: #475569;">Work Scope:</td>
                                    <td style="padding: 10px 18px; text-align: right; font-size: 13px; color: #0f172a;">' . nl2br(htmlspecialchars($work_description)) . '</td>
                                </tr>
                            </table>
                            <p class="paragraph" style="font-size: 13px; color: #64748b;">
                                Please review this request on your Provider Bookings dashboard and send your final price quote to the client.
                            </p>';

                            $p_url = get_app_base_url() . "/provider/bookings.php";
                            $mail_body = get_app_email_template("New Booking Request | CaptureHub", $mail_heading, $mail_html, "Review & Send Quote", $p_url);
                            @send_app_mail($p_email, $p_name, $mail_subj, $mail_body);
                        }
                    }
                } catch (\Throwable $t) {}

                $message = "Quote request submitted successfully! Your booking ID is #{$new_booking_id}. Provider {$service['provider_name']} will review your budget & requirements and send their final price quote.";
                $message_type = "success";
                // Clear inputs to prevent form resubmission / clone creation
                $booking_date = "";
                $customer_budget = 0;
                $work_description = "";
                $booking_message = "";
                $_POST = [];
            } else {
                $message = "Failed to place booking request. Please check all fields and try again.";
                $message_type = "error";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Booking | <?php echo htmlspecialchars($service["service_name"]); ?></title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.css">

    <!-- Theme System (Dark / Light Mode) -->
    <link rel="stylesheet" href="../assets/theme.css">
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

        .container {
            width: 100%;
            max-width: 800px;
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
            font-weight: 700;
            background: #ffffff;
            color: #111111;
            padding: 8px 16px;
            border-radius: 6px;
            border: 1px solid #111111;
            transition: 0.2s ease;
        }

        .view-site-btn:hover {
            background: #111111;
            color: #ffffff;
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

        /* HEADER */
        .page-header {
            padding: 35px 0 20px;
        }

        .back-link {
            font-size: 13px;
            font-weight: 700;
            color: #666;
            margin-bottom: 12px;
            display: inline-block;
        }

        .back-link:hover {
            color: #111;
        }

        .page-header h1 {
            font-size: clamp(24px, 3.2vw, 30px);
            font-weight: 800;
            letter-spacing: -0.8px;
            color: #111111;
        }

        /* ALERTS */
        .alert-box {
            padding: 16px 20px;
            border-radius: 6px;
            margin-bottom: 24px;
            font-size: 14px;
            font-weight: 600;
            line-height: 1.5;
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

        /* BOOKING CARD */
        .booking-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 8px;
            padding: 32px;
            margin-bottom: 60px;
        }

        /* SUMMARY BOX */
        .service-summary-bar {
            background: #fafafa;
            border: 1px solid #eeeeee;
            border-radius: 6px;
            padding: 18px 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .service-summary-bar strong {
            font-size: 16px;
            color: #111111;
            display: block;
        }

        .service-summary-bar span {
            font-size: 13px;
            color: #666666;
        }

        .summary-price-pill {
            font-size: 16px;
            font-weight: 800;
            color: #111111;
            background: #ffffff;
            padding: 6px 14px;
            border-radius: 6px;
            border: 1px solid #e0e0e0;
        }

        .form-group {
            margin-bottom: 22px;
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
        .form-group textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #dddddd;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            outline: none;
            background: #ffffff;
            transition: border-color 0.2s;
        }

        .form-group input:focus,
        .form-group textarea:focus {
            border-color: #111111;
        }

        /* FULLY CLICKABLE DATE PICKER CONTAINER */
        .date-input-container {
            position: relative;
            width: 100%;
            cursor: pointer;
            display: flex;
            align-items: center;
        }

        .date-input-container input[type="date"] {
            width: 100%;
            padding: 12px 44px 12px 14px;
            border: 1px solid #dddddd;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            outline: none;
            background: #ffffff;
            cursor: pointer;
            transition: border-color 0.2s, box-shadow 0.2s;
            position: relative;
            z-index: 1;
        }

        .date-input-container input[type="date"]:focus {
            border-color: #111111;
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.05);
        }

        /* Stretch calendar indicator to cover 100% of the box so clicking ANYWHERE in the box triggers the picker */
        .date-input-container input[type="date"]::-webkit-calendar-picker-indicator {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
            z-index: 2;
        }

        .date-picker-icon {
            position: absolute;
            right: 14px;
            pointer-events: none;
            color: #555555;
            font-size: 20px;
            z-index: 1;
        }

        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }

        .submit-btn {
            width: 100%;
            padding: 14px;
            background: #111111;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
            border: 1px solid #111111;
            border-radius: 6px;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .submit-btn:hover {
            background: #333333;
        }

        .view-bookings-link {
            display: inline-block;
            margin-top: 15px;
            font-size: 13px;
            font-weight: 700;
            color: #065f46;
            text-decoration: underline;
        }

        /* BOOKED DATES NOTICE */
        .booked-dates-notice {
            background: #fff5f5;
            border: 1px solid #fecaca;
            border-radius: 8px;
            padding: 14px 16px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .booked-dates-notice strong {
            color: #991b1b;
            display: block;
            margin-bottom: 6px;
        }

        .booked-dates-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 6px;
            margin-bottom: 8px;
        }

        .chip-booked-date {
            background: #fee2e2;
            color: #991b1b;
            font-size: 11px;
            font-weight: 700;
            padding: 4px 8px;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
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
    </style>
</head>
<body>

<?php $active_nav = 'browse_services'; require_once __DIR__ . '/../includes/header_customer.php'; ?>

<main class="container">

    <div class="page-header">
        <a href="service_details.php?id=<?php echo (int)$service["id"]; ?>" class="back-link">← Back to Service Details</a>
        <h1>Reserve Booking Request</h1>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert-box <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <span class="material-symbols-outlined icon-sm"><?php echo $message_type === 'success' ? 'check_circle' : 'warning'; ?></span>
            <div><?php echo htmlspecialchars($message); ?></div>
            <?php if ($message_type === "success"): ?>
                <a href="my_bookings.php" class="view-bookings-link">View in My Bookings →</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="booking-card">

        <div class="service-summary-bar">
            <div>
                <strong><?php echo htmlspecialchars($service["service_name"]); ?></strong>
                <span>Creative Talent: <?php echo htmlspecialchars($service["provider_name"]); ?> (<?php echo htmlspecialchars($service["profession"] ?: "Professional"); ?>)</span>
            </div>
            <div class="summary-price-pill">
                <?php echo htmlspecialchars($priceDisplay); ?>
            </div>
        </div>

        <?php if (!empty($booked_dates)): ?>
            <div class="booked-dates-notice">
                <strong><span class="material-symbols-outlined icon-xs" style="vertical-align:-2px; margin-right:4px;">calendar_today</span>Unavailable / Already Booked Dates:</strong>
                <p style="font-size:12px; color:#666;">
                    <strong><?php echo htmlspecialchars($service["provider_name"]); ?></strong> is already reserved on the following dates:
                </p>
                <div class="booked-dates-chips">
                    <?php foreach ($booked_dates as $bDate): ?>
                        <span class="chip-booked-date"><span class="material-symbols-outlined icon-xs">cancel</span> <?php echo date('D, M d, Y', strtotime($bDate)); ?></span>
                    <?php endforeach; ?>
                </div>
                <p style="margin-top:6px; font-size:12px; color:#555;">
                    Need coverage on one of these dates? 
                    <a href="browse_services.php<?php echo !empty($service['category_id']) ? '?category=' . (int)$service['category_id'] : ''; ?>" style="color:#065f46; font-weight:700; text-decoration:underline;">
                        Explore other available providers in <?php echo htmlspecialchars($service["category_name"] ?? "this category"); ?> →
                    </a>
                </p>
            </div>
        <?php endif; ?>

        <form method="POST" id="bookingForm">
            <div class="form-group">
                <label for="booking_date">Shoot / Event Date *</label>
                <div class="date-input-container" id="dateInputContainer">
                    <input 
                        type="date" 
                        id="booking_date" 
                        name="booking_date" 
                        min="<?php echo date('Y-m-d'); ?>" 
                        value="<?php echo htmlspecialchars($_POST['booking_date'] ?? ''); ?>" 
                        required
                    >
                    <span class="date-picker-icon material-symbols-outlined">calendar_today</span>
                </div>
                <div id="dateConflictAlert" style="display:none; margin-top:8px;" class="alert-box alert-error"></div>
            </div>

            <div class="form-group">
                <label for="customer_budget">Your Service Budget (₹) *</label>

                <!-- Provider Price Range Guide Box -->
                <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 12px 16px; margin-bottom: 10px; font-size: 13px; color: #1e40af; display: flex; align-items: center; gap: 10px;">
                    <span class="material-symbols-outlined icon-md" style="color: #2563eb;">lightbulb</span>
                    <div>
                        <?php if ($maxP > $minP): ?>
                            <strong>Provider's Price Range: ₹<?php echo number_format($minP, 0); ?> – ₹<?php echo number_format($maxP, 0); ?></strong>
                            <div style="font-size: 12px; color: #1d4ed8; margin-top: 2px;">
                                You need to select your budget between <strong>₹<?php echo number_format($minP, 0); ?></strong> and <strong>₹<?php echo number_format($maxP, 0); ?></strong>. You can enter any price between this range.
                            </div>
                        <?php else: ?>
                            <strong>Provider's Base Rate: ₹<?php echo number_format($minP, 0); ?></strong>
                            <div style="font-size: 12px; color: #1d4ed8; margin-top: 2px;">
                                You can enter any proposed budget starting from <strong>₹<?php echo number_format($minP, 0); ?></strong>.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <input 
                    type="number" 
                    id="customer_budget" 
                    name="customer_budget" 
                    min="<?php echo $minP > 0 ? (int)$minP : 1; ?>" 
                    <?php if ($maxP > $minP): ?>max="<?php echo (int)$maxP; ?>"<?php endif; ?>
                    step="any" 
                    placeholder="Enter any amount<?php echo ($maxP > $minP) ? ' between ' . (int)$minP . ' and ' . (int)$maxP : ' (min ' . (int)$minP . ')'; ?>" 
                    value="<?php echo htmlspecialchars($_POST['customer_budget'] ?? ''); ?>" 
                    required
                >
                <div id="budgetRangeAlert" style="display:none; margin-top:8px;" class="alert-box alert-error"></div>
                <small style="display:block; font-size:11px; color:#666; margin-top:4px;">
                    <?php if ($maxP > $minP): ?>
                        Enter any price between ₹<?php echo number_format($minP, 0); ?> and ₹<?php echo number_format($maxP, 0); ?>. The provider will review your budget and send their final price quote.
                    <?php else: ?>
                        Enter your proposed budget (minimum ₹<?php echo number_format($minP, 0); ?>). The provider will review your budget and send their final price quote.
                    <?php endif; ?>
                </small>
            </div>

            <div class="form-group">
                <label for="work_description">What Work Do You Need Done? *</label>
                <textarea 
                    id="work_description" 
                    name="work_description" 
                    placeholder="Describe your event details, location/venue, shoot timing, required hours, creative style, and expected deliverables (e.g. 150 edited high-res photos, 1 4K cinematic teaser video)..."
                    required
                ><?php echo htmlspecialchars($_POST['work_description'] ?? ''); ?></textarea>
                <small style="display:block; font-size:11px; color:#666; margin-top:4px;">
                    Be specific about what you need so the provider can evaluate your requirements and offer their best quote.
                </small>
            </div>

            <button type="submit" class="submit-btn" id="submitBookingBtn">Send Quote Request to Provider →</button>
        </form>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    const bookedDates = <?php echo json_encode($booked_dates); ?>;
    const dateInput = document.getElementById('booking_date');
    const submitBtn = document.getElementById('submitBookingBtn');
    const conflictAlert = document.getElementById('dateConflictAlert');
    const catQuery = "<?php echo !empty($service['category_id']) ? '?category=' . (int)$service['category_id'] : ''; ?>";

    function validateBookingDate() {
        if (!dateInput) return;
        const val = dateInput.value;
        if (val && bookedDates.includes(val)) {
            conflictAlert.style.display = 'flex';
            conflictAlert.innerHTML = '<span class="material-symbols-outlined icon-sm">warning</span> <div><strong>This provider is already booked on this date!</strong><br>Please choose another date or <a href="browse_services.php' + catQuery + '" style="font-weight:700; text-decoration:underline; color:#991b1b;">try another provider →</a></div>';
            submitBtn.disabled = true;
            submitBtn.style.opacity = '0.5';
            submitBtn.style.cursor = 'not-allowed';
        } else {
            conflictAlert.style.display = 'none';
            conflictAlert.innerHTML = '';
            submitBtn.disabled = false;
            submitBtn.style.opacity = '1';
            submitBtn.style.cursor = 'pointer';
        }
    }

    if (dateInput) {
        dateInput.addEventListener('change', validateBookingDate);
        dateInput.addEventListener('input', validateBookingDate);

        // Click anywhere in the date box to immediately open native calendar picker
        const openPicker = function(e) {
            if ('showPicker' in HTMLInputElement.prototype) {
                try {
                    dateInput.showPicker();
                } catch (err) {}
            }
        };
        dateInput.addEventListener('click', openPicker);
        const dateContainer = document.getElementById('dateInputContainer');
        if (dateContainer) {
            dateContainer.addEventListener('click', openPicker);
        }

        if (dateInput.value) {
            validateBookingDate();
        }
    }

    const minPrice = <?php echo (float)$minP; ?>;
    const maxPrice = <?php echo (float)$maxP; ?>;
    const hasPriceRange = <?php echo ($maxP > $minP) ? 'true' : 'false'; ?>;
    const budgetInput = document.getElementById('customer_budget');
    const budgetAlert = document.getElementById('budgetRangeAlert');

    function validateBudget() {
        if (!budgetInput || !budgetAlert) return true;
        const raw = budgetInput.value.trim();
        if (raw === '') {
            budgetAlert.style.display = 'none';
            return true;
        }
        const val = parseFloat(raw);
        if (isNaN(val) || val <= 0) {
            budgetAlert.style.display = 'flex';
            budgetAlert.innerHTML = '<span class="material-symbols-outlined icon-sm">warning</span> <div>Please enter a valid budget amount.</div>';
            return false;
        }

        if (hasPriceRange) {
            if (val < minPrice || val > maxPrice) {
                budgetAlert.style.display = 'flex';
                budgetAlert.innerHTML = '<span class="material-symbols-outlined icon-sm">warning</span> <div>You need to select your budget between <strong>₹' + minPrice.toLocaleString('en-IN') + '</strong> and <strong>₹' + maxPrice.toLocaleString('en-IN') + '</strong>. You can enter any price between this range.</div>';
                return false;
            }
        } else if (minPrice > 0) {
            if (val < minPrice) {
                budgetAlert.style.display = 'flex';
                budgetAlert.innerHTML = '<span class="material-symbols-outlined icon-sm">warning</span> <div>Your proposed budget must be at least <strong>₹' + minPrice.toLocaleString('en-IN') + '</strong>.</div>';
                return false;
            }
        }

        budgetAlert.style.display = 'none';
        return true;
    }

    if (budgetInput) {
        budgetInput.addEventListener('input', validateBudget);
        budgetInput.addEventListener('change', validateBudget);
    }

    const bookingForm = document.getElementById('bookingForm');
    if (bookingForm) {
        bookingForm.addEventListener('submit', function(e) {
            if (submitBtn.disabled) {
                e.preventDefault();
                return false;
            }
            if (!validateBudget()) {
                e.preventDefault();
                budgetInput.focus();
                return false;
            }
            submitBtn.disabled = true;
            submitBtn.textContent = 'Processing Booking...';
            submitBtn.style.opacity = '0.7';
            submitBtn.style.cursor = 'wait';
        });
    }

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
    });
</script>

</body>
</html>