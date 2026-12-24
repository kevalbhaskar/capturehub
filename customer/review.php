<?php
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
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

if (!isset($_GET["booking_id"]) || !is_numeric($_GET["booking_id"])) {
    header("Location: my_bookings.php");
    exit;
}

$booking_id = intval($_GET["booking_id"]);
$customer_id = (int)$_SESSION["user_id"];
$message = "";
$message_type = "info";

/* Fetch booking details */
$stmt = mysqli_prepare($conn, "
    SELECT 
        b.id,
        b.provider_id,
        b.service_id,
        b.status,
        s.service_name,
        u.name AS provider_name
    FROM bookings b
    INNER JOIN services s ON b.service_id = s.id
    INNER JOIN provider_profiles pp ON b.provider_id = pp.id
    INNER JOIN users u ON pp.user_id = u.id
    WHERE b.id = ? AND b.customer_id = ?
");
mysqli_stmt_bind_param($stmt, "ii", $booking_id, $customer_id);
mysqli_stmt_execute($stmt);
$booking = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$booking) {
    header("Location: my_bookings.php");
    exit;
}

/* Check if already reviewed */
$c_rev = mysqli_prepare($conn, "SELECT id, rating, review_text, created_at FROM reviews WHERE booking_id = ? AND customer_id = ?");
mysqli_stmt_bind_param($c_rev, "ii", $booking_id, $customer_id);
mysqli_stmt_execute($c_rev);
$existing_review = mysqli_fetch_assoc(mysqli_stmt_get_result($c_rev));
mysqli_stmt_close($c_rev);

/* Handle Review Submission */
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    if ($existing_review) {
        $message = "You have already submitted a review for this booking. Multiple reviews are not permitted.";
        $message_type = "error";
    } else {
        $rating = intval($_POST["rating"] ?? 5);
        $review_text = trim($_POST["review_text"] ?? "");

        if ($rating < 1 || $rating > 5) {
            $message = "Please select a star rating between 1 and 5.";
            $message_type = "error";
        } elseif ($review_text === "") {
            $message = "Please write a few words about your experience.";
            $message_type = "error";
        } else {
            $prov_id = (int)$booking["provider_id"];
            $ins = mysqli_prepare($conn, "INSERT INTO reviews (booking_id, customer_id, provider_id, rating, review_text, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            mysqli_stmt_bind_param($ins, "iiiis", $booking_id, $customer_id, $prov_id, $rating, $review_text);
            if (mysqli_stmt_execute($ins)) {
                $message = "Thank you! Your review has been submitted successfully.";
                $message_type = "success";
                $existing_review = [
                    "rating" => $rating,
                    "review_text" => $review_text,
                    "created_at" => date("Y-m-d H:i:s")
                ];
            } else {
                $message = "Failed to submit review.";
                $message_type = "error";
            }
            mysqli_stmt_close($ins);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rate & Review Service | CaptureHub</title>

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

        .container {
            width: 100%;
            max-width: 700px;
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

        /* REVIEW CARD */
        .review-card {
            background: #ffffff;
            border: 1px solid #e8e8e8;
            border-radius: 8px;
            padding: 32px;
            margin-bottom: 60px;
        }

        .service-info-box {
            background: #fafafa;
            border: 1px solid #eeeeee;
            border-radius: 6px;
            padding: 16px 20px;
            margin-bottom: 24px;
        }

        .service-info-box strong {
            font-size: 16px;
            color: #111111;
            display: block;
        }

        .service-info-box span {
            font-size: 13px;
            color: #666666;
        }

        .stars-select-wrap {
            margin-bottom: 20px;
        }

        .stars-select-wrap label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: #222222;
            margin-bottom: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stars-options {
            display: flex;
            gap: 10px;
        }

        .star-radio-label {
            cursor: pointer;
            padding: 8px 14px;
            border: 1px solid #dddddd;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 4px;
            transition: 0.2s;
        }

        .star-radio-label input {
            display: none;
        }

        .star-radio-label.selected,
        .star-radio-label:hover {
            border-color: #111111;
            background: #111111;
            color: #ffffff;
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

        .form-group textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #dddddd;
            border-radius: 6px;
            font-size: 14px;
            font-family: inherit;
            outline: none;
            background: #ffffff;
            min-height: 120px;
            resize: vertical;
            transition: border-color 0.2s;
        }

        .form-group textarea:focus {
            border-color: #111111;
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

<?php $active_nav = 'my_bookings'; require_once __DIR__ . '/../includes/header_customer.php'; ?>

<main class="container">

    <div class="page-header">
        <a href="my_bookings.php" class="back-link">← Back to My Bookings</a>
        <h1>Rate & Review Experience</h1>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert-box <?php echo $message_type === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <div><?php echo htmlspecialchars($message); ?></div>
            <?php if ($message_type === "success"): ?>
                <a href="my_bookings.php" style="color:#065f46; font-weight:700; text-decoration:underline; display:inline-block; margin-top:8px;">Return to My Bookings →</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="review-card">
        <div class="service-info-box">
            <strong><?php echo htmlspecialchars($booking["service_name"]); ?></strong>
            <span>Creative Talent: <?php echo htmlspecialchars($booking["provider_name"]); ?></span>
        </div>

        <?php if ($existing_review): ?>
            <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:20px; margin-top:10px;">
                <div style="display:flex; align-items:center; gap:8px; margin-bottom:10px;">
                    <span class="material-symbols-outlined" style="font-size:24px; color:#059669; vertical-align:middle;">check_circle</span>
                    <strong style="color:#166534; font-size:15px;">You have already reviewed this service</strong>
                </div>
                <p style="font-size:12px; color:#15803d; margin-bottom:16px;">
                    Thank you for your feedback! You cannot submit multiple reviews for the same booking.
                </p>
                <div style="background:#ffffff; border:1px solid #dcfce7; border-radius:6px; padding:16px; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; flex-wrap:wrap; gap:8px;">
                        <span style="font-size:18px; font-weight:700; color:#111111; display:inline-flex; align-items:center; gap:2px;">
                            <?php for ($r = 1; $r <= 5; $r++): ?>
                                <span class="material-symbols-outlined <?php echo $r <= (int)$existing_review["rating"] ? 'star-icon' : 'star-icon-empty'; ?>" style="font-size:18px; vertical-align:-2px;">star</span>
                            <?php endfor; ?>
                            <span style="font-size:14px; color:#666; margin-left:4px;">(<?php echo (int)$existing_review["rating"]; ?> / 5)</span>
                        </span>
                        <?php if (!empty($existing_review["created_at"])): ?>
                            <span style="color:#64748b; font-size:11px;">Submitted on <?php echo date("M d, Y h:i A", strtotime($existing_review["created_at"])); ?></span>
                        <?php endif; ?>
                    </div>
                    <p style="font-size:13px; color:#334155; line-height:1.6; font-style:italic;">
                        "<?php echo nl2br(htmlspecialchars($existing_review["review_text"])); ?>"
                    </p>
                </div>
                <div style="margin-top:18px;">
                    <a href="my_bookings.php" class="submit-btn" style="display:inline-block; width:auto; padding:10px 20px; text-decoration:none;">
                        ← Return to My Bookings
                    </a>
                </div>
            </div>
        <?php else: ?>
            <form method="POST">
                <div class="stars-select-wrap">
                    <label>Your Overall Rating *</label>
                    <div class="stars-options">
                        <?php for ($s = 5; $s >= 1; $s--): ?>
                            <label class="star-radio-label <?php echo $s === 5 ? 'selected' : ''; ?>" onclick="selectStar(this)">
                                <input type="radio" name="rating" value="<?php echo $s; ?>" <?php echo $s === 5 ? 'checked' : ''; ?>>
                                <span><?php echo $s; ?> <span class="material-symbols-outlined star-icon icon-xs" style="vertical-align:-2px;">star</span></span>
                            </label>
                        <?php endfor; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="review_text">Your Feedback & Experience *</label>
                    <textarea 
                        id="review_text" 
                        name="review_text" 
                        placeholder="Share feedback on punctuality, creative vision, photo quality, communication, and overall experience..." 
                        required
                    ></textarea>
                </div>

                <button type="submit" class="submit-btn">
                    Submit Review →
                </button>
            </form>
        <?php endif; ?>
    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/lenis@1.1.18/dist/lenis.min.js"></script>
<script>
    function selectStar(label) {
        document.querySelectorAll('.star-radio-label').forEach(el => el.classList.remove('selected'));
        label.classList.add('selected');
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